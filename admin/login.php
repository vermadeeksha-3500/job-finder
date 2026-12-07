<?php
/**
 * Separate Admin Login Page
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    $currentRole = strtolower((string) ($_SESSION['role'] ?? ''));
    if ($currentRole === 'admin') {
        redirect('admin/dashboard.php');
    }
    set_flash('warning', 'You do not have permission to access the Admin Portal.');
    redirect(dashboard_path_for_role($currentRole));
}

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('admin/login.php');
    }

    $email = strtolower((string) sanitize($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid admin email address.';
    }

    if ($password === '') {
        $errors['password'] = 'Please enter your password.';
    }

    if ($errors === []) {
        $stmt = $pdo->prepare(
            "SELECT id, name, email, password, role, status
             FROM users
             WHERE email = :email AND role = 'admin'
             LIMIT 1"
        );
        $stmt->execute([':email' => $email]);
        $admin = $stmt->fetch();

        if (!$admin || !password_verify($password, (string) $admin['password'])) {
            $errors['general'] = 'Invalid administrator credentials.';
        } elseif (strtolower((string) $admin['status']) !== 'active') {
            $errors['general'] = 'This administrator account is currently ' . (string) $admin['status'] . '.';
        } else {
            if (password_needs_rehash((string) $admin['password'], PASSWORD_DEFAULT)) {
                $rehashStmt = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
                $rehashStmt->execute([
                    ':password' => password_hash($password, PASSWORD_DEFAULT),
                    ':id'       => (int) $admin['id'],
                ]);
            }

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $admin['id'];
            $_SESSION['user_name'] = (string) $admin['name'];
            $_SESSION['user_email'] = (string) $admin['email'];
            $_SESSION['role'] = 'admin';
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            unset($_SESSION['redirect_after_login']);

            set_flash('success', 'Welcome to the Admin Panel, ' . (string) $admin['name'] . '.');
            redirect('admin/dashboard.php');
        }
    }
}

$pageTitle = 'Admin Login';
require_once __DIR__ . '/../includes/header.php';
?>

<main class="py-5 flex-grow-1 bg-light d-flex align-items-center">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-5 col-md-7">
                <div class="card portal-card p-4 p-md-5 border-top border-4 border-primary">
                    <div class="text-center mb-4">
                        <span class="role-badge d-inline-block mb-2">
                            <i class="bi bi-shield-lock me-1"></i>Admin Portal
                        </span>
                        <h1 class="h3 fw-bold mb-1">Administrator Sign In</h1>
                        <p class="text-secondary small mb-0">
                            Restricted access for <?= e(SITE_NAME); ?> administrators only.
                        </p>
                    </div>

                    <?= render_flash(); ?>

                    <?php if (!empty($errors['general'])): ?>
                        <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                            <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                            <div><?= e($errors['general']); ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(BASE_URL); ?>/admin/login.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">

                        <div class="mb-3">
                            <label for="email" class="form-label fw-medium">Admin Email</label>
                            <input type="email"
                                   class="form-control <?= !empty($errors['email']) ? 'is-invalid' : ''; ?>"
                                   id="email"
                                   name="email"
                                   value="<?= e($email); ?>"
                                   placeholder="admin@jobportal.local"
                                   required
                                   autofocus>
                            <?php if (!empty($errors['email'])): ?>
                                <div class="invalid-feedback"><?= e($errors['email']); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <label for="password" class="form-label fw-medium">Password</label>
                            <input type="password"
                                   class="form-control <?= !empty($errors['password']) ? 'is-invalid' : ''; ?>"
                                   id="password"
                                   name="password"
                                   placeholder="Enter admin password"
                                   required>
                            <?php if (!empty($errors['password'])): ?>
                                <div class="invalid-feedback"><?= e($errors['password']); ?></div>
                            <?php endif; ?>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                            <i class="bi bi-shield-check me-1"></i> Sign In to Admin Panel
                        </button>
                    </form>

                    <div class="text-center small mt-4">
                        <a href="<?= e(BASE_URL); ?>/login.php" class="text-secondary">
                            <i class="bi bi-arrow-left me-1"></i>Back to User Login
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
