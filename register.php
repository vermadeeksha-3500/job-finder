<?php
/**
 * User Registration Page (Job Seeker & Employer)
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect(dashboard_path_for_role((string) ($_SESSION['role'] ?? '')));
}

$errors = [];
$selectedRole = strtolower((string) sanitize($_GET['role'] ?? 'seeker'));
if (!in_array($selectedRole, ['seeker', 'employer'], true)) {
    $selectedRole = 'seeker';
}

$old = [
    'role'         => $selectedRole,
    'name'         => '',
    'email'        => '',
    'mobile'       => '',
    'company_name' => '',
];

// Check karein ki site settings mein registration allowed hai ya nahi
$registrationAllowed = true;
try {
    $stmtSetting = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'allow_registration' LIMIT 1");
    $stmtSetting->execute();
    $settingVal = $stmtSetting->fetchColumn();
    if ($settingVal !== false && (string) $settingVal === '0') {
        $registrationAllowed = false;
    }
} catch (PDOException $e) {
    // Settings table available na ho toh default true rakhein
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('register.php');
    }

    if (!$registrationAllowed) {
        set_flash('danger', 'New user registration is currently disabled by the administrator.');
        redirect('register.php');
    }

    $role = strtolower((string) sanitize($_POST['role'] ?? 'seeker'));
    $name = (string) sanitize($_POST['name'] ?? '');
    $email = strtolower((string) sanitize($_POST['email'] ?? ''));
    $mobile = (string) sanitize($_POST['mobile'] ?? '');
    $companyName = (string) sanitize($_POST['company_name'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    $old = [
        'role'         => in_array($role, ['seeker', 'employer'], true) ? $role : 'seeker',
        'name'         => $name,
        'email'        => $email,
        'mobile'       => $mobile,
        'company_name' => $companyName,
    ];

    if (!in_array($role, ['seeker', 'employer'], true)) {
        $errors['role'] = 'Please select a valid account type.';
    }

    if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $errors['name'] = 'Full name must be between 2 and 120 characters.';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 191) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if ($mobile !== '') {
        $cleanMobile = preg_replace('/[\s\-\(\)]/', '', $mobile) ?? $mobile;
        if (!preg_match('/^\+?[0-9]{10,15}$/', $cleanMobile)) {
            $errors['mobile'] = 'Please enter a valid 10 to 15 digit mobile number.';
        } else {
            $mobile = $cleanMobile;
        }
    }

    if ($role === 'employer') {
        if ($companyName === '' || mb_strlen($companyName) < 2 || mb_strlen($companyName) > 150) {
            $errors['company_name'] = 'Company name must be between 2 and 150 characters.';
        }
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters long.';
    }

    if ($confirmPassword === '' || $password !== $confirmPassword) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    // Duplicate email check
    if (!isset($errors['email'])) {
        $stmtCheck = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmtCheck->execute([':email' => $email]);
        if ($stmtCheck->fetch()) {
            $errors['email'] = 'An account with this email address already exists.';
        }
    }

    if ($errors === []) {
        try {
            $pdo->beginTransaction();

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $stmtUser = $pdo->prepare(
                'INSERT INTO users (name, email, mobile, password, role, status)
                 VALUES (:name, :email, :mobile, :password, :role, :status)'
            );
            $stmtUser->execute([
                ':name'     => $name,
                ':email'    => $email,
                ':mobile'   => $mobile !== '' ? $mobile : null,
                ':password' => $hashedPassword,
                ':role'     => $role,
                ':status'   => 'active',
            ]);

            $userId = (int) $pdo->lastInsertId();

            if ($role === 'seeker') {
                $stmtProfile = $pdo->prepare('INSERT INTO seeker_profiles (user_id) VALUES (:user_id)');
                $stmtProfile->execute([':user_id' => $userId]);
            } elseif ($role === 'employer') {
                $stmtCompany = $pdo->prepare(
                    'INSERT INTO companies (user_id, name) VALUES (:user_id, :name)'
                );
                $stmtCompany->execute([
                    ':user_id' => $userId,
                    ':name'    => $companyName,
                ]);
            }

            $pdo->commit();

            // Registration welcome email send karein
            $roleLabel = $role === 'employer' ? 'Employer' : 'Job Seeker';
            $loginUrl = portal_base_url_full() . '/login.php';
            $welcomeHtml = '<h2 style="margin-top:0;color:#0F172A;">Welcome to ' . e(SITE_NAME) . ', ' . e($name) . '!</h2>'
                . '<p>Your <strong>' . e($roleLabel) . '</strong> account has been created successfully.</p>'
                . ($role === 'employer'
                    ? '<p>You can now complete your company profile and post job openings for review.</p>'
                    : '<p>You can now complete your profile, upload your resume, and apply for jobs.</p>')
                . '<p style="margin-top:24px;"><a href="' . e($loginUrl) . '" style="background:#2563EB;color:#FFFFFF;padding:10px 20px;border-radius:6px;text-decoration:none;font-weight:600;">Sign In to Your Account</a></p>';
            send_portal_email($email, $name, 'Welcome to ' . SITE_NAME, $welcomeHtml);

            set_flash('success', 'Registration successful! Please log in with your credentials.');
            redirect('login.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Registration error: ' . $e->getMessage());
            $errors['general'] = 'Something went wrong while creating your account. Please try again.';
        }
    }
}

$pageTitle = 'Create Account';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-6 col-md-8">
                <div class="card portal-card p-4 p-md-5">
                    <div class="text-center mb-4">
                        <span class="badge badge-soft-primary mb-2">Join <?= e(SITE_NAME); ?></span>
                        <h1 class="h3 fw-bold mb-1">Create Your Account</h1>
                        <p class="text-secondary small mb-0">
                            Choose whether you are looking for jobs or hiring talent.
                        </p>
                    </div>

                    <?= render_flash(); ?>

                    <?php if (!empty($errors['general'])): ?>
                        <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                            <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                            <div><?= e($errors['general']); ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if (!$registrationAllowed): ?>
                        <div class="alert alert-warning mb-0" role="alert">
                            <i class="bi bi-info-circle me-2"></i>
                            New registrations are currently closed. Please check back later.
                        </div>
                    <?php else: ?>
                        <form method="POST" action="<?= e(BASE_URL); ?>/register.php" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">

                            <!-- Role Selector -->
                            <div class="mb-4">
                                <label class="form-label fw-semibold">I want to register as <span class="text-danger">*</span></label>
                                <div class="row g-3">
                                    <div class="col-6">
                                        <input type="radio" class="btn-check" name="role" id="roleSeeker" value="seeker"
                                            <?= $old['role'] === 'seeker' ? 'checked' : ''; ?>>
                                        <label class="btn btn-outline-primary w-100 py-3 rounded-3 d-flex flex-column align-items-center gap-1" for="roleSeeker">
                                            <i class="bi bi-person-badge fs-4"></i>
                                            <span class="fw-semibold">Job Seeker</span>
                                            <small class="opacity-75">Find &amp; apply for jobs</small>
                                        </label>
                                    </div>
                                    <div class="col-6">
                                        <input type="radio" class="btn-check" name="role" id="roleEmployer" value="employer"
                                            <?= $old['role'] === 'employer' ? 'checked' : ''; ?>>
                                        <label class="btn btn-outline-primary w-100 py-3 rounded-3 d-flex flex-column align-items-center gap-1" for="roleEmployer">
                                            <i class="bi bi-building fs-4"></i>
                                            <span class="fw-semibold">Employer</span>
                                            <span class="small opacity-75">Post jobs &amp; hire</span>
                                        </label>
                                    </div>
                                </div>
                                <?php if (!empty($errors['role'])): ?>
                                    <div class="text-danger small mt-1"><?= e($errors['role']); ?></div>
                                <?php endif; ?>
                            </div>

                            <!-- Full Name -->
                            <div class="mb-3">
                                <label for="name" class="form-label fw-medium">Full Name <span class="text-danger">*</span></label>
                                <input type="text"
                                       class="form-control <?= !empty($errors['name']) ? 'is-invalid' : ''; ?>"
                                       id="name"
                                       name="name"
                                       value="<?= e($old['name']); ?>"
                                       placeholder="Enter your full name"
                                       required>
                                <?php if (!empty($errors['name'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['name']); ?></div>
                                <?php endif; ?>
                            </div>

                            <!-- Company Name (Employer Only) -->
                            <div class="mb-3 <?= $old['role'] === 'employer' ? '' : 'd-none'; ?>" id="companyNameWrapper">
                                <label for="company_name" class="form-label fw-medium">Company Name <span class="text-danger">*</span></label>
                                <input type="text"
                                       class="form-control <?= !empty($errors['company_name']) ? 'is-invalid' : ''; ?>"
                                       id="company_name"
                                       name="company_name"
                                       value="<?= e($old['company_name']); ?>"
                                       placeholder="e.g. NexusTech Solutions">
                                <?php if (!empty($errors['company_name'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['company_name']); ?></div>
                                <?php endif; ?>
                            </div>

                            <!-- Email -->
                            <div class="mb-3">
                                <label for="email" class="form-label fw-medium">Email Address <span class="text-danger">*</span></label>
                                <input type="email"
                                       class="form-control <?= !empty($errors['email']) ? 'is-invalid' : ''; ?>"
                                       id="email"
                                       name="email"
                                       value="<?= e($old['email']); ?>"
                                       placeholder="you@example.com"
                                       required>
                                <?php if (!empty($errors['email'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['email']); ?></div>
                                <?php endif; ?>
                            </div>

                            <!-- Mobile -->
                            <div class="mb-3">
                                <label for="mobile" class="form-label fw-medium">Mobile Number <span class="text-muted small">(Optional)</span></label>
                                <input type="tel"
                                       class="form-control <?= !empty($errors['mobile']) ? 'is-invalid' : ''; ?>"
                                       id="mobile"
                                       name="mobile"
                                       value="<?= e($old['mobile']); ?>"
                                       placeholder="e.g. 9876543210">
                                <?php if (!empty($errors['mobile'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['mobile']); ?></div>
                                <?php endif; ?>
                            </div>

                            <!-- Password & Confirm Password -->
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label for="password" class="form-label fw-medium">Password <span class="text-danger">*</span></label>
                                    <input type="password"
                                           class="form-control <?= !empty($errors['password']) ? 'is-invalid' : ''; ?>"
                                           id="password"
                                           name="password"
                                           placeholder="Min. 8 characters"
                                           required>
                                    <?php if (!empty($errors['password'])): ?>
                                        <div class="invalid-feedback"><?= e($errors['password']); ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6">
                                    <label for="confirm_password" class="form-label fw-medium">Confirm Password <span class="text-danger">*</span></label>
                                    <input type="password"
                                           class="form-control <?= !empty($errors['confirm_password']) ? 'is-invalid' : ''; ?>"
                                           id="confirm_password"
                                           name="confirm_password"
                                           placeholder="Re-enter password"
                                           required>
                                    <?php if (!empty($errors['confirm_password'])): ?>
                                        <div class="invalid-feedback"><?= e($errors['confirm_password']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                                <i class="bi bi-person-plus me-1"></i> Create Account
                            </button>
                        </form>
                    <?php endif; ?>

                    <p class="text-center text-secondary small mt-4 mb-0">
                        Already have an account?
                        <a href="<?= e(BASE_URL); ?>/login.php" class="fw-semibold">Sign in here</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const roleInputs = document.querySelectorAll('input[name="role"]');
    const companyWrapper = document.getElementById('companyNameWrapper');
    const companyInput = document.getElementById('company_name');

    function toggleCompanyField() {
        const checked = document.querySelector('input[name="role"]:checked');
        const isEmployer = checked && checked.value === 'employer';
        if (companyWrapper && companyInput) {
            companyWrapper.classList.toggle('d-none', !isEmployer);
            companyInput.required = isEmployer;
        }
    }

    roleInputs.forEach(function (input) {
        input.addEventListener('change', toggleCompanyField);
    });
    toggleCompanyField();
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
