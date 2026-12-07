<?php
/**
 * Job Details Page (job-details.php?id=)
 * Full job info, company info, similar jobs, Apply (seeker-only, duplicate-safe) aur Save Job toggle.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$jobId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT)
    ?: 0;

$job = null;
if ($jobId > 0) {
    try {
        $stmt = $pdo->prepare(
            "SELECT j.*,
                    co.id AS company_id, co.user_id AS employer_user_id, co.name AS company_name,
                    co.logo AS company_logo, co.website AS company_website, co.about AS company_about,
                    co.industry AS company_industry, co.size AS company_size,
                    cloc.city AS company_city, cloc.state AS company_state,
                    cat.id AS category_id, cat.name AS category_name,
                    loc.city, loc.state, loc.country
             FROM jobs j
             INNER JOIN companies co ON co.id = j.company_id
             LEFT JOIN locations cloc ON cloc.id = co.location_id
             LEFT JOIN categories cat ON cat.id = j.category_id
             LEFT JOIN locations loc ON loc.id = j.location_id
             WHERE j.id = :id AND j.status <> 'draft'
             LIMIT 1"
        );
        $stmt->execute([':id' => $jobId]);
        $job = $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        error_log('Job details query error: ' . $e->getMessage());
    }
}

$loggedIn = is_logged_in();
$currentUserId = $loggedIn ? (int) ($_SESSION['user_id'] ?? 0) : 0;
$currentRole = $loggedIn ? strtolower((string) ($_SESSION['role'] ?? '')) : '';
$isSeeker = $loggedIn && $currentRole === 'seeker';

// -----------------------------------------------------------------------------
// POST Actions: Apply for Job & Save/Unsave Job
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $job !== null) {
    $action = (string) ($_POST['action'] ?? '');

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('job-details.php?id=' . $jobId);
    }

    if (!$loggedIn) {
        ensure_session();
        $_SESSION['redirect_after_login'] = BASE_URL . '/job-details.php?id=' . $jobId;
        set_flash('warning', 'Please sign in as a Job Seeker to continue.');
        redirect('login.php');
    }

    if (!$isSeeker) {
        set_flash('warning', 'Only Job Seeker accounts can apply for or save jobs.');
        redirect('job-details.php?id=' . $jobId);
    }

    if ($action === 'toggle_save') {
        try {
            $stmtCheckSave = $pdo->prepare(
                'SELECT id FROM saved_jobs WHERE job_id = :job_id AND seeker_id = :seeker_id LIMIT 1'
            );
            $stmtCheckSave->execute([
                ':job_id'    => $jobId,
                ':seeker_id' => $currentUserId,
            ]);
            $existingSave = $stmtCheckSave->fetch();

            if ($existingSave) {
                $stmtDel = $pdo->prepare('DELETE FROM saved_jobs WHERE id = :id');
                $stmtDel->execute([':id' => (int) $existingSave['id']]);
                set_flash('info', 'Job removed from your saved list.');
            } else {
                $stmtSave = $pdo->prepare(
                    'INSERT INTO saved_jobs (job_id, seeker_id) VALUES (:job_id, :seeker_id)'
                );
                $stmtSave->execute([
                    ':job_id'    => $jobId,
                    ':seeker_id' => $currentUserId,
                ]);
                set_flash('success', 'Job saved to your bookmarks.');
            }
        } catch (PDOException $e) {
            error_log('Toggle save job error: ' . $e->getMessage());
            set_flash('danger', 'Unable to update saved jobs right now.');
        }

        redirect('job-details.php?id=' . $jobId);
    }
}

// -----------------------------------------------------------------------------
// Page View Data (Application status, Saved status, Similar jobs)
// -----------------------------------------------------------------------------
$application = null;
$isSaved = false;
$similarJobs = [];
$hasResume = false;

if ($job !== null) {
    if ($isSeeker) {
        try {
            $stmtApp = $pdo->prepare(
                'SELECT id, status, applied_at FROM applications WHERE job_id = :job_id AND seeker_id = :seeker_id LIMIT 1'
            );
            $stmtApp->execute([
                ':job_id'    => $jobId,
                ':seeker_id' => $currentUserId,
            ]);
            $application = $stmtApp->fetch() ?: null;

            $stmtSaved = $pdo->prepare(
                'SELECT id FROM saved_jobs WHERE job_id = :job_id AND seeker_id = :seeker_id LIMIT 1'
            );
            $stmtSaved->execute([
                ':job_id'    => $jobId,
                ':seeker_id' => $currentUserId,
            ]);
            $isSaved = (bool) $stmtSaved->fetch();

            $stmtResume = $pdo->prepare('SELECT resume FROM seeker_profiles WHERE user_id = :user_id LIMIT 1');
            $stmtResume->execute([':user_id' => $currentUserId]);
            $resumeFile = $stmtResume->fetchColumn();
            $hasResume = !empty($resumeFile);
        } catch (PDOException $e) {
            error_log('Seeker job state query error: ' . $e->getMessage());
        }
    }

    // Similar jobs (same category ya company, excluding current job)
    try {
        $catId = (int) ($job['category_id'] ?? 0);
        $compId = (int) $job['company_id'];
        $stmtSim = $pdo->prepare(
            "SELECT j.id, j.title, j.job_type, j.experience, j.salary_min, j.salary_max,
                    j.openings, j.is_featured, j.created_at,
                    co.id AS company_id, co.name AS company_name, co.logo AS company_logo,
                    cat.id AS category_id, cat.name AS category_name,
                    loc.city, loc.state
             FROM jobs j
             INNER JOIN companies co ON co.id = j.company_id
             LEFT JOIN categories cat ON cat.id = j.category_id
             LEFT JOIN locations loc ON loc.id = j.location_id
             WHERE j.id <> :current_id
               AND j.status = 'open'
               AND (j.last_date IS NULL OR j.last_date >= CURDATE())
               AND (j.category_id = :cat_id OR j.company_id = :comp_id)
             ORDER BY (j.category_id = :cat_order) DESC, j.created_at DESC
             LIMIT 3"
        );
        $stmtSim->bindValue(':current_id', $jobId, PDO::PARAM_INT);
        $stmtSim->bindValue(':cat_id', $catId, PDO::PARAM_INT);
        $stmtSim->bindValue(':comp_id', $compId, PDO::PARAM_INT);
        $stmtSim->bindValue(':cat_order', $catId, PDO::PARAM_INT);
        $stmtSim->execute();
        $similarJobs = $stmtSim->fetchAll();
    } catch (PDOException $e) {
        error_log('Similar jobs query error: ' . $e->getMessage());
    }
} else {
    http_response_code(404);
}

$pageTitle = $job !== null ? (string) $job['title'] : 'Job Not Found';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <?php if ($job === null): ?>
            <div class="card portal-card p-5 text-center my-4">
                <div class="text-primary fs-1 mb-3"><i class="bi bi-briefcase"></i></div>
                <h1 class="h3 fw-bold mb-2">Job Not Found</h1>
                <p class="text-secondary mb-4">
                    The job listing you are looking for does not exist or is no longer available.
                </p>
                <div>
                    <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-primary">
                        <i class="bi bi-arrow-left me-1"></i> Browse Open Jobs
                    </a>
                </div>
            </div>
        <?php else: ?>
            <?php
            $city = trim((string) ($job['city'] ?? ''));
            $state = trim((string) ($job['state'] ?? ''));
            $locationLabel = $city !== ''
                ? ($state !== '' && strcasecmp($city, 'Remote') !== 0 ? $city . ', ' . $state : $city)
                : 'Location flexible';

            $jobTypeLabel = ucwords(str_replace('-', ' ', (string) ($job['job_type'] ?? 'full-time')));
            $salaryMin = isset($job['salary_min']) ? (int) $job['salary_min'] : null;
            $salaryMax = isset($job['salary_max']) ? (int) $job['salary_max'] : null;
            $salaryText = format_job_salary($salaryMin, $salaryMax);

            $isExpired = !empty($job['last_date']) && strtotime((string) $job['last_date']) < strtotime(date('Y-m-d'));
            $isOpen = strtolower((string) $job['status']) === 'open' && !$isExpired;
            $loginRedirectUrl = BASE_URL . '/login.php?redirect=' . urlencode('job-details.php?id=' . $jobId);
            ?>

            <!-- Breadcrumb -->
            <nav aria-label="breadcrumb" class="mb-3">
                <ol class="breadcrumb small mb-0">
                    <li class="breadcrumb-item"><a href="<?= e(BASE_URL); ?>/index.php">Home</a></li>
                    <li class="breadcrumb-item"><a href="<?= e(BASE_URL); ?>/jobs.php">Jobs</a></li>
                    <li class="breadcrumb-item active" aria-current="page"><?= e((string) $job['title']); ?></li>
                </ol>
            </nav>

            <div class="row g-4">
                <!-- Left Main Content: Job Header, Description, Requirements -->
                <div class="col-lg-8">
                    <!-- Job Overview Card -->
                    <div class="card portal-card p-4 p-md-5 mb-4">
                        <div class="d-flex flex-column flex-md-row align-items-md-start justify-content-between gap-3 mb-4">
                            <div class="d-flex align-items-start gap-3">
                                <?= render_company_logo((string) $job['company_name'], isset($job['company_logo']) ? (string) $job['company_logo'] : null); ?>
                                <div>
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <?php if ((int) $job['is_featured'] === 1): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill">
                                                <i class="bi bi-star-fill me-1"></i>Featured
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!$isOpen): ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill">
                                                <?= $isExpired ? 'Expired' : e(ucfirst((string) $job['status'])); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <h1 class="h3 fw-bold mb-1"><?= e((string) $job['title']); ?></h1>
                                    <p class="mb-0 text-secondary">
                                        <a href="<?= e(BASE_URL); ?>/company.php?id=<?= (int) $job['company_id']; ?>" class="fw-semibold">
                                            <?= e((string) $job['company_name']); ?>
                                        </a>
                                        <span class="mx-2">&bull;</span>
                                        <span>Posted <?= e(time_ago((string) $job['created_at']) ?: 'recently'); ?></span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Key Metadata Pills -->
                        <div class="row g-3 p-3 rounded-3 bg-light border mb-4 small">
                            <div class="col-6 col-md-3">
                                <div class="text-muted mb-1"><i class="bi bi-geo-alt text-primary me-1"></i>Location</div>
                                <div class="fw-semibold text-dark"><?= e($locationLabel); ?></div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="text-muted mb-1"><i class="bi bi-clock text-primary me-1"></i>Job Type</div>
                                <div class="fw-semibold text-dark"><?= e($jobTypeLabel); ?></div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="text-muted mb-1"><i class="bi bi-briefcase text-primary me-1"></i>Experience</div>
                                <div class="fw-semibold text-dark"><?= e(!empty($job['experience']) ? (string) $job['experience'] : 'Not specified'); ?></div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="text-muted mb-1"><i class="bi bi-currency-rupee text-primary me-1"></i>Salary</div>
                                <div class="fw-semibold text-dark"><?= e($salaryText); ?></div>
                            </div>
                        </div>

                        <!-- Action Buttons (Apply & Save Job) -->
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <?php if ($isSeeker): ?>
                                <?php if ($application !== null): ?>
                                    <button type="button" class="btn btn-success px-4" disabled>
                                        <i class="bi bi-check-circle-fill me-1"></i>
                                        Already applied
                                        <span class="small opacity-75 ms-1">(<?= e(ucfirst((string) $application['status'])); ?>)</span>
                                    </button>
                                <?php elseif ($isOpen): ?>
                                    <button type="button" class="btn btn-primary px-4 fw-semibold" data-bs-toggle="modal" data-bs-target="#applyJobModal">
                                        <i class="bi bi-send me-1"></i> Apply Now
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary px-4" disabled>
                                        Applications Closed
                                    </button>
                                <?php endif; ?>

                                <!-- Save / Unsave Job Form -->
                                <form method="POST" action="<?= e(BASE_URL); ?>/job-details.php?id=<?= $jobId; ?>" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                    <input type="hidden" name="job_id" value="<?= $jobId; ?>">
                                    <input type="hidden" name="action" value="toggle_save">
                                    <button type="submit" class="btn <?= $isSaved ? 'btn-soft-primary' : 'btn-outline-primary'; ?> px-4">
                                        <i class="bi <?= $isSaved ? 'bi-bookmark-fill' : 'bi-bookmark'; ?> me-1"></i>
                                        <?= $isSaved ? 'Saved' : 'Save Job'; ?>
                                    </button>
                                </form>

                            <?php elseif (!$loggedIn): ?>
                                <!-- Guest User: Apply & Save redirect to login.php -->
                                <?php if ($isOpen): ?>
                                    <a href="<?= e(BASE_URL); ?>/seeker/apply.php?job_id=<?= $jobId; ?>" class="btn btn-primary px-4 fw-semibold">
                                        <i class="bi bi-send me-1"></i> Apply Now
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary px-4" disabled>
                                        Applications Closed
                                    </button>
                                <?php endif; ?>

                                <form method="POST" action="<?= e(BASE_URL); ?>/job-details.php?id=<?= $jobId; ?>" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                    <input type="hidden" name="job_id" value="<?= $jobId; ?>">
                                    <input type="hidden" name="action" value="toggle_save">
                                    <button type="submit" class="btn btn-outline-primary px-4">
                                        <i class="bi bi-bookmark me-1"></i> Save Job
                                    </button>
                                </form>

                            <?php else: ?>
                                <div class="alert alert-light border small mb-0 py-2 px-3">
                                    <i class="bi bi-info-circle text-primary me-1"></i>
                                    Signed in as <strong><?= e(ucfirst($currentRole)); ?></strong>. Only Job Seekers can apply or bookmark jobs.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Job Description & Requirements -->
                    <div class="card portal-card p-4 p-md-5 mb-4">
                        <h2 class="h5 fw-bold mb-3">Job Description</h2>
                        <div class="text-secondary mb-4" style="white-space: pre-line;"><?= e((string) $job['description']); ?></div>

                        <?php if (!empty($job['requirements'])): ?>
                            <h2 class="h5 fw-bold mb-3">Requirements &amp; Skills</h2>
                            <div class="text-secondary mb-4" style="white-space: pre-line;"><?= e((string) $job['requirements']); ?></div>
                        <?php endif; ?>

                        <div class="row g-3 pt-3 border-top border-secondary-subtle small text-secondary">
                            <div class="col-sm-4">
                                <span class="d-block text-muted">Category</span>
                                <strong class="text-dark"><?= e((string) ($job['category_name'] ?? 'General')); ?></strong>
                            </div>
                            <div class="col-sm-4">
                                <span class="d-block text-muted">Openings</span>
                                <strong class="text-dark"><?= (int) ($job['openings'] ?? 1); ?> <?= (int) ($job['openings'] ?? 1) === 1 ? 'Position' : 'Positions'; ?></strong>
                            </div>
                            <div class="col-sm-4">
                                <span class="d-block text-muted">Application Deadline</span>
                                <strong class="text-dark">
                                    <?= !empty($job['last_date']) ? e(date('d M Y', strtotime((string) $job['last_date']))) : 'Open until filled'; ?>
                                </strong>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Sidebar: Company Overview Card -->
                <aside class="col-lg-4">
                    <div class="card portal-card p-4 mb-4">
                        <h2 class="h6 fw-bold text-uppercase text-muted mb-3">About the Company</h2>
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <?= render_company_logo((string) $job['company_name'], isset($job['company_logo']) ? (string) $job['company_logo'] : null); ?>
                            <div class="min-w-0">
                                <h3 class="h6 fw-bold mb-1 text-truncate">
                                    <a href="<?= e(BASE_URL); ?>/company.php?id=<?= (int) $job['company_id']; ?>" class="text-dark">
                                        <?= e((string) $job['company_name']); ?>
                                    </a>
                                </h3>
                                <?php if (!empty($job['company_industry'])): ?>
                                    <div class="small text-secondary"><?= e((string) $job['company_industry']); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($job['company_about'])): ?>
                            <p class="small text-secondary mb-3"><?= e((string) $job['company_about']); ?></p>
                        <?php endif; ?>

                        <ul class="list-unstyled small text-secondary d-flex flex-column gap-2 mb-4">
                            <?php if (!empty($job['company_city'])): ?>
                                <li>
                                    <i class="bi bi-geo-alt text-primary me-2"></i>
                                    <?= e((string) $job['company_city'] . (!empty($job['company_state']) ? ', ' . (string) $job['company_state'] : '')); ?>
                                </li>
                            <?php endif; ?>
                            <?php if (!empty($job['company_size'])): ?>
                                <li>
                                    <i class="bi bi-people text-primary me-2"></i>
                                    <?= e((string) $job['company_size']); ?> employees
                                </li>
                            <?php endif; ?>
                            <?php if (!empty($job['company_website']) && preg_match('#^https?://#i', (string) $job['company_website'])): ?>
                                <li>
                                    <i class="bi bi-globe text-primary me-2"></i>
                                    <a href="<?= e((string) $job['company_website']); ?>" target="_blank" rel="noopener noreferrer">
                                        Visit Website
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>

                        <a href="<?= e(BASE_URL); ?>/company.php?id=<?= (int) $job['company_id']; ?>" class="btn btn-soft-primary w-100">
                            View Company Profile &amp; Jobs
                        </a>
                    </div>
                </aside>
            </div>

            <!-- Similar Jobs Section -->
            <?php if ($similarJobs !== []): ?>
                <section class="mt-4 pt-3">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h4 fw-bold mb-0">Similar Jobs</h2>
                        <?php if (!empty($job['category_id'])): ?>
                            <a href="<?= e(BASE_URL); ?>/jobs.php?category=<?= (int) $job['category_id']; ?>" class="small fw-semibold">
                                View More <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="row g-4">
                        <?php foreach ($similarJobs as $simJob): ?>
                            <?= render_job_card($simJob, 'col-md-6 col-lg-4'); ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>

<!-- Apply Job Modal (Logged-in Seeker) -->
<?php if ($job !== null && $isSeeker && $application === null && $isOpen): ?>
    <div class="modal fade" id="applyJobModal" tabindex="-1" aria-labelledby="applyJobModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow rounded-4">
                <form method="POST" action="<?= e(BASE_URL); ?>/seeker/apply.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                    <input type="hidden" name="job_id" value="<?= $jobId; ?>">
                    <input type="hidden" name="return_to" value="job-details">

                    <div class="modal-header border-bottom-0 pb-0">
                        <div>
                            <h2 class="modal-title h5 fw-bold" id="applyJobModalLabel">Apply for <?= e((string) $job['title']); ?></h2>
                            <p class="small text-secondary mb-0"><?= e((string) $job['company_name']); ?></p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <?php if (!$hasResume): ?>
                            <div class="alert alert-warning small d-flex align-items-center gap-2 mb-3">
                                <i class="bi bi-exclamation-circle-fill flex-shrink-0"></i>
                                <div>
                                    You haven't uploaded a resume yet.
                                    <a href="<?= e(BASE_URL); ?>/seeker/resume.php" class="fw-semibold">Upload resume</a> for stronger applications.
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="mb-2">
                            <label for="coverLetter" class="form-label small fw-semibold">
                                Cover Letter <span class="text-muted fw-normal">(Optional)</span>
                            </label>
                            <textarea class="form-control"
                                      id="coverLetter"
                                      name="cover_letter"
                                      rows="5"
                                      maxlength="3000"
                                      placeholder="Briefly highlight why you are a strong fit for this role..."></textarea>
                        </div>
                    </div>

                    <div class="modal-footer border-top-0 pt-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary fw-semibold">
                            <i class="bi bi-send me-1"></i> Submit Application
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
