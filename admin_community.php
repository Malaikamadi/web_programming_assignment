<?php
/**
 * Admin: Community Forum Moderation (hide/restore threads & replies)
 * and Mentor Eligibility Management (independent of admin role).
 *
 * Protected by requireAdmin() on every GET and POST request.
 * Never displays private mentorship request messages.
 */

$pageTitle = "Community & Mentors | Admin";
require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/community.php';

$admin = requireAdmin();
$db = getDBConnection();

$mentorErrors = [];
$editingMentorId = null;
$mentorForm = [
    'user_id'   => '',
    'specialty' => '',
    'bio'       => '',
    'is_active' => 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $action = isset($_POST['admin_action']) && is_string($_POST['admin_action'])
        ? trim($_POST['admin_action'])
        : '';
    $returnTo = isset($_POST['return_to']) && is_string($_POST['return_to']) ? trim($_POST['return_to']) : '';

    // ------------------------------------------------------------------
    // Forum moderation actions (preserve original records)
    // ------------------------------------------------------------------
    if ($action === 'hide_thread' || $action === 'restore_thread') {
        $threadId = filter_var($_POST['thread_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($threadId === false || $threadId === null) {
            renderErrorPage(400, 'Invalid thread', 'A valid discussion thread ID is required.');
        }

        $thread = fetchThreadById($db, (int)$threadId, true);
        if ($thread === null) {
            renderErrorPage(404, 'Discussion not found', 'The requested thread does not exist.');
        }

        if ($action === 'hide_thread') {
            $stmt = $db->prepare("UPDATE `forum_threads` SET `is_hidden` = 1, `hidden_at` = NOW(), `hidden_by` = ? WHERE `id` = ?");
            $stmt->execute([$admin['id'], (int)$threadId]);
            setFlash('success', 'Hidden thread "' . $thread['title'] . '" from member views.');
        } else {
            $stmt = $db->prepare("UPDATE `forum_threads` SET `is_hidden` = 0, `hidden_at` = NULL, `hidden_by` = NULL WHERE `id` = ?");
            $stmt->execute([(int)$threadId]);
            setFlash('success', 'Restored thread "' . $thread['title'] . '" to the community forum.');
        }

        redirect($returnTo === 'thread' ? 'community_thread.php?id=' . (int)$threadId : 'admin_community.php');
    }

    if ($action === 'hide_reply' || $action === 'restore_reply') {
        $replyId = filter_var($_POST['reply_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($replyId === false || $replyId === null) {
            renderErrorPage(400, 'Invalid reply', 'A valid reply ID is required.');
        }

        $stmtCheck = $db->prepare("SELECT `id`, `thread_id` FROM `forum_replies` WHERE `id` = ? LIMIT 1");
        $stmtCheck->execute([(int)$replyId]);
        $reply = $stmtCheck->fetch();
        if (!$reply) {
            renderErrorPage(404, 'Reply not found', 'The requested reply does not exist.');
        }

        if ($action === 'hide_reply') {
            $stmt = $db->prepare("UPDATE `forum_replies` SET `is_hidden` = 1, `hidden_at` = NOW(), `hidden_by` = ? WHERE `id` = ?");
            $stmt->execute([$admin['id'], (int)$replyId]);
            setFlash('success', 'Hidden reply #' . (int)$replyId . ' from member views.');
        } else {
            $stmt = $db->prepare("UPDATE `forum_replies` SET `is_hidden` = 0, `hidden_at` = NULL, `hidden_by` = NULL WHERE `id` = ?");
            $stmt->execute([(int)$replyId]);
            setFlash('success', 'Restored reply #' . (int)$replyId . '.');
        }

        redirect($returnTo === 'thread' ? 'community_thread.php?id=' . (int)$reply['thread_id'] : 'admin_community.php');
    }

    // ------------------------------------------------------------------
    // Mentor eligibility actions (never touches users.role)
    // ------------------------------------------------------------------
    if ($action === 'activate_mentor' || $action === 'deactivate_mentor') {
        $mentorId = filter_var($_POST['mentor_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($mentorId === false || $mentorId === null) {
            renderErrorPage(400, 'Invalid mentor', 'A valid mentor ID is required.');
        }

        $mentor = fetchMentorById($db, (int)$mentorId);
        if ($mentor === null) {
            renderErrorPage(404, 'Mentor not found', 'The requested mentor profile does not exist.');
        }

        $activeFlag = $action === 'activate_mentor' ? 1 : 0;
        $stmt = $db->prepare("UPDATE `mentors` SET `is_active` = ?, `managed_by` = ? WHERE `id` = ?");
        $stmt->execute([$activeFlag, $admin['id'], (int)$mentorId]);

        setFlash(
            'success',
            $activeFlag === 1
                ? $mentor['full_name'] . ' is now active in the mentor directory.'
                : $mentor['full_name'] . ' has been deactivated from the mentor directory.'
        );
        redirect('admin_community.php');
    }

    if ($action === 'add_mentor' || $action === 'update_mentor') {
        $validation = validateMentorProfileInput($_POST);
        $mentorErrors = $validation['errors'];
        $isActive = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

        $mentorForm = [
            'user_id'   => isset($_POST['user_id']) && is_string($_POST['user_id']) ? trim($_POST['user_id']) : '',
            'specialty' => isset($_POST['specialty']) && is_string($_POST['specialty']) ? trim($_POST['specialty']) : '',
            'bio'       => isset($_POST['bio']) && is_string($_POST['bio']) ? trim($_POST['bio']) : '',
            'is_active' => $isActive,
        ];

        if ($action === 'add_mentor') {
            $targetUserId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($targetUserId === false || $targetUserId === null) {
                $mentorErrors[] = 'Please select an existing member account.';
            } else {
                $uStmt = $db->prepare("SELECT `id`, `full_name` FROM `users` WHERE `id` = ? LIMIT 1");
                $uStmt->execute([(int)$targetUserId]);
                $targetUser = $uStmt->fetch();
                if (!$targetUser) {
                    $mentorErrors[] = 'Selected user account does not exist.';
                } elseif (fetchMentorByUserId($db, (int)$targetUserId) !== null) {
                    $mentorErrors[] = 'That user already has a mentor profile. Use Edit to update it.';
                }
            }

            if ($mentorErrors === []) {
                $ins = $db->prepare("
                    INSERT INTO `mentors` (`user_id`, `specialty`, `bio`, `is_active`, `managed_by`)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $ins->execute([
                    (int)$targetUserId,
                    $validation['data']['specialty'],
                    $validation['data']['bio'],
                    $isActive,
                    $admin['id'],
                ]);
                setFlash('success', 'Added ' . $targetUser['full_name'] . ' to the mentor directory.');
                redirect('admin_community.php');
            }
        } else {
            $mentorIdVal = filter_var($_POST['mentor_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($mentorIdVal === false || $mentorIdVal === null) {
                renderErrorPage(400, 'Invalid mentor', 'A valid mentor ID is required.');
            }
            $existingMentor = fetchMentorById($db, (int)$mentorIdVal);
            if ($existingMentor === null) {
                renderErrorPage(404, 'Mentor not found', 'The requested mentor profile does not exist.');
            }
            $editingMentorId = (int)$mentorIdVal;
            $mentorForm['user_id'] = (string)$existingMentor['user_id'];

            if ($mentorErrors === []) {
                $upd = $db->prepare("
                    UPDATE `mentors`
                    SET `specialty` = ?, `bio` = ?, `is_active` = ?, `managed_by` = ?
                    WHERE `id` = ?
                ");
                $upd->execute([
                    $validation['data']['specialty'],
                    $validation['data']['bio'],
                    $isActive,
                    $admin['id'],
                    $editingMentorId,
                ]);
                setFlash('success', 'Updated mentor profile for ' . $existingMentor['full_name'] . '.');
                redirect('admin_community.php');
            }
        }
    } else {
        renderErrorPage(400, 'Invalid action', 'Unsupported community administration action.');
    }
} elseif (isset($_GET['edit_mentor'])) {
    $mId = filter_var($_GET['edit_mentor'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($mId === false || $mId === null) {
        renderErrorPage(400, 'Invalid mentor', 'A valid mentor ID is required.');
    }
    $existingMentor = fetchMentorById($db, (int)$mId);
    if ($existingMentor === null) {
        renderErrorPage(404, 'Mentor not found', 'The requested mentor profile does not exist.');
    }
    $editingMentorId = (int)$existingMentor['id'];
    $mentorForm = [
        'user_id'   => (string)$existingMentor['user_id'],
        'specialty' => (string)$existingMentor['specialty'],
        'bio'       => (string)$existingMentor['bio'],
        'is_active' => (int)$existingMentor['is_active'],
    ];
}

$mentors = fetchAllMentorsForAdmin($db);
$candidateUsers = fetchUsersWithoutMentorProfile($db);
$threads = fetchAllThreadsForAdmin($db);
$replies = fetchAllRepliesForAdmin($db, 50);

$flashes = takeFlashes();
$adminTab = 'community';

require_once TEMPLATES_DIR . '/layout/header.php';
?>

<main id="main-content" class="section section-bg-light admin-page">
  <div class="container">
    <?php require TEMPLATES_DIR . '/layout/admin_nav.php'; ?>
    <?php require TEMPLATES_DIR . '/layout/flash.php'; ?>

    <!-- SECTION 1: MENTOR ELIGIBILITY & DIRECTORY -->
    <div class="admin-grid" style="margin-bottom: 28px;">
      <div class="dash-card">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('user-check', '', 18); ?></span>
              <span><?php echo $editingMentorId !== null ? 'Edit Mentor Profile' : 'Add Mentor'; ?></span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Mentor eligibility is managed independently of administrator privileges.
            </p>
          </div>
          <?php if ($editingMentorId !== null): ?>
            <a href="admin_community.php" class="btn btn-secondary btn-sm">Cancel</a>
          <?php endif; ?>
        </div>

        <?php if (!empty($mentorErrors)): ?>
          <div class="alert alert-error" role="alert" data-mentor-errors="1">
            <div>
              <strong>Please fix the following:</strong>
              <ul>
                <?php foreach ($mentorErrors as $err): ?>
                  <li><?php echo e($err); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($editingMentorId === null && empty($candidateUsers)): ?>
          <div class="empty-state">
            <p>All registered accounts already have mentor profiles. You can edit or toggle eligibility in the directory table.</p>
          </div>
        <?php else: ?>
          <form action="admin_community.php" method="POST" id="mentorForm">
            <?php echo csrfField(); ?>
            <input type="hidden" name="admin_action" value="<?php echo $editingMentorId !== null ? 'update_mentor' : 'add_mentor'; ?>">
            <?php if ($editingMentorId !== null): ?>
              <input type="hidden" name="mentor_id" value="<?php echo $editingMentorId; ?>">
            <?php else: ?>
              <div class="form-group">
                <label for="mentor_user_id" class="form-label">User Account <span class="required">*</span></label>
                <select id="mentor_user_id" name="user_id" class="form-select" required>
                  <option value="">Select a registered member...</option>
                  <?php foreach ($candidateUsers as $cand): ?>
                    <option value="<?php echo (int)$cand['id']; ?>" <?php echo ((string)$mentorForm['user_id'] === (string)$cand['id']) ? 'selected' : ''; ?>>
                      <?php echo e($cand['full_name']); ?> (@<?php echo e($cand['username']); ?> &bull; <?php echo e($cand['role']); ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
            <?php endif; ?>

            <div class="form-group">
              <label for="mentor_specialty" class="form-label">Specialty <span class="required">*</span></label>
              <input type="text" id="mentor_specialty" name="specialty" class="form-input" minlength="<?php echo MENTOR_SPECIALTY_MIN; ?>" maxlength="<?php echo MENTOR_SPECIALTY_MAX; ?>" placeholder="e.g. Python, Django & Web Deployment" required value="<?php echo e($mentorForm['specialty']); ?>">
            </div>

            <div class="form-group">
              <label for="mentor_bio" class="form-label">Mentor Bio <span class="required">*</span></label>
              <textarea id="mentor_bio" name="bio" class="form-input" rows="3" minlength="<?php echo MENTOR_BIO_MIN; ?>" maxlength="<?php echo MENTOR_BIO_MAX; ?>" placeholder="Brief mentorship background and how this mentor helps learners..." required><?php echo e($mentorForm['bio']); ?></textarea>
            </div>

            <div class="form-group">
              <label class="form-check">
                <input type="checkbox" name="is_active" value="1" <?php echo (int)$mentorForm['is_active'] === 1 ? 'checked' : ''; ?>>
                <span>Active in mentor directory (accepting new mentorship requests)</span>
              </label>
            </div>

            <button type="submit" class="btn btn-primary btn-block">
              <?php echo $editingMentorId !== null ? 'Save Mentor Changes' : 'Add to Mentor Directory'; ?>
            </button>
          </form>
        <?php endif; ?>
      </div>

      <div class="dash-card">
        <div class="dash-card-header">
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('users', '', 18); ?></span>
            <span>Mentor Directory</span>
          </h2>
          <span class="pill-badge"><?php echo count($mentors); ?> mentor<?php echo count($mentors) === 1 ? '' : 's'; ?></span>
        </div>

        <?php if (empty($mentors)): ?>
          <div class="empty-state">
            <p>No mentors have been configured yet. Select a user account in the form to add the first active mentor.</p>
          </div>
        <?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Mentor</th>
                  <th>Specialty &amp; Bio</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($mentors as $m): ?>
                  <?php $isActiveMentor = (int)$m['is_active'] === 1; ?>
                  <tr data-admin-mentor="<?php echo (int)$m['id']; ?>" data-mentor-active="<?php echo $isActiveMentor ? '1' : '0'; ?>">
                    <td>
                      <strong><?php echo e($m['full_name']); ?></strong>
                      <div class="cell-sub">@<?php echo e($m['username']); ?> &bull; Role: <?php echo e($m['role']); ?></div>
                    </td>
                    <td>
                      <strong><?php echo e($m['specialty']); ?></strong>
                      <div class="cell-sub"><?php echo e($m['bio']); ?></div>
                    </td>
                    <td>
                      <span class="status-pill <?php echo $isActiveMentor ? 'status-open' : 'status-closed'; ?>">
                        <?php echo $isActiveMentor ? 'Active' : 'Inactive'; ?>
                      </span>
                    </td>
                    <td>
                      <div class="admin-row-actions">
                        <a href="admin_community.php?edit_mentor=<?php echo (int)$m['id']; ?>" class="btn btn-secondary btn-sm">Edit</a>
                        <form action="admin_community.php" method="POST" style="display: inline;">
                          <?php echo csrfField(); ?>
                          <input type="hidden" name="mentor_id" value="<?php echo (int)$m['id']; ?>">
                          <input type="hidden" name="admin_action" value="<?php echo $isActiveMentor ? 'deactivate_mentor' : 'activate_mentor'; ?>">
                          <button type="submit" class="btn btn-sm <?php echo $isActiveMentor ? 'btn-outline-primary' : 'btn-primary'; ?>">
                            <?php echo $isActiveMentor ? 'Deactivate' : 'Activate'; ?>
                          </button>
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

    <!-- SECTION 2: DISCUSSION THREAD MODERATION -->
    <div class="dash-card" style="margin-bottom: 24px;">
      <div class="dash-card-header">
        <div>
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('shield', '', 18); ?></span>
            <span>Discussion Threads Moderation</span>
          </h2>
          <p class="cell-sub" style="margin-top: 4px;">
            Hiding a thread removes it from member lists, counts, and direct links while preserving the original record.
          </p>
        </div>
        <span class="pill-badge"><?php echo count($threads); ?> total</span>
      </div>

      <?php if (empty($threads)): ?>
        <div class="empty-state">
          <p>No discussion threads have been created by members yet.</p>
        </div>
      <?php else: ?>
        <div class="table-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th>Thread</th>
                <th>Author</th>
                <th class="num">Replies</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($threads as $t): ?>
                <?php $hidden = (int)$t['is_hidden'] === 1; ?>
                <tr data-admin-thread="<?php echo (int)$t['id']; ?>" data-thread-hidden="<?php echo $hidden ? '1' : '0'; ?>">
                  <td>
                    <a href="community_thread.php?id=<?php echo (int)$t['id']; ?>" style="font-weight: 700;">
                      <?php echo e($t['title']); ?>
                    </a>
                    <div class="cell-sub"><?php echo e(date('M j, Y g:i A', strtotime((string)$t['created_at']))); ?></div>
                  </td>
                  <td>
                    <?php echo e($t['author_name']); ?>
                    <div class="cell-sub">@<?php echo e($t['author_username']); ?></div>
                  </td>
                  <td class="num">
                    <?php echo (int)$t['visible_replies']; ?> visible
                    <?php if ((int)$t['hidden_replies'] > 0): ?>
                      <div class="cell-sub"><?php echo (int)$t['hidden_replies']; ?> hidden</div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="status-pill <?php echo $hidden ? 'status-absent' : 'status-open'; ?>">
                      <?php echo $hidden ? 'Hidden' : 'Visible'; ?>
                    </span>
                  </td>
                  <td>
                    <div class="admin-row-actions">
                      <a href="community_thread.php?id=<?php echo (int)$t['id']; ?>" class="btn btn-secondary btn-sm">Open</a>
                      <form action="admin_community.php" method="POST" style="display: inline;">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="thread_id" value="<?php echo (int)$t['id']; ?>">
                        <input type="hidden" name="admin_action" value="<?php echo $hidden ? 'restore_thread' : 'hide_thread'; ?>">
                        <button type="submit" class="btn btn-sm <?php echo $hidden ? 'btn-primary' : 'btn-danger'; ?>">
                          <?php echo $hidden ? 'Restore' : 'Hide'; ?>
                        </button>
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

    <!-- SECTION 3: INDIVIDUAL REPLY MODERATION -->
    <div class="dash-card">
      <div class="dash-card-header">
        <div>
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('folder', '', 18); ?></span>
            <span>Recent Replies Moderation</span>
          </h2>
          <p class="cell-sub" style="margin-top: 4px;">
            Hide or restore individual replies without deleting them from the database.
          </p>
        </div>
        <span class="pill-badge"><?php echo count($replies); ?> shown</span>
      </div>

      <?php if (empty($replies)): ?>
        <div class="empty-state">
          <p>No replies have been posted yet.</p>
        </div>
      <?php else: ?>
        <div class="table-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th>Reply</th>
                <th>Thread</th>
                <th>Author</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($replies as $r): ?>
                <?php $hiddenR = (int)$r['is_hidden'] === 1; ?>
                <tr data-admin-reply="<?php echo (int)$r['id']; ?>" data-reply-hidden="<?php echo $hiddenR ? '1' : '0'; ?>">
                  <td>
                    <div><?php echo e(communityExcerpt((string)$r['body'], 140)); ?></div>
                    <div class="cell-sub"><?php echo e(date('M j, Y g:i A', strtotime((string)$r['created_at']))); ?></div>
                  </td>
                  <td>
                    <a href="community_thread.php?id=<?php echo (int)$r['thread_id']; ?>"><?php echo e($r['thread_title']); ?></a>
                  </td>
                  <td>
                    <?php echo e($r['author_name']); ?>
                    <div class="cell-sub">@<?php echo e($r['author_username']); ?></div>
                  </td>
                  <td>
                    <span class="status-pill <?php echo $hiddenR ? 'status-absent' : 'status-open'; ?>">
                      <?php echo $hiddenR ? 'Hidden' : 'Visible'; ?>
                    </span>
                  </td>
                  <td>
                    <form action="admin_community.php" method="POST" style="display: inline;">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="reply_id" value="<?php echo (int)$r['id']; ?>">
                      <input type="hidden" name="admin_action" value="<?php echo $hiddenR ? 'restore_reply' : 'hide_reply'; ?>">
                      <button type="submit" class="btn btn-sm <?php echo $hiddenR ? 'btn-primary' : 'btn-danger'; ?>">
                        <?php echo $hiddenR ? 'Restore' : 'Hide'; ?>
                      </button>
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
