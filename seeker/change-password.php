<?php
/**
 * Job Seeker Change Password Page (Protected)
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('seeker');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('seeker/change-password.php');
    }

    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($currentPassword === '') {
        $errors['current_password'] = 'Please enter your current password.';
    }

    if (strlen($newPassword) < 8) {
        $errors['new_password'] = 'New password must be at least 8 characters long.';
    } elseif ($currentPassword !== '' && $newPassword === $currentPassword) {
        $errors['new_password'] = 'New password must be different from your current password.';
    }

    if ($confirmPassword === '' || $newPassword !== $confirmPassword) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if ($errors === []) {
        try {
            $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $userId]);
            $storedHash = $stmt->fetchColumn();

            if ($storedHash === false || !password_verify($currentPassword, (string) $storedHash)) {
                $errors['current_password'] = 'Current password is incorrect.';
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmtUpdate = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
                $stmtUpdate->execute([
                    ':password' => $newHash,
                    ':id'       => $userId,
                ]);

                set_flash('success', 'Your password has been updated successfully.');
                redirect('seeker/change-password.php');
            }
        } catch (PDOException $e) {
            error_log('Seeker change password error: ' . $e->getMessage());
            $errors['general'] = 'Unable to update your password right now. Please try again.';
        }
    }
}

$completion = get_seeker_profile_completion($pdo, $userId);

$pageTitle = 'Change Password';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/seeker_sidebar.php'; ?>

            <section class="col-lg-9">
                <div class="card portal-card p-4 p-md-5" style="max-width: 680px;">
                    <h1 class="h3 fw-bold mb-1">Change Password</h1>
                    <p class="text-secondary small mb-4">
                        Keep your account secure by using a strong password.
                    </p>

                    <?php if (!empty($errors['general'])): ?>
                        <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                            <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                            <div><?= e($errors['general']); ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(BASE_URL); ?>/seeker/change-password.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">

                        <div class="mb-3">
                            <label for="current_password" class="form-label fw-medium">Current Password <span class="text-danger">*</span></label>
                            <input type="password"
                                   class="form-control <?= !empty($errors['current_password']) ? 'is-invalid' : ''; ?>"
                                   id="current_password"
                                   name="current_password"
                                   required>
                            <?php if (!empty($errors['current_password'])): ?>
                                <div class="invalid-feedback"><?= e($errors['current_password']); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="new_password" class="form-label fw-medium">New Password <span class="text-danger">*</span></label>
                            <input type="password"
                                   class="form-control <?= !empty($errors['new_password']) ? 'is-invalid' : ''; ?>"
                                   id="new_password"
                                   name="new_password"
                                   placeholder="Min. 8 characters"
                                   required>
                            <?php if (!empty($errors['new_password'])): ?>
                                <div class="invalid-feedback"><?= e($errors['new_password']); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <label for="confirm_password" class="form-label fw-medium">Confirm New Password <span class="text-danger">*</span></label>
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

                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-shield-check me-1"></i> Update Password
                        </button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
