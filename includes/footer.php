<?php
/**
 * Site Footer Component
 * Strictly preserves the Limkokwing University assignment copyright bar.
 */
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/icons.php';

$footerLoggedIn = !empty($_SESSION['user_id']);
$footerIsAdmin  = $footerLoggedIn && (($_SESSION['role'] ?? '') === 'admin');
?>

  <!-- Site Footer -->
  <footer class="site-footer">
    <div class="container footer-top">
      <div class="footer-grid">

        <!-- Organization Brand Summary -->
        <div class="footer-brand">
          <div class="footer-logo-box">
            <img src="assets/images/django_girls_logo.jpg" alt="Django Girls" class="footer-logo-img">
          </div>
          <p class="footer-desc">
            Django Girls Sierra Leone is a community-driven non-profit initiative dedicated to introducing girls and young women in Sierra Leone to programming through accessible, friendly, and practical workshops.
          </p>
          <div class="footer-meta-row">
            <span style="color: var(--color-coral-pink);"><?php echo renderIcon('pin', '', 14); ?></span>
            <span>Freetown, Sierra Leone &bull; Women in Technology</span>
          </div>
        </div>

        <!-- Quick Links -->
        <div>
          <h4 class="footer-heading">Explore</h4>
          <ul class="footer-links">
            <li><a href="index.php">Home</a></li>
            <li><a href="index.php#about">About Django Girls</a></li>
            <li><a href="index.php#workshops">Upcoming Workshops</a></li>
            <li><a href="index.php#curriculum">Curriculum Overview</a></li>
          </ul>
        </div>

        <!-- Member & Admin Platform Links -->
        <div>
          <h4 class="footer-heading"><?php echo $footerLoggedIn ? 'Member Portal' : 'Get Started'; ?></h4>
          <ul class="footer-links">
            <?php if ($footerLoggedIn): ?>
              <li><a href="dashboard.php">Member Dashboard</a></li>
              <li><a href="dashboard.php#workshops">My Workshops &amp; History</a></li>
              <li><a href="dashboard.php#resources">Resource Library</a></li>
              <li><a href="dashboard.php#profile">My Profile &amp; Interests</a></li>
              <?php if ($footerIsAdmin): ?>
                <li><a href="admin_workshops.php">Admin: Manage Workshops</a></li>
              <?php endif; ?>
            <?php else: ?>
              <li><a href="register.php">Create Free Account</a></li>
              <li><a href="login.php">Member Portal Login</a></li>
              <li><a href="index.php#workshops">Browse Open Workshops</a></li>
            <?php endif; ?>
          </ul>
        </div>

      </div>
    </div>

    <!-- Strictly Required Assignment Copyright Bar -->
    <div class="footer-bottom">
      <div class="container footer-bottom-inner">
        <p class="assignment-copyright-text">
          <?php echo htmlspecialchars(COPYRIGHT_STRING, ENT_QUOTES, 'UTF-8'); ?>
        </p>
        <p class="assignment-subtext">
          Web Programming (DCOMP207) &bull; Limkokwing University of Creative Technology Sierra Leone
        </p>
      </div>
    </div>
  </footer>

  <!-- Main JavaScript File -->
  <script src="assets/js/main.js"></script>
</body>
</html>
