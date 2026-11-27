<?php
/**
 * End-to-end Milestone 4 verification harness (CLI only).
 *
 *   php tests/verify_milestone4.php
 *
 * Uses disposable databases (`djangogirls_sl_m4_upgrade` and `djangogirls_sl_m4_fresh`)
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

$upgradeDb = 'djangogirls_sl_m4_upgrade';
$freshDb   = 'djangogirls_sl_m4_fresh';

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

function registerAndLogin(string $baseUrl, string $fullName, string $username, string $email, string $password): array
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
    $lg = httpRequest('GET', "{$baseUrl}/login.php", $cookies);
    $rLog = httpRequest('POST', "{$baseUrl}/login.php", $cookies, [
        'csrf_token' => extractCsrf($lg['body']), 'login_identifier' => $username, 'password' => $password,
    ]);
    if ($rLog['status'] !== 302) {
        throw new RuntimeException("Login failed for {$username}");
    }
    return $cookies;
}

$rootPdo = serverPdo($dbHost, $dbUser, $dbPass);
$serverProc = null;
$stderrLog = sys_get_temp_dir() . '/dg_m4_srv_err_' . bin2hex(random_bytes(4)) . '.log';

try {
    // ------------------------------------------------------------------
    // PART 1: Upgrade from Milestone 3 schema -> Milestone 4 (005_community_and_mentorship)
    // ------------------------------------------------------------------
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$upgradeDb}`");
    $rootPdo->exec("CREATE DATABASE `{$upgradeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $upPdo = serverPdo($dbHost, $dbUser, $dbPass, $upgradeDb);

    // Build exact Milestone 3 state (001..004 applied + preserved records)
    $upPdo->exec("CREATE TABLE `schema_migrations` (`version` VARCHAR(100) NOT NULL PRIMARY KEY, `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `users` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `full_name` VARCHAR(120) NOT NULL, `username` VARCHAR(50) NOT NULL UNIQUE, `email` VARCHAR(120) NOT NULL UNIQUE, `phone` VARCHAR(30) NULL, `track` VARCHAR(100) NOT NULL DEFAULT 'Python & Web Development', `experience_level` VARCHAR(50) NOT NULL DEFAULT 'Beginner', `bio` TEXT NULL DEFAULT NULL, `avatar_filename` VARCHAR(120) NULL DEFAULT NULL, `password_hash` VARCHAR(255) NOT NULL, `role` VARCHAR(20) NOT NULL DEFAULT 'member', `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, `last_login` DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `workshops` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(150) NOT NULL, `description` TEXT NOT NULL, `scheduled_date` VARCHAR(100) NOT NULL, `starts_at` DATETIME NULL DEFAULT NULL, `location` VARCHAR(120) NOT NULL, `instructor` VARCHAR(100) NOT NULL, `status` VARCHAR(50) NOT NULL DEFAULT 'Upcoming', `created_by` INT UNSIGNED NULL DEFAULT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `workshop_registrations` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `user_id` INT UNSIGNED NOT NULL, `workshop_id` INT UNSIGNED NOT NULL, `status` ENUM('registered','attended','absent') NOT NULL DEFAULT 'registered', `registered_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `status_updated_at` DATETIME NULL DEFAULT NULL, `status_updated_by` INT UNSIGNED NULL DEFAULT NULL, UNIQUE KEY `uq_workshop_registrations_user_workshop` (`user_id`, `workshop_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `interests` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `slug` VARCHAR(60) NOT NULL UNIQUE, `name` VARCHAR(100) NOT NULL, `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("INSERT INTO `interests` (`slug`, `name`, `sort_order`) VALUES ('python', 'Python Programming', 1)");
    $upPdo->exec("CREATE TABLE `user_interests` (`user_id` INT UNSIGNED NOT NULL, `interest_id` INT UNSIGNED NOT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`user_id`, `interest_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `resources` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(160) NOT NULL, `description` TEXT NOT NULL, `category` VARCHAR(60) NOT NULL, `url` VARCHAR(500) NOT NULL, `status` ENUM('draft','published') NOT NULL DEFAULT 'draft', `created_by` INT UNSIGNED NULL DEFAULT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `resource_interests` (`resource_id` INT UNSIGNED NOT NULL, `interest_id` INT UNSIGNED NOT NULL, PRIMARY KEY (`resource_id`, `interest_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("INSERT INTO `schema_migrations` (`version`) VALUES ('001_base_schema'), ('002_workshop_registrations'), ('003_member_profiles'), ('004_resource_library')");

    $upPdo->prepare("INSERT INTO `users` (`full_name`,`username`,`email`,`bio`,`password_hash`,`role`) VALUES (?,?,?,?,?,?)")
          ->execute(['M3 User', 'm3_user', 'm3@example.com', 'M3 Bio', password_hash('SecretPass1', PASSWORD_DEFAULT), 'member']);
    $upPdo->exec("INSERT INTO `user_interests` (`user_id`, `interest_id`) VALUES (1, 1)");
    $upPdo->exec("INSERT INTO `workshops` (`title`,`description`,`scheduled_date`,`starts_at`,`location`,`instructor`,`status`) VALUES ('M3 Workshop','Desc','Saturday, 25 October 2026','2026-10-25 09:00:00','Freetown','Coach','Upcoming')");
    $upPdo->exec("INSERT INTO `workshop_registrations` (`user_id`,`workshop_id`,`status`) VALUES (1, 1, 'attended')");
    $upPdo->exec("INSERT INTO `resources` (`title`,`description`,`category`,`url`,`status`) VALUES ('M3 Resource','Desc','tutorial','https://tutorial.djangogirls.org/en/','published')");
    $upPdo->exec("INSERT INTO `resource_interests` (`resource_id`,`interest_id`) VALUES (1, 1)");

    $migRes = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($migRes['code'] === 0 && strpos($migRes['stdout'], '005_community_and_mentorship') !== false, 'Upgrade migration 005_community_and_mentorship succeeds on Milestone 3 DB');
    check(
        (int)$upPdo->query("SELECT COUNT(*) FROM `users` WHERE `username` = 'm3_user'")->fetchColumn() === 1
        && (int)$upPdo->query("SELECT COUNT(*) FROM `user_interests`")->fetchColumn() === 1
        && (int)$upPdo->query("SELECT COUNT(*) FROM `workshops`")->fetchColumn() === 1
        && (int)$upPdo->query("SELECT COUNT(*) FROM `workshop_registrations` WHERE `status` = 'attended'")->fetchColumn() === 1
        && (int)$upPdo->query("SELECT COUNT(*) FROM `resources` WHERE `title` = 'M3 Resource'")->fetchColumn() === 1,
        'Upgrade from Milestone 3 preserves members, interests, workshops, attendance, and resources'
    );

    $migRes2 = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($migRes2['code'] === 0 && strpos($migRes2['stdout'], 'already up to date') !== false, 'Re-running migration 005 is idempotent');

    // ------------------------------------------------------------------
    // PART 2: Fresh install via database/schema.sql + multi-account HTTP checks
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
    check($freshMig['code'] === 0 && strpos($freshMig['stdout'], 'already up to date') !== false, 'Fresh schema.sql matches all 5 migrations');

    $port = 18097;
    $baseUrl = "http://127.0.0.1:{$port}";
    $serverEnv = array_merge($_ENV, getenv(), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    $serverProc = proc_open(
        escapeshellarg($phpBin) . " -d error_reporting=E_ALL -d display_errors=0 -d log_errors=1 -d error_log=" . escapeshellarg($stderrLog) . " -S 127.0.0.1:{$port} -t " . escapeshellarg($root) . ' ' . escapeshellarg($root . '/router.php'),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $stderrLog, 'a']],
        $serverPipes,
        $root,
        $serverEnv
    );
    usleep(600000);

    // 1. Signed-out visitor guards
    $guestCookies = [];
    foreach (['community_thread.php?id=1', 'admin_community.php'] as $path) {
        $r = httpRequest('GET', "{$baseUrl}/{$path}", $guestCookies);
        check($r['status'] === 302 && strpos((string)$r['location'], 'login.php') !== false, "Signed-out GET {$path} redirects to login.php");
    }

    // 2. Create 5 distinct accounts: Admin, Member 1, Member 2, Mentor 1 (non-admin), Mentor 2 (non-admin)
    $adminCookies   = registerAndLogin($baseUrl, 'Community Admin', 'comm_admin', 'comm_admin@example.com', 'AdminPass123!');
    $member1Cookies = registerAndLogin($baseUrl, 'Zainab Koroma', 'zainab_m1', 'zainab@example.com', 'MemberPass1!');
    $member2Cookies = registerAndLogin($baseUrl, 'Hawa Mansaray', 'hawa_m2', 'hawa@example.com', 'MemberPass2!');
    $mentor1Cookies = registerAndLogin($baseUrl, 'Coach Mariama', 'mentor_one', 'mentor1@example.com', 'MentorPass1!');
    $mentor2Cookies = registerAndLogin($baseUrl, 'Coach Kadija', 'mentor_two', 'mentor2@example.com', 'MentorPass2!');

    $promote = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/make_admin.php') . ' comm_admin', [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($promote['code'] === 0, 'Admin account promoted via CLI');

    $m1Dash = httpRequest('GET', "{$baseUrl}/dashboard.php", $member1Cookies);
    $m2Dash = httpRequest('GET', "{$baseUrl}/dashboard.php", $member2Cookies);
    $mentor1Dash = httpRequest('GET', "{$baseUrl}/dashboard.php", $mentor1Cookies);
    $mentor2Dash = httpRequest('GET', "{$baseUrl}/dashboard.php", $mentor2Cookies);
    $adminComm = httpRequest('GET', "{$baseUrl}/admin_community.php", $adminCookies);

    $m1Csrf = extractCsrf($m1Dash['body']);
    $m2Csrf = extractCsrf($m2Dash['body']);
    $mentor1Csrf = extractCsrf($mentor1Dash['body']);
    $mentor2Csrf = extractCsrf($mentor2Dash['body']);
    $adminCsrf = extractCsrf($adminComm['body']);

    // Method & CSRF & Role guards
    check(httpRequest('GET', "{$baseUrl}/community_action.php", $member1Cookies)['status'] === 405, 'GET community_action.php returns HTTP 405');
    check(httpRequest('GET', "{$baseUrl}/mentorship_action.php", $member1Cookies)['status'] === 405, 'GET mentorship_action.php returns HTTP 405');
    check(httpRequest('POST', "{$baseUrl}/community_action.php", $member1Cookies, ['csrf_token' => 'bad', 'community_action' => 'create_thread'])['status'] === 400, 'Invalid CSRF on community_action.php returns HTTP 400');
    check(httpRequest('POST', "{$baseUrl}/mentorship_action.php", $member1Cookies, ['csrf_token' => 'bad', 'mentorship_action' => 'create_request'])['status'] === 400, 'Invalid CSRF on mentorship_action.php returns HTTP 400');
    check(httpRequest('GET', "{$baseUrl}/admin_community.php", $member1Cookies)['status'] === 403, 'Normal member gets HTTP 403 on GET admin_community.php');
    check(httpRequest('POST', "{$baseUrl}/admin_community.php", $member1Cookies, ['csrf_token' => $m1Csrf, 'admin_action' => 'hide_thread', 'thread_id' => 1])['status'] === 403, 'Normal member gets HTTP 403 on POST admin_community.php');

    // ------------------------------------------------------------------
    // PART 3: Discussion Forum Workflow + Admin Moderation (Hide/Restore)
    // ------------------------------------------------------------------
    // Invalid thread rejected
    $rBadThread = httpRequest('POST', "{$baseUrl}/community_action.php", $member1Cookies, [
        'csrf_token' => $m1Csrf, 'community_action' => 'create_thread', 'title' => 'Hi', 'body' => 'Short',
    ]);
    check($rBadThread['status'] === 302 && (int)$freshPdo->query("SELECT COUNT(*) FROM `forum_threads`")->fetchColumn() === 0, 'Invalid thread input rejected without saving');
    $m1DashErr = httpRequest('GET', "{$baseUrl}/dashboard.php", $member1Cookies);
    check(strpos($m1DashErr['body'], 'data-thread-errors="1"') !== false, 'Thread validation errors display on dashboard');

    // Member 1 starts a thread with HTML/script characters
    $rThread = httpRequest('POST', "{$baseUrl}/community_action.php", $member1Cookies, [
        'csrf_token' => $m1Csrf,
        'community_action' => 'create_thread',
        'title' => 'Help with <script>alert(1)</script> Python virtualenvs',
        'body'  => 'How do I activate my <b>venv</b> on Windows before the Freetown workshop?',
    ]);
    check($rThread['status'] === 302 && preg_match('/community_thread\.php\?id=(\d+)/', (string)$rThread['location'], $tm) === 1, 'Member 1 starts a new discussion thread');
    $threadId = (int)$tm[1];

    // Member 2 sees thread in dashboard list with author name & escaped plain text
    $m2DashList = httpRequest('GET', "{$baseUrl}/dashboard.php", $member2Cookies);
    check(
        strpos($m2DashList['body'], 'data-thread-row="' . $threadId . '"') !== false
        && strpos($m2DashList['body'], 'Zainab Koroma') !== false
        && strpos($m2DashList['body'], '<script>alert(1)</script>') === false
        && strpos($m2DashList['body'], '&lt;script&gt;alert(1)&lt;/script&gt;') !== false,
        'Member 2 sees thread in list with author display name and escaped plain text'
    );

    // Member 2 opens thread, tests invalid reply, then posts a valid reply
    $tViewM2 = httpRequest('GET', "{$baseUrl}/community_thread.php?id={$threadId}", $member2Cookies);
    check($tViewM2['status'] === 200 && strpos($tViewM2['body'], 'data-thread-reply-count="0"') !== false, 'Member 2 opens thread and sees 0 replies');

    httpRequest('POST', "{$baseUrl}/community_action.php", $member2Cookies, [
        'csrf_token' => $m2Csrf, 'community_action' => 'create_reply', 'thread_id' => $threadId, 'body' => 'x',
    ]);
    check((int)$freshPdo->query("SELECT COUNT(*) FROM `forum_replies`")->fetchColumn() === 0, 'Invalid short reply rejected');

    $rReply = httpRequest('POST', "{$baseUrl}/community_action.php", $member2Cookies, [
        'csrf_token' => $m2Csrf, 'community_action' => 'create_reply', 'thread_id' => $threadId,
        'body' => 'Run <img src=x onerror=alert(1)> myvenv\\Scripts\\activate in PowerShell.',
    ]);
    check($rReply['status'] === 302, 'Member 2 posts reply cleanly');
    $replyId = (int)$freshPdo->query("SELECT `id` FROM `forum_replies` WHERE `thread_id` = {$threadId} LIMIT 1")->fetchColumn();

    $tViewM1 = httpRequest('GET', "{$baseUrl}/community_thread.php?id={$threadId}", $member1Cookies);
    check(
        strpos($tViewM1['body'], 'data-reply-id="' . $replyId . '"') !== false
        && strpos($tViewM1['body'], 'Hawa Mansaray') !== false
        && strpos($tViewM1['body'], '<img src=x') === false
        && strpos($tViewM1['body'], 'data-thread-reply-count="1"') !== false,
        'Member 1 sees Member 2 reply escaped cleanly with updated count 1'
    );

    // Admin hides individual reply -> preserved in DB, excluded from member thread view & reply counts
    $rHideReply = httpRequest('POST', "{$baseUrl}/admin_community.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'admin_action' => 'hide_reply', 'reply_id' => $replyId,
    ]);
    check($rHideReply['status'] === 302, 'Admin hides reply');
    check((int)$freshPdo->query("SELECT `is_hidden` FROM `forum_replies` WHERE `id` = {$replyId}")->fetchColumn() === 1, 'Hidden reply record preserved in DB');

    $tViewHiddenReply = httpRequest('GET', "{$baseUrl}/community_thread.php?id={$threadId}", $member1Cookies);
    $m1DashHiddenReply = httpRequest('GET', "{$baseUrl}/dashboard.php", $member1Cookies);
    check(
        strpos($tViewHiddenReply['body'], 'data-reply-id="' . $replyId . '"') === false
        && strpos($tViewHiddenReply['body'], 'data-thread-reply-count="0"') !== false
        && strpos($m1DashHiddenReply['body'], 'data-thread-row="' . $threadId . '" data-thread-replies="0"') !== false,
        'Hidden reply excluded from member view and reply counts'
    );

    // Admin restores reply -> reappears with count 1
    httpRequest('POST', "{$baseUrl}/admin_community.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'admin_action' => 'restore_reply', 'reply_id' => $replyId,
    ]);
    $tViewRestoredReply = httpRequest('GET', "{$baseUrl}/community_thread.php?id={$threadId}", $member1Cookies);
    check(strpos($tViewRestoredReply['body'], 'data-reply-id="' . $replyId . '"') !== false && strpos($tViewRestoredReply['body'], 'data-thread-reply-count="1"') !== false, 'Restored reply reappears with count 1');

    // Admin hides thread -> preserved in DB, excluded from member list/count, HTTP 404 on direct view & reply POST
    httpRequest('POST', "{$baseUrl}/admin_community.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'admin_action' => 'hide_thread', 'thread_id' => $threadId,
    ]);
    check((int)$freshPdo->query("SELECT `is_hidden` FROM `forum_threads` WHERE `id` = {$threadId}")->fetchColumn() === 1, 'Hidden thread preserved in DB');
    $m2DashHiddenThread = httpRequest('GET', "{$baseUrl}/dashboard.php", $member2Cookies);
    check(
        strpos($m2DashHiddenThread['body'], 'data-thread-row="' . $threadId . '"') === false
        && strpos($m2DashHiddenThread['body'], 'data-forum-count="0"') !== false,
        'Hidden thread excluded from member list and visible count'
    );
    check(httpRequest('GET', "{$baseUrl}/community_thread.php?id={$threadId}", $member2Cookies)['status'] === 404, 'Direct view of hidden thread returns HTTP 404 to members');
    check(
        httpRequest('POST', "{$baseUrl}/community_action.php", $member2Cookies, [
            'csrf_token' => $m2Csrf, 'community_action' => 'create_reply', 'thread_id' => $threadId, 'body' => 'Should fail on hidden thread',
        ])['status'] === 404,
        'Posting a reply to a hidden thread returns HTTP 404'
    );
    check(httpRequest('GET', "{$baseUrl}/community_thread.php?id={$threadId}", $adminCookies)['status'] === 200, 'Admin can still view hidden thread for moderation');

    // Admin restores thread -> visible again
    httpRequest('POST', "{$baseUrl}/admin_community.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'admin_action' => 'restore_thread', 'thread_id' => $threadId,
    ]);
    check(httpRequest('GET', "{$baseUrl}/community_thread.php?id={$threadId}", $member2Cookies)['status'] === 200, 'Restored thread is accessible to members again');

    // ------------------------------------------------------------------
    // PART 4: Mentorship Directory, Privacy, Ownership & Concurrency Constraint
    // ------------------------------------------------------------------
    $mentor1UserId = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'mentor_one'")->fetchColumn();
    $mentor2UserId = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'mentor_two'")->fetchColumn();

    // Admin adds Mentor 1 and Mentor 2 (leaving their users.role = 'member' untouched!)
    $rAddM1 = httpRequest('POST', "{$baseUrl}/admin_community.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'admin_action' => 'add_mentor', 'user_id' => $mentor1UserId,
        'specialty' => 'Python & Django Backend', 'bio' => 'Five years mentoring first-time Python developers in Freetown.', 'is_active' => '1',
    ]);
    $rAddM2 = httpRequest('POST', "{$baseUrl}/admin_community.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'admin_action' => 'add_mentor', 'user_id' => $mentor2UserId,
        'specialty' => 'HTML, CSS & Responsive UI', 'bio' => 'Frontend engineer helping learners build accessible interfaces.', 'is_active' => '1',
    ]);
    check($rAddM1['status'] === 302 && $rAddM2['status'] === 302, 'Admin adds two active mentors from existing accounts');

    $mentor1Id = (int)$freshPdo->query("SELECT `id` FROM `mentors` WHERE `user_id` = {$mentor1UserId}")->fetchColumn();
    $mentor2Id = (int)$freshPdo->query("SELECT `id` FROM `mentors` WHERE `user_id` = {$mentor2UserId}")->fetchColumn();

    // Confirm mentor eligibility is independent of admin access
    check(
        $freshPdo->query("SELECT `role` FROM `users` WHERE `id` = {$mentor1UserId}")->fetchColumn() === 'member'
        && httpRequest('GET', "{$baseUrl}/admin_community.php", $mentor1Cookies)['status'] === 403,
        'Active mentor retains non-admin role and receives HTTP 403 on admin pages'
    );

    // Invalid short mentorship request rejected
    httpRequest('POST', "{$baseUrl}/mentorship_action.php", $member1Cookies, [
        'csrf_token' => $m1Csrf, 'mentorship_action' => 'create_request', 'mentor_id' => $mentor1Id, 'message' => 'Too short',
    ]);
    check((int)$freshPdo->query("SELECT COUNT(*) FROM `mentorship_requests`")->fetchColumn() === 0, 'Short invalid mentorship request rejected');

    // Self-request rejected
    httpRequest('POST', "{$baseUrl}/mentorship_action.php", $mentor1Cookies, [
        'csrf_token' => $mentor1Csrf, 'mentorship_action' => 'create_request', 'mentor_id' => $mentor1Id,
        'message' => 'Trying to request mentorship from myself.',
    ]);
    check((int)$freshPdo->query("SELECT COUNT(*) FROM `mentorship_requests`")->fetchColumn() === 0, 'Self-request to own mentor profile rejected');

    // Member 1 sends private request to Mentor 1
    $secretMsg = 'SECRET_PRIVATE_MENTORSHIP_MSG_ZAINAB_TO_MARIAMA_991';
    $rReq1 = httpRequest('POST', "{$baseUrl}/mentorship_action.php", $member1Cookies, [
        'csrf_token' => $m1Csrf, 'mentorship_action' => 'create_request', 'mentor_id' => $mentor1Id,
        'message' => $secretMsg,
    ]);
    check($rReq1['status'] === 302, 'Member 1 sends mentorship request to active Mentor 1');
    $req1Id = (int)$freshPdo->query("SELECT `id` FROM `mentorship_requests` LIMIT 1")->fetchColumn();

    // Duplicate pending request via HTTP rejected -> stays 1 row
    httpRequest('POST', "{$baseUrl}/mentorship_action.php", $member1Cookies, [
        'csrf_token' => $m1Csrf, 'mentorship_action' => 'create_request', 'mentor_id' => $mentor1Id,
        'message' => 'Second duplicate pending request that must fail.',
    ]);
    check((int)$freshPdo->query("SELECT COUNT(*) FROM `mentorship_requests`")->fetchColumn() === 1, 'Duplicate pending request via HTTP leaves exactly one row');

    // Direct DB constraint check (enforces concurrent duplicate prevention at storage engine level)
    $member1UserId = (int)$freshPdo->query("SELECT `id` FROM `users` WHERE `username` = 'zainab_m1'")->fetchColumn();
    $dbBlockedDuplicate = false;
    try {
        $freshPdo->prepare("INSERT INTO `mentorship_requests` (`member_id`, `mentor_id`, `message`, `status`) VALUES (?, ?, ?, 'pending')")
                 ->execute([$member1UserId, $mentor1Id, 'Concurrent insert test']);
    } catch (PDOException $e) {
        $dbBlockedDuplicate = ($e->getCode() === '23000');
    }
    check($dbBlockedDuplicate, 'Database UNIQUE constraint uq_mentorship_pending blocks concurrent duplicate pending inserts');

    // Privacy check: visible to Member 1 and Mentor 1, NEVER to Member 2, Mentor 2, or Admin
    $m1AfterReq = httpRequest('GET', "{$baseUrl}/dashboard.php", $member1Cookies)['body'];
    $mentor1AfterReq = httpRequest('GET', "{$baseUrl}/dashboard.php", $mentor1Cookies)['body'];
    $m2AfterReq = httpRequest('GET', "{$baseUrl}/dashboard.php", $member2Cookies)['body'];
    $mentor2AfterReq = httpRequest('GET', "{$baseUrl}/dashboard.php", $mentor2Cookies)['body'];
    $adminAfterReq = httpRequest('GET', "{$baseUrl}/admin_community.php", $adminCookies)['body'];

    check(strpos($m1AfterReq, $secretMsg) !== false && strpos($m1AfterReq, 'data-sent-request="' . $req1Id . '" data-request-status="pending"') !== false, 'Sender sees own pending request and message');
    check(strpos($mentor1AfterReq, $secretMsg) !== false && strpos($mentor1AfterReq, 'data-inbox-request="' . $req1Id . '" data-request-status="pending"') !== false, 'Assigned mentor sees pending request in private Mentor Inbox');
    check(
        strpos($m2AfterReq, $secretMsg) === false
        && strpos($mentor2AfterReq, $secretMsg) === false
        && strpos($adminAfterReq, $secretMsg) === false,
        'Private request message is never exposed to unrelated members, other mentors, or admin views'
    );

    // Unauthorized response attempts must all receive HTTP 403
    check(httpRequest('POST', "{$baseUrl}/mentorship_action.php", $member1Cookies, ['csrf_token' => $m1Csrf, 'mentorship_action' => 'respond_request', 'request_id' => $req1Id, 'decision' => 'accepted'])['status'] === 403, 'Sender cannot accept own request (HTTP 403)');
    check(httpRequest('POST', "{$baseUrl}/mentorship_action.php", $member2Cookies, ['csrf_token' => $m2Csrf, 'mentorship_action' => 'respond_request', 'request_id' => $req1Id, 'decision' => 'accepted'])['status'] === 403, 'Unrelated member cannot respond to request (HTTP 403)');
    check(httpRequest('POST', "{$baseUrl}/mentorship_action.php", $mentor2Cookies, ['csrf_token' => $mentor2Csrf, 'mentorship_action' => 'respond_request', 'request_id' => $req1Id, 'decision' => 'declined'])['status'] === 403, 'Unassigned mentor cannot respond to another mentor request (HTTP 403)');
    $adminDashCsrf = extractCsrf(httpRequest('GET', "{$baseUrl}/dashboard.php", $adminCookies)['body']);
    check(httpRequest('POST', "{$baseUrl}/mentorship_action.php", $adminCookies, ['csrf_token' => $adminDashCsrf, 'mentorship_action' => 'respond_request', 'request_id' => $req1Id, 'decision' => 'accepted'])['status'] === 403, 'Unassigned admin cannot respond to mentor request (HTTP 403)');

    // Assigned Mentor 1 accepts the pending request
    $rAccept = httpRequest('POST', "{$baseUrl}/mentorship_action.php", $mentor1Cookies, [
        'csrf_token' => $mentor1Csrf, 'mentorship_action' => 'respond_request', 'request_id' => $req1Id, 'decision' => 'accepted',
    ]);
    check($rAccept['status'] === 302, 'Assigned Mentor 1 accepts pending request');
    check($freshPdo->query("SELECT `status` FROM `mentorship_requests` WHERE `id` = {$req1Id}")->fetchColumn() === 'accepted', 'Request status updated to accepted in DB');

    // Re-responding to already accepted request cannot overwrite it
    httpRequest('POST', "{$baseUrl}/mentorship_action.php", $mentor1Cookies, [
        'csrf_token' => $mentor1Csrf, 'mentorship_action' => 'respond_request', 'request_id' => $req1Id, 'decision' => 'declined',
    ]);
    check($freshPdo->query("SELECT `status` FROM `mentorship_requests` WHERE `id` = {$req1Id}")->fetchColumn() === 'accepted', 'Already answered request cannot be overwritten');

    $m1AfterAccept = httpRequest('GET', "{$baseUrl}/dashboard.php", $member1Cookies)['body'];
    check(strpos($m1AfterAccept, 'data-sent-request="' . $req1Id . '" data-request-status="accepted"') !== false, 'Member 1 dashboard reflects Accepted status');

    // Deactivated mentor hidden from active directory and rejected for new requests
    httpRequest('POST', "{$baseUrl}/admin_community.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'admin_action' => 'deactivate_mentor', 'mentor_id' => $mentor2Id,
    ]);
    $m1AfterDeact = httpRequest('GET', "{$baseUrl}/dashboard.php", $member1Cookies)['body'];
    check(strpos($m1AfterDeact, 'data-mentor-card="' . $mentor2Id . '"') === false, 'Deactivated mentor removed from Active Mentors directory');
    httpRequest('POST', "{$baseUrl}/mentorship_action.php", $member1Cookies, [
        'csrf_token' => $m1Csrf, 'mentorship_action' => 'create_request', 'mentor_id' => $mentor2Id,
        'message' => 'Trying to contact an inactive mentor.',
    ]);
    check((int)$freshPdo->query("SELECT COUNT(*) FROM `mentorship_requests` WHERE `mentor_id` = {$mentor2Id}")->fetchColumn() === 0, 'Request to inactive mentor rejected');

    // Reactivate Mentor 2 -> Member 1 requests -> Mentor 2 declines -> Member 1 can request again later
    httpRequest('POST', "{$baseUrl}/admin_community.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'admin_action' => 'activate_mentor', 'mentor_id' => $mentor2Id,
    ]);
    httpRequest('POST', "{$baseUrl}/mentorship_action.php", $member1Cookies, [
        'csrf_token' => $m1Csrf, 'mentorship_action' => 'create_request', 'mentor_id' => $mentor2Id,
        'message' => 'First request to Mentor 2 for CSS grid help.',
    ]);
    $req2Id = (int)$freshPdo->query("SELECT `id` FROM `mentorship_requests` WHERE `mentor_id` = {$mentor2Id} LIMIT 1")->fetchColumn();
    httpRequest('POST', "{$baseUrl}/mentorship_action.php", $mentor2Cookies, [
        'csrf_token' => $mentor2Csrf, 'mentorship_action' => 'respond_request', 'request_id' => $req2Id, 'decision' => 'declined',
    ]);
    check($freshPdo->query("SELECT `status` FROM `mentorship_requests` WHERE `id` = {$req2Id}")->fetchColumn() === 'declined', 'Mentor 2 declines assigned request');

    httpRequest('POST', "{$baseUrl}/mentorship_action.php", $member1Cookies, [
        'csrf_token' => $m1Csrf, 'mentorship_action' => 'create_request', 'mentor_id' => $mentor2Id,
        'message' => 'Follow-up request to Mentor 2 next month.',
    ]);
    check((int)$freshPdo->query("SELECT COUNT(*) FROM `mentorship_requests` WHERE `mentor_id` = {$mentor2Id}")->fetchColumn() === 2, 'New request allowed after prior request was declined while history preserved');

    // Zero PHP warnings/notices/deprecations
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
    check($phpIssues === [], 'Zero PHP warnings, notices, deprecations, or fatal errors during Milestone 4 run');

    echo PHP_EOL . "All {$passed} Milestone 4 checks passed." . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    $failed = true;
} finally {
    if (is_resource($serverProc)) {
        proc_terminate($serverProc);
        proc_close($serverProc);
    }
    @unlink($stderrLog);
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$upgradeDb}`");
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$freshDb}`");
}
exit(!empty($failed) ? 1 : 0);
