<?php
/**
 * Admin Site Settings Page (Protected)
 * Site name, tagline, logo upload, contact email, phone aur social links manage karta hai.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$settings = get_site_settings($pdo);
$errors = [];

$socialKeys = [
    'social_facebook'  => 'Facebook URL',
    'social_linkedin'  => 'LinkedIn URL',
    'social_twitter'   => 'X (Twitter) URL',
    'social_instagram' => 'Instagram URL',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('admin/settings.php');
    }

    $action = (string) ($_POST['action'] ?? 'save_settings');

    if ($action === 'remove_logo') {
        $oldLogo = trim($settings['site_logo'] ?? '');
        if ($oldLogo !== '') {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO settings (setting_key, setting_value) VALUES ('site_logo', '')
                     ON DUPLICATE KEY UPDATE setting_value = ''"
                );
                $stmt->execute();

                $oldPath = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($oldLogo);
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
                set_flash('info', 'Site logo removed.');
            } catch (PDOException $e) {
                error_log('Remove site logo error: ' . $e->getMessage());
                set_flash('danger', 'Unable to remove site logo.');
            }
        }
        redirect('admin/settings.php');
    } elseif ($action === 'save_settings') {
        $siteName = (string) sanitize($_POST['site_name'] ?? '');
        $siteTagline = (string) sanitize($_POST['site_tagline'] ?? '');
        $contactEmail = trim((string) sanitize($_POST['contact_email'] ?? ''));
        $contactPhone = (string) sanitize($_POST['contact_phone'] ?? '');
        $allowRegistration = ((string) ($_POST['allow_registration'] ?? '1')) === '1' ? '1' : '0';

        if ($siteName === '' || mb_strlen($siteName) > 100) {
            $errors[] = 'Site name is required (max 100 characters).';
        }
        if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid contact email address.';
        }
        if ($contactPhone !== '') {
            $cleanPhone = preg_replace('/[\s\-\(\)]/', '', $contactPhone) ?? $contactPhone;
            if (!preg_match('/^\+?[0-9]{7,18}$/', $cleanPhone)) {
                $errors[] = 'Please enter a valid contact phone number.';
            }
        }

        $socialValues = [];
        foreach ($socialKeys as $sKey => $sLabel) {
            $val = trim((string) sanitize($_POST[$sKey] ?? ''));
            if ($val !== '' && (!filter_var($val, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $val))) {
                $errors[] = $sLabel . ' must be a valid http:// or https:// URL.';
            }
            $socialValues[$sKey] = $val;
        }

        $oldLogo = trim($settings['site_logo'] ?? '');
        $newLogo = $oldLogo;
        $uploadedNewLogo = false;

        if (!empty($_FILES['site_logo']) && (int) ($_FILES['site_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadResult = upload_file(
                $_FILES['site_logo'],
                LOGO_UPLOAD_PATH,
                ['jpg', 'jpeg', 'png', 'webp'],
                MAX_IMAGE_SIZE,
                'site_logo_'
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
                $toSave = array_merge([
                    'site_name'          => $siteName,
                    'site_tagline'       => $siteTagline,
                    'site_logo'          => $newLogo,
                    'contact_email'      => $contactEmail,
                    'contact_phone'      => $contactPhone,
                    'allow_registration' => $allowRegistration,
                ], $socialValues);

                $pdo->beginTransaction();
                $stmtSave = $pdo->prepare(
                    'INSERT INTO settings (setting_key, setting_value)
                     VALUES (:key, :val)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
                );
                foreach ($toSave as $k => $v) {
                    $stmtSave->execute([':key' => $k, ':val' => $v]);
                }
                $pdo->commit();

                if ($uploadedNewLogo && $oldLogo !== '' && $oldLogo !== $newLogo) {
                    $oldPath = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($oldLogo);
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }

                set_flash('success', 'Site settings updated successfully.');
                redirect('admin/settings.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($uploadedNewLogo && $newLogo !== '') {
                    $newPath = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($newLogo);
                    if (is_file($newPath)) {
                        @unlink($newPath);
                    }
                }
                error_log('Save site settings error: ' . $e->getMessage());
                $errors[] = 'Failed to save site settings.';
            }
        } elseif ($uploadedNewLogo && $newLogo !== '') {
            $newPath = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($newLogo);
            if (is_file($newPath)) {
                @unlink($newPath);
            }
        }
    }
}

$form = [
    'site_name'          => (string) ($_POST['site_name'] ?? ($settings['site_name'] ?? SITE_NAME)),
    'site_tagline'       => (string) ($_POST['site_tagline'] ?? ($settings['site_tagline'] ?? '')),
    'contact_email'      => (string) ($_POST['contact_email'] ?? ($settings['contact_email'] ?? '')),
    'contact_phone'      => (string) ($_POST['contact_phone'] ?? ($settings['contact_phone'] ?? '')),
    'allow_registration' => (string) ($_POST['allow_registration'] ?? ($settings['allow_registration'] ?? '1')),
    'social_facebook'    => (string) ($_POST['social_facebook'] ?? ($settings['social_facebook'] ?? '')),
    'social_linkedin'    => (string) ($_POST['social_linkedin'] ?? ($settings['social_linkedin'] ?? '')),
    'social_twitter'     => (string) ($_POST['social_twitter'] ?? ($settings['social_twitter'] ?? '')),
    'social_instagram'   => (string) ($_POST['social_instagram'] ?? ($settings['social_instagram'] ?? '')),
];

$logoFile = trim($settings['site_logo'] ?? '');
$hasLogo = $logoFile !== '' && is_file(LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($logoFile));
$logoUrl = $hasLogo ? LOGO_UPLOAD_URL . '/' . basename($logoFile) : '';

$pageTitle = 'Site Settings';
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
            <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>

            <section class="col-lg-9">
                <div class="card portal-card p-4 p-md-5">
                    <h1 class="h3 fw-bold mb-1">Site Settings</h1>
                    <p class="text-secondary small mb-4">
                        Configure portal branding, contact information, registration toggle, and social links.
                    </p>

                    <?php if ($hasLogo): ?>
                        <div class="mb-4 d-flex align-items-center gap-3 p-3 rounded-3 border bg-light bg-opacity-50">
                            <img src="<?= e($logoUrl); ?>" alt="Site logo" class="rounded border object-fit-contain bg-white p-1" style="height: 54px;">
                            <div class="flex-grow-1 small text-secondary">Current site logo</div>
                            <form method="POST" action="<?= e(BASE_URL); ?>/admin/settings.php" onsubmit="return confirm('Remove current site logo?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                <input type="hidden" name="action" value="remove_logo">
                                <button type="submit" class="btn btn-outline-danger btn-sm">Remove Logo</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(BASE_URL); ?>/admin/settings.php" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                        <input type="hidden" name="action" value="save_settings">

                        <h2 class="h6 fw-bold text-uppercase text-muted mb-3">General &amp; Branding</h2>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label for="siteName" class="form-label small fw-semibold">Site Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="siteName" name="site_name" value="<?= e($form['site_name']); ?>" maxlength="100" required>
                            </div>
                            <div class="col-md-6">
                                <label for="siteLogo" class="form-label small fw-semibold">Site Logo (JPG, PNG, WEBP — max 2 MB)</label>
                                <input type="file" class="form-control" id="siteLogo" name="site_logo" accept=".jpg,.jpeg,.png,.webp">
                            </div>
                            <div class="col-md-8">
                                <label for="siteTagline" class="form-label small fw-semibold">Site Tagline</label>
                                <input type="text" class="form-control" id="siteTagline" name="site_tagline" value="<?= e($form['site_tagline']); ?>" maxlength="180">
                            </div>
                            <div class="col-md-4">
                                <label for="allowReg" class="form-label small fw-semibold">User Registration</label>
                                <select class="form-select" id="allowReg" name="allow_registration">
                                    <option value="1" <?= $form['allow_registration'] === '1' ? 'selected' : ''; ?>>Enabled</option>
                                    <option value="0" <?= $form['allow_registration'] === '0' ? 'selected' : ''; ?>>Disabled</option>
                                </select>
                            </div>
                        </div>

                        <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Contact Information</h2>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label for="contactEmail" class="form-label small fw-semibold">Contact Email</label>
                                <input type="email" class="form-control" id="contactEmail" name="contact_email" value="<?= e($form['contact_email']); ?>" placeholder="support@jobportal.local">
                            </div>
                            <div class="col-md-6">
                                <label for="contactPhone" class="form-label small fw-semibold">Contact Phone</label>
                                <input type="tel" class="form-control" id="contactPhone" name="contact_phone" value="<?= e($form['contact_phone']); ?>" placeholder="+91 98765 43210">
                            </div>
                        </div>

                        <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Social Media Links</h2>
                        <div class="row g-3 mb-4">
                            <?php foreach ($socialKeys as $sKey => $sLabel): ?>
                                <div class="col-md-6">
                                    <label for="<?= e($sKey); ?>" class="form-label small fw-semibold"><?= e($sLabel); ?></label>
                                    <input type="url" class="form-control" id="<?= e($sKey); ?>" name="<?= e($sKey); ?>"
                                           value="<?= e($form[$sKey]); ?>" placeholder="https://...">
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i> Save Settings
                        </button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
