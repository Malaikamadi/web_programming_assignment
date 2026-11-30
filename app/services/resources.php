<?php
/**
 * Resource library, validation, filtering, and personalised recommendation helpers.
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}

require_once __DIR__ . '/../bootstrap.php';
require_once CONFIG_DIR . '/db.php';
require_once __DIR__ . '/profile.php';

const RESOURCE_CATEGORIES = [
    'tutorial'   => 'Tutorial',
    'guide'      => 'Guide',
    'cheatsheet' => 'Cheatsheet',
    'workshop'   => 'Workshop Material',
    'video'      => 'Video Course',
    'reference'  => 'Reference Docs',
];

const RESOURCE_STATUSES = [
    'draft'     => 'Draft',
    'published' => 'Published',
];

function resourceCategoryLabel(string $category): string
{
    return RESOURCE_CATEGORIES[$category] ?? ucfirst($category);
}

function resourceStatusLabel(string $status): string
{
    return RESOURCE_STATUSES[$status] ?? ucfirst($status);
}

/**
 * Strictly accepts only external http:// or https:// URLs with a valid host.
 * Rejects javascript:, data:, vbscript:, file:, ftp:, relative paths, and control chars.
 */
function isSafeHttpUrl(string $url): bool
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 500) {
        return false;
    }
    if (preg_match('/[\x00-\x1F\x7F\s]/', $url)) {
        return false;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return false;
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host   = (string)($parts['host'] ?? '');
    return in_array($scheme, ['http', 'https'], true) && $host !== '';
}

function validateResourceInput(PDO $db, array $post): array
{
    $errors = [];

    $title = isset($post['title']) && is_string($post['title'])
        ? trim(preg_replace('/\s+/', ' ', $post['title']))
        : '';
    $description = isset($post['description']) && is_string($post['description'])
        ? trim($post['description'])
        : '';
    $category = isset($post['category']) && is_string($post['category'])
        ? trim($post['category'])
        : '';
    $url = isset($post['url']) && is_string($post['url'])
        ? trim($post['url'])
        : '';
    $status = isset($post['status']) && is_string($post['status'])
        ? trim($post['status'])
        : 'draft';

    if ($title === '') {
        $errors[] = 'Title is required.';
    } elseif (profileTextLength($title) < 3 || profileTextLength($title) > 160) {
        $errors[] = 'Title must be between 3 and 160 characters.';
    }

    if ($description === '') {
        $errors[] = 'Description is required.';
    } elseif (profileTextLength($description) < 10 || profileTextLength($description) > 2000) {
        $errors[] = 'Description must be between 10 and 2000 characters.';
    }

    if (!array_key_exists($category, RESOURCE_CATEGORIES)) {
        $errors[] = 'Please choose a valid resource category.';
    }

    if ($url === '' || !isSafeHttpUrl($url)) {
        $errors[] = 'Resource link must be a valid http:// or https:// URL.';
    }

    if (!array_key_exists($status, RESOURCE_STATUSES)) {
        $errors[] = 'Invalid resource status.';
    }

    $rawInterests = $post['interests'] ?? [];
    $selectedIds = [];
    if (!is_array($rawInterests) || $rawInterests === []) {
        $errors[] = 'Select at least one learning interest tag.';
    } else {
        $allInterests = fetchAllInterests($db);
        $validMap = [];
        foreach ($allInterests as $item) {
            $validMap[(int)$item['id']] = true;
        }
        foreach ($rawInterests as $rawId) {
            $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || !isset($validMap[(int)$id])) {
                $errors[] = 'One or more selected interest tags are invalid.';
                break;
            }
            $selectedIds[(int)$id] = (int)$id;
        }
    }

    return [
        'errors' => $errors,
        'data'   => [
            'title'        => $title,
            'description'  => $description,
            'category'     => $category,
            'url'          => $url,
            'status'       => $status,
            'interest_ids' => array_values($selectedIds),
        ],
    ];
}

function saveResourceInterests(PDO $db, int $resourceId, array $interestIds): void
{
    $del = $db->prepare("DELETE FROM `resource_interests` WHERE `resource_id` = ?");
    $del->execute([$resourceId]);

    if ($interestIds !== []) {
        $ins = $db->prepare("INSERT INTO `resource_interests` (`resource_id`, `interest_id`) VALUES (?, ?)");
        foreach ($interestIds as $interestId) {
            $ins->execute([$resourceId, (int)$interestId]);
        }
    }
}

