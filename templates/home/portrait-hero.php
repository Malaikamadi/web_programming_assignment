<?php
/**
 * Homepage Hero: 3D Curved Portrait Panorama.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
<!-- ==========================================================================
     HERO PORTRAIT PANORAMA: THE FUTURE OF TECH INCLUDES HER
     Portrait data: app/services/portraits.php. Motion: assets/js/portrait-gallery.js
     ========================================================================== -->
<section class="portrait-showcase" id="home" aria-labelledby="portraitShowcaseTitle">
  <div
    class="portrait-stage"
    data-portrait-gallery
    data-loop-seconds="90"
    data-hover-factor="0.2"
    data-direction="left"
    tabindex="0"
    role="region"
    aria-label="Portraits of women and girls in technology. Use the left and right arrow keys to move through them."
  >
    <ul class="portrait-track">
      <?php $portraitCenter = (count($portraits) - 1) / 2; ?>
      <?php foreach ($portraits as $index => $portrait): ?>
        <?php $isInitiallyVisible = abs($index - $portraitCenter) <= 3.5; ?>
        <li
          class="portrait-card"
          style="--k: <?php echo sprintf('%.1F', $index - $portraitCenter); ?>; --tone: <?php echo e($portrait['tone']); ?>; --focus: <?php echo e($portrait['focus']); ?>;"
          <?php echo $portrait['decorative'] ? 'aria-hidden="true"' : ''; ?>
        >
          <picture>
            <?php if ($portrait['avif'] !== null): ?>
              <source type="image/avif" srcset="<?php echo e($portrait['avif']); ?>" sizes="(max-width: 700px) 38vw, (max-width: 1100px) 26vw, 21vw">
            <?php endif; ?>
            <source type="image/webp" srcset="<?php echo e($portrait['webp']); ?>" sizes="(max-width: 700px) 38vw, (max-width: 1100px) 26vw, 21vw">
            <img
              src="<?php echo e($portrait['src']); ?>"
              width="640"
              height="800"
              alt="<?php echo $portrait['decorative'] ? '' : e($portrait['alt']); ?>"
              loading="eager"
              <?php echo $isInitiallyVisible ? 'fetchpriority="high"' : ''; ?>
              decoding="async"
              draggable="false"
            >
          </picture>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>

  <div class="portrait-copy">
    <p class="portrait-eyebrow">
      <span class="portrait-flag" aria-hidden="true"></span>
      <span>Empowering Women Through Technology</span>
    </p>
    <h1 class="portrait-title" id="portraitShowcaseTitle">The Future of Tech <em>Includes Her.</em></h1>
    <p class="portrait-description">
      We are building a community of confident, creative and empowered women who are shaping the future of technology in Sierra Leone. Together, we learn, build, innovate and create opportunities for the next generation.
    </p>
    <div class="portrait-cta">
      <?php if ($signedInUser !== null): ?>
        <a href="dashboard.php#community" class="btn btn-primary btn-lg">
          <span>Join Our Community</span>
          <?php echo renderIcon('arrow-right', '', 16); ?>
        </a>
      <?php else: ?>
        <a href="register.php" class="btn btn-primary btn-lg">
          <span>Join Our Community</span>
          <?php echo renderIcon('arrow-right', '', 16); ?>
        </a>
      <?php endif; ?>
      <a href="#workshops" class="btn btn-secondary btn-lg">Explore Our Workshops</a>
    </div>
    <div class="portrait-controls" data-gallery-controls>
      <button type="button" class="portrait-control" data-gallery-prev aria-label="Previous portrait">
        <svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
      </button>
      <button type="button" class="portrait-control" data-gallery-toggle aria-label="Pause portrait animation">
        <svg class="icon-pause" viewBox="0 0 24 24" aria-hidden="true"><line x1="9" y1="5" x2="9" y2="19"></line><line x1="15" y1="5" x2="15" y2="19"></line></svg>
        <svg class="icon-play" viewBox="0 0 24 24" aria-hidden="true"><polygon points="7 4 19 12 7 20 7 4"></polygon></svg>
        <span data-gallery-toggle-text aria-hidden="true">Pause</span>
      </button>
      <button type="button" class="portrait-control" data-gallery-next aria-label="Next portrait">
        <svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
      </button>
    </div>
    <?php if (portraitGalleryHasPlaceholders($portraits)): ?>
      <p class="portrait-note">Illustrative portraits. Photos of our community members will be added with their consent.</p>
    <?php endif; ?>
  </div>
</section>
<script src="assets/js/portrait-gallery.js" defer></script>
