<?php
/**
 * Member action: start a discussion thread or post a reply.
 * POST only, CSRF-protected, requires signed-in member. Uses session user ID only.
 */

require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/community.php';

$user = requireMember();
requirePost();
verifyCsrf();

$action = isset($_POST['community_action']) && is_string($_POST['community_action'])
    ? trim($_POST['community_action'])
    : '';

$db = getDBConnection();

if ($action === 'create_thread') {
    $result = validateThreadInput($_POST);
    if ($result['errors'] !== []) {
        $_SESSION['thread_errors'] = $result['errors'];
        $_SESSION['thread_old'] = [
            'title' => isset($_POST['title']) && is_string($_POST['title']) ? $_POST['title'] : '',
            'body'  => isset($_POST['body']) && is_string($_POST['body']) ? $_POST['body'] : '',
        ];
        redirect('dashboard.php#community');
    }

    try {
        $stmt = $db->prepare("
            INSERT INTO `forum_threads` (`user_id`, `title`, `body`)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$user['id'], $result['data']['title'], $result['data']['body']]);
        $threadId = (int)$db->lastInsertId();

        setFlash('success', 'Your discussion thread has been posted.');
        redirect('community_thread.php?id=' . $threadId);
    } catch (Throwable $e) {
        error_log('[djangogirls create_thread] ' . $e->getMessage());
        setFlash('error', 'We could not publish your discussion thread. Please try again.');
        redirect('dashboard.php#community');
    }
}

if ($action === 'create_reply') {
    $threadId = filter_var($_POST['thread_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($threadId === false || $threadId === null) {
        renderErrorPage(400, 'Invalid discussion', 'A valid discussion thread is required.');
    }

    // Only visible (non-hidden) threads accept new replies.
    $thread = fetchThreadById($db, (int)$threadId, false);
    if ($thread === null) {
        renderErrorPage(404, 'Discussion not found', 'That discussion thread does not exist or is no longer available.');
    }

    $result = validateReplyInput($_POST);
    if ($result['errors'] !== []) {
        $_SESSION['reply_errors'] = $result['errors'];
        $_SESSION['reply_old'] = isset($_POST['body']) && is_string($_POST['body']) ? $_POST['body'] : '';
        redirect('community_thread.php?id=' . (int)$threadId);
    }

    try {
        $stmt = $db->prepare("
            INSERT INTO `forum_replies` (`thread_id`, `user_id`, `body`)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([(int)$threadId, $user['id'], $result['data']['body']]);

        setFlash('success', 'Your reply has been posted.');
        redirect('community_thread.php?id=' . (int)$threadId);
    } catch (Throwable $e) {
        error_log('[djangogirls create_reply] ' . $e->getMessage());
        setFlash('error', 'We could not save your reply. Please try again.');
        redirect('community_thread.php?id=' . (int)$threadId);
    }
}

renderErrorPage(400, 'Invalid action', 'Unsupported community action.');
