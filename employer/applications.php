<?php
/**
 * Employer Applicants Management Page (employer/applications.php?job_id=)
 * Lists applicants, supports status updates (viewed, shortlisted, interview, selected, rejected),
 * interview scheduling, seeker notifications aur resume download links.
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

ensure_interviews_table($pdo);

$companyId = (int) $company['id'];
$jobId = filter_input(INPUT_GET, 'job_id', FILTER_VALIDATE_INT) ?: 0;
$allowedStatuses = ['applied', 'viewed', 'shortlisted', 'interview', 'selected', 'rejected'];
$statusFilter = strtolower((string) sanitize($_GET['status'] ?? ''));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

// -----------------------------------------------------------------------------
// POST Actions: Status Change & Interview Scheduling
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $returnQuery = trim((string) ($_POST['return_query'] ?? ''));
    $redirectBack = 'employer/applications.php' . ($returnQuery !== '' ? '?' . ltrim($returnQuery, '?') : '');

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect($redirectBack);
    }

    $action = (string) ($_POST['action'] ?? '');
    $applicationId = filter_input(INPUT_POST, 'application_id', FILTER_VALIDATE_INT) ?: 0;

    if ($applicationId <= 0) {
        set_flash('danger', 'Invalid application selected.');
        redirect($redirectBack);
    }

    if ($action === 'change_status') {
        $newStatus = strtolower((string) sanitize($_POST['new_status'] ?? ''));
        $result = update_application_status_with_notification($pdo, $applicationId, $companyId, $newStatus);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect($redirectBack);
    } elseif ($action === 'schedule_interview') {
        $validation = validate_interview_payload($_POST);
        if ($validation['errors'] !== []) {
            set_flash('danger', implode(' ', $validation['errors']));
            redirect($redirectBack);
        }

        $result = update_application_status_with_notification(
            $pdo,
            $applicationId,
            $companyId,
            'interview',
            $validation['data']
        );
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect($redirectBack);
    }
}

// -----------------------------------------------------------------------------
// Load Employer Jobs Dropdown & Verify Requested job_id
// -----------------------------------------------------------------------------
$employerJobs = [];
$selectedJobTitle = '';
try {
    $stmtJobs = $pdo->prepare(
        'SELECT id, title, status FROM jobs WHERE company_id = :cid ORDER BY created_at DESC'
    );
    $stmtJobs->execute([':cid' => $companyId]);
    $employerJobs = $stmtJobs->fetchAll();

    if ($jobId > 0) {
        $foundJob = false;
        foreach ($employerJobs as $ej) {
            if ((int) $ej['id'] === $jobId) {
                $foundJob = true;
                $selectedJobTitle = (string) $ej['title'];
                break;
            }
        }
        if (!$foundJob) {
            set_flash('danger', 'Selected job was not found in your company listings.');
            redirect('employer/applications.php');
        }
    }
} catch (PDOException $e) {
    error_log('Employer applications jobs query error: ' . $e->getMessage());
}

// -----------------------------------------------------------------------------
// Query Applicants with Pagination
// -----------------------------------------------------------------------------
$conditions = ['j.company_id = :company_id'];
$params = [':company_id' => $companyId];

if ($jobId > 0) {
    $conditions[] = 'a.job_id = :job_id';
    $params[':job_id'] = $jobId;
}
if ($statusFilter !== '') {
    $conditions[] = 'a.status = :status';
    $params[':status'] = $statusFilter;
}

$whereSql = implode(' AND ', $conditions);
$totalApplicants = 0;
$applicants = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $stmtCount = $pdo->prepare(
        "SELECT COUNT(*)
         FROM applications a
         INNER JOIN jobs j ON j.id = a.job_id
         WHERE {$whereSql}"
    );
    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalApplicants = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalApplicants, $currentPage, ITEMS_PER_PAGE);

    if ($totalApplicants > 0) {
        $stmtList = $pdo->prepare(
            "SELECT a.id AS application_id, a.status, a.applied_at, a.cover_letter,
                    j.id AS job_id, j.title AS job_title,
                    u.id AS seeker_id, u.name AS seeker_name, u.email AS seeker_email, u.mobile AS seeker_mobile,
                    sp.photo, sp.headline, sp.resume, sp.current_location,
                    iv.interview_date, iv.interview_time, iv.mode AS interview_mode,
                    iv.meeting_link AS interview_link, iv.notes AS interview_notes
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             INNER JOIN users u ON u.id = a.seeker_id
             LEFT JOIN seeker_profiles sp ON sp.user_id = u.id
             LEFT JOIN interviews iv ON iv.application_id = a.id
             WHERE {$whereSql}
             ORDER BY a.applied_at DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmtList->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmtList->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $stmtList->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmtList->execute();
        $applicants = $stmtList->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Employer applicants list error: ' . $e->getMessage());
}

$returnQuery = http_build_query(array_filter([
    'job_id' => $jobId > 0 ? $jobId : null,
    'status' => $statusFilter !== '' ? $statusFilter : null,
    'page'   => $currentPage > 1 ? $currentPage : null,
], static fn ($v): bool => $v !== null));

$statusButtonConfig = [
    'viewed'      => ['label' => 'Viewed', 'class' => 'btn-outline-primary'],
    'shortlisted' => ['label' => 'Shortlist', 'class' => 'btn-outline-info'],
    'selected'    => ['label' => 'Select', 'class' => 'btn-outline-success'],
    'rejected'    => ['label' => 'Reject', 'class' => 'btn-outline-danger'],
];

$pageTitle = $selectedJobTitle !== '' ? 'Applicants: ' . $selectedJobTitle : 'All Applicants';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/employer_sidebar.php'; ?>

            <section class="col-lg-9">
                <!-- Filter Header Card -->
                <div class="card portal-card p-4 mb-4">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
                        <div>
                            <h1 class="h3 fw-bold mb-1">
                                <?= $selectedJobTitle !== '' ? 'Applicants for "' . e($selectedJobTitle) . '"' : 'Job Applicants'; ?>
                            </h1>
                            <p class="text-secondary small mb-0">
                                Review candidates, download resumes, update hiring status, and schedule interviews.
                            </p>
                        </div>
                        <span class="badge badge-soft-primary fs-6">
                            <?= e(number_format($totalApplicants)); ?> <?= $totalApplicants === 1 ? 'Applicant' : 'Applicants'; ?>
                        </span>
                    </div>

                    <form method="GET" action="<?= e(BASE_URL); ?>/employer/applications.php" class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label for="filterJob" class="form-label small fw-semibold">Filter by Job</label>
                            <select class="form-select form-select-sm" id="filterJob" name="job_id">
                                <option value="">All Posted Jobs</option>
                                <?php foreach ($employerJobs as $ej): ?>
                                    <?php $ejId = (int) $ej['id']; ?>
                                    <option value="<?= $ejId; ?>" <?= $jobId === $ejId ? 'selected' : ''; ?>>
                                        <?= e((string) $ej['title']); ?> (<?= e(ucfirst((string) $ej['status'])); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="filterStatus" class="form-label small fw-semibold">Application Status</label>
                            <select class="form-select form-select-sm" id="filterStatus" name="status">
                                <option value="">All Statuses</option>
                                <?php foreach ($allowedStatuses as $st): ?>
                                    <option value="<?= e($st); ?>" <?= $statusFilter === $st ? 'selected' : ''; ?>>
                                        <?= e(ucfirst($st)); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2 d-grid">
                            <button type="submit" class="btn btn-primary btn-sm py-2 fw-semibold">Filter</button>
                        </div>
                    </form>
                </div>

                <!-- Applicants List -->
                <?php if ($applicants === []): ?>
                    <div class="card portal-card p-5 text-center">
                        <div class="text-primary fs-1 mb-3"><i class="bi bi-people"></i></div>
                        <h2 class="h5 fw-semibold mb-2">No applicants found</h2>
                        <p class="text-secondary small mb-3">
                            No candidate applications match the current filter criteria.
                        </p>
                        <?php if ($jobId > 0 || $statusFilter !== ''): ?>
                            <div>
                                <a href="<?= e(BASE_URL); ?>/employer/applications.php" class="btn btn-soft-primary btn-sm">
                                    View All Applicants
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($applicants as $app): ?>
                            <?php
                            $appId = (int) $app['application_id'];
                            $currStatus = strtolower((string) $app['status']);
                            $badgeClass = match ($currStatus) {
                                'viewed'      => 'bg-primary-subtle text-primary-emphasis border border-primary-subtle',
                                'shortlisted' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                                'interview'   => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                'selected'    => 'bg-success-subtle text-success-emphasis border border-success-subtle',
                                'rejected'    => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
                                default       => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
                            };
                            $photoFile = trim((string) ($app['photo'] ?? ''));
                            $hasPhoto = $photoFile !== '' && is_file(PHOTO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($photoFile));
                            $resumeFile = trim((string) ($app['resume'] ?? ''));
                            $hasResume = $resumeFile !== '' && is_file(RESUME_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($resumeFile));
                            $hasInterview = !empty($app['interview_date']);
                            ?>
                            <article class="card portal-card p-4">
                                <div class="d-flex flex-column flex-md-row justify-content-between gap-3 mb-3">
                                    <div class="d-flex align-items-start gap-3 min-w-0">
                                        <?php if ($hasPhoto): ?>
                                            <img src="<?= e(PHOTO_UPLOAD_URL . '/' . basename($photoFile)); ?>"
                                                 alt="<?= e((string) $app['seeker_name']); ?>"
                                                 class="rounded-circle border object-fit-cover flex-shrink-0"
                                                 style="width: 54px; height: 54px;">
                                        <?php else: ?>
                                            <div class="rounded-circle bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center fw-bold fs-5 flex-shrink-0"
                                                 style="width: 54px; height: 54px;">
                                                <?= e(mb_strtoupper(mb_substr((string) $app['seeker_name'], 0, 1))); ?>
                                            </div>
                                        <?php endif; ?>

                                        <div class="min-w-0">
                                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                <h2 class="h6 fw-bold mb-0">
                                                    <a href="<?= e(BASE_URL); ?>/employer/view-candidate.php?application_id=<?= $appId; ?>" class="text-dark">
                                                        <?= e((string) $app['seeker_name']); ?>
                                                    </a>
                                                </h2>
                                                <span class="badge rounded-pill <?= $badgeClass; ?>">
                                                    <?= e(ucfirst($currStatus)); ?>
                                                </span>
                                            </div>
                                            <?php if (!empty($app['headline'])): ?>
                                                <div class="small text-secondary mb-1"><?= e((string) $app['headline']); ?></div>
                                            <?php endif; ?>
                                            <div class="small text-muted d-flex flex-wrap gap-3">
                                                <span><i class="bi bi-briefcase text-primary me-1"></i><?= e((string) $app['job_title']); ?></span>
                                                <?php if (!empty($app['current_location'])): ?>
                                                    <span><i class="bi bi-geo-alt text-primary me-1"></i><?= e((string) $app['current_location']); ?></span>
                                                <?php endif; ?>
                                                <span><i class="bi bi-clock me-1"></i>Applied <?= e(time_ago((string) $app['applied_at'])); ?></span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Profile & Resume Download -->
                                    <div class="d-flex flex-wrap align-items-start gap-2 flex-shrink-0">
                                        <a href="<?= e(BASE_URL); ?>/employer/view-candidate.php?application_id=<?= $appId; ?>" class="btn btn-sm btn-soft-primary">
                                            <i class="bi bi-person-lines-fill me-1"></i> View Profile
                                        </a>
                                        <?php if ($hasResume): ?>
                                            <a href="<?= e(BASE_URL); ?>/employer/view-candidate.php?application_id=<?= $appId; ?>&download_resume=1" class="btn btn-sm btn-outline-secondary">
                                                <i class="bi bi-download me-1"></i> Resume
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <?php if ($hasInterview): ?>
                                    <div class="alert alert-light border border-warning-subtle small py-2 px-3 mb-3">
                                        <i class="bi bi-calendar-event text-warning-emphasis me-1"></i>
                                        <strong>Interview Scheduled:</strong>
                                        <?= e(date('d M Y', strtotime((string) $app['interview_date']))); ?>
                                        at <?= e(date('h:i A', strtotime((string) $app['interview_time']))); ?>
                                        (<?= e(ucfirst((string) $app['interview_mode'])); ?>)
                                        <?php if (!empty($app['interview_link'])): ?>
                                            &bull; <span class="text-break"><?= e((string) $app['interview_link']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <!-- Status Change Buttons -->
                                <div class="pt-3 border-top border-secondary-subtle d-flex flex-wrap align-items-center gap-2">
                                    <span class="small text-secondary fw-medium me-1">Update Status:</span>

                                    <?php foreach ($statusButtonConfig as $stKey => $cfg): ?>
                                        <form method="POST" action="<?= e(BASE_URL); ?>/employer/applications.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                            <input type="hidden" name="action" value="change_status">
                                            <input type="hidden" name="application_id" value="<?= $appId; ?>">
                                            <input type="hidden" name="new_status" value="<?= e($stKey); ?>">
                                            <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                            <button type="submit"
                                                    class="btn btn-sm <?= $currStatus === $stKey ? 'btn-secondary' : $cfg['class']; ?>"
                                                    <?= $currStatus === $stKey ? 'disabled' : ''; ?>>
                                                <?= e($cfg['label']); ?>
                                            </button>
                                        </form>
                                    <?php endforeach; ?>

                                    <button type="button"
                                            class="btn btn-sm btn-outline-warning schedule-interview-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#scheduleInterviewModal"
                                            data-app-id="<?= $appId; ?>"
                                            data-candidate="<?= e((string) $app['seeker_name'] . ' — ' . (string) $app['job_title']); ?>"
                                            data-date="<?= e((string) ($app['interview_date'] ?? '')); ?>"
                                            data-time="<?= e((string) ($app['interview_time'] ?? '')); ?>"
                                            data-mode="<?= e((string) ($app['interview_mode'] ?? 'online')); ?>"
                                            data-link="<?= e((string) ($app['interview_link'] ?? '')); ?>"
                                            data-notes="<?= e((string) ($app['interview_notes'] ?? '')); ?>">
                                        <i class="bi bi-calendar-plus me-1"></i>
                                        <?= $hasInterview ? 'Reschedule Interview' : 'Interview'; ?>
                                    </button>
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
            </section>
        </div>
    </div>
</main>

<?php
$interviewModalActionUrl = BASE_URL . '/employer/applications.php';
require_once __DIR__ . '/../includes/interview_modal.php';
require_once __DIR__ . '/../includes/footer.php';
?>
