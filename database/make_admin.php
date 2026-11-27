<?php
/**
 * Command-line tool to grant or revoke the admin role for an existing account.
 *
 *   php database/make_admin.php <username-or-email>
 *   php database/make_admin.php <username-or-email> --revoke
 *
 * Register the account through register.php first. There is deliberately no
 * seeded admin account and no web route that grants admin rights.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

require_once __DIR__ . '/../config/db.php';

$identifier = $argv[1] ?? '';
$revoke = in_array('--revoke', $argv, true);

if ($identifier === '' || $identifier === '--revoke') {
    fwrite(STDERR, "Usage: php database/make_admin.php <username-or-email> [--revoke]" . PHP_EOL);
    exit(2);
}

$db = getDBConnection();
$role = $revoke ? 'member' : 'admin';

$find = $db->prepare("SELECT `id`, `username`, `role` FROM `users` WHERE `username` = ? OR `email` = ? LIMIT 1");
$find->execute([$identifier, $identifier]);
$user = $find->fetch();

if (!$user) {
    fwrite(STDERR, "No account found for '{$identifier}'. Register it via register.php first." . PHP_EOL);
    exit(1);
}

$update = $db->prepare("UPDATE `users` SET `role` = ? WHERE `id` = ?");
$update->execute([$role, $user['id']]);

echo "User '{$user['username']}' (id {$user['id']}) role: {$user['role']} -> {$role}" . PHP_EOL;
exit(0);
