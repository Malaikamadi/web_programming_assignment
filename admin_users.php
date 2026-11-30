<?php
/**
 * Admin: Member Directory, Role Management & Account Suspension/Reactivation.
 * Protected by requireAdmin() on every GET and POST request.
 * Uses atomic last-active-admin locking; never alters mentor eligibility or history.
 */

$pageTitle = "Manage Members | Admin";
require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/admin_users.php';

$admin = requireAdmin();
$db = getDBConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $action = isset($_POST['user_action']) && is_string($_POST['user_action']) ? trim($_POST['user_action']) : '';

    if ($targetId === false || $targetId === null) {
        renderErrorPage(400, 'Invalid member', 'A valid member account ID is required.');
    }

    $result = updateUserAccessAtomically($db, $admin['id'], (int)$targetId, $action);
    if ($result['status'] === 400 || $result['status'] === 404) {
        renderErrorPage($result['status'], $result['status'] === 404 ? 'Member not found' : 'Invalid action', $result['message']);
    }

    setFlash($result['type'], $result['message']);

    // If an admin demoted or suspended themselves (while another active admin existed),
    // redirect cleanly; requireAdmin() on admin_users.php would otherwise show 403 immediately.
    if ($result['ok'] && (int)$targetId === $admin['id'] && in_array($action, ['demote_member', 'suspend'], true)) {
        redirect($action === 'suspend' ? 'login.php' : 'dashboard.php');
    }

    redirect('admin_users.php');
}

// Filters (GET)
$searchQuery = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$filterRole = isset($_GET['role']) && is_string($_GET['role']) ? trim($_GET['role']) : '';
if ($filterRole !== '' && !array_key_exists($filterRole, USER_ROLES)) {
    $filterRole = '';
}
$filterStatus = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
if ($filterStatus !== '' && !array_key_exists($filterStatus, USER_ACCOUNT_STATUSES)) {
    $filterStatus = '';
}
$hasFilter = ($searchQuery !== '' || $filterRole !== '' || $filterStatus !== '');

$summary = fetchMemberAccountSummary($db);
$members = fetchAdminMembers($db, $searchQuery, $filterRole, $filterStatus);

$flashes = takeFlashes();
$adminTab = 'users';

require_once TEMPLATES_DIR . '/layout/header.php';
?>