/** Attaches `interests` and `interest_ids` to a list of resource rows in a single query. */
function attachResourceInterests(PDO $db, array $resources): array
{
    if ($resources === []) {
        return [];
    }

    $ids = array_map(static fn(array $r): int => (int)$r['id'], $resources);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $db->prepare("
        SELECT ri.`resource_id`, i.`id`, i.`slug`, i.`name`
        FROM `resource_interests` ri
        INNER JOIN `interests` i ON i.`id` = ri.`interest_id`
        WHERE ri.`resource_id` IN ({$placeholders})
        ORDER BY i.`sort_order` ASC, i.`name` ASC
    ");
    $stmt->execute($ids);

    $grouped = [];
    foreach ($stmt->fetchAll() as $row) {
        $rid = (int)$row['resource_id'];
        $grouped[$rid][] = [
            'id'   => (int)$row['id'],
            'slug' => (string)$row['slug'],
            'name' => (string)$row['name'],
        ];
    }

    foreach ($resources as &$resource) {
        $rid = (int)$resource['id'];
        $tags = $grouped[$rid] ?? [];
        $resource['interests'] = $tags;
        $resource['interest_ids'] = array_map(static fn(array $t): int => (int)$t['id'], $tags);
    }
    unset($resource);

    return $resources;
}

function fetchAllResourcesForAdmin(PDO $db): array
{
    $rows = $db->query("
        SELECT r.`id`, r.`title`, r.`description`, r.`category`, r.`url`, r.`status`,
               r.`created_at`, r.`updated_at`, u.`username` AS `created_by_username`
        FROM `resources` r
        LEFT JOIN `users` u ON u.`id` = r.`created_by`
        ORDER BY r.`updated_at` DESC, r.`id` DESC
    ")->fetchAll();

    return attachResourceInterests($db, $rows);
}

function fetchResourceById(PDO $db, int $resourceId): ?array
{
    $stmt = $db->prepare("
        SELECT `id`, `title`, `description`, `category`, `url`, `status`, `created_at`, `updated_at`
        FROM `resources`
        WHERE `id` = ?
        LIMIT 1
    ");
    $stmt->execute([$resourceId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $list = attachResourceInterests($db, [$row]);
    return $list[0];
}

function countPublishedResources(PDO $db): int
{
    return (int)$db->query("SELECT COUNT(*) FROM `resources` WHERE `status` = 'published'")->fetchColumn();
}

/**
 * Fetches published resources for the member-only library with optional category
 * and interest-slug filters. Uses EXISTS so a multi-tag resource is never duplicated.
 */
function fetchPublishedResources(PDO $db, ?string $category = null, ?string $interestSlug = null): array
{
    $where = ["r.`status` = 'published'"];
    $params = [];

    if ($category !== null && $category !== '' && array_key_exists($category, RESOURCE_CATEGORIES)) {
        $where[] = 'r.`category` = ?';
        $params[] = $category;
    }

    if ($interestSlug !== null && $interestSlug !== '') {
        $where[] = "EXISTS (
            SELECT 1
            FROM `resource_interests` ri
            INNER JOIN `interests` i ON i.`id` = ri.`interest_id`
            WHERE ri.`resource_id` = r.`id` AND i.`slug` = ?
        )";
        $params[] = $interestSlug;
    }

    $sql = "
        SELECT r.`id`, r.`title`, r.`description`, r.`category`, r.`url`, r.`created_at`
        FROM `resources` r
        WHERE " . implode(' AND ', $where) . "
        ORDER BY r.`created_at` DESC, r.`id` DESC
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return attachResourceInterests($db, $stmt->fetchAll());
}

/**
 * Returns personalised published resources matching the member's saved learning interests.
 * - A resource matching multiple interests appears only once (GROUP BY r.id) and ranks higher.
 * - Falls back to recent published resources when the member has no interests or zero matches.
 */
function fetchRecommendedResources(PDO $db, int $userId, int $limit = 4): array
{
    $limit = max(1, (int)$limit);

    $stmt = $db->prepare("
        SELECT r.`id`, r.`title`, r.`description`, r.`category`, r.`url`, r.`created_at`,
               COUNT(DISTINCT ui.`interest_id`) AS `match_count`
        FROM `resources` r
        INNER JOIN `resource_interests` ri ON ri.`resource_id` = r.`id`
        INNER JOIN `user_interests` ui ON ui.`interest_id` = ri.`interest_id` AND ui.`user_id` = ?
        WHERE r.`status` = 'published'
        GROUP BY r.`id`, r.`title`, r.`description`, r.`category`, r.`url`, r.`created_at`
        ORDER BY `match_count` DESC, r.`created_at` DESC, r.`id` DESC
        LIMIT {$limit}
    ");
    $stmt->execute([$userId]);
    $matched = $stmt->fetchAll();

    if ($matched !== []) {
        return [
            'mode'  => 'matched',
            'items' => attachResourceInterests($db, $matched),
        ];
    }

    $recent = $db->query("
        SELECT r.`id`, r.`title`, r.`description`, r.`category`, r.`url`, r.`created_at`
        FROM `resources` r
        WHERE r.`status` = 'published'
        ORDER BY r.`created_at` DESC, r.`id` DESC
        LIMIT {$limit}
    ")->fetchAll();

    return [
        'mode'  => 'recent',
        'items' => attachResourceInterests($db, $recent),
    ];
}
