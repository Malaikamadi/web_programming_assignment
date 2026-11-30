<?php
/**
 * Admin: publish, edit, repair legacy dates, close registration, reopen, or cancel workshops.
 * Every request (GET and POST) is protected by requireAdmin().
 * Existing registrations and attendance records are always preserved.
 */

$pageTitle = "Manage Workshops | Admin";
require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/workshops.php';

$admin = requireAdmin();
$db = getDBConnection();

function adminFieldLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

$errors = [];
$editingId = null;
$editingWorkshop = null;
$form = [
    'title'       => '',
    'description' => '',
    'starts_at'   => '',
    'location'    => '',
    'instructor'  => '',
    'status'      => WORKSHOP_STATUS_UPCOMING,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    // Default missing workshop_action to 'create' to keep form submissions backwards-compatible.
    $action = isset($_POST['workshop_action']) && is_string($_POST['workshop_action']) && trim($_POST['workshop_action']) !== ''
        ? trim($_POST['workshop_action'])
        : 'create';

    if (in_array($action, ['close', 'cancel', 'reopen'], true)) {
        $workshopId = filter_var($_POST['workshop_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($workshopId === false || $workshopId === null) {
            renderErrorPage(400, 'Invalid workshop', 'A valid workshop ID is required.');
        }

        $existing = fetchWorkshopById($db, (int)$workshopId);
        if ($existing === null) {
            renderErrorPage(404, 'Workshop not found', 'The requested workshop does not exist.');
        }

        if ($action === 'reopen') {
            if (empty($existing['starts_at'])) {
                setFlash('error', 'Cannot reopen registration for "' . $existing['title'] . '" until a structured start date is set. Edit the workshop below to add a future start date.');
                redirect('admin_workshops.php?edit=' . (int)$existing['id']);
            }
            if ((int)$existing['is_future'] !== 1) {
                setFlash('error', 'Cannot reopen registration for "' . $existing['title'] . '" because its scheduled start time is in the past. Edit the workshop to set a future start date.');
                redirect('admin_workshops.php?edit=' . (int)$existing['id']);
            }
            $upd = $db->prepare("UPDATE `workshops` SET `status` = ? WHERE `id` = ?");
            $upd->execute([WORKSHOP_STATUS_UPCOMING, (int)$existing['id']]);
            setFlash('success', 'Reopened registration for "' . $existing['title'] . '". Existing registrations were preserved.');
            redirect('admin_workshops.php');
        }

        $targetStatus = $action === 'cancel' ? WORKSHOP_STATUS_CANCELLED : WORKSHOP_STATUS_CLOSED;
        $upd = $db->prepare("UPDATE `workshops` SET `status` = ? WHERE `id` = ?");
        $upd->execute([$targetStatus, (int)$existing['id']]);

        if ($targetStatus === WORKSHOP_STATUS_CANCELLED) {
            setFlash('success', 'Workshop "' . $existing['title'] . '" marked as Cancelled. Existing registrations and attendance records were preserved.');
        } else {
            setFlash('success', 'Registration closed for "' . $existing['title'] . '". Existing registrations and attendance records were preserved.');
        }
        redirect('admin_workshops.php');
    }

    if ($action !== 'create' && $action !== 'update') {
        renderErrorPage(400, 'Invalid action', 'Unsupported workshop management action.');
    }

    if ($action === 'update') {
        $workshopId = filter_var($_POST['workshop_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($workshopId === false || $workshopId === null) {
            renderErrorPage(400, 'Invalid workshop', 'A valid workshop ID is required to edit.');
        }
        $existing = fetchWorkshopById($db, (int)$workshopId);
        if ($existing === null) {
            renderErrorPage(404, 'Workshop not found', 'The requested workshop does not exist.');
        }
        $editingWorkshop = $existing;
        $editingId = (int)$existing['id'];
    }

    foreach (['title', 'description', 'starts_at', 'location', 'instructor'] as $field) {
        $value = $_POST[$field] ?? '';
        $form[$field] = is_string($value) ? trim($value) : '';
    }

    if ($action === 'update') {
        $postedStatus = isset($_POST['status']) && is_string($_POST['status'])
            ? trim($_POST['status'])
            : (string)$editingWorkshop['status'];
        $form['status'] = $postedStatus;
        if (!array_key_exists($postedStatus, WORKSHOP_STATUSES)) {
            $errors[] = 'Please choose a valid workshop status.';
        }
    } else {
        $form['status'] = WORKSHOP_STATUS_UPCOMING;
    }

    $limits = ['title' => 150, 'location' => 120, 'instructor' => 100, 'description' => 2000];
    $labels = ['title' => 'Title', 'location' => 'Location', 'instructor' => 'Lead instructor', 'description' => 'Description'];
    foreach ($limits as $field => $max) {
        if ($form[$field] === '') {
            $errors[] = "{$labels[$field]} is required.";
        } elseif (adminFieldLength($form[$field]) > $max) {
            $errors[] = "{$labels[$field]} must be {$max} characters or fewer.";
        }
    }

    $startsAt = null;
    if ($action === 'create') {
        $startsAt = parseWorkshopStartInput($form['starts_at']);
        if ($startsAt === null) {
            $errors[] = 'Start date and time is required and must be a valid date.';
        } elseif ($startsAt <= new DateTime()) {
            $errors[] = 'Start date and time must be in the future.';
        }
    } else {
        if ($form['starts_at'] !== '') {
            $startsAt = parseWorkshopStartInput($form['starts_at']);
            if ($startsAt === null) {
                $errors[] = 'Start date and time must be a valid date.';
            }
        } else {
            // Allow keeping starts_at NULL only when closing/cancelling a legacy undated workshop.
            $legacyUndated = empty($editingWorkshop['starts_at']);
            if (!$legacyUndated || $form['status'] === WORKSHOP_STATUS_UPCOMING) {
                $errors[] = 'Start date and time is required to schedule or open a workshop.';
            }
        }
    }

    if (empty($errors)) {
        if ($action === 'create') {
            $insert = $db->prepare("
                INSERT INTO `workshops`
                  (`title`, `description`, `scheduled_date`, `starts_at`, `location`, `instructor`, `status`, `created_by`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insert->execute([
                $form['title'],
                $form['description'],
                $startsAt->format('l, j F Y, g:i A'),
                $startsAt->format('Y-m-d H:i:s'),
                $form['location'],
                $form['instructor'],
                WORKSHOP_STATUS_UPCOMING,
                $admin['id'],
            ]);

            setFlash('success', 'Workshop "' . $form['title'] . '" published. It now appears in the public catalogue.');
            redirect('admin_workshops.php');
        }

        $startsAtSql = $startsAt instanceof DateTime ? $startsAt->format('Y-m-d H:i:s') : null;
        $scheduledDateLabel = $startsAt instanceof DateTime
            ? $startsAt->format('l, j F Y, g:i A')
            : (string)$editingWorkshop['scheduled_date'];

        $update = $db->prepare("
            UPDATE `workshops`
            SET `title` = ?, `description` = ?, `scheduled_date` = ?, `starts_at` = ?,
                `location` = ?, `instructor` = ?, `status` = ?
            WHERE `id` = ?
        ");
        $update->execute([
            $form['title'],
            $form['description'],
            $scheduledDateLabel,
            $startsAtSql,
            $form['location'],
            $form['instructor'],
            $form['status'],
            $editingId,
        ]);

        $repairedLegacy = empty($editingWorkshop['starts_at']) && $startsAtSql !== null;
        if ($repairedLegacy) {
            setFlash('success', 'Workshop "' . $form['title'] . '" updated and its structured start date was repaired. Existing registrations were preserved.');
        } else {
            setFlash('success', 'Workshop "' . $form['title'] . '" updated. Existing registrations and attendance records were preserved.');
        }
        redirect('admin_workshops.php');
    }
} elseif (isset($_GET['edit'])) {
    $editIdVal = filter_var($_GET['edit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($editIdVal === false || $editIdVal === null) {
        renderErrorPage(400, 'Invalid workshop', 'A valid workshop ID is required to edit.');
    }
    $existing = fetchWorkshopById($db, (int)$editIdVal);
    if ($existing === null) {
        renderErrorPage(404, 'Workshop not found', 'The requested workshop does not exist.');
    }
    $editingWorkshop = $existing;
    $editingId = (int)$existing['id'];
    $form = [
        'title'       => (string)$existing['title'],
        'description' => (string)$existing['description'],
        'starts_at'   => formatWorkshopStartForInput($existing['starts_at'] !== null ? (string)$existing['starts_at'] : null),
        'location'    => (string)$existing['location'],
        'instructor'  => (string)$existing['instructor'],
        'status'      => array_key_exists((string)$existing['status'], WORKSHOP_STATUSES)
            ? (string)$existing['status']
            : WORKSHOP_STATUS_UPCOMING,
    ];
}

$workshops = $db->query("
    SELECT w.`id`, w.`title`, w.`scheduled_date`, w.`starts_at`, w.`location`, w.`status`,
           COUNT(r.`id`) AS `registrations`,
           COALESCE(SUM(r.`status` = 'attended'), 0) AS `attended`,
           (" . OPEN_WORKSHOP_SQL . ") AS `is_open`,
           (w.`starts_at` IS NOT NULL AND w.`starts_at` > NOW()) AS `is_future`
    FROM `workshops` w
    LEFT JOIN `workshop_registrations` r ON r.`workshop_id` = w.`id`
    GROUP BY w.`id`, w.`title`, w.`scheduled_date`, w.`starts_at`, w.`location`, w.`status`
    ORDER BY (w.`starts_at` IS NULL) ASC, w.`starts_at` DESC, w.`id` DESC
")->fetchAll();

$flashes = takeFlashes();
$adminTab = 'workshops';
$minStart = (new DateTime('+1 hour'))->format('Y-m-d\TH:i');

require_once TEMPLATES_DIR . '/layout/header.php';
?>

<main id="main-content" class="section section-bg-light admin-page">
  <div class="container">
    <?php require TEMPLATES_DIR . '/layout/admin_nav.php'; ?>

    <?php require TEMPLATES_DIR . '/layout/flash.php'; ?>

    <div class="admin-grid">
      <!-- Publish or Edit Workshop -->
      <div class="dash-card">
        <div class="dash-card-header">
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon($editingId !== null ? 'edit' : 'calendar', '', 18); ?></span>
            <span><?php echo $editingId !== null ? 'Edit Workshop' : 'Publish a Workshop'; ?></span>
          </h2>
          <?php if ($editingId !== null): ?>
            <a href="admin_workshops.php" class="btn btn-secondary btn-sm">Cancel Edit</a>
          <?php endif; ?>
        </div>

        <?php if ($editingWorkshop !== null && empty($editingWorkshop['starts_at'])): ?>
          <div class="alert alert-info" role="status">
            <div>
              <strong>Legacy date repair:</strong> Original free-text date is
              <code><?php echo e((string)$editingWorkshop['scheduled_date']); ?></code>.
              Set a structured start date and time below to make this workshop eligible for registration.
            </div>
          </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-error" role="alert" data-workshop-errors="1">
            <div>
              <strong>Please fix the following:</strong>
              <ul>
                <?php foreach ($errors as $error): ?>
                  <li><?php echo e($error); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
        <?php endif; ?>

        <form action="admin_workshops.php" method="POST" id="publishWorkshopForm">
          <?php echo csrfField(); ?>
          <input type="hidden" name="workshop_action" value="<?php echo $editingId !== null ? 'update' : 'create'; ?>">
          <?php if ($editingId !== null): ?>
            <input type="hidden" name="workshop_id" value="<?php echo $editingId; ?>">
          <?php endif; ?>

          <div class="form-group">
            <label for="title" class="form-label">Title <span class="required">*</span></label>
            <input type="text" id="title" name="title" class="form-input" maxlength="150" required value="<?php echo e($form['title']); ?>">
          </div>

          <div class="form-group">
            <label for="description" class="form-label">Description <span class="required">*</span></label>
            <textarea id="description" name="description" class="form-input" rows="4" maxlength="2000" required><?php echo e($form['description']); ?></textarea>
          </div>

          <div class="form-group">
            <label for="starts_at" class="form-label">
              Starts at (Freetown time)<?php echo $editingId === null || $form['status'] === WORKSHOP_STATUS_UPCOMING ? ' <span class="required">*</span>' : ''; ?>
            </label>
            <input
              type="datetime-local"
              id="starts_at"
              name="starts_at"
              class="form-input"
              <?php if ($editingId === null): ?>min="<?php echo e($minStart); ?>" required<?php endif; ?>
              value="<?php echo e($form['starts_at']); ?>"
            >
          </div>

          <div class="form-group">
            <label for="instructor" class="form-label">Lead instructor <span class="required">*</span></label>
            <input type="text" id="instructor" name="instructor" class="form-input" maxlength="100" required value="<?php echo e($form['instructor']); ?>">
          </div>

          <div class="form-group">
            <label for="location" class="form-label">Location <span class="required">*</span></label>
            <input type="text" id="location" name="location" class="form-input" maxlength="120" required value="<?php echo e($form['location']); ?>">
          </div>

          <?php if ($editingId !== null): ?>
            <div class="form-group">
              <label for="workshop_status" class="form-label">Workshop Status <span class="required">*</span></label>
              <select id="workshop_status" name="status" class="form-select" required>
                <?php foreach (WORKSHOP_STATUSES as $stKey => $stLabel): ?>
                  <option value="<?php echo e($stKey); ?>" <?php echo ($form['status'] === $stKey) ? 'selected' : ''; ?>>
                    <?php echo e($stLabel); ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <span class="form-helper">Closing or cancelling stops new registrations while preserving all existing registrations and attendance records.</span>
            </div>
          <?php endif; ?>

          <button type="submit" class="btn btn-primary btn-block">
            <?php echo $editingId !== null ? 'Save Workshop Changes' : 'Publish Workshop'; ?>
          </button>
          <span class="form-helper">
            <?php if ($editingId !== null): ?>
              Editing details or changing status never deletes existing registrations or attendance history.
            <?php else: ?>
              Published workshops are listed as "Upcoming" and are open for registration until they start or are closed.
            <?php endif; ?>
          </span>
        </form>
      </div>

      <!-- All Workshops -->
      <div class="dash-card">
        <div class="dash-card-header">
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('folder', '', 18); ?></span>
            <span>All Workshops</span>
          </h2>
          <span class="pill-badge"><?php echo count($workshops); ?> total</span>
        </div>

        <?php if (empty($workshops)): ?>
          <div class="empty-state">
            <p>No workshops have been published yet. Use the Publish a Workshop form to open registration for your next cohort.</p>
          </div>
        <?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Workshop</th>
                  <th>Date</th>
                  <th>State</th>
                  <th class="num">Registered</th>
                  <th class="num">Attended</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($workshops as $w): ?>
                  <?php
                    $wId = (int)$w['id'];
                    $state = workshopStateMeta($w);
                    $isOpen = (int)$w['is_open'] === 1;
                    $isFuture = (int)$w['is_future'] === 1;
                  ?>
                  <tr data-workshop-row="<?php echo $wId; ?>" data-workshop-status="<?php echo e($w['status']); ?>" data-workshop-state="<?php echo e($state['code']); ?>">
                    <td>
                      <strong><?php echo e($w['title']); ?></strong>
                      <div class="cell-sub"><?php echo e($w['location']); ?></div>
                    </td>
                    <td>
                      <?php echo e(workshopDateLabel($w)); ?>
                      <?php if (empty($w['starts_at'])): ?>
                        <div><span class="status-pill status-warning" title="Legacy date text could not be converted; edit this workshop to set starts_at.">Date needs repair</span></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="status-pill <?php echo e($state['class']); ?>">
                        <?php echo e($state['label']); ?>
                      </span>
                    </td>
                    <td class="num"><?php echo (int)$w['registrations']; ?></td>
                    <td class="num"><?php echo (int)$w['attended']; ?></td>
                    <td>
                      <div class="admin-row-actions">
                        <a href="admin_attendance.php?workshop_id=<?php echo $wId; ?>" class="btn btn-outline-primary btn-sm">Roster</a>
                        <a href="admin_workshops.php?edit=<?php echo $wId; ?>" class="btn btn-secondary btn-sm">
                          <?php echo empty($w['starts_at']) ? 'Repair Date' : 'Edit'; ?>
                        </a>

                        <?php if ($isOpen): ?>
                          <form action="admin_workshops.php" method="POST" style="display: inline;">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="workshop_action" value="close">
                            <input type="hidden" name="workshop_id" value="<?php echo $wId; ?>">
                            <button type="submit" class="btn btn-secondary btn-sm">Close</button>
                          </form>
                        <?php elseif ($isFuture && in_array($w['status'], [WORKSHOP_STATUS_CLOSED, WORKSHOP_STATUS_CANCELLED], true)): ?>
                          <form action="admin_workshops.php" method="POST" style="display: inline;">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="workshop_action" value="reopen">
                            <input type="hidden" name="workshop_id" value="<?php echo $wId; ?>">
                            <button type="submit" class="btn btn-primary btn-sm">Reopen</button>
                          </form>
                        <?php endif; ?>

                        <?php if ($w['status'] !== WORKSHOP_STATUS_CANCELLED): ?>
                          <form action="admin_workshops.php" method="POST" style="display: inline;">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="workshop_action" value="cancel">
                            <input type="hidden" name="workshop_id" value="<?php echo $wId; ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                          </form>
                        <?php endif; ?>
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
  </div>
</main>

<?php require_once TEMPLATES_DIR . '/layout/footer.php'; ?>
