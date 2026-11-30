<?php
/**
 * Action: update the signed-in member's profile details and learning interests.
 * POST only, CSRF-protected. Always updates only the authenticated session user.
 */

require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/profile.php';

$user = requireMember();
requirePost();
verifyCsrf();

$db = getDBConnection();
$result = validateProfileInput($db, $_POST);

if ($result['errors'] !== []) {
    $_SESSION['profile_errors'] = $result['errors'];
    $_SESSION['profile_old'] = [
        'full_name'    => isset($_POST['full_name']) && is_string($_POST['full_name']) ? $_POST['full_name'] : '',
        'phone'        => isset($_POST['phone']) && is_string($_POST['phone']) ? $_POST['phone'] : '',
        'bio'          => isset($_POST['bio']) && is_string($_POST['bio']) ? $_POST['bio'] : '',
        'interest_ids' => $result['data']['interest_ids'],
    ];
    redirect('dashboard.php#profile');
}

$data = $result['data'];

try {
    $db->beginTransaction();

    $update = $db->prepare("
        UPDATE `users`
        SET `full_name` = ?, `phone` = ?, `bio` = ?
        WHERE `id` = ?
    ");
    $update->execute([
        $data['full_name'],
        $data['phone'],
        $data['bio'],
        $user['id'],
    ]);

    saveMemberInterests($db, $user['id'], $data['interest_ids']);

    $db->commit();

    $_SESSION['full_name'] = $data['full_name'];
    $_SESSION['phone'] = $data['phone'];
    setFlash('success', 'Your profile and learning interests have been saved.');
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[djangogirls profile_update] ' . $e->getMessage());
    setFlash('error', 'We could not save your profile changes. Please try again.');
}

redirect('dashboard.php#profile');
