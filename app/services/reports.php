<?php
/**
 * Shared engagement & workshop participation reporting helpers (Milestone 5).
 * Used identically by admin_reports.php and admin_reports_export.php so on-screen
 * aggregates and CSV exports always match. Never queries private mentorship messages
 * or member contact details.
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}

require_once __DIR__ . '/../bootstrap.php';
require_once CONFIG_DIR . '/db.php';
require_once __DIR__ . '/workshops.php';

/** Supported activity reporting windows (days, or 'all'). */
const REPORT_WINDOWS = [
    '7'   => 'Last 7 days',
    '30'  => 'Last 30 days',
    '90'  => 'Last 90 days',
    'all' => 'All time',
];

/** Default activity window when none is selected. */
const REPORT_DEFAULT_WINDOW = '30';

/** Supported workshop status filters for the per-workshop breakdown. */
const REPORT_WORKSHOP_STATUS_FILTERS = [
    ''                        => 'All workshop statuses',
    WORKSHOP_STATUS_UPCOMING  => 'Upcoming',
    WORKSHOP_STATUS_CLOSED    => 'Registration Closed',
    WORKSHOP_STATUS_CANCELLED => 'Cancelled',
];

/**
 * Normalise GET filter inputs so both HTML and CSV reports apply identical bounds.
 *
 * @return array{window:string, workshop_status:string}
 */
function normalizeReportFilters(array $input): array
{
    $window = isset($input['window']) && is_string($input['window'])
        ? trim($input['window'])
        : REPORT_DEFAULT_WINDOW;
    if (!array_key_exists($window, REPORT_WINDOWS)) {
        $window = REPORT_DEFAULT_WINDOW;
    }

    $workshopStatus = isset($input['workshop_status']) && is_string($input['workshop_status'])
        ? trim($input['workshop_status'])
        : '';
    if (!array_key_exists($workshopStatus, REPORT_WORKSHOP_STATUS_FILTERS)) {
        $workshopStatus = '';
    }

    return [
        'window'          => $window,
        'workshop_status' => $workshopStatus,
    ];
}

/**
 * Neutralise leading spreadsheet formula characters in exported CSV text cells.
 * Plain numeric values are returned unchanged.
 *
 * @param mixed $value
 */
