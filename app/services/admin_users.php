<?php
/**
 * Admin member management helpers (search, filters, and concurrency-safe
 * role / account-status mutations with last-active-admin protection).
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}

require_once __DIR__ . '/../bootstrap.php';
require_once CONFIG_DIR . '/db.php';

const USER_ROLES = [
    'member' => 'Member',
    'admin'  => 'Admin',
];

const USER_ACCOUNT_STATUSES = [
    'active'    => 'Active',
    'suspended' => 'Suspended',
];

/** Escapes LIKE wildcards so search strings match literally. */
function escapeLikeTerm(string $term): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
}

/**
 * Queries member accounts for the admin Members directory with optional
 * text search, role filter, and active/suspended filter, plus read-only counts
 * of mentor eligibility and attended workshops.
 */
function fetchAdminMembers(PDO $db, string $query = '', string $role = '', string $status = ''): array
{
    $where = [];
    $params = [];

    $query = trim($query);
    if ($query !== '') {
        $like = '%' . escapeLikeTerm($query) . '%';
        $where[] = "(u.`full_name` LIKE ? ESCAPE '\\\\' OR u.`username` LIKE ? ESCAPE '\\\\' OR u.`email` LIKE ? ESCAPE '\\\\')";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    if ($role !== '' && array_key_exists($role, USER_ROLES)) {
        $where[] = 'u.`role` = ?';
        $params[] = $role;
    }

    if ($status === 'active') {
        $where[] = 'u.`is_active` = 1';
    } elseif ($status === 'suspended') {
        $where[] = 'u.`is_active` = 0';
    }

    $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

    $sql = "
        SELECT u.`id`, u.`full_name`, u.`username`, u.`email`, u.`track`, u.`role`,
               u.`is_active`, u.`suspended_at`, u.`created_at`, u.`last_login`,
               m.`id` AS `mentor_id`, m.`is_active` AS `mentor_is_active`,
               (SELECT COUNT(*) FROM `workshop_registrations` wr WHERE wr.`user_id` = u.`id` AND wr.`status` = 'attended') AS `workshops_attended`,
               (SELECT COUNT(*) FROM `forum_threads` ft WHERE ft.`user_id` = u.`id` AND ft.`is_hidden` = 0) AS `visible_threads`
        FROM `users` u
        LEFT JOIN `mentors` m ON m.`user_id` = u.`id`
        {$whereSql}
        ORDER BY (u.`role` = 'admin') DESC, u.`is_active` DESC, u.`created_at` DESC, u.`id` DESC
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function fetchMemberAccountSummary(PDO $db): array
{
    $row = $db->query("
        SELECT COUNT(*) AS `total`,
               COALESCE(SUM(CASE WHEN `is_active` = 1 THEN 1 ELSE 0 END), 0) AS `active`,
               COALESCE(SUM(CASE WHEN `is_active` = 0 THEN 1 ELSE 0 END), 0) AS `suspended`,
               COALESCE(SUM(CASE WHEN `role` = 'admin' AND `is_active` = 1 THEN 1 ELSE 0 END), 0) AS `active_admins`
        FROM `users`
    ")->fetch() ?: [];

    return [
        'total'         => (int)($row['total'] ?? 0),
        'active'        => (int)($row['active'] ?? 0),
        'suspended'     => (int)($row['suspended'] ?? 0),
        'active_admins' => (int)($row['active_admins'] ?? 0),
    ];
}

/**
 * Atomically updates a member's role or active/suspended status.
 * Uses a database advisory lock + transaction + SELECT ... FOR UPDATE so concurrent
 * admin requests can never leave the site without at least one active administrator.
 * Never modifies mentors, workshops, registrations, forum posts, or mentorship records.
 *
 * Returns ['ok' => bool, 'type' => 'success'|'info'|'error', 'message' => string, 'status' => int].
 */
function updateUserAccessAtomically(PDO $db, int $actorAdminId, int $targetUserId, string $action): array
{
    $allowedActions = ['promote_admin', 'demote_member', 'suspend', 'reactivate'];
    if (!in_array($action, $allowedActions, true)) {
        return ['ok' => false, 'type' => 'error', 'message' => 'Unsupported member action.', 'status' => 400];
    }

    $locked = (int)$db->query("SELECT GET_LOCK(CONCAT(DATABASE(), '.admin_access_guard'), 10)")->fetchColumn();
    if ($locked !== 1) {
        return ['ok' => false, 'type' => 'error', 'message' => 'Could not acquire the administrator guard lock. Please try again.', 'status' => 503];
    }

    try {
        $db->beginTransaction();

        // Lock all active admin rows with a current read so concurrent changes serialise cleanly.
        $activeAdminIds = array_map(
            'intval',
            $db->query("SELECT `id` FROM `users` WHERE `role` = 'admin' AND `is_active` = 1 FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN)
        );

        $targetStmt = $db->prepare("
            SELECT `id`, `full_name`, `username`, `role`, `is_active`
            FROM `users`
            WHERE `id` = ?
            LIMIT 1
            FOR UPDATE
        ");
        $targetStmt->execute([$targetUserId]);
        $target = $targetStmt->fetch();

        if (!$target) {
            $db->rollBack();
            return ['ok' => false, 'type' => 'error', 'message' => 'Member account not found.', 'status' => 404];
        }

        $targetId = (int)$target['id'];
        $targetName = (string)$target['full_name'];
        $targetRole = (string)$target['role'];
        $targetActive = (int)$target['is_active'] === 1;

        // Enforce last-active-admin invariant before demoting or suspending an active admin.
        if ($targetRole === 'admin' && $targetActive && in_array($action, ['demote_member', 'suspend'], true)) {
            $otherActiveAdmins = array_filter(
                $activeAdminIds,
                static fn(int $id): bool => $id !== $targetId
            );
            if (count($otherActiveAdmins) < 1) {
                $db->rollBack();
                return [
                    'ok'      => false,
                    'type'    => 'error',
                    'message' => 'Cannot demote or suspend the last active administrator. Promote another active admin first.',
                    'status'  => 409,
                ];
            }
        }

        if ($action === 'promote_admin') {
            if ($targetRole === 'admin') {
                $db->rollBack();
                return ['ok' => true, 'type' => 'info', 'message' => $targetName . ' is already an administrator.', 'status' => 200];
            }
            $upd = $db->prepare("UPDATE `users` SET `role` = 'admin' WHERE `id` = ?");
            $upd->execute([$targetId]);
            $db->commit();
            return ['ok' => true, 'type' => 'success', 'message' => 'Promoted ' . $targetName . ' to Administrator.', 'status' => 200];
        }

        if ($action === 'demote_member') {
            if ($targetRole === 'member') {
                $db->rollBack();
                return ['ok' => true, 'type' => 'info', 'message' => $targetName . ' is already a regular member.', 'status' => 200];
            }
            $upd = $db->prepare("UPDATE `users` SET `role` = 'member' WHERE `id` = ?");
            $upd->execute([$targetId]);
            $db->commit();
            return ['ok' => true, 'type' => 'success', 'message' => 'Changed ' . $targetName . ' to Member role.', 'status' => 200];
        }

        if ($action === 'suspend') {
            if (!$targetActive) {
                $db->rollBack();
                return ['ok' => true, 'type' => 'info', 'message' => $targetName . ' is already suspended.', 'status' => 200];
            }
            $upd = $db->prepare("UPDATE `users` SET `is_active` = 0, `suspended_at` = NOW(), `suspended_by` = ? WHERE `id` = ?");
            $upd->execute([$actorAdminId, $targetId]);
            $db->commit();
            return ['ok' => true, 'type' => 'success', 'message' => 'Suspended account for ' . $targetName . '. Active sessions will be ended on their next request.', 'status' => 200];
        }

        // reactivate
        if ($targetActive) {
            $db->rollBack();
            return ['ok' => true, 'type' => 'info', 'message' => $targetName . ' is already active.', 'status' => 200];
        }
        $upd = $db->prepare("UPDATE `users` SET `is_active` = 1, `suspended_at` = NULL, `suspended_by` = NULL WHERE `id` = ?");
        $upd->execute([$targetId]);
        $db->commit();
        return ['ok' => true, 'type' => 'success', 'message' => 'Reactivated account for ' . $targetName . '.', 'status' => 200];

    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[djangogirls admin_users] ' . $e->getMessage());
        return ['ok' => false, 'type' => 'error', 'message' => 'Could not update the member account. Please try again.', 'status' => 500];
    } finally {
        $db->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.admin_access_guard'))")->fetchColumn();
    }
}