<main id="main-content" class="section section-bg-light admin-page">
  <div class="container">
    <?php require TEMPLATES_DIR . '/layout/admin_nav.php'; ?>
    <?php require TEMPLATES_DIR . '/layout/flash.php'; ?>

    <div class="overview-stats-grid">
      <div class="stat-widget">
        <div class="stat-widget-header">
          <span class="stat-widget-label">TOTAL ACCOUNTS</span>
          <div class="stat-widget-icon"><?php echo renderIcon('users', '', 18); ?></div>
        </div>
        <div class="stat-widget-value" data-users-stat="total"><?php echo $summary['total']; ?></div>
        <span class="cell-sub">All registered accounts</span>
      </div>

      <div class="stat-widget">
        <div class="stat-widget-header">
          <span class="stat-widget-label">ACTIVE ACCOUNTS</span>
          <div class="stat-widget-icon"><?php echo renderIcon('check-circle', '', 18); ?></div>
        </div>
        <div class="stat-widget-value" style="color: var(--color-sl-green);" data-users-stat="active"><?php echo $summary['active']; ?></div>
        <span class="cell-sub">Able to sign in</span>
      </div>

      <div class="stat-widget">
        <div class="stat-widget-header">
          <span class="stat-widget-label">SUSPENDED</span>
          <div class="stat-widget-icon"><?php echo renderIcon('lock', '', 18); ?></div>
        </div>
        <div class="stat-widget-value" style="color: var(--color-primary);" data-users-stat="suspended"><?php echo $summary['suspended']; ?></div>
        <span class="cell-sub">History preserved; access paused</span>
      </div>

      <div class="stat-widget">
        <div class="stat-widget-header">
          <span class="stat-widget-label">ACTIVE ADMINS</span>
          <div class="stat-widget-icon"><?php echo renderIcon('shield', '', 18); ?></div>
        </div>
        <div class="stat-widget-value" data-users-stat="active-admins"><?php echo $summary['active_admins']; ?></div>
        <span class="cell-sub">Minimum 1 active admin enforced</span>
      </div>
    </div>

    <div class="dash-card" style="margin-bottom: 24px;">
      <div class="dash-card-header">
        <div>
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('users', '', 18); ?></span>
            <span>Search &amp; Filter Members</span>
          </h2>
          <p class="cell-sub" style="margin-top: 4px;">
            Manage admin access and account status. Mentor eligibility is managed separately under <a href="admin_community.php">Community &amp; Mentors</a>.
          </p>
        </div>
        <span class="pill-badge"><?php echo count($members); ?> shown</span>
      </div>

      <form action="admin_users.php" method="GET" class="resource-filter-bar" id="memberFilterForm">
        <div class="resource-filter-field">
          <label for="member_search" class="form-label">Search Name, Username, or Email</label>
          <input type="text" id="member_search" name="q" class="form-input" maxlength="100" placeholder="Search members..." value="<?php echo e($searchQuery); ?>">
        </div>

        <div class="resource-filter-field" style="max-width: 200px;">
          <label for="member_role_filter" class="form-label">Role</label>
          <select id="member_role_filter" name="role" class="form-select">
            <option value="">All Roles</option>
            <?php foreach (USER_ROLES as $rKey => $rLabel): ?>
              <option value="<?php echo e($rKey); ?>" <?php echo ($filterRole === $rKey) ? 'selected' : ''; ?>>
                <?php echo e($rLabel); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="resource-filter-field" style="max-width: 210px;">
          <label for="member_status_filter" class="form-label">Account Status</label>
          <select id="member_status_filter" name="status" class="form-select">
            <option value="">All Statuses</option>
            <?php foreach (USER_ACCOUNT_STATUSES as $sKey => $sLabel): ?>
              <option value="<?php echo e($sKey); ?>" <?php echo ($filterStatus === $sKey) ? 'selected' : ''; ?>>
                <?php echo e($sLabel); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="resource-filter-actions">
          <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
          <?php if ($hasFilter): ?>
            <a href="admin_users.php" class="btn btn-secondary btn-sm">Clear</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <div class="dash-card">
      <?php if (empty($members)): ?>
        <div class="empty-state">
          <p>No member accounts match your search or filters.</p>
          <?php if ($hasFilter): ?>
            <a href="admin_users.php" class="btn btn-primary btn-sm">Show All Members</a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="table-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th>Member</th>
                <th>Role &amp; Mentor</th>
                <th>Account Status</th>
                <th>Activity</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($members as $m): ?>
                <?php
                  $mId = (int)$m['id'];
                  $isActive = (int)$m['is_active'] === 1;
                  $isRoleAdmin = $m['role'] === 'admin';
                  $isLastActiveAdmin = $isRoleAdmin && $isActive && $summary['active_admins'] <= 1;
                ?>
                <tr data-admin-user="<?php echo $mId; ?>" data-user-role="<?php echo e($m['role']); ?>" data-user-active="<?php echo $isActive ? '1' : '0'; ?>">
                  <td>
                    <strong><?php echo e($m['full_name']); ?></strong>
                    <?php if ($mId === $admin['id']): ?>
                      <span class="pill-badge" style="margin-left: 6px;">You</span>
                    <?php endif; ?>
                    <div class="cell-sub">@<?php echo e($m['username']); ?> &bull; <?php echo e($m['email']); ?></div>
                    <div class="cell-sub"><?php echo e($m['track']); ?></div>
                  </td>
                  <td>
                    <span class="status-pill <?php echo $isRoleAdmin ? 'status-registered' : 'status-closed'; ?>">
                      <?php echo e(ucfirst((string)$m['role'])); ?>
                    </span>
                    <?php if ($m['mentor_id'] !== null): ?>
                      <div style="margin-top: 6px;">
                        <span class="status-pill <?php echo (int)$m['mentor_is_active'] === 1 ? 'status-open' : 'status-warning'; ?>">
                          <?php echo (int)$m['mentor_is_active'] === 1 ? 'Active Mentor' : 'Inactive Mentor'; ?>
                        </span>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="status-pill <?php echo $isActive ? 'status-open' : 'status-absent'; ?>">
                      <?php echo $isActive ? 'Active' : 'Suspended'; ?>
                    </span>
                    <?php if (!$isActive && !empty($m['suspended_at'])): ?>
                      <div class="cell-sub">Since <?php echo e(date('M j, Y', strtotime((string)$m['suspended_at']))); ?></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div><?php echo (int)$m['workshops_attended']; ?> workshop<?php echo (int)$m['workshops_attended'] === 1 ? '' : 's'; ?> attended</div>
                    <div class="cell-sub">
                      Last sign-in: <?php echo !empty($m['last_login']) ? e(date('M j, Y', strtotime((string)$m['last_login']))) : 'Never'; ?>
                    </div>
                  </td>
                  <td>
                    <div class="admin-row-actions">
                      <form action="admin_users.php" method="POST" style="display: inline;">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="user_id" value="<?php echo $mId; ?>">
                        <?php if ($isRoleAdmin): ?>
                          <input type="hidden" name="user_action" value="demote_member">
                          <button type="submit" class="btn btn-secondary btn-sm"<?php echo $isLastActiveAdmin ? ' title="Last active administrator cannot be demoted"' : ''; ?>>
                            Make Member
                          </button>
                        <?php else: ?>
                          <input type="hidden" name="user_action" value="promote_admin">
                          <button type="submit" class="btn btn-outline-primary btn-sm">Make Admin</button>
                        <?php endif; ?>
                      </form>

                      <form action="admin_users.php" method="POST" style="display: inline;">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="user_id" value="<?php echo $mId; ?>">
                        <?php if ($isActive): ?>
                          <input type="hidden" name="user_action" value="suspend">
                          <button type="submit" class="btn btn-danger btn-sm"<?php echo $isLastActiveAdmin ? ' title="Last active administrator cannot be suspended"' : ''; ?>>
                            Suspend
                          </button>
                        <?php else: ?>
                          <input type="hidden" name="user_action" value="reactivate">
                          <button type="submit" class="btn btn-primary btn-sm">Reactivate</button>
                        <?php endif; ?>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</main>

<?php require_once TEMPLATES_DIR . '/layout/footer.php'; ?>
