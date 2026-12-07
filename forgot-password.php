<?php
/**
 * Forgot Password Page (Token-Based Password Reset Request)
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect(dashboard_path_for_role((string) ($_SESSION['role'] ?? '')));
}

$errors = [];
$email = '';
$requestSubmitted = false;
$devResetLink = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('forgot-password.php');
    }

    $email = strtolower((string) sanitize($_POST['email'] ?? ''));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if ($errors === []) {
        try {
            ensure_password_resets_table($pdo);

            $stmtUser = $pdo->prepare(
                'SELECT id, name, email, status FROM users WHERE email = :email LIMIT 1'
            );
            $stmtUser->execute([':email' => $email]);
            $user = $stmtUser->fetch();

            if ($user && strtolower((string) $user['status']) === 'active') {
                // Purane tokens remove karein aur naya secure token generate karein
                $delStmt = $pdo->prepare('DELETE FROM password_resets WHERE email = :email');
                $delStmt->execute([':email' => $email]);

                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);
                $expiresAt = date('Y-m-d H:i:s', time() + 3600); // 1 hour validity

                $insStmt = $pdo->prepare(
                    'INSERT INTO password_resets (email, token, expires_at)
                     VALUES (:email, :token, :expires_at)'
                );
                $insStmt->execute([
                    ':email'      => $email,
                    ':token'      => $tokenHash,
                    ':expires_at' => $expiresAt,
                ]);

                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
                $resetPath = BASE_URL . '/reset-password.php?token=' . urlencode($rawToken);
                $fullResetUrl = $scheme . '://' . $host . $resetPath;

                // Password reset email PHPMailer ke zariye bhejein
                $resetHtml = '<h2 style="margin-top:0;color:#0F172A;">Reset Your Password</h2>'
                    . '<p>Hello ' . e((string) $user['name']) . ',</p>'
                    . '<p>We received a request to reset your ' . e(SITE_NAME) . ' password. Click the button below to set a new password (valid for 1 hour):</p>'
                    . '<p style="margin:24px 0;"><a href="' . e($fullResetUrl) . '" style="background:#2563EB;color:#FFFFFF;padding:10px 20px;border-radius:6px;text-decoration:none;font-weight:600;">Reset Password</a></p>'
                    . '<p style="font-size:13px;color:#64748B;">If you did not request a password reset, you can safely ignore this email.</p>';
                send_portal_email($email, (string) $user['name'], SITE_NAME . ' - Password Reset Request', $resetHtml);

                // Local XAMPP environment mein direct testing ke liye link dikhayein
                $serverName = strtolower((string) ($_SERVER['SERVER_NAME'] ?? 'localhost'));
                if (in_array($serverName, ['localhost', '127.0.0.1', '::1'], true)) {
                    $devResetLink = $resetPath;
                }
            }

            $requestSubmitted = true;
            set_flash(
                'info',
                'If an active account exists for that email address, a password reset link has been generated (valid for 1 hour).'
            );
        } catch (Throwable $e) {
            error_log('Forgot password error: ' . $e->getMessage());
            $errors['general'] = 'Unable to process your request right now. Please try again later.';
        }
    }
}

$pageTitle = 'Forgot Password';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-5 flex-grow-1 bg-light bg-opacity-50 d-flex align-items-center">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-5 col-md-7">
                <div class="card portal-card p-4 p-md-5">
                    <div class="text-center mb-4">
                        <span class="badge badge-soft-primary mb-2">Account Recovery</span>
                        <h1 class="h3 fw-bold mb-1">Forgot Password?</h1>
                        <p class="text-secondary small mb-0">
                            Enter your registered email address and we will generate a secure reset link.
                        </p>
                    </div>

                    <?= render_flash(); ?>

                    <?php if (!empty($errors['general'])): ?>
                        <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                            <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                            <div><?= e($errors['general']); ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if ($devResetLink !== null): ?>
                        <div class="alert alert-light border border-primary-subtle small mb-4" role="region" aria-label="Local reset link">
                            <div class="fw-semibold text-primary mb-1">
                                <i class="bi bi-link-45deg me-1"></i>Local Development Reset Link
                            </div>
                            <p class="text-secondary mb-2">
                                SMTP is not configured in local XAMPP. Use this token link to reset your password:
                            </p>
                            <a href="<?= e($devResetLink); ?>" class="btn btn-sm btn-soft-primary w-100 text-break">
                                Reset Password Now
                            </a>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(BASE_URL); ?>/forgot-password.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">

                        <div class="mb-4">
                            <label for="email" class="form-label fw-medium">Registered Email Address</label>
                            <input type="email"
                                   class="form-control <?= !empty($errors['email']) ? 'is-invalid' : ''; ?>"
                                   id="email"
                                   name="email"
                                   value="<?= e($email); ?>"
                                   placeholder="you@example.com"
                                   required
                                   autofocus>
                            <?php if (!empty($errors['email'])): ?>
                                <div class="invalid-feedback"><?= e($errors['email']); ?></div>
                            <?php endif; ?>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                            <i class="bi bi-envelope-check me-1"></i> Send Reset Link
                        </button>
                    </form>

                    <p class="text-center text-secondary small mt-4 mb-0">
                        Remembered your password?
                        <a href="<?= e(BASE_URL); ?>/login.php" class="fw-semibold">Back to Sign In</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
