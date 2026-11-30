<?php
/**
 * Admin-Only Engagement & Workshop Participation CSV Export (Milestone 5).
 * Protected by requireAdmin() before any headers or body are emitted.
 * Uses the exact same filter normalisation and database queries as admin_reports.php.
 * Excludes private mentorship messages and unnecessary member personal data.
 */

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

$filenameDate = date('Y-m-d');
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="djangogirls_sl_engagement_report_' . $filenameDate . '.csv"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');

$out = fopen('php://output', 'wb');
if ($out === false) {
    http_response_code(500);
    exit("Unable to generate CSV export.\n");
}

$writeRow = static function (array $cells) use ($out): void {
    $safe = array_map('csvSafeCell', $cells);
    fputcsv($out, $safe, ',', '"', '');
};

// Report metadata & explicitly defined time window
$writeRow(['Report', 'Django Girls Sierra Leone - Engagement & Participation Report']);
$writeRow(['Generated At', $meta['generated_at'] . ' (' . $meta['timezone'] . ')']);
$writeRow(['Activity Time Window', $meta['window_label']]);
$writeRow(['Activity Window Range', $meta['window_range']]);
$writeRow(['Workshop Status Filter', $meta['workshop_status_label']]);
$writeRow([]);

// Section 1: Engagement Metrics (aggregates only; no PII or private mentorship messages)
$writeRow(['Section', 'Metric', 'Value', 'Notes']);
$writeRow(['Member Accounts', 'Total Accounts', $eng['total_accounts'], 'All registered accounts']);
$writeRow(['Member Accounts', 'Active Accounts', $eng['active_accounts'], 'Accounts currently able to sign in']);
$writeRow(['Member Accounts', 'Suspended Accounts', $eng['suspended_accounts'], 'Accounts currently suspended (history preserved)']);
$writeRow(['Member Activity', 'Member Sign-ins', $eng['signed_in_members'], 'Members with last_login inside ' . $meta['window_label']]);
$writeRow(['Member Activity', 'Member Sign-in Rate', formatRate($eng['signin_rate']), 'Signed-in members / Total accounts']);
$writeRow(['Member Activity', 'New Member Accounts', $eng['new_members'], 'Accounts created inside ' . $meta['window_label']]);
$writeRow(['Community Forum', 'Visible Forum Threads', $eng['visible_threads'], 'Excludes hidden threads']);
$writeRow(['Community Forum', 'Visible Forum Replies', $eng['visible_replies'], 'Excludes hidden replies and replies in hidden threads']);
$writeRow(['Mentorship', 'Active Mentors', $eng['active_mentors'], 'Active mentors with active user accounts']);
$writeRow(['Mentorship', 'Mentorship Requests (Total)', $eng['mentorship_total'], 'Aggregate count inside ' . $meta['window_label'] . ' (private messages excluded)']);
$writeRow(['Mentorship', 'Mentorship Requests (Pending)', $eng['mentorship_pending'], 'Pending inside ' . $meta['window_label']]);
$writeRow(['Mentorship', 'Mentorship Requests (Accepted)', $eng['mentorship_accepted'], 'Accepted inside ' . $meta['window_label']]);
$writeRow(['Mentorship', 'Mentorship Requests (Declined)', $eng['mentorship_declined'], 'Declined inside ' . $meta['window_label']]);
$writeRow(['Mentorship', 'Mentorship Acceptance Rate', formatRate($eng['mentorship_acceptance_rate']), 'Accepted / (Accepted + Declined)']);
$writeRow([]);

// Section 2: Per-Workshop Participation Breakdown
$writeRow(['Per-Workshop Participation Breakdown']);
$writeRow([
    'Workshop ID',
    'Title',
    'Date Label',
    'Location',
    'Status',
    'State',
    'Registrations',
    'Attended',
    'Absent',
    'Pending',
    'Attendance Rate',
]);

if (empty($ws['rows'])) {
    $writeRow(['', 'No workshops match the selected filter (' . $meta['workshop_status_label'] . ').', '', '', '', '', 0, 0, 0, 0, 'N/A']);
} else {
    foreach ($ws['rows'] as $row) {
        $regCount = (int)$row['registrations'];
        $attCount = (int)$row['attended'];
        $absCount = (int)$row['absent'];
        $penCount = (int)$row['pending'];
        $state = workshopStateMeta($row);
        $writeRow([
            (int)$row['id'],
            (string)$row['title'],
            workshopDateLabel($row),
            (string)$row['location'],
            (string)$row['status'],
            $state['label'],
            $regCount,
            $attCount,
            $absCount,
            $penCount,
            formatRate(attendanceRate($attCount, $regCount)),
        ]);
    }

    $writeRow([
        '',
        'Totals',
        '',
        '',
        $meta['workshop_status_label'],
        '',
        $ws['total_registrations'],
        $ws['total_attended'],
        $ws['total_absent'],
        $ws['total_pending'],
        formatRate($ws['overall_rate']),
    ]);
}

fclose($out);
exit;
