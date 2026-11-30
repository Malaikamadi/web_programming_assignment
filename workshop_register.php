<?php
/**
 * Action: register the signed-in member for an open workshop.
 * POST only, CSRF-protected. The member is always taken from the session, never from the form.
 */

require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/workshops.php';

$user = requireMember();
requirePost();
verifyCsrf();

$workshopId = filter_var($_POST['workshop_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($workshopId === false || $workshopId === null) {
    setFlash('error', 'Please choose a valid workshop.');
    redirect('dashboard.php#workshops');
}

$db = getDBConnection();

// Only published workshops that have not started yet are eligible.
$stmt = $db->prepare("SELECT w.`id`, w.`title` FROM `workshops` w WHERE w.`id` = ? AND " . OPEN_WORKSHOP_SQL . " LIMIT 1");
$stmt->execute([$workshopId]);
$workshop = $stmt->fetch();

if (!$workshop) {
    setFlash('error', 'That workshop is not open for registration (it may have started, been closed, cancelled, or does not exist).');
    redirect('dashboard.php#workshops');
}

try {
    $insert = $db->prepare("INSERT INTO `workshop_registrations` (`user_id`, `workshop_id`, `status`) VALUES (?, ?, 'registered')");
    $insert->execute([$user['id'], $workshop['id']]);
    setFlash('success', 'You are registered for "' . $workshop['title'] . '".');
} catch (PDOException $e) {
    // 23000 / 1062 = integrity constraint violation (the UNIQUE (user_id, workshop_id) key)
    if ($e->getCode() === '23000' || (($e->errorInfo[1] ?? null) === 1062)) {
        setFlash('info', 'You are already registered for "' . $workshop['title'] . '".');
    } else {
        error_log('[djangogirls register_workshop] ' . $e->getMessage());
        setFlash('error', 'We could not save your registration. Please try again.');
    }
}

redirect('dashboard.php#workshops');
