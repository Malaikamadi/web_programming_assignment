<?php
/**
 * End-to-end Milestone 6 verification harness (CLI only).
 *
 *   php tests/verify_milestone6.php
 *
 * Uses disposable databases (`djangogirls_sl_m6_upgrade` and `djangogirls_sl_m6_fresh`)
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

$upgradeDb = 'djangogirls_sl_m6_upgrade';
$freshDb   = 'djangogirls_sl_m6_fresh';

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
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $status = (int)$m[1];
        } elseif (stripos($h, 'Location:') === 0) {
            $location = trim(substr($h, 9));
        } elseif (stripos($h, 'Set-Cookie:') === 0) {
            $raw = trim(substr($h, 11));
            $parts = explode(';', $raw);
            if (strpos($parts[0], '=') !== false) {
                [$ck, $cv] = explode('=', $parts[0], 2);
                $ck = trim($ck);
                $cv = trim($cv);
                if ($cv === '' || stripos($raw, 'Max-Age=0') !== false) {
                    unset($cookies[$ck]);
                } else {
                    $cookies[$ck] = $cv;
                }
            }
        }
    }

    return ['status' => $status, 'location' => $location, 'body' => (string)$body];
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
        'email' => $email, 'phone' => '+23276100066',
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

$rootPdo = serverPdo($dbHost, $dbUser, $dbPass);
$serverProc = null;
$stderrLog = sys_get_temp_dir() . '/dg_m6_srv_err_' . bin2hex(random_bytes(4)) . '.log';

try {
    // ------------------------------------------------------------------
    // PART 1: Upgrade from Milestone 5 schema -> Milestone 6 (007_curriculum_progress)
    // ------------------------------------------------------------------
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$upgradeDb}`");
    $rootPdo->exec("CREATE DATABASE `{$upgradeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $upPdo = serverPdo($dbHost, $dbUser, $dbPass, $upgradeDb);

    // Exact Milestone 5 state (001..006 applied, without curriculum tables)
    $upPdo->exec("CREATE TABLE `schema_migrations` (`version` VARCHAR(100) NOT NULL PRIMARY KEY, `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `users` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `full_name` VARCHAR(120) NOT NULL, `username` VARCHAR(50) NOT NULL UNIQUE, `email` VARCHAR(120) NOT NULL UNIQUE, `phone` VARCHAR(30) NULL, `track` VARCHAR(100) NOT NULL DEFAULT 'Python & Web Development', `experience_level` VARCHAR(50) NOT NULL DEFAULT 'Beginner', `bio` TEXT NULL DEFAULT NULL, `avatar_filename` VARCHAR(120) NULL DEFAULT NULL, `password_hash` VARCHAR(255) NOT NULL, `role` VARCHAR(20) NOT NULL DEFAULT 'member', `is_active` TINYINT(1) NOT NULL DEFAULT 1, `suspended_at` DATETIME NULL DEFAULT NULL, `suspended_by` INT UNSIGNED NULL DEFAULT NULL, `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, `last_login` DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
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
    $upPdo->exec("INSERT INTO `schema_migrations` (`version`) VALUES ('001_base_schema'), ('002_workshop_registrations'), ('003_member_profiles'), ('004_resource_library'), ('005_community_and_mentorship'), ('006_user_account_status')");

    $upPdo->prepare("INSERT INTO `users` (`full_name`, `username`, `email`, `password_hash`, `role`, `is_active`) VALUES (?, ?, ?, ?, 'member', 1)")
          ->execute(['M5 Preserved Member', 'm5_member', 'm5@example.com', password_hash('KeepMe123!', PASSWORD_BCRYPT)]);
    $upUserId = (int)$upPdo->lastInsertId();
    $upPdo->prepare("INSERT INTO `workshops` (`title`, `description`, `scheduled_date`, `starts_at`, `location`, `instructor`, `status`) VALUES (?, ?, ?, ?, ?, ?, 'Upcoming')")
          ->execute(['M5 Workshop', 'Preserved workshop', 'Monday, 1 June 2026', '2026-06-01 09:00:00', 'Freetown', 'Coach']);
    $upWsId = (int)$upPdo->lastInsertId();
    $upPdo->prepare("INSERT INTO `workshop_registrations` (`user_id`, `workshop_id`, `status`) VALUES (?, ?, 'attended')")
          ->execute([$upUserId, $upWsId]);

    $mig1 = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($mig1['code'] === 0 && strpos($mig1['stdout'], '007_curriculum_progress') !== false, 'Upgrade from Milestone 5 applies 007_curriculum_progress');

    $upMods = $upPdo->query("SELECT `slug`, `title`, `description`, `stage_label`, `sort_order` FROM `curriculum_modules` ORDER BY `sort_order` ASC, `id` ASC")->fetchAll();
    check(
        count($upMods) === 4
        && $upMods[0]['title'] === 'Module 1: Web Foundations, HTML5 & CSS3'
        && $upMods[1]['title'] === 'Module 2: Python Fundamentals & Problem Solving'
        && $upMods[2]['title'] === 'Module 3: Server-Side Web Development, Auth & MySQL'
        && $upMods[3]['title'] === 'Module 4: Django Web Framework & Deployment',
        'Upgrade seeds all 4 curriculum modules in original syllabus order'
    );
    check(
        (int)$upPdo->query("SELECT COUNT(*) FROM `users` WHERE `username` = 'm5_member'")->fetchColumn() === 1
        && (int)$upPdo->query("SELECT COUNT(*) FROM `workshop_registrations` WHERE `user_id` = {$upUserId} AND `status` = 'attended'")->fetchColumn() === 1,
        'Upgrade preserves existing Milestone 5 users and workshop attendance records'
    );

    $mig2 = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check(
        $mig2['code'] === 0
        && strpos($mig2['stdout'], 'already up to date') !== false
        && (int)$upPdo->query("SELECT COUNT(*) FROM `curriculum_modules`")->fetchColumn() === 4,
        'Re-running migration 007 is idempotent and creates no duplicate modules'
    );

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
    check($freshMig['code'] === 0 && strpos($freshMig['stdout'], 'already up to date') !== false, 'Fresh schema.sql matches all 7 migrations cleanly');

    $freshMods = $freshPdo->query("SELECT `id`, `slug`, `title`, `description`, `stage_label`, `sort_order` FROM `curriculum_modules` ORDER BY `sort_order` ASC, `id` ASC")->fetchAll();
    check(
        count($freshMods) === 4 && array_column($freshMods, 'title') === array_column($upMods, 'title'),
        'Fresh install and upgraded database contain the exact same 4 ordered curriculum modules'
    );

    $mod1Id = (int)$freshMods[0]['id'];
    $mod2Id = (int)$freshMods[1]['id'];
    $mod3Id = (int)$freshMods[2]['id'];
    $mod4Id = (int)$freshMods[3]['id'];

    // Insert an inactive module to confirm unavailable module validation
    $freshPdo->exec("
        INSERT INTO `curriculum_modules` (`slug`, `title`, `description`, `stage_label`, `sort_order`, `is_active`)
        VALUES ('draft-module', 'Draft Module', 'Not published to members.', 'Draft', 99, 0)
    ");
    $inactiveModId = (int)$freshPdo->query("SELECT `id` FROM `curriculum_modules` WHERE `slug` = 'draft-module'")->fetchColumn();

    // Start local built-in PHP server via router.php
    $port = 18099;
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
    // PART 3: Access control, HTTP method, CSRF, and validation guards
    // ------------------------------------------------------------------
    $guestCookies = [];
    $rGuestPost = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $guestCookies, [
        'module_id' => $mod1Id, 'progress_action' => 'complete',
    ]);
    check(
        $rGuestPost['status'] === 302 && strpos((string)$rGuestPost['location'], 'login.php') !== false
        && (int)$freshPdo->query("SELECT COUNT(*) FROM `member_module_progress`")->fetchColumn() === 0,
        'Guest POST to curriculum_progress.php redirects to login.php without writing records'
    );

    // Register Admin, Member A, and Member B
    registerAccount($baseUrl, 'Admin Freetown', 'm6_admin', 'm6admin@example.com', 'AdminPass123!');
    registerAccount($baseUrl, 'Isatu Bangura', 'isatu_b', 'isatu@example.com', 'MemberPass123!');
    registerAccount($baseUrl, 'Fatmata Koroma', 'fatmata_k', 'fatmata@example.com', 'MemberPass123!');

    $promote = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/make_admin.php') . ' m6_admin', [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($promote['code'] === 0, 'Admin account promoted via CLI');

    $isatuId = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'isatu_b'")->fetchColumn();
    $fatmataId = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'fatmata_k'")->fetchColumn();

    $adminCookies = loginAccount($baseUrl, 'm6_admin', 'AdminPass123!');
    $isatuCookies = loginAccount($baseUrl, 'isatu_b', 'MemberPass123!');
    $fatmataCookies = loginAccount($baseUrl, 'fatmata_k', 'MemberPass123!');

    $isatuDash0 = httpRequest('GET', "{$baseUrl}/dashboard.php", $isatuCookies);
    $isatuCsrf = extractCsrf($isatuDash0['body']);
    $fatmataDash0 = httpRequest('GET', "{$baseUrl}/dashboard.php", $fatmataCookies);
    $fatmataCsrf = extractCsrf($fatmataDash0['body']);

    check(
        strpos($isatuDash0['body'], 'data-curriculum-count="overview">0 of 4<') !== false
        && strpos($isatuDash0['body'], 'data-curriculum-percent="overview">') !== false
        && strpos($isatuDash0['body'], 'data-curriculum-count="track">0 of 4<') !== false
        && strpos($isatuDash0['body'], 'Module 1: Web Foundations, HTML5 &amp; CSS3') !== false
        && strpos($isatuDash0['body'], 'Draft Module') === false,
        'Dashboard renders 0 of 4 progress on Overview & Curriculum tabs and excludes inactive modules'
    );

    // GET -> 405, invalid CSRF -> 400, invalid action -> 400
    $rGetAction = httpRequest('GET', "{$baseUrl}/curriculum_progress.php", $isatuCookies);
    check($rGetAction['status'] === 405, 'GET curriculum_progress.php returns HTTP 405');

    $rBadCsrf = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $isatuCookies, [
        'csrf_token' => 'bad-token', 'module_id' => $mod1Id, 'progress_action' => 'complete',
    ]);
    check($rBadCsrf['status'] === 400, 'Invalid CSRF on curriculum_progress.php returns HTTP 400');

    $rBadAction = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $isatuCookies, [
        'csrf_token' => $isatuCsrf, 'module_id' => $mod1Id, 'progress_action' => 'toggle',
    ]);
    check($rBadAction['status'] === 400, 'Unsupported progress_action returns HTTP 400');

    // Invalid / nonexistent / inactive module IDs rejected with validation message
    foreach (['abc', '0', '999999', (string)$inactiveModId] as $badId) {
        $rInvalid = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $isatuCookies, [
            'csrf_token' => $isatuCsrf, 'module_id' => $badId, 'progress_action' => 'complete',
        ]);
        check($rInvalid['status'] === 302, "Invalid/unavailable module_id ({$badId}) redirects safely");
    }
    $dashAfterInvalid = httpRequest('GET', "{$baseUrl}/dashboard.php", $isatuCookies);
    check(
        strpos($dashAfterInvalid['body'], 'not available') !== false
        && (int)$freshPdo->query("SELECT COUNT(*) FROM `member_module_progress`")->fetchColumn() === 0,
        'Invalid and inactive module IDs display validation feedback and create zero records'
    );

    // ------------------------------------------------------------------
    // PART 4: Independent two-member progress, idempotency, persistence & undo
    // ------------------------------------------------------------------
    // Member A (Isatu) marks Module 1 complete
    $rM1 = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $isatuCookies, [
        'csrf_token' => $isatuCsrf, 'module_id' => $mod1Id, 'progress_action' => 'complete',
    ]);
    check($rM1['status'] === 302 && strpos((string)$rM1['location'], 'dashboard.php#track') !== false, 'Member A marks Module 1 complete');

    $isatuDash1 = httpRequest('GET', "{$baseUrl}/dashboard.php", $isatuCookies);
    check(
        strpos($isatuDash1['body'], 'Marked &quot;Module 1: Web Foundations, HTML5 &amp; CSS3&quot; as complete.') !== false
        && strpos($isatuDash1['body'], 'data-curriculum-count="overview">1 of 4<') !== false
        && strpos($isatuDash1['body'], 'data-curriculum-count="track">1 of 4<') !== false
        && preg_match('/data-curriculum-percent="overview">\s*25%\s*</s', $isatuDash1['body']) === 1
        && preg_match('/data-curriculum-percent="track">\s*25%\s*</s', $isatuDash1['body']) === 1
        && preg_match('/data-curriculum-module="' . $mod1Id . '"\s+data-module-slug="web-foundations"\s+data-module-completed="1"/', $isatuDash1['body']) === 1
        && strpos($isatuDash1['body'], 'Mark incomplete') !== false,
        'Overview and Curriculum tabs both show 1 of 4 (25%) and Module 1 completed state'
    );

    // Repeated "Mark complete" submission is idempotent (leaves exactly 1 row)
    $rM1Dup = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $isatuCookies, [
        'csrf_token' => $isatuCsrf, 'module_id' => $mod1Id, 'progress_action' => 'complete',
    ]);
    check(
        $rM1Dup['status'] === 302
        && (int)$freshPdo->query("SELECT COUNT(*) FROM `member_module_progress` WHERE `user_id` = {$isatuId} AND `module_id` = {$mod1Id}")->fetchColumn() === 1,
        'Repeated Mark complete submission leaves exactly one record'
    );

    // Confirm database UNIQUE (user_id, module_id) constraint directly rejects duplicate inserts
    $uniqueBlocked = false;
    try {
        $freshPdo->prepare("INSERT INTO `member_module_progress` (`user_id`, `module_id`) VALUES (?, ?)")
                 ->execute([$isatuId, $mod1Id]);
    } catch (PDOException $e) {
        $uniqueBlocked = ($e->getCode() === '23000' || (($e->errorInfo[1] ?? null) === 1062));
    }
    check($uniqueBlocked, 'Database UNIQUE (user_id, module_id) constraint blocks duplicate rows');

    // Member A marks Module 2 complete while passing a tampered user_id (Member B) -> only Member A updates
    $rM2Tamper = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $isatuCookies, [
        'csrf_token' => $isatuCsrf, 'module_id' => $mod2Id, 'progress_action' => 'complete', 'user_id' => $fatmataId,
    ]);
    check(
        $rM2Tamper['status'] === 302
        && (int)$freshPdo->query("SELECT COUNT(*) FROM `member_module_progress` WHERE `user_id` = {$isatuId}")->fetchColumn() === 2
        && (int)$freshPdo->query("SELECT COUNT(*) FROM `member_module_progress` WHERE `user_id` = {$fatmataId}")->fetchColumn() === 0,
        'Tampered user_id is ignored; completion always applies strictly to authenticated session member'
    );

    // Member B (Fatmata) marks Module 4 complete independently
    $rBM4 = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $fatmataCookies, [
        'csrf_token' => $fatmataCsrf, 'module_id' => $mod4Id, 'progress_action' => 'complete',
    ]);
    check($rBM4['status'] === 302, 'Member B marks Module 4 complete independently');

    $fatmataDash1 = httpRequest('GET', "{$baseUrl}/dashboard.php", $fatmataCookies);
    $isatuDash2 = httpRequest('GET', "{$baseUrl}/dashboard.php", $isatuCookies);
    check(
        strpos($fatmataDash1['body'], 'data-curriculum-count="overview">1 of 4<') !== false
        && preg_match('/data-curriculum-percent="overview">\s*25%\s*</s', $fatmataDash1['body']) === 1
        && strpos($isatuDash2['body'], 'data-curriculum-count="overview">2 of 4<') !== false
        && preg_match('/data-curriculum-percent="overview">\s*50%\s*</s', $isatuDash2['body']) === 1,
        'Two member accounts maintain independent curriculum progress (50% vs 25%)'
    );

    // Persistence across logout & re-login for Member A
    httpRequest('GET', "{$baseUrl}/logout.php", $isatuCookies);
    $isatuCookies = loginAccount($baseUrl, 'isatu_b', 'MemberPass123!');
    $isatuDashRelog = httpRequest('GET', "{$baseUrl}/dashboard.php", $isatuCookies);
    $isatuCsrf = extractCsrf($isatuDashRelog['body']);
    check(
        strpos($isatuDashRelog['body'], 'data-curriculum-count="overview">2 of 4<') !== false
        && strpos($isatuDashRelog['body'], 'data-curriculum-count="track">2 of 4<') !== false
        && preg_match('/data-curriculum-percent="track">\s*50%\s*</s', $isatuDashRelog['body']) === 1,
        'Curriculum progress persists across logout and re-login'
    );

    // Mark incomplete decreases progress and repeated Mark incomplete stays idempotent
    $rUndoM2 = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $isatuCookies, [
        'csrf_token' => $isatuCsrf, 'module_id' => $mod2Id, 'progress_action' => 'incomplete',
    ]);
    check($rUndoM2['status'] === 302, 'Member A marks Module 2 incomplete');

    $isatuDashUndo = httpRequest('GET', "{$baseUrl}/dashboard.php", $isatuCookies);
    check(
        strpos($isatuDashUndo['body'], 'data-curriculum-count="overview">1 of 4<') !== false
        && strpos($isatuDashUndo['body'], 'data-curriculum-count="track">1 of 4<') !== false
        && preg_match('/data-curriculum-percent="overview">\s*25%\s*</s', $isatuDashUndo['body']) === 1
        && strpos($isatuDashUndo['body'], 'Marked &quot;Module 2: Python Fundamentals &amp; Problem Solving&quot; as incomplete.') !== false,
        'Marking a module incomplete decreases Overview & Curriculum progress cleanly (50% -> 25%)'
    );

    $rUndoDup = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $isatuCookies, [
        'csrf_token' => $isatuCsrf, 'module_id' => $mod2Id, 'progress_action' => 'incomplete',
    ]);
    check(
        $rUndoDup['status'] === 302
        && (int)$freshPdo->query("SELECT COUNT(*) FROM `member_module_progress` WHERE `user_id` = {$isatuId}")->fetchColumn() === 1,
        'Repeated Mark incomplete submission is idempotent'
    );

    // ------------------------------------------------------------------
    // PART 5: Workshop attendance and curriculum progress remain separate
    // ------------------------------------------------------------------
    $awGet = httpRequest('GET', "{$baseUrl}/admin_workshops.php", $adminCookies);
    $awCsrf = extractCsrf($awGet['body']);
    $futureDate = (new DateTime('+14 days'))->format('Y-m-d\T09:00');
    httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => $awCsrf, 'workshop_action' => 'create',
        'title' => 'Freetown Django Lab', 'description' => 'Hands-on session.',
        'starts_at' => $futureDate, 'location' => 'Limkokwing Lab', 'instructor' => 'Admin Freetown',
    ]);
    $wsId = (int)$freshPdo->query("SELECT `id` FROM `workshops` WHERE `title` = 'Freetown Django Lab'")->fetchColumn();

    httpRequest('POST', "{$baseUrl}/workshop_register.php", $isatuCookies, [
        'csrf_token' => $isatuCsrf, 'workshop_id' => $wsId,
    ]);
    $regId = (int)$freshPdo->query("SELECT `id` FROM `workshop_registrations` WHERE `user_id` = {$isatuId} AND `workshop_id` = {$wsId}")->fetchColumn();
    $attGet = httpRequest('GET', "{$baseUrl}/admin_attendance.php?workshop_id={$wsId}", $adminCookies);
    httpRequest('POST', "{$baseUrl}/admin_attendance.php?workshop_id={$wsId}", $adminCookies, [
        'csrf_token' => extractCsrf($attGet['body']), 'workshop_id' => $wsId,
        'registration_id' => $regId, 'status' => 'attended',
    ]);

    $dashAfterWs = httpRequest('GET', "{$baseUrl}/dashboard.php", $isatuCookies);
    check(
        strpos($dashAfterWs['body'], 'data-workshop-attendance-count="overview">1 attended out of 1 registered<') !== false
        && preg_match('/data-workshop-attendance-percent="overview">\s*100%\s*</s', $dashAfterWs['body']) === 1
        && strpos($dashAfterWs['body'], 'data-curriculum-count="overview">1 of 4<') !== false
        && preg_match('/data-curriculum-percent="overview">\s*25%\s*</s', $dashAfterWs['body']) === 1,
        'Attending a workshop updates workshop attendance (100%) without altering curriculum progress (25%)'
    );

    // Completing another curriculum module updates curriculum (50%) without changing workshop attendance (100%)
    httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $isatuCookies, [
        'csrf_token' => $isatuCsrf, 'module_id' => $mod3Id, 'progress_action' => 'complete',
    ]);
    $dashAfterMod3 = httpRequest('GET', "{$baseUrl}/dashboard.php", $isatuCookies);
    check(
        strpos($dashAfterMod3['body'], 'data-curriculum-count="overview">2 of 4<') !== false
        && preg_match('/data-curriculum-percent="overview">\s*50%\s*</s', $dashAfterMod3['body']) === 1
        && strpos($dashAfterMod3['body'], 'data-workshop-attendance-count="overview">1 attended out of 1 registered<') !== false,
        'Completing a curriculum module updates curriculum progress (50%) separately from workshop attendance'
    );

    // ------------------------------------------------------------------
    // PART 6: Suspended member cannot change curriculum progress
    // ------------------------------------------------------------------
    $auGet = httpRequest('GET', "{$baseUrl}/admin_users.php", $adminCookies);
    httpRequest('POST', "{$baseUrl}/admin_users.php", $adminCookies, [
        'csrf_token' => extractCsrf($auGet['body']), 'user_id' => $fatmataId, 'user_action' => 'suspend',
    ]);
    check((int)$freshPdo->query("SELECT `is_active` FROM `users` WHERE `id` = {$fatmataId}")->fetchColumn() === 0, 'Admin suspends Member B');

    $rSuspComplete = httpRequest('POST', "{$baseUrl}/curriculum_progress.php", $fatmataCookies, [
        'csrf_token' => $fatmataCsrf, 'module_id' => $mod1Id, 'progress_action' => 'complete',
    ]);
    check(
        $rSuspComplete['status'] === 302 && strpos((string)$rSuspComplete['location'], 'login.php') !== false
        && (int)$freshPdo->query("SELECT COUNT(*) FROM `member_module_progress` WHERE `user_id` = {$fatmataId} AND `module_id` = {$mod1Id}")->fetchColumn() === 0,
        'Suspended member with existing session is blocked from changing curriculum progress'
    );

    // ------------------------------------------------------------------
    // PART 7: Empty curriculum handled cleanly without division by zero
    // ------------------------------------------------------------------
    $freshPdo->exec("UPDATE `curriculum_modules` SET `is_active` = 0");
    $dashEmpty = httpRequest('GET', "{$baseUrl}/dashboard.php", $isatuCookies);
    check(
        $dashEmpty['status'] === 200
        && strpos($dashEmpty['body'], 'data-curriculum-count="overview">0 of 0<') !== false
        && strpos($dashEmpty['body'], 'data-curriculum-count="track">0 of 0<') !== false
        && strpos($dashEmpty['body'], 'No modules available') !== false
        && strpos($dashEmpty['body'], 'data-curriculum-empty="1"') !== false,
        'Empty curriculum renders 0 of 0 and empty state cleanly without dividing by zero'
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
    check(!$hasPhpProblem, 'Zero PHP warnings, notices, or deprecations during Milestone 6 HTTP suite');

    echo PHP_EOL . "All {$passed} Milestone 6 checks passed." . PHP_EOL;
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
