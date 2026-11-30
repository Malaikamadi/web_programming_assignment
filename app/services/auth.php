<?php
/**
 * Shared session, authentication, authorisation and CSRF helpers.
 *
 * Guards (call before any output):
 *   requireMember()  - signed-out visitors are redirected to login.php
 *   requireAdmin()   - signed-out visitors -> login.php; signed-in non-admins -> HTTP 403
 *   requirePost()    - non-POST requests to actions -> HTTP 405
 *   verifyCsrf()     - missing/invalid CSRF token -> HTTP 400
 *
 * Roles are always re-read from the database, so a revoked admin loses access
 * on the next request even if their session still says 'admin'.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once CONFIG_DIR . '/db.php';

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $forwardedProto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $forwardedProto === 'https';
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** HTML-escape any scalar for output. */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

/* --------------------------------------------------------------------------
 * Flash messages (types: success, error, info)
 * -------------------------------------------------------------------------- */
function setFlash(string $type, string $message): void
{
    startSecureSession();
    $_SESSION['flash'][$type][] = $message;
}

function takeFlashes(): array
{
    startSecureSession();
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($flashes) ? $flashes : [];
}

/* --------------------------------------------------------------------------
 * Authentication
 * -------------------------------------------------------------------------- */

/** Returns the signed-in user's current database record, or null. */
function currentUser(): ?array
{
    startSecureSession();

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = getDBConnection()->prepare("
        SELECT `id`, `full_name`, `username`, `email`, `role`, `is_active`, `avatar_filename`
        FROM `users` WHERE `id` = ? LIMIT 1
    ");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || (int)$user['is_active'] !== 1) {
        $wasSuspended = is_array($user) && (int)$user['is_active'] !== 1;
        // Account removed or suspended: drop the session immediately on next request.
        $_SESSION = [];
        session_regenerate_id(true);
        if ($wasSuspended) {
            $_SESSION['flash_error'] = 'Your account has been suspended. Please contact a chapter administrator.';
        }
        return null;
    }

    $user['id'] = (int)$user['id'];
    $user['is_active'] = (int)$user['is_active'];
    // Keep session display & role metadata in sync with the database
    $_SESSION['role'] = $user['role'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['avatar_filename'] = $user['avatar_filename'];
    return $user;
}

function isAdmin(?array $user): bool
{
    return $user !== null && ($user['role'] ?? '') === 'admin';
}

function requireMember(): array
{
    $user = currentUser();
    if ($user === null) {
        if (empty($_SESSION['flash_error'])) {
            $_SESSION['flash_info'] = 'Please log in to continue.';
        }
        redirect('login.php');
    }
    return $user;
}

function requireAdmin(): array
{
    $user = requireMember();
    if (!isAdmin($user)) {
        renderErrorPage(403, 'Access denied', 'This area is restricted to Django Girls Sierra Leone administrators.');
    }
    return $user;
}

function requirePost(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        renderErrorPage(405, 'Method not allowed', 'This action only accepts form submissions.');
    }
}

/* --------------------------------------------------------------------------
 * CSRF protection (synchroniser token stored in the session)
 * -------------------------------------------------------------------------- */
function csrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function isValidCsrf(): bool
{
    startSecureSession();
    $sent  = $_POST['csrf_token'] ?? '';
    $known = $_SESSION['csrf_token'] ?? '';
    return is_string($sent) && is_string($known) && $known !== '' && hash_equals($known, $sent);
}

function verifyCsrf(): void
{
    if (!isValidCsrf()) {
        renderErrorPage(400, 'Form expired', 'Your form session expired or was invalid. Please go back, refresh the page and try again.');
    }
}

/* --------------------------------------------------------------------------
 * Error page rendered with the site layout, then stops the request.
 * -------------------------------------------------------------------------- */
function renderErrorPage(int $status, string $title, string $message): void
{
    http_response_code($status);
    $pageTitle = $title;
    require TEMPLATES_DIR . '/layout/header.php';
    ?>
    <main id="main-content" class="auth-page-wrapper">
      <div class="container container-auth">
        <div class="auth-card" data-error-status="<?php echo (int)$status; ?>">
          <div class="auth-header">
            <h1><?php echo e($title); ?></h1>
            <p><?php echo e($message); ?></p>
          </div>
          <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
            <a href="index.php" class="btn btn-secondary btn-sm">Back to Home</a>
            <a href="dashboard.php" class="btn btn-primary btn-sm">Go to Dashboard</a>
          </div>
        </div>
      </div>
    </main>
    <?php
    require TEMPLATES_DIR . '/layout/footer.php';
    exit;
}
