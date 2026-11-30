<?php
/**
 * Trackable bootcamp curriculum & per-member progress helpers (Milestone 6).
 * All completion mutations use the authenticated session user ID and PDO prepared statements.
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}

require_once __DIR__ . '/../bootstrap.php';
require_once CONFIG_DIR . '/db.php';

/** Explicit idempotent completion actions accepted by curriculum_progress.php. */
const CURRICULUM_PROGRESS_ACTIONS = ['complete', 'incomplete'];

/**
 * Fetches all active curriculum modules in syllabus order along with the
 * signed-in member's completion state.
 */
function fetchMemberCurriculumModules(PDO $db, int $userId): array
{
    $stmt = $db->prepare("
        SELECT m.`id`, m.`slug`, m.`title`, m.`description`, m.`stage_label`, m.`sort_order`,
               p.`completed_at`,
               (p.`id` IS NOT NULL) AS `is_completed`
        FROM `curriculum_modules` m
        LEFT JOIN `member_module_progress` p
               ON p.`module_id` = m.`id` AND p.`user_id` = ?
        WHERE m.`is_active` = 1
        ORDER BY m.`sort_order` ASC, m.`id` ASC
    ");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int)$row['id'];
        $row['sort_order'] = (int)$row['sort_order'];
        $row['is_completed'] = ((int)$row['is_completed'] === 1);
    }
    unset($row);

    return $rows;
}

/**
 * Summarises curriculum progress safely (never divides by zero when the curriculum is empty).
 *
 * @return array{completed:int, total:int, remaining:int, percent:int, has_modules:bool}
 */
function summarizeCurriculumProgress(array $modules): array
{
    $total = count($modules);
    $completed = 0;
    foreach ($modules as $mod) {
        if (!empty($mod['is_completed'])) {
            $completed++;
        }
    }

    $percent = $total > 0 ? (int)round(($completed / $total) * 100) : 0;

    return [
        'completed'   => $completed,
        'total'       => $total,
        'remaining'   => max(0, $total - $completed),
        'percent'     => $percent,
        'has_modules' => $total > 0,
    ];
}

/**
 * Fetches an active curriculum module available to members, or null if invalid/inactive.
 */
function fetchAvailableCurriculumModule(PDO $db, int $moduleId): ?array
{
    $stmt = $db->prepare("
        SELECT `id`, `slug`, `title`, `description`, `stage_label`, `sort_order`
        FROM `curriculum_modules`
        WHERE `id` = ? AND `is_active` = 1
        LIMIT 1
    ");
    $stmt->execute([$moduleId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['id'] = (int)$row['id'];
    $row['sort_order'] = (int)$row['sort_order'];
    return $row;
}

/**
 * Marks a module complete for the member. Idempotent via UNIQUE (user_id, module_id).
 * Returns true if newly recorded, false if already completed.
 */
function markCurriculumModuleComplete(PDO $db, int $userId, int $moduleId): bool
{
    try {
        $stmt = $db->prepare("
            INSERT INTO `member_module_progress` (`user_id`, `module_id`)
            VALUES (?, ?)
        ");
        $stmt->execute([$userId, $moduleId]);
        return true;
    } catch (PDOException $e) {
        if ($e->getCode() === '23000' || (($e->errorInfo[1] ?? null) === 1062)) {
            return false;
        }
        throw $e;
    }
}

/**
 * Removes a module completion record for the member. Idempotent if already incomplete.
 * Returns true if a record was removed, false if it was already incomplete.
 */
function markCurriculumModuleIncomplete(PDO $db, int $userId, int $moduleId): bool
{
    $stmt = $db->prepare("
        DELETE FROM `member_module_progress`
        WHERE `user_id` = ? AND `module_id` = ?
    ");
    $stmt->execute([$userId, $moduleId]);
    return $stmt->rowCount() > 0;
}
