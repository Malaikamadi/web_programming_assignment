<?php
/**
 * Versioned schema migrations (single source of truth for the database schema).
 *
 * Both paths use the same code:
 *   - Fresh installs and upgrades through the browser: config/db.php calls runMigrations()
 *     on connection, so a new or old database is brought to the current schema automatically.
 *   - Command line: `php database/migrate.php` runs the same migrations and prints a report.
 *
 * Applied versions are recorded in `schema_migrations`. Each migration is written to be
 * idempotent (it checks information_schema before altering), so a partially applied
 * migration can safely be re-run.
 *
 * database/schema.sql is a reference snapshot of the schema these migrations produce.
 */

/**
 * Ordered list of migrations: version => callable(PDO $pdo, callable $log): void
 */
function dgMigrations(): array
{
    return [
        '001_base_schema'              => 'dgMigration001BaseSchema',
        '002_workshop_registrations'   => 'dgMigration002WorkshopRegistrations',
        '003_member_profiles'          => 'dgMigration003MemberProfiles',
        '004_resource_library'         => 'dgMigration004ResourceLibrary',
        '005_community_and_mentorship' => 'dgMigration005CommunityAndMentorship',
        '006_user_account_status'      => 'dgMigration006UserAccountStatus',
        '007_curriculum_progress'      => 'dgMigration007CurriculumProgress',
    ];
}

/**
 * Applies all pending migrations. Returns the log messages produced (empty when up to date).
 */
