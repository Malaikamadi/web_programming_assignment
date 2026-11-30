<?php
/**
 * Safe avatar image streamer.
 * Serves only the signed-in member's own saved avatar from storage/avatars/
 * with non-executable image headers (X-Content-Type-Options: nosniff).
 */

require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/profile.php';

$user = currentUser();
if ($user === null) {
    http_response_code(403);
    exit;
}

$path = avatarFilePath($user['avatar_filename'] ?? null);
if ($path === null) {
    http_response_code(404);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($path);
if (!is_string($mime) || !isset(AVATAR_ALLOWED_TYPES[$mime])) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: private, max-age=3600');
readfile($path);
exit;
