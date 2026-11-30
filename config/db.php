<?php
/**
 * Database Connection & Auto-Provisioning Handler
 * Uses PHP Data Objects (PDO) for secure, prepared SQL execution.
 *
 * Schema creation and upgrades are delegated to database/migrations.php so that
 * fresh installs, browser-triggered upgrades and `php database/migrate.php` all
 * produce the same schema.
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/../database/migrations.php';

/**
 * Opens a raw PDO connection (creating the database if needed). Throws on failure.
 */
function dgConnect(): PDO
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', DB_NAME)) {
        throw new RuntimeException('Invalid database name configuration.');
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $port = defined('DB_PORT') && DB_PORT !== '' ? ';port=' . DB_PORT : '';
    $appDsn = 'mysql:host=' . DB_HOST . $port . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

    // Step 1: Connect directly to the target database (works on shared hosts without CREATE DATABASE privileges).
    // If the database does not exist yet (MySQL error 1049), create it automatically for local XAMPP/test runs.
    try {
        $pdo = new PDO($appDsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) !== 1049) {
            throw $e;
        }
        $pdoInit = new PDO('mysql:host=' . DB_HOST . $port . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, $options);
        $pdoInit->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdoInit = null;
        $pdo = new PDO($appDsn, DB_USER, DB_PASS, $options);
    }

    // Keep MySQL NOW() aligned with PHP's timezone (Freetown is UTC+0, no daylight saving)
    $pdo->exec("SET time_zone = '" . DB_TIMEZONE_OFFSET . "'");

    return $pdo;
}

function getDBConnection(): PDO
{
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    try {
        $connection = dgConnect();

        // Step 3: Bring the schema up to date (no-op when already current)
        runMigrations($connection, function (string $message): void {
            error_log('[djangogirls schema] ' . $message);
        });

        // Step 4: Optional demonstration content
        if (SEED_DEMO_DATA) {
            dgSeedDemoData($connection);
        }

        $pdo = $connection;
        return $pdo;

    } catch (Throwable $e) {
        // Log the detail server-side; never echo driver messages to visitors
        error_log('[djangogirls db] ' . $e->getMessage());

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Database error: ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }

        $localDatabase = in_array(DB_HOST, ['localhost', '127.0.0.1', '::1'], true);
        $hint = $localDatabase
            ? 'Please make sure MySQL is running in your XAMPP Control Panel. Details were written to the PHP error log.'
            : 'Check that DG_DB_HOST is the private MySQL hostname (same Render region), and that DG_DB_NAME, DG_DB_USER, and DG_DB_PASS match that database. Details were written to the PHP error log.';

        http_response_code(500);
        die("<div style='font-family: Tahoma, sans-serif; padding: 20px; background: #fee2e2; border: 1px solid #ef4444; color: #991b1b; border-radius: 8px; margin: 20px;'>
            <h3>Database Connection Error</h3>
            <p>The application could not connect to or prepare its database.</p>
            <p><strong>Note:</strong> " . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . "</p>
        </div>");
    }
}

/**
 * Seeds the Assignment 1 demonstration workshops and member account when missing.
 * Controlled by SEED_DEMO_DATA in config/constants.php.
 */
