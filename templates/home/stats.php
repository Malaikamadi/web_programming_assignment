<?php
/**
 * Homepage Section: Live Platform Statistics.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
<!-- ==========================================================================
     LIVE PLATFORM STATS BAR
     ========================================================================== -->
<section class="stats-section" aria-label="Platform statistics">
  <div class="container">
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-value"><?php echo $platformStats['members']; ?></div>
        <div class="stat-label">Registered Members</div>
      </div>
      <div class="stat-card">
        <div class="stat-value"><?php echo $platformStats['open']; ?></div>
        <div class="stat-label">Open Workshops</div>
      </div>
      <div class="stat-card">
        <div class="stat-value"><?php echo $platformStats['resources']; ?></div>
        <div class="stat-label">Curated Resources</div>
      </div>
      <div class="stat-card">
        <div class="stat-value">100%</div>
        <div class="stat-label">Free &amp; Beginner-Friendly</div>
      </div>
    </div>
  </div>
</section>
