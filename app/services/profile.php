<?php
/**
 * Member profile, learning interests, and avatar upload helpers.
 *
 * Avatars are stored outside executable web routes under storage/avatars/
 * (with server-generated random filenames) and streamed via avatar.php with
 * strict image Content-Type and X-Content-Type-Options: nosniff headers.
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}

require_once __DIR__ . '/../bootstrap.php';
require_once CONFIG_DIR . '/db.php';

const AVATAR_MAX_BYTES     = 2097152; // 2 MB
const AVATAR_MAX_DIMENSION = 6000;    // px (guard against decompression bombs)
const PROFILE_BIO_MAX      = 500;

const AVATAR_ALLOWED_TYPES = [
    'image/jpeg' => ['ext' => 'jpg',  'imagetype' => IMAGETYPE_JPEG],
    'image/png'  => ['ext' => 'png',  'imagetype' => IMAGETYPE_PNG],
    'image/webp' => ['ext' => 'webp', 'imagetype' => IMAGETYPE_WEBP],
];

function profileTextLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

/** Computes 1–2 uppercase initials for the avatar fallback. */
function memberInitials(string $fullName): string
{
    $clean = trim(preg_replace('/\s+/', ' ', $fullName));
    if ($clean === '') {
        return '?';
    }
    $parts = explode(' ', $clean);
    $first = function_exists('mb_substr') ? mb_substr($parts[0], 0, 1, 'UTF-8') : substr($parts[0], 0, 1);
    $second = '';
    if (count($parts) > 1) {
        $last = $parts[count($parts) - 1];
        $second = function_exists('mb_substr') ? mb_substr($last, 0, 1, 'UTF-8') : substr($last, 0, 1);
    }
    $initials = $first . $second;
    return function_exists('mb_strtoupper') ? mb_strtoupper($initials, 'UTF-8') : strtoupper($initials);
}

/* --------------------------------------------------------------------------
 * Avatar storage & validation
 * -------------------------------------------------------------------------- */
function avatarStorageDir(): string
{
    $override = getenv('DG_AVATAR_DIR');
    if ($override !== false && trim($override) !== '') {
        return rtrim($override, '/\\');
    }
    return STORAGE_DIR . '/avatars';
}

function ensureAvatarStorageDir(): string
{
    $dir = avatarStorageDir();
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not prepare avatar storage directory.');
    }
    return $dir;
}

/** Matches only server-generated avatar filenames (never user-supplied paths). */
function isValidAvatarFilename(?string $filename): bool
{
    return is_string($filename)
        && preg_match('/^avatar_\d+_[a-f0-9]{32}\.(jpg|png|webp)$/', $filename) === 1;
}

function avatarFilePath(?string $filename): ?string
{
    if (!isValidAvatarFilename($filename)) {
        return null;
    }
    $path = avatarStorageDir() . '/' . $filename;
    return (is_file($path) && is_readable($path)) ? $path : null;
}

/** Returns the cache-busted avatar.php URL if the member has a valid photo on disk, or null. */
function avatarUrl(?string $filename): ?string
{
    if (avatarFilePath($filename) === null) {
        return null;
    }
    return 'avatar.php?v=' . substr(hash('sha256', (string)$filename), 0, 12);
}

function generateAvatarFilename(int $userId, string $ext): string
{
    return sprintf('avatar_%d_%s.%s', $userId, bin2hex(random_bytes(16)), $ext);
}

function deleteAvatarFile(?string $filename): void
{
    if (!isValidAvatarFilename($filename)) {
        return;
    }
    $path = avatarStorageDir() . '/' . $filename;
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Validates an uploaded profile photo strictly from file bytes (not client headers/extensions).
 * Returns ['ok' => true, 'ext' => string, 'mime' => string] or ['ok' => false, 'error' => string].
 */
function validateUploadedAvatar(array $file): array
{
    if (!isset($file['error']) || !is_int($file['error'])) {
        return ['ok' => false, 'error' => 'Please choose an image file to upload.'];
    }

    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return ['ok' => false, 'error' => 'Please choose an image file to upload.'];
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return ['ok' => false, 'error' => 'Profile photo must be 2 MB or smaller.'];
        case UPLOAD_ERR_PARTIAL:
            return ['ok' => false, 'error' => 'The upload was interrupted. Please try again.'];
        default:
            return ['ok' => false, 'error' => 'The file could not be uploaded. Please try again.'];
    }

    $tmpPath = isset($file['tmp_name']) && is_string($file['tmp_name']) ? $file['tmp_name'] : '';
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Invalid file upload.'];
    }

    $size = @filesize($tmpPath);
    if ($size === false || $size <= 0) {
        return ['ok' => false, 'error' => 'The uploaded file is empty.'];
    }
    if ($size > AVATAR_MAX_BYTES) {
        return ['ok' => false, 'error' => 'Profile photo must be 2 MB or smaller.'];
    }

    // 1. Inspect true MIME type from file magic bytes
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($tmpPath);
    if (!is_string($detectedMime) || !isset(AVATAR_ALLOWED_TYPES[$detectedMime])) {
        return ['ok' => false, 'error' => 'Only JPEG, PNG, and WebP images are accepted.'];
    }

    $spec = AVATAR_ALLOWED_TYPES[$detectedMime];

    // 2. Confirm the file parses as a real image matching that exact format
    $imageInfo = @getimagesize($tmpPath);
    if ($imageInfo === false
        || !isset($imageInfo[0], $imageInfo[1], $imageInfo[2])
        || $imageInfo[2] !== $spec['imagetype']
    ) {
        return ['ok' => false, 'error' => 'The uploaded file is not a valid JPEG, PNG, or WebP image.'];
    }

    $width  = (int)$imageInfo[0];
    $height = (int)$imageInfo[1];
    if ($width < 1 || $height < 1 || $width > AVATAR_MAX_DIMENSION || $height > AVATAR_MAX_DIMENSION) {
        return ['ok' => false, 'error' => 'Image dimensions must be between 1x1 and ' . AVATAR_MAX_DIMENSION . 'x' . AVATAR_MAX_DIMENSION . ' pixels.'];
    }

    return [
        'ok'   => true,
        'ext'  => $spec['ext'],
        'mime' => $detectedMime,
    ];
}

