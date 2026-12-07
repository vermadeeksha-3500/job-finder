<?php
/**
 * Job Seeker Resume Upload & Replace Page (Protected)
 * Allowed formats: PDF, DOC, DOCX | Max size: 2 MB
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('seeker');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$maxResumeBytes = 2 * 1024 * 1024; // 2 MB limit
$errors = [];

// Current resume fetch karein
$currentResume = '';
$updatedAt = null;
try {
    $stmt = $pdo->prepare('SELECT resume, updated_at FROM seeker_profiles WHERE user_id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $row = $stmt->fetch();
    if ($row) {
        $currentResume = trim((string) ($row['resume'] ?? ''));
        $updatedAt = $row['updated_at'] ?? null;
    }
} catch (PDOException $e) {
    error_log('Fetch resume error: ' . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('seeker/resume.php');
    }

    $action = (string) ($_POST['action'] ?? 'upload_resume');

    if ($action === 'delete_resume') {
        if ($currentResume !== '') {
            try {
                $stmtDel = $pdo->prepare('UPDATE seeker_profiles SET resume = NULL WHERE user_id = :id');
                $stmtDel->execute([':id' => $userId]);

                $diskPath = RESUME_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($currentResume);
                if (is_file($diskPath)) {
                    @unlink($diskPath);
                }

                set_flash('info', 'Your resume has been removed.');
            } catch (PDOException $e) {
                error_log('Delete resume error: ' . $e->getMessage());
                set_flash('danger', 'Unable to remove resume right now.');
            }
        }
        redirect('seeker/resume.php');
    } elseif ($action === 'upload_resume') {
        if (empty($_FILES['resume'])) {
            $errors[] = 'Please select a resume file to upload.';
        } else {
            $result = upload_file(
                $_FILES['resume'],
                RESUME_UPLOAD_PATH,
                ['pdf', 'doc', 'docx'],
                $maxResumeBytes,
                'resume_'
            );

            if (!$result['success']) {
                $errors[] = (string) $result['error'];
            } else {
                $newResume = (string) $result['filename'];
                try {
                    $stmtSave = $pdo->prepare(
                        'INSERT INTO seeker_profiles (user_id, resume)
                         VALUES (:user_id, :resume)
                         ON DUPLICATE KEY UPDATE resume = VALUES(resume)'
                    );
                    $stmtSave->execute([
                        ':user_id' => $userId,
                        ':resume'  => $newResume,
                    ]);

                    // Purana resume replace hua ho toh disk se delete karein
                    if ($currentResume !== '' && $currentResume !== $newResume) {
                        $oldPath = RESUME_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($currentResume);
                        if (is_file($oldPath)) {
                            @unlink($oldPath);
                        }
                    }

                    $msg = $currentResume !== ''
                        ? 'Resume replaced successfully.'
                        : 'Resume uploaded successfully.';
                    set_flash('success', $msg);
                    redirect('seeker/resume.php');
                } catch (PDOException $e) {
                    $newPath = RESUME_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($newResume);
                    if (is_file($newPath)) {
                        @unlink($newPath);
                    }
                    error_log('Save resume DB error: ' . $e->getMessage());
                    $errors[] = 'Failed to save resume details. Please try again.';
                }
            }
        }
    }
}

$resumeExistsOnDisk = $currentResume !== ''
    && is_file(RESUME_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($currentResume));
$resumeUrl = $resumeExistsOnDisk ? RESUME_UPLOAD_URL . '/' . basename($currentResume) : '';
$resumeSizeText = '';
if ($resumeExistsOnDisk) {
    $bytes = (int) filesize(RESUME_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($currentResume));
    $resumeSizeText = $bytes >= 1048576
        ? number_format($bytes / 1048576, 2) . ' MB'
        : number_format(max(1, (int) round($bytes / 1024))) . ' KB';
}

$completion = get_seeker_profile_completion($pdo, $userId);

$pageTitle = 'Manage Resume';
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
            <?php require_once __DIR__ . '/../includes/seeker_sidebar.php'; ?>

            <section class="col-lg-9">
                <div class="card portal-card p-4 p-md-5 mb-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
                        <div>
                            <h1 class="h3 fw-bold mb-1">My Resume</h1>
                            <p class="text-secondary small mb-0">
                                Upload or replace your CV (PDF, DOC, or DOCX — maximum 2 MB).
                            </p>
                        </div>
                        <span class="badge badge-soft-primary">
                            Profile <?= (int) $completion['percentage']; ?>% Complete
                        </span>
                    </div>

                    <!-- Current Resume Status -->
                    <?php if ($resumeExistsOnDisk): ?>
                        <div class="p-4 rounded-3 border bg-light bg-opacity-50 mb-4 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-3 min-w-0">
                                <div class="icon-box">
                                    <i class="bi bi-file-earmark-text"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="fw-semibold text-dark text-truncate"><?= e(basename($currentResume)); ?></div>
                                    <div class="small text-secondary">
                                        Size: <?= e($resumeSizeText); ?>
                                        <?= $updatedAt ? ' · Updated ' . e(time_ago((string) $updatedAt)) : ''; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                                <a href="<?= e($resumeUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-soft-primary btn-sm">
                                    <i class="bi bi-download me-1"></i> View / Download
                                </a>
                                <form method="POST" action="<?= e(BASE_URL); ?>/seeker/resume.php" onsubmit="return confirm('Remove your uploaded resume?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                    <input type="hidden" name="action" value="delete_resume">
                                    <button type="submit" class="btn btn-outline-danger btn-sm">
                                        <i class="bi bi-trash me-1"></i> Remove
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-light border d-flex align-items-center gap-2 mb-4 small text-secondary">
                            <i class="bi bi-info-circle text-primary fs-5"></i>
                            <div>No resume uploaded yet. Uploading your resume adds <strong>+15%</strong> to your profile completion.</div>
                        </div>
                    <?php endif; ?>

                    <!-- Upload / Replace Form -->
                    <form method="POST" action="<?= e(BASE_URL); ?>/seeker/resume.php" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                        <input type="hidden" name="action" value="upload_resume">

                        <div class="mb-3">
                            <label for="resumeFile" class="form-label fw-semibold">
                                <?= $resumeExistsOnDisk ? 'Replace Current Resume' : 'Upload Resume'; ?>
                            </label>
                            <input type="file"
                                   class="form-control"
                                   id="resumeFile"
                                   name="resume"
                                   accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                                   required>
                            <div class="form-text">
                                Supported formats: <strong>PDF, DOC, DOCX</strong>. Maximum file size: <strong>2 MB</strong>.
                                <?= $resumeExistsOnDisk ? 'Uploading a new file will automatically replace your existing resume.' : ''; ?>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-cloud-arrow-up me-1"></i>
                            <?= $resumeExistsOnDisk ? 'Replace Resume' : 'Upload Resume'; ?>
                        </button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
