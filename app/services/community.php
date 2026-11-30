<?php
/**
 * Community discussion forum & mentorship directory/request helpers.
 * Plain text is stored as-is and always escaped on output via e() / nl2br(e()).
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}

require_once __DIR__ . '/../bootstrap.php';
require_once CONFIG_DIR . '/db.php';
require_once __DIR__ . '/profile.php';

const FORUM_TITLE_MIN = 5;
const FORUM_TITLE_MAX = 160;
const FORUM_BODY_MIN  = 10;
const FORUM_BODY_MAX  = 3000;
const REPLY_BODY_MIN  = 2;
const REPLY_BODY_MAX  = 2000;

const MENTOR_SPECIALTY_MIN  = 3;
const MENTOR_SPECIALTY_MAX  = 160;
const MENTOR_BIO_MIN        = 10;
const MENTOR_BIO_MAX        = 1000;
const MENTOR_REQUEST_MIN    = 10;
const MENTOR_REQUEST_MAX    = 1000;

const MENTORSHIP_STATUSES = [
    'pending'  => 'Pending',
    'accepted' => 'Accepted',
    'declined' => 'Declined',
];

function mentorshipStatusLabel(string $status): string
{
    return MENTORSHIP_STATUSES[$status] ?? ucfirst($status);
}

function communityExcerpt(string $text, int $max = 160): string
{
    $clean = trim(preg_replace('/\s+/', ' ', $text));
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($clean, 0, $max, '...', 'UTF-8');
    }
    return strlen($clean) > $max ? substr($clean, 0, $max) . '...' : $clean;
}

/* --------------------------------------------------------------------------
 * Input validation
 * -------------------------------------------------------------------------- */
function validateThreadInput(array $post): array
{
    $errors = [];
    $title = isset($post['title']) && is_string($post['title'])
        ? trim(preg_replace('/\s+/', ' ', $post['title']))
        : '';
    $body = isset($post['body']) && is_string($post['body'])
        ? trim($post['body'])
        : '';

    if ($title === '') {
        $errors[] = 'Discussion title is required.';
    } elseif (profileTextLength($title) < FORUM_TITLE_MIN || profileTextLength($title) > FORUM_TITLE_MAX) {
        $errors[] = 'Discussion title must be between ' . FORUM_TITLE_MIN . ' and ' . FORUM_TITLE_MAX . ' characters.';
    }

    if ($body === '') {
        $errors[] = 'Discussion message is required.';
    } elseif (profileTextLength($body) < FORUM_BODY_MIN || profileTextLength($body) > FORUM_BODY_MAX) {
        $errors[] = 'Discussion message must be between ' . FORUM_BODY_MIN . ' and ' . FORUM_BODY_MAX . ' characters.';
    }

    return [
        'errors' => $errors,
        'data'   => ['title' => $title, 'body' => $body],
    ];
}

function validateReplyInput(array $post): array
{
    $errors = [];
    $body = isset($post['body']) && is_string($post['body'])
        ? trim($post['body'])
        : '';

    if ($body === '') {
        $errors[] = 'Reply text is required.';
    } elseif (profileTextLength($body) < REPLY_BODY_MIN || profileTextLength($body) > REPLY_BODY_MAX) {
        $errors[] = 'Reply must be between ' . REPLY_BODY_MIN . ' and ' . REPLY_BODY_MAX . ' characters.';
    }

    return [
        'errors' => $errors,
        'data'   => ['body' => $body],
    ];
}

function validateMentorProfileInput(array $post): array
{
    $errors = [];
    $specialty = isset($post['specialty']) && is_string($post['specialty'])
        ? trim(preg_replace('/\s+/', ' ', $post['specialty']))
        : '';
    $bio = isset($post['bio']) && is_string($post['bio'])
        ? trim($post['bio'])
        : '';

    if ($specialty === '') {
        $errors[] = 'Mentor specialty is required.';
    } elseif (profileTextLength($specialty) < MENTOR_SPECIALTY_MIN || profileTextLength($specialty) > MENTOR_SPECIALTY_MAX) {
        $errors[] = 'Mentor specialty must be between ' . MENTOR_SPECIALTY_MIN . ' and ' . MENTOR_SPECIALTY_MAX . ' characters.';
    }

    if ($bio === '') {
        $errors[] = 'Mentor bio is required.';
    } elseif (profileTextLength($bio) < MENTOR_BIO_MIN || profileTextLength($bio) > MENTOR_BIO_MAX) {
        $errors[] = 'Mentor bio must be between ' . MENTOR_BIO_MIN . ' and ' . MENTOR_BIO_MAX . ' characters.';
    }

    return [
        'errors' => $errors,
        'data'   => ['specialty' => $specialty, 'bio' => $bio],
    ];
}

function validateMentorshipRequestInput(array $post): array
{
    $errors = [];
    $message = isset($post['message']) && is_string($post['message'])
        ? trim($post['message'])
        : '';

    if ($message === '') {
        $errors[] = 'Please include a short message explaining what you would like help with.';
    } elseif (profileTextLength($message) < MENTOR_REQUEST_MIN || profileTextLength($message) > MENTOR_REQUEST_MAX) {
        $errors[] = 'Request message must be between ' . MENTOR_REQUEST_MIN . ' and ' . MENTOR_REQUEST_MAX . ' characters.';
    }

    return [
        'errors' => $errors,
        'data'   => ['message' => $message],
    ];
}

