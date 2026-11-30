<?php
/**
 * Login Page - User Authentication Form
 * Incorporates secure password verification and session protection (Weeks 1-4).
 */

$pageTitle = "Login | Member Authentication";
require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once TEMPLATES_DIR . '/layout/icons.php';

startSecureSession();

// Redirect signed-in users to their landing page
$existingUser = currentUser();
if ($existingUser !== null) {
    redirect(isAdmin($existingUser) ? 'admin_workshops.php' : 'dashboard.php');
}

$errorMessage = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);

$flashSuccess = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

$flashInfo = $_SESSION['flash_info'] ?? '';
unset($_SESSION['flash_info']);

$login_identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_identifier = trim($_POST['login_identifier'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!isValidCsrf()) {
        $errorMessage = "Your login form expired. Please try again.";
    } elseif (empty($login_identifier) || empty($password)) {
        $errorMessage = "Please enter both your username/email and password.";
    } else {
        try {
            $db = getDBConnection();

            // Secure PDO Prepared Statement (SQL Injection Prevention)
            $stmt = $db->prepare("
                SELECT `id`, `full_name`, `username`, `email`, `phone`, `track`, `experience_level`, `avatar_filename`, `password_hash`, `role`, `is_active`, `created_at`
                FROM `users`
                WHERE `username` = ? OR `email` = ?
                LIMIT 1
            ");
            $stmt->execute([$login_identifier, $login_identifier]);
            $user = $stmt->fetch();

            // Verify password using password_verify()
            if ($user && password_verify($password, $user['password_hash'])) {
                if ((int)$user['is_active'] !== 1) {
                    $errorMessage = "Your account has been suspended. Please contact a chapter administrator.";
                } else {
                    // Prevent Session Fixation attack
                    session_regenerate_id(true);
                    unset($_SESSION['csrf_token']); // issue a fresh CSRF token for the authenticated session

                    // Initialize secure session variables
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['phone'] = $user['phone'];
                    $_SESSION['track'] = $user['track'];
                    $_SESSION['experience_level'] = $user['experience_level'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['avatar_filename'] = $user['avatar_filename'];
                    $_SESSION['member_since'] = $user['created_at'];
                    $_SESSION['logged_in_time'] = time();

                    // Update last login timestamp in DB
                    $updateStmt = $db->prepare("UPDATE `users` SET `last_login` = NOW() WHERE `id` = ?");
                    $updateStmt->execute([$user['id']]);

                    // Role-based landing page (access is still enforced on every page)
                    header("Location: " . ($user['role'] === 'admin' ? 'admin_workshops.php' : 'dashboard.php'));
                    exit;
                }

            } else {
                // Generic error message to prevent account enumeration
                $errorMessage = "Invalid username/email or password. Please check your credentials and try again.";
            }

        } catch (PDOException $e) {
            $errorMessage = "Database connection error. Please try again later.";
        }
    }
}

require_once TEMPLATES_DIR . '/layout/header.php';
?>

<main id="main-content" class="auth-page-wrapper">
  <div class="container container-auth">
    <div class="auth-card">
      
      <div class="auth-header">
        <div class="logo-badge">
          <img src="assets/images/django_girls_logo.jpg" alt="Django Girls" style="height: 30px;">
        </div>
        <h1>Welcome Back</h1>
        <p>Log in to access your personal dashboard and enrolled workshop cohort.</p>
      </div>

      <!-- Flash Success (from Registration or Logout) -->
      <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success" role="alert">
          <div><?php echo renderIcon('check-circle', '', 16); ?> <?php echo htmlspecialchars($flashSuccess); ?></div>
        </div>
      <?php endif; ?>

      <!-- Flash Info Notice -->
      <?php if (!empty($flashInfo)): ?>
        <div class="alert alert-info" role="alert">
          <div><?php echo renderIcon('info', '', 16); ?> <?php echo htmlspecialchars($flashInfo); ?></div>
        </div>
      <?php endif; ?>

      <!-- Authentication Error -->
      <?php if (!empty($errorMessage)): ?>
        <div class="alert alert-error" role="alert">
          <div><?php echo renderIcon('x-circle', '', 16); ?> <?php echo htmlspecialchars($errorMessage); ?></div>
        </div>
      <?php endif; ?>

      <!-- Login Form -->
      <form action="login.php" method="POST" novalidate id="loginForm">
        <?php echo csrfField(); ?>
        
        <div class="form-group">
          <label for="login_identifier" class="form-label">Username or Email Address <span class="required">*</span></label>
          <input 
            type="text" 
            id="login_identifier" 
            name="login_identifier" 
            class="form-input" 
            placeholder="Enter username or email" 
            value="<?php echo htmlspecialchars($login_identifier); ?>" 
            required 
            autocomplete="username"
            autofocus
          >
        </div>

        <div class="form-group">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
            <label for="password" class="form-label" style="margin-bottom: 0;">Password <span class="required">*</span></label>
            <span style="font-size: 0.8rem; color: #64748b;">Forgot it? Contact your chapter organiser.</span>
          </div>
          <div class="password-input-group">
            <input 
              type="password" 
              id="password" 
              name="password" 
              class="form-input" 
              placeholder="Enter your account password" 
              required 
              autocomplete="current-password"
            >
            <button type="button" class="password-toggle-btn" data-target="password" aria-label="Toggle password visibility">Show</button>
          </div>
          <span class="form-helper">Verified securely with PHP <code>password_verify()</code>.</span>
        </div>

        <button type="submit" class="btn btn-primary btn-block btn-lg" id="submitLoginBtn">
          <span>Sign In to Dashboard</span>
          <?php echo renderIcon('arrow-right', '', 16); ?>
        </button>

      </form>

      <div class="auth-footer">
        Don't have an account yet? <a href="register.php" style="font-weight: 700;">Register here for free</a>
      </div>

    </div>
  </div>
</main>

<?php require_once TEMPLATES_DIR . '/layout/footer.php'; ?>
