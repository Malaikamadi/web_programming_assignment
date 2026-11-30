<?php
/**
 * Homepage Section: About Django Girls Sierra Leone.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
<!-- ==========================================================================
     ABOUT DJANGO GIRLS SIERRA LEONE
     ========================================================================== -->
<section class="section section-bg-white" id="about">
  <div class="container">
    <div class="section-header">
      <span class="section-eyebrow">About The Organisation</span>
      <h2 class="section-title">Bridging Sierra Leone’s Digital Gender Gap</h2>
      <p class="section-subtitle">
        We believe women should not just be passive consumers of technology in Sierra Leone, but active creators, problem solvers, and software architects.
      </p>
    </div>

    <div class="card-grid-3">
      
      <div class="feature-card">
        <div class="feature-icon-wrapper">
          <?php echo renderIcon('code', '', 22); ?>
        </div>
        <h3 class="feature-title">Hands-On Web Development</h3>
        <p class="feature-desc">
          Participants build a real, functioning blog website from scratch using HTML, CSS, Python, and Django in a single day, taking code from idea to deployment.
        </p>
        <div class="feature-badge-list">
          <span class="pill-badge">Zero Experience Needed</span>
          <span class="pill-badge">Practical Labs</span>
        </div>
      </div>

      <div class="feature-card">
        <div class="feature-icon-wrapper">
          <?php echo renderIcon('users', '', 22); ?>
        </div>
        <h3 class="feature-title">Dedicated 1-on-1 Mentorship</h3>
        <p class="feature-desc">
          Every group of three attendees is paired with an experienced Sierra Leonean software engineer who guides them gently through every bug and syntax error.
        </p>
        <div class="feature-badge-list">
          <span class="pill-badge">Friendly Guidance</span>
          <span class="pill-badge">Safe Environment</span>
        </div>
      </div>

      <div class="feature-card">
        <div class="feature-icon-wrapper">
          <?php echo renderIcon('globe', '', 22); ?>
        </div>
        <h3 class="feature-title">Thriving Tech Community</h3>
        <p class="feature-desc">
          Graduates join an active network of alumni, continuing their journey through study groups, internships, open source contributions, and industry opportunities.
        </p>
        <div class="feature-badge-list">
          <span class="pill-badge">Lifelong Network</span>
          <span class="pill-badge">Career Pathways</span>
        </div>
      </div>

    </div>
  </div>
</section>
