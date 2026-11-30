<?php
/**
 * Member & Mentor action: create a mentorship request or accept/decline an assigned request.
 * POST only, CSRF-protected, requires signed-in user.
 *
 * Enforces:
 *   - Session identity only (never trusts member_id from POST)
 *   - Only active mentors may receive new requests
 *   - Rejects self-requests (member cannot request themselves)
 *   - Rejects duplicate pending requests atomically via UNIQUE (member_id, mentor_id, pending_lock)
 *   - Only the assigned mentor can accept or decline a pending request (HTTP 403 otherwise)
 */

require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/community.php';

$user = requireMember();
requirePost();
verifyCsrf();

$action = isset($_POST['mentorship_action']) && is_string($_POST['mentorship_action'])
    ? trim($_POST['mentorship_action'])
    : '';

$db = getDBConnection();

if ($action === 'create_request') {
    $mentorId = filter_var($_POST['mentor_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($mentorId === false || $mentorId === null) {
        setFlash('error', 'Please choose a valid mentor.');
        redirect('dashboard.php#community');
    }

    $validation = validateMentorshipRequestInput($_POST);
    if ($validation['errors'] !== []) {
        $_SESSION['mentorship_errors'] = $validation['errors'];
        $_SESSION['mentorship_old'] = [
            'mentor_id' => (int)$mentorId,
            'message'   => isset($_POST['message']) && is_string($_POST['message']) ? $_POST['message'] : '',
        ];
        redirect('dashboard.php#community');
    }

    $mentor = fetchMentorById($db, (int)$mentorId);
    if ($mentor === null || (int)$mentor['is_active'] !== 1 || (int)$mentor['user_is_active'] !== 1) {
        setFlash('error', 'That mentor is not currently active or accepting requests.');
        redirect('dashboard.php#community');
    }

    if ((int)$mentor['user_id'] === $user['id']) {
        setFlash('error', 'You cannot send a mentorship request to yourself.');
        redirect('dashboard.php#community');
    }

    try {
        $stmt = $db->prepare("
            INSERT INTO `mentorship_requests` (`member_id`, `mentor_id`, `message`, `status`)
            VALUES (?, ?, ?, 'pending')
        ");
        $stmt->execute([$user['id'], (int)$mentorId, $validation['data']['message']]);

        setFlash('success', 'Your mentorship request has been sent to ' . $mentor['full_name'] . '.');
    } catch (PDOException $e) {
        // 23000 / 1062 = UNIQUE KEY uq_mentorship_pending (member_id, mentor_id, pending_lock)
        if ($e->getCode() === '23000' || (($e->errorInfo[1] ?? null) === 1062)) {
            setFlash('error', 'You already have a pending mentorship request with ' . $mentor['full_name'] . '.');
        } else {
            error_log('[djangogirls create_mentorship_request] ' . $e->getMessage());
            setFlash('error', 'We could not submit your mentorship request. Please try again.');
        }
    }

    redirect('dashboard.php#community');
}

if ($action === 'respond_request') {
    $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $decision = isset($_POST['decision']) && is_string($_POST['decision']) ? trim($_POST['decision']) : '';

    if ($requestId === false || $requestId === null) {
        renderErrorPage(400, 'Invalid request', 'A valid mentorship request ID is required.');
    }

    if (!in_array($decision, ['accepted', 'declined'], true)) {
        renderErrorPage(400, 'Invalid decision', 'Mentorship response must be accepted or declined.');
    }

    $stmt = $db->prepare("
        SELECT mr.`id`, mr.`mentor_id`, mr.`status`, m.`user_id` AS `mentor_user_id`,
               sender.`full_name` AS `member_name`
        FROM `mentorship_requests` mr
        INNER JOIN `mentors` m ON m.`id` = mr.`mentor_id`
        INNER JOIN `users` sender ON sender.`id` = mr.`member_id`
        WHERE mr.`id` = ?
        LIMIT 1
    ");
    $stmt->execute([(int)$requestId]);
    $req = $stmt->fetch();

    if (!$req) {
        renderErrorPage(404, 'Request not found', 'That mentorship request does not exist.');
    }

    // Strict ownership check: ONLY the assigned mentor may accept or decline
    if ((int)$req['mentor_user_id'] !== $user['id']) {
        renderErrorPage(403, 'Access denied', 'Only the assigned mentor can respond to this mentorship request.');
    }

    if ($req['status'] !== 'pending') {
        setFlash('info', 'This request from ' . $req['member_name'] . ' has already been ' . $req['status'] . '.');
        redirect('dashboard.php#community');
    }

    $update = $db->prepare("
        UPDATE `mentorship_requests`
        SET `status` = ?, `responded_at` = NOW()
        WHERE `id` = ? AND `mentor_id` = ? AND `status` = 'pending'
    ");
    $update->execute([$decision, (int)$req['id'], (int)$req['mentor_id']]);

    if ($update->rowCount() === 1) {
        setFlash(
            'success',
            $decision === 'accepted'
                ? 'Accepted mentorship request from ' . $req['member_name'] . '.'
                : 'Declined mentorship request from ' . $req['member_name'] . '.'
        );
    } else {
        setFlash('info', 'This mentorship request was already updated.');
    }

    redirect('dashboard.php#community');
}

renderErrorPage(400, 'Invalid action', 'Unsupported mentorship action.');
