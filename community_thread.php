<?php
/**
 * Member discussion thread view & reply form.
 * Protected by requireMember().
 * Hidden threads return HTTP 404 to non-admins; hidden replies are excluded for non-admins.
 * Admins can inspect hidden items here and hide/restore them via admin_community.php.
 */

$pageTitle = "Discussion Thread | Community";
require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/community.php';
require_once TEMPLATES_DIR . '/layout/icons.php';

$user = requireMember();
$isUserAdmin = isAdmin($user);
$db = getDBConnection();

$threadId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($threadId === false || $threadId === null) {
    renderErrorPage(400, 'Invalid discussion', 'A valid discussion thread ID is required.');
}

$thread = fetchThreadById($db, (int)$threadId, $isUserAdmin);
if ($thread === null) {
    renderErrorPage(404, 'Discussion not found', 'That discussion thread does not exist or is no longer visible.');
}

$replies = fetchRepliesForThread($db, (int)$threadId, $isUserAdmin);
$visibleReplyCount = (int)$thread['visible_reply_count'];
$isHiddenThread = (int)$thread['is_hidden'] === 1;

$replyErrors = $_SESSION['reply_errors'] ?? [];
$replyOld = isset($_SESSION['reply_old']) && is_string($_SESSION['reply_old']) ? $_SESSION['reply_old'] : '';
unset($_SESSION['reply_errors'], $_SESSION['reply_old']);

$flashes = takeFlashes();
$pageTitle = $thread['title'] . ' | Community';

require_once TEMPLATES_DIR . '/layout/header.php';
?>