function csvSafeCell($value): string
{
    $str = (string)$value;
    if ($str === '' || is_numeric($str)) {
        return $str;
    }
    if (in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Fetch all engagement metrics (for the selected activity time window) and
 * per-workshop participation rows (for the selected workshop status filter).
 */
function fetchEngagementReportData(PDO $db, string $window, string $workshopStatus): array
{
    $filters = normalizeReportFilters([
        'window'          => $window,
        'workshop_status' => $workshopStatus,
    ]);
    $window = $filters['window'];
    $workshopStatus = $filters['workshop_status'];

    // Resolve exact window bounds against MySQL's clock so SQL comparisons match labels.
    if ($window === 'all') {
        $nowSql = (string)$db->query("SELECT NOW()")->fetchColumn();
        $cutoffSql = null;
        $windowRangeLabel = 'All recorded activity through ' . $nowSql;
    } else {
        $days = (int)$window;
        $boundStmt = $db->prepare("SELECT NOW() AS `now_ts`, DATE_SUB(NOW(), INTERVAL ? DAY) AS `start_ts`");
        $boundStmt->bindValue(1, $days, PDO::PARAM_INT);
        $boundStmt->execute();
        $bounds = $boundStmt->fetch();
        $nowSql = (string)($bounds['now_ts'] ?? date('Y-m-d H:i:s'));
        $cutoffSql = (string)($bounds['start_ts'] ?? date('Y-m-d H:i:s', strtotime("-{$days} days")));
        $windowRangeLabel = $cutoffSql . ' to ' . $nowSql;
    }

    // 1. Member accounts & sign-ins inside window
    if ($cutoffSql !== null) {
        $userStmt = $db->prepare("
            SELECT COUNT(*) AS `total_accounts`,
                   COALESCE(SUM(`is_active` = 1), 0) AS `active_accounts`,
                   COALESCE(SUM(`is_active` = 0), 0) AS `suspended_accounts`,
                   COALESCE(SUM(`last_login` IS NOT NULL AND `last_login` >= ?), 0) AS `signed_in_members`,
                   COALESCE(SUM(`created_at` >= ?), 0) AS `new_members`
            FROM `users`
        ");
        $userStmt->execute([$cutoffSql, $cutoffSql]);
    } else {
        $userStmt = $db->query("
            SELECT COUNT(*) AS `total_accounts`,
                   COALESCE(SUM(`is_active` = 1), 0) AS `active_accounts`,
                   COALESCE(SUM(`is_active` = 0), 0) AS `suspended_accounts`,
                   COALESCE(SUM(`last_login` IS NOT NULL), 0) AS `signed_in_members`,
                   COUNT(*) AS `new_members`
            FROM `users`
        ");
    }
    $userRow = $userStmt->fetch() ?: [];

    $totalAccounts = (int)($userRow['total_accounts'] ?? 0);
    $activeAccounts = (int)($userRow['active_accounts'] ?? 0);
    $suspendedAccounts = (int)($userRow['suspended_accounts'] ?? 0);
    $signedInMembers = (int)($userRow['signed_in_members'] ?? 0);
    $newMembers = (int)($userRow['new_members'] ?? 0);
    $signinRate = attendanceRate($signedInMembers, $totalAccounts);

    // 2. Visible forum threads and replies inside window (strictly excluding hidden items)
    if ($cutoffSql !== null) {
        $threadStmt = $db->prepare("
            SELECT COUNT(*)
            FROM `forum_threads`
            WHERE `is_hidden` = 0 AND `created_at` >= ?
        ");
        $threadStmt->execute([$cutoffSql]);
        $visibleThreads = (int)$threadStmt->fetchColumn();

        $replyStmt = $db->prepare("
            SELECT COUNT(*)
            FROM `forum_replies` r
            INNER JOIN `forum_threads` t ON t.`id` = r.`thread_id`
            WHERE r.`is_hidden` = 0 AND t.`is_hidden` = 0 AND r.`created_at` >= ?
        ");
        $replyStmt->execute([$cutoffSql]);
        $visibleReplies = (int)$replyStmt->fetchColumn();
    } else {
        $visibleThreads = (int)$db->query("
            SELECT COUNT(*)
            FROM `forum_threads`
            WHERE `is_hidden` = 0
        ")->fetchColumn();

        $visibleReplies = (int)$db->query("
            SELECT COUNT(*)
            FROM `forum_replies` r
            INNER JOIN `forum_threads` t ON t.`id` = r.`thread_id`
            WHERE r.`is_hidden` = 0 AND t.`is_hidden` = 0
        ")->fetchColumn();
    }

    // 3. Mentorship directory & request counts by status inside window (aggregates only; no messages)
    $activeMentors = (int)$db->query("
        SELECT COUNT(*)
        FROM `mentors` m
        INNER JOIN `users` u ON u.`id` = m.`user_id`
        WHERE m.`is_active` = 1 AND u.`is_active` = 1
    ")->fetchColumn();

    if ($cutoffSql !== null) {
        $mentorStmt = $db->prepare("
            SELECT COUNT(*) AS `total`,
                   COALESCE(SUM(`status` = 'pending'), 0)  AS `pending`,
                   COALESCE(SUM(`status` = 'accepted'), 0) AS `accepted`,
                   COALESCE(SUM(`status` = 'declined'), 0) AS `declined`
            FROM `mentorship_requests`
            WHERE `created_at` >= ?
        ");
        $mentorStmt->execute([$cutoffSql]);
    } else {
        $mentorStmt = $db->query("
            SELECT COUNT(*) AS `total`,
                   COALESCE(SUM(`status` = 'pending'), 0)  AS `pending`,
                   COALESCE(SUM(`status` = 'accepted'), 0) AS `accepted`,
                   COALESCE(SUM(`status` = 'declined'), 0) AS `declined`
            FROM `mentorship_requests`
        ");
    }
    $mentorRow = $mentorStmt->fetch() ?: [];

    $mentorshipTotal = (int)($mentorRow['total'] ?? 0);
    $mentorshipPending = (int)($mentorRow['pending'] ?? 0);
    $mentorshipAccepted = (int)($mentorRow['accepted'] ?? 0);
    $mentorshipDeclined = (int)($mentorRow['declined'] ?? 0);
    $mentorshipDecided = $mentorshipAccepted + $mentorshipDeclined;
    $mentorshipAcceptanceRate = attendanceRate($mentorshipAccepted, $mentorshipDecided);

    // 4. Per-workshop participation breakdown (filtered by workshop_status if provided)
    $workshopParams = [];
    $workshopWhere = '';
    if ($workshopStatus !== '') {
        $workshopWhere = 'WHERE w.`status` = ?';
        $workshopParams[] = $workshopStatus;
    }

    $workshopSql = "
        SELECT w.`id`, w.`title`, w.`scheduled_date`, w.`starts_at`, w.`location`, w.`status`,
               (" . OPEN_WORKSHOP_SQL . ") AS `is_open`,
               COUNT(r.`id`) AS `registrations`,
               COALESCE(SUM(r.`status` = 'registered'), 0) AS `pending`,
               COALESCE(SUM(r.`status` = 'attended'), 0)   AS `attended`,
               COALESCE(SUM(r.`status` = 'absent'), 0)     AS `absent`
        FROM `workshops` w
        LEFT JOIN `workshop_registrations` r ON r.`workshop_id` = w.`id`
        {$workshopWhere}
        GROUP BY w.`id`, w.`title`, w.`scheduled_date`, w.`starts_at`, w.`location`, w.`status`
        ORDER BY (w.`starts_at` IS NULL) ASC, w.`starts_at` DESC, w.`id` DESC
    ";
    $workshopStmt = $db->prepare($workshopSql);
    $workshopStmt->execute($workshopParams);
    $workshopRows = $workshopStmt->fetchAll();

    $totalRegistrations = 0;
    $totalAttended = 0;
    $totalAbsent = 0;
    $totalPending = 0;
    foreach ($workshopRows as $row) {
        $totalRegistrations += (int)$row['registrations'];
        $totalAttended += (int)$row['attended'];
        $totalAbsent += (int)$row['absent'];
        $totalPending += (int)$row['pending'];
    }
    $overallRate = attendanceRate($totalAttended, $totalRegistrations);

    return [
        'filters' => [
            'window'                => $window,
            'window_label'          => REPORT_WINDOWS[$window],
            'window_range'          => $windowRangeLabel,
            'generated_at'          => $nowSql,
            'timezone'              => APP_TIMEZONE,
            'workshop_status'       => $workshopStatus,
            'workshop_status_label' => REPORT_WORKSHOP_STATUS_FILTERS[$workshopStatus],
        ],
        'engagement' => [
            'total_accounts'             => $totalAccounts,
            'active_accounts'            => $activeAccounts,
            'suspended_accounts'         => $suspendedAccounts,
            'signed_in_members'          => $signedInMembers,
            'signin_rate'                => $signinRate,
            'new_members'                => $newMembers,
            'visible_threads'            => $visibleThreads,
            'visible_replies'            => $visibleReplies,
            'visible_forum_total'        => $visibleThreads + $visibleReplies,
            'active_mentors'             => $activeMentors,
            'mentorship_total'           => $mentorshipTotal,
            'mentorship_pending'         => $mentorshipPending,
            'mentorship_accepted'        => $mentorshipAccepted,
            'mentorship_declined'        => $mentorshipDeclined,
            'mentorship_decided'         => $mentorshipDecided,
            'mentorship_acceptance_rate' => $mentorshipAcceptanceRate,
            'has_window_activity'        => ($signedInMembers + $visibleThreads + $visibleReplies + $mentorshipTotal) > 0,
        ],
        'workshops' => [
            'rows'                => $workshopRows,
            'total_workshops'     => count($workshopRows),
            'total_registrations' => $totalRegistrations,
            'total_attended'      => $totalAttended,
            'total_absent'        => $totalAbsent,
            'total_pending'       => $totalPending,
            'overall_rate'        => $overallRate,
        ],
    ];
}
