<?php
/**
 * Home Page - Django Girls Sierra Leone Web Platform
 * Course: Web Programming (Assignment 1)
 */

$pageTitle = "Home | Empowering Women Through Code";
require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/workshops.php';
require_once APP_SERVICES . '/resources.php';
require_once TEMPLATES_DIR . '/layout/icons.php';
require_once APP_SERVICES . '/portraits.php';

$signedInUser = currentUser();
$portraits = portraitGalleryItems();

// Fetch live open upcoming workshops and honest platform totals from database
$workshops = [];
$platformStats = [
    'members'   => 0,
    'open'      => 0,
    'resources' => 0,
];
try {
    $db = getDBConnection();
    $workshops = fetchOpenWorkshops($db, $signedInUser ? $signedInUser['id'] : null);
    $platformStats['open'] = count($workshops);
    $platformStats['members'] = (int)$db->query("SELECT COUNT(*) FROM `users`")->fetchColumn();
    $platformStats['resources'] = countPublishedResources($db);
} catch (Throwable $e) {
    error_log('[djangogirls index] ' . $e->getMessage());
    $workshops = [];
}

require_once TEMPLATES_DIR . '/layout/header.php';
?>

<main id="main-content">

<?php $hasPortraitHero = !empty($portraits); ?>

<?php if ($hasPortraitHero): ?>
  <?php require TEMPLATES_DIR . '/home/portrait-hero.php'; ?>
<?php endif; ?>

<?php require TEMPLATES_DIR . '/home/stats.php'; ?>
<?php require TEMPLATES_DIR . '/home/initiative.php'; ?>
<?php require TEMPLATES_DIR . '/home/about.php'; ?>
<?php require TEMPLATES_DIR . '/home/workshops.php'; ?>
<?php require TEMPLATES_DIR . '/home/curriculum.php'; ?>
<?php require TEMPLATES_DIR . '/home/cta.php'; ?>

</main>

<?php require_once TEMPLATES_DIR . '/layout/footer.php'; ?>
