<?php
/**
 * Application Constants and Configuration
 * Web Programming Assignment 1 - Limkokwing University of Creative Technology Sierra Leone
 */

// Application Details
define('APP_NAME', 'Django Girls Sierra Leone');
define('APP_TAGLINE', 'Inspiring and Empowering Women in Tech Across Sierra Leone');
define('APP_ORG', 'Django Girls Freetown Chapter');
define('APP_URL', 'http://localhost/djangogirls');

// Database Configuration (Default XAMPP credentials; overridable via environment variables for testing)
define('DB_HOST', getenv('DG_DB_HOST') !== false ? getenv('DG_DB_HOST') : 'localhost');
define('DB_USER', getenv('DG_DB_USER') !== false ? getenv('DG_DB_USER') : 'root');
define('DB_PASS', getenv('DG_DB_PASS') !== false ? getenv('DG_DB_PASS') : '');
define('DB_NAME', getenv('DG_DB_NAME') !== false ? getenv('DG_DB_NAME') : 'djangogirls_sl');
define('DB_CHARSET', 'utf8mb4');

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
