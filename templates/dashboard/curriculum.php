<?php
/**
 * Dashboard Tab 5: Trackable Bootcamp Curriculum.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>

    </div>

    <!-- =======================================================================
         TAB PANE 5: BOOTCAMP CURRICULUM (TRACKABLE PER-MEMBER PROGRESS)
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-track' ? 'active' : ''; ?>" id="tab-track" role="tabpanel" aria-labelledby="btn-tab-track" data-curriculum-section="1">

      <div class="dash-card">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('rocket', '', 18); ?></span>
              <span>Bootcamp Curriculum &amp; Progress</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Track your progress across the Django Girls Sierra Leone learning pathway. Preferred track: <strong><?php echo $track; ?></strong>.
            </p>
          </div>
          <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <span class="pill-badge" data-curriculum-badge="track"><?php echo $curriculumProgress['completed']; ?> / <?php echo $curriculumProgress['total']; ?> completed</span>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="switchDashboardTab('tab-resources')">Open Resource Library</button>
          </div>
        </div>

        <div class="progress-summary-bar" data-curriculum-progress="track">
          <div class="progress-summary-header">
            <span>
              <strong>Curriculum progress:</strong>
              <span data-curriculum-count="track"><?php echo $curriculumProgress['completed']; ?> of <?php echo $curriculumProgress['total']; ?></span>
              module<?php echo $curriculumProgress['total'] === 1 ? '' : 's'; ?> completed
            </span>
            <strong data-curriculum-percent="track">
              <?php echo $curriculumProgress['has_modules'] ? $curriculumProgress['percent'] . '%' : 'No modules available'; ?>
            </strong>
          </div>
          <div class="progress-track-bar" role="progressbar" aria-valuenow="<?php echo $curriculumProgress['percent']; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Bootcamp curriculum completion">
            <div class="progress-track-fill progress-track-fill-curriculum" style="width: <?php echo $curriculumProgress['percent']; ?>%;"></div>
          </div>
        </div>

        <?php if (empty($curriculumModules)): ?>
          <div class="empty-state" data-curriculum-empty="1">
            <p>No curriculum modules are available yet. Explore curated tutorials and guides in the Resource Library in the meantime.</p>
            <button type="button" class="btn btn-primary btn-sm" onclick="switchDashboardTab('tab-resources')">Browse Resource Library</button>
          </div>
        <?php else: ?>
          <div class="curriculum-module-list">
            <?php foreach ($curriculumModules as $mod): ?>
              <?php
                $modId = (int)$mod['id'];
                $isModCompleted = !empty($mod['is_completed']);
              ?>
              <article
                class="curriculum-module-card <?php echo $isModCompleted ? 'is-completed' : ''; ?>"
                data-curriculum-module="<?php echo $modId; ?>"
                data-module-slug="<?php echo e($mod['slug']); ?>"
                data-module-completed="<?php echo $isModCompleted ? '1' : '0'; ?>"
              >
                <div class="curriculum-module-body">
                  <div class="curriculum-module-top">
                    <h3 class="curriculum-module-title"><?php echo e($mod['title']); ?></h3>
                    <div class="curriculum-module-badges">
                      <span class="pill-badge"><?php echo e($mod['stage_label']); ?></span>
                      <?php if ($isModCompleted): ?>
                        <span class="status-pill status-open">
                          <?php echo renderIcon('check', '', 12); ?>
                          <span>Completed</span>
                        </span>
                      <?php else: ?>
                        <span class="status-pill status-closed">Incomplete</span>
                      <?php endif; ?>
                    </div>
                  </div>
                  <p class="curriculum-module-desc"><?php echo e($mod['description']); ?></p>
                  <?php if ($isModCompleted && !empty($mod['completed_at'])): ?>
                    <div class="cell-sub" style="margin-top: 8px;">
                      Completed on <?php echo e(date('M j, Y', strtotime((string)$mod['completed_at']))); ?>
                    </div>
                  <?php endif; ?>
                </div>

                <div class="curriculum-module-action">
                  <form action="curriculum_progress.php" method="POST">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="module_id" value="<?php echo $modId; ?>">
                    <input type="hidden" name="return_tab" value="track">
                    <?php if ($isModCompleted): ?>
                      <input type="hidden" name="progress_action" value="incomplete">
                      <button
                        type="submit"
                        class="btn btn-secondary btn-sm"
                        aria-label="Mark <?php echo e($mod['title']); ?> incomplete"
                      >
                        Mark incomplete
                      </button>
                    <?php else: ?>
                      <input type="hidden" name="progress_action" value="complete">
                      <button
                        type="submit"
                        class="btn btn-primary btn-sm"
                        aria-label="Mark <?php echo e($mod['title']); ?> complete"
                      >
                        Mark complete
                      </button>
                    <?php endif; ?>
                  </form>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