<main id="main-content" class="section section-bg-light admin-page">
  <div class="container container-narrow">

    <div class="admin-subnav" style="margin-bottom: 18px;">
      <div>
        <span class="section-eyebrow">Community Discussion</span>
        <h1 class="admin-title" data-thread-title="1"><?php echo e($thread['title']); ?></h1>
      </div>
      <div class="admin-subnav-links">
        <a href="dashboard.php#community" class="btn btn-secondary btn-sm">Back to Community</a>
        <?php if ($isUserAdmin): ?>
          <a href="admin_community.php" class="btn btn-outline-primary btn-sm">Moderation Panel</a>
        <?php endif; ?>
      </div>
    </div>

    <?php require TEMPLATES_DIR . '/layout/flash.php'; ?>

    <?php if ($isHiddenThread && $isUserAdmin): ?>
      <div class="alert alert-info" role="status">
        <div>
          <strong>Hidden from members:</strong> This thread is currently hidden by moderation and returns HTTP 404 to non-admin members. You can restore it below.
        </div>
      </div>
    <?php endif; ?>

    <!-- Original Thread Post -->
    <article class="dash-card" style="margin-bottom: 24px;" data-thread-id="<?php echo (int)$thread['id']; ?>">
      <div class="dash-card-header">
        <div>
          <div style="font-weight: 700; color: var(--color-gray-900);">
            <?php echo e($thread['author_name']); ?>
            <span class="cell-sub" style="display: inline; font-weight: 500;">(@<?php echo e($thread['author_username']); ?>)</span>
          </div>
          <div class="cell-sub">
            Posted <?php echo e(date('M j, Y \a\t g:i A', strtotime((string)$thread['created_at']))); ?>
            &bull; <span data-thread-reply-count="<?php echo $visibleReplyCount; ?>"><?php echo $visibleReplyCount; ?> <?php echo $visibleReplyCount === 1 ? 'reply' : 'replies'; ?></span>
          </div>
        </div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
          <?php if ($isHiddenThread): ?>
            <span class="status-pill status-absent">Hidden</span>
          <?php endif; ?>
          <?php if ($isUserAdmin): ?>
            <form action="admin_community.php" method="POST" style="display: inline;">
              <?php echo csrfField(); ?>
              <input type="hidden" name="admin_action" value="<?php echo $isHiddenThread ? 'restore_thread' : 'hide_thread'; ?>">
              <input type="hidden" name="thread_id" value="<?php echo (int)$thread['id']; ?>">
              <input type="hidden" name="return_to" value="thread">
              <button type="submit" class="btn btn-sm <?php echo $isHiddenThread ? 'btn-primary' : 'btn-danger'; ?>">
                <?php echo $isHiddenThread ? 'Restore Thread' : 'Hide Thread'; ?>
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <div class="forum-post-body" data-thread-body="1">
        <?php echo nl2br(e($thread['body'])); ?>
      </div>
    </article>

    <!-- Replies List -->
    <section class="dash-card" style="margin-bottom: 24px;" aria-label="Discussion replies">
      <div class="dash-card-header">
        <h2 class="dash-card-title">
          <span style="color: var(--color-primary);"><?php echo renderIcon('users', '', 18); ?></span>
          <span>Replies</span>
        </h2>
        <span class="pill-badge"><?php echo $visibleReplyCount; ?> visible</span>
      </div>

      <?php if (empty($replies)): ?>
        <div class="empty-state">
          <p>No replies yet. Be the first member to share an answer or tip below.</p>
        </div>
      <?php else: ?>
        <div class="forum-reply-list">
          <?php foreach ($replies as $reply): ?>
            <?php $isHiddenReply = (int)$reply['is_hidden'] === 1; ?>
            <div class="forum-reply-item <?php echo $isHiddenReply ? 'is-hidden-item' : ''; ?>" data-reply-id="<?php echo (int)$reply['id']; ?>" data-reply-hidden="<?php echo $isHiddenReply ? '1' : '0'; ?>">
              <div class="forum-reply-header">
                <div>
                  <strong><?php echo e($reply['author_name']); ?></strong>
                  <span class="cell-sub" style="display: inline;">(@<?php echo e($reply['author_username']); ?>)</span>
                  <div class="cell-sub">
                    <?php echo e(date('M j, Y \a\t g:i A', strtotime((string)$reply['created_at']))); ?>
                  </div>
                </div>
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                  <?php if ($isHiddenReply): ?>
                    <span class="status-pill status-absent">Hidden</span>
                  <?php endif; ?>
                  <?php if ($isUserAdmin): ?>
                    <form action="admin_community.php" method="POST" style="display: inline;">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="admin_action" value="<?php echo $isHiddenReply ? 'restore_reply' : 'hide_reply'; ?>">
                      <input type="hidden" name="reply_id" value="<?php echo (int)$reply['id']; ?>">
                      <input type="hidden" name="return_to" value="thread">
                      <button type="submit" class="btn btn-sm <?php echo $isHiddenReply ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        <?php echo $isHiddenReply ? 'Restore Reply' : 'Hide Reply'; ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <div class="forum-post-body">
                <?php echo nl2br(e($reply['body'])); ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- Reply Form -->
    <?php if (!$isHiddenThread): ?>
      <section class="dash-card" aria-label="Post a reply">
        <div class="dash-card-header">
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('edit', '', 18); ?></span>
            <span>Post a Reply</span>
          </h2>
        </div>

        <?php if (!empty($replyErrors)): ?>
          <div class="alert alert-error" role="alert" data-reply-errors="1">
            <div>
              <strong>Please fix the following:</strong>
              <ul>
                <?php foreach ($replyErrors as $err): ?>
                  <li><?php echo e($err); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
        <?php endif; ?>

        <form action="community_action.php" method="POST" id="replyForm">
          <?php echo csrfField(); ?>
          <input type="hidden" name="community_action" value="create_reply">
          <input type="hidden" name="thread_id" value="<?php echo (int)$thread['id']; ?>">

          <div class="form-group">
            <label for="reply_body" class="form-label">Your Reply <span class="required">*</span></label>
            <textarea
              id="reply_body"
              name="body"
              class="form-input"
              rows="4"
              minlength="<?php echo REPLY_BODY_MIN; ?>"
              maxlength="<?php echo REPLY_BODY_MAX; ?>"
              placeholder="Write a helpful plain-text reply..."
              required
            ><?php echo e($replyOld); ?></textarea>
            <span class="form-helper">Plain text only (<?php echo REPLY_BODY_MIN; ?>–<?php echo REPLY_BODY_MAX; ?> characters).</span>
          </div>

          <button type="submit" class="btn btn-primary">Post Reply</button>
        </form>
      </section>
    <?php endif; ?>

  </div>
</main>

<?php require_once TEMPLATES_DIR . '/layout/footer.php'; ?>
