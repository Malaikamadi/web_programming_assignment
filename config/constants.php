<?php
/**
 * Application Constants and Configuration
 * Web Programming Assignment 1 - Limkokwing University of Creative Technology Sierra Leone
 */

// Optional non-committed local override file for shared hosts without SetEnv support
if (is_file(__DIR__ . '/local.php')) {
    require_once __DIR__ . '/local.php';
}

// Application Details
if (!defined('APP_NAME')) define('APP_NAME', 'Django Girls Sierra Leone');
if (!defined('APP_TAGLINE')) define('APP_TAGLINE', 'Inspiring and Empowering Women in Tech Across Sierra Leone');
if (!defined('APP_ORG')) define('APP_ORG', 'Django Girls Freetown Chapter');
if (!defined('APP_URL')) define('APP_URL', getenv('DG_APP_URL') !== false ? rtrim((string)getenv('DG_APP_URL'), '/') : 'http://localhost/djangogirls');

// Database Configuration (Overridable via DG_DB_* / MYSQL_* environment variables,
// a mysql:// URL, or non-committed config/local.php).
// Render's private MySQL service does not inject its variables into the web
// service automatically. Set them on the web service (see the resolver below).
if (!function_exists('dgEnv')) {
    /**
     * Environment value, or null when the variable is unset.
     * An explicit empty string is kept so blank passwords still count as set.
     */
    function dgEnv(string $key): ?string
    {
        $value = getenv($key);
        return $value === false ? null : (string)$value;
    }

    /**
     * @return array{host: string, port: ?string, user: ?string, pass: ?string, name: ?string}|null
     */
    function dgMysqlUrl(): ?array
    {
        foreach (['DG_DATABASE_URL', 'MYSQL_URL', 'DATABASE_URL'] as $key) {
            $url = dgEnv($key);
            if ($url === null || !str_starts_with($url, 'mysql://')) {
                continue;
            }
            $parts = parse_url($url);
            if (!is_array($parts) || empty($parts['host'])) {
                continue;
            }
            $name = isset($parts['path']) ? ltrim((string)$parts['path'], '/') : '';
            $name = explode('?', $name, 2)[0];
            return [
                'host' => (string)$parts['host'],
                'port' => isset($parts['port']) ? (string)$parts['port'] : null,
                'user' => isset($parts['user']) ? rawurldecode((string)$parts['user']) : null,
                'pass' => array_key_exists('pass', $parts) ? rawurldecode((string)$parts['pass']) : null,
                'name' => $name !== '' ? $name : null,
            ];
        }
        return null;
    }
}

$dgMysqlUrl = function_exists('dgMysqlUrl') ? dgMysqlUrl() : null;
$dgDbHost = dgEnv('DG_DB_HOST') ?? dgEnv('MYSQL_HOST') ?? ($dgMysqlUrl['host'] ?? 'localhost');
$dgDbPort = dgEnv('DG_DB_PORT') ?? dgEnv('MYSQL_PORT') ?? ($dgMysqlUrl['port'] ?? null);
if ($dgDbPort === null && preg_match('/^(.+):(\d+)$/', $dgDbHost, $dgHostPort)) {
    // Render shows a private address as "service-name:3306". PDO wants those split.
    $dgDbHost = $dgHostPort[1];
    $dgDbPort = $dgHostPort[2];
}
$dgDbPort = $dgDbPort ?? '3306';
$dgDbUser = dgEnv('DG_DB_USER') ?? dgEnv('MYSQL_USER') ?? ($dgMysqlUrl['user'] ?? 'root');
$dgDbPass = dgEnv('DG_DB_PASS');
if ($dgDbPass === null) {
    $dgDbPass = dgEnv('MYSQL_PASSWORD');
}
if ($dgDbPass === null) {
    $dgDbPass = $dgMysqlUrl['pass'] ?? '';
}
$dgDbName = dgEnv('DG_DB_NAME') ?? dgEnv('MYSQL_DATABASE') ?? ($dgMysqlUrl['name'] ?? 'djangogirls_sl');

if (!defined('DB_HOST')) define('DB_HOST', $dgDbHost);
if (!defined('DB_PORT')) define('DB_PORT', (string)$dgDbPort);
if (!defined('DB_USER')) define('DB_USER', $dgDbUser);
if (!defined('DB_PASS')) define('DB_PASS', $dgDbPass);
if (!defined('DB_NAME')) define('DB_NAME', $dgDbName);
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');
unset($dgMysqlUrl, $dgDbHost, $dgDbPort, $dgDbUser, $dgDbPass, $dgDbName, $dgHostPort);

// Student Details for Assignment 1 Compliance
// Format required: © [Your First Name] [Your Last Name], [Program], [Semester], [ID], [Year]
define('STUDENT_FIRST_NAME', 'Alimatu Maliaka');
define('STUDENT_LAST_NAME', 'Jalloh');
define('STUDENT_PROGRAM', 'BSC(Hons) Software Engineering with Multimedia');
define('STUDENT_SEMESTER', 'Semester 5');
define('STUDENT_ID', '905004463');
define('STUDENT_YEAR', '2026');

// Copyright String
define('COPYRIGHT_STRING', '© ' . STUDENT_FIRST_NAME . ' ' . STUDENT_LAST_NAME . ', ' . STUDENT_PROGRAM . ', ' . STUDENT_SEMESTER . ', ' . STUDENT_ID . ', ' . STUDENT_YEAR);

// Security Settings
define('SESSION_LIFETIME', 3600); // 1 hour session

// Time zone: Freetown, Sierra Leone (GMT, UTC+0, no daylight saving).
// PHP and MySQL sessions are aligned so workshop dates compare consistently.
define('APP_TIMEZONE', 'Africa/Freetown');
define('DB_TIMEZONE_OFFSET', '+00:00');
date_default_timezone_set(APP_TIMEZONE);

// Seed the Assignment 1 demonstration workshops and demo member account when missing.
// Set to false (or DG_SEED_DEMO_DATA=0) before deploying publicly or running isolated tests.
define('SEED_DEMO_DATA', getenv('DG_SEED_DEMO_DATA') !== false ? getenv('DG_SEED_DEMO_DATA') === '1' : true);
