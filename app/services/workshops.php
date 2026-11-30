<?php
/**
 * Workshop, registration and attendance data helpers (shared by member and admin pages).
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}

require_once __DIR__ . '/../bootstrap.php';
require_once CONFIG_DIR . '/db.php';

/** Workshop status constants. */
const WORKSHOP_STATUS_UPCOMING  = 'Upcoming';
const WORKSHOP_STATUS_CLOSED    = 'Closed';
const WORKSHOP_STATUS_CANCELLED = 'Cancelled';

/** Allowed workshop lifecycle statuses manageable by administrators. */
const WORKSHOP_STATUSES = [
    WORKSHOP_STATUS_UPCOMING  => 'Upcoming (Open)',
    WORKSHOP_STATUS_CLOSED    => 'Registration Closed',
    WORKSHOP_STATUS_CANCELLED => 'Cancelled',
];

/** Allowed participation statuses (mirrors the ENUM on workshop_registrations.status). */
const PARTICIPATION_STATUSES = [
    'registered' => 'Registered',
    'attended'   => 'Attended',
    'absent'     => 'Absent',
];

/**
 * SQL condition for a workshop members may register for: published, has a structured
 * start date, and has not started yet. Used by the catalogue AND the registration action.
 * Requires the workshops table to be aliased as `w`.
 */
const OPEN_WORKSHOP_SQL = "w.`status` = 'Upcoming' AND w.`starts_at` IS NOT NULL AND w.`starts_at` > NOW()";

function parseWorkshopStartInput(string $raw): ?DateTime
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        return null;
    }
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
        $candidate = DateTime::createFromFormat('!' . $format, $trimmed);
        if ($candidate instanceof DateTime && $candidate->format($format) === $trimmed) {
            return $candidate;
        }
    }
    return null;
}

function formatWorkshopStartForInput(?string $startsAt): string
{
    if ($startsAt === null || trim($startsAt) === '') {
        return '';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $startsAt);
    return $dt instanceof DateTime ? $dt->format('Y-m-d\TH:i') : '';
}

function workshopStateMeta(array $workshop): array
{
    $status = (string)($workshop['status'] ?? ($workshop['workshop_status'] ?? ''));

    if ($status === WORKSHOP_STATUS_CANCELLED) {
        return ['label' => 'Cancelled', 'class' => 'status-absent', 'code' => 'cancelled'];
    }
    if ($status === WORKSHOP_STATUS_CLOSED) {
        return ['label' => 'Registration Closed', 'class' => 'status-closed', 'code' => 'closed'];
    }
    if ($status === WORKSHOP_STATUS_UPCOMING) {
        if (empty($workshop['starts_at'])) {
            return ['label' => 'Date Needed (Closed)', 'class' => 'status-warning', 'code' => 'date_needed'];
        }
        $isOpen = array_key_exists('is_open', $workshop)
            ? ((int)$workshop['is_open'] === 1)
            : ((int)($workshop['is_future'] ?? 0) === 1);
        if ($isOpen) {
            return ['label' => 'Open', 'class' => 'status-open', 'code' => 'open'];
        }
        return ['label' => 'Closed (started)', 'class' => 'status-closed', 'code' => 'started'];
    }

    return [
        'label' => $status !== '' ? $status : 'Closed',
        'class' => 'status-closed',
        'code'  => 'other',
    ];
}

function fetchWorkshopById(PDO $db, int $workshopId): ?array
{
    $stmt = $db->prepare("
        SELECT w.`id`, w.`title`, w.`description`, w.`scheduled_date`, w.`starts_at`,
               w.`location`, w.`instructor`, w.`status`,
               (" . OPEN_WORKSHOP_SQL . ") AS `is_open`,
               (w.`starts_at` IS NOT NULL AND w.`starts_at` > NOW()) AS `is_future`
        FROM `workshops` w
        WHERE w.`id` = ?
        LIMIT 1
    ");
    $stmt->execute([$workshopId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function workshopDateLabel(array $workshop): string
{
    if (!empty($workshop['starts_at'])) {
        $dt = DateTime::createFromFormat('Y-m-d H:i:s', (string)$workshop['starts_at']);
        if ($dt instanceof DateTime) {
            return $dt->format('l, j F Y') . ' at ' . $dt->format('g:i A');
        }
    }
    $legacy = trim((string)($workshop['scheduled_date'] ?? ''));
    return $legacy !== '' ? $legacy : 'Date to be confirmed';
}

function participationLabel(?string $status): string
{
    return PARTICIPATION_STATUSES[$status ?? ''] ?? 'Not registered';
}

/**
 * Open (upcoming) workshops, each with `my_status` for the given user (null if not registered).
 */
function fetchOpenWorkshops(PDO $db, ?int $userId = null, int $limit = 0): array
{
    $sql = "
        SELECT w.`id`, w.`title`, w.`description`, w.`scheduled_date`, w.`starts_at`,
               w.`location`, w.`instructor`, w.`status`,
               r.`status` AS `my_status`
        FROM `workshops` w
        LEFT JOIN `workshop_registrations` r
               ON r.`workshop_id` = w.`id` AND r.`user_id` = ?
        WHERE " . OPEN_WORKSHOP_SQL . "
        ORDER BY w.`starts_at` ASC, w.`id` ASC
    ";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int)$limit;
    }

    $stmt = $db->prepare($sql);
    $stmt->execute([$userId ?? 0]);
    return $stmt->fetchAll();
}

/**
 * A member's registrations (newest workshop first), with an `is_future` flag computed by MySQL.
 */
function fetchMemberRegistrations(PDO $db, int $userId): array
{
    $stmt = $db->prepare("
        SELECT r.`id`, r.`status`, r.`registered_at`, r.`status_updated_at`,
               w.`id` AS `workshop_id`, w.`title`, w.`scheduled_date`, w.`starts_at`,
               w.`location`, w.`instructor`, w.`status` AS `workshop_status`,
               (w.`starts_at` IS NOT NULL AND w.`starts_at` > NOW()) AS `is_future`
        FROM `workshop_registrations` r
        INNER JOIN `workshops` w ON w.`id` = r.`workshop_id`
        WHERE r.`user_id` = ?
        ORDER BY (w.`starts_at` IS NULL) ASC, w.`starts_at` DESC, r.`registered_at` DESC
    ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/**
 * Per-member participation counts straight from workshop_registrations.
 */
function fetchMemberParticipationCounts(PDO $db, int $userId): array
{
    $stmt = $db->prepare("
        SELECT COUNT(*) AS `total`,
               COALESCE(SUM(`status` = 'registered'), 0) AS `registered`,
               COALESCE(SUM(`status` = 'attended'), 0)   AS `attended`,
               COALESCE(SUM(`status` = 'absent'), 0)     AS `absent`
        FROM `workshop_registrations`
        WHERE `user_id` = ?
    ");
    $stmt->execute([$userId]);
    $row = $stmt->fetch() ?: [];
    return [
        'total'      => (int)($row['total'] ?? 0),
        'registered' => (int)($row['registered'] ?? 0),
        'attended'   => (int)($row['attended'] ?? 0),
        'absent'     => (int)($row['absent'] ?? 0),
    ];
}

/**
 * Attendance rate = attended / all registrations x 100 (one decimal place).
 * Returns null when a workshop has no registrations (displayed as "N/A", never 0% or a division error).
 */
function attendanceRate(int $attended, int $registrations): ?float
{
    if ($registrations <= 0) {
        return null;
    }
    return round($attended / $registrations * 100, 1);
}

function formatRate(?float $rate): string
{
    return $rate === null ? 'N/A' : number_format($rate, 1) . '%';
}
