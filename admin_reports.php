<?php
/**
 * Admin: Engagement & Workshop Participation Report (Milestone 5).
 * Protected by requireAdmin().
 *
 * Engagement metrics use an explicitly defined activity time window and exclude
 * hidden forum threads/replies as well as private mentorship message text.
 *
 * Attendance Rate = (Attended / Total Registrations) * 100, rounded to 1 decimal place.
 * Zero-denominator rates always display "N/A".
 */

$pageTitle = "Engagement & Participation Report | Admin";
require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/reports.php';

$admin = requireAdmin();
$db = getDBConnection();

$filters = normalizeReportFilters($_GET);
$report = fetchEngagementReportData($db, $filters['window'], $filters['workshop_status']);

$meta = $report['filters'];
$eng = $report['engagement'];
$ws = $report['workshops'];
$rows = $ws['rows'];

$totalWorkshops = $ws['total_workshops'];
$totalRegistrations = $ws['total_registrations'];
$totalAttended = $ws['total_attended'];
$totalAbsent = $ws['total_absent'];
$totalPending = $ws['total_pending'];
$overallRate = $ws['overall_rate'];

$missingDates = dgWorkshopsMissingStartsAt($db);
$hasCustomFilter = ($meta['window'] !== REPORT_DEFAULT_WINDOW || $meta['workshop_status'] !== '');
$exportQuery = http_build_query([
    'window'          => $meta['window'],
    'workshop_status' => $meta['workshop_status'],
]);

$flashes = takeFlashes();
$adminTab = 'reports';

require_once TEMPLATES_DIR . '/layout/header.php';
?>