/* --------------------------------------------------------------------------
 * Discussion forum queries
 * -------------------------------------------------------------------------- */
function countVisibleThreads(PDO $db): int
{
    return (int)$db->query("SELECT COUNT(*) FROM `forum_threads` WHERE `is_hidden` = 0")->fetchColumn();
}

/** Visible discussion threads for members, counting only visible replies. */
function fetchVisibleThreads(PDO $db, int $limit = 0): array
{
    $sql = "
        SELECT t.`id`, t.`user_id`, t.`title`, t.`body`, t.`created_at`,
               u.`full_name` AS `author_name`, u.`username` AS `author_username`,
               COUNT(r.`id`) AS `reply_count`,
               COALESCE(MAX(r.`created_at`), t.`created_at`) AS `last_activity_at`
        FROM `forum_threads` t
        INNER JOIN `users` u ON u.`id` = t.`user_id`
        LEFT JOIN `forum_replies` r ON r.`thread_id` = t.`id` AND r.`is_hidden` = 0
        WHERE t.`is_hidden` = 0
        GROUP BY t.`id`, t.`user_id`, t.`title`, t.`body`, t.`created_at`, u.`full_name`, u.`username`
        ORDER BY `last_activity_at` DESC, t.`id` DESC
    ";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int)$limit;
    }
    return $db->query($sql)->fetchAll();
}

