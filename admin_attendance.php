<?php
/**
 * Admin: view a workshop's roster and record member attendance.
 * Protected by requireAdmin(). State changes require POST + valid CSRF token,
 * valid participation status, and verification that the registration belongs
 * to the workshop being managed.
 */

$pageTitle = "Workshop Roster & Attendance | Admin";
require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/workshops.php';

$admin = requireAdmin();
$db = getDBConnection();

$rawWorkshopId = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['workshop_id']))
    ? $_POST['workshop_id']
    : ($_GET['workshop_id'] ?? null);

$workshopId = filter_var($rawWorkshopId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($workshopId === false || $workshopId === null) {
    renderErrorPage(400, 'Invalid workshop', 'A valid workshop ID is required to view or update attendance.');
}

$workshopStmt = $db->prepare("
    SELECT w.`id`, w.`title`, w.`description`, w.`scheduled_date`, w.`starts_at`,
           w.`location`, w.`instructor`, w.`status`,
           (" . OPEN_WORKSHOP_SQL . ") AS `is_open`
    FROM `workshops` w
    WHERE w.`id` = ?
    LIMIT 1
");
$workshopStmt->execute([$workshopId]);
$workshop = $workshopStmt->fetch();

if (!$workshop) {
    renderErrorPage(404, 'Workshop not found', 'The requested workshop does not exist.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $registrationId = filter_var($_POST['registration_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $newStatus = isset($_POST['status']) && is_string($_POST['status']) ? trim($_POST['status']) : '';

    if ($registrationId === false || $registrationId === null) {
        renderErrorPage(400, 'Invalid registration', 'A valid registration record must be specified.');
    }

    if (!array_key_exists($newStatus, PARTICIPATION_STATUSES)) {
        renderErrorPage(400, 'Invalid status', 'Attendance status must be one of: registered, attended, or absent.');
    }

    // Verify that the registration record belongs to the workshop being managed.
    $checkStmt = $db->prepare("
        SELECT r.`id`, r.`status`, u.`full_name`
        FROM `workshop_registrations` r
        INNER JOIN `users` u ON u.`id` = r.`user_id`
        WHERE r.`id` = ? AND r.`workshop_id` = ?
        LIMIT 1
    ");
    $checkStmt->execute([$registrationId, $workshopId]);
    $registration = $checkStmt->fetch();

    if (!$registration) {
        renderErrorPage(400, 'Registration mismatch', 'That registration record does not belong to this workshop.');
    }

    if ($registration['status'] === $newStatus) {
        setFlash('info', $registration['full_name'] . ' is already marked as ' . participationLabel($newStatus) . '.');
        redirect('admin_attendance.php?workshop_id=' . $workshopId);
    }

    $updateStmt = $db->prepare("
        UPDATE `workshop_registrations`
        SET `status` = ?, `status_updated_at` = NOW(), `status_updated_by` = ?
        WHERE `id` = ? AND `workshop_id` = ?
    ");
    $updateStmt->execute([$newStatus, $admin['id'], $registrationId, $workshopId]);

    setFlash(
        'success',
        'Updated ' . $registration['full_name'] . ' to ' . participationLabel($newStatus) . '.'
    );
    redirect('admin_attendance.php?workshop_id=' . $workshopId);
}

$rosterStmt = $db->prepare("
    SELECT r.`id`, r.`user_id`, r.`status`, r.`registered_at`, r.`status_updated_at`,
           u.`full_name`, u.`username`, u.`email`, u.`track`,
           updater.`username` AS `updated_by_username`
    FROM `workshop_registrations` r
    INNER JOIN `users` u ON u.`id` = r.`user_id`
    LEFT JOIN `users` updater ON updater.`id` = r.`status_updated_by`
    WHERE r.`workshop_id` = ?
    ORDER BY r.`registered_at` ASC, r.`id` ASC
");
$rosterStmt->execute([$workshopId]);
$roster = $rosterStmt->fetchAll();

$totalRegistered = count($roster);
$attendedCount = 0;
$absentCount = 0;
$pendingCount = 0;
foreach ($roster as $entry) {
    if ($entry['status'] === 'attended') {
        $attendedCount++;
    } elseif ($entry['status'] === 'absent') {
        $absentCount++;
    } else {
        $pendingCount++;
    }
}
$rate = attendanceRate($attendedCount, $totalRegistered);

$flashes = takeFlashes();
$adminTab = 'attendance';

require_once TEMPLATES_DIR . '/layout/header.php';
?>

<main id="main-content" class="section section-bg-light admin-page">
  <div class="container">
    <?php require TEMPLATES_DIR . '/layout/admin_nav.php'; ?>
    <?php require TEMPLATES_DIR . '/layout/flash.php'; ?>

    <div class="dash-card" style="margin-bottom: 24px;">
      <div class="dash-card-header">
        <div>
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('calendar', '', 18); ?></span>
            <span><?php echo e($workshop['title']); ?></span>
          </h2>
          <p class="cell-sub" style="margin-top: 6px;">
            <?php echo e(workshopDateLabel($workshop)); ?> &bull;
            <?php echo e($workshop['location']); ?> &bull;
            Lead: <?php echo e($workshop['instructor']); ?>
          </p>
        </div>
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
          <?php if ((int)$workshop['is_open'] === 1): ?>
            <span class="status-pill status-open">Open</span>
          <?php else: ?>
            <span class="status-pill status-closed"><?php echo e($workshop['status'] === WORKSHOP_STATUS_UPCOMING ? 'Closed (started)' : $workshop['status']); ?></span>
          <?php endif; ?>
          <a href="admin_workshops.php" class="btn btn-secondary btn-sm">Back to Workshops</a>
        </div>
      </div>

      <div class="overview-stats-grid" style="margin-bottom: 0;">
        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">TOTAL REGISTERED</span>
            <div class="stat-widget-icon"><?php echo renderIcon('users', '', 18); ?></div>
          </div>
          <div class="stat-widget-value" data-stat="total"><?php echo $totalRegistered; ?></div>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">ATTENDED</span>
            <div class="stat-widget-icon"><?php echo renderIcon('check-circle', '', 18); ?></div>
          </div>
          <div class="stat-widget-value" style="color: var(--color-sl-green);" data-stat="attended"><?php echo $attendedCount; ?></div>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">ABSENT / PENDING</span>
            <div class="stat-widget-icon"><?php echo renderIcon('clock', '', 18); ?></div>
          </div>
          <div class="stat-widget-value" style="font-size: 1.1rem;"><?php echo $absentCount; ?> absent &bull; <?php echo $pendingCount; ?> pending</div>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">ATTENDANCE RATE</span>
            <div class="stat-widget-icon"><?php echo renderIcon('award', '', 18); ?></div>
          </div>
          <div class="stat-widget-value" data-stat="rate"><?php echo e(formatRate($rate)); ?></div>
        </div>
      </div>
    </div>

    <div class="dash-card">
      <div class="dash-card-header">
        <h2 class="dash-card-title">
          <span style="color: var(--color-primary);"><?php echo renderIcon('user-check', '', 18); ?></span>
          <span>Registered Members Roster</span>
        </h2>
        <span class="pill-badge"><?php echo $totalRegistered; ?> member<?php echo $totalRegistered === 1 ? '' : 's'; ?></span>
      </div>

      <?php if (empty($roster)): ?>
        <div class="empty-state">
          <p>No members have registered for this workshop yet. Once members register from the public catalogue or dashboard, they will appear here for attendance check-in.</p>
          <a href="admin_workshops.php" class="btn btn-secondary btn-sm">Back to All Workshops</a>
        </div>
      <?php else: ?>
        <div class="table-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th>Member</th>
                <th>Track</th>
                <th>Registered</th>
                <th>Current Status</th>
                <th>Record Attendance</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($roster as $row): ?>
                <tr data-registration-row="<?php echo (int)$row['id']; ?>">
                  <td>
                    <strong><?php echo e($row['full_name']); ?></strong>
                    <div class="cell-sub">@<?php echo e($row['username']); ?> &bull; <?php echo e($row['email']); ?></div>
                  </td>
                  <td><?php echo e($row['track']); ?></td>
                  <td>
                    <?php echo e(date('M j, Y g:i A', strtotime((string)$row['registered_at']))); ?>
                    <?php if (!empty($row['status_updated_at'])): ?>
                      <div class="cell-sub">
                        Updated <?php echo e(date('M j, Y g:i A', strtotime((string)$row['status_updated_at']))); ?>
                        <?php if (!empty($row['updated_by_username'])): ?>
                          by @<?php echo e($row['updated_by_username']); ?>
                        <?php endif; ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="status-pill status-<?php echo e($row['status']); ?>">
                      <?php echo e(participationLabel($row['status'])); ?>
                    </span>
                  </td>
                  <td>
                    <form action="admin_attendance.php?workshop_id=<?php echo (int)$workshop['id']; ?>" method="POST" class="inline-attendance-form">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="workshop_id" value="<?php echo (int)$workshop['id']; ?>">
                      <input type="hidden" name="registration_id" value="<?php echo (int)$row['id']; ?>">
                      <label class="sr-only" for="status-<?php echo (int)$row['id']; ?>">Attendance status for <?php echo e($row['full_name']); ?></label>
                      <select name="status" id="status-<?php echo (int)$row['id']; ?>" class="form-select form-select-sm">
                        <?php foreach (PARTICIPATION_STATUSES as $statusValue => $statusLabel): ?>
                          <option value="<?php echo e($statusValue); ?>" <?php echo ($row['status'] === $statusValue) ? 'selected' : ''; ?>>
                            <?php echo e($statusLabel); ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </form>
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
