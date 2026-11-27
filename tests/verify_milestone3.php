<?php
/**
 * End-to-end Milestone 3 verification harness (CLI only).
 *
 *   php tests/verify_milestone3.php
 *
 * Uses disposable databases (`djangogirls_sl_m3_upgrade` and `djangogirls_sl_m3_fresh`)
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

$upgradeDb = 'djangogirls_sl_m3_upgrade';
$freshDb   = 'djangogirls_sl_m3_fresh';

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

$rootPdo = serverPdo($dbHost, $dbUser, $dbPass);
$serverProc = null;
$stderrLog = sys_get_temp_dir() . '/dg_m3_srv_err_' . bin2hex(random_bytes(4)) . '.log';

try {
    // ------------------------------------------------------------------
    // PART 1: Upgrade from Milestone 2 schema -> Milestone 3 (004_resource_library)
    // ------------------------------------------------------------------
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$upgradeDb}`");
    $rootPdo->exec("CREATE DATABASE `{$upgradeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $upPdo = serverPdo($dbHost, $dbUser, $dbPass, $upgradeDb);

    // Seed Milestone 2 state (001, 002, 003 already applied + existing data)
    $upPdo->exec("CREATE TABLE `schema_migrations` (`version` VARCHAR(100) NOT NULL PRIMARY KEY, `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `users` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `full_name` VARCHAR(120) NOT NULL, `username` VARCHAR(50) NOT NULL UNIQUE, `email` VARCHAR(120) NOT NULL UNIQUE, `phone` VARCHAR(30) NULL, `track` VARCHAR(100) NOT NULL DEFAULT 'Python & Web Development', `experience_level` VARCHAR(50) NOT NULL DEFAULT 'Beginner', `bio` TEXT NULL DEFAULT NULL, `avatar_filename` VARCHAR(120) NULL DEFAULT NULL, `password_hash` VARCHAR(255) NOT NULL, `role` VARCHAR(20) NOT NULL DEFAULT 'member', `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, `last_login` DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `workshops` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(150) NOT NULL, `description` TEXT NOT NULL, `scheduled_date` VARCHAR(100) NOT NULL, `starts_at` DATETIME NULL DEFAULT NULL, `location` VARCHAR(120) NOT NULL, `instructor` VARCHAR(100) NOT NULL, `status` VARCHAR(50) NOT NULL DEFAULT 'Upcoming', `created_by` INT UNSIGNED NULL DEFAULT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `workshop_registrations` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `user_id` INT UNSIGNED NOT NULL, `workshop_id` INT UNSIGNED NOT NULL, `status` ENUM('registered','attended','absent') NOT NULL DEFAULT 'registered', `registered_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `status_updated_at` DATETIME NULL DEFAULT NULL, `status_updated_by` INT UNSIGNED NULL DEFAULT NULL, UNIQUE KEY `uq_workshop_registrations_user_workshop` (`user_id`, `workshop_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("CREATE TABLE `interests` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `slug` VARCHAR(60) NOT NULL UNIQUE, `name` VARCHAR(100) NOT NULL, `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("INSERT INTO `interests` (`slug`, `name`, `sort_order`) VALUES ('python', 'Python Programming', 1), ('django', 'Django Web Framework', 2)");
    $upPdo->exec("CREATE TABLE `user_interests` (`user_id` INT UNSIGNED NOT NULL, `interest_id` INT UNSIGNED NOT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`user_id`, `interest_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $upPdo->exec("INSERT INTO `schema_migrations` (`version`) VALUES ('001_base_schema'), ('002_workshop_registrations'), ('003_member_profiles')");
    $upPdo->prepare("INSERT INTO `users` (`full_name`,`username`,`email`,`bio`,`password_hash`,`role`) VALUES (?,?,?,?,?,?)")
          ->execute(['M2 Member', 'm2_member', 'm2@example.com', 'Saved bio', password_hash('SecretPass1', PASSWORD_DEFAULT), 'member']);
    $upPdo->exec("INSERT INTO `user_interests` (`user_id`, `interest_id`) VALUES (1, 1)");

    $migRes = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($migRes['code'] === 0 && strpos($migRes['stdout'], '004_resource_library') !== false, 'Upgrade migration 004_resource_library succeeds on Milestone 2 DB');
    check((int)$upPdo->query("SELECT COUNT(*) FROM `users` WHERE `username` = 'm2_member' AND `bio` = 'Saved bio'")->fetchColumn() === 1, 'Existing M2 member and bio preserved');
    check((int)$upPdo->query("SELECT COUNT(*) FROM `user_interests` WHERE `user_id` = 1")->fetchColumn() === 1, 'Existing M2 member interests preserved');

    $migRes2 = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($migRes2['code'] === 0 && strpos($migRes2['stdout'], 'already up to date') !== false, 'Re-running migration 004 is idempotent');

    // ------------------------------------------------------------------
    // PART 2: Fresh install via database/schema.sql + HTTP workflow checks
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
    check($freshMig['code'] === 0 && strpos($freshMig['stdout'], 'already up to date') !== false, 'Fresh schema.sql matches all 4 migrations');

    $port = 18096;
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

    // 1. Signed-out visitor checks
    $guestCookies = [];
    $rGuestAdmin = httpRequest('GET', "{$baseUrl}/admin_resources.php", $guestCookies);
    check($rGuestAdmin['status'] === 302 && strpos((string)$rGuestAdmin['location'], 'login.php') !== false, 'Signed-out GET admin_resources.php redirects to login.php');
    $rGuestDash = httpRequest('GET', "{$baseUrl}/dashboard.php#resources", $guestCookies);
    check($rGuestDash['status'] === 302 && strpos((string)$rGuestDash['location'], 'login.php') !== false, 'Signed-out visitor cannot access member resource library');

    // 2. Register Admin, Member Py (Python+Django interests), and Member Two (no interests initially)
    $adminCookies = [];
    $rgAdmin = httpRequest('GET', "{$baseUrl}/register.php", $adminCookies);
    httpRequest('POST', "{$baseUrl}/register.php", $adminCookies, [
        'csrf_token' => extractCsrf($rgAdmin['body']), 'full_name' => 'Resource Admin', 'username' => 'res_admin',
        'email' => 'res_admin@example.com', 'phone' => '+23276100001',
        'track' => 'Python & Django Web Development', 'experience_level' => 'Intermediate',
        'password' => 'AdminPass123!', 'confirm_password' => 'AdminPass123!', 'terms' => 'on',
    ]);
    $promote = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/make_admin.php') . ' res_admin', [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($promote['code'] === 0, 'Admin account promoted via CLI');
    $lgAdmin = httpRequest('GET', "{$baseUrl}/login.php", $adminCookies);
    httpRequest('POST', "{$baseUrl}/login.php", $adminCookies, [
        'csrf_token' => extractCsrf($lgAdmin['body']), 'login_identifier' => 'res_admin', 'password' => 'AdminPass123!',
    ]);

    $pyCookies = [];
    $rgPy = httpRequest('GET', "{$baseUrl}/register.php", $pyCookies);
    httpRequest('POST', "{$baseUrl}/register.php", $pyCookies, [
        'csrf_token' => extractCsrf($rgPy['body']), 'full_name' => 'Kadiatu Bangura', 'username' => 'kadiatu_py',
        'email' => 'kadiatu@example.com', 'phone' => '+23276100002',
        'track' => 'Python & Django Web Development', 'experience_level' => 'Beginner',
        'password' => 'MemberPass1!', 'confirm_password' => 'MemberPass1!', 'terms' => 'on',
    ]);
    $lgPy = httpRequest('GET', "{$baseUrl}/login.php", $pyCookies);
    httpRequest('POST', "{$baseUrl}/login.php", $pyCookies, [
        'csrf_token' => extractCsrf($lgPy['body']), 'login_identifier' => 'kadiatu_py', 'password' => 'MemberPass1!',
    ]);

    $otherCookies = [];
    $rgOther = httpRequest('GET', "{$baseUrl}/register.php", $otherCookies);
    httpRequest('POST', "{$baseUrl}/register.php", $otherCookies, [
        'csrf_token' => extractCsrf($rgOther['body']), 'full_name' => 'Isatu Conteh', 'username' => 'isatu_c',
        'email' => 'isatu@example.com', 'phone' => '+23276100003',
        'track' => 'Web Fundamentals (HTML/CSS)', 'experience_level' => 'Beginner',
        'password' => 'MemberPass2!', 'confirm_password' => 'MemberPass2!', 'terms' => 'on',
    ]);
    $lgOther = httpRequest('GET', "{$baseUrl}/login.php", $otherCookies);
    httpRequest('POST', "{$baseUrl}/login.php", $otherCookies, [
        'csrf_token' => extractCsrf($lgOther['body']), 'login_identifier' => 'isatu_c', 'password' => 'MemberPass2!',
    ]);

    $interestBySlug = $freshPdo->query("SELECT `slug`, `id` FROM `interests`")->fetchAll(PDO::FETCH_KEY_PAIR);

    // 3. Normal member receives HTTP 403 on admin_resources.php (GET & POST actions)
    check(httpRequest('GET', "{$baseUrl}/admin_resources.php", $pyCookies)['status'] === 403, 'Normal member gets HTTP 403 on GET admin_resources.php');
    $dashPyInit = httpRequest('GET', "{$baseUrl}/dashboard.php", $pyCookies);
    $pyCsrf = extractCsrf($dashPyInit['body']);
    check(
        httpRequest('POST', "{$baseUrl}/admin_resources.php", $pyCookies, [
            'csrf_token' => $pyCsrf, 'resource_action' => 'create', 'title' => 'Unauthorized',
            'description' => 'Should be blocked by requireAdmin.', 'category' => 'tutorial',
            'url' => 'https://example.com', 'status' => 'published', 'interests' => [(int)$interestBySlug['python']],
        ])['status'] === 403,
        'Normal member gets HTTP 403 on POST admin_resources.php create'
    );
    check(
        httpRequest('POST', "{$baseUrl}/admin_resources.php", $pyCookies, [
            'csrf_token' => $pyCsrf, 'resource_action' => 'unpublish', 'resource_id' => 1,
        ])['status'] === 403,
        'Normal member gets HTTP 403 on POST admin_resources.php unpublish'
    );

    // Confirm old static mock resources are removed from dashboard
    check(
        strpos($dashPyInit['body'], 'Python 3 Syntax Quick Reference') === false
        && strpos($dashPyInit['body'], 'PHP PDO Database Connection Starter') === false
        && strpos($dashPyInit['body'], 'Resource library downloads will be enabled') === false,
        'Static mock resource cards and toast placeholders removed from dashboard'
    );

    // Member Py selects BOTH python and django learning interests
    httpRequest('POST', "{$baseUrl}/profile_update.php", $pyCookies, [
        'csrf_token' => $pyCsrf, 'full_name' => 'Kadiatu Bangura', 'phone' => '+23276100002',
        'bio' => 'Learning Python and Django',
        'interests' => [(int)$interestBySlug['python'], (int)$interestBySlug['django']],
    ]);

    // 4. Admin CSRF check and unsafe URL rejection
    $arGet = httpRequest('GET', "{$baseUrl}/admin_resources.php", $adminCookies);
    check($arGet['status'] === 200, 'Admin loads admin_resources.php');
    $adminCsrf = extractCsrf($arGet['body']);

    check(
        httpRequest('POST', "{$baseUrl}/admin_resources.php", $adminCookies, [
            'csrf_token' => 'invalid-token', 'resource_action' => 'create', 'title' => 'Bad CSRF',
        ])['status'] === 400,
        'Invalid CSRF on admin_resources.php returns HTTP 400'
    );

    $unsafeUrls = [
        'javascript:alert(1)',
        'data:text/html,<script>alert(1)</script>',
        'vbscript:msgbox(1)',
        'ftp://example.com/tutorial.pdf',
        '/relative/local/path',
    ];
    foreach ($unsafeUrls as $badUrl) {
        $rBad = httpRequest('POST', "{$baseUrl}/admin_resources.php", $adminCookies, [
            'csrf_token'      => $adminCsrf,
            'resource_action' => 'create',
            'title'           => 'Unsafe Link Test',
            'description'     => 'Attempting to submit a disallowed URL scheme.',
            'category'        => 'tutorial',
            'url'             => $badUrl,
            'status'          => 'published',
            'interests'       => [(int)$interestBySlug['python']],
        ]);
        check($rBad['status'] === 200 && strpos($rBad['body'], 'data-resource-errors="1"') !== false, "Unsafe URL rejected ({$badUrl})");
    }
    check((int)$freshPdo->query("SELECT COUNT(*) FROM `resources`")->fetchColumn() === 0, 'No unsafe URL resources were inserted');

    // 5. Admin creates a DRAFT resource tagged Python -> must remain hidden from members
    $rDraft = httpRequest('POST', "{$baseUrl}/admin_resources.php", $adminCookies, [
        'csrf_token'      => $adminCsrf,
        'resource_action' => 'create',
        'title'           => 'Hidden Python Draft Guide',
        'description'     => 'Work-in-progress guide that must stay hidden until published.',
        'category'        => 'guide',
        'url'             => 'https://docs.python.org/3/tutorial/',
        'status'          => 'draft',
        'interests'       => [(int)$interestBySlug['python']],
    ]);
    check($rDraft['status'] === 302, 'Admin creates draft resource');
    $dashPyDraftCheck = httpRequest('GET', "{$baseUrl}/dashboard.php", $pyCookies);
    $dashOtherDraftCheck = httpRequest('GET', "{$baseUrl}/dashboard.php", $otherCookies);
    check(
        strpos($dashPyDraftCheck['body'], 'Hidden Python Draft Guide') === false
        && strpos($dashOtherDraftCheck['body'], 'Hidden Python Draft Guide') === false,
        'Draft resource stays hidden from member recommendations and library'
    );

    // 6. Admin creates and publishes Resource 1 (tagged BOTH python & django) and Resource 2 (git-github)
    $rPub1 = httpRequest('POST', "{$baseUrl}/admin_resources.php", $adminCookies, [
        'csrf_token'      => $adminCsrf,
        'resource_action' => 'create',
        'title'           => 'Python & Django Hands-On Tutorial',
        'description'     => 'Build your first web app safely (<script>alert("x")</script> escaped).',
        'category'        => 'tutorial',
        'url'             => 'https://tutorial.djangogirls.org/en/',
        'status'          => 'published',
        'interests'       => [(int)$interestBySlug['python'], (int)$interestBySlug['django']],
    ]);
    check($rPub1['status'] === 302, 'Admin creates & publishes Python/Django resource');

    $rPub2 = httpRequest('POST', "{$baseUrl}/admin_resources.php", $adminCookies, [
        'csrf_token'      => $adminCsrf,
        'resource_action' => 'create',
        'title'           => 'Git & GitHub Essentials',
        'description'     => 'Version control handbook for collaborative Django Girls projects.',
        'category'        => 'reference',
        'url'             => 'https://docs.github.com/en/get-started',
        'status'          => 'published',
        'interests'       => [(int)$interestBySlug['git-github']],
    ]);
    check($rPub2['status'] === 302, 'Admin creates & publishes Git resource');

    $r1Id = (int)$freshPdo->query("SELECT `id` FROM `resources` WHERE `title` = 'Python & Django Hands-On Tutorial'")->fetchColumn();
    $r2Id = (int)$freshPdo->query("SELECT `id` FROM `resources` WHERE `title` = 'Git & GitHub Essentials'")->fetchColumn();

    // 7. Member Py sees Resource 1 in Matched Recommendations EXACTLY ONCE (deduplicated across 2 matching interests!)
    $dashPy = httpRequest('GET', "{$baseUrl}/dashboard.php", $pyCookies);
    check(strpos($dashPy['body'], 'data-recommended-mode="matched"') !== false, 'Member with Python/Django interests gets matched recommendations mode');
    check(substr_count($dashPy['body'], 'data-recommended-resource="' . $r1Id . '"') === 1, 'Multi-matching resource appears exactly once in Recommended for You');
    check(strpos($dashPy['body'], 'data-recommended-resource="' . $r2Id . '"') === false, 'Unrelated resource excluded from matched recommendations');
    check(strpos($dashPy['body'], '<script>alert("x")</script>') === false && strpos($dashPy['body'], '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;') !== false, 'Resource description HTML-escaped');

    // 8. Another member (no interests) falls back to recent published resources AND finds Resource 1 in library
    $dashOther = httpRequest('GET', "{$baseUrl}/dashboard.php", $otherCookies);
    check(strpos($dashOther['body'], 'data-recommended-mode="recent"') !== false, 'Member with no saved interests falls back to recent published resources');
    check(
        strpos($dashOther['body'], 'data-recommended-resource="' . $r1Id . '"') !== false
        && strpos($dashOther['body'], 'data-library-resource="' . $r1Id . '"') !== false
        && strpos($dashOther['body'], 'https://tutorial.djangogirls.org/en/') !== false,
        'Second member sees published Python resource in fallback recommendations and library'
    );

    // Filter library by interest (python) and by category (reference)
    $filterPy = httpRequest('GET', "{$baseUrl}/dashboard.php?resource_interest=python", $otherCookies);
    check(
        strpos($filterPy['body'], 'data-library-resource="' . $r1Id . '"') !== false
        && strpos($filterPy['body'], 'data-library-resource="' . $r2Id . '"') === false,
        'Library filter by interest=python shows only matching resource'
    );
    $filterCat = httpRequest('GET', "{$baseUrl}/dashboard.php?resource_category=reference", $otherCookies);
    check(
        strpos($filterCat['body'], 'data-library-resource="' . $r2Id . '"') !== false
        && strpos($filterCat['body'], 'data-library-resource="' . $r1Id . '"') === false,
        'Library filter by category=reference shows only matching resource'
    );

    // Second member saves an interest with zero matching resources (ui-ux) -> still falls back to recent
    $otherCsrf = extractCsrf($dashOther['body']);
    httpRequest('POST', "{$baseUrl}/profile_update.php", $otherCookies, [
        'csrf_token' => $otherCsrf, 'full_name' => 'Isatu Conteh', 'phone' => '+23276100003',
        'bio' => 'Interested in design', 'interests' => [(int)$interestBySlug['ui-ux']],
    ]);
    $dashOtherNoMatch = httpRequest('GET', "{$baseUrl}/dashboard.php", $otherCookies);
    check(
        strpos($dashOtherNoMatch['body'], 'data-recommended-mode="recent"') !== false
        && strpos($dashOtherNoMatch['body'], 'data-recommended-resource="' . $r1Id . '"') !== false,
        'Member with non-matching interests falls back to recent published resources'
    );

    // 9. Admin edits Resource 1 -> updated title reflects in dashboard
    $editPage = httpRequest('GET', "{$baseUrl}/admin_resources.php?edit={$r1Id}", $adminCookies);
    check($editPage['status'] === 200 && strpos($editPage['body'], 'Python &amp; Django Hands-On Tutorial') !== false, 'Admin edit form pre-populates existing resource');
    $rEdit = httpRequest('POST', "{$baseUrl}/admin_resources.php", $adminCookies, [
        'csrf_token'      => $adminCsrf,
        'resource_action' => 'update',
        'resource_id'     => $r1Id,
        'title'           => 'Python & Django Updated Guide',
        'description'     => 'Updated step-by-step Django Girls web programming tutorial.',
        'category'        => 'tutorial',
        'url'             => 'https://tutorial.djangogirls.org/en/',
        'status'          => 'published',
        'interests'       => [(int)$interestBySlug['python'], (int)$interestBySlug['django']],
    ]);
    check($rEdit['status'] === 302, 'Admin updates resource cleanly');
    $dashPyEdited = httpRequest('GET', "{$baseUrl}/dashboard.php", $pyCookies);
    check(strpos($dashPyEdited['body'], 'Python &amp; Django Updated Guide') !== false, 'Edited resource title appears on member dashboard');

    // 10. Admin unpublishes Resource 1 -> disappears from BOTH recommendations and library for all members
    $rUnpub = httpRequest('POST', "{$baseUrl}/admin_resources.php", $adminCookies, [
        'csrf_token'      => $adminCsrf,
        'resource_action' => 'unpublish',
        'resource_id'     => $r1Id,
    ]);
    check($rUnpub['status'] === 302, 'Admin unpublishes Resource 1');

    $dashPyAfterUnpub = httpRequest('GET', "{$baseUrl}/dashboard.php", $pyCookies);
    $dashOtherAfterUnpub = httpRequest('GET', "{$baseUrl}/dashboard.php", $otherCookies);
    check(
        strpos($dashPyAfterUnpub['body'], 'data-recommended-resource="' . $r1Id . '"') === false
        && strpos($dashPyAfterUnpub['body'], 'data-library-resource="' . $r1Id . '"') === false
        && strpos($dashPyAfterUnpub['body'], 'Python &amp; Django Updated Guide') === false,
        'Unpublished resource removed from matched member recommendations and library'
    );
    check(
        strpos($dashOtherAfterUnpub['body'], 'data-recommended-resource="' . $r1Id . '"') === false
        && strpos($dashOtherAfterUnpub['body'], 'data-library-resource="' . $r1Id . '"') === false,
        'Unpublished resource removed from second member recommendations and library'
    );

    // 11. Admin publishes the earlier draft -> immediately visible in library & recommendations
    $draftId = (int)$freshPdo->query("SELECT `id` FROM `resources` WHERE `title` = 'Hidden Python Draft Guide'")->fetchColumn();
    $rPubDraft = httpRequest('POST', "{$baseUrl}/admin_resources.php", $adminCookies, [
        'csrf_token'      => $adminCsrf,
        'resource_action' => 'publish',
        'resource_id'     => $draftId,
    ]);
    check($rPubDraft['status'] === 302, 'Admin publishes previously drafted resource');
    $dashPyPubDraft = httpRequest('GET', "{$baseUrl}/dashboard.php", $pyCookies);
    check(
        strpos($dashPyPubDraft['body'], 'data-recommended-resource="' . $draftId . '"') !== false
        && strpos($dashPyPubDraft['body'], 'data-library-resource="' . $draftId . '"') !== false,
        'Newly published draft appears in member recommendations and library'
    );

    // 12. Check zero PHP runtime warnings/notices/deprecations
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
    check($phpIssues === [], 'Zero PHP warnings, notices, deprecations, or fatal errors during Milestone 3 run');

    echo PHP_EOL . "All {$passed} Milestone 3 checks passed." . PHP_EOL;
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