function fetchThreadById(PDO $db, int $threadId, bool $includeHidden = false): ?array
{
    $where = $includeHidden ? 't.`id` = ?' : 't.`id` = ? AND t.`is_hidden` = 0';
    $stmt = $db->prepare("
        SELECT t.`id`, t.`user_id`, t.`title`, t.`body`, t.`is_hidden`, t.`hidden_at`, t.`created_at`,
               u.`full_name` AS `author_name`, u.`username` AS `author_username`,
               h.`username` AS `hidden_by_username`,
               (SELECT COUNT(*) FROM `forum_replies` r WHERE r.`thread_id` = t.`id` AND r.`is_hidden` = 0) AS `visible_reply_count`
        FROM `forum_threads` t
        INNER JOIN `users` u ON u.`id` = t.`user_id`
        LEFT JOIN `users` h ON h.`id` = t.`hidden_by`
        WHERE {$where}
        LIMIT 1
    ");
    $stmt->execute([$threadId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function fetchRepliesForThread(PDO $db, int $threadId, bool $includeHidden = false): array
{
    $where = $includeHidden ? 'r.`thread_id` = ?' : 'r.`thread_id` = ? AND r.`is_hidden` = 0';
    $stmt = $db->prepare("
        SELECT r.`id`, r.`thread_id`, r.`user_id`, r.`body`, r.`is_hidden`, r.`hidden_at`, r.`created_at`,
               u.`full_name` AS `author_name`, u.`username` AS `author_username`,
               h.`username` AS `hidden_by_username`
        FROM `forum_replies` r
        INNER JOIN `users` u ON u.`id` = r.`user_id`
        LEFT JOIN `users` h ON h.`id` = r.`hidden_by`
        WHERE {$where}
        ORDER BY r.`created_at` ASC, r.`id` ASC
    ");
    $stmt->execute([$threadId]);
    return $stmt->fetchAll();
}

function fetchAllThreadsForAdmin(PDO $db): array
{
    return $db->query("
        SELECT t.`id`, t.`title`, t.`is_hidden`, t.`hidden_at`, t.`created_at`,
               u.`full_name` AS `author_name`, u.`username` AS `author_username`,
               h.`username` AS `hidden_by_username`,
               COALESCE(SUM(CASE WHEN r.`id` IS NOT NULL AND r.`is_hidden` = 0 THEN 1 ELSE 0 END), 0) AS `visible_replies`,
               COALESCE(SUM(CASE WHEN r.`id` IS NOT NULL AND r.`is_hidden` = 1 THEN 1 ELSE 0 END), 0) AS `hidden_replies`
        FROM `forum_threads` t
        INNER JOIN `users` u ON u.`id` = t.`user_id`
        LEFT JOIN `users` h ON h.`id` = t.`hidden_by`
        LEFT JOIN `forum_replies` r ON r.`thread_id` = t.`id`
        GROUP BY t.`id`, t.`title`, t.`is_hidden`, t.`hidden_at`, t.`created_at`, u.`full_name`, u.`username`, h.`username`
        ORDER BY t.`created_at` DESC, t.`id` DESC
    ")->fetchAll();
}

function fetchAllRepliesForAdmin(PDO $db, int $limit = 50): array
{
    $limit = max(1, (int)$limit);
    return $db->query("
        SELECT r.`id`, r.`thread_id`, r.`body`, r.`is_hidden`, r.`hidden_at`, r.`created_at`,
               t.`title` AS `thread_title`, t.`is_hidden` AS `thread_is_hidden`,
               u.`full_name` AS `author_name`, u.`username` AS `author_username`,
               h.`username` AS `hidden_by_username`
        FROM `forum_replies` r
        INNER JOIN `forum_threads` t ON t.`id` = r.`thread_id`
        INNER JOIN `users` u ON u.`id` = r.`user_id`
        LEFT JOIN `users` h ON h.`id` = r.`hidden_by`
        ORDER BY r.`created_at` DESC, r.`id` DESC
        LIMIT {$limit}
    ")->fetchAll();
}

/* --------------------------------------------------------------------------
 * Mentorship directory & private request queries
 * -------------------------------------------------------------------------- */
function fetchActiveMentors(PDO $db): array
{
    return $db->query("
        SELECT m.`id`, m.`user_id`, m.`specialty`, m.`bio`, m.`is_active`,
               u.`full_name`, u.`username`, u.`track`
        FROM `mentors` m
        INNER JOIN `users` u ON u.`id` = m.`user_id`
        WHERE m.`is_active` = 1 AND u.`is_active` = 1
        ORDER BY u.`full_name` ASC, m.`id` ASC
    ")->fetchAll();
}

function fetchAllMentorsForAdmin(PDO $db): array
{
    return $db->query("
        SELECT m.`id`, m.`user_id`, m.`specialty`, m.`bio`, m.`is_active`, m.`created_at`, m.`updated_at`,
               u.`full_name`, u.`username`, u.`email`, u.`role`
        FROM `mentors` m
        INNER JOIN `users` u ON u.`id` = m.`user_id`
        ORDER BY m.`is_active` DESC, u.`full_name` ASC, m.`id` ASC
    ")->fetchAll();
}

function fetchUsersWithoutMentorProfile(PDO $db): array
{
    return $db->query("
        SELECT u.`id`, u.`full_name`, u.`username`, u.`email`, u.`role`
        FROM `users` u
        LEFT JOIN `mentors` m ON m.`user_id` = u.`id`
        WHERE m.`id` IS NULL
        ORDER BY u.`full_name` ASC, u.`id` ASC
    ")->fetchAll();
}

function fetchMentorById(PDO $db, int $mentorId): ?array
{
    $stmt = $db->prepare("
        SELECT m.`id`, m.`user_id`, m.`specialty`, m.`bio`, m.`is_active`,
               u.`full_name`, u.`username`, u.`role`, u.`is_active` AS `user_is_active`
        FROM `mentors` m
        INNER JOIN `users` u ON u.`id` = m.`user_id`
        WHERE m.`id` = ?
        LIMIT 1
    ");
    $stmt->execute([$mentorId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function fetchMentorByUserId(PDO $db, int $userId): ?array
{
    $stmt = $db->prepare("
        SELECT m.`id`, m.`user_id`, m.`specialty`, m.`bio`, m.`is_active`
        FROM `mentors` m
        WHERE m.`user_id` = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Strictly returns only the signed-in member's own sent mentorship requests. */
function fetchSentMentorshipRequests(PDO $db, int $memberId): array
{
    $stmt = $db->prepare("
        SELECT mr.`id`, mr.`mentor_id`, mr.`message`, mr.`status`, mr.`created_at`, mr.`responded_at`,
               m.`specialty` AS `mentor_specialty`, m.`is_active` AS `mentor_is_active`,
               u.`full_name` AS `mentor_name`, u.`username` AS `mentor_username`
        FROM `mentorship_requests` mr
        INNER JOIN `mentors` m ON m.`id` = mr.`mentor_id`
        INNER JOIN `users` u ON u.`id` = m.`user_id`
        WHERE mr.`member_id` = ?
        ORDER BY mr.`created_at` DESC, mr.`id` DESC
    ");
    $stmt->execute([$memberId]);
    return $stmt->fetchAll();
}

/** Strictly returns only requests assigned to the signed-in mentor's user account. */
function fetchMentorInboxRequests(PDO $db, int $mentorUserId): array
{
    $stmt = $db->prepare("
        SELECT mr.`id`, mr.`member_id`, mr.`mentor_id`, mr.`message`, mr.`status`, mr.`created_at`, mr.`responded_at`,
               sender.`full_name` AS `member_name`, sender.`username` AS `member_username`, sender.`track` AS `member_track`
        FROM `mentorship_requests` mr
        INNER JOIN `mentors` m ON m.`id` = mr.`mentor_id`
        INNER JOIN `users` sender ON sender.`id` = mr.`member_id`
        WHERE m.`user_id` = ?
        ORDER BY (mr.`status` = 'pending') DESC, mr.`created_at` DESC, mr.`id` DESC
    ");
    $stmt->execute([$mentorUserId]);
    return $stmt->fetchAll();
}

function fetchPendingMentorIdsForMember(PDO $db, int $memberId): array
{
    $stmt = $db->prepare("
        SELECT `mentor_id`
        FROM `mentorship_requests`
        WHERE `member_id` = ? AND `status` = 'pending'
    ");
    $stmt->execute([$memberId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}