function dgSeedDemoData(PDO $pdo): void
{
    $count = (int)$pdo->query("SELECT COUNT(*) FROM `workshops`")->fetchColumn();
    if ($count === 0) {
        $pdo->exec("
            INSERT INTO `workshops` (`title`, `description`, `scheduled_date`, `starts_at`, `location`, `instructor`, `status`)
            VALUES
              ('Django Girls Freetown Coding Bootcamp', 'A full-day intensive workshop for women learning Python, Django, HTML, and CSS to launch their first website.', 'Saturday, 25 October 2026', '2026-10-25 09:00:00', 'Limkokwing ICT Innovation Lab, Freetown', 'Alimatu Jalloh & Mentors', 'Upcoming'),
              ('Python Fundamentals & Problem Solving', 'Master syntax, logic flow, loops, data structures, and functions in Python.', 'Saturday, 8 November 2026', '2026-11-08 09:00:00', 'Hybrid Hub / Virtual Room', 'Kenneth Campbell & Coaches', 'Upcoming'),
              ('Database Modeling & Web Architecture', 'Hands-on practical session covering MySQL, PDO, and relational database best practices.', 'Saturday, 22 November 2026', '2026-11-22 09:00:00', 'Freetown City Tech Center', 'Technical Lead', 'Upcoming')
        ");
    }

    $stmtUser = $pdo->prepare("SELECT COUNT(*) FROM `users` WHERE `username` = ?");
    $stmtUser->execute(['alimatu_jalloh']);
    if ((int)$stmtUser->fetchColumn() === 0) {
        $stmtInsert = $pdo->prepare("
            INSERT INTO `users` (`full_name`, `username`, `email`, `phone`, `track`, `experience_level`, `password_hash`, `role`)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'member')
        ");
        $stmtInsert->execute([
            'Alimatu Maliaka Jalloh',
            'alimatu_jalloh',
            'alimatu@djangogirls.org.sl',
            '+232 76 123456',
            'Python & Django Web Development',
            'Intermediate',
            password_hash('Password@123', PASSWORD_DEFAULT),
        ]);
    }

    // Seed real external starter tutorials/guides when the resource library is empty
    $resCount = (int)$pdo->query("SELECT COUNT(*) FROM `resources`")->fetchColumn();
    if ($resCount === 0) {
        $interestIdsBySlug = $pdo->query("SELECT `slug`, `id` FROM `interests`")->fetchAll(PDO::FETCH_KEY_PAIR);
        $starterResources = [
            [
                'title'       => 'The Django Girls Global Tutorial',
                'description' => 'Step-by-step beginner guide covering how the Internet works, Python basics, Django models, views, templates, and deploying your first web app.',
                'category'    => 'tutorial',
                'url'         => 'https://tutorial.djangogirls.org/en/',
                'slugs'       => ['python', 'django', 'html-css', 'deployment'],
            ],
            [
                'title'       => 'Official Python 3 Tutorial',
                'description' => 'Authoritative introduction to Python data structures, control flow, functions, modules, and virtual environments.',
                'category'    => 'guide',
                'url'         => 'https://docs.python.org/3/tutorial/',
                'slugs'       => ['python', 'data-science'],
            ],
            [
                'title'       => 'MDN Web Docs: Learn HTML & CSS',
                'description' => 'Structured lessons on semantic HTML5 markup, responsive Flexbox and CSS Grid layouts, and web accessibility.',
                'category'    => 'reference',
                'url'         => 'https://developer.mozilla.org/en-US/docs/Learn_web_development',
                'slugs'       => ['html-css', 'ui-ux'],
            ],
            [
                'title'       => 'PHP Manual: PDO & Prepared Statements',
                'description' => 'Official PHP 8 documentation for secure PDO database connections, bound parameters, and transactions with MySQL/MariaDB.',
                'category'    => 'reference',
                'url'         => 'https://www.php.net/manual/en/book.pdo.php',
                'slugs'       => ['php-mysql'],
            ],
            [
                'title'       => 'GitHub Docs: Get Started with Git & GitHub',
                'description' => 'Practical handbook for creating repositories, committing changes, branching, and collaborating on open-source code.',
                'category'    => 'guide',
                'url'         => 'https://docs.github.com/en/get-started',
                'slugs'       => ['git-github', 'deployment'],
            ],
        ];

        $insRes = $pdo->prepare("
            INSERT INTO `resources` (`title`, `description`, `category`, `url`, `status`)
            VALUES (?, ?, ?, ?, 'published')
        ");
        $insTag = $pdo->prepare("
            INSERT IGNORE INTO `resource_interests` (`resource_id`, `interest_id`)
            VALUES (?, ?)
        ");

        foreach ($starterResources as $item) {
            $insRes->execute([$item['title'], $item['description'], $item['category'], $item['url']]);
            $resId = (int)$pdo->lastInsertId();
            foreach ($item['slugs'] as $slug) {
                if (isset($interestIdsBySlug[$slug])) {
                    $insTag->execute([$resId, (int)$interestIdsBySlug[$slug]]);
                }
            }
        }
    }
}
