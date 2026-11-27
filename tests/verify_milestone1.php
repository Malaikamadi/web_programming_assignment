<?php
/**
 * End-to-end Milestone 1 verification harness (CLI only).
 *
 *   php tests/verify_milestone1.php
 *
 * Uses disposable databases (`djangogirls_sl_m1_upgrade` and `djangogirls_sl_m1_fresh`)
 * and drops them when finished. Requires PHP 8+ (with pdo_mysql and curl or stream HTTP)
 * and a running MySQL/MariaDB server.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

$root = dirname(__DIR__);
$phpBin = PHP_BINARY;
$dbHost = getenv('DG_DB_HOST') !== false ? getenv('DG_DB_HOST') : 'localhost';
$dbUser = getenv('DG_DB_USER') !== false ? getenv('DG_DB_USER') : 'root';
$dbPass = getenv('DG_DB_PASS') !== false ? getenv('DG_DB_PASS') : '';

$upgradeDb = 'djangogirls_sl_m1_upgrade';
$freshDb   = 'djangogirls_sl_m1_fresh';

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

    $context = stream_context_create($opts);
    $body = @file_get_contents($url, false, $context);
    $respHeaders = $http_response_header ?? [];
    $status = 0;
    $location = null;

    foreach ($respHeaders as $h) {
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

try {
    // ------------------------------------------------------------------
    // PART 1: Upgrade of an existing Assignment 1 database
    // ------------------------------------------------------------------
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$upgradeDb}`");
    $rootPdo->exec("CREATE DATABASE `{$upgradeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $upPdo = serverPdo($dbHost, $dbUser, $dbPass, $upgradeDb);

    // Seed exact Assignment 1 schema + legacy data (including one unparseable date)
    $upPdo->exec("
        CREATE TABLE `users` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `full_name` VARCHAR(120) NOT NULL,
          `username` VARCHAR(50) NOT NULL UNIQUE,
          `email` VARCHAR(120) NOT NULL UNIQUE,
          `phone` VARCHAR(30) NULL,
          `track` VARCHAR(100) NOT NULL DEFAULT 'Python & Web Development',
          `experience_level` VARCHAR(50) NOT NULL DEFAULT 'Beginner',
          `password_hash` VARCHAR(255) NOT NULL,
          `role` VARCHAR(20) NOT NULL DEFAULT 'member',
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          `last_login` DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $upPdo->exec("
        CREATE TABLE `workshops` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `title` VARCHAR(150) NOT NULL,
          `description` TEXT NOT NULL,
          `scheduled_date` VARCHAR(100) NOT NULL,
          `location` VARCHAR(120) NOT NULL,
          `instructor` VARCHAR(100) NOT NULL,
          `status` VARCHAR(50) NOT NULL DEFAULT 'Upcoming'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $upPdo->prepare("INSERT INTO `users` (`full_name`,`username`,`email`,`password_hash`,`role`) VALUES (?,?,?,?,?)")
          ->execute(['Legacy Member', 'legacy_member', 'legacy@example.com', password_hash('SecretPass1', PASSWORD_DEFAULT), 'member']);
    $upPdo->exec("
        INSERT INTO `workshops` (`title`,`description`,`scheduled_date`,`location`,`instructor`,`status`) VALUES
          ('Legacy Valid Date', 'Desc', 'Saturday, 25 October 2026', 'Freetown', 'Coach A', 'Upcoming'),
          ('Legacy Unparseable Date', 'Desc', 'TBA - Spring 2027', 'Freetown', 'Coach B', 'Upcoming')
    ");

    $migRes = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($migRes['code'] === 0, 'CLI migration succeeds on existing Assignment 1 DB');
    check(strpos($migRes['stdout'], 'TBA - Spring 2027') !== false, 'Migration reports unconvertible legacy date');

    $legacyRows = $upPdo->query("SELECT `title`, `scheduled_date`, `starts_at` FROM `workshops` ORDER BY `id`")->fetchAll();
    check(count($legacyRows) === 2, 'Existing workshops preserved during upgrade');
    check($legacyRows[0]['scheduled_date'] === 'Saturday, 25 October 2026' && $legacyRows[0]['starts_at'] === '2026-10-25 09:00:00', 'Convertible legacy date backfilled while keeping original text');
    check($legacyRows[1]['scheduled_date'] === 'TBA - Spring 2027' && $legacyRows[1]['starts_at'] === null, 'Unconvertible legacy date kept with starts_at NULL');
    check((int)$upPdo->query("SELECT COUNT(*) FROM `users` WHERE `username` = 'legacy_member'")->fetchColumn() === 1, 'Existing member preserved during upgrade');

    // Re-running migration must be idempotent
    $migRes2 = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/migrate.php'), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $upgradeDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($migRes2['code'] === 0 && strpos($migRes2['stdout'], 'already up to date') !== false, 'Re-running migration is idempotent');

    // ------------------------------------------------------------------
    // PART 2: Fresh install via database/schema.sql + HTTP end-to-end demo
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
    check($freshMig['code'] === 0 && strpos($freshMig['stdout'], 'already up to date') !== false, 'Fresh schema.sql matches migrations cleanly');

    // Start local PHP built-in server against the disposable DB
    $port = 18089;
    $baseUrl = "http://127.0.0.1:{$port}";
    $serverEnv = array_merge($_ENV, getenv(), [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    $serverProc = proc_open(
        escapeshellarg($phpBin) . " -S 127.0.0.1:{$port} -t " . escapeshellarg($root) . ' ' . escapeshellarg($root . '/router.php'),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $serverPipes,
        $root,
        $serverEnv
    );
    usleep(600000);

    // 1. Signed-out visitor checks
    $guestCookies = [];
    $r = httpRequest('GET', "{$baseUrl}/dashboard.php?preview=1", $guestCookies);
    check($r['status'] === 302 && strpos((string)$r['location'], 'login.php') !== false, 'Signed-out dashboard.php?preview=1 redirects to login.php');

    foreach (['admin_workshops.php', 'admin_attendance.php?workshop_id=1', 'admin_reports.php'] as $adminPath) {
        $r = httpRequest('GET', "{$baseUrl}/{$adminPath}", $guestCookies);
        check($r['status'] === 302 && strpos((string)$r['location'], 'login.php') !== false, "Signed-out {$adminPath} redirects to login.php");
    }

    $rLoginPage = httpRequest('GET', "{$baseUrl}/login.php", $guestCookies);
    check(strpos($rLoginPage['body'], 'Password@123') === false, 'Login page does not expose demo credentials');

    // 2. Register member and admin accounts via register.php
    $memberCookies = [];
    $regGet = httpRequest('GET', "{$baseUrl}/register.php", $memberCookies);
    $regCsrf = extractCsrf($regGet['body']);
    $r = httpRequest('POST', "{$baseUrl}/register.php", $memberCookies, [
        'csrf_token' => $regCsrf, 'full_name' => 'Mariama Koroma', 'username' => 'mariama_k',
        'email' => 'mariama@example.com', 'phone' => '+23276000001',
        'track' => 'Python & Django Web Development', 'experience_level' => 'Beginner',
        'password' => 'MemberPass123!', 'confirm_password' => 'MemberPass123!', 'terms' => 'on',
    ]);
    check($r['status'] === 302 && strpos((string)$r['location'], 'login.php') !== false, 'Member registration succeeds');

    $adminCookies = [];
    $regGet2 = httpRequest('GET', "{$baseUrl}/register.php", $adminCookies);
    $r = httpRequest('POST', "{$baseUrl}/register.php", $adminCookies, [
        'csrf_token' => extractCsrf($regGet2['body']), 'full_name' => 'Chapter Admin', 'username' => 'chapter_admin',
        'email' => 'admin@example.com', 'phone' => '+23276000002',
        'track' => 'Python & Django Web Development', 'experience_level' => 'Intermediate',
        'password' => 'AdminPass123!', 'confirm_password' => 'AdminPass123!', 'terms' => 'on',
    ]);
    check($r['status'] === 302, 'Admin user account registered');

    $promote = runCli(escapeshellarg($phpBin) . ' ' . escapeshellarg($root . '/database/make_admin.php') . ' chapter_admin', [
        'DG_DB_HOST' => $dbHost, 'DG_DB_USER' => $dbUser, 'DG_DB_PASS' => $dbPass,
        'DG_DB_NAME' => $freshDb, 'DG_SEED_DEMO_DATA' => '0',
    ]);
    check($promote['code'] === 0, 'Admin role promoted via CLI');

    // 3. Log in admin and publish two future workshops
    $loginAdminGet = httpRequest('GET', "{$baseUrl}/login.php", $adminCookies);
    $r = httpRequest('POST', "{$baseUrl}/login.php", $adminCookies, [
        'csrf_token' => extractCsrf($loginAdminGet['body']),
        'login_identifier' => 'chapter_admin', 'password' => 'AdminPass123!',
    ]);
    check($r['status'] === 302 && strpos((string)$r['location'], 'admin_workshops.php') !== false, 'Admin login redirects to admin_workshops.php');

    $futureStart1 = (new DateTime('+10 days'))->format('Y-m-d\T09:00');
    $futureStart2 = (new DateTime('+20 days'))->format('Y-m-d\T10:00');

    $awGet = httpRequest('GET', "{$baseUrl}/admin_workshops.php", $adminCookies);
    check($awGet['status'] === 200, 'Admin can load admin_workshops.php');
    $adminCsrf = extractCsrf($awGet['body']);

    $r = httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => $adminCsrf, 'title' => 'Freetown Django Bootcamp',
        'description' => 'Hands-on web workshop.', 'starts_at' => $futureStart1,
        'location' => 'Limkokwing ICT Lab', 'instructor' => 'Alimatu Jalloh',
    ]);
    check($r['status'] === 302, 'Admin publishes Workshop 1');

    $awGet2 = httpRequest('GET', "{$baseUrl}/admin_workshops.php", $adminCookies);
    $r = httpRequest('POST', "{$baseUrl}/admin_workshops.php", $adminCookies, [
        'csrf_token' => extractCsrf($awGet2['body']), 'title' => 'Zero-Registration Workshop',
        'description' => 'Stays at zero registrations for N/A rate check.', 'starts_at' => $futureStart2,
        'location' => 'Freetown Tech Hub', 'instructor' => 'DG Coaches',
    ]);
    check($r['status'] === 302, 'Admin publishes Workshop 2');

    // Insert a past workshop directly to verify ineligible workshop rejection
    $freshPdo->exec("
        INSERT INTO `workshops` (`title`,`description`,`scheduled_date`,`starts_at`,`location`,`instructor`,`status`)
        VALUES ('Past Workshop', 'Already started', 'Monday, 1 January 2024', '2024-01-01 09:00:00', 'Freetown', 'Coach', 'Upcoming')
    ");
    $w1Id = (int)$freshPdo->query("SELECT `id` FROM `workshops` WHERE `title` = 'Freetown Django Bootcamp'")->fetchColumn();
    $w2Id = (int)$freshPdo->query("SELECT `id` FROM `workshops` WHERE `title` = 'Zero-Registration Workshop'")->fetchColumn();
    $wPastId = (int)$freshPdo->query("SELECT `id` FROM `workshops` WHERE `title` = 'Past Workshop'")->fetchColumn();

    // 4. Published workshop appears in public catalogue; past workshop does not
    $idx = httpRequest('GET', "{$baseUrl}/index.php", $guestCookies);
    check(strpos($idx['body'], 'Freetown Django Bootcamp') !== false, 'Published workshop appears in public catalogue');
    check(strpos($idx['body'], 'Past Workshop') === false, 'Past workshop excluded from open catalogue');

    // 5. Member logs in, is blocked from admin routes (403), registers for Workshop 1, repeats registration
    $loginMemberGet = httpRequest('GET', "{$baseUrl}/login.php", $memberCookies);
    $r = httpRequest('POST', "{$baseUrl}/login.php", $memberCookies, [
        'csrf_token' => extractCsrf($loginMemberGet['body']),
        'login_identifier' => 'mariama_k', 'password' => 'MemberPass123!',
    ]);
    check($r['status'] === 302 && strpos((string)$r['location'], 'dashboard.php') !== false, 'Member login redirects to dashboard.php');

    foreach (['admin_workshops.php', "admin_attendance.php?workshop_id={$w1Id}", 'admin_reports.php'] as $adminPath) {
        $r = httpRequest('GET', "{$baseUrl}/{$adminPath}", $memberCookies);
        check($r['status'] === 403, "Signed-in normal member gets HTTP 403 on {$adminPath}");
    }

    $dash = httpRequest('GET', "{$baseUrl}/dashboard.php", $memberCookies);
    $memberCsrf = extractCsrf($dash['body']);

    // Normal member attempting POST attendance change gets HTTP 403
    $r = httpRequest('POST', "{$baseUrl}/admin_attendance.php?workshop_id={$w1Id}", $memberCookies, [
        'csrf_token' => $memberCsrf, 'workshop_id' => $w1Id, 'registration_id' => 1, 'status' => 'attended',
    ]);
    check($r['status'] === 403, 'Signed-in normal member gets HTTP 403 when POSTing attendance');

    // Member registers for Workshop 1
    $r = httpRequest('POST', "{$baseUrl}/workshop_register.php", $memberCookies, [
        'csrf_token' => $memberCsrf, 'workshop_id' => $w1Id,
    ]);
    check($r['status'] === 302, 'Member registration POST redirects cleanly');

    // Repeat registration leaves exactly one row
    $rDup = httpRequest('POST', "{$baseUrl}/workshop_register.php", $memberCookies, [
        'csrf_token' => $memberCsrf, 'workshop_id' => $w1Id,
    ]);
    check($rDup['status'] === 302, 'Duplicate registration handled cleanly');
    check((int)$freshPdo->query("SELECT COUNT(*) FROM `workshop_registrations`")->fetchColumn() === 1, 'Repeating registration leaves exactly one row');

    // Attempt to register for past/ineligible workshop is rejected
    $rPast = httpRequest('POST', "{$baseUrl}/workshop_register.php", $memberCookies, [
        'csrf_token' => $memberCsrf, 'workshop_id' => $wPastId,
    ]);
    check((int)$freshPdo->query("SELECT COUNT(*) FROM `workshop_registrations` WHERE `workshop_id` = {$wPastId}")->fetchColumn() === 0, 'Registration for past workshop rejected');

    $dashAfterReg = httpRequest('GET', "{$baseUrl}/dashboard.php", $memberCookies);
    check(strpos($dashAfterReg['body'], 'Freetown Django Bootcamp') !== false && strpos($dashAfterReg['body'], 'data-status="registered"') !== false, 'Member dashboard shows registration after refresh');
    check(strpos($dashAfterReg['body'], 'data-member-stat="attended">0<') !== false, 'Member attended count starts at 0');

    // 6. Admin roster: reject wrong workshop_id and invalid status, then mark attended
    $regId = (int)$freshPdo->query("SELECT `id` FROM `workshop_registrations` LIMIT 1")->fetchColumn();
    $rosterGet = httpRequest('GET', "{$baseUrl}/admin_attendance.php?workshop_id={$w1Id}", $adminCookies);
    $rosterCsrf = extractCsrf($rosterGet['body']);

    $rMismatch = httpRequest('POST', "{$baseUrl}/admin_attendance.php?workshop_id={$w2Id}", $adminCookies, [
        'csrf_token' => $rosterCsrf, 'workshop_id' => $w2Id, 'registration_id' => $regId, 'status' => 'attended',
    ]);
    check($rMismatch['status'] === 400, 'Admin attendance rejects registration belonging to another workshop');

    $rBadStatus = httpRequest('POST', "{$baseUrl}/admin_attendance.php?workshop_id={$w1Id}", $adminCookies, [
        'csrf_token' => $rosterCsrf, 'workshop_id' => $w1Id, 'registration_id' => $regId, 'status' => 'completed',
    ]);
    check($rBadStatus['status'] === 400, 'Admin attendance rejects invalid status');

    $rAttend = httpRequest('POST', "{$baseUrl}/admin_attendance.php?workshop_id={$w1Id}", $adminCookies, [
        'csrf_token' => $rosterCsrf, 'workshop_id' => $w1Id, 'registration_id' => $regId, 'status' => 'attended',
    ]);
    check($rAttend['status'] === 302, 'Admin records attendance as attended');

    // 7. Member dashboard & Admin report reflect the same database state
    $dashAfterAttend = httpRequest('GET', "{$baseUrl}/dashboard.php", $memberCookies);
    check(strpos($dashAfterAttend['body'], 'data-status="attended"') !== false, 'Member history updates to Attended');
    check(strpos($dashAfterAttend['body'], 'data-member-stat="attended">1<') !== false, 'Member attended count updates to 1');

    $report = httpRequest('GET', "{$baseUrl}/admin_reports.php", $adminCookies);
    check($report['status'] === 200, 'Admin report loads');
    check(strpos($report['body'], 'data-report-total="registrations">1<') !== false, 'Report total registrations = 1');
    check(strpos($report['body'], 'data-report-total="attended">1<') !== false, 'Report total attended = 1');
    check(
        preg_match('/data-report-workshop="' . $w1Id . '".*?data-col="registrations">1<.*?data-col="attended">1<.*?data-col="rate"><strong>100\.0%<\/strong>/s', $report['body']) === 1,
        'Report row for Workshop 1 shows 1 registered, 1 attended, 100.0%'
    );
    check(
        preg_match('/data-report-workshop="' . $w2Id . '".*?data-col="registrations">0<.*?data-col="attended">0<.*?data-col="rate"><strong>N\/A<\/strong>/s', $report['body']) === 1,
        'Report row for zero-registration Workshop 2 shows 0 registered, 0 attended, N/A'
    );

    // 8. Logout invalidates access to protected pages
    httpRequest('GET', "{$baseUrl}/logout.php", $memberCookies);
    $rAfterLogout = httpRequest('GET', "{$baseUrl}/dashboard.php", $memberCookies);
    check($rAfterLogout['status'] === 302 && strpos((string)$rAfterLogout['location'], 'login.php') !== false, 'After logout, dashboard.php requires login again');

    httpRequest('GET', "{$baseUrl}/logout.php", $adminCookies);
    $rAdminLogout = httpRequest('GET', "{$baseUrl}/admin_workshops.php", $adminCookies);
    check($rAdminLogout['status'] === 302 && strpos((string)$rAdminLogout['location'], 'login.php') !== false, 'After logout, admin_workshops.php requires login again');

    echo PHP_EOL . "All {$passed} Milestone 1 checks passed." . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    $failed = true;
} finally {
    if (is_resource($serverProc)) {
        proc_terminate($serverProc);
        proc_close($serverProc);
    }
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$upgradeDb}`");
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$freshDb}`");
}
exit(!empty($failed) ? 1 : 0);
