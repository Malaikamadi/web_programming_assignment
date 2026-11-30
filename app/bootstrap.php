<?php
/**
 * Central application bootstrap & directory path constants.
 * Loaded by every public PHP entrypoint and CLI script.
 */

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}
if (!defined('APP_DIR')) {
    define('APP_DIR', APP_ROOT . '/app');
}
if (!defined('APP_SERVICES')) {
    define('APP_SERVICES', APP_DIR . '/services');
}
if (!defined('TEMPLATES_DIR')) {
    define('TEMPLATES_DIR', APP_ROOT . '/templates');
}
if (!defined('CONFIG_DIR')) {
    define('CONFIG_DIR', APP_ROOT . '/config');
}
if (!defined('DATABASE_DIR')) {
    define('DATABASE_DIR', APP_ROOT . '/database');
}
if (!defined('STORAGE_DIR')) {
    define('STORAGE_DIR', APP_ROOT . '/storage');
}

require_once CONFIG_DIR . '/constants.php';
