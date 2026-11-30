<?php
/**
 * Homepage Section: Call-to-Action Banner.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
<!-- ==========================================================================
     CALL TO ACTION BANNER
     ========================================================================== -->
<section class="section section-bg-light" style="padding: 40px 0;">
  <div class="container" style="background: linear-gradient(135deg, #241a35 0%, #16111f 100%); border-radius: var(--radius-xl); padding: 42px; color: #fff; text-align: center; border: 1px solid rgba(251, 113, 133, 0.2);">
    <h2 style="font-size: 2rem; font-weight: 800; margin-bottom: 10px;">Ready to Start Your Journey in Tech?</h2>
    <p style="font-size: 1rem; color: #cbd5e1; max-width: 580px; margin: 0 auto 24px;">
      Join hundreds of women across Freetown discovering their passion for software programming. All workshops are completely free.
    </p>
    <div style="display: flex; gap: 14px; justify-content: center; flex-wrap: wrap;">
      <a href="register.php" class="btn btn-primary btn-lg">
        <span>Create Free Account</span>
        <?php echo renderIcon('arrow-right', '', 16); ?>
      </a>
      <a href="login.php" class="btn btn-secondary btn-lg">Sign In to Dashboard</a>
    </div>
  </div>
</section>