/* --------------------------------------------------------------------------
 * Learning interests & profile validation
 * -------------------------------------------------------------------------- */
function fetchAllInterests(PDO $db): array
{
    return $db->query("
        SELECT `id`, `slug`, `name`
        FROM `interests`
        ORDER BY `sort_order` ASC, `name` ASC
    ")->fetchAll();
}

function fetchMemberInterests(PDO $db, int $userId): array
{
    $stmt = $db->prepare("
        SELECT i.`id`, i.`slug`, i.`name`
        FROM `user_interests` ui
        INNER JOIN `interests` i ON i.`id` = ui.`interest_id`
        WHERE ui.`user_id` = ?
        ORDER BY i.`sort_order` ASC, i.`name` ASC
    ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function fetchMemberInterestIds(PDO $db, int $userId): array
{
    $stmt = $db->prepare("SELECT `interest_id` FROM `user_interests` WHERE `user_id` = ?");
    $stmt->execute([$userId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function validateProfileInput(PDO $db, array $post): array
{
    $errors = [];

    $fullName = isset($post['full_name']) && is_string($post['full_name'])
        ? trim(preg_replace('/\s+/', ' ', $post['full_name']))
        : '';
    $phone = isset($post['phone']) && is_string($post['phone'])
        ? trim($post['phone'])
        : '';
    $bio = isset($post['bio']) && is_string($post['bio'])
        ? trim($post['bio'])
        : '';

    if ($fullName === '') {
        $errors[] = 'Display name is required.';
    } elseif (profileTextLength($fullName) < 2 || profileTextLength($fullName) > 120) {
        $errors[] = 'Display name must be between 2 and 120 characters.';
    }

    if ($phone !== '') {
        if (profileTextLength($phone) > 30 || !preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)) {
            $errors[] = 'Phone number must be 7 to 30 characters and contain only digits, spaces, +, -, or parentheses.';
        }
    }

    if ($bio !== '' && profileTextLength($bio) > PROFILE_BIO_MAX) {
        $errors[] = 'Bio must be ' . PROFILE_BIO_MAX . ' characters or fewer.';
    }

    // Validate selected learning interest IDs against the canonical interests table
    $rawInterests = $post['interests'] ?? [];
    $selectedIds = [];
    if (!is_array($rawInterests)) {
        $errors[] = 'Invalid learning interests selection.';
    } else {
        $allInterests = fetchAllInterests($db);
        $validMap = [];
        foreach ($allInterests as $item) {
            $validMap[(int)$item['id']] = true;
        }
        foreach ($rawInterests as $rawId) {
            $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || !isset($validMap[(int)$id])) {
                $errors[] = 'One or more selected learning interests are not valid.';
                break;
            }
            $selectedIds[(int)$id] = (int)$id;
        }
    }

    return [
        'errors' => $errors,
        'data'   => [
            'full_name'    => $fullName,
            'phone'        => $phone === '' ? null : $phone,
            'bio'          => $bio === '' ? null : $bio,
            'interest_ids' => array_values($selectedIds),
        ],
    ];
}

function saveMemberInterests(PDO $db, int $userId, array $interestIds): void
{
    $del = $db->prepare("DELETE FROM `user_interests` WHERE `user_id` = ?");
    $del->execute([$userId]);

    if ($interestIds !== []) {
        $ins = $db->prepare("INSERT INTO `user_interests` (`user_id`, `interest_id`) VALUES (?, ?)");
        foreach ($interestIds as $interestId) {
            $ins->execute([$userId, (int)$interestId]);
        }
    }
}
