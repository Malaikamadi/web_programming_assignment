<?php
/**
 * Router script for PHP's built-in local server:
 *   php -S localhost:8000 router.php
 *
 * Enforces the same access restrictions as Apache's .htaccess files so that
 * private directories (app/, templates/, storage/, config/, database/, docker/,
 * tests/) and dotfiles can never be fetched or executed directly. Uploaded
 * profile photos are only served through avatar.php with authentication and
 * ownership checks.
 */

$rawPath = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$decodedPath = rawurldecode($rawPath);

// Reject null bytes, backslashes, or directory traversal segments immediately
if (strpos($decodedPath, "\0") !== false
    || strpos($decodedPath, '\\') !== false
    || preg_match('#(?:^|/)\.\.(?:/|$)#', $decodedPath)
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Forbidden\n";
    return true;
}

$normalized = '/' . ltrim($decodedPath, '/');

// Block dotfiles (.htaccess, .git, .gitignore), router.php itself, and all private directories
if (preg_match('#/(?:\.|(?:app|config|database|docker|includes|storage|templates|tests)(?:/|$))#i', $normalized)
    || preg_match('#^/router\.php$#i', $normalized)
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Forbidden\n";
    return true;
}

if ($normalized === '/') {
    return false;
}

$docRoot = realpath(__DIR__);
$candidate = __DIR__ . $normalized;
$resolved = realpath($candidate);

if ($resolved !== false && $docRoot !== false) {
    // Defense in depth: verify resolved realpath is strictly inside docRoot and outside private dirs
    if (strpos($resolved, $docRoot . DIRECTORY_SEPARATOR) !== 0) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        echo "Forbidden\n";
        return true;
    }

    $relative = substr($resolved, strlen($docRoot) + 1);
    if (preg_match('#^(?:app|config|database|docker|includes|storage|templates|tests)(?:/|$)#i', $relative)
        || strpos($relative, '/.') !== false
        || (isset($relative[0]) && $relative[0] === '.')
        || strcasecmp($relative, 'router.php') === 0
    ) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        echo "Forbidden\n";
        return true;
    }

    if (is_file($resolved)) {
        return false; // let PHP built-in server serve public assets or execute public PHP entry points
    }
}

http_response_code(404);
header('Content-Type: text/plain; charset=UTF-8');
echo "Not Found\n";
return true;
