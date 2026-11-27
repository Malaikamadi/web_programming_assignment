-- ============================================================
-- Django Girls Sierra Leone - Database Schema (reference snapshot)
-- Web Programming Final Project - Milestone 6
-- Database: djangogirls_sl
--
-- Source of truth: database/migrations.php. This file is the schema those
-- migrations produce, for importing a FRESH database through phpMyAdmin or
-- the mysql client. It records the applied migration versions so the app
-- does not try to re-apply them.
--
-- Do NOT import this file over an existing database. To upgrade an existing
-- database run:  php database/migrate.php
-- (or simply load any page; config/db.php applies pending migrations).
--
-- Demonstration workshops and the demo member are not inserted here; when
-- SEED_DEMO_DATA is true in config/constants.php they are created on the
-- first request, exactly as for an auto-provisioned install.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `djangogirls_sl`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `djangogirls_sl`;

-- ------------------------------------------------------------
-- Table: schema_migrations
-- Versions applied by database/migrations.php
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `version` VARCHAR(100) NOT NULL,
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: users  (migration 001 + 003 + 006)
-- Registered members and administrators (role = 'member' | 'admin')
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(120) NOT NULL,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `email` VARCHAR(120) NOT NULL UNIQUE,
  `phone` VARCHAR(30) NULL,
  `track` VARCHAR(100) NOT NULL DEFAULT 'Python & Web Development',
  `experience_level` VARCHAR(50) NOT NULL DEFAULT 'Beginner',
  `bio` TEXT NULL DEFAULT NULL,
  `avatar_filename` VARCHAR(120) NULL DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` VARCHAR(20) NOT NULL DEFAULT 'member',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `suspended_at` DATETIME NULL DEFAULT NULL,
  `suspended_by` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `last_login` DATETIME NULL,
  KEY `idx_users_role_active` (`role`, `is_active`),
  KEY `idx_users_last_login` (`last_login`),
  CONSTRAINT `fk_users_suspended_by`
    FOREIGN KEY (`suspended_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: workshops  (migration 001 + 002)
-- scheduled_date: legacy free-text label (kept for history/display)
-- starts_at:      structured start date/time used for eligibility and ordering
-- status:         'Upcoming' = published and open for registration
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `workshops` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(150) NOT NULL,
  `description` TEXT NOT NULL,
  `scheduled_date` VARCHAR(100) NOT NULL,
  `starts_at` DATETIME NULL DEFAULT NULL,
  `location` VARCHAR(120) NOT NULL,
  `instructor` VARCHAR(100) NOT NULL,
  `status` VARCHAR(50) NOT NULL DEFAULT 'Upcoming',
  `created_by` INT UNSIGNED NULL DEFAULT NULL,
  KEY `idx_workshops_status_starts_at` (`status`, `starts_at`),
  CONSTRAINT `fk_workshops_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: workshop_registrations  (migration 002)
-- One row per member per workshop; status records participation.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `workshop_registrations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `workshop_id` INT UNSIGNED NOT NULL,
  `status` ENUM('registered','attended','absent') NOT NULL DEFAULT 'registered',
  `registered_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status_updated_at` DATETIME NULL DEFAULT NULL,
  `status_updated_by` INT UNSIGNED NULL DEFAULT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: interests  (migration 003)
