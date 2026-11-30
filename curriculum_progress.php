<?php
/**
 * Action: mark a bootcamp curriculum module complete or incomplete for the signed-in member.
 * POST only, CSRF-protected, requires active authenticated member.
 * Always derives member identity from the session, never from form input.
 */

require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/curriculum.php';

$user = requireMember();
requirePost();
verifyCsrf();

$action = isset($_POST['progress_action']) && is_string($_POST['progress_action'])
    ? trim($_POST['progress_action'])
    : '';
if (!in_array($action, CURRICULUM_PROGRESS_ACTIONS, true)) {
    renderErrorPage(400, 'Invalid action', 'Please use the Mark complete or Mark incomplete buttons to update your curriculum progress.');
}

$returnTab = (isset($_POST['return_tab']) && $_POST['return_tab'] === 'overview') ? 'overview' : 'track';

$moduleId = filter_var($_POST['module_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($moduleId === false || $moduleId === null) {
    setFlash('error', 'Please select a valid curriculum module.');
    redirect('dashboard.php#' . $returnTab);
}

$db = getDBConnection();
$module = fetchAvailableCurriculumModule($db, (int)$moduleId);
if ($module === null) {
    setFlash('error', 'That curriculum module is not available.');
    redirect('dashboard.php#' . $returnTab);
}

try {
    if ($action === 'complete') {
        $created = markCurriculumModuleComplete($db, $user['id'], $module['id']);
        if ($created) {
            setFlash('success', 'Marked "' . $module['title'] . '" as complete.');
        } else {
            setFlash('info', '"' . $module['title'] . '" is already marked complete.');
        }
    } else {
        $removed = markCurriculumModuleIncomplete($db, $user['id'], $module['id']);
        if ($removed) {
            setFlash('success', 'Marked "' . $module['title'] . '" as incomplete.');
        } else {
            setFlash('info', '"' . $module['title'] . '" is already marked incomplete.');
        }
    }
} catch (Throwable $e) {
    error_log('[djangogirls curriculum_progress] ' . $e->getMessage());
    setFlash('error', 'We could not update your curriculum progress. Please try again.');
}

redirect('dashboard.php#' . $returnTab);
