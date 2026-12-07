<?php
/**
 * Employer Company Profile Page (Protected)
 * Logo upload (with replace/remove), about, website, industry, size aur location edit karta hai.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('employer');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$company = get_employer_company($pdo, $userId);
$errors = [];

$locations = [];
try {
    $locations = $pdo->query('SELECT id, city, state FROM locations WHERE status = 1 ORDER BY city ASC')->fetchAll();
} catch (PDOException $e) {
    error_log('Company profile locations error: ' . $e->getMessage());
}

$allowedSizes = ['1-10', '11-50', '51-200', '201-500', '501-1000', '1000+'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('employer/company-profile.php');
    }

    $action = (string) ($_POST['action'] ?? 'save_company');

    if ($action === 'remove_logo' && $company !== null) {
        $oldLogo = trim((string) ($company['logo'] ?? ''));
        if ($oldLogo !== '') {
            try {
                $stmtDelLogo = $pdo->prepare('UPDATE companies SET logo = NULL WHERE id = :id AND user_id = :user_id');
                $stmtDelLogo->execute([
                    ':id'      => (int) $company['id'],
                    ':user_id' => $userId,
                ]);
                $oldPath = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($oldLogo);
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
                set_flash('info', 'Company logo removed.');
            } catch (PDOException $e) {
                error_log('Remove logo error: ' . $e->getMessage());
                set_flash('danger', 'Unable to remove company logo.');
            }
        }
        redirect('employer/company-profile.php');
    } elseif ($action === 'save_company') {
        $name = (string) sanitize($_POST['name'] ?? '');
        $website = trim((string) sanitize($_POST['website'] ?? ''));
        $industry = (string) sanitize($_POST['industry'] ?? '');
        $size = (string) sanitize($_POST['size'] ?? '');
        $locationId = filter_input(INPUT_POST, 'location_id', FILTER_VALIDATE_INT) ?: 0;
        $about = (string) sanitize($_POST['about'] ?? '');

        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors[] = 'Company name must be between 2 and 150 characters.';
        }

        if ($website !== '') {
            if (!filter_var($website, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $website)) {
                $errors[] = 'Please enter a valid website URL starting with http:// or https://.';
            } elseif (mb_strlen($website) > 255) {
                $errors[] = 'Website URL cannot exceed 255 characters.';
            }
        }

        if (mb_strlen($industry) > 100) {
            $errors[] = 'Industry cannot exceed 100 characters.';
        }

        if ($size !== '' && !in_array($size, $allowedSizes, true)) {
            $size = '';
        }

        if (mb_strlen($about) > 3000) {
            $errors[] = 'About description cannot exceed 3000 characters.';
        }

        $oldLogo = $company ? trim((string) ($company['logo'] ?? '')) : '';
        $newLogo = $oldLogo !== '' ? $oldLogo : null;
        $uploadedNewLogo = false;

        if (!empty($_FILES['logo']) && (int) ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadResult = upload_file(
                $_FILES['logo'],
                LOGO_UPLOAD_PATH,
                ['jpg', 'jpeg', 'png', 'webp'],
                MAX_IMAGE_SIZE,
                'logo_'
            );
            if (!$uploadResult['success']) {
                $errors[] = (string) $uploadResult['error'];
            } else {
                $newLogo = (string) $uploadResult['filename'];
                $uploadedNewLogo = true;
            }
        }

        if ($errors === []) {
            try {
                if ($company !== null) {
                    $stmtUpd = $pdo->prepare(
                        'UPDATE companies
                         SET name = :name, logo = :logo, website = :website, about = :about,
                             industry = :industry, size = :size, location_id = :location_id
                         WHERE id = :id AND user_id = :user_id'
                    );
                    $stmtUpd->execute([
                        ':name'        => $name,
                        ':logo'        => $newLogo,
                        ':website'     => $website !== '' ? $website : null,
                        ':about'       => $about !== '' ? $about : null,
                        ':industry'    => $industry !== '' ? $industry : null,
                        ':size'        => $size !== '' ? $size : null,
                        ':location_id' => $locationId > 0 ? $locationId : null,
                        ':id'          => (int) $company['id'],
                        ':user_id'     => $userId,
                    ]);
                } else {
                    $stmtIns = $pdo->prepare(
                        'INSERT INTO companies (user_id, name, logo, website, about, industry, size, location_id)
                         VALUES (:user_id, :name, :logo, :website, :about, :industry, :size, :location_id)'
                    );
                    $stmtIns->execute([
                        ':user_id'     => $userId,
                        ':name'        => $name,
                        ':logo'        => $newLogo,
                        ':website'     => $website !== '' ? $website : null,
                        ':about'       => $about !== '' ? $about : null,
                        ':industry'    => $industry !== '' ? $industry : null,
                        ':size'        => $size !== '' ? $size : null,
                        ':location_id' => $locationId > 0 ? $locationId : null,
                    ]);
                }

                if ($uploadedNewLogo && $oldLogo !== '' && $oldLogo !== $newLogo) {
                    $oldPath = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($oldLogo);
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }

                set_flash('success', 'Company profile saved successfully.');
                redirect('employer/company-profile.php');
            } catch (PDOException $e) {
                if ($uploadedNewLogo && $newLogo !== null) {
                    $newPath = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($newLogo);
                    if (is_file($newPath)) {
                        @unlink($newPath);
                    }
                }
                error_log('Save company profile error: ' . $e->getMessage());
                $errors[] = 'Unable to save company profile. Please try again.';
            }
        } elseif ($uploadedNewLogo && $newLogo !== null) {
            $newPath = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($newLogo);
            if (is_file($newPath)) {
                @unlink($newPath);
            }
        }
    }
}

// Form values populate karein
$formValues = [
    'name'        => (string) ($_POST['name'] ?? ($company['name'] ?? '')),
    'website'     => (string) ($_POST['website'] ?? ($company['website'] ?? '')),
    'industry'    => (string) ($_POST['industry'] ?? ($company['industry'] ?? '')),
    'size'        => (string) ($_POST['size'] ?? ($company['size'] ?? '')),
    'location_id' => isset($_POST['location_id']) ? (int) $_POST['location_id'] : (int) ($company['location_id'] ?? 0),
    'about'       => (string) ($_POST['about'] ?? ($company['about'] ?? '')),
];

$logoFile = $company ? trim((string) ($company['logo'] ?? '')) : '';
$hasLogo = $logoFile !== '' && is_file(LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($logoFile));
$logoUrl = $hasLogo ? LOGO_UPLOAD_URL . '/' . basename($logoFile) : '';

$pageTitle = 'Company Profile';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger shadow-sm" role="alert">
                <ul class="mb-0 small">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/employer_sidebar.php'; ?>

            <section class="col-lg-9">
                <div class="card portal-card p-4 p-md-5">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
                        <div>
                            <h1 class="h3 fw-bold mb-1">Company Profile</h1>
                            <p class="text-secondary small mb-0">
                                Showcase your organization details and branding to job seekers.
                            </p>
                        </div>
                        <?php if ($company !== null): ?>
                            <a href="<?= e(BASE_URL); ?>/company.php?id=<?= (int) $company['id']; ?>" class="btn btn-soft-primary btn-sm">
                                <i class="bi bi-eye me-1"></i> View Public Page
                            </a>
                        <?php endif; ?>
                    </div>

                    <?php if ($hasLogo): ?>
                        <div class="mb-3 d-flex align-items-center gap-3 p-3 rounded-3 border bg-light bg-opacity-50">
                            <img src="<?= e($logoUrl); ?>" alt="Company logo" class="rounded-3 border object-fit-cover" style="width: 68px; height: 68px;">
                            <div class="flex-grow-1 small text-secondary">Current company logo</div>
                            <form method="POST" action="<?= e(BASE_URL); ?>/employer/company-profile.php" onsubmit="return confirm('Remove company logo?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                <input type="hidden" name="action" value="remove_logo">
                                <button type="submit" class="btn btn-outline-danger btn-sm">Remove Logo</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(BASE_URL); ?>/employer/company-profile.php" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                        <input type="hidden" name="action" value="save_company">

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="companyName" class="form-label small fw-semibold">Company Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="companyName" name="name"
                                       value="<?= e($formValues['name']); ?>" maxlength="150" required>
                            </div>

                            <div class="col-md-6">
                                <label for="companyLogo" class="form-label small fw-semibold">Company Logo (JPG, PNG, WEBP — max 2 MB)</label>
                                <input type="file" class="form-control" id="companyLogo" name="logo" accept=".jpg,.jpeg,.png,.webp">
                            </div>

                            <div class="col-md-6">
                                <label for="companyWebsite" class="form-label small fw-semibold">Website</label>
                                <input type="url" class="form-control" id="companyWebsite" name="website"
                                       value="<?= e($formValues['website']); ?>" placeholder="https://yourcompany.com">
                            </div>

                            <div class="col-md-6">
                                <label for="companyIndustry" class="form-label small fw-semibold">Industry</label>
                                <input type="text" class="form-control" id="companyIndustry" name="industry"
                                       value="<?= e($formValues['industry']); ?>" maxlength="100"
                                       placeholder="e.g. Information Technology, FinTech">
                            </div>

                            <div class="col-md-6">
                                <label for="companySize" class="form-label small fw-semibold">Company Size</label>
                                <select class="form-select" id="companySize" name="size">
                                    <option value="">Select Company Size</option>
                                    <?php foreach ($allowedSizes as $sz): ?>
                                        <option value="<?= e($sz); ?>" <?= $formValues['size'] === $sz ? 'selected' : ''; ?>>
                                            <?= e($sz); ?> employees
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label for="companyLocation" class="form-label small fw-semibold">Headquarters / Location</label>
                                <select class="form-select" id="companyLocation" name="location_id">
                                    <option value="">Select Location</option>
                                    <?php foreach ($locations as $loc): ?>
                                        <?php
                                        $lid = (int) $loc['id'];
                                        $city = (string) $loc['city'];
                                        $state = (string) $loc['state'];
                                        $locLabel = strcasecmp($city, 'Remote') === 0 ? $city : $city . ', ' . $state;
                                        ?>
                                        <option value="<?= $lid; ?>" <?= $formValues['location_id'] === $lid ? 'selected' : ''; ?>>
                                            <?= e($locLabel); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="companyAbout" class="form-label small fw-semibold">About Company</label>
                            <textarea class="form-control" id="companyAbout" name="about" rows="5" maxlength="3000"
                                      placeholder="Tell candidates about your mission, products, and work culture..."><?= e($formValues['about']); ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i> Save Company Profile
                        </button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
