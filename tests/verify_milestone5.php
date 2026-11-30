<?php
/**
 * End-to-end Milestone 5 verification harness (CLI only).
 *
 *   php tests/verify_milestone5.php
 *
 * Uses disposable databases (`djangogirls_sl_m5_upgrade` and `djangogirls_sl_m5_fresh`)
 * and drops them in the finally block. Requires PHP 8+ (pdo_mysql) and MySQL/MariaDB.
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

$upgradeDb = 'djangogirls_sl_m5_upgrade';
$freshDb   = 'djangogirls_sl_m5_fresh';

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
    $status = 0;
    $location = null;
    $respHeaders = [];
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $status = (int)$m[1];
        } else {
            $colon = strpos($h, ':');
            if ($colon !== false) {
                $name = strtolower(trim(substr($h, 0, $colon)));
                $val = trim(substr($h, $colon + 1));
                $respHeaders[$name] = $val;
                if ($name === 'location') {
                    $location = $val;
                } elseif ($name === 'set-cookie') {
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
    }

    return [
        'status'   => $status,
        'location' => $location,
        'headers'  => $respHeaders,
        'body'     => (string)$body,
    ];
}

function extractCsrf(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    return '';
}

function registerAccount(string $baseUrl, string $fullName, string $username, string $email, string $password): void
{
    $cookies = [];
    $rg = httpRequest('GET', "{$baseUrl}/register.php", $cookies);
    $rReg = httpRequest('POST', "{$baseUrl}/register.php", $cookies, [
        'csrf_token' => extractCsrf($rg['body']), 'full_name' => $fullName, 'username' => $username,
        'email' => $email, 'phone' => '+23276100099',
        'track' => 'Python & Django Web Development', 'experience_level' => 'Beginner',
        'password' => $password, 'confirm_password' => $password, 'terms' => 'on',
    ]);
    if ($rReg['status'] !== 302) {
        throw new RuntimeException("Registration failed for {$username}");
    }
}

function loginAccount(string $baseUrl, string $identifier, string $password): array
{
    $cookies = [];
    $lg = httpRequest('GET', "{$baseUrl}/login.php", $cookies);
    $rLog = httpRequest('POST', "{$baseUrl}/login.php", $cookies, [
        'csrf_token' => extractCsrf($lg['body']), 'login_identifier' => $identifier, 'password' => $password,
    ]);
    if ($rLog['status'] !== 302) {
        throw new RuntimeException("Login failed for {$identifier} (HTTP {$rLog['status']})");
    }
    return $cookies;
}

function parseCsvRows(string $csv): array
{
    $rows = [];
    $fh = fopen('php://temp', 'r+b');
    fwrite($fh, $csv);
    rewind($fh);
    while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $rows[] = $row;
    }
    fclose($fh);
    return $rows;
}

function findCsvMetric(array $rows, string $metricName): ?string
{
    foreach ($rows as $row) {
        if (count($row) >= 3 && $row[1] === $metricName) {
            return (string)$row[2];
        }
    }
    return null;
}

$rootPdo = serverPdo($dbHost, $dbUser, $dbPass);
$serverProc = null;
$stderrLog = sys_get_temp_dir() . '/dg_m5_srv_err_' . bin2hex(random_bytes(4)) . '.log';

try {
    // ------------------------------------------------------------------
    // PART 1: Upgrade from Milestone 4 schema -> Milestone 5 (006_user_account_status)
    // ------------------------------------------------------------------
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$upgradeDb}`");
    $rootPdo->exec("CREATE DATABASE `{$upgradeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $upPdo = serverPdo($dbHost, $dbUser, $dbPass, $upgradeDb);

    // Build exact Milestone 4 state (001..005 applied, without is_active/suspended_* columns)
    $upPdo->exec("CREATE TABLE `schema_migrations` (`version` VARCHAR(100) NOT NULL PRIMARY KEY, `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `users` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `full_name` VARCHAR(120) NOT NULL, `username` VARCHAR(50) NOT NULL UNIQUE, `email` VARCHAR(120) NOT NULL UNIQUE, `phone` VARCHAR(30) NULL, `track` VARCHAR(100) NOT NULL DEFAULT 'Python & Web Development', `experience_level` VARCHAR(50) NOT NULL DEFAULT 'Beginner', `bio` TEXT NULL DEFAULT NULL, `avatar_filename` VARCHAR(120) NULL DEFAULT NULL, `password_hash` VARCHAR(255) NOT NULL, `role` VARCHAR(20) NOT NULL DEFAULT 'member', `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, `last_login` DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `workshops` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(150) NOT NULL, `description` TEXT NOT NULL, `scheduled_date` VARCHAR(100) NOT NULL, `starts_at` DATETIME NULL DEFAULT NULL, `location` VARCHAR(120) NOT NULL, `instructor` VARCHAR(100) NOT NULL, `status` VARCHAR(50) NOT NULL DEFAULT 'Upcoming', `created_by` INT UNSIGNED NULL DEFAULT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `workshop_registrations` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `user_id` INT UNSIGNED NOT NULL, `workshop_id` INT UNSIGNED NOT NULL, `status` ENUM('registered','attended','absent') NOT NULL DEFAULT 'registered', `registered_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `status_updated_at` DATETIME NULL DEFAULT NULL, `status_updated_by` INT UNSIGNED NULL DEFAULT NULL, UNIQUE KEY `uq_workshop_registrations_user_workshop` (`user_id`, `workshop_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `interests` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `slug` VARCHAR(60) NOT NULL UNIQUE, `name` VARCHAR(100) NOT NULL, `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `user_interests` (`user_id` INT UNSIGNED NOT NULL, `interest_id` INT UNSIGNED NOT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`user_id`, `interest_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `resources` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(160) NOT NULL, `description` TEXT NOT NULL, `category` VARCHAR(60) NOT NULL, `url` VARCHAR(500) NOT NULL, `status` ENUM('draft','published') NOT NULL DEFAULT 'draft', `created_by` INT UNSIGNED NULL DEFAULT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `resource_interests` (`resource_id` INT UNSIGNED NOT NULL, `interest_id` INT UNSIGNED NOT NULL, PRIMARY KEY (`resource_id`, `interest_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `forum_threads` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `user_id` INT UNSIGNED NOT NULL, `title` VARCHAR(160) NOT NULL, `body` TEXT NOT NULL, `is_hidden` TINYINT(1) NOT NULL DEFAULT 0, `hidden_at` DATETIME NULL DEFAULT NULL, `hidden_by` INT UNSIGNED NULL DEFAULT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `forum_replies` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `thread_id` INT UNSIGNED NOT NULL, `user_id` INT UNSIGNED NOT NULL, `body` TEXT NOT NULL, `is_hidden` TINYINT(1) NOT NULL DEFAULT 0, `hidden_at` DATETIME NULL DEFAULT NULL, `hidden_by` INT UNSIGNED NULL DEFAULT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `mentors` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `user_id` INT UNSIGNED NOT NULL UNIQUE, `specialty` VARCHAR(160) NOT NULL, `bio` TEXT NOT NULL, `is_active` TINYINT(1) NOT NULL DEFAULT 1, `managed_by` INT UNSIGNED NULL DEFAULT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `mentorship_requests` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `member_id` INT UNSIGNED NOT NULL, `mentor_id` INT UNSIGNED NOT NULL, `message` TEXT NOT NULL, `status` ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending', `pending_lock` TINYINT(1) GENERATED ALWAYS AS (CASE WHEN `status` = 'pending' THEN 1 ELSE NULL END) STORED, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `responded_at` DATETIME NULL DEFAULT NULL, UNIQUE KEY `uq_mentorship_pending` (`member_id`, `mentor_id`, `pending_lock`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("INSERT INTO `schema_migrations` (`version`) VALUES ('001_base_schema'), ('002_workshop_registrations'), ('003_member_profiles'), ('004_resource_library'), ('005_community_and_mentorship')");

    $upPdo->prepare("INSERT INTO `users` (`full_name`, `username`, `email`, `password_hash`, `role`) VALUES (?, ?, ?, ?, ?)")
          ->execute(['M4 Preserved Member', 'm4_member', 'm4member@example.com', password_hash('KeepMe123!', PASSWORD_BCRYPT), 'member']);
    $upUserId = (int)$upPdo->lastInsertId();
    $upPdo->prepare("INSERT INTO `forum_threads` (`user_id`, `title`, `body`) VALUES (?, ?, ?)")
          ->execute([$upUserId, 'Preserved Thread', 'Existing Milestone 4 discussion content.']);

    $mig1 = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($mig1['code'] === 0 && strpos($mig1['stdout'], '006_user_account_status') !== false, 'Upgrade from Milestone 4 applies 006_user_account_status');

    $upUser = $upPdo->query("SELECT `username`, `is_active`, `suspended_at`, `suspended_by` FROM `users` WHERE `id` = {$upUserId}")->fetch();
    check(
        $upUser !== false && $upUser['username'] === 'm4_member' && (int)$upUser['is_active'] === 1 && $upUser['suspended_at'] === null,
        'Upgrade preserves existing Milestone 4 user as active (is_active = 1)'
    );
    check(
        (int)$upPdo->query("SELECT COUNT(*) FROM `forum_threads` WHERE `title` = 'Preserved Thread'")->fetchColumn() === 1,
        'Upgrade preserves existing forum threads'
    );

    $mig2 = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($mig2['code'] === 0 && strpos($mig2['stdout'], 'already up to date') !== false, 'Re-running migration 006 is idempotent');

    // ------------------------------------------------------------------
    // PART 2: Fresh install via database/schema.sql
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
    check($freshMig['code'] === 0 && strpos($freshMig['stdout'], 'already up to date') !== false, 'Fresh schema.sql matches all 6 migrations cleanly');

    // Start local built-in PHP server via router.php
    $port = 18098;
    $baseUrl = "http://127.0.0.1:{$port}";
    $serverEnv = array_merge($_ENV, getenv(), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    $serverProc = proc_open(
        escapeshellarg($phpBin) . " -d display_errors=0 -d log_errors=1 -d error_reporting=32767 -S 127.0.0.1:{$port} -t " . escapeshellarg($root) . ' ' . escapeshellarg($root . '/router.php'),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $stderrLog, 'w']],
        $serverPipes,
        $root,
        $serverEnv
    );
    usleep(600000);

    // ------------------------------------------------------------------
    // PART 3: Access control (guests & normal members)
    // ------------------------------------------------------------------
    $guestCookies = [];
    foreach (['admin_users.php', 'admin_reports_export.php'] as $path) {
        $r = httpRequest('GET', "{$baseUrl}/{$path}", $guestCookies);
        check($r['status'] === 302 && strpos((string)$r['location'], 'login.php') !== false, "Guest GET {$path} redirects to login.php");
    }

    // Create Admin 1, Member A (will be mentor & suspended/reactivated), Member B (will be promoted to Admin 2), Member C (normal member)
    registerAccount($baseUrl, 'Aminata Admin', 'admin_one', 'admin1@example.com', 'AdminPass123!');
    registerAccount($baseUrl, 'Kadiatu_Mentor Kamara', 'kadiatu_m', 'kadiatu@example.com', 'MemberPass123!');
    registerAccount($baseUrl, 'Binta Sesay', 'binta_s', 'binta@example.com', 'MemberPass123!');
    registerAccount($baseUrl, 'Hawa Conteh', 'hawa_c', 'hawa@example.com', 'MemberPass123!');

    $promote = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/make_admin.php') . ' admin_one', [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($promote['code'] === 0, 'Primary admin promoted via CLI');

    $admin1Id = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'admin_one'")->fetchColumn();
    $kadiatuId = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'kadiatu_m'")->fetchColumn();
    $bintaId = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'binta_s'")->fetchColumn();
    $hawaId = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'hawa_c'")->fetchColumn();

    $adminCookies = loginAccount($baseUrl, 'admin_one', 'AdminPass123!');
    $kadiatuCookies1 = loginAccount($baseUrl, 'kadiatu_m', 'MemberPass123!');
    $kadiatuCookies2 = loginAccount($baseUrl, 'kadiatu_m', 'MemberPass123!');
    $kadiatuCookies3 = loginAccount($baseUrl, 'kadiatu_m', 'MemberPass123!');
    $bintaCookies = loginAccount($baseUrl, 'binta_s', 'MemberPass123!');
    $hawaCookies = loginAccount($baseUrl, 'hawa_c', 'MemberPass123!');

    // Member blocked from admin_users.php (GET & POST) and admin_reports_export.php (GET)
    $rMemUsersGet = httpRequest('GET', "{$baseUrl}/admin_users.php", $hawaCookies);
    check($rMemUsersGet['status'] === 403, 'Signed-in normal member gets HTTP 403 on GET admin_users.php');

    $hawaDash = httpRequest('GET', "{$baseUrl}/dashboard.php", $hawaCookies);
    $hawaCsrf = extractCsrf($hawaDash['body']);
    $rMemUsersPost = httpRequest('POST', "{$baseUrl}/admin_users.php", $hawaCookies, [
        'csrf_token' => $hawaCsrf, 'user_id' => $hawaId, 'user_action' => 'promote_admin',
    ]);
    check($rMemUsersPost['status'] === 403, 'Signed-in normal member gets HTTP 403 on POST admin_users.php');

    $rMemCsv = httpRequest('GET', "{$baseUrl}/admin_reports_export.php", $hawaCookies);
    check($rMemCsv['status'] === 403, 'Signed-in normal member gets HTTP 403 on GET admin_reports_export.php');

    // Invalid CSRF on admin_users.php -> 400
    $rBadCsrfUsers = httpRequest('POST', "{$baseUrl}/admin_users.php", $adminCookies, [
        'csrf_token' => 'invalid-token', 'user_id' => $bintaId, 'user_action' => 'promote_admin',
    ]);
    check($rBadCsrfUsers['status'] === 400, 'Admin POST admin_users.php with invalid CSRF returns HTTP 400');

    // ------------------------------------------------------------------
    // PART 4: User management, search/filters, mentor independence,
    //         last-active-admin concurrency guard, suspension & reactivation
    // ------------------------------------------------------------------
    // Make Kadiatu an active mentor via admin_community.php
    $acGet = httpRequest('GET', "{$baseUrl}/admin_community.php", $adminCookies);
    $acCsrf = extractCsrf($acGet['body']);
    $rAddMentor = httpRequest('POST', "{$baseUrl}/admin_community.php", $adminCookies, [
        'csrf_token' => $acCsrf, 'admin_action' => 'add_mentor',
        'user_id' => $kadiatuId, 'specialty' => 'Python & Backend',
        'bio' => 'Mentoring beginner Django developers in Freetown.', 'is_active' => '1',
    ]);
    check($rAddMentor['status'] === 302, 'Admin adds Kadiatu as an active mentor');
    $kadiatuMentorId = (int)$freshPdo->query("SELECT `id` FROM `mentors` WHERE `user_id` = {$kadiatuId}")->fetchColumn();

    // Give Kadiatu profile bio, a workshop registration (attended), a forum thread & reply, and an incoming mentorship request
    $kDash = httpRequest('GET', "{$baseUrl}/dashboard.php", $kadiatuCookies1);
    $kCsrf = extractCsrf($kDash['body']);
    $kDash2 = httpRequest('GET', "{$baseUrl}/dashboard.php", $kadiatuCookies2);
    $kCsrf2 = extractCsrf($kDash2['body']);
    httpRequest('POST', "{$baseUrl}/profile_update.php", $kadiatuCookies1, [
        'csrf_token' => $kCsrf, 'full_name' => 'Kadiatu_Mentor Kamara', 'phone' => '+23276100088',
        'bio' => 'Preserved Milestone 5 bio for Kadiatu.', 'interests' => [],
    ]);
    httpRequest('POST', "{$baseUrl}/community_action.php", $kadiatuCookies1, [
        'csrf_token' => $kCsrf, 'community_action' => 'create_thread',
        'title' => 'Kadiatu Preserved Thread', 'body' => 'This discussion must survive suspension.',
    ]);
    $kThreadId = (int)$freshPdo->query("SELECT `id` FROM `forum_threads` WHERE `title` = 'Kadiatu Preserved Thread'")->fetchColumn();
    httpRequest('POST', "{$baseUrl}/community_action.php", $kadiatuCookies1, [
        'csrf_token' => $kCsrf, 'community_action' => 'create_reply',
        'thread_id' => $kThreadId, 'body' => 'Kadiatu preserved reply body.',
    ]);

    // Search & filters on admin_users.php (including literal underscore match!)
    $uPage = httpRequest('GET', "{$baseUrl}/admin_users.php", $adminCookies);
    check($uPage['status'] === 200 && strpos($uPage['body'], 'data-admin-user="' . $kadiatuId . '"') !== false, 'Admin Members page lists members');
    $adminCsrf = extractCsrf($uPage['body']);

    $uSearch = httpRequest('GET', "{$baseUrl}/admin_users.php?q=" . urlencode('Kadiatu_Mentor'), $adminCookies);
    check(
        strpos($uSearch['body'], 'data-admin-user="' . $kadiatuId . '"') !== false
        && strpos($uSearch['body'], 'data-admin-user="' . $hawaId . '"') === false,
        'Member search matches literal underscore query and excludes non-matching accounts'
    );

    $uRoleAdmin = httpRequest('GET', "{$baseUrl}/admin_users.php?role=admin", $adminCookies);
    check(
        strpos($uRoleAdmin['body'], 'data-admin-user="' . $admin1Id . '"') !== false
        && strpos($uRoleAdmin['body'], 'data-admin-user="' . $hawaId . '"') === false,
        'Role=admin filter lists only admins'
    );

    // Sole active admin cannot be demoted or suspended
    $rDemoteLast = httpRequest('POST', "{$baseUrl}/admin_users.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'user_id' => $admin1Id, 'user_action' => 'demote_member',
    ]);
    check($rDemoteLast['status'] === 302, 'Demoting last active admin redirects with guard error');
    check(
        (string)$freshPdo->query("SELECT `role` FROM `users` WHERE `id` = {$admin1Id}")->fetchColumn() === 'admin',
        'Last active admin role remains admin after demote attempt'
    );

    $rSuspendLast = httpRequest('POST', "{$baseUrl}/admin_users.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'user_id' => $admin1Id, 'user_action' => 'suspend',
    ]);
    check($rSuspendLast['status'] === 302, 'Suspending last active admin redirects with guard error');
    check(
        (int)$freshPdo->query("SELECT `is_active` FROM `users` WHERE `id` = {$admin1Id}")->fetchColumn() === 1,
        'Last active admin remains active after suspend attempt'
    );

    // Promote Kadiatu to admin and demote back: mentor eligibility remains completely independent
    httpRequest('POST', "{$baseUrl}/admin_users.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'user_id' => $kadiatuId, 'user_action' => 'promote_admin',
    ]);
    check(
        (string)$freshPdo->query("SELECT `role` FROM `users` WHERE `id` = {$kadiatuId}")->fetchColumn() === 'admin'
        && (int)$freshPdo->query("SELECT `is_active` FROM `mentors` WHERE `id` = {$kadiatuMentorId}")->fetchColumn() === 1,
        'Promoting member to admin keeps mentor eligibility intact'
    );

    httpRequest('POST', "{$baseUrl}/admin_users.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'user_id' => $kadiatuId, 'user_action' => 'demote_member',
    ]);
    check(
        (string)$freshPdo->query("SELECT `role` FROM `users` WHERE `id` = {$kadiatuId}")->fetchColumn() === 'member'
        && (int)$freshPdo->query("SELECT `is_active` FROM `mentors` WHERE `id` = {$kadiatuMentorId}")->fetchColumn() === 1,
        'Demoting admin back to member keeps mentor eligibility independent and intact'
    );

    // Concurrent last-active-admin race test: promote Binta so 2 active admins exist, then fire
    // two simultaneous child processes each attempting to demote/suspend the two active admins!
    httpRequest('POST', "{$baseUrl}/admin_users.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'user_id' => $bintaId, 'user_action' => 'promote_admin',
    ]);
    check(
        (int)$freshPdo->query("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin' AND `is_active` = 1")->fetchColumn() === 2,
        'Two active admins exist before concurrency race check'
    );

    $raceWorkerCode = sprintf(
        "require %s; \$db = getDBConnection(); \$res = updateUserAccessAtomically(\$db, (int)\$argv[1], (int)\$argv[2], \$argv[3]); echo json_encode(\$res);",
        var_export($root . '/app/services/admin_users.php', true)
    );
    $raceEnv = array_merge($_ENV, getenv(), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    $p1 = proc_open(
        escapeshellarg($phpBin) . ' -r ' . escapeshellarg($raceWorkerCode) . " -- {$admin1Id} {$bintaId} demote_member",
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes1,
        $root,
        $raceEnv
    );
    $p2 = proc_open(
        escapeshellarg($phpBin) . ' -r ' . escapeshellarg($raceWorkerCode) . " -- {$bintaId} {$admin1Id} suspend",
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes2,
        $root,
        $raceEnv
    );
    $out1 = stream_get_contents($pipes1[1]);
    $out2 = stream_get_contents($pipes2[1]);
    fclose($pipes1[1]); fclose($pipes1[2]); proc_close($p1);
    fclose($pipes2[1]); fclose($pipes2[2]); proc_close($p2);

    $r1Json = json_decode($out1, true);
    $r2Json = json_decode($out2, true);
    $remainingActiveAdmins = (int)$freshPdo->query("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin' AND `is_active` = 1")->fetchColumn();
    check(
        $remainingActiveAdmins === 1 && (($r1Json['ok'] ?? false) xor ($r2Json['ok'] ?? false)),
        'Concurrent demote/suspend of both active admins leaves exactly 1 active admin'
    );

    // Ensure admin_one is active admin and binta is active member for the rest of the suite
    $freshPdo->exec("UPDATE `users` SET `role` = 'admin', `is_active` = 1, `suspended_at` = NULL, `suspended_by` = NULL WHERE `id` = {$admin1Id}");
    $freshPdo->exec("UPDATE `users` SET `role` = 'member', `is_active` = 1, `suspended_at` = NULL, `suspended_by` = NULL WHERE `id` = {$bintaId}");
    $adminCookies = loginAccount($baseUrl, 'admin_one', 'AdminPass123!');
    $uPage2 = httpRequest('GET', "{$baseUrl}/admin_users.php", $adminCookies);
    $adminCsrf = extractCsrf($uPage2['body']);

    // Publish an open workshop before suspending Kadiatu so we can verify registration preservation + blocked action
    $awPage = httpRequest('GET', "{$baseUrl}/admin_workshops.php", $adminCookies);
    $awCsrf = extractCsrf($awPage['body']);
    $future1 = (new DateTime('+15 days'))->format('Y-m-d\T09:30');
    httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => $awCsrf, 'workshop_action' => 'create',
        'title' => 'Freetown Python Foundations', 'description' => 'Intro Python cohort.',
        'starts_at' => $future1, 'location' => 'Limkokwing Lab 1', 'instructor' => 'Aminata Admin',
    ]);
    $w1Id = (int)$freshPdo->query("SELECT `id` FROM `workshops` WHERE `title` = 'Freetown Python Foundations'")->fetchColumn();

    // Kadiatu registers for Workshop 1 and admin marks her attended
    httpRequest('POST', "{$baseUrl}/workshop_register.php", $kadiatuCookies1, [
        'csrf_token' => $kCsrf, 'workshop_id' => $w1Id,
    ]);
    $kRegId = (int)$freshPdo->query("SELECT `id` FROM `workshop_registrations` WHERE `user_id` = {$kadiatuId} AND `workshop_id` = {$w1Id}")->fetchColumn();
    $attGet = httpRequest('GET', "{$baseUrl}/admin_attendance.php?workshop_id={$w1Id}", $adminCookies);
    httpRequest('POST', "{$baseUrl}/admin_attendance.php?workshop_id={$w1Id}", $adminCookies, [
        'csrf_token' => extractCsrf($attGet['body']), 'workshop_id' => $w1Id,
        'registration_id' => $kRegId, 'status' => 'attended',
    ]);

    // Suspend Kadiatu while she has 3 live authenticated sessions!
    $rSuspendK = httpRequest('POST', "{$baseUrl}/admin_users.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'user_id' => $kadiatuId, 'user_action' => 'suspend',
    ]);
    check($rSuspendK['status'] === 302, 'Admin suspends Kadiatu');
    check(
        (int)$freshPdo->query("SELECT `is_active` FROM `users` WHERE `id` = {$kadiatuId}")->fetchColumn() === 0,
        'Suspended member is_active = 0 in database'
    );

    // Status=suspended filter works on admin_users.php
    $uSuspFilter = httpRequest('GET', "{$baseUrl}/admin_users.php?status=suspended", $adminCookies);
    check(
        strpos($uSuspFilter['body'], 'data-admin-user="' . $kadiatuId . '"') !== false
        && strpos($uSuspFilter['body'], 'data-admin-user="' . $hawaId . '"') === false,
        'Status=suspended filter lists only suspended accounts'
    );

    // Existing session 1 immediately kicked out on GET dashboard.php with suspended notice on login.php
    $rKBlockedDash = httpRequest('GET', "{$baseUrl}/dashboard.php", $kadiatuCookies1);
    check(
        $rKBlockedDash['status'] === 302 && strpos((string)$rKBlockedDash['location'], 'login.php') !== false,
        'Suspended member existing session loses access to dashboard.php on next request'
    );
    $rKLoginNotice = httpRequest('GET', "{$baseUrl}/login.php", $kadiatuCookies1);
    check(strpos($rKLoginNotice['body'], 'suspended') !== false, 'Redirected suspended member sees suspension notice on login.php');

    // Existing session 2 immediately blocked from POST community_action.php (even with valid session CSRF)
    $rKBlockedAction = httpRequest('POST', "{$baseUrl}/community_action.php", $kadiatuCookies2, [
        'csrf_token' => $kCsrf2, 'community_action' => 'create_thread',
        'title' => 'Should Not Post', 'body' => 'Suspended member cannot post.',
    ]);
    check(
        $rKBlockedAction['status'] === 302 && strpos((string)$rKBlockedAction['location'], 'login.php') !== false
        && (int)$freshPdo->query("SELECT COUNT(*) FROM `forum_threads` WHERE `title` = 'Should Not Post'")->fetchColumn() === 0,
        'Suspended member existing session blocked from POST community_action.php'
    );

    // Existing session 3 immediately blocked from avatar.php (403)
    $rKBlockedAvatar = httpRequest('GET', "{$baseUrl}/avatar.php", $kadiatuCookies3);
    check($rKBlockedAvatar['status'] === 403, 'Suspended member existing session blocked from avatar.php (HTTP 403)');

    // Fresh sign-in rejected while suspended
    $kTryCookies = [];
    $lgSusp = httpRequest('GET', "{$baseUrl}/login.php", $kTryCookies);
    $rSuspLogin = httpRequest('POST', "{$baseUrl}/login.php", $kTryCookies, [
        'csrf_token' => extractCsrf($lgSusp['body']), 'login_identifier' => 'kadiatu_m', 'password' => 'MemberPass123!',
    ]);
    check(
        $rSuspLogin['status'] === 200 && strpos($rSuspLogin['body'], 'suspended') !== false,
        'Suspended member cannot sign in via login.php'
    );

    // Suspended mentor is excluded from active directory & cannot receive new mentorship requests
    $hawaDashDuringSusp = httpRequest('GET', "{$baseUrl}/dashboard.php", $hawaCookies);
    check(
        strpos($hawaDashDuringSusp['body'], 'data-mentor-card="' . $kadiatuMentorId . '"') === false,
        'Suspended mentor excluded from active mentor directory'
    );
    $rReqSuspMentor = httpRequest('POST', "{$baseUrl}/mentorship_action.php", $hawaCookies, [
        'csrf_token' => extractCsrf($hawaDashDuringSusp['body']), 'mentorship_action' => 'create_request',
        'mentor_id' => $kadiatuMentorId, 'message' => 'Trying to reach a suspended mentor.',
    ]);
    check(
        $rReqSuspMentor['status'] === 302
        && (int)$freshPdo->query("SELECT COUNT(*) FROM `mentorship_requests` WHERE `mentor_id` = {$kadiatuMentorId}")->fetchColumn() === 0,
        'Mentorship request to suspended mentor is rejected'
    );

    // Reactivate Kadiatu and verify sign-in & full data preservation
    $rReactK = httpRequest('POST', "{$baseUrl}/admin_users.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'user_id' => $kadiatuId, 'user_action' => 'reactivate',
    ]);
    check($rReactK['status'] === 302, 'Admin reactivates Kadiatu');

    $kadiatuReactivatedCookies = loginAccount($baseUrl, 'kadiatu_m', 'MemberPass123!');
    $kDashAfter = httpRequest('GET', "{$baseUrl}/dashboard.php", $kadiatuReactivatedCookies);
    check(
        $kDashAfter['status'] === 200
        && strpos($kDashAfter['body'], 'Preserved Milestone 5 bio for Kadiatu.') !== false
        && strpos($kDashAfter['body'], 'data-status="attended"') !== false
        && strpos($kDashAfter['body'], 'Kadiatu Preserved Thread') !== false
        && (int)$freshPdo->query("SELECT COUNT(*) FROM `forum_replies` WHERE `body` = 'Kadiatu preserved reply body.'")->fetchColumn() === 1
        && (int)$freshPdo->query("SELECT `is_active` FROM `mentors` WHERE `id` = {$kadiatuMentorId}")->fetchColumn() === 1,
        'Reactivation restores sign-in and preserves profile, attendance, forum contributions, and mentor record'
    );

    // ------------------------------------------------------------------
    // PART 5: Workshop editing, legacy date repair, closing, cancelling & reopening
    // ------------------------------------------------------------------
    // Edit Workshop 1 details and date -> existing attended registration preserved
    $awEditGet = httpRequest('GET', "{$baseUrl}/admin_workshops.php?edit={$w1Id}", $adminCookies);
    check($awEditGet['status'] === 200 && strpos($awEditGet['body'], 'Edit Workshop') !== false, 'Admin can load workshop edit form');
    $awCsrf = extractCsrf($awEditGet['body']);

    $future1Updated = (new DateTime('+18 days'))->format('Y-m-d\T11:00');
    $rEditW1 = httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => $awCsrf, 'workshop_action' => 'update', 'workshop_id' => $w1Id,
        'title' => 'Freetown Python Foundations (Updated)', 'description' => 'Updated syllabus description.',
        'starts_at' => $future1Updated, 'location' => 'Limkokwing Auditorium',
        'instructor' => 'Aminata Admin & Coaches', 'status' => 'Upcoming',
    ]);
    check($rEditW1['status'] === 302, 'Admin saves edited workshop details');

    $w1Row = $freshPdo->query("SELECT `title`, `location`, `starts_at` FROM `workshops` WHERE `id` = {$w1Id}")->fetch();
    $kRegRow = $freshPdo->query("SELECT `status` FROM `workshop_registrations` WHERE `id` = {$kRegId}")->fetch();
    check(
        $w1Row['title'] === 'Freetown Python Foundations (Updated)'
        && $w1Row['location'] === 'Limkokwing Auditorium'
        && $kRegRow['status'] === 'attended',
        'Workshop edit updates fields & structured date while preserving existing attended registration'
    );

    // Insert a legacy workshop with starts_at = NULL and verify repair flow
    $freshPdo->exec("
        INSERT INTO `workshops` (`title`, `description`, `scheduled_date`, `starts_at`, `location`, `instructor`, `status`, `created_by`)
        VALUES ('Legacy Undated Cohort', 'Needs structured start date', 'TBA - Autumn 2027', NULL, 'Freetown Hub', 'Legacy Coach', 'Upcoming', {$admin1Id})
    ");
    $wLegacyId = (int)$freshPdo->query("SELECT `id` FROM `workshops` WHERE `title` = 'Legacy Undated Cohort'")->fetchColumn();

    $idxBeforeRepair = httpRequest('GET', "{$baseUrl}/index.php", $guestCookies);
    check(strpos($idxBeforeRepair['body'], 'Legacy Undated Cohort') === false, 'Legacy workshop with NULL starts_at excluded from catalogue');
    httpRequest('POST', "{$baseUrl}/workshop_register.php", $hawaCookies, [
        'csrf_token' => $hawaCsrf, 'workshop_id' => $wLegacyId,
    ]);
    check(
        (int)$freshPdo->query("SELECT COUNT(*) FROM `workshop_registrations` WHERE `workshop_id` = {$wLegacyId}")->fetchColumn() === 0,
        'Registration rejected for legacy undated workshop before repair'
    );

    // Admin repairs missing starts_at via edit form
    $legacyEditGet = httpRequest('GET', "{$baseUrl}/admin_workshops.php?edit={$wLegacyId}", $adminCookies);
    check(strpos($legacyEditGet['body'], 'TBA - Autumn 2027') !== false, 'Edit page displays preserved legacy scheduled_date label');

    $futureLegacyFixed = (new DateTime('+25 days'))->format('Y-m-d\T10:00');
    $rRepair = httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => extractCsrf($legacyEditGet['body']), 'workshop_action' => 'update', 'workshop_id' => $wLegacyId,
        'title' => 'Legacy Undated Cohort', 'description' => 'Now scheduled cleanly.',
        'starts_at' => $futureLegacyFixed, 'location' => 'Freetown Hub',
        'instructor' => 'Legacy Coach', 'status' => 'Upcoming',
    ]);
    check($rRepair['status'] === 302, 'Admin repairs missing start date on legacy workshop');

    $idxAfterRepair = httpRequest('GET', "{$baseUrl}/index.php", $guestCookies);
    check(strpos($idxAfterRepair['body'], 'Legacy Undated Cohort') !== false, 'Repaired legacy workshop appears in open catalogue');

    // Hawa registers for the repaired workshop
    httpRequest('POST', "{$baseUrl}/workshop_register.php", $hawaCookies, [
        'csrf_token' => $hawaCsrf, 'workshop_id' => $wLegacyId,
    ]);
    check(
        (int)$freshPdo->query("SELECT COUNT(*) FROM `workshop_registrations` WHERE `workshop_id` = {$wLegacyId} AND `user_id` = {$hawaId}")->fetchColumn() === 1,
        'Member can register for legacy workshop once start date is repaired'
    );

    // Close registration on Workshop 1 (which Kadiatu already registered/attended for)
    $rCloseW1 = httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => $awCsrf, 'workshop_action' => 'close', 'workshop_id' => $w1Id,
    ]);
    check($rCloseW1['status'] === 302, 'Admin closes registration on Workshop 1');

    $idxClosed = httpRequest('GET', "{$baseUrl}/index.php", $guestCookies);
    check(strpos($idxClosed['body'], 'Freetown Python Foundations (Updated)') === false, 'Closed workshop removed from public catalogue');

    // Hawa tries to register for Closed Workshop 1 -> rejected
    httpRequest('POST', "{$baseUrl}/workshop_register.php", $hawaCookies, [
        'csrf_token' => $hawaCsrf, 'workshop_id' => $w1Id,
    ]);
    check(
        (int)$freshPdo->query("SELECT COUNT(*) FROM `workshop_registrations` WHERE `workshop_id` = {$w1Id} AND `user_id` = {$hawaId}")->fetchColumn() === 0,
        'Registration handler rejects new registration for Closed workshop'
    );

    // Kadiatu's existing registration preserved AND dashboard displays Registration Closed badge
    $kDashClosed = httpRequest('GET', "{$baseUrl}/dashboard.php", $kadiatuReactivatedCookies);
    check(
        strpos($kDashClosed['body'], 'data-workshop-status="Closed"') !== false
        && strpos($kDashClosed['body'], 'Registration Closed') !== false
        && strpos($kDashClosed['body'], 'data-status="attended"') !== false,
        'Closed workshop preserves member registration and shows Registration Closed in history'
    );

    // Cancel repaired Legacy Workshop (which Hawa registered for)
    $rCancelLegacy = httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => $awCsrf, 'workshop_action' => 'cancel', 'workshop_id' => $wLegacyId,
    ]);
    check($rCancelLegacy['status'] === 302, 'Admin cancels workshop');

    $idxCancelled = httpRequest('GET', "{$baseUrl}/index.php", $guestCookies);
    check(strpos($idxCancelled['body'], 'Legacy Undated Cohort') === false, 'Cancelled workshop removed from public catalogue');

    // Binta tries to register for Cancelled workshop -> rejected
    $bDash = httpRequest('GET', "{$baseUrl}/dashboard.php", $bintaCookies);
    $bCsrf = extractCsrf($bDash['body']);
    httpRequest('POST', "{$baseUrl}/workshop_register.php", $bintaCookies, [
        'csrf_token' => $bCsrf, 'workshop_id' => $wLegacyId,
    ]);
    check(
        (int)$freshPdo->query("SELECT COUNT(*) FROM `workshop_registrations` WHERE `workshop_id` = {$wLegacyId} AND `user_id` = {$bintaId}")->fetchColumn() === 0,
        'Registration handler rejects new registration for Cancelled workshop'
    );

    // Hawa's existing registration preserved AND dashboard shows Workshop Cancelled (and does NOT treat it as next upcoming!)
    $hDashCancelled = httpRequest('GET', "{$baseUrl}/dashboard.php", $hawaCookies);
    check(
        strpos($hDashCancelled['body'], 'data-workshop-status="Cancelled"') !== false
        && strpos($hDashCancelled['body'], 'Workshop Cancelled') !== false
        && strpos($hDashCancelled['body'], 'data-member-stat="next-workshop">None yet<') !== false,
        'Cancelled workshop preserves registration, displays Workshop Cancelled, and is excluded from Next Registered'
    );

    // Also publish a zero-registration workshop with a formula-like title to test N/A & CSV injection guard!
    $futureFormula = (new DateTime('+30 days'))->format('Y-m-d\T14:00');
    httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => $awCsrf, 'workshop_action' => 'create',
        'title' => '=SUM(A1:A2) Open Zero-Reg Workshop', 'description' => 'Testing CSV safety and N/A rate.',
        'starts_at' => $futureFormula, 'location' => 'Freetown Innovation Lab', 'instructor' => 'DG Coaches',
    ]);
    $wZeroId = (int)$freshPdo->query("SELECT `id` FROM `workshops` WHERE `title` LIKE '=SUM%'")->fetchColumn();

    // Reopen Workshop 1 momentarily, then close again to confirm reopen works cleanly
    httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => $awCsrf, 'workshop_action' => 'reopen', 'workshop_id' => $w1Id,
    ]);
    check(
        (string)$freshPdo->query("SELECT `status` FROM `workshops` WHERE `id` = {$w1Id}")->fetchColumn() === 'Upcoming',
        'Reopening a future closed workshop restores Upcoming status'
    );
    httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => $awCsrf, 'workshop_action' => 'close', 'workshop_id' => $w1Id,
    ]);

    // ------------------------------------------------------------------
    // PART 6: Engagement reporting & admin-only CSV export
    // ------------------------------------------------------------------
    // Seed controlled forum & mentorship records across two time buckets (recent vs 45 days ago)
    // Backdate Hawa's last_login to 45 days ago -> recent (7d) sign-ins = 3 (admin, kadiatu, binta); 90d = 4
    $freshPdo->exec("UPDATE `users` SET `last_login` = DATE_SUB(NOW(), INTERVAL 45 DAY) WHERE `id` = {$hawaId}");

    // Forum items:
    // - Kadiatu's existing thread ($kThreadId) + reply (both recent, visible) => recent visible: 1 thread, 1 reply
    // - Add 1 old visible thread (45d ago) + 1 old visible reply (45d ago)
    $freshPdo->exec("INSERT INTO `forum_threads` (`user_id`, `title`, `body`, `is_hidden`, `created_at`) VALUES ({$bintaId}, 'Older Visible Thread', '45 days ago', 0, DATE_SUB(NOW(), INTERVAL 45 DAY))");
    $oldThreadId = (int)$freshPdo->lastInsertId();
    $freshPdo->exec("INSERT INTO `forum_replies` (`thread_id`, `user_id`, `body`, `is_hidden`, `created_at`) VALUES ({$oldThreadId}, {$hawaId}, 'Older Visible Reply', 0, DATE_SUB(NOW(), INTERVAL 45 DAY))");

    // - Add 1 recent HIDDEN reply on visible thread -> MUST be excluded
    $freshPdo->exec("INSERT INTO `forum_replies` (`thread_id`, `user_id`, `body`, `is_hidden`, `hidden_at`, `hidden_by`) VALUES ({$kThreadId}, {$bintaId}, 'Hidden Reply Excluded', 1, NOW(), {$admin1Id})");

    // - Add 1 recent HIDDEN thread + 1 recent visible reply inside that hidden thread -> BOTH MUST be excluded
    $freshPdo->exec("INSERT INTO `forum_threads` (`user_id`, `title`, `body`, `is_hidden`, `hidden_at`, `hidden_by`) VALUES ({$bintaId}, 'Hidden Thread Excluded', 'Should never count', 1, NOW(), {$admin1Id})");
    $hiddenThreadId = (int)$freshPdo->lastInsertId();
    $freshPdo->exec("INSERT INTO `forum_replies` (`thread_id`, `user_id`, `body`, `is_hidden`) VALUES ({$hiddenThreadId}, {$hawaId}, 'Reply inside hidden thread', 0)");

    // Mentorship requests (all with secret private message marker that must NEVER appear in CSV or reports):
    $secretMsg = 'PRIVATE_MENTORSHIP_SECRET_9941_DO_NOT_EXPORT';
    $freshPdo->prepare("INSERT INTO `mentorship_requests` (`member_id`, `mentor_id`, `message`, `status`, `created_at`) VALUES (?, ?, ?, 'pending', NOW())")
             ->execute([$hawaId, $kadiatuMentorId, $secretMsg . ' pending']);
    $freshPdo->prepare("INSERT INTO `mentorship_requests` (`member_id`, `mentor_id`, `message`, `status`, `created_at`, `responded_at`) VALUES (?, ?, ?, 'accepted', NOW(), NOW())")
             ->execute([$bintaId, $kadiatuMentorId, $secretMsg . ' accepted']);
    $freshPdo->prepare("INSERT INTO `mentorship_requests` (`member_id`, `mentor_id`, `message`, `status`, `created_at`, `responded_at`) VALUES (?, ?, ?, 'declined', NOW(), NOW())")
             ->execute([$admin1Id, $kadiatuMentorId, $secretMsg . ' declined']);
    // 1 older (45d) accepted request -> only counted in 90d / all windows
    $freshPdo->prepare("INSERT INTO `mentorship_requests` (`member_id`, `mentor_id`, `message`, `status`, `created_at`, `responded_at`) VALUES (?, ?, ?, 'accepted', DATE_SUB(NOW(), INTERVAL 45 DAY), DATE_SUB(NOW(), INTERVAL 44 DAY))")
             ->execute([$hawaId, $kadiatuMentorId, $secretMsg . ' old']);

    // Check 7-day window on admin_reports.php
    // Expected 7d: signins=3 (75.0% of 4), visible threads=1, visible replies=1 (total=2),
    // mentorship total=3 (pending=1, accepted=1, declined=1, acceptance rate=50.0%)
    $rep7 = httpRequest('GET', "{$baseUrl}/admin_reports.php?window=7", $adminCookies);
    check($rep7['status'] === 200, 'Admin reports page loads for window=7');
    check(strpos($rep7['body'], 'Last 7 days') !== false && strpos($rep7['body'], 'data-report-window="7"') !== false, 'Activity time window is explicitly labeled on admin_reports.php');
    check(strpos($rep7['body'], 'data-engagement-metric="signins">3<') !== false, '7-day member sign-ins = 3 (excludes 45-day login)');
    check(
        strpos($rep7['body'], 'data-engagement-metric="forum-threads">1<') !== false
        && strpos($rep7['body'], 'data-engagement-metric="forum-replies">1<') !== false,
        '7-day visible forum metrics = 1 thread, 1 reply (excludes hidden thread, hidden reply, reply in hidden thread, and 45d posts)'
    );
    check(
        strpos($rep7['body'], 'data-engagement-metric="mentorship-total">3<') !== false
        && strpos($rep7['body'], 'data-engagement-metric="mentorship-pending">1<') !== false
        && strpos($rep7['body'], 'data-engagement-metric="mentorship-accepted">1<') !== false
        && strpos($rep7['body'], 'data-engagement-metric="mentorship-declined">1<') !== false
        && strpos($rep7['body'], 'data-engagement-metric="mentorship-acceptance-rate">50.0%<') !== false,
        '7-day mentorship counts by status (1 pending, 1 accepted, 1 declined) and acceptance rate (50.0%) match DB'
    );
    check(strpos($rep7['body'], $secretMsg) === false, 'Private mentorship message text never appears on admin_reports.php');

    // Check CSV export for window=7
    $csv7 = httpRequest('GET', "{$baseUrl}/admin_reports_export.php?window=7", $adminCookies);
    check(
        $csv7['status'] === 200
        && stripos((string)($csv7['headers']['content-type'] ?? ''), 'text/csv') !== false
        && stripos((string)($csv7['headers']['content-disposition'] ?? ''), 'attachment') !== false,
        'Admin CSV export returns 200 with text/csv attachment headers'
    );
    $rows7 = parseCsvRows($csv7['body']);
    check(
        findCsvMetric($rows7, 'Member Sign-ins') === '3'
        && findCsvMetric($rows7, 'Member Sign-in Rate') === '75.0%'
        && findCsvMetric($rows7, 'Visible Forum Threads') === '1'
        && findCsvMetric($rows7, 'Visible Forum Replies') === '1'
        && findCsvMetric($rows7, 'Mentorship Requests (Total)') === '3'
        && findCsvMetric($rows7, 'Mentorship Requests (Pending)') === '1'
        && findCsvMetric($rows7, 'Mentorship Requests (Accepted)') === '1'
        && findCsvMetric($rows7, 'Mentorship Requests (Declined)') === '1'
        && findCsvMetric($rows7, 'Mentorship Acceptance Rate') === '50.0%',
        '7-day CSV export aggregates match on-screen admin_reports.php metrics exactly'
    );
    check(
        strpos($csv7['body'], 'Last 7 days') !== false
        && strpos($csv7['body'], "'=SUM(A1:A2) Open Zero-Reg Workshop") !== false
        && strpos($csv7['body'], ',N/A') !== false,
        'CSV includes explicit window label, escapes spreadsheet formulas, and renders N/A for zero-registration workshop'
    );
    check(
        strpos($csv7['body'], $secretMsg) === false
        && strpos($csv7['body'], '@example.com') === false
        && strpos($csv7['body'], '+23276') === false
        && strpos($csv7['body'], 'Kadiatu_Mentor') === false,
        'CSV excludes private mentorship messages and unnecessary member personal data'
    );

    // Check 90-day window + workshop_status=Closed filter on both HTML and CSV
    // Expected 90d: signins=4, visible threads=2, visible replies=2, mentorship total=4 (1 pending, 2 accepted, 1 declined, 66.7%)
    // Expected Closed workshops: only Workshop 1 (1 reg, 1 attended, 100.0%)
    $rep90Closed = httpRequest('GET', "{$baseUrl}/admin_reports.php?window=90&workshop_status=Closed", $adminCookies);
    check(
        strpos($rep90Closed['body'], 'data-engagement-metric="signins">4<') !== false
        && strpos($rep90Closed['body'], 'data-engagement-metric="forum-threads">2<') !== false
        && strpos($rep90Closed['body'], 'data-engagement-metric="forum-replies">2<') !== false
        && strpos($rep90Closed['body'], 'data-engagement-metric="mentorship-total">4<') !== false
        && strpos($rep90Closed['body'], 'data-engagement-metric="mentorship-accepted">2<') !== false
        && strpos($rep90Closed['body'], 'data-report-total="workshops">1<') !== false
        && strpos($rep90Closed['body'], 'data-report-workshop="' . $w1Id . '"') !== false
        && strpos($rep90Closed['body'], 'data-report-workshop="' . $wLegacyId . '"') === false
        && strpos($rep90Closed['body'], 'data-report-workshop="' . $wZeroId . '"') === false,
        '90-day window and workshop_status=Closed filter update HTML engagement & workshop breakdown accurately'
    );

    $csv90Closed = httpRequest('GET', "{$baseUrl}/admin_reports_export.php?window=90&workshop_status=Closed", $adminCookies);
    $rows90Closed = parseCsvRows($csv90Closed['body']);
    check(
        findCsvMetric($rows90Closed, 'Member Sign-ins') === '4'
        && findCsvMetric($rows90Closed, 'Visible Forum Threads') === '2'
        && findCsvMetric($rows90Closed, 'Visible Forum Replies') === '2'
        && findCsvMetric($rows90Closed, 'Mentorship Requests (Total)') === '4'
        && findCsvMetric($rows90Closed, 'Mentorship Requests (Accepted)') === '2'
        && findCsvMetric($rows90Closed, 'Mentorship Acceptance Rate') === '66.7%'
        && strpos($csv90Closed['body'], 'Freetown Python Foundations (Updated)') !== false
        && strpos($csv90Closed['body'], 'Legacy Undated Cohort') === false
        && strpos($csv90Closed['body'], 'Open Zero-Reg Workshop') === false,
        'Filtered 90-day CSV export matches filtered on-screen aggregates and workshop status filter'
    );

    // Check empty-result handling when no workshops match a status filter (reopen/close none -> delete or switch cancelled)
    $freshPdo->exec("UPDATE `workshops` SET `status` = 'Closed' WHERE `status` = 'Cancelled'");
    $repEmptyWs = httpRequest('GET', "{$baseUrl}/admin_reports.php?window=7&workshop_status=Cancelled", $adminCookies);
    $csvEmptyWs = httpRequest('GET', "{$baseUrl}/admin_reports_export.php?window=7&workshop_status=Cancelled", $adminCookies);
    check(
        $repEmptyWs['status'] === 200
        && strpos($repEmptyWs['body'], 'data-report-total="workshops">0<') !== false
        && strpos($repEmptyWs['body'], 'data-report-total="rate">N/A<') !== false
        && strpos($repEmptyWs['body'], 'No workshops match') !== false
        && $csvEmptyWs['status'] === 200
        && strpos($csvEmptyWs['body'], 'No workshops match') !== false,
        'Empty filtered workshop results render readable empty states and N/A rate on screen and in CSV'
    );

    // Confirm zero PHP warnings / notices / deprecations on server stderr
    if (is_resource($serverProc)) {
        proc_terminate($serverProc);
        proc_close($serverProc);
        $serverProc = null;
    }
    $stderrContent = is_file($stderrLog) ? (string)file_get_contents($stderrLog) : '';
    $hasPhpProblem = (bool)preg_match('/PHP (Fatal error|Warning|Notice|Deprecated|Parse error):/i', $stderrContent);
    if ($hasPhpProblem) {
        fwrite(STDERR, "--- PHP Server Stderr ---\n{$stderrContent}\n");
    }
    check(!$hasPhpProblem, 'Zero PHP warnings, notices, or deprecations during Milestone 5 HTTP suite');

    echo PHP_EOL . "All {$passed} Milestone 5 checks passed." . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    $failed = true;
} finally {
    if (is_resource($serverProc)) {
        proc_terminate($serverProc);
        proc_close($serverProc);
    }
    if (is_file($stderrLog)) {
        @unlink($stderrLog);
    }
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$upgradeDb}`");
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$freshDb}`");
}
exit(!empty($failed) ? 1 : 0);
