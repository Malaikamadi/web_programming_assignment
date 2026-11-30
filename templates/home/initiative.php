<?php
/**
 * Homepage Section: Initiative Overview & Interactive Code Showcase.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
<!-- ==========================================================================
     INITIATIVE & INTERACTIVE CODE SHOWCASE
     ========================================================================== -->
<section class="hero-section" id="<?php echo $hasPortraitHero ? 'initiative' : 'home'; ?>">
  <div class="container hero-grid">
    
    <!-- Initiative Text Content -->
    <div class="hero-content">
      <div class="hero-badge">
        <?php echo renderIcon('sparkle', '', 14); ?>
        <span>Sierra Leone Women in Tech Initiative</span>
      </div>
      
      <?php if ($hasPortraitHero): ?>
        <h2 class="hero-title">
          Igniting the Future of Tech for Women in <span class="text-gradient">Sierra Leone</span>
        </h2>
      <?php else: ?>
        <h1 class="hero-title">
          Igniting the Future of Tech for Women in <span class="text-gradient">Sierra Leone</span>
        </h1>
      <?php endif; ?>
      
      <p class="hero-description">
        Django Girls Freetown is a non-profit volunteer initiative organizing free, hands-on programming bootcamps. We empower young Sierra Leonean women with practical coding skills, dedicated mentorship, and the confidence to innovate in our digital economy.
      </p>

      <div class="hero-cta-group">
        <?php if ($isLoggedIn): ?>
          <a href="dashboard.php" class="btn btn-primary btn-lg">
            <span>Go to Your Dashboard</span>
            <?php echo renderIcon('arrow-right', '', 16); ?>
          </a>
        <?php else: ?>
          <a href="register.php" class="btn btn-primary btn-lg">
            <span>Join the Workshop (Sign Up)</span>
            <?php echo renderIcon('arrow-right', '', 16); ?>
          </a>
          <a href="login.php" class="btn btn-secondary btn-lg">Member Login</a>
        <?php endif; ?>
      </div>

      <div class="hero-trust-row">
        <div class="trust-item">
          <span class="trust-icon-box"><?php echo renderIcon('check', '', 11); ?></span>
          <span>100% Free Workshops</span>
        </div>
        <div class="trust-item">
          <span class="trust-icon-box"><?php echo renderIcon('check', '', 11); ?></span>
          <span>Hands-On Coding</span>
        </div>
        <div class="trust-item">
          <span class="trust-icon-box"><?php echo renderIcon('check', '', 11); ?></span>
          <span>Beginners Welcome</span>
        </div>
      </div>
    </div>

    <!-- Interactive Code Visual Showcase -->
    <div class="hero-card-showcase">
      <div class="hero-visual-card">
        <div class="visual-top-bar">
          <div class="code-dots">
            <span></span><span></span><span></span>
          </div>
          <span class="tech-tag">python3 manage.py runserver</span>
        </div>

        <div class="hero-code-block">
          <span class="code-comment"># Welcome to Django Girls Sierra Leone</span><br>
          <span class="code-keyword">from</span> djangogirls.freetown <span class="code-keyword">import</span> EmpowerWomen<br><br>
          <span class="code-keyword">class</span> <span class="code-func">SierraLeoneanDeveloper</span>:<br>
          &nbsp;&nbsp;<span class="code-keyword">def</span> <span class="code-func">__init__</span>(self, name):<br>
          &nbsp;&nbsp;&nbsp;&nbsp;self.name = name<br>
          &nbsp;&nbsp;&nbsp;&nbsp;self.skills = [<span class="code-string">"HTML5"</span>, <span class="code-string">"CSS3"</span>, <span class="code-string">"Python"</span>, <span class="code-string">"Django"</span>]<br>
          &nbsp;&nbsp;&nbsp;&nbsp;self.ready_to_build = <span class="code-keyword">True</span><br><br>
          <span class="code-comment"># Build your first web application in 1 day!</span><br>
          future_coder = <span class="code-func">SierraLeoneanDeveloper</span>(<span class="code-string">"You"</span>)<br>
          <span class="code-func">print</span>(<span class="code-string">f"Building the future: {future_coder.skills}"</span>)
        </div>

        <div class="visual-footer-stats">
          <div class="visual-stat-box">
            <div class="visual-stat-number"><?php echo $platformStats['open']; ?></div>
            <div class="visual-stat-label">Open Workshops</div>
          </div>
          <div class="visual-stat-box">
            <div class="visual-stat-number">100%</div>
            <div class="visual-stat-label">Free &amp; Inclusive</div>
          </div>
        </div>
      </div>
    </div>

  </div>
</section>
