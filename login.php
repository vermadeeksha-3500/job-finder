<?php
/**
 * User Login Page (Job Seeker & Employer)
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect(dashboard_path_for_role((string) ($_SESSION['role'] ?? '')));
}

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('login.php');
    }

    $email = strtolower((string) sanitize($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if ($password === '') {
        $errors['password'] = 'Please enter your password.';
    }

    if ($errors === []) {
        $stmt = $pdo->prepare(
            'SELECT id, name, email, password, role, status
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password'])) {
            $errors['general'] = 'Invalid email address or password.';
        } else {
            $role = strtolower((string) $user['role']);
            $status = strtolower((string) $user['status']);

            if ($role === 'admin') {
                $errors['general'] = 'Administrator accounts must sign in via the Admin Login page.';
            } elseif (!in_array($role, ['seeker', 'employer'], true)) {
                $errors['general'] = 'Your account role is not authorized to sign in here.';
            } elseif ($status !== 'active') {
                $errors['general'] = 'Your account is currently ' . $status . '. Please contact support.';
            } else {
                // Zaroorat ho toh password hash upgrade karein
                if (password_needs_rehash((string) $user['password'], PASSWORD_DEFAULT)) {
                    $rehashStmt = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
                    $rehashStmt->execute([
                        ':password' => password_hash($password, PASSWORD_DEFAULT),
                        ':id'       => (int) $user['id'],
                    ]);
                }

                // Session fixation se bachav ke liye session ID regenerate karein
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['user_name'] = (string) $user['name'];
                $_SESSION['user_email'] = (string) $user['email'];
                $_SESSION['role'] = $role;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $intended = (string) ($_SESSION['redirect_after_login'] ?? '');
                unset($_SESSION['redirect_after_login']);

                set_flash('success', 'Welcome back, ' . (string) $user['name'] . '!');

                // Role ke mutabik seeker/dashboard.php ya employer/dashboard.php (ya safe intended job/company page) par bhejein
                $basePrefix = rtrim(BASE_URL, '/');
                $rolePrefix = $basePrefix . '/' . $role . '/';
                $isSafePublicReturn = str_starts_with($intended, $basePrefix . '/job-details.php')
                    || str_starts_with($intended, $basePrefix . '/company.php');
                $hasTraversal = str_contains($intended, '..') || str_starts_with($intended, '//');
                if ($intended !== '' && !$hasTraversal && (str_starts_with($intended, $rolePrefix) || $isSafePublicReturn)) {
                    redirect($intended);
                }

                redirect(dashboard_path_for_role($role));
            }
        }
    }
}

$pageTitle = 'Sign In';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-5 flex-grow-1 bg-light bg-opacity-50 d-flex align-items-center">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-5 col-md-7">
                <div class="card portal-card p-4 p-md-5">
                    <div class="text-center mb-4">
                        <span class="badge badge-soft-primary mb-2">Welcome Back</span>
                        <h1 class="h3 fw-bold mb-1">Sign In to <?= e(SITE_NAME); ?></h1>
                        <p class="text-secondary small mb-0">
                            Access your Job Seeker or Employer dashboard.
                        </p>
                    </div>

                    <?= render_flash(); ?>

                    <?php if (!empty($errors['general'])): ?>
                        <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                            <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                            <div><?= e($errors['general']); ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(BASE_URL); ?>/login.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">

                        <div class="mb-3">
                            <label for="email" class="form-label fw-medium">Email Address</label>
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

                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="password" class="form-label fw-medium mb-0">Password</label>
                                <a href="<?= e(BASE_URL); ?>/forgot-password.php" class="small">Forgot password?</a>
                            </div>
                            <input type="password"
                                   class="form-control <?= !empty($errors['password']) ? 'is-invalid' : ''; ?>"
                                   id="password"
                                   name="password"
                                   placeholder="Enter your password"
                                   required>
                            <?php if (!empty($errors['password'])): ?>
                                <div class="invalid-feedback"><?= e($errors['password']); ?></div>
                            <?php endif; ?>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold mt-2">
                            <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
                        </button>
                    </form>

                    <hr class="my-4 border-secondary-subtle">

                    <div class="text-center small text-secondary">
                        <p class="mb-2">
                            Don't have an account?
                            <a href="<?= e(BASE_URL); ?>/register.php" class="fw-semibold">Create one</a>
                        </p>
                        <p class="mb-0">
                            Administrator?
                            <a href="<?= e(BASE_URL); ?>/admin/login.php" class="text-secondary text-decoration-underline">Admin Login</a>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
