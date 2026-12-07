<?php
/**
 * Employer Manage Jobs Page (Protected)
 * Edit, delete, close, reopen actions aur pending/approved/closed status filtering.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('employer');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$company = get_employer_company($pdo, $userId);

if ($company === null) {
    set_flash('warning', 'Please complete your company profile first.');
    redirect('employer/company-profile.php');
}

ensure_jobs_pending_status($pdo);

$companyId = (int) $company['id'];
$errors = [];

// -----------------------------------------------------------------------------
// POST Actions: Update, Close, Reopen, Delete (Strictly Scoped to Company)
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('employer/manage-jobs.php');
    }

    $action = (string) ($_POST['action'] ?? '');
    $jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT) ?: 0;

    if ($jobId <= 0) {
        set_flash('danger', 'Invalid job selected.');
        redirect('employer/manage-jobs.php');
    }

    // Verify job ownership
    $stmtOwner = $pdo->prepare('SELECT * FROM jobs WHERE id = :id AND company_id = :cid LIMIT 1');
    $stmtOwner->execute([':id' => $jobId, ':cid' => $companyId]);
    $targetJob = $stmtOwner->fetch();

    if (!$targetJob) {
        set_flash('danger', 'Job not found or you do not have permission to modify it.');
        redirect('employer/manage-jobs.php');
    }

    if ($action === 'close_job') {
        $currStatus = strtolower((string) $targetJob['status']);
        if (!in_array($currStatus, ['open', 'paused'], true)) {
            set_flash('warning', 'Only open or paused jobs can be closed.');
        } else {
            $stmt = $pdo->prepare("UPDATE jobs SET status = 'closed' WHERE id = :id AND company_id = :cid");
            $stmt->execute([':id' => $jobId, ':cid' => $companyId]);
            set_flash('info', 'Job "' . (string) $targetJob['title'] . '" has been closed.');
        }
        redirect('employer/manage-jobs.php');
    } elseif ($action === 'reopen_job') {
        $currStatus = strtolower((string) $targetJob['status']);
        // Pending ya rejected jobs ko employer self-approve nahi kar sakta
        if ($currStatus === 'pending') {
            set_flash('warning', 'This job is still pending admin approval and cannot be reopened manually.');
        } elseif ($currStatus === 'rejected') {
            set_flash('warning', 'Rejected jobs must be edited and resubmitted for admin approval.');
        } elseif (in_array($currStatus, ['closed', 'paused'], true)) {
            $stmt = $pdo->prepare("UPDATE jobs SET status = 'open' WHERE id = :id AND company_id = :cid");
            $stmt->execute([':id' => $jobId, ':cid' => $companyId]);
            set_flash('success', 'Job "' . (string) $targetJob['title'] . '" has been reopened.');
        }
        redirect('employer/manage-jobs.php');
    } elseif ($action === 'delete_job') {
        try {
            $stmt = $pdo->prepare('DELETE FROM jobs WHERE id = :id AND company_id = :cid');
            $stmt->execute([':id' => $jobId, ':cid' => $companyId]);
            set_flash('info', 'Job "' . (string) $targetJob['title'] . '" has been deleted.');
        } catch (PDOException $e) {
            error_log('Delete job error: ' . $e->getMessage());
            set_flash('danger', 'Unable to delete job right now.');
        }
        redirect('employer/manage-jobs.php');
    } elseif ($action === 'update_job') {
        $validation = validate_job_payload($_POST);
        $errors = $validation['errors'];
        $data = $validation['data'];

        if ($errors === []) {
            try {
                // Rejected job edit karne par dubara admin approval ('pending') mein bhejein
                $currStatus = strtolower((string) $targetJob['status']);
                $nextStatus = ($currStatus === 'rejected') ? 'pending' : $currStatus;

                $stmtUpd = $pdo->prepare(
                    'UPDATE jobs
                     SET category_id = :category_id, location_id = :location_id, title = :title,
                         description = :description, requirements = :requirements, job_type = :job_type,
                         experience = :experience, salary_min = :salary_min, salary_max = :salary_max,
                         openings = :openings, last_date = :last_date, status = :status
                     WHERE id = :id AND company_id = :cid'
                );
                $stmtUpd->execute([
                    ':category_id'  => (int) $data['category_id'],
                    ':location_id'  => (int) $data['location_id'],
                    ':title'        => $data['title'],
                    ':description'  => $data['description'],
                    ':requirements' => $data['requirements'],
                    ':job_type'     => $data['job_type'],
                    ':experience'   => $data['experience'],
                    ':salary_min'   => $data['salary_min'],
                    ':salary_max'   => $data['salary_max'],
                    ':openings'     => (int) $data['openings'],
                    ':last_date'    => $data['last_date'],
                    ':status'       => $nextStatus,
                    ':id'           => $jobId,
                    ':cid'          => $companyId,
                ]);

                $msg = $currStatus === 'rejected'
                    ? 'Job updated and resubmitted for admin approval.'
                    : 'Job details updated successfully.';
                set_flash('success', $msg);
                redirect('employer/manage-jobs.php');
            } catch (PDOException $e) {
                error_log('Update job error: ' . $e->getMessage());
                $errors[] = 'Failed to update job details.';
            }
        }
    }
}

// -----------------------------------------------------------------------------
// Edit Mode Check (?edit=id) vs Listing Mode
// -----------------------------------------------------------------------------
$editJobId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT)
    ?: (($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_job')
        ? (filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT) ?: 0)
        : 0);

$editJob = null;
$categories = [];
$locations = [];

if ($editJobId > 0) {
    $stmtEdit = $pdo->prepare('SELECT * FROM jobs WHERE id = :id AND company_id = :cid LIMIT 1');
    $stmtEdit->execute([':id' => $editJobId, ':cid' => $companyId]);
    $editJob = $stmtEdit->fetch() ?: null;

    if ($editJob === null) {
        set_flash('danger', 'Job not found for editing.');
        redirect('employer/manage-jobs.php');
    }

    $categories = $pdo->query('SELECT id, name FROM categories WHERE status = 1 ORDER BY name ASC')->fetchAll();
    $locations = $pdo->query('SELECT id, city, state FROM locations WHERE status = 1 ORDER BY city ASC')->fetchAll();
}

$allowedStatuses = ['pending', 'open', 'closed', 'paused', 'rejected'];
$statusFilter = strtolower((string) sanitize($_GET['status'] ?? ''));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

$totalJobs = 0;
$jobs = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

if ($editJob === null) {
    try {
        $whereSql = 'j.company_id = :cid';
        $params = [':cid' => $companyId];
        if ($statusFilter !== '') {
            $whereSql .= ' AND j.status = :status';
            $params[':status'] = $statusFilter;
        }

        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM jobs j WHERE {$whereSql}");
        foreach ($params as $k => $v) {
            $stmtCount->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmtCount->execute();
        $totalJobs = (int) $stmtCount->fetchColumn();

        $pagination = paginate($totalJobs, $currentPage, ITEMS_PER_PAGE);

        if ($totalJobs > 0) {
            $stmtList = $pdo->prepare(
                "SELECT j.*, cat.name AS category_name, loc.city, loc.state,
                        COUNT(a.id) AS applicant_count
                 FROM jobs j
                 LEFT JOIN categories cat ON cat.id = j.category_id
                 LEFT JOIN locations loc ON loc.id = j.location_id
                 LEFT JOIN applications a ON a.job_id = j.id
                 WHERE {$whereSql}
                 GROUP BY j.id
                 ORDER BY j.created_at DESC
                 LIMIT :limit OFFSET :offset"
            );
            foreach ($params as $k => $v) {
                $stmtList->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmtList->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
            $stmtList->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
            $stmtList->execute();
            $jobs = $stmtList->fetchAll();
        }
    } catch (PDOException $e) {
        error_log('Manage jobs list error: ' . $e->getMessage());
    }
}

$pageTitle = $editJob !== null ? 'Edit Job' : 'Manage Jobs';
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
                <?php if ($editJob !== null): ?>
                    <?php
                    $formJob = [
                        'title'        => (string) ($_POST['title'] ?? $editJob['title']),
                        'category_id'  => isset($_POST['category_id']) ? (int) $_POST['category_id'] : (int) ($editJob['category_id'] ?? 0),
                        'location_id'  => isset($_POST['location_id']) ? (int) $_POST['location_id'] : (int) ($editJob['location_id'] ?? 0),
                        'job_type'     => (string) ($_POST['job_type'] ?? $editJob['job_type']),
                        'experience'   => (string) ($_POST['experience'] ?? ($editJob['experience'] ?? '')),
                        'salary_min'   => (string) ($_POST['salary_min'] ?? ($editJob['salary_min'] ?? '')),
                        'salary_max'   => (string) ($_POST['salary_max'] ?? ($editJob['salary_max'] ?? '')),
                        'openings'     => (string) ($_POST['openings'] ?? $editJob['openings']),
                        'last_date'    => (string) ($_POST['last_date'] ?? ($editJob['last_date'] ?? '')),
                        'description'  => (string) ($_POST['description'] ?? $editJob['description']),
                        'requirements' => (string) ($_POST['requirements'] ?? ($editJob['requirements'] ?? '')),
                    ];
                    ?>
                    <div class="card portal-card p-4 p-md-5">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <div>
                                <h1 class="h3 fw-bold mb-1">Edit Job Listing</h1>
                                <p class="text-secondary small mb-0">
                                    Current status: <strong><?= e(ucfirst((string) $editJob['status'])); ?></strong>
                                </p>
                            </div>
                            <a href="<?= e(BASE_URL); ?>/employer/manage-jobs.php" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-arrow-left me-1"></i> Back to Jobs
                            </a>
                        </div>

                        <form method="POST" action="<?= e(BASE_URL); ?>/employer/manage-jobs.php?edit=<?= (int) $editJob['id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                            <input type="hidden" name="action" value="update_job">
                            <input type="hidden" name="job_id" value="<?= (int) $editJob['id']; ?>">

                            <div class="mb-3">
                                <label for="editTitle" class="form-label small fw-semibold">Job Title <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="editTitle" name="title"
                                       value="<?= e($formJob['title']); ?>" maxlength="180" required>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-4">
                                    <label for="editCategory" class="form-label small fw-semibold">Category <span class="text-danger">*</span></label>
                                    <select class="form-select" id="editCategory" name="category_id" required>
                                        <option value="">Select Category</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <?php $cid = (int) $cat['id']; ?>
                                            <option value="<?= $cid; ?>" <?= $formJob['category_id'] === $cid ? 'selected' : ''; ?>>
                                                <?= e((string) $cat['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label for="editLocation" class="form-label small fw-semibold">Location <span class="text-danger">*</span></label>
                                    <select class="form-select" id="editLocation" name="location_id" required>
                                        <option value="">Select Location</option>
                                        <?php foreach ($locations as $loc): ?>
                                            <?php
                                            $lid = (int) $loc['id'];
                                            $city = (string) $loc['city'];
                                            $state = (string) $loc['state'];
                                            $locLabel = strcasecmp($city, 'Remote') === 0 ? $city : $city . ', ' . $state;
                                            ?>
                                            <option value="<?= $lid; ?>" <?= $formJob['location_id'] === $lid ? 'selected' : ''; ?>>
                                                <?= e($locLabel); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label for="editJobType" class="form-label small fw-semibold">Job Type <span class="text-danger">*</span></label>
                                    <select class="form-select" id="editJobType" name="job_type" required>
                                        <?php foreach (['full-time' => 'Full Time', 'part-time' => 'Part Time', 'contract' => 'Contract', 'internship' => 'Internship', 'remote' => 'Remote'] as $k => $lbl): ?>
                                            <option value="<?= $k; ?>" <?= $formJob['job_type'] === $k ? 'selected' : ''; ?>>
                                                <?= e($lbl); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-3">
                                    <label for="editExp" class="form-label small fw-semibold">Experience</label>
                                    <input type="text" class="form-control" id="editExp" name="experience" value="<?= e($formJob['experience']); ?>">
                                </div>
                                <div class="col-md-3">
                                    <label for="editSalMin" class="form-label small fw-semibold">Min Salary (₹/yr)</label>
                                    <input type="number" class="form-control" id="editSalMin" name="salary_min" min="0" step="1000" value="<?= e($formJob['salary_min']); ?>">
                                </div>
                                <div class="col-md-3">
                                    <label for="editSalMax" class="form-label small fw-semibold">Max Salary (₹/yr)</label>
                                    <input type="number" class="form-control" id="editSalMax" name="salary_max" min="0" step="1000" value="<?= e($formJob['salary_max']); ?>">
                                </div>
                                <div class="col-md-3">
                                    <label for="editOpenings" class="form-label small fw-semibold">Openings <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control" id="editOpenings" name="openings" min="1" max="1000" value="<?= e($formJob['openings']); ?>" required>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="editLastDate" class="form-label small fw-semibold">Application Deadline</label>
                                <input type="date" class="form-control" id="editLastDate" name="last_date" value="<?= e($formJob['last_date']); ?>" style="max-width: 240px;">
                            </div>

                            <div class="mb-3">
                                <label for="editDesc" class="form-label small fw-semibold">Job Description <span class="text-danger">*</span></label>
                                <textarea class="form-control" id="editDesc" name="description" rows="5" required><?= e($formJob['description']); ?></textarea>
                            </div>

                            <div class="mb-4">
                                <label for="editReqs" class="form-label small fw-semibold">Requirements</label>
                                <textarea class="form-control" id="editReqs" name="requirements" rows="4"><?= e($formJob['requirements']); ?></textarea>
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-primary px-4 fw-semibold">Save Changes</button>
                                <a href="<?= e(BASE_URL); ?>/employer/manage-jobs.php" class="btn btn-outline-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                <?php else: ?>
                    <!-- Manage Jobs Header & Filter Tabs -->
                    <div class="card portal-card p-4 mb-4">
                        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-3">
                            <div>
                                <h1 class="h3 fw-bold mb-1">Manage Jobs</h1>
                                <p class="text-secondary small mb-0">
                                    Edit, close, reopen, or delete your job listings. Newly posted jobs stay pending until admin approval.
                                </p>
                            </div>
                            <a href="<?= e(BASE_URL); ?>/employer/post-job.php" class="btn btn-primary btn-sm">
                                <i class="bi bi-plus-circle me-1"></i> Post New Job
                            </a>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <a href="<?= e(BASE_URL); ?>/employer/manage-jobs.php"
                               class="btn btn-sm <?= $statusFilter === '' ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                                All
                            </a>
                            <?php foreach ($allowedStatuses as $st): ?>
                                <a href="<?= e(BASE_URL); ?>/employer/manage-jobs.php?status=<?= e($st); ?>"
                                   class="btn btn-sm <?= $statusFilter === $st ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                                    <?= $st === 'pending' ? 'Pending Approval' : e(ucfirst($st)); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php if ($jobs === []): ?>
                        <div class="card portal-card p-5 text-center">
                            <div class="text-primary fs-1 mb-3"><i class="bi bi-briefcase"></i></div>
                            <h2 class="h5 fw-semibold mb-2">No jobs found</h2>
                            <p class="text-secondary small mb-4">
                                <?= $statusFilter !== '' ? 'No listings with status "' . e($statusFilter) . '".' : 'Start by posting your first job opening.'; ?>
                            </p>
                            <div>
                                <a href="<?= e(BASE_URL); ?>/employer/post-job.php" class="btn btn-primary btn-sm">Post a Job</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($jobs as $job): ?>
                                <?php
                                $jid = (int) $job['id'];
                                $st = strtolower((string) $job['status']);
                                $badgeClass = match ($st) {
                                    'open'     => 'bg-success-subtle text-success-emphasis border border-success-subtle',
                                    'pending'  => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                    'rejected' => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
                                    default    => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
                                };
                                $city = trim((string) ($job['city'] ?? ''));
                                $state = trim((string) ($job['state'] ?? ''));
                                $locText = $city !== '' ? ($state !== '' && strcasecmp($city, 'Remote') !== 0 ? $city . ', ' . $state : $city) : 'Flexible';
                                ?>
                                <article class="card portal-card p-4">
                                    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                                        <div>
                                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                <span class="badge rounded-pill <?= $badgeClass; ?>">
                                                    <?= $st === 'pending' ? 'Pending Approval' : e(ucfirst($st)); ?>
                                                </span>
                                                <span class="small text-muted">Posted <?= e(time_ago((string) $job['created_at'])); ?></span>
                                            </div>
                                            <h2 class="h6 fw-bold mb-1">
                                                <?php if ($st === 'open'): ?>
                                                    <a href="<?= e(BASE_URL); ?>/job-details.php?id=<?= $jid; ?>" class="text-dark">
                                                        <?= e((string) $job['title']); ?>
                                                    </a>
                                                <?php else: ?>
                                                    <?= e((string) $job['title']); ?>
                                                <?php endif; ?>
                                            </h2>
                                            <div class="small text-secondary">
                                                <span><?= e((string) ($job['category_name'] ?? 'General')); ?></span>
                                                <span class="mx-2">&bull;</span>
                                                <span><i class="bi bi-geo-alt text-primary me-1"></i><?= e($locText); ?></span>
                                                <span class="mx-2">&bull;</span>
                                                <span><?= e(ucwords(str_replace('-', ' ', (string) $job['job_type']))); ?></span>
                                                <span class="mx-2">&bull;</span>
                                                <a href="<?= e(BASE_URL); ?>/employer/applications.php?job_id=<?= $jid; ?>" class="fw-semibold">
                                                    <?= (int) $job['applicant_count']; ?> Applicants
                                                </a>
                                            </div>
                                        </div>

                                        <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                                            <a href="<?= e(BASE_URL); ?>/employer/manage-jobs.php?edit=<?= $jid; ?>" class="btn btn-sm btn-soft-primary">
                                                <i class="bi bi-pencil me-1"></i> Edit
                                            </a>

                                            <?php if (in_array($st, ['open', 'paused'], true)): ?>
                                                <form method="POST" action="<?= e(BASE_URL); ?>/employer/manage-jobs.php" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                    <input type="hidden" name="action" value="close_job">
                                                    <input type="hidden" name="job_id" value="<?= $jid; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning">
                                                        Close
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if (in_array($st, ['closed', 'paused'], true)): ?>
                                                <form method="POST" action="<?= e(BASE_URL); ?>/employer/manage-jobs.php" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                    <input type="hidden" name="action" value="reopen_job">
                                                    <input type="hidden" name="job_id" value="<?= $jid; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-success">
                                                        Reopen
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <form method="POST" action="<?= e(BASE_URL); ?>/employer/manage-jobs.php" class="d-inline" onsubmit="return confirm('Permanently delete this job listing?');">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                <input type="hidden" name="action" value="delete_job">
                                                <input type="hidden" name="job_id" value="<?= $jid; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="bi bi-trash"></i> Delete
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($pagination['html'] !== ''): ?>
                            <div class="mt-4">
                                <?= $pagination['html']; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
