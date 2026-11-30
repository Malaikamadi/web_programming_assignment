<?php
/**
 * Action: upload, replace, or remove the signed-in member's profile photo.
 * POST only, CSRF-protected. Always operates strictly on the authenticated user.
 * On any upload/validation failure, the member's existing photo is preserved.
 */

require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/profile.php';

$user = requireMember();
requirePost();
verifyCsrf();

$action = isset($_POST['avatar_action']) && is_string($_POST['avatar_action'])
    ? trim($_POST['avatar_action'])
    : '';

$db = getDBConnection();
$oldFilename = $user['avatar_filename'] ?? null;

if ($action === 'remove') {
    if ($oldFilename === null || $oldFilename === '') {
        setFlash('info', 'You do not have a profile photo to remove.');
        redirect('dashboard.php#profile');
    }

    try {
        $stmt = $db->prepare("UPDATE `users` SET `avatar_filename` = NULL WHERE `id` = ?");
        $stmt->execute([$user['id']]);
        $_SESSION['avatar_filename'] = null;
        deleteAvatarFile($oldFilename);
        setFlash('success', 'Your profile photo was removed.');
    } catch (Throwable $e) {
        error_log('[djangogirls profile_avatar remove] ' . $e->getMessage());
        setFlash('error', 'Could not remove your profile photo. Please try again.');
    }

    redirect('dashboard.php#profile');
}

if ($action !== 'upload') {
    renderErrorPage(400, 'Invalid photo action', 'Please use the profile photo form to upload or remove a photo.');
}

// Validate file bytes, MIME type, image integrity, and size before modifying anything.
$validation = validateUploadedAvatar($_FILES['avatar'] ?? []);
if (!$validation['ok']) {
    setFlash('error', $validation['error']);
    redirect('dashboard.php#profile');
}

try {
    $dir = ensureAvatarStorageDir();
    $newFilename = generateAvatarFilename($user['id'], $validation['ext']);
    $destPath = $dir . '/' . $newFilename;

    if (!move_uploaded_file($_FILES['avatar']['tmp_name'], $destPath)) {
        setFlash('error', 'Could not store your uploaded photo. Your existing photo was kept.');
        redirect('dashboard.php#profile');
    }
    @chmod($destPath, 0640);

    try {
        $stmt = $db->prepare("UPDATE `users` SET `avatar_filename` = ? WHERE `id` = ?");
        $stmt->execute([$newFilename, $user['id']]);
    } catch (Throwable $dbErr) {
        // Roll back the newly stored file so the previous photo remains intact
        @unlink($destPath);
        throw $dbErr;
    }

    $_SESSION['avatar_filename'] = $newFilename;

    // Delete the previous file only after the DB update succeeded
    if ($oldFilename !== null && $oldFilename !== '' && $oldFilename !== $newFilename) {
        deleteAvatarFile($oldFilename);
    }

    setFlash('success', $oldFilename ? 'Your profile photo has been replaced.' : 'Your profile photo has been uploaded.');
} catch (Throwable $e) {
    error_log('[djangogirls profile_avatar upload] ' . $e->getMessage());
    setFlash('error', 'We could not update your profile photo. Your existing photo was kept.');
}

redirect('dashboard.php#profile');