-- Canonical learning interests for member profiles & resource recommendations
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `interests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(60) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_interests_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `interests` (`slug`, `name`, `sort_order`) VALUES
  ('python', 'Python Programming', 1),
  ('django', 'Django Web Framework', 2),
  ('html-css', 'HTML5 & CSS3', 3),
  ('php-mysql', 'PHP & MySQL', 4),
  ('git-github', 'Git & GitHub', 5),
  ('deployment', 'Web Deployment & Hosting', 6),
  ('data-science', 'Data Science & Analytics', 7),
  ('ui-ux', 'UI/UX & Web Design', 8);

-- ------------------------------------------------------------
-- Table: user_interests  (migration 003)
-- Many-to-many link between members and their selected learning interests
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_interests` (
  `user_id` INT UNSIGNED NOT NULL,
  `interest_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `interest_id`),
  KEY `idx_user_interests_interest` (`interest_id`),
  CONSTRAINT `fk_user_interests_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_user_interests_interest`
    FOREIGN KEY (`interest_id`) REFERENCES `interests` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: resources  (migration 004)
-- Curated external tutorials, guides & workshop materials (draft | published)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `resources` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(160) NOT NULL,
  `description` TEXT NOT NULL,
  `category` VARCHAR(60) NOT NULL,
  `url` VARCHAR(500) NOT NULL,
  `status` ENUM('draft','published') NOT NULL DEFAULT 'draft',
  `created_by` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_resources_status_created` (`status`, `created_at`),
  KEY `idx_resources_category_status` (`category`, `status`),
  KEY `idx_resources_created_by` (`created_by`),
  CONSTRAINT `fk_resources_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: resource_interests  (migration 004)
-- Many-to-many link between resources and learning interests
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `resource_interests` (
  `resource_id` INT UNSIGNED NOT NULL,
  `interest_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`resource_id`, `interest_id`),
  KEY `idx_resource_interests_interest` (`interest_id`),
  CONSTRAINT `fk_resource_interests_resource`
    FOREIGN KEY (`resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_resource_interests_interest`
    FOREIGN KEY (`interest_id`) REFERENCES `interests` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: forum_threads  (migration 005)
-- Member-created discussion threads with soft-hide moderation
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `forum_threads` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `body` TEXT NOT NULL,
  `is_hidden` TINYINT(1) NOT NULL DEFAULT 0,
  `hidden_at` DATETIME NULL DEFAULT NULL,
  `hidden_by` INT UNSIGNED NULL DEFAULT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: forum_replies  (migration 005)
-- Replies to discussion threads with soft-hide moderation
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `forum_replies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `thread_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `body` TEXT NOT NULL,
  `is_hidden` TINYINT(1) NOT NULL DEFAULT 0,
  `hidden_at` DATETIME NULL DEFAULT NULL,
  `hidden_by` INT UNSIGNED NULL DEFAULT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: mentors  (migration 005)
-- Directory of mentors linked to existing user accounts (independent of admin role)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mentors` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `specialty` VARCHAR(160) NOT NULL,
  `bio` TEXT NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `managed_by` INT UNSIGNED NULL DEFAULT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: mentorship_requests  (migration 005)
-- Private member-to-mentor requests; pending_lock enforces <=1 pending request per pair
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mentorship_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id` INT UNSIGNED NOT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: curriculum_modules  (migration 007)
-- Ordered bootcamp syllabus modules tracked per member
-- ------------------------------------------------------------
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `curriculum_modules` (`slug`, `title`, `description`, `stage_label`, `sort_order`, `is_active`) VALUES
  ('web-foundations', 'Module 1: Web Foundations, HTML5 & CSS3', 'Semantic HTML5 markup, CSS Grid and Flexbox layouts, responsive design for mobile devices, and web accessibility basics.', 'Foundations', 1, 1),
  ('python-fundamentals', 'Module 2: Python Fundamentals & Problem Solving', 'Variables, control flow, lists, dictionaries, functions, error handling, and clean code habits.', 'Programming', 2, 1),
  ('server-side-auth-mysql', 'Module 3: Server-Side Web Development, Auth & MySQL', 'HTTP GET/POST handling, relational schema modeling, PDO prepared statements, password hashing, CSRF protection, and session security.', 'Backend', 3, 1),
  ('django-deployment', 'Module 4: Django Web Framework & Deployment', 'Models, views, templates, URL routing, Git version control, and deploying a live community web application.', 'Capstone', 4, 1);

-- ------------------------------------------------------------
-- Table: member_module_progress  (migration 007)
-- Per-member module completions; UNIQUE (user_id, module_id) prevents duplicates
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `member_module_progress` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `module_id` INT UNSIGNED NOT NULL,
  `completed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_member_module_progress_user_module` (`user_id`, `module_id`),
  KEY `idx_member_module_progress_module` (`module_id`),
  CONSTRAINT `fk_member_module_progress_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_member_module_progress_module`
    FOREIGN KEY (`module_id`) REFERENCES `curriculum_modules` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Mark the migrations represented above as applied
-- ------------------------------------------------------------
INSERT IGNORE INTO `schema_migrations` (`version`) VALUES
  ('001_base_schema'),
  ('002_workshop_registrations'),
  ('003_member_profiles'),
  ('004_resource_library'),
  ('005_community_and_mentorship'),
  ('006_user_account_status'),
  ('007_curriculum_progress');