<main id="main-content" class="section section-bg-light admin-page">
  <div class="container">
    <?php require TEMPLATES_DIR . '/layout/admin_nav.php'; ?>
    <?php require TEMPLATES_DIR . '/layout/flash.php'; ?>

    <!-- Report Filters & Admin-Only CSV Export -->
    <div class="dash-card" style="margin-bottom: 24px;" data-report-window="<?php echo e($meta['window']); ?>">
      <div class="dash-card-header">
        <div>
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('clock', '', 18); ?></span>
            <span>Report Filters &amp; Activity Window</span>
          </h2>
          <p class="cell-sub" style="margin-top: 4px;" data-report-window-label="1">
            <strong>Activity window:</strong> <?php echo e($meta['window_label']); ?>
            (<?php echo e($meta['window_range']); ?> &bull; <?php echo e($meta['timezone']); ?>) &bull;
            <strong>Workshops:</strong> <?php echo e($meta['workshop_status_label']); ?>
          </p>
        </div>
        <a href="admin_reports_export.php?<?php echo e($exportQuery); ?>" class="btn btn-primary btn-sm" data-export-csv="1">
          <span>Export CSV</span>
          <?php echo renderIcon('arrow-up-right', '', 14); ?>
        </a>
      </div>

      <form action="admin_reports.php" method="GET" class="resource-filter-bar" id="reportFilterForm">
        <div class="resource-filter-field" style="max-width: 240px;">
          <label for="report_window" class="form-label">Activity Time Window</label>
          <select id="report_window" name="window" class="form-select">
            <?php foreach (REPORT_WINDOWS as $wKey => $wLabel): ?>
              <option value="<?php echo e((string)$wKey); ?>" <?php echo ($meta['window'] === (string)$wKey) ? 'selected' : ''; ?>>
                <?php echo e($wLabel); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="resource-filter-field" style="max-width: 260px;">
          <label for="report_workshop_status" class="form-label">Workshop Status</label>
          <select id="report_workshop_status" name="workshop_status" class="form-select">
            <?php foreach (REPORT_WORKSHOP_STATUS_FILTERS as $stKey => $stLabel): ?>
              <option value="<?php echo e($stKey); ?>" <?php echo ($meta['workshop_status'] === $stKey) ? 'selected' : ''; ?>>
                <?php echo e($stLabel); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="resource-filter-actions">
          <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
          <?php if ($hasCustomFilter): ?>
            <a href="admin_reports.php" class="btn btn-secondary btn-sm">Reset</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <!-- Community & Platform Engagement Metrics (Scoped to Selected Window) -->
    <div class="dash-card" style="margin-bottom: 24px;">
      <div class="dash-card-header">
        <div>
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('users', '', 18); ?></span>
            <span>Platform Engagement (<?php echo e($meta['window_label']); ?>)</span>
          </h2>
          <p class="cell-sub" style="margin-top: 4px;">
            Counts cover <strong><?php echo e($meta['window_label']); ?></strong> (<?php echo e($meta['window_range']); ?>).
            Hidden forum threads/replies and private mentorship messages are excluded.
          </p>
        </div>
        <span class="pill-badge"><?php echo e($meta['window_label']); ?></span>
      </div>

      <?php if (!$eng['has_window_activity']): ?>
        <div class="alert alert-info" role="status">
          <div>
            <strong>No engagement recorded in this window:</strong>
            No member sign-ins, visible forum posts, or mentorship requests fall inside <strong><?php echo e($meta['window_label']); ?></strong>.
          </div>
        </div>
      <?php endif; ?>

      <div class="overview-stats-grid" style="margin-bottom: 0;">
        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">MEMBER SIGN-INS</span>
            <div class="stat-widget-icon"><?php echo renderIcon('user-check', '', 18); ?></div>
          </div>
          <div class="stat-widget-value" data-engagement-metric="signins"><?php echo $eng['signed_in_members']; ?></div>
          <span class="cell-sub">
            Rate: <strong data-engagement-metric="signin-rate"><?php echo e(formatRate($eng['signin_rate'])); ?></strong>
            of <?php echo $eng['total_accounts']; ?> accounts
            (<?php echo $eng['active_accounts']; ?> active, <?php echo $eng['suspended_accounts']; ?> suspended)
          </span>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">VISIBLE FORUM ACTIVITY</span>
            <div class="stat-widget-icon"><?php echo renderIcon('book-open', '', 18); ?></div>
          </div>
          <div class="stat-widget-value" data-engagement-metric="forum-total"><?php echo $eng['visible_forum_total']; ?></div>
          <span class="cell-sub">
            <strong data-engagement-metric="forum-threads"><?php echo $eng['visible_threads']; ?></strong> threads &bull;
            <strong data-engagement-metric="forum-replies"><?php echo $eng['visible_replies']; ?></strong> replies (hidden excluded)
          </span>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">MENTORSHIP REQUESTS</span>
            <div class="stat-widget-icon"><?php echo renderIcon('heart', '', 18); ?></div>
          </div>
          <div class="stat-widget-value" data-engagement-metric="mentorship-total"><?php echo $eng['mentorship_total']; ?></div>
          <span class="cell-sub">
            <strong data-engagement-metric="mentorship-pending"><?php echo $eng['mentorship_pending']; ?></strong> pending &bull;
            <strong data-engagement-metric="mentorship-accepted"><?php echo $eng['mentorship_accepted']; ?></strong> accepted &bull;
            <strong data-engagement-metric="mentorship-declined"><?php echo $eng['mentorship_declined']; ?></strong> declined
          </span>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">MENTORSHIP ACCEPTANCE</span>
            <div class="stat-widget-icon"><?php echo renderIcon('shield', '', 18); ?></div>
          </div>
          <div class="stat-widget-value" data-engagement-metric="mentorship-acceptance-rate"><?php echo e(formatRate($eng['mentorship_acceptance_rate'])); ?></div>
          <span class="cell-sub">
            Of <?php echo $eng['mentorship_decided']; ?> decided &bull;
            <strong data-engagement-metric="active-mentors"><?php echo $eng['active_mentors']; ?></strong> active mentor<?php echo $eng['active_mentors'] === 1 ? '' : 's'; ?>
          </span>
        </div>
      </div>
    </div>

    <!-- Workshop Participation Summary Cards -->
    <div class="overview-stats-grid">
      <div class="stat-widget">
        <div class="stat-widget-header">
          <span class="stat-widget-label">WORKSHOPS</span>
          <div class="stat-widget-icon"><?php echo renderIcon('calendar', '', 18); ?></div>
        </div>
        <div class="stat-widget-value" data-report-total="workshops"><?php echo $totalWorkshops; ?></div>
        <span class="cell-sub"><?php echo e($meta['workshop_status_label']); ?></span>
      </div>

      <div class="stat-widget">
        <div class="stat-widget-header">
          <span class="stat-widget-label">TOTAL REGISTRATIONS</span>
          <div class="stat-widget-icon"><?php echo renderIcon('users', '', 18); ?></div>
        </div>
        <div class="stat-widget-value" data-report-total="registrations"><?php echo $totalRegistrations; ?></div>
        <span class="cell-sub"><?php echo $totalPending; ?> pending &bull; <?php echo $totalAbsent; ?> absent</span>
      </div>

      <div class="stat-widget">
        <div class="stat-widget-header">
          <span class="stat-widget-label">TOTAL ATTENDED</span>
          <div class="stat-widget-icon"><?php echo renderIcon('check-circle', '', 18); ?></div>
        </div>
        <div class="stat-widget-value" style="color: var(--color-sl-green);" data-report-total="attended"><?php echo $totalAttended; ?></div>
        <span class="cell-sub">Verified by an administrator</span>
      </div>

      <div class="stat-widget">
        <div class="stat-widget-header">
          <span class="stat-widget-label">OVERALL ATTENDANCE RATE</span>
          <div class="stat-widget-icon"><?php echo renderIcon('award', '', 18); ?></div>
        </div>
        <div class="stat-widget-value" data-report-total="rate"><?php echo e(formatRate($overallRate)); ?></div>
        <span class="cell-sub">Attended / Total Registrations</span>
      </div>
    </div>

    <?php if (!empty($missingDates)): ?>
      <div class="alert alert-info" role="status">
        <div>
          <strong>Legacy dates needing repair:</strong>
          <?php echo count($missingDates); ?> workshop<?php echo count($missingDates) === 1 ? '' : 's'; ?> could not be converted from free-text <code>scheduled_date</code> into <code>starts_at</code>. Original text is preserved, and registration stays closed until you <a href="admin_workshops.php">repair the start date in Manage Workshops</a>.
        </div>
      </div>
    <?php endif; ?>

    <!-- Per-Workshop Participation Breakdown -->
    <div class="dash-card">
      <div class="dash-card-header">
        <div>
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('dashboard', '', 18); ?></span>
            <span>Per-Workshop Participation Breakdown</span>
          </h2>
          <p class="cell-sub" style="margin-top: 4px;">
            Attendance rate = Attended &divide; Total Registrations &times; 100. Workshops with zero registrations show <strong>N/A</strong>.
          </p>
        </div>
        <span class="pill-badge">Live DB report</span>
      </div>

      <?php if (empty($rows)): ?>
        <div class="empty-state">
          <?php if ($meta['workshop_status'] !== ''): ?>
            <p>No workshops match the status filter <strong><?php echo e($meta['workshop_status_label']); ?></strong>.</p>
            <a href="admin_reports.php?window=<?php echo e(urlencode($meta['window'])); ?>" class="btn btn-primary btn-sm">Show All Workshops</a>
          <?php else: ?>
            <p>No workshops exist yet. Publish your first workshop to start tracking registrations and attendance rates.</p>
            <a href="admin_workshops.php" class="btn btn-primary btn-sm">Publish a Workshop</a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="table-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th>Workshop</th>
                <th>Date</th>
                <th>State</th>
                <th class="num">Registrations</th>
                <th class="num">Attended</th>
                <th class="num">Absent</th>
                <th class="num">Pending</th>
                <th class="num">Attendance Rate</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $row): ?>
                <?php
                  $regCount = (int)$row['registrations'];
                  $attCount = (int)$row['attended'];
                  $absCount = (int)$row['absent'];
                  $penCount = (int)$row['pending'];
                  $rowRate  = attendanceRate($attCount, $regCount);
                  $state    = workshopStateMeta($row);
                ?>
                <tr data-report-workshop="<?php echo (int)$row['id']; ?>" data-workshop-status="<?php echo e($row['status']); ?>">
                  <td>
                    <strong><?php echo e($row['title']); ?></strong>
                    <div class="cell-sub"><?php echo e($row['location']); ?></div>
                  </td>
                  <td><?php echo e(workshopDateLabel($row)); ?></td>
                  <td>
                    <span class="status-pill <?php echo e($state['class']); ?>">
                      <?php echo e($state['label']); ?>
                    </span>
                  </td>
                  <td class="num" data-col="registrations"><?php echo $regCount; ?></td>
                  <td class="num" data-col="attended"><?php echo $attCount; ?></td>
                  <td class="num" data-col="absent"><?php echo $absCount; ?></td>
                  <td class="num" data-col="pending"><?php echo $penCount; ?></td>
                  <td class="num" data-col="rate"><strong><?php echo e(formatRate($rowRate)); ?></strong></td>
                  <td>
                    <a href="admin_attendance.php?workshop_id=<?php echo (int)$row['id']; ?>" class="btn btn-outline-primary btn-sm">Roster</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr>
                <th colspan="3">Totals</th>
                <th class="num"><?php echo $totalRegistrations; ?></th>
                <th class="num"><?php echo $totalAttended; ?></th>
                <th class="num"><?php echo $totalAbsent; ?></th>
                <th class="num"><?php echo $totalPending; ?></th>
                <th class="num"><?php echo e(formatRate($overallRate)); ?></th>
                <th></th>
              </tr>
            </tfoot>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</main>

<?php require_once TEMPLATES_DIR . '/layout/footer.php'; ?>
