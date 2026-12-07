<?php
/**
 * Job Seeker Apply Logic & Application Form (Protected)
 * Handles POST job applications (with optional cover letter, duplicate prevention, employer notification)
 * aur direct GET ?job_id= application page ko bhi support karta hai.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('seeker');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'job_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    ?: 0;

$job = null;
if ($jobId > 0) {
    try {
        $stmt = $pdo->prepare(
            "SELECT j.id, j.title, j.job_type, j.experience, j.salary_min, j.salary_max,
                    j.last_date, j.status,
                    co.id AS company_id, co.user_id AS employer_user_id,
                    co.name AS company_name, co.logo AS company_logo,
                    emp.email AS employer_email, emp.name AS employer_name,
                    loc.city, loc.state
             FROM jobs j
             INNER JOIN companies co ON co.id = j.company_id
             INNER JOIN users emp ON emp.id = co.user_id
             LEFT JOIN locations loc ON loc.id = j.location_id
             WHERE j.id = :id AND j.status <> 'draft'
             LIMIT 1"
        );
        $stmt->execute([':id' => $jobId]);
        $job = $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        error_log('Apply fetch job error: ' . $e->getMessage());
    }
}

if ($job === null) {
    set_flash('danger', 'The job you tried to apply for was not found.');
    redirect('jobs.php');
}

$isExpired = !empty($job['last_date']) && strtotime((string) $job['last_date']) < strtotime(date('Y-m-d'));
$isOpen = strtolower((string) $job['status']) === 'open' && !$isExpired;

// Check existing application (duplicate prevent)
$existingApplication = null;
$hasResume = false;
try {
    $stmtCheck = $pdo->prepare(
        'SELECT id, status, applied_at FROM applications WHERE job_id = :job_id AND seeker_id = :seeker_id LIMIT 1'
    );
    $stmtCheck->execute([
        ':job_id'    => $jobId,
        ':seeker_id' => $userId,
    ]);
    $existingApplication = $stmtCheck->fetch() ?: null;

    $stmtResume = $pdo->prepare('SELECT resume FROM seeker_profiles WHERE user_id = :id LIMIT 1');
    $stmtResume->execute([':id' => $userId]);
    $hasResume = !empty($stmtResume->fetchColumn());
} catch (PDOException $e) {
    error_log('Apply pre-check error: ' . $e->getMessage());
}

$errors = [];
$coverLetter = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $returnTo = (string) ($_POST['return_to'] ?? 'applied-jobs');
    $redirectTarget = $returnTo === 'job-details'
        ? 'job-details.php?id=' . $jobId
        : 'seeker/applied-jobs.php';

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('job-details.php?id=' . $jobId);
    }

    if (!$isOpen) {
        set_flash('danger', 'This job is no longer accepting applications.');
        redirect('job-details.php?id=' . $jobId);
    }

    if ($existingApplication !== null) {
        set_flash('info', 'You have already applied for this job.');
        redirect($redirectTarget);
    }

    $coverLetter = (string) sanitize($_POST['cover_letter'] ?? '');
    if (mb_strlen($coverLetter) > 3000) {
        $errors[] = 'Cover letter cannot exceed 3000 characters.';
    }

    if ($errors === []) {
        try {
            $stmtInsert = $pdo->prepare(
                "INSERT INTO applications (job_id, seeker_id, cover_letter, status)
                 VALUES (:job_id, :seeker_id, :cover_letter, 'applied')"
            );
            $stmtInsert->execute([
                ':job_id'       => $jobId,
                ':seeker_id'    => $userId,
                ':cover_letter' => $coverLetter !== '' ? $coverLetter : null,
            ]);

            // Employer ko notification bhejein
            try {
                $employerUserId = (int) ($job['employer_user_id'] ?? 0);
                if ($employerUserId > 0) {
                    $seekerName = (string) ($_SESSION['user_name'] ?? 'A candidate');
                    $stmtNotif = $pdo->prepare(
                        'INSERT INTO notifications (user_id, title, message, link)
                         VALUES (:user_id, :title, :message, :link)'
                    );
                    $stmtNotif->execute([
                        ':user_id' => $employerUserId,
                        ':title'   => 'New Job Application',
                        ':message' => $seekerName . ' applied for "' . (string) $job['title'] . '".',
                        ':link'    => BASE_URL . '/employer/applications.php?job_id=' . $jobId,
                    ]);
                }
            } catch (PDOException $notifErr) {
                // Notification failure application ko block na kare
            }

            // Seeker aur Employer dono ko email notification bhejein
            $baseFull = portal_base_url_full();
            $seekerName = (string) ($_SESSION['user_name'] ?? 'Candidate');
            $seekerEmail = (string) ($_SESSION['user_email'] ?? '');
            $jobTitleStr = (string) $job['title'];
            $companyNameStr = (string) $job['company_name'];

            if ($seekerEmail !== '') {
                $seekerHtml = '<h2 style="margin-top:0;color:#0F172A;">Application Submitted</h2>'
                    . '<p>Hello ' . e($seekerName) . ',</p>'
                    . '<p>Your application for <strong>' . e($jobTitleStr) . '</strong> at <strong>' . e($companyNameStr) . '</strong> has been submitted successfully.</p>'
                    . '<p style="margin-top:20px;"><a href="' . e($baseFull . '/seeker/applied-jobs.php') . '" style="background:#2563EB;color:#FFFFFF;padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:600;">Track Application</a></p>';
                send_portal_email($seekerEmail, $seekerName, 'Application Submitted: ' . $jobTitleStr, $seekerHtml);
            }

            $employerEmail = (string) ($job['employer_email'] ?? '');
            $employerName = (string) ($job['employer_name'] ?? $companyNameStr);
            if ($employerEmail !== '') {
                $empHtml = '<h2 style="margin-top:0;color:#0F172A;">New Candidate Application</h2>'
                    . '<p>Hello ' . e($employerName) . ',</p>'
                    . '<p><strong>' . e($seekerName) . '</strong> has applied for your job opening <strong>' . e($jobTitleStr) . '</strong>.</p>'
                    . '<p style="margin-top:20px;"><a href="' . e($baseFull . '/employer/applications.php?job_id=' . $jobId) . '" style="background:#2563EB;color:#FFFFFF;padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:600;">Review Applicants</a></p>';
                send_portal_email($employerEmail, $employerName, 'New Application for ' . $jobTitleStr, $empHtml);
            }

            set_flash('success', 'Your application for "' . (string) $job['title'] . '" has been submitted!');
            redirect($redirectTarget);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                set_flash('info', 'You have already applied for this job.');
                redirect($redirectTarget);
            }
            error_log('Submit application error: ' . $e->getMessage());
            $errors[] = 'Unable to submit your application right now. Please try again.';
        }
    } elseif ($returnTo === 'job-details') {
        set_flash('danger', $errors[0]);
        redirect('job-details.php?id=' . $jobId);
    }
}

$completion = get_seeker_profile_completion($pdo, $userId);
$city = trim((string) ($job['city'] ?? ''));
$state = trim((string) ($job['state'] ?? ''));
$locationLabel = $city !== '' ? ($state !== '' && strcasecmp($city, 'Remote') !== 0 ? $city . ', ' . $state : $city) : 'Location flexible';

$pageTitle = 'Apply: ' . (string) $job['title'];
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
                <div class="card portal-card p-4 p-md-5">
                    <div class="d-flex align-items-start gap-3 mb-4 pb-3 border-bottom border-secondary-subtle">
                        <?= render_company_logo((string) $job['company_name'], isset($job['company_logo']) ? (string) $job['company_logo'] : null); ?>
                        <div>
                            <h1 class="h4 fw-bold mb-1">Apply for <?= e((string) $job['title']); ?></h1>
                            <p class="small text-secondary mb-0">
                                <?= e((string) $job['company_name']); ?> &bull; <?= e($locationLabel); ?> &bull;
                                <?= e(format_job_salary(isset($job['salary_min']) ? (int) $job['salary_min'] : null, isset($job['salary_max']) ? (int) $job['salary_max'] : null)); ?>
                            </p>
                        </div>
                    </div>

                    <?php if ($existingApplication !== null): ?>
                        <div class="alert alert-success d-flex align-items-center justify-content-between gap-3">
                            <div>
                                <i class="bi bi-check-circle-fill me-2"></i>
                                <strong>Already applied</strong> on <?= e(date('d M Y', strtotime((string) $existingApplication['applied_at']))); ?>
                                (Status: <?= e(ucfirst((string) $existingApplication['status'])); ?>).
                            </div>
                            <a href="<?= e(BASE_URL); ?>/seeker/applied-jobs.php" class="btn btn-sm btn-success">View Applications</a>
                        </div>
                    <?php elseif (!$isOpen): ?>
                        <div class="alert alert-warning mb-0">
                            <i class="bi bi-exclamation-circle me-2"></i>
                            This job is no longer accepting applications.
                        </div>
                    <?php else: ?>
                        <?php if (!$hasResume): ?>
                            <div class="alert alert-warning small d-flex align-items-center gap-2 mb-4">
                                <i class="bi bi-exclamation-circle-fill flex-shrink-0"></i>
                                <div>
                                    You haven't uploaded a resume yet.
                                    <a href="<?= e(BASE_URL); ?>/seeker/resume.php" class="fw-semibold">Upload your resume</a> before applying for better visibility.
                                </div>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="<?= e(BASE_URL); ?>/seeker/apply.php">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                            <input type="hidden" name="job_id" value="<?= $jobId; ?>">
                            <input type="hidden" name="return_to" value="applied-jobs">

                            <div class="mb-4">
                                <label for="cover_letter" class="form-label fw-semibold">
                                    Cover Letter <span class="text-muted fw-normal">(Optional)</span>
                                </label>
                                <textarea class="form-control"
                                          id="cover_letter"
                                          name="cover_letter"
                                          rows="6"
                                          maxlength="3000"
                                          placeholder="Introduce yourself and explain why you're a great fit for this position..."><?= e($coverLetter); ?></textarea>
                                <div class="form-text">Up to 3000 characters.</div>
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-primary px-4 fw-semibold">
                                    <i class="bi bi-send me-1"></i> Submit Application
                                </button>
                                <a href="<?= e(BASE_URL); ?>/job-details.php?id=<?= $jobId; ?>" class="btn btn-outline-secondary">
                                    Back to Job Details
                                </a>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
