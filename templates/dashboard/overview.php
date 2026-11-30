<?php
/**
 * Dashboard Tab 1: Member Overview.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
    <?php require TEMPLATES_DIR . '/layout/flash.php'; ?>

    <!-- =======================================================================
         TAB PANE 1: OVERVIEW
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-overview' ? 'active' : ''; ?>" id="tab-overview" role="tabpanel" aria-labelledby="btn-tab-overview">

      <div class="overview-welcome-card">
        <div>
          <span class="sl-badge" style="margin-bottom: 8px; display: inline-block;">Freetown Chapter</span>
          <h2 style="font-size: 1.55rem; font-weight: 800; color: var(--color-gray-900); margin-bottom: 6px;">
            Welcome back, <span class="text-gradient"><?php echo $fullName; ?></span>
          </h2>
          <p style="font-size: 0.92rem; color: var(--color-gray-600); max-width: 600px;">
            <?php if ($nextRegistered !== null): ?>
              Your next registered workshop is <strong><?php echo e($nextRegistered['title']); ?></strong> on <?php echo e(workshopDateLabel($nextRegistered)); ?>.
            <?php elseif ($participation['total'] > 0): ?>
              You have registered for <?php echo $participation['total']; ?> workshop<?php echo $participation['total'] === 1 ? '' : 's'; ?> and attended <?php echo $participation['attended']; ?>.
            <?php else: ?>
              Browse upcoming workshops to reserve a seat, or update your learning interests to tailor resource recommendations.
            <?php endif; ?>
          </p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
          <button type="button" class="btn btn-primary btn-sm" onclick="switchDashboardTab('tab-workshops')">
            <span>Browse Workshops</span>
            <?php echo renderIcon('arrow-right', '', 14); ?>
          </button>
          <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-resources')">
            <span>Resource Library</span>
          </button>
        </div>
      </div>

      <!-- 4 Live Database Metric Cards -->
      <div class="overview-stats-grid">
        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">WORKSHOPS ATTENDED</span>
            <div class="stat-widget-icon"><?php echo renderIcon('check-circle', '', 18); ?></div>
          </div>
          <div class="stat-widget-value" style="color: var(--color-sl-green);" data-member-stat="attended"><?php echo $participation['attended']; ?></div>
          <span class="cell-sub" style="margin-top: 4px;">
            <?php if ($participation['total'] > 0): ?>
              of <?php echo $participation['total']; ?> registered (<?php echo $participation['registered']; ?> pending, <?php echo $participation['absent']; ?> absent)
            <?php else: ?>
              No registrations yet
            <?php endif; ?>
          </span>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">NEXT REGISTERED</span>
            <div class="stat-widget-icon"><?php echo renderIcon('calendar', '', 18); ?></div>
          </div>
          <?php if ($nextRegistered !== null): ?>
            <div class="stat-widget-value" style="font-size: 0.98rem;" data-member-stat="next-workshop">
              <?php echo e($nextRegistered['title']); ?>
            </div>
            <span class="cell-sub" style="color: var(--color-sl-green); font-weight: 700; margin-top: 4px;">
              <?php echo e(participationLabel($nextRegistered['status'])); ?>
            </span>
          <?php else: ?>
            <div class="stat-widget-value" style="font-size: 1rem; color: var(--color-gray-600);" data-member-stat="next-workshop">None yet</div>
            <span class="cell-sub" style="margin-top: 4px;">Register in Workshops</span>
          <?php endif; ?>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">OPEN WORKSHOPS</span>
            <div class="stat-widget-icon"><?php echo renderIcon('rocket', '', 18); ?></div>
          </div>
          <div class="stat-widget-value"><?php echo count($openWorkshops); ?></div>
          <span class="cell-sub" style="margin-top: 4px;">Accepting registrations</span>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">RESOURCE LIBRARY</span>
            <div class="stat-widget-icon"><?php echo renderIcon('book-open', '', 18); ?></div>
          </div>
          <div class="stat-widget-value"><?php echo $publishedResourceCount; ?></div>
          <span class="cell-sub" style="margin-top: 4px;">
            <?php echo count($memberInterests) > 0 ? count($memberInterests) . ' saved interest' . (count($memberInterests) === 1 ? '' : 's') : 'Set interests in Profile'; ?>
          </span>
        </div>
      </div>

      <!-- Training Progress & Workshop Participation -->
      <div class="dash-card" style="margin-bottom: 24px;">
        <div class="dash-card-header">
          <div>
            <h3 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('award', '', 18); ?></span>
              <span>Training Progress &amp; Participation</span>
            </h3>
            <p class="cell-sub" style="margin-top: 4px;">
              Workshop attendance and self-paced bootcamp curriculum progress are tracked separately from live database records.
            </p>
          </div>
          <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="switchDashboardTab('tab-track')">
              <span>Curriculum Modules</span>
            </button>
            <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-workshops')">
              <span>Full Workshop History</span>
            </button>
          </div>
        </div>

        <div class="progress-measures-grid">
          <div class="progress-summary-bar" data-progress-measure="curriculum">
            <div class="progress-summary-header">
              <span>
                <strong>Curriculum progress:</strong>
                <span data-curriculum-count="overview"><?php echo $curriculumProgress['completed']; ?> of <?php echo $curriculumProgress['total']; ?></span>
                module<?php echo $curriculumProgress['total'] === 1 ? '' : 's'; ?> completed
              </span>
              <strong data-curriculum-percent="overview">
                <?php echo $curriculumProgress['has_modules'] ? $curriculumProgress['percent'] . '%' : 'No modules available'; ?>
              </strong>
            </div>
            <div class="progress-track-bar" role="progressbar" aria-valuenow="<?php echo $curriculumProgress['percent']; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Curriculum module progress">
              <div class="progress-track-fill progress-track-fill-curriculum" style="width: <?php echo $curriculumProgress['percent']; ?>%;"></div>
            </div>
          </div>

          <div class="progress-summary-bar" data-progress-measure="workshop">
            <div class="progress-summary-header">
              <span>
                <strong>Workshop attendance:</strong>
                <span data-workshop-attendance-count="overview"><?php echo $participation['attended']; ?> attended out of <?php echo $participation['total']; ?> registered</span>
              </span>
              <strong data-workshop-attendance-percent="overview">
                <?php echo $participation['total'] > 0 ? $attendancePercent . '%' : 'No registrations yet'; ?>
              </strong>
            </div>
            <div class="progress-track-bar" role="progressbar" aria-valuenow="<?php echo $attendancePercent; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Workshop attendance progress">
              <div class="progress-track-fill" style="width: <?php echo $attendancePercent; ?>%;"></div>
            </div>
          </div>
        </div>

        <?php if (empty($myRegistrations)): ?>
          <div class="empty-state">
            <p>You have not registered for any workshops yet. Reserve a seat in an upcoming session to start tracking your participation.</p>
            <button type="button" class="btn btn-primary btn-sm" onclick="switchDashboardTab('tab-workshops')">Browse Open Workshops</button>
          </div>
        <?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Workshop</th>
                  <th>Date</th>
                  <th>Location</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach (array_slice($myRegistrations, 0, 5) as $reg): ?>
                  <?php $regWorkshopStatus = (string)($reg['workshop_status'] ?? ''); ?>
                  <tr data-overview-registration="<?php echo (int)$reg['workshop_id']; ?>" data-status="<?php echo e($reg['status']); ?>" data-workshop-status="<?php echo e($regWorkshopStatus); ?>">
                    <td><strong><?php echo e($reg['title']); ?></strong></td>
                    <td><?php echo e(workshopDateLabel($reg)); ?></td>
                    <td><?php echo e($reg['location']); ?></td>
                    <td>
                      <div class="admin-row-actions">
                        <span class="status-pill status-<?php echo e($reg['status']); ?>">
                          <?php echo e(participationLabel($reg['status'])); ?>
                        </span>
                        <?php if ($regWorkshopStatus === WORKSHOP_STATUS_CANCELLED): ?>
                          <span class="status-pill status-absent">Workshop Cancelled</span>
                        <?php elseif ($regWorkshopStatus === WORKSHOP_STATUS_CLOSED): ?>
                          <span class="status-pill status-closed">Registration Closed</span>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- Next Registered Workshop OR Upcoming Open Workshops -->
      <div class="dash-card" style="margin-bottom: 24px;">
        <div class="dash-card-header">
          <h3 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('calendar', '', 18); ?></span>
            <span><?php echo $nextRegistered !== null ? 'Next Upcoming Registered Workshop' : 'Upcoming Open Workshops'; ?></span>
          </h3>
          <?php if ($nextRegistered !== null): ?>
            <div class="admin-row-actions">
              <span class="status-pill status-<?php echo e($nextRegistered['status']); ?>">
                <?php echo e(participationLabel($nextRegistered['status'])); ?>
              </span>
              <?php if (($nextRegistered['workshop_status'] ?? '') === WORKSHOP_STATUS_CLOSED): ?>
                <span class="status-pill status-closed">Registration Closed</span>
              <?php endif; ?>
            </div>
          <?php elseif (!empty($openWorkshops)): ?>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="switchDashboardTab('tab-workshops')">See All Open</button>
          <?php endif; ?>
        </div>

        <?php if ($nextRegistered !== null): ?>
          <div class="workshop-next-card">
            <div>
              <h4 style="font-size: 1.05rem; font-weight: 700; color: var(--color-gray-900); margin-bottom: 4px;">
                <?php echo e($nextRegistered['title']); ?>
              </h4>
              <div class="workshop-next-meta">
                <div><?php echo renderIcon('calendar', '', 14); ?> <strong>Date:</strong> <?php echo e(workshopDateLabel($nextRegistered)); ?></div>
                <div><?php echo renderIcon('pin', '', 14); ?> <strong>Venue:</strong> <?php echo e($nextRegistered['location']); ?></div>
                <div><?php echo renderIcon('user-check', '', 14); ?> <strong>Lead Instructor:</strong> <?php echo e($nextRegistered['instructor']); ?></div>
              </div>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-workshops')">Manage Workshops</button>
          </div>
        <?php elseif (!empty($openWorkshops)): ?>
          <div class="card-grid-3">
            <?php foreach (array_slice($openWorkshops, 0, 3) as $workshop): ?>
              <div class="workshop-card" data-workshop-id="<?php echo (int)$workshop['id']; ?>">
                <span class="workshop-status-pill">
                  <span style="width: 7px; height: 7px; border-radius: 50%; background: var(--color-sl-green);" aria-hidden="true"></span>
                  <?php echo e($workshop['status']); ?>
                </span>
                <h4 class="workshop-title"><?php echo e($workshop['title']); ?></h4>
                <div class="workshop-meta">
                  <div class="meta-row">
                    <span style="color: var(--color-primary);"><?php echo renderIcon('calendar', '', 15); ?></span>
                    <strong><?php echo e(workshopDateLabel($workshop)); ?></strong>
                  </div>
                  <div class="meta-row">
                    <span style="color: var(--color-primary);"><?php echo renderIcon('pin', '', 15); ?></span>
                    <span><?php echo e($workshop['location']); ?></span>
                  </div>
                </div>
                <div>
                  <?php if (!empty($workshop['my_status'])): ?>
                    <span class="status-pill status-<?php echo e($workshop['my_status']); ?>">
                      <?php echo e(participationLabel($workshop['my_status'])); ?>
                    </span>
                  <?php else: ?>
                    <form action="workshop_register.php" method="POST">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="workshop_id" value="<?php echo (int)$workshop['id']; ?>">
                      <button type="submit" class="btn btn-primary btn-block btn-sm">Register for Workshop</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="empty-state">
            <p>There are no open upcoming workshops scheduled right now. Meanwhile, explore our curated learning tutorials.</p>
            <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-resources')">Explore Resource Library</button>
          </div>
        <?php endif; ?>
      </div>

      <!-- Recommended for You -->
      <div class="dash-card" data-recommended-section="1" data-recommended-mode="<?php echo e($recommended['mode']); ?>">
        <div class="dash-card-header">
          <div>
            <h3 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('sparkle', '', 18); ?></span>
              <span>Recommended for You</span>
            </h3>
            <p class="cell-sub" style="margin-top: 4px;">
              <?php if ($recommended['mode'] === 'matched'): ?>
                Tailored to your saved learning interests in My Profile.
              <?php else: ?>
                Recently published tutorials &amp; guides. Select learning interests in <strong>My Profile</strong> to personalise these picks.
              <?php endif; ?>
            </p>
          </div>
          <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <?php if ($recommended['mode'] !== 'matched'): ?>
              <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-profile')">Choose Interests</button>
            <?php endif; ?>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="switchDashboardTab('tab-resources')">Browse Library</button>
          </div>
        </div>

        <?php if (empty($recommended['items'])): ?>
          <div class="empty-state">
            <p>No published learning resources are available yet. Set your learning interests now so recommendations appear as soon as guides are published.</p>
            <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-profile')">Set Learning Interests</button>
          </div>
        <?php else: ?>
          <div class="resource-grid">
            <?php foreach ($recommended['items'] as $res): ?>
              <div class="resource-card" data-recommended-resource="<?php echo (int)$res['id']; ?>">
                <div style="font-size: 0.75rem; font-weight: 800; color: var(--color-primary); text-transform: uppercase; margin-bottom: 6px;">
                  <?php echo e(resourceCategoryLabel((string)$res['category'])); ?>
                </div>
                <h4 style="font-size: 1.05rem; font-weight: 700; color: var(--color-gray-900); margin-bottom: 8px;">
                  <?php echo e($res['title']); ?>
                </h4>
                <p style="font-size: 0.86rem; color: var(--color-gray-600); margin-bottom: 12px; flex-grow: 1;">
                  <?php echo e($res['description']); ?>
                </p>
                <?php if (!empty($res['interests'])): ?>
                  <div class="interest-pill-list" style="margin-bottom: 14px;">
                    <?php foreach ($res['interests'] as $tag): ?>
                      <span class="interest-pill interest-pill-sm"><?php echo e($tag['name']); ?></span>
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
      </div>

