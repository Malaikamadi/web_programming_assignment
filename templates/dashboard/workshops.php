<?php
/**
 * Dashboard Tab 2: Workshops & Participation History.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
    </div>

    <!-- =======================================================================
         TAB PANE 2: WORKSHOPS (HISTORY & BROWSE)
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-workshops' ? 'active' : ''; ?>" id="tab-workshops" role="tabpanel" aria-labelledby="btn-tab-workshops">

      <div class="dash-card" style="margin-bottom: 24px;">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('check-circle', '', 18); ?></span>
              <span>My Registration &amp; Attendance History</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Total registered: <strong><?php echo $participation['total']; ?></strong> &bull;
              Attended: <strong><?php echo $participation['attended']; ?></strong> &bull;
              Absent: <strong><?php echo $participation['absent']; ?></strong>
            </p>
          </div>
          <span class="pill-badge"><?php echo $participation['attended']; ?> attended</span>
        </div>

        <?php if (empty($myRegistrations)): ?>
          <div class="empty-state">
            <p>You have no workshop registrations yet. Choose an open session below to register.</p>
            <a href="#open-workshops-catalogue" class="btn btn-secondary btn-sm">View Open Workshops Below</a>
          </div>
        <?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Workshop</th>
                  <th>Date</th>
                  <th>Instructor</th>
                  <th>Registered On</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($myRegistrations as $reg): ?>
                  <?php $regWorkshopStatus = (string)($reg['workshop_status'] ?? ''); ?>
                  <tr data-member-registration="<?php echo (int)$reg['workshop_id']; ?>" data-status="<?php echo e($reg['status']); ?>" data-workshop-status="<?php echo e($regWorkshopStatus); ?>">
                    <td>
                      <strong><?php echo e($reg['title']); ?></strong>
                      <div class="cell-sub"><?php echo e($reg['location']); ?></div>
                    </td>
                    <td><?php echo e(workshopDateLabel($reg)); ?></td>
                    <td><?php echo e($reg['instructor']); ?></td>
                    <td>
                      <?php echo e(date('M j, Y', strtotime((string)$reg['registered_at']))); ?>
                      <?php if (!empty($reg['status_updated_at'])): ?>
                        <div class="cell-sub">Updated <?php echo e(date('M j, Y', strtotime((string)$reg['status_updated_at']))); ?></div>
                      <?php endif; ?>
                    </td>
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

      <div class="dash-card" id="open-workshops-catalogue">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('calendar', '', 18); ?></span>
              <span>Upcoming Open Workshops</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Register directly with one click. Duplicate registrations are automatically prevented.
            </p>
          </div>
          <span class="pill-badge"><?php echo count($openWorkshops); ?> open</span>
        </div>

        <?php if (empty($openWorkshops)): ?>
          <div class="empty-state">
            <p>No open upcoming workshops are scheduled at the moment.</p>
            <?php if ($isMemberAdmin): ?>
              <a href="admin_workshops.php" class="btn btn-primary btn-sm">Publish a Workshop</a>
            <?php else: ?>
              <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-resources')">Browse Resource Library</button>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="card-grid-3">
            <?php foreach ($openWorkshops as $workshop): ?>
              <div class="workshop-card" data-open-workshop="<?php echo (int)$workshop['id']; ?>">
                <span class="workshop-status-pill">
                  <span style="width: 7px; height: 7px; border-radius: 50%; background: var(--color-sl-green);" aria-hidden="true"></span>
                  <?php echo e($workshop['status']); ?>
                </span>
                <h3 class="workshop-title"><?php echo e($workshop['title']); ?></h3>
                <p style="font-size: 0.88rem; color: var(--color-gray-600); margin-bottom: 14px; flex-grow: 1;">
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
                  <?php if (!empty($workshop['my_status'])): ?>
                    <span class="status-pill status-<?php echo e($workshop['my_status']); ?>">
                      <?php echo e(participationLabel($workshop['my_status'])); ?>
                    </span>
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
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

