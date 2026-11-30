<?php
/**
 * Homepage Section: Upcoming Workshops (Dynamic).
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
<!-- ==========================================================================
     UPCOMING WORKSHOPS (DYNAMIC FROM DATABASE)
     ========================================================================== -->
<section class="section section-bg-light" id="workshops">
  <div class="container">
    <div class="section-header">
      <span class="section-eyebrow">Interactive Cohorts</span>
      <h2 class="section-title">Upcoming Workshops in Sierra Leone</h2>
      <p class="section-subtitle">
        Explore our scheduled training sessions and register to secure your seat.
      </p>
    </div>

    <div class="card-grid-3">
      <?php if (!empty($workshops)): ?>
        <?php foreach ($workshops as $workshop): ?>
          <div class="workshop-card" data-workshop-id="<?php echo (int)$workshop['id']; ?>">
            <span class="workshop-status-pill">
              <span style="width: 7px; height: 7px; border-radius: 50%; background: #059669;"></span>
              <?php echo e($workshop['status']); ?>
            </span>
            <h3 class="workshop-title"><?php echo e($workshop['title']); ?></h3>
            <p style="font-size: 0.9rem; color: #64748b; margin-bottom: 16px; flex-grow: 1;">
              <?php echo e($workshop['description']); ?>
            </p>
            <div class="workshop-meta">
              <div class="meta-row">
                <span style="color: var(--color-primary);"><?php echo renderIcon('calendar', '', 15); ?></span>
                <strong><?php echo e(workshopDateLabel($workshop)); ?></strong>
              </div>
              <div class="meta-row">
                <span style="color: var(--color-primary);"><?php echo renderIcon('pin', '', 15); ?></span>
                <span><?php echo e($workshop['location']); ?></span>
              </div>
              <div class="meta-row">
                <span style="color: var(--color-primary);"><?php echo renderIcon('user-check', '', 15); ?></span>
                <span>Lead: <?php echo e($workshop['instructor']); ?></span>
              </div>
            </div>
            <div>
              <?php if ($signedInUser !== null): ?>
                <?php if (!empty($workshop['my_status'])): ?>
                  <div class="workshop-card-status-row">
                    <span class="status-pill status-<?php echo e($workshop['my_status']); ?>">
                      <?php echo e(participationLabel($workshop['my_status'])); ?>
                    </span>
                    <a href="dashboard.php#workshops" class="btn btn-secondary btn-sm">View in Dashboard</a>
                  </div>
                <?php else: ?>
                  <form action="workshop_register.php" method="POST">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="workshop_id" value="<?php echo (int)$workshop['id']; ?>">
                    <button type="submit" class="btn btn-primary btn-block btn-sm">
                      <span>Register for Workshop</span>
                      <?php echo renderIcon('arrow-right', '', 13); ?>
                    </button>
                  </form>
                <?php endif; ?>
              <?php else: ?>
                <a href="login.php" class="btn btn-outline-primary btn-block btn-sm">
                  <span>Log In to Register</span>
                  <?php echo renderIcon('arrow-right', '', 13); ?>
                </a>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-state" style="grid-column: 1 / -1;">
          <p>No open upcoming workshops are scheduled right now. Create a member account to access the learning resource library and be ready when the next cohort opens.</p>
          <?php if ($signedInUser !== null && isAdmin($signedInUser)): ?>
            <a href="admin_workshops.php" class="btn btn-primary btn-sm">Publish a Workshop</a>
          <?php elseif ($signedInUser !== null): ?>
            <a href="dashboard.php#resources" class="btn btn-primary btn-sm">Open Member Resource Library</a>
          <?php else: ?>
            <a href="register.php" class="btn btn-primary btn-sm">Create Free Account</a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>
