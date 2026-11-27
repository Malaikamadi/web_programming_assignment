<?php
/**
 * Site Header Component
 * Displays prominent Django Girls logo and dynamic session-aware navigation.
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/icons.php';

startSecureSession();

// Active page determination for navigation highlight.
// Navigation reflects current session/DB state; every protected page enforces access
// server-side with requireMember()/requireAdmin() (includes/auth.php) before any output.
$currentPage = basename($_SERVER['PHP_SELF']);
$headerUser = !empty($_SESSION['user_id']) ? currentUser() : null;
$isLoggedIn = $headerUser !== null;
$isAdminUser = $isLoggedIn && isAdmin($headerUser);
$rawFullName = $isLoggedIn ? (string)$headerUser['full_name'] : '';
$userFullName = e($rawFullName);
$userName = $isLoggedIn ? e($headerUser['username']) : '';
$userInitial = e(memberInitials($rawFullName));
$headerAvatarUrl = $isLoggedIn ? avatarUrl($headerUser['avatar_filename'] ?? null) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) . ' | ' . APP_NAME : APP_NAME . ' - Sierra Leone'; ?></title>
  <meta name="description" content="Django Girls Sierra Leone empowers women and youth in Freetown through free, hands-on programming bootcamps and tech mentorship.">
  <link rel="icon" type="image/jpeg" href="assets/images/django_girls_logo.jpg">
  
  <!-- Main Stylesheet -->
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <a href="#main-content" class="skip-link">Skip to main content</a>

  <!-- Top Chapter Bar -->
  <div class="top-notice-bar">
    <div class="container top-notice-inner">
      <div class="notice-item">
        <?php echo renderIcon('sparkle', '', 14); ?>
        <span><strong>Django Girls Sierra Leone</strong> &bull; Free Programming Workshops &amp; Learning Community</span>
      </div>
      <div class="notice-item">
        <?php echo renderIcon('pin', '', 14); ?>
        <span>Freetown Chapter, Sierra Leone</span>
      </div>
    </div>
  </div>

  <!-- Primary Site Header with Prominent Logo -->
  <header class="site-header" id="mainHeader">
    <div class="container header-inner">

      <!-- Prominent Django Girls Logo -->
      <a href="index.php" class="brand-wrapper" title="<?php echo e(APP_NAME); ?> Home">
        <div class="brand-logo-container">
          <img src="assets/images/django_girls_logo.jpg" alt="Django Girls Logo" class="brand-logo-img">
        </div>
        <div class="brand-text-badge">
          <div class="brand-title">
            <span>Django Girls</span>
            <span class="sl-badge">Sierra Leone</span>
          </div>
          <span class="brand-subtitle">Freetown Chapter &bull; Women in Technology</span>
        </div>
      </a>

      <button
        type="button"
        class="nav-toggle-btn"
        id="navToggleBtn"
        aria-expanded="false"
        aria-controls="headerNavPanel"
        aria-label="Toggle navigation menu"
      >
        <?php echo renderIcon('menu', '', 20); ?>
        <span class="nav-toggle-label">Menu</span>
      </button>

      <div class="header-nav-panel" id="headerNavPanel">
        <!-- Navigation Links -->
        <nav class="site-nav" aria-label="Main Navigation">
          <a href="index.php" class="nav-link <?php echo ($currentPage === 'index.php') ? 'active' : ''; ?>"<?php echo ($currentPage === 'index.php') ? ' aria-current="page"' : ''; ?>>Home</a>
          <a href="index.php#workshops" class="nav-link">Workshops</a>
          <a href="index.php#curriculum" class="nav-link">Curriculum</a>

          <?php if ($isLoggedIn): ?>
            <a href="dashboard.php" class="nav-link <?php echo ($currentPage === 'dashboard.php') ? 'active' : ''; ?>"<?php echo ($currentPage === 'dashboard.php') ? ' aria-current="page"' : ''; ?>>Dashboard</a>
          <?php endif; ?>
          <?php if ($isAdminUser): ?>
            <?php $isAdminScreen = strpos($currentPage, 'admin_') === 0; ?>
            <a href="admin_workshops.php" class="nav-link <?php echo $isAdminScreen ? 'active' : ''; ?>"<?php echo $isAdminScreen ? ' aria-current="page"' : ''; ?>>Admin Panel</a>
          <?php endif; ?>
        </nav>

        <!-- User Auth State Actions -->
        <div class="nav-actions">
          <?php if ($isLoggedIn): ?>
            <a href="dashboard.php#profile" class="nav-user-pill" title="View your member profile">
              <span class="user-avatar-sm">
                <?php if ($headerAvatarUrl !== null): ?>
                  <img src="<?php echo e($headerAvatarUrl); ?>" alt="<?php echo $userFullName; ?>" class="avatar-img" data-header-avatar="photo">
                <?php else: ?>
                  <span data-header-avatar="initials"><?php echo $userInitial; ?></span>
                <?php endif; ?>
              </span>
              <span class="nav-user-name"><?php echo $userName; ?></span>
            </a>
            <a href="logout.php" class="btn btn-sm btn-danger" title="Securely log out of your session">Log Out</a>
          <?php else: ?>
            <a href="login.php" class="btn btn-sm btn-secondary <?php echo ($currentPage === 'login.php') ? 'active' : ''; ?>">Log In</a>
            <a href="register.php" class="btn btn-sm btn-primary <?php echo ($currentPage === 'register.php') ? 'active' : ''; ?>">Sign Up</a>
          <?php endif; ?>
        </div>
      </div>

    </div>
  </header>