function runMigrations(PDO $pdo, ?callable $log = null): array
{
    $messages = [];
    $logger = function (string $message) use (&$messages, $log): void {
        $messages[] = $message;
        if ($log !== null) {
            $log($message);
        }
    };

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `schema_migrations` (
          `version` VARCHAR(100) NOT NULL,
          `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`version`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Fast path: nothing to do on normal requests.
    if (dgPendingMigrations($pdo) === []) {
        return $messages;
    }

    // Serialise concurrent first requests so a migration never runs twice in parallel.
    $locked = (int)$pdo->query("SELECT GET_LOCK(CONCAT(DATABASE(), '.schema_migrations'), 15)")->fetchColumn();
    if ($locked !== 1) {
        throw new RuntimeException('Could not obtain the schema migration lock. Try again shortly.');
    }

    try {
        $record = $pdo->prepare("INSERT INTO `schema_migrations` (`version`) VALUES (?)");
        foreach (dgPendingMigrations($pdo) as $version => $migration) {
            $logger("Applying migration {$version} ...");
            $migration($pdo, $logger);
            $record->execute([$version]);
            $logger("Applied migration {$version}.");
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.schema_migrations'))")->fetchColumn();
    }

    return $messages;
}

function dgPendingMigrations(PDO $pdo): array
{
    $applied = $pdo->query("SELECT `version` FROM `schema_migrations`")->fetchAll(PDO::FETCH_COLUMN);
    $applied = array_flip($applied ?: []);

    $pending = [];
    foreach (dgMigrations() as $version => $migration) {
        if (!isset($applied[$version])) {
            $pending[$version] = $migration;
        }
    }
    return $pending;
}

/* --------------------------------------------------------------------------
 * Migration 001: Assignment 1 base schema (unchanged shape).
 * On an existing Assignment 1 database both tables already exist, so this is a no-op.
 * -------------------------------------------------------------------------- */
function dgMigration001BaseSchema(PDO $pdo, callable $log): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `users` (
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

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `workshops` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `title` VARCHAR(150) NOT NULL,
          `description` TEXT NOT NULL,
          `scheduled_date` VARCHAR(100) NOT NULL,
          `location` VARCHAR(120) NOT NULL,
          `instructor` VARCHAR(100) NOT NULL,
          `status` VARCHAR(50) NOT NULL DEFAULT 'Upcoming'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

/* --------------------------------------------------------------------------
 * Migration 002: structured workshop dates + workshop registrations/attendance.
 * - Adds workshops.starts_at (DATETIME). The legacy free-text scheduled_date is kept
 *   untouched; starts_at is back-filled only where the text converts unambiguously.
 * - Adds workshops.created_by (publishing admin).
 * - Creates workshop_registrations with FK column types copied from the live parent
 *   columns, so they always match users.id / workshops.id.
 * -------------------------------------------------------------------------- */
function dgMigration002WorkshopRegistrations(PDO $pdo, callable $log): void
{
    foreach (['users', 'workshops'] as $table) {
        $engine = dgTableEngine($pdo, $table);
        if (strcasecmp($engine, 'InnoDB') !== 0) {
            throw new RuntimeException("Table `{$table}` uses the {$engine} engine; foreign keys require InnoDB. Convert it with: ALTER TABLE `{$table}` ENGINE=InnoDB;");
        }
    }

    $userIdType     = dgIntegerColumnType($pdo, 'users', 'id');
    $workshopIdType = dgIntegerColumnType($pdo, 'workshops', 'id');

    if (!dgColumnExists($pdo, 'workshops', 'starts_at')) {
        $pdo->exec("ALTER TABLE `workshops` ADD COLUMN `starts_at` DATETIME NULL DEFAULT NULL AFTER `scheduled_date`");
        $log('Added column workshops.starts_at (DATETIME NULL).');
    }

    if (!dgColumnExists($pdo, 'workshops', 'created_by')) {
        $pdo->exec("ALTER TABLE `workshops` ADD COLUMN `created_by` {$userIdType} NULL DEFAULT NULL AFTER `status`");
        $log('Added column workshops.created_by.');
    }

    if (!dgIndexExists($pdo, 'workshops', 'idx_workshops_status_starts_at')) {
        $pdo->exec("ALTER TABLE `workshops` ADD INDEX `idx_workshops_status_starts_at` (`status`, `starts_at`)");
        $log('Added index idx_workshops_status_starts_at.');
    }

    if (!dgForeignKeyExists($pdo, 'workshops', 'fk_workshops_created_by')) {
        $pdo->exec("
            ALTER TABLE `workshops`
              ADD CONSTRAINT `fk_workshops_created_by`
              FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ");
        $log('Added foreign key fk_workshops_created_by.');
    }

    dgBackfillWorkshopStartsAt($pdo, $log);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `workshop_registrations` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `user_id` {$userIdType} NOT NULL,
          `workshop_id` {$workshopIdType} NOT NULL,
          `status` ENUM('registered','attended','absent') NOT NULL DEFAULT 'registered',
          `registered_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `status_updated_at` DATETIME NULL DEFAULT NULL,
          `status_updated_by` {$userIdType} NULL DEFAULT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_workshop_registrations_user_workshop` (`user_id`, `workshop_id`),
          KEY `idx_workshop_registrations_workshop_status` (`workshop_id`, `status`),
          KEY `idx_workshop_registrations_updated_by` (`status_updated_by`),
          CONSTRAINT `fk_workshop_registrations_user`
            FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
          CONSTRAINT `fk_workshop_registrations_workshop`
            FOREIGN KEY (`workshop_id`) REFERENCES `workshops` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
          CONSTRAINT `fk_workshop_registrations_updated_by`
            FOREIGN KEY (`status_updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table workshop_registrations exists.');
}

/* --------------------------------------------------------------------------
 * Migration 003: member profiles, bio, avatar filename & learning interests.
 * - Adds users.bio (TEXT NULL) and users.avatar_filename (VARCHAR(120) NULL).
 * - Creates normalized `interests` lookup table + `user_interests` join table
 *   so the upcoming resource library can query member interests directly.
 * - Preserves all existing users, workshops, and registrations.
 * -------------------------------------------------------------------------- */
function dgMigration003MemberProfiles(PDO $pdo, callable $log): void
{
    $engine = dgTableEngine($pdo, 'users');
    if (strcasecmp($engine, 'InnoDB') !== 0) {
        throw new RuntimeException("Table `users` uses the {$engine} engine; foreign keys require InnoDB. Convert it with: ALTER TABLE `users` ENGINE=InnoDB;");
    }

    $userIdType = dgIntegerColumnType($pdo, 'users', 'id');

    if (!dgColumnExists($pdo, 'users', 'bio')) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `bio` TEXT NULL DEFAULT NULL AFTER `experience_level`");
        $log('Added column users.bio.');
    }

    if (!dgColumnExists($pdo, 'users', 'avatar_filename')) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `avatar_filename` VARCHAR(120) NULL DEFAULT NULL AFTER `bio`");
        $log('Added column users.avatar_filename.');
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `interests` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `slug` VARCHAR(60) NOT NULL,
          `name` VARCHAR(100) NOT NULL,
          `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_interests_slug` (`slug`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table interests exists.');

    $pdo->exec("
        INSERT IGNORE INTO `interests` (`slug`, `name`, `sort_order`) VALUES
          ('python', 'Python Programming', 1),
          ('django', 'Django Web Framework', 2),
          ('html-css', 'HTML5 & CSS3', 3),
          ('php-mysql', 'PHP & MySQL', 4),
          ('git-github', 'Git & GitHub', 5),
          ('deployment', 'Web Deployment & Hosting', 6),
          ('data-science', 'Data Science & Analytics', 7),
          ('ui-ux', 'UI/UX & Web Design', 8)
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `user_interests` (
          `user_id` {$userIdType} NOT NULL,
          `interest_id` INT UNSIGNED NOT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`user_id`, `interest_id`),
          KEY `idx_user_interests_interest` (`interest_id`),
          CONSTRAINT `fk_user_interests_user`
            FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_user_interests_interest`
            FOREIGN KEY (`interest_id`) REFERENCES `interests` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table user_interests exists.');
}

/* --------------------------------------------------------------------------
 * Migration 004: resource library & interest tags.
 * - Creates `resources` (external HTTP/HTTPS tutorials, guides & workshop docs)
 *   with draft/published workflow and creator FK.
 * - Creates `resource_interests` join table reusing `interests` from Migration 003
 *   so each resource can match multiple learning interests.
 * -------------------------------------------------------------------------- */
function dgMigration004ResourceLibrary(PDO $pdo, callable $log): void
{
    foreach (['users', 'interests'] as $table) {
        $engine = dgTableEngine($pdo, $table);
        if (strcasecmp($engine, 'InnoDB') !== 0) {
            throw new RuntimeException("Table `{$table}` uses the {$engine} engine; foreign keys require InnoDB. Convert it with: ALTER TABLE `{$table}` ENGINE=InnoDB;");
        }
    }

    $userIdType     = dgIntegerColumnType($pdo, 'users', 'id');
    $interestIdType = dgIntegerColumnType($pdo, 'interests', 'id');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `resources` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `title` VARCHAR(160) NOT NULL,
          `description` TEXT NOT NULL,
          `category` VARCHAR(60) NOT NULL,
          `url` VARCHAR(500) NOT NULL,
          `status` ENUM('draft','published') NOT NULL DEFAULT 'draft',
          `created_by` {$userIdType} NULL DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_resources_status_created` (`status`, `created_at`),
          KEY `idx_resources_category_status` (`category`, `status`),
          KEY `idx_resources_created_by` (`created_by`),
          CONSTRAINT `fk_resources_created_by`
            FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table resources exists.');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `resource_interests` (
          `resource_id` INT UNSIGNED NOT NULL,
          `interest_id` {$interestIdType} NOT NULL,
          PRIMARY KEY (`resource_id`, `interest_id`),
          KEY `idx_resource_interests_interest` (`interest_id`),
          CONSTRAINT `fk_resource_interests_resource`
            FOREIGN KEY (`resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_resource_interests_interest`
            FOREIGN KEY (`interest_id`) REFERENCES `interests` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table resource_interests exists.');
}

/* --------------------------------------------------------------------------
 * Migration 005: community discussion forum & mentorship directory/requests.
 * - forum_threads & forum_replies with soft-hide moderation preserving originals.
 * - mentors linked to users.id (independent of users.role admin privileges).
 * - mentorship_requests with stored generated `pending_lock` + UNIQUE
 *   (member_id, mentor_id, pending_lock) enforcing at most one pending request
 *   per member-mentor pair even under concurrent submissions.
 * -------------------------------------------------------------------------- */
function dgMigration005CommunityAndMentorship(PDO $pdo, callable $log): void
{
    $engine = dgTableEngine($pdo, 'users');
    if (strcasecmp($engine, 'InnoDB') !== 0) {
        throw new RuntimeException("Table `users` uses the {$engine} engine; foreign keys require InnoDB. Convert it with: ALTER TABLE `users` ENGINE=InnoDB;");
    }

    $userIdType = dgIntegerColumnType($pdo, 'users', 'id');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `forum_threads` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `user_id` {$userIdType} NOT NULL,
          `title` VARCHAR(160) NOT NULL,
          `body` TEXT NOT NULL,
          `is_hidden` TINYINT(1) NOT NULL DEFAULT 0,
          `hidden_at` DATETIME NULL DEFAULT NULL,
          `hidden_by` {$userIdType} NULL DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_forum_threads_visible_created` (`is_hidden`, `created_at`),
          KEY `idx_forum_threads_user` (`user_id`),
          KEY `idx_forum_threads_hidden_by` (`hidden_by`),
          CONSTRAINT `fk_forum_threads_user`
            FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
          CONSTRAINT `fk_forum_threads_hidden_by`
            FOREIGN KEY (`hidden_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table forum_threads exists.');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `forum_replies` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `thread_id` INT UNSIGNED NOT NULL,
          `user_id` {$userIdType} NOT NULL,
          `body` TEXT NOT NULL,
          `is_hidden` TINYINT(1) NOT NULL DEFAULT 0,
          `hidden_at` DATETIME NULL DEFAULT NULL,
          `hidden_by` {$userIdType} NULL DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_forum_replies_thread_visible` (`thread_id`, `is_hidden`, `created_at`),
          KEY `idx_forum_replies_user` (`user_id`),
          KEY `idx_forum_replies_hidden_by` (`hidden_by`),
          CONSTRAINT `fk_forum_replies_thread`
            FOREIGN KEY (`thread_id`) REFERENCES `forum_threads` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
          CONSTRAINT `fk_forum_replies_user`
            FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
          CONSTRAINT `fk_forum_replies_hidden_by`
            FOREIGN KEY (`hidden_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table forum_replies exists.');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `mentors` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `user_id` {$userIdType} NOT NULL,
          `specialty` VARCHAR(160) NOT NULL,
          `bio` TEXT NOT NULL,
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `managed_by` {$userIdType} NULL DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_mentors_user` (`user_id`),
          KEY `idx_mentors_active` (`is_active`),
          KEY `idx_mentors_managed_by` (`managed_by`),
          CONSTRAINT `fk_mentors_user`
            FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
          CONSTRAINT `fk_mentors_managed_by`
            FOREIGN KEY (`managed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table mentors exists.');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `mentorship_requests` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `member_id` {$userIdType} NOT NULL,
          `mentor_id` INT UNSIGNED NOT NULL,
          `message` TEXT NOT NULL,
          `status` ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
          `pending_lock` TINYINT(1) GENERATED ALWAYS AS (CASE WHEN `status` = 'pending' THEN 1 ELSE NULL END) STORED,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `responded_at` DATETIME NULL DEFAULT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_mentorship_pending` (`member_id`, `mentor_id`, `pending_lock`),
          KEY `idx_mentorship_mentor_status` (`mentor_id`, `status`, `created_at`),
          KEY `idx_mentorship_member_created` (`member_id`, `created_at`),
          CONSTRAINT `fk_mentorship_requests_member`
            FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
          CONSTRAINT `fk_mentorship_requests_mentor`
            FOREIGN KEY (`mentor_id`) REFERENCES `mentors` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table mentorship_requests exists.');
}

/* --------------------------------------------------------------------------
 * Migration 006: member account active/suspended status & reporting indexes.
 * - Adds users.is_active (TINYINT(1) DEFAULT 1), suspended_at, suspended_by.
 * - Adds indexes supporting active-admin checks and sign-in engagement queries.
 * - Preserves all existing users (default active) and related records.
 * -------------------------------------------------------------------------- */
function dgMigration006UserAccountStatus(PDO $pdo, callable $log): void
{
    $engine = dgTableEngine($pdo, 'users');
    if (strcasecmp($engine, 'InnoDB') !== 0) {
        throw new RuntimeException("Table `users` uses the {$engine} engine; foreign keys require InnoDB. Convert it with: ALTER TABLE `users` ENGINE=InnoDB;");
    }

    $userIdType = dgIntegerColumnType($pdo, 'users', 'id');

    if (!dgColumnExists($pdo, 'users', 'is_active')) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `role`");
        $log('Added column users.is_active.');
    }

    if (!dgColumnExists($pdo, 'users', 'suspended_at')) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `suspended_at` DATETIME NULL DEFAULT NULL AFTER `is_active`");
        $log('Added column users.suspended_at.');
    }

    if (!dgColumnExists($pdo, 'users', 'suspended_by')) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `suspended_by` {$userIdType} NULL DEFAULT NULL AFTER `suspended_at`");
        $log('Added column users.suspended_by.');
    }

    if (!dgIndexExists($pdo, 'users', 'idx_users_role_active')) {
        $pdo->exec("ALTER TABLE `users` ADD INDEX `idx_users_role_active` (`role`, `is_active`)");
        $log('Added index idx_users_role_active.');
    }

    if (!dgIndexExists($pdo, 'users', 'idx_users_last_login')) {
        $pdo->exec("ALTER TABLE `users` ADD INDEX `idx_users_last_login` (`last_login`)");
        $log('Added index idx_users_last_login.');
    }

    if (!dgForeignKeyExists($pdo, 'users', 'fk_users_suspended_by')) {
        $pdo->exec("
            ALTER TABLE `users`
              ADD CONSTRAINT `fk_users_suspended_by`
              FOREIGN KEY (`suspended_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ");
        $log('Added foreign key fk_users_suspended_by.');
    }
}

/* --------------------------------------------------------------------------
 * Migration 007: trackable bootcamp curriculum modules & per-member progress.
 * - Creates `curriculum_modules` and seeds the 4 core syllabus modules
 *   idempotently so fresh installs and upgraded databases share the same path.
 * - Creates `member_module_progress` with UNIQUE (user_id, module_id) so
 *   repeated completions never create duplicate rows.
 * - Preserves all existing users, workshops, profiles, resources, and community data.
 * -------------------------------------------------------------------------- */
function dgMigration007CurriculumProgress(PDO $pdo, callable $log): void
{
    $engine = dgTableEngine($pdo, 'users');
    if (strcasecmp($engine, 'InnoDB') !== 0) {
        throw new RuntimeException("Table `users` uses the {$engine} engine; foreign keys require InnoDB. Convert it with: ALTER TABLE `users` ENGINE=InnoDB;");
    }

    $userIdType = dgIntegerColumnType($pdo, 'users', 'id');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `curriculum_modules` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `slug` VARCHAR(80) NOT NULL,
          `title` VARCHAR(160) NOT NULL,
          `description` TEXT NOT NULL,
          `stage_label` VARCHAR(60) NOT NULL DEFAULT 'Core',
          `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_curriculum_modules_slug` (`slug`),
          KEY `idx_curriculum_modules_active_order` (`is_active`, `sort_order`, `id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table curriculum_modules exists.');

    $defaultModules = [
        [
            'web-foundations',
            'Module 1: Web Foundations, HTML5 & CSS3',
            'Semantic HTML5 markup, CSS Grid and Flexbox layouts, responsive design for mobile devices, and web accessibility basics.',
            'Foundations',
            1,
        ],
        [
            'python-fundamentals',
            'Module 2: Python Fundamentals & Problem Solving',
            'Variables, control flow, lists, dictionaries, functions, error handling, and clean code habits.',
            'Programming',
            2,
        ],
        [
            'server-side-auth-mysql',
            'Module 3: Server-Side Web Development, Auth & MySQL',
            'HTTP GET/POST handling, relational schema modeling, PDO prepared statements, password hashing, CSRF protection, and session security.',
            'Backend',
            3,
        ],
        [
            'django-deployment',
            'Module 4: Django Web Framework & Deployment',
            'Models, views, templates, URL routing, Git version control, and deploying a live community web application.',
            'Capstone',
            4,
        ],
    ];

    $seedStmt = $pdo->prepare("
        INSERT IGNORE INTO `curriculum_modules` (`slug`, `title`, `description`, `stage_label`, `sort_order`, `is_active`)
        VALUES (?, ?, ?, ?, ?, 1)
    ");
    foreach ($defaultModules as $mod) {
        $seedStmt->execute($mod);
    }
    $log('Seeded core bootcamp curriculum modules.');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `member_module_progress` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `user_id` {$userIdType} NOT NULL,
          `module_id` INT UNSIGNED NOT NULL,
          `completed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_member_module_progress_user_module` (`user_id`, `module_id`),
          KEY `idx_member_module_progress_module` (`module_id`),
          CONSTRAINT `fk_member_module_progress_user`
            FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_member_module_progress_module`
            FOREIGN KEY (`module_id`) REFERENCES `curriculum_modules` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log('Ensured table member_module_progress exists.');
}

/**
 * Converts legacy scheduled_date text into starts_at where possible.
 * Never modifies scheduled_date. Unconvertible values are reported and left with starts_at NULL.
 */
function dgBackfillWorkshopStartsAt(PDO $pdo, callable $log): void
{
    $rows = $pdo->query("SELECT `id`, `scheduled_date` FROM `workshops` WHERE `starts_at` IS NULL ORDER BY `id`")->fetchAll();
    $update = $pdo->prepare("UPDATE `workshops` SET `starts_at` = ? WHERE `id` = ? AND `starts_at` IS NULL");

    foreach ($rows as $row) {
        $raw = (string)$row['scheduled_date'];
        $parsed = dgParseLegacyWorkshopDate($raw);

        if ($parsed['value'] === null) {
            $log(sprintf(
                'WARNING: workshop #%d scheduled_date "%s" could not be converted; starts_at left NULL (original text preserved).',
                $row['id'],
                $raw
            ));
            continue;
        }

        $update->execute([$parsed['value'], $row['id']]);
        $log(sprintf('Converted workshop #%d scheduled_date "%s" -> starts_at %s.', $row['id'], $raw, $parsed['value']));
        if ($parsed['warning'] !== null) {
            $log(sprintf('WARNING: workshop #%d: %s', $row['id'], $parsed['warning']));
        }
    }
}

/**
 * Parses legacy free-text dates such as "Saturday, 25 October 2026".
 * Date-only values are given a 09:00 start time (the published workshop start time).
 * Returns ['value' => 'Y-m-d H:i:s'|null, 'warning' => string|null].
 */
function dgParseLegacyWorkshopDate(string $raw): array
{
    $value = trim(preg_replace('/\s+/', ' ', $raw));
    if ($value === '') {
        return ['value' => null, 'warning' => null];
    }

    // Values that already contain a time.
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i'] as $format) {
        $dt = DateTime::createFromFormat('!' . $format, $value);
        if ($dt instanceof DateTime && $dt->format($format) === $value) {
            return ['value' => $dt->format('Y-m-d H:i:s'), 'warning' => null];
        }
    }

    // Optional leading weekday, e.g. "Saturday, ".
    $weekday = null;
    if (preg_match('/^([A-Za-z]+),\s*(.+)$/', $value, $m) && !preg_match('/\d/', $m[1])) {
        $weekday = $m[1];
        $value = $m[2];
    }

    foreach (['j F Y', 'd F Y', 'j M Y', 'd M Y', 'F j, Y', 'M j, Y', 'Y-m-d'] as $format) {
        $dt = DateTime::createFromFormat('!' . $format, $value);
        // Round-trip check rejects overflow such as "31 February 2026".
        if (!($dt instanceof DateTime) || strcasecmp($dt->format($format), $value) !== 0) {
            continue;
        }
        $dt->setTime(9, 0, 0);

        $warning = null;
        if ($weekday !== null
            && strcasecmp($weekday, $dt->format('l')) !== 0
            && strcasecmp($weekday, $dt->format('D')) !== 0) {
            $warning = sprintf(
                'label says "%s" but %s is a %s; the calendar date was used and the original text was kept in scheduled_date.',
                $weekday,
                $dt->format('j F Y'),
                $dt->format('l')
            );
        }

        return ['value' => $dt->format('Y-m-d H:i:s'), 'warning' => $warning];
    }

    return ['value' => null, 'warning' => null];
}

/** Workshops whose legacy date could not be converted (for reports). */
function dgWorkshopsMissingStartsAt(PDO $pdo): array
{
    if (!dgColumnExists($pdo, 'workshops', 'starts_at')) {
        return [];
    }
    return $pdo->query("SELECT `id`, `title`, `scheduled_date` FROM `workshops` WHERE `starts_at` IS NULL ORDER BY `id`")->fetchAll();
}

/* --------------------------------------------------------------------------
 * information_schema helpers
 * -------------------------------------------------------------------------- */
function dgColumnExists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function dgIndexExists(PDO $pdo, string $table, string $index): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?
    ");
    $stmt->execute([$table, $index]);
    return (int)$stmt->fetchColumn() > 0;
}

function dgForeignKeyExists(PDO $pdo, string $table, string $constraint): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?
          AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'
    ");
    $stmt->execute([$table, $constraint]);
    return (int)$stmt->fetchColumn() > 0;
}

function dgTableEngine(PDO $pdo, string $table): string
{
    $stmt = $pdo->prepare("
        SELECT ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
    ");
    $stmt->execute([$table]);
    $engine = $stmt->fetchColumn();
    if ($engine === false) {
        throw new RuntimeException("Table `{$table}` does not exist.");
    }
    return (string)$engine;
}

/**
 * Returns the exact integer column type (e.g. "int(10) unsigned" or "int unsigned")
 * so foreign key columns can be declared with an identical type.
 */
function dgIntegerColumnType(PDO $pdo, string $table, string $column): string
{
    $stmt = $pdo->prepare("
        SELECT COLUMN_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);
    $type = strtolower(trim((string)$stmt->fetchColumn()));

    if (!preg_match('/^(tinyint|smallint|mediumint|int|bigint)(\(\d+\))?( unsigned)?$/', $type)) {
        throw new RuntimeException("Unexpected type '{$type}' for {$table}.{$column}; expected an integer primary key.");
    }
    return $type;
}
