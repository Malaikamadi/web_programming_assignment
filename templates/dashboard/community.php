<?php
/**
 * Dashboard Tab 6: Community Discussions & Mentorship.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
    </div>

    <!-- =======================================================================
         TAB PANE 6: COMMUNITY DISCUSSIONS & MENTORSHIP (LIVE DB)
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-community' ? 'active' : ''; ?>" id="tab-community" role="tabpanel" aria-labelledby="btn-tab-community">

      <!-- 1. DISCUSSION FORUM -->
      <div class="dash-card" style="margin-bottom: 24px;" data-forum-section="1">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('users', '', 18); ?></span>
              <span>Community Discussions</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Ask coding questions, share workshop tips, and reply to fellow Django Girls Sierra Leone members.
            </p>
          </div>
          <span class="pill-badge" data-forum-count="<?php echo $visibleThreadCount; ?>"><?php echo $visibleThreadCount; ?> <?php echo $visibleThreadCount === 1 ? 'thread' : 'threads'; ?></span>
        </div>

        <div class="community-split-grid">
          <!-- Start a Discussion Form -->
          <div class="community-subpanel">
            <h3 style="font-size: 1rem; font-weight: 800; color: var(--color-gray-900); margin-bottom: 12px;">
              Start a Discussion
            </h3>

            <?php if (!empty($threadErrors)): ?>
              <div class="alert alert-error" role="alert" data-thread-errors="1">
                <div>
                  <strong>Please fix the following:</strong>
                  <ul>
                    <?php foreach ($threadErrors as $err): ?>
                      <li><?php echo e($err); ?></li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              </div>
            <?php endif; ?>

            <form action="community_action.php" method="POST" id="newThreadForm">
              <?php echo csrfField(); ?>
              <input type="hidden" name="community_action" value="create_thread">

              <div class="form-group">
                <label for="thread_title" class="form-label">Topic Title <span class="required">*</span></label>
                <input
                  type="text"
                  id="thread_title"
                  name="title"
                  class="form-input"
                  minlength="<?php echo FORUM_TITLE_MIN; ?>"
                  maxlength="<?php echo FORUM_TITLE_MAX; ?>"
                  placeholder="e.g. Installing Python virtual environments on Windows"
                  required
                  value="<?php echo e(is_array($threadOld) ? ($threadOld['title'] ?? '') : ''); ?>"
                >
              </div>

              <div class="form-group">
                <label for="thread_body" class="form-label">Message <span class="required">*</span></label>
                <textarea
                  id="thread_body"
                  name="body"
                  class="form-input"
                  rows="4"
                  minlength="<?php echo FORUM_BODY_MIN; ?>"
                  maxlength="<?php echo FORUM_BODY_MAX; ?>"
                  placeholder="Describe your question or topic in plain text..."
                  required
                ><?php echo e(is_array($threadOld) ? ($threadOld['body'] ?? '') : ''); ?></textarea>
                <span class="form-helper">Plain text only (<?php echo FORUM_BODY_MIN; ?>–<?php echo FORUM_BODY_MAX; ?> characters).</span>
              </div>

              <button type="submit" class="btn btn-primary btn-block btn-sm">Post Discussion Thread</button>
            </form>
          </div>

          <!-- Discussion Thread List -->
          <div>
            <?php if (empty($visibleThreads)): ?>
              <div class="empty-state">
                <p>No discussions have been started yet. Use the form beside this panel to ask the first question.</p>
              </div>
            <?php else: ?>
              <div class="forum-thread-list">
                <?php foreach ($visibleThreads as $thread): ?>
                  <?php $rCount = (int)$thread['reply_count']; ?>
                  <article class="forum-thread-item" data-thread-row="<?php echo (int)$thread['id']; ?>" data-thread-replies="<?php echo $rCount; ?>">
                    <div class="forum-thread-top">
                      <h3 class="forum-thread-title">
                        <a href="community_thread.php?id=<?php echo (int)$thread['id']; ?>">
                          <?php echo e($thread['title']); ?>
                        </a>
                      </h3>
                      <span class="pill-badge"><?php echo $rCount; ?> <?php echo $rCount === 1 ? 'reply' : 'replies'; ?></span>
                    </div>
                    <p class="forum-thread-excerpt"><?php echo e(communityExcerpt((string)$thread['body'], 180)); ?></p>
                    <div class="forum-thread-meta">
                      <span>By <strong><?php echo e($thread['author_name']); ?></strong> &bull; <?php echo e(date('M j, Y \a\t g:i A', strtotime((string)$thread['created_at']))); ?></span>
                      <a href="community_thread.php?id=<?php echo (int)$thread['id']; ?>" class="btn btn-outline-primary btn-sm">Open Thread</a>
                    </div>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- 2. MENTOR INBOX (ONLY VISIBLE TO USERS WITH A MENTOR PROFILE) -->
      <?php if ($myMentorProfile !== null): ?>
        <div class="dash-card" style="margin-bottom: 24px;" data-mentor-inbox="1">
          <div class="dash-card-header">
            <div>
              <h2 class="dash-card-title">
                <span style="color: var(--color-primary);"><?php echo renderIcon('user-check', '', 18); ?></span>
                <span>My Mentor Inbox</span>
              </h2>
              <p class="cell-sub" style="margin-top: 4px;">
                Private mentorship requests assigned to you. Only you can accept or decline pending requests below.
              </p>
            </div>
            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
              <span class="status-pill <?php echo (int)$myMentorProfile['is_active'] === 1 ? 'status-open' : 'status-closed'; ?>">
                <?php echo (int)$myMentorProfile['is_active'] === 1 ? 'Active Mentor' : 'Inactive Mentor'; ?>
              </span>
              <span class="pill-badge"><?php echo $pendingInboxCount; ?> pending</span>
            </div>
          </div>

          <?php if (empty($mentorInbox)): ?>
            <div class="empty-state">
              <p>You have no mentorship requests assigned yet. Members can reach out to you from the Active Mentors directory below.</p>
            </div>
          <?php else: ?>
            <div class="table-scroll">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Member</th>
                    <th>Private Request Message</th>
                    <th>Status</th>
                    <th>Respond</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($mentorInbox as $req): ?>
                    <tr data-inbox-request="<?php echo (int)$req['id']; ?>" data-request-status="<?php echo e($req['status']); ?>">
                      <td>
                        <strong><?php echo e($req['member_name']); ?></strong>
                        <div class="cell-sub">@<?php echo e($req['member_username']); ?> &bull; <?php echo e($req['member_track']); ?></div>
                        <div class="cell-sub">Sent <?php echo e(date('M j, Y g:i A', strtotime((string)$req['created_at']))); ?></div>
                      </td>
                      <td>
                        <div class="forum-post-body"><?php echo nl2br(e($req['message'])); ?></div>
                      </td>
                      <td>
                        <span class="status-pill status-mentorship-<?php echo e($req['status']); ?>">
                          <?php echo e(mentorshipStatusLabel((string)$req['status'])); ?>
                        </span>
                        <?php if (!empty($req['responded_at'])): ?>
                          <div class="cell-sub"><?php echo e(date('M j, Y', strtotime((string)$req['responded_at']))); ?></div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($req['status'] === 'pending'): ?>
                          <div class="admin-row-actions">
                            <form action="mentorship_action.php" method="POST" style="display: inline;">
                              <?php echo csrfField(); ?>
                              <input type="hidden" name="mentorship_action" value="respond_request">
                              <input type="hidden" name="request_id" value="<?php echo (int)$req['id']; ?>">
                              <input type="hidden" name="decision" value="accepted">
                              <button type="submit" class="btn btn-primary btn-sm">Accept</button>
                            </form>
                            <form action="mentorship_action.php" method="POST" style="display: inline;">
                              <?php echo csrfField(); ?>
                              <input type="hidden" name="mentorship_action" value="respond_request">
                              <input type="hidden" name="request_id" value="<?php echo (int)$req['id']; ?>">
                              <input type="hidden" name="decision" value="declined">
                              <button type="submit" class="btn btn-danger btn-sm">Decline</button>
                            </form>
                          </div>
                        <?php else: ?>
                          <span class="cell-sub">Completed</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <!-- 3. ACTIVE MENTOR DIRECTORY -->
      <div class="dash-card" style="margin-bottom: 24px;" data-mentor-directory="1">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('heart', '', 18); ?></span>
              <span>Active Mentors Directory</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Send a short private request to an active volunteer coach. Messages are visible only to you and the mentor you choose.
            </p>
          </div>
          <span class="pill-badge"><?php echo count($activeMentors); ?> active</span>
        </div>

        <?php if (!empty($mentorshipErrors)): ?>
          <div class="alert alert-error" role="alert" data-mentorship-errors="1">
            <div>
              <strong>Please fix the following:</strong>
              <ul>
                <?php foreach ($mentorshipErrors as $err): ?>
                  <li><?php echo e($err); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
        <?php endif; ?>

        <?php if (empty($activeMentors)): ?>
          <div class="empty-state">
            <p>No active mentors are listed right now.</p>
            <?php if ($isMemberAdmin): ?>
              <a href="admin_community.php" class="btn btn-primary btn-sm">Add Mentors in Admin</a>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="mentor-directory-grid">
            <?php foreach ($activeMentors as $mentor): ?>
              <?php
                $mentorId = (int)$mentor['id'];
                $isSelfMentor = ((int)$mentor['user_id'] === $userId);
                $hasPendingWithMentor = in_array($mentorId, $pendingMentorIds, true);
                $oldMsg = (is_array($mentorshipOld) && (int)($mentorshipOld['mentor_id'] ?? 0) === $mentorId)
                    ? (string)($mentorshipOld['message'] ?? '')
                    : '';
              ?>
              <div class="mentor-dir-card" data-mentor-card="<?php echo $mentorId; ?>">
                <div class="mentor-dir-top">
                  <div class="mentor-avatar" style="margin-bottom: 0; flex-shrink: 0;"><?php echo e(memberInitials((string)$mentor['full_name'])); ?></div>
                  <div style="min-width: 0;">
                    <h3 style="font-size: 1.02rem; font-weight: 800; color: var(--color-gray-900);"><?php echo e($mentor['full_name']); ?></h3>
                    <div style="font-size: 0.82rem; font-weight: 700; color: var(--color-primary);"><?php echo e($mentor['specialty']); ?></div>
                  </div>
                </div>
                <p style="font-size: 0.86rem; color: var(--color-gray-600); margin-bottom: 14px; flex-grow: 1;">
                  <?php echo e($mentor['bio']); ?>
                </p>

                <?php if ($isSelfMentor): ?>
                  <span class="status-pill status-closed">Your mentor profile</span>
                <?php elseif ($hasPendingWithMentor): ?>
                  <span class="status-pill status-mentorship-pending">Pending request sent</span>
                <?php else: ?>
                  <form action="mentorship_action.php" method="POST">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="mentorship_action" value="create_request">
                    <input type="hidden" name="mentor_id" value="<?php echo $mentorId; ?>">

                    <div class="form-group" style="margin-bottom: 10px;">
                      <label for="mentor_msg_<?php echo $mentorId; ?>" class="form-label">Message to <?php echo e($mentor['full_name']); ?></label>
                      <textarea
                        id="mentor_msg_<?php echo $mentorId; ?>"
                        name="message"
                        class="form-input"
                        rows="2"
                        minlength="<?php echo MENTOR_REQUEST_MIN; ?>"
                        maxlength="<?php echo MENTOR_REQUEST_MAX; ?>"
                        placeholder="Share what topic or project you need guidance on..."
                        required
                      ><?php echo e($oldMsg); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block btn-sm">Send Mentorship Request</button>
                  </form>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- 4. MY SENT MENTORSHIP REQUESTS (PRIVATE TO SENDER) -->
      <div class="dash-card" data-sent-requests="1">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('clock', '', 18); ?></span>
              <span>My Mentorship Requests</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Track the status of your private requests to chapter mentors.
            </p>
          </div>
          <span class="pill-badge"><?php echo count($sentRequests); ?> sent</span>
        </div>

        <?php if (empty($sentRequests)): ?>
          <div class="empty-state">
            <p>You have not sent any mentorship requests yet. Choose an active mentor above to introduce yourself.</p>
          </div>
        <?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Mentor</th>
                  <th>Your Message</th>
                  <th>Sent</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($sentRequests as $req): ?>
                  <tr data-sent-request="<?php echo (int)$req['id']; ?>" data-request-status="<?php echo e($req['status']); ?>">
                    <td>
                      <strong><?php echo e($req['mentor_name']); ?></strong>
                      <div class="cell-sub"><?php echo e($req['mentor_specialty']); ?></div>
                    </td>
                    <td>
                      <div class="forum-post-body"><?php echo nl2br(e($req['message'])); ?></div>
                    </td>
                    <td>
                      <?php echo e(date('M j, Y', strtotime((string)$req['created_at']))); ?>
                      <?php if (!empty($req['responded_at'])): ?>
                        <div class="cell-sub">Answered <?php echo e(date('M j, Y', strtotime((string)$req['responded_at']))); ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="status-pill status-mentorship-<?php echo e($req['status']); ?>">
                        <?php echo e(mentorshipStatusLabel((string)$req['status'])); ?>
                      </span>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

