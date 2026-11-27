<?php
/**
 * End-to-end Milestone 2 verification harness (CLI only).
 *
 *   php tests/verify_milestone2.php
 *
 * Uses disposable databases (`djangogirls_sl_m2_upgrade` and `djangogirls_sl_m2_fresh`)
 * and a disposable temp directory for avatars (`DG_AVATAR_DIR`), removing all of them
 * in the finally block. Requires PHP 8+ (with pdo_mysql and fileinfo) and MySQL/MariaDB.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

$root   = dirname(__DIR__);
$phpBin = PHP_BINARY;
$dbHost = getenv('DG_DB_HOST') !== false ? getenv('DG_DB_HOST') : 'localhost';
$dbUser = getenv('DG_DB_USER') !== false ? getenv('DG_DB_USER') : 'root';
$dbPass = getenv('DG_DB_PASS') !== false ? getenv('DG_DB_PASS') : '';

$upgradeDb = 'djangogirls_sl_m2_upgrade';
$freshDb   = 'djangogirls_sl_m2_fresh';
$avatarDir = sys_get_temp_dir() . '/dg_m2_avatars_' . bin2hex(random_bytes(6));

$passed = 0;
function check(bool $cond, string $label): void
{
    global $passed;
    if (!$cond) {
        throw new RuntimeException("[FAIL] {$label}");
    }
    $passed++;
    echo "[PASS] {$label}" . PHP_EOL;
}

function serverPdo(string $host, string $user, string $pass, ?string $db = null): PDO
{
    $dsn = 'mysql:host=' . $host . ($db ? ';dbname=' . $db : '') . ';charset=utf8mb4';
    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function runCli(string $cmd, array $env = []): array
{
    $fullEnv = array_merge($_ENV, getenv(), $env);
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $fullEnv);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
}

function parseResponseHeaders(array $respHeaders, array &$cookies): array
{
    $status = 0;
    $location = null;
    $headersMap = [];
    foreach ($respHeaders as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $status = (int)$m[1];
        } elseif (strpos($h, ':') !== false) {
            [$name, $val] = explode(':', $h, 2);
            $lower = strtolower(trim($name));
            $val = trim($val);
            $headersMap[$lower] = $val;
            if ($lower === 'location') {
                $location = $val;
            } elseif ($lower === 'set-cookie') {
                $parts = explode(';', $val);
                if (strpos($parts[0], '=') !== false) {
                    [$ck, $cv] = explode('=', $parts[0], 2);
                    $ck = trim($ck);
                    $cv = trim($cv);
                    if ($cv === '' || stripos($val, 'Max-Age=0') !== false) {
                        unset($cookies[$ck]);
                    } else {
                        $cookies[$ck] = $cv;
                    }
                }
            }
        }
    }
    return ['status' => $status, 'location' => $location, 'headers' => $headersMap];
}

function httpRequest(string $method, string $url, array &$cookies, ?array $postData = null): array
{
    $headers = [];
    if ($cookies !== []) {
        $pairs = [];
        foreach ($cookies as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }

    $opts = [
        'http' => [
            'method'          => $method,
            'follow_location' => 0,
            'ignore_errors'   => true,
            'timeout'         => 10,
        ],
    ];

    if ($postData !== null) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $opts['http']['content'] = http_build_query($postData);
    }
    if ($headers !== []) {
        $opts['http']['header'] = implode("\r\n", $headers) . "\r\n";
    }

    $body = @file_get_contents($url, false, stream_context_create($opts));
    $meta = parseResponseHeaders($http_response_header ?? [], $cookies);
    $meta['body'] = (string)$body;
    return $meta;
}

function httpMultipartUpload(string $url, array &$cookies, array $fields, string $fileField, string $filename, string $mime, string $bytes): array
{
    $boundary = '----DGBoundary' . bin2hex(random_bytes(8));
    $payload = '';
    foreach ($fields as $name => $value) {
        $payload .= "--{$boundary}\r\n";
        $payload .= "Content-Disposition: form-data; name=\"{$name}\"\r\n\r\n";
        $payload .= "{$value}\r\n";
    }
    $payload .= "--{$boundary}\r\n";
    $payload .= "Content-Disposition: form-data; name=\"{$fileField}\"; filename=\"{$filename}\"\r\n";
    $payload .= "Content-Type: {$mime}\r\n\r\n";
    $payload .= $bytes . "\r\n";
    $payload .= "--{$boundary}--\r\n";

    $headers = ["Content-Type: multipart/form-data; boundary={$boundary}"];
    if ($cookies !== []) {
        $pairs = [];
        foreach ($cookies as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }

    $opts = [
        'http' => [
            'method'          => 'POST',
            'header'          => implode("\r\n", $headers) . "\r\n",
            'content'         => $payload,
            'follow_location' => 0,
            'ignore_errors'   => true,
            'timeout'         => 15,
        ],
    ];

    $body = @file_get_contents($url, false, stream_context_create($opts));
    $meta = parseResponseHeaders($http_response_header ?? [], $cookies);
    $meta['body'] = (string)$body;
    return $meta;
}

function extractCsrf(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    return '';
}

function removeDirRecursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        if (is_dir($path)) {
            removeDirRecursive($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

// Minimal genuine binary fixtures for PNG, JPEG, and WebP (verified by finfo + getimagesize)
$validPng  = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$validJpeg = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
$validWebp = base64_decode('UklGRh4AAABXRUJQVlA4TBEAAAAvAAAAAAfQ//73v/+BiOh/AAA=');

$rootPdo = serverPdo($dbHost, $dbUser, $dbPass);
$serverProc = null;
$stderrLog = sys_get_temp_dir() . '/dg_m2_srv_err_' . bin2hex(random_bytes(4)) . '.log';

try {
    mkdir($avatarDir, 0750, true);

    // ------------------------------------------------------------------
    // PART 1: Upgrade from Milestone 1 schema -> Milestone 2 (003_member_profiles)
    // ------------------------------------------------------------------
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$upgradeDb}`");
    $rootPdo->exec("CREATE DATABASE `{$upgradeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $upPdo = serverPdo($dbHost, $dbUser, $dbPass, $upgradeDb);

    // Build exact Milestone 1 state (migrations 001 + 002 already applied + existing data)
    $upPdo->exec("CREATE TABLE `schema_migrations` (`version` VARCHAR(100) NOT NULL PRIMARY KEY, `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `users` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `full_name` VARCHAR(120) NOT NULL, `username` VARCHAR(50) NOT NULL UNIQUE, `email` VARCHAR(120) NOT NULL UNIQUE, `phone` VARCHAR(30) NULL, `track` VARCHAR(100) NOT NULL DEFAULT 'Python & Web Development', `experience_level` VARCHAR(50) NOT NULL DEFAULT 'Beginner', `password_hash` VARCHAR(255) NOT NULL, `role` VARCHAR(20) NOT NULL DEFAULT 'member', `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, `last_login` DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `workshops` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(150) NOT NULL, `description` TEXT NOT NULL, `scheduled_date` VARCHAR(100) NOT NULL, `starts_at` DATETIME NULL DEFAULT NULL, `location` VARCHAR(120) NOT NULL, `instructor` VARCHAR(100) NOT NULL, `status` VARCHAR(50) NOT NULL DEFAULT 'Upcoming', `created_by` INT UNSIGNED NULL DEFAULT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `workshop_registrations` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `user_id` INT UNSIGNED NOT NULL, `workshop_id` INT UNSIGNED NOT NULL, `status` ENUM('registered','attended','absent') NOT NULL DEFAULT 'registered', `registered_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `status_updated_at` DATETIME NULL DEFAULT NULL, `status_updated_by` INT UNSIGNED NULL DEFAULT NULL, UNIQUE KEY `uq_workshop_registrations_user_workshop` (`user_id`, `workshop_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("INSERT INTO `schema_migrations` (`version`) VALUES ('001_base_schema'), ('002_workshop_registrations')");
    $upPdo->prepare("INSERT INTO `users` (`full_name`,`username`,`email`,`password_hash`,`role`) VALUES (?,?,?,?,?)")
          ->execute(['Existing Member', 'existing_m1', 'existing@example.com', password_hash('SecretPass1', PASSWORD_DEFAULT), 'member']);
    $upPdo->exec("INSERT INTO `workshops` (`title`,`description`,`scheduled_date`,`starts_at`,`location`,`instructor`,`status`) VALUES ('Existing Workshop','Desc','Saturday, 25 October 2026','2026-10-25 09:00:00','Freetown','Coach','Upcoming')");
    $upPdo->exec("INSERT INTO `workshop_registrations` (`user_id`,`workshop_id`,`status`) VALUES (1, 1, 'attended')");

    $migRes = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($migRes['code'] === 0 && strpos($migRes['stdout'], '003_member_profiles') !== false, 'Upgrade migration 003_member_profiles succeeds on Milestone 1 DB');
    check((int)$upPdo->query("SELECT COUNT(*) FROM `users` WHERE `username` = 'existing_m1'")->fetchColumn() === 1, 'Existing user preserved after migration 003');
    check((int)$upPdo->query("SELECT COUNT(*) FROM `workshops`")->fetchColumn() === 1, 'Existing workshop preserved after migration 003');
    check((int)$upPdo->query("SELECT COUNT(*) FROM `workshop_registrations` WHERE `status` = 'attended'")->fetchColumn() === 1, 'Existing workshop registration preserved after migration 003');
    check((int)$upPdo->query("SELECT COUNT(*) FROM `interests`")->fetchColumn() === 8, 'Migration 003 seeds 8 canonical learning interests');

    $migRes2 = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($migRes2['code'] === 0 && strpos($migRes2['stdout'], 'already up to date') !== false, 'Re-running migration 003 is idempotent');

    // ------------------------------------------------------------------
    // PART 2: Fresh install via database/schema.sql + two-member HTTP tests
    // ------------------------------------------------------------------
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$freshDb}`");
    $rootPdo->exec("CREATE DATABASE `{$freshDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $freshPdo = serverPdo($dbHost, $dbUser, $dbPass, $freshDb);

    $schemaSql = file_get_contents($root . '/database/schema.sql');
    $schemaSql = preg_replace('/^\s*--.*$/m', '', $schemaSql);
    $schemaSql = preg_replace('/^\s*CREATE DATABASE.*?;\s*$/ms', '', $schemaSql);
    $schemaSql = preg_replace('/^\s*USE\s+`[^`]+`;\s*$/m', '', $schemaSql);
    foreach (array_filter(array_map('trim', explode(';', $schemaSql))) as $stmtSql) {
        if ($stmtSql !== '') {
            $freshPdo->exec($stmtSql);
        }
    }

    $freshMig = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($freshMig['code'] === 0 && strpos($freshMig['stdout'], 'already up to date') !== false, 'Fresh schema.sql matches all 3 migrations');

    // Start local PHP built-in server with router.php enforcing storage/ privacy
    $port = 18094;
    $baseUrl = "http://127.0.0.1:{$port}";
    $serverEnv = array_merge($_ENV, getenv(), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0', 'DG_AVATAR_DIR' => $avatarDir,
    ]);
    $serverProc = proc_open(
        escapeshellarg($phpBin) . " -d error_reporting=E_ALL -d display_errors=0 -d log_errors=1 -d error_log=" . escapeshellarg($stderrLog) . " -S 127.0.0.1:{$port} -t " . escapeshellarg($root) . ' ' . escapeshellarg($root . '/router.php'),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $stderrLog, 'a']],
        $serverPipes,
        $root,
        $serverEnv
    );
    usleep(600000);

    // Direct storage & private path regression checks (using router.php on local PHP server)
    $guestCookies = [];
    $probeFile = $root . '/storage/avatars/avatar_999999_' . bin2hex(random_bytes(16)) . '.png';
    $probeName = basename($probeFile);
    $probeCreated = @file_put_contents($probeFile, $validPng) !== false;
    try {
        check(httpRequest('GET', "{$baseUrl}/storage/avatars/.gitkeep", $guestCookies)['status'] === 403, 'Direct guest request to /storage/avatars/.gitkeep returns HTTP 403');
        check(httpRequest('GET', "{$baseUrl}/storage/.htaccess", $guestCookies)['status'] === 403, 'Direct guest request to /storage/.htaccess returns HTTP 403');
        check(httpRequest('GET', "{$baseUrl}/assets/../storage/avatars/.gitkeep", $guestCookies)['status'] === 403, 'Path traversal to /storage/ returns HTTP 403');
        if ($probeCreated) {
            check(httpRequest('GET', "{$baseUrl}/storage/avatars/{$probeName}", $guestCookies)['status'] === 403, 'Direct guest fetch of uploaded file in /storage/avatars/ returns HTTP 403');
        }
    } finally {
        if ($probeCreated) {
            @unlink($probeFile);
        }
    }

    // Signed-out visitor cannot fetch avatar.php or call profile endpoints
    check(httpRequest('GET', "{$baseUrl}/avatar.php", $guestCookies)['status'] === 403, 'Signed-out GET avatar.php returns HTTP 403');
    $rGuestProf = httpRequest('POST', "{$baseUrl}/profile_update.php", $guestCookies, ['full_name' => 'Anon']);
    check($rGuestProf['status'] === 302 && strpos((string)$rGuestProf['location'], 'login.php') !== false, 'Signed-out POST profile_update.php redirects to login.php');

    // Register & log in Member A and Member B
    $cookiesA = [];
    $rgA = httpRequest('GET', "{$baseUrl}/register.php", $cookiesA);
    httpRequest('POST', "{$baseUrl}/register.php", $cookiesA, [
        'csrf_token' => extractCsrf($rgA['body']), 'full_name' => 'Aminata Sesay', 'username' => 'aminata_s',
        'email' => 'aminata@example.com', 'phone' => '+232 76 111111',
        'track' => 'Python & Django Web Development', 'experience_level' => 'Beginner',
        'password' => 'PassAminata1!', 'confirm_password' => 'PassAminata1!', 'terms' => 'on',
    ]);
    $lgA = httpRequest('GET', "{$baseUrl}/login.php", $cookiesA);
    $liA = httpRequest('POST', "{$baseUrl}/login.php", $cookiesA, [
        'csrf_token' => extractCsrf($lgA['body']), 'login_identifier' => 'aminata_s', 'password' => 'PassAminata1!',
    ]);
    check($liA['status'] === 302, 'Member A logged in');

    $cookiesB = [];
    $rgB = httpRequest('GET', "{$baseUrl}/register.php", $cookiesB);
    httpRequest('POST', "{$baseUrl}/register.php", $cookiesB, [
        'csrf_token' => extractCsrf($rgB['body']), 'full_name' => 'Fatmata Kamara', 'username' => 'fatmata_k',
        'email' => 'fatmata@example.com', 'phone' => '+232 76 222222',
        'track' => 'Web Fundamentals (HTML/CSS)', 'experience_level' => 'Complete Beginner',
        'password' => 'PassFatmata1!', 'confirm_password' => 'PassFatmata1!', 'terms' => 'on',
    ]);
    $lgB = httpRequest('GET', "{$baseUrl}/login.php", $cookiesB);
    $liB = httpRequest('POST', "{$baseUrl}/login.php", $cookiesB, [
        'csrf_token' => extractCsrf($lgB['body']), 'login_identifier' => 'fatmata_k', 'password' => 'PassFatmata1!',
    ]);
    check($liB['status'] === 302, 'Member B logged in');

    $idA = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'aminata_s'")->fetchColumn();
    $idB = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'fatmata_k'")->fetchColumn();

    // Check Member A initial dashboard (excluding required copyright footer): no hard-coded student details, initials fallback shown
    $dashA = httpRequest('GET', "{$baseUrl}/dashboard.php", $cookiesA);
    check($dashA['status'] === 200, 'Member A dashboard loads');
    $dashMainOnly = explode('<footer class="site-footer">', $dashA['body'], 2)[0];
    check(
        strpos($dashMainOnly, '905004463') === false
        && strpos($dashMainOnly, 'Student ID Number') === false
        && strpos($dashMainOnly, 'Academic Program') === false
        && strpos($dashMainOnly, 'Current Semester') === false
        && strpos($dashMainOnly, 'BSC(Hons) Software Engineering') === false,
        'Hard-coded student details omitted from dashboard and My Profile tab'
    );
    check(strpos($dashA['body'], 'data-profile-avatar="initials">AS<') !== false && strpos($dashA['body'], 'data-sidebar-avatar="initials">AS<') !== false, 'Initials fallback renders before any photo upload');

    // Method & CSRF enforcement
    check(httpRequest('GET', "{$baseUrl}/profile_update.php", $cookiesA)['status'] === 405, 'GET profile_update.php returns HTTP 405');
    check(httpRequest('GET', "{$baseUrl}/profile_avatar.php", $cookiesA)['status'] === 405, 'GET profile_avatar.php returns HTTP 405');
    check(httpRequest('POST', "{$baseUrl}/profile_update.php", $cookiesA, ['csrf_token' => 'bad', 'full_name' => 'X'])['status'] === 400, 'Invalid CSRF on profile_update.php returns HTTP 400');
    check(httpRequest('POST', "{$baseUrl}/profile_avatar.php", $cookiesA, ['csrf_token' => 'bad', 'avatar_action' => 'remove'])['status'] === 400, 'Invalid CSRF on profile_avatar.php returns HTTP 400');

    $csrfA = extractCsrf($dashA['body']);

    // Fetch canonical interest IDs for python, django, php-mysql
    $interestMap = $freshPdo->query("SELECT `slug`, `id` FROM `interests`")->fetchAll(PDO::FETCH_KEY_PAIR);
    $chosenIds = [(int)$interestMap['python'], (int)$interestMap['django'], (int)$interestMap['php-mysql']];

    // Member A updates profile while tampering user_id = Member B's ID
    $rEditA = httpRequest('POST', "{$baseUrl}/profile_update.php", $cookiesA, [
        'csrf_token' => $csrfA,
        'user_id'    => $idB, // tampered field: must be ignored
        'id'         => $idB, // tampered field: must be ignored
        'full_name'  => 'Aminata M. Sesay',
        'phone'      => '+232 78 555000',
        'bio'        => 'Building <script>alert(1)</script> Python & Django apps in Freetown.',
        'interests'  => $chosenIds,
    ]);
    check($rEditA['status'] === 302 && strpos((string)$rEditA['location'], 'dashboard.php#profile') !== false, 'Member A profile edit redirects cleanly');

    // Confirm Member A updated and Member B untouched
    $dashA2 = httpRequest('GET', "{$baseUrl}/dashboard.php", $cookiesA);
    check(strpos($dashA2['body'], 'Aminata M. Sesay') !== false && strpos($dashA2['body'], '+232 78 555000') !== false, 'Member A updated name and phone appear after refresh');
    check(strpos($dashA2['body'], '<script>alert(1)</script>') === false && strpos($dashA2['body'], '&lt;script&gt;alert(1)&lt;/script&gt;') !== false, 'Member A bio is escaped against XSS');
    check(
        strpos($dashA2['body'], 'data-interest-slug="python"') !== false
        && strpos($dashA2['body'], 'data-interest-slug="django"') !== false
        && strpos($dashA2['body'], 'data-interest-slug="php-mysql"') !== false,
        'Member A saved learning interests render on My Profile tab'
    );

    $rowB = $freshPdo->query("SELECT `full_name`, `phone`, `bio` FROM `users` WHERE `id` = {$idB}")->fetch();
    $bIntCount = (int)$freshPdo->query("SELECT COUNT(*) FROM `user_interests` WHERE `user_id` = {$idB}")->fetchColumn();
    check($rowB['full_name'] === 'Fatmata Kamara' && $rowB['phone'] === '+232 76 222222' && $rowB['bio'] === null && $bIntCount === 0, 'Member A cannot modify Member B profile even with tampered user_id');

    // Invalid profile edit input is rejected server-side without overwriting saved data
    $rBadEdit = httpRequest('POST', "{$baseUrl}/profile_update.php", $cookiesA, [
        'csrf_token' => $csrfA,
        'full_name'  => 'A',
        'phone'      => 'not-a-phone!!!',
        'bio'        => str_repeat('x', 505),
        'interests'  => [999999],
    ]);
    check($rBadEdit['status'] === 302, 'Invalid profile input redirects back to form');
    $dashBad = httpRequest('GET', "{$baseUrl}/dashboard.php", $cookiesA);
    check(strpos($dashBad['body'], 'data-profile-errors="1"') !== false, 'Validation errors display on My Profile tab');
    $rowA = $freshPdo->query("SELECT `full_name`, `phone` FROM `users` WHERE `id` = {$idA}")->fetch();
    check($rowA['full_name'] === 'Aminata M. Sesay' && $rowA['phone'] === '+232 78 555000', 'Invalid profile submission preserves previously saved values');

    // Member A uploads valid PNG avatar
    $rPng = httpMultipartUpload(
        "{$baseUrl}/profile_avatar.php",
        $cookiesA,
        ['csrf_token' => $csrfA, 'avatar_action' => 'upload', 'user_id' => (string)$idB],
        'avatar',
        '../../evil.php.png',
        'image/png',
        $validPng
    );
    check($rPng['status'] === 302, 'Valid PNG upload redirects cleanly');

    $pngFilename = (string)$freshPdo->query("SELECT `avatar_filename` FROM `users` WHERE `id` = {$idA}")->fetchColumn();
    check(preg_match('/^avatar_' . $idA . '_[a-f0-9]{32}\.png$/', $pngFilename) === 1, 'Server generated safe random PNG filename');
    check(is_file($avatarDir . '/' . $pngFilename), 'PNG file saved in non-web storage directory');
    check($freshPdo->query("SELECT `avatar_filename` FROM `users` WHERE `id` = {$idB}")->fetchColumn() === null, 'Tampered user_id during avatar upload did not affect Member B');

    $dashAPhoto = httpRequest('GET', "{$baseUrl}/dashboard.php", $cookiesA);
    check(
        strpos($dashAPhoto['body'], 'data-profile-avatar="photo"') !== false
        && strpos($dashAPhoto['body'], 'data-sidebar-avatar="photo"') !== false
        && strpos($dashAPhoto['body'], 'data-header-avatar="photo"') !== false,
        'Uploaded photo displays in profile, sidebar, and header'
    );

    $avA = httpRequest('GET', "{$baseUrl}/avatar.php", $cookiesA);
    check($avA['status'] === 200 && ($avA['headers']['content-type'] ?? '') === 'image/png' && ($avA['headers']['x-content-type-options'] ?? '') === 'nosniff' && $avA['body'] === $validPng, 'avatar.php streams Member A PNG with safe headers');
    check(httpRequest('GET', "{$baseUrl}/avatar.php", $cookiesB)['status'] === 404, 'Member B avatar.php returns 404 (no cross-user leak)');
    check(httpRequest('GET', "{$baseUrl}/storage/avatars/{$pngFilename}", $guestCookies)['status'] === 403, 'Direct guest request to Member A avatar path under /storage/avatars/ returns HTTP 403');
    check(httpRequest('GET', "{$baseUrl}/storage/avatars/{$pngFilename}", $cookiesB)['status'] === 403, 'Direct Member B request to Member A avatar path under /storage/avatars/ returns HTTP 403');
    check(httpRequest('GET', "{$baseUrl}/storage/avatars/{$pngFilename}", $cookiesA)['status'] === 403, 'Direct Member A request to /storage/avatars/ returns HTTP 403 (must use avatar.php)');

    // Invalid uploads MUST preserve Member A's existing PNG photo
    $invalidCases = [
        ['PHP script disguised as .jpg', 'shell.jpg', 'image/jpeg', '<?php echo "exec"; ?>'],
        ['SVG disguised as .png', 'pic.png', 'image/png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
        ['Oversized file (> 2 MB)', 'huge.png', 'image/png', $validPng . str_repeat("\0", 2 * 1024 * 1024 + 64)],
    ];
    foreach ($invalidCases as [$desc, $fname, $fmime, $fbytes]) {
        $rInv = httpMultipartUpload(
            "{$baseUrl}/profile_avatar.php",
            $cookiesA,
            ['csrf_token' => $csrfA, 'avatar_action' => 'upload'],
            'avatar',
            $fname,
            $fmime,
            $fbytes
        );
        check($rInv['status'] === 302, "Rejected invalid upload ({$desc})");
        $stillFilename = (string)$freshPdo->query("SELECT `avatar_filename` FROM `users` WHERE `id` = {$idA}")->fetchColumn();
        check($stillFilename === $pngFilename && is_file($avatarDir . '/' . $pngFilename), "Existing photo preserved after failed upload ({$desc})");
    }

    // Replace PNG with valid JPEG -> old PNG deleted, JPEG streamed
    $rJpg = httpMultipartUpload(
        "{$baseUrl}/profile_avatar.php",
        $cookiesA,
        ['csrf_token' => $csrfA, 'avatar_action' => 'upload'],
        'avatar',
        'portrait.jpg',
        'image/jpeg',
        $validJpeg
    );
    check($rJpg['status'] === 302, 'Valid JPEG replacement redirects cleanly');
    $jpgFilename = (string)$freshPdo->query("SELECT `avatar_filename` FROM `users` WHERE `id` = {$idA}")->fetchColumn();
    check(preg_match('/^avatar_' . $idA . '_[a-f0-9]{32}\.jpg$/', $jpgFilename) === 1, 'Server generated safe JPEG filename');
    check(!file_exists($avatarDir . '/' . $pngFilename) && is_file($avatarDir . '/' . $jpgFilename), 'Old PNG removed and new JPEG stored');
    $avJpg = httpRequest('GET', "{$baseUrl}/avatar.php", $cookiesA);
    check($avJpg['status'] === 200 && ($avJpg['headers']['content-type'] ?? '') === 'image/jpeg', 'avatar.php streams replaced JPEG');

    // Replace JPEG with valid WebP -> old JPEG deleted, WebP streamed
    $rWebp = httpMultipartUpload(
        "{$baseUrl}/profile_avatar.php",
        $cookiesA,
        ['csrf_token' => $csrfA, 'avatar_action' => 'upload'],
        'avatar',
        'portrait.webp',
        'image/webp',
        $validWebp
    );
    check($rWebp['status'] === 302, 'Valid WebP replacement redirects cleanly');
    $webpFilename = (string)$freshPdo->query("SELECT `avatar_filename` FROM `users` WHERE `id` = {$idA}")->fetchColumn();
    check(preg_match('/^avatar_' . $idA . '_[a-f0-9]{32}\.webp$/', $webpFilename) === 1, 'Server generated safe WebP filename');
    check(!file_exists($avatarDir . '/' . $jpgFilename) && is_file($avatarDir . '/' . $webpFilename), 'Old JPEG removed and new WebP stored');
    $avWebp = httpRequest('GET', "{$baseUrl}/avatar.php", $cookiesA);
    check($avWebp['status'] === 200 && ($avWebp['headers']['content-type'] ?? '') === 'image/webp', 'avatar.php streams replaced WebP');

    // Logout & re-login as Member A -> verify edits, interests, and WebP photo all persist
    httpRequest('GET', "{$baseUrl}/logout.php", $cookiesA);
    check(httpRequest('GET', "{$baseUrl}/avatar.php", $cookiesA)['status'] === 403, 'After logout, avatar.php returns HTTP 403');
    $lgA2 = httpRequest('GET', "{$baseUrl}/login.php", $cookiesA);
    $liA2 = httpRequest('POST', "{$baseUrl}/login.php", $cookiesA, [
        'csrf_token' => extractCsrf($lgA2['body']), 'login_identifier' => 'aminata_s', 'password' => 'PassAminata1!',
    ]);
    check($liA2['status'] === 302, 'Member A re-logged in');

    $dashRelogin = httpRequest('GET', "{$baseUrl}/dashboard.php", $cookiesA);
    check(
        strpos($dashRelogin['body'], 'Aminata M. Sesay') !== false
        && strpos($dashRelogin['body'], '+232 78 555000') !== false
        && strpos($dashRelogin['body'], 'data-interest-slug="python"') !== false
        && strpos($dashRelogin['body'], 'data-profile-avatar="photo"') !== false,
        'Profile edits, learning interests, and photo persist after re-login'
    );
    $avRelogin = httpRequest('GET', "{$baseUrl}/avatar.php", $cookiesA);
    check($avRelogin['status'] === 200 && $avRelogin['body'] === $validWebp, 'WebP avatar still streams after re-login');

    // Member A removes photo -> DB cleared, disk file deleted, initials fallback restored
    $csrfA2 = extractCsrf($dashRelogin['body']);
    $rRemove = httpRequest('POST', "{$baseUrl}/profile_avatar.php", $cookiesA, [
        'csrf_token' => $csrfA2, 'avatar_action' => 'remove',
    ]);
    check($rRemove['status'] === 302, 'Remove photo POST redirects cleanly');
    check($freshPdo->query("SELECT `avatar_filename` FROM `users` WHERE `id` = {$idA}")->fetchColumn() === null, 'Database avatar_filename cleared on removal');
    check(!file_exists($avatarDir . '/' . $webpFilename), 'Old WebP file deleted from disk on removal');
    check(httpRequest('GET', "{$baseUrl}/avatar.php", $cookiesA)['status'] === 404, 'avatar.php returns 404 after removal');

    $dashRemoved = httpRequest('GET', "{$baseUrl}/dashboard.php", $cookiesA);
    check(
        strpos($dashRemoved['body'], 'data-profile-avatar="initials">AS<') !== false
        && strpos($dashRemoved['body'], 'data-sidebar-avatar="initials">AS<') !== false
        && strpos($dashRemoved['body'], 'data-header-avatar="initials">AS<') !== false,
        'Initials fallback restored across profile, sidebar, and header after photo removal'
    );

    // Check PHP server error log for any warnings, notices, or deprecations
    $errContent = is_file($stderrLog) ? (string)file_get_contents($stderrLog) : '';
    $phpIssues = [];
    foreach (explode("\n", $errContent) as $line) {
        if (preg_match('/PHP (Warning|Notice|Deprecated|Fatal error|Parse error)/i', $line)) {
            $phpIssues[] = $line;
        }
    }
    if ($phpIssues !== []) {
        fwrite(STDERR, "PHP log issues:\n" . implode("\n", $phpIssues) . "\n");
    }
    check($phpIssues === [], 'Zero PHP warnings, notices, deprecations, or fatal errors during Milestone 2 run');

    echo PHP_EOL . "All {$passed} Milestone 2 checks passed." . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    $failed = true;
} finally {
    if (is_resource($serverProc)) {
        proc_terminate($serverProc);
        proc_close($serverProc);
    }
    removeDirRecursive($avatarDir);
    @unlink($stderrLog);
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$upgradeDb}`");
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$freshDb}`");
}
exit(!empty($failed) ? 1 : 0);
