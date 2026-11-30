<?php
/**
 * Homepage Section: Bootcamp Curriculum Breakdown.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
<!-- ==========================================================================
     CURRICULUM BREAKDOWN
     ========================================================================== -->
<section class="section section-bg-white" id="curriculum">
  <div class="container">
    <div class="section-header">
      <span class="section-eyebrow">Structured Pathway</span>
      <h2 class="section-title">What You Will Learn (Weeks 1 to 4)</h2>
      <p class="section-subtitle">
        Aligned with Web Programming fundamentals, moving from core markup to full database-driven server-side applications.
      </p>
    </div>

    <div class="card-grid-3">
      <div class="feature-card">
        <div style="font-size: 0.76rem; font-weight: 800; color: var(--color-primary); text-transform: uppercase; margin-bottom: 6px;">Module 01</div>
        <h3 class="feature-title">Web Anatomy & HTML5/CSS3</h3>
        <p class="feature-desc">
          How the Internet works, client-server architecture, semantic HTML5 structure, responsive layout with CSS Grid and Flexbox, and user accessibility.
        </p>
      </div>

      <div class="feature-card">
        <div style="font-size: 0.76rem; font-weight: 800; color: var(--color-primary); text-transform: uppercase; margin-bottom: 6px;">Module 02</div>
        <h3 class="feature-title">PHP & Python Fundamentals</h3>
        <p class="feature-desc">
          Variables, control flow, functions, loops, arrays, and form processing via HTTP GET and POST methods with strict input sanitization.
        </p>
      </div>

      <div class="feature-card">
        <div style="font-size: 0.76rem; font-weight: 800; color: var(--color-primary); text-transform: uppercase; margin-bottom: 6px;">Module 03</div>
        <h3 class="feature-title">Authentication & Security</h3>
        <p class="feature-desc">
          Secure user registration, password hashing using modern bcrypt algorithms (`password_hash`), session management, and CSRF/SQLi prevention.
        </p>
      </div>
    </div>
  </div>
</section>
