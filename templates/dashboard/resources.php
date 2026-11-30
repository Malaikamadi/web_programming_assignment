<?php
/**
 * Dashboard Tab 3: Member Resource Library.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
    </div>

    <!-- =======================================================================
         TAB PANE 3: RESOURCE LIBRARY (MEMBER-ONLY, LIVE DB)
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-resources' ? 'active' : ''; ?>" id="tab-resources" role="tabpanel" aria-labelledby="btn-tab-resources" data-library-section="1">

      <div class="dash-card" style="margin-bottom: 24px;">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('book-open', '', 18); ?></span>
              <span>Member Resource Library</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Browse curated tutorials, guides, and reference materials published for Django Girls Sierra Leone members.
            </p>
          </div>
          <span class="pill-badge"><?php echo count($libraryResources); ?> shown</span>
        </div>

        <form action="dashboard.php#resources" method="GET" class="resource-filter-bar" id="resourceFilterForm">
          <div class="resource-filter-field">
            <label for="filter_interest" class="form-label">Filter by Interest</label>
            <select id="filter_interest" name="resource_interest" class="form-select">
              <option value="">All Learning Interests</option>
              <?php foreach ($allInterests as $interest): ?>
                <option value="<?php echo e($interest['slug']); ?>" <?php echo ($filterInterest === (string)$interest['slug']) ? 'selected' : ''; ?>>
                  <?php echo e($interest['name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="resource-filter-field">
            <label for="filter_category" class="form-label">Filter by Category</label>
            <select id="filter_category" name="resource_category" class="form-select">
              <option value="">All Categories</option>
              <?php foreach (RESOURCE_CATEGORIES as $catKey => $catLabel): ?>
                <option value="<?php echo e($catKey); ?>" <?php echo ($filterCategory === $catKey) ? 'selected' : ''; ?>>
                  <?php echo e($catLabel); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="resource-filter-actions">
            <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
            <?php if ($hasResourceFilter): ?>
              <a href="dashboard.php#resources" class="btn btn-secondary btn-sm">Clear Filters</a>
            <?php endif; ?>
          </div>
        </form>
      </div>

      <?php if (empty($libraryResources)): ?>
        <div class="dash-card">
          <div class="empty-state">
            <?php if ($hasResourceFilter): ?>
              <p>No published resources match your selected filters.</p>
              <a href="dashboard.php#resources" class="btn btn-primary btn-sm">Show All Published Resources</a>
            <?php else: ?>
              <p>No learning resources have been published yet.</p>
              <?php if ($isMemberAdmin): ?>
                <a href="admin_resources.php" class="btn btn-primary btn-sm">Add First Resource</a>
              <?php else: ?>
                <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-profile')">Update Learning Interests</button>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      <?php else: ?>
        <div class="resource-grid">
          <?php foreach ($libraryResources as $res): ?>
            <div class="resource-card" data-library-resource="<?php echo (int)$res['id']; ?>">
              <div style="font-size: 0.75rem; font-weight: 800; color: var(--color-primary); text-transform: uppercase; margin-bottom: 6px;">
                <?php echo e(resourceCategoryLabel((string)$res['category'])); ?>
              </div>
              <h3 style="font-size: 1.08rem; font-weight: 700; color: var(--color-gray-900); margin-bottom: 8px;">
                <?php echo e($res['title']); ?>
              </h3>
              <p style="font-size: 0.86rem; color: var(--color-gray-600); margin-bottom: 14px; flex-grow: 1;">
                <?php echo e($res['description']); ?>
              </p>
              <?php if (!empty($res['interests'])): ?>
                <div class="interest-pill-list" style="margin-bottom: 16px;">
                  <?php foreach ($res['interests'] as $tag): ?>
                    <span class="interest-pill interest-pill-sm" data-tag-slug="<?php echo e($tag['slug']); ?>">
                      <?php echo e($tag['name']); ?>
                    </span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if (isSafeHttpUrl((string)$res['url'])): ?>
                <a href="<?php echo e($res['url']); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm">
                  <span>Open Resource</span>
                  <?php echo renderIcon('arrow-up-right', '', 14); ?>
                </a>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

