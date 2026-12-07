<?php
/**
 * Reset Password Page (Token Verification & Password Update)
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect(dashboard_path_for_role((string) ($_SESSION['role'] ?? '')));
}

$rawToken = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));
$errors = [];
$resetRecord = null;
$tokenValid = false;

if ($rawToken !== '' && preg_match('/^[a-f0-9]{64}$/i', $rawToken)) {
    try {
        ensure_password_resets_table($pdo);

        $tokenHash = hash('sha256', $rawToken);
        $now = date('Y-m-d H:i:s');

        $stmtToken = $pdo->prepare(
            'SELECT pr.id, pr.email, u.id AS user_id, u.role, u.status
             FROM password_resets pr
             INNER JOIN users u ON u.email = pr.email
             WHERE pr.token = :token
               AND pr.used_at IS NULL
               AND pr.expires_at > :now
             LIMIT 1'
        );
        $stmtToken->execute([
            ':token' => $tokenHash,
            ':now'   => $now,
        ]);
        $resetRecord = $stmtToken->fetch();

        if ($resetRecord && strtolower((string) $resetRecord['status']) === 'active') {
            $tokenValid = true;
        }
    } catch (Throwable $e) {
        error_log('Reset token validation error: ' . $e->getMessage());
        $errors['general'] = 'Unable to verify reset token. Please try again later.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('reset-password.php?token=' . urlencode($rawToken));
    }

    if (!$tokenValid || !$resetRecord) {
        set_flash('danger', 'This password reset link is invalid or has expired.');
        redirect('forgot-password.php');
    }

    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (strlen($password) < 8) {
        $errors['password'] = 'New password must be at least 8 characters long.';
    }

    if ($confirmPassword === '' || $password !== $confirmPassword) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if ($errors === []) {
        try {
            $pdo->beginTransaction();

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $stmtUpdate = $pdo->prepare(
                'UPDATE users SET password = :password WHERE id = :user_id'
            );
            $stmtUpdate->execute([
                ':password' => $hashedPassword,
                ':user_id'  => (int) $resetRecord['user_id'],
            ]);

            $stmtMarkUsed = $pdo->prepare(
                'UPDATE password_resets SET used_at = :used_at WHERE id = :id'
            );
            $stmtMarkUsed->execute([
                ':used_at' => date('Y-m-d H:i:s'),
                ':id'      => (int) $resetRecord['id'],
            ]);

            // Us email ke baaki unused tokens bhi clean karein
            $stmtCleanup = $pdo->prepare(
                'DELETE FROM password_resets WHERE email = :email AND id <> :id'
            );
            $stmtCleanup->execute([
                ':email' => (string) $resetRecord['email'],
                ':id'    => (int) $resetRecord['id'],
            ]);

            $pdo->commit();

            set_flash('success', 'Your password has been reset successfully. Please sign in.');
            $targetLogin = strtolower((string) $resetRecord['role']) === 'admin' ? 'admin/login.php' : 'login.php';
            redirect($targetLogin);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Reset password update error: ' . $e->getMessage());
            $errors['general'] = 'Failed to reset your password. Please try again.';
        }
    }
}

$pageTitle = 'Reset Password';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-5 flex-grow-1 bg-light bg-opacity-50 d-flex align-items-center">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-5 col-md-7">
                <div class="card portal-card p-4 p-md-5">
                    <div class="text-center mb-4">
                        <span class="badge badge-soft-primary mb-2">Security</span>
                        <h1 class="h3 fw-bold mb-1">Set a New Password</h1>
                        <p class="text-secondary small mb-0">
                            Choose a strong password for your <?= e(SITE_NAME); ?> account.
                        </p>
                    </div>

                    <?= render_flash(); ?>

                    <?php if (!empty($errors['general'])): ?>
                        <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                            <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                            <div><?= e($errors['general']); ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if (!$tokenValid): ?>
                        <div class="alert alert-danger mb-4" role="alert">
                            <i class="bi bi-shield-exclamation me-2"></i>
                            This password reset link is invalid, already used, or has expired.
                        </div>
                        <a href="<?= e(BASE_URL); ?>/forgot-password.php" class="btn btn-primary w-100 py-2 fw-semibold">
                            Request New Reset Link
                        </a>
                    <?php else: ?>
                        <form method="POST" action="<?= e(BASE_URL); ?>/reset-password.php" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                            <input type="hidden" name="token" value="<?= e($rawToken); ?>">

                            <div class="mb-3">
                                <label for="password" class="form-label fw-medium">New Password</label>
                                <input type="password"
                                       class="form-control <?= !empty($errors['password']) ? 'is-invalid' : ''; ?>"
                                       id="password"
                                       name="password"
                                       placeholder="Min. 8 characters"
                                       required
                                       autofocus>
                                <?php if (!empty($errors['password'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['password']); ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="mb-4">
                                <label for="confirm_password" class="form-label fw-medium">Confirm New Password</label>
                                <input type="password"
                                       class="form-control <?= !empty($errors['confirm_password']) ? 'is-invalid' : ''; ?>"
                                       id="confirm_password"
                                       name="confirm_password"
                                       placeholder="Re-enter new password"
                                       required>
                                <?php if (!empty($errors['confirm_password'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['confirm_password']); ?></div>
                                <?php endif; ?>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                                <i class="bi bi-check2-circle me-1"></i> Reset Password
                            </button>
                        </form>
                    <?php endif; ?>

                    <p class="text-center text-secondary small mt-4 mb-0">
                        <a href="<?= e(BASE_URL); ?>/login.php" class="fw-semibold">Back to Sign In</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
