<?php
/**
 * Employer View Candidate Page (Protected)
 * Full candidate profile (basic info, education, experience, skills), resume download,
 * status change buttons aur interview scheduling.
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
$applicationId = filter_input(INPUT_GET, 'application_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'application_id', FILTER_VALIDATE_INT)
    ?: 0;

if ($applicationId <= 0) {
    set_flash('danger', 'Invalid candidate application selected.');
    redirect('employer/applications.php');
}

// Application + Candidate + Job details fetch karein (ownership check ke saath)
$candidate = null;
try {
    $stmtApp = $pdo->prepare(
        'SELECT a.id AS application_id, a.job_id, a.seeker_id, a.cover_letter, a.status, a.applied_at,
                j.title AS job_title, j.job_type,
                u.name AS seeker_name, u.email AS seeker_email, u.mobile AS seeker_mobile,
                sp.photo, sp.headline, sp.about, sp.resume, sp.current_location, sp.expected_salary,
                iv.interview_date, iv.interview_time, iv.mode AS interview_mode,
                iv.meeting_link AS interview_link, iv.notes AS interview_notes
         FROM applications a
         INNER JOIN jobs j ON j.id = a.job_id
         INNER JOIN users u ON u.id = a.seeker_id
         LEFT JOIN seeker_profiles sp ON sp.user_id = u.id
         LEFT JOIN interviews iv ON iv.application_id = a.id
         WHERE a.id = :app_id AND j.company_id = :company_id
         LIMIT 1'
    );
    $stmtApp->execute([
        ':app_id'     => $applicationId,
        ':company_id' => $companyId,
    ]);
    $candidate = $stmtApp->fetch() ?: null;
} catch (PDOException $e) {
    error_log('View candidate query error: ' . $e->getMessage());
}

if ($candidate === null) {
    set_flash('danger', 'Candidate application not found or unauthorized.');
    redirect('employer/applications.php');
}

// -----------------------------------------------------------------------------
// Resume Download Handler (?download_resume=1)
// -----------------------------------------------------------------------------
if (isset($_GET['download_resume']) && (string) $_GET['download_resume'] === '1') {
    $resumeFile = basename(trim((string) ($candidate['resume'] ?? '')));
    $diskPath = $resumeFile !== '' ? RESUME_UPLOAD_PATH . DIRECTORY_SEPARATOR . $resumeFile : '';

    if ($resumeFile === '' || !is_file($diskPath)) {
        set_flash('warning', 'Resume file is not available for download.');
        redirect('employer/view-candidate.php?application_id=' . $applicationId);
    }

    $ext = strtolower(pathinfo($resumeFile, PATHINFO_EXTENSION));
    $mimeType = match ($ext) {
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        default => 'application/octet-stream',
    };

    $safeCandidateSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) $candidate['seeker_name']) ?: 'Candidate';
    $downloadName = trim($safeCandidateSlug, '_') . '_Resume' . ($ext !== '' ? '.' . $ext : '');

    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Description: File Transfer');
    header('Content-Type: ' . $mimeType);
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . (string) filesize($diskPath));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, must-revalidate');
    readfile($diskPath);
    exit;
}

// -----------------------------------------------------------------------------
// POST Actions: Status Change & Interview Scheduling
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $redirectSelf = 'employer/view-candidate.php?application_id=' . $applicationId;

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect($redirectSelf);
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'change_status') {
        $newStatus = strtolower((string) sanitize($_POST['new_status'] ?? ''));
        $result = update_application_status_with_notification($pdo, $applicationId, $companyId, $newStatus);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect($redirectSelf);
    } elseif ($action === 'schedule_interview') {
        $validation = validate_interview_payload($_POST);
        if ($validation['errors'] !== []) {
            set_flash('danger', implode(' ', $validation['errors']));
            redirect($redirectSelf);
        }

        $result = update_application_status_with_notification(
            $pdo,
            $applicationId,
            $companyId,
            'interview',
            $validation['data']
        );
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect($redirectSelf);
    }
}

// -----------------------------------------------------------------------------
// Load Education, Experience & Skills for Candidate
// -----------------------------------------------------------------------------
$seekerId = (int) $candidate['seeker_id'];
$educations = [];
$experiences = [];
$skills = [];

try {
    $stmtEdu = $pdo->prepare('SELECT * FROM education WHERE user_id = :uid ORDER BY start_year DESC, id DESC');
    $stmtEdu->execute([':uid' => $seekerId]);
    $educations = $stmtEdu->fetchAll();

    $stmtExp = $pdo->prepare('SELECT * FROM experience WHERE user_id = :uid ORDER BY is_current DESC, start_date DESC, id DESC');
    $stmtExp->execute([':uid' => $seekerId]);
    $experiences = $stmtExp->fetchAll();

    $stmtSkills = $pdo->prepare(
        'SELECT s.name, ss.proficiency
         FROM seeker_skills ss
         INNER JOIN skills s ON s.id = ss.skill_id
         WHERE ss.user_id = :uid
         ORDER BY s.name ASC'
    );
    $stmtSkills->execute([':uid' => $seekerId]);
    $skills = $stmtSkills->fetchAll();
} catch (PDOException $e) {
    error_log('Candidate details load error: ' . $e->getMessage());
}

$currStatus = strtolower((string) $candidate['status']);
$badgeClass = match ($currStatus) {
    'viewed'      => 'bg-primary-subtle text-primary-emphasis border border-primary-subtle',
    'shortlisted' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
    'interview'   => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
    'selected'    => 'bg-success-subtle text-success-emphasis border border-success-subtle',
    'rejected'    => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
    default       => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
};

$photoFile = trim((string) ($candidate['photo'] ?? ''));
$hasPhoto = $photoFile !== '' && is_file(PHOTO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($photoFile));
$resumeFile = trim((string) ($candidate['resume'] ?? ''));
$hasResume = $resumeFile !== '' && is_file(RESUME_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($resumeFile));
$hasInterview = !empty($candidate['interview_date']);

$statusButtonConfig = [
    'viewed'      => ['label' => 'Viewed', 'class' => 'btn-outline-primary'],
    'shortlisted' => ['label' => 'Shortlist', 'class' => 'btn-outline-info'],
    'selected'    => ['label' => 'Select', 'class' => 'btn-outline-success'],
    'rejected'    => ['label' => 'Reject', 'class' => 'btn-outline-danger'],
];

$pageTitle = (string) $candidate['seeker_name'] . ' — Candidate Profile';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/employer_sidebar.php'; ?>

            <section class="col-lg-9">
                <div class="mb-3">
                    <a href="<?= e(BASE_URL); ?>/employer/applications.php?job_id=<?= (int) $candidate['job_id']; ?>" class="small fw-semibold">
                        <i class="bi bi-arrow-left me-1"></i> Back to Applicants
                    </a>
                </div>

                <!-- Candidate Header & Action Card -->
                <div class="card portal-card p-4 p-md-5 mb-4">
                    <div class="d-flex flex-column flex-md-row justify-content-between gap-4 mb-4">
                        <div class="d-flex align-items-start gap-3">
                            <?php if ($hasPhoto): ?>
                                <img src="<?= e(PHOTO_UPLOAD_URL . '/' . basename($photoFile)); ?>"
                                     alt="<?= e((string) $candidate['seeker_name']); ?>"
                                     class="rounded-circle border object-fit-cover flex-shrink-0"
                                     style="width: 74px; height: 74px;">
                            <?php else: ?>
                                <div class="rounded-circle bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center fw-bold fs-3 flex-shrink-0"
                                     style="width: 74px; height: 74px;">
                                    <?= e(mb_strtoupper(mb_substr((string) $candidate['seeker_name'], 0, 1))); ?>
                                </div>
                            <?php endif; ?>

                            <div>
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <h1 class="h3 fw-bold mb-0"><?= e((string) $candidate['seeker_name']); ?></h1>
                                    <span class="badge rounded-pill <?= $badgeClass; ?>"><?= e(ucfirst($currStatus)); ?></span>
                                </div>
                                <?php if (!empty($candidate['headline'])): ?>
                                    <p class="text-secondary mb-2"><?= e((string) $candidate['headline']); ?></p>
                                <?php endif; ?>
                                <div class="small text-secondary d-flex flex-wrap gap-3">
                                    <span><i class="bi bi-envelope text-primary me-1"></i><?= e((string) $candidate['seeker_email']); ?></span>
                                    <?php if (!empty($candidate['seeker_mobile'])): ?>
                                        <span><i class="bi bi-telephone text-primary me-1"></i><?= e((string) $candidate['seeker_mobile']); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($candidate['current_location'])): ?>
                                        <span><i class="bi bi-geo-alt text-primary me-1"></i><?= e((string) $candidate['current_location']); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($candidate['expected_salary'])): ?>
                                        <span><i class="bi bi-currency-rupee text-primary me-1"></i>Expected: ₹<?= e(number_format((float) $candidate['expected_salary'])); ?>/yr</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="flex-shrink-0">
                            <?php if ($hasResume): ?>
                                <a href="<?= e(BASE_URL); ?>/employer/view-candidate.php?application_id=<?= $applicationId; ?>&download_resume=1"
                                   class="btn btn-primary fw-semibold">
                                    <i class="bi bi-download me-1"></i> Download Resume
                                </a>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border px-3 py-2">No Resume Uploaded</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="p-3 rounded-3 bg-light border small mb-4">
                        <span class="text-secondary">Applied for:</span>
                        <strong class="text-dark ms-1"><?= e((string) $candidate['job_title']); ?></strong>
                        <span class="mx-2 text-muted">&bull;</span>
                        <span class="text-muted">Submitted <?= e(date('d M Y, h:i A', strtotime((string) $candidate['applied_at']))); ?></span>
                    </div>

                    <?php if ($hasInterview): ?>
                        <div class="alert alert-warning bg-warning-subtle border-warning-subtle text-dark small mb-4">
                            <div class="fw-bold mb-1">
                                <i class="bi bi-calendar-check me-1"></i>Scheduled Interview
                            </div>
                            <div>
                                <strong>Date &amp; Time:</strong>
                                <?= e(date('d M Y', strtotime((string) $candidate['interview_date']))); ?>
                                at <?= e(date('h:i A', strtotime((string) $candidate['interview_time']))); ?>
                                &bull; <strong>Mode:</strong> <?= e(ucfirst((string) $candidate['interview_mode'])); ?>
                            </div>
                            <?php if (!empty($candidate['interview_link'])): ?>
                                <div class="mt-1">
                                    <strong>Link / Venue:</strong> <?= e((string) $candidate['interview_link']); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($candidate['interview_notes'])): ?>
                                <div class="mt-1">
                                    <strong>Notes:</strong> <?= e((string) $candidate['interview_notes']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Status Change Controls -->
                    <div class="pt-3 border-top border-secondary-subtle d-flex flex-wrap align-items-center gap-2">
                        <span class="small fw-semibold text-secondary me-1">Change Status:</span>
                        <?php foreach ($statusButtonConfig as $stKey => $cfg): ?>
                            <form method="POST" action="<?= e(BASE_URL); ?>/employer/view-candidate.php?application_id=<?= $applicationId; ?>" class="d-inline">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                <input type="hidden" name="action" value="change_status">
                                <input type="hidden" name="application_id" value="<?= $applicationId; ?>">
                                <input type="hidden" name="new_status" value="<?= e($stKey); ?>">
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
                                data-app-id="<?= $applicationId; ?>"
                                data-candidate="<?= e((string) $candidate['seeker_name'] . ' — ' . (string) $candidate['job_title']); ?>"
                                data-date="<?= e((string) ($candidate['interview_date'] ?? '')); ?>"
                                data-time="<?= e((string) ($candidate['interview_time'] ?? '')); ?>"
                                data-mode="<?= e((string) ($candidate['interview_mode'] ?? 'online')); ?>"
                                data-link="<?= e((string) ($candidate['interview_link'] ?? '')); ?>"
                                data-notes="<?= e((string) ($candidate['interview_notes'] ?? '')); ?>">
                            <i class="bi bi-calendar-plus me-1"></i>
                            <?= $hasInterview ? 'Reschedule Interview' : 'Schedule Interview'; ?>
                        </button>
                    </div>
                </div>

                <!-- Cover Letter & About -->
                <?php if (!empty($candidate['cover_letter']) || !empty($candidate['about'])): ?>
                    <div class="card portal-card p-4 mb-4">
                        <?php if (!empty($candidate['cover_letter'])): ?>
                            <h2 class="h5 fw-bold mb-2">Cover Letter</h2>
                            <p class="text-secondary small <?= !empty($candidate['about']) ? 'mb-4' : 'mb-0'; ?>" style="white-space: pre-line;">
                                <?= e((string) $candidate['cover_letter']); ?>
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($candidate['about'])): ?>
                            <h2 class="h5 fw-bold mb-2">About Candidate</h2>
                            <p class="text-secondary small mb-0" style="white-space: pre-line;">
                                <?= e((string) $candidate['about']); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Skills -->
                <div class="card portal-card p-4 mb-4">
                    <h2 class="h5 fw-bold mb-3"><i class="bi bi-lightning-charge text-primary me-2"></i>Skills</h2>
                    <?php if ($skills === []): ?>
                        <p class="text-secondary small mb-0">No skills listed by candidate.</p>
                    <?php else: ?>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($skills as $sk): ?>
                                <span class="badge badge-soft-primary py-2 px-3">
                                    <?= e((string) $sk['name']); ?>
                                    <span class="opacity-75 fw-normal ms-1">(<?= e(ucfirst((string) $sk['proficiency'])); ?>)</span>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Work Experience -->
                <div class="card portal-card p-4 mb-4">
                    <h2 class="h5 fw-bold mb-3"><i class="bi bi-briefcase text-primary me-2"></i>Work Experience</h2>
                    <?php if ($experiences === []): ?>
                        <p class="text-secondary small mb-0">No work experience listed.</p>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($experiences as $exp): ?>
                                <div class="p-3 rounded-3 border bg-light bg-opacity-50">
                                    <div class="fw-semibold text-dark"><?= e((string) $exp['job_title']); ?></div>
                                    <div class="small text-secondary">
                                        <?= e((string) $exp['company_name']); ?>
                                        <?= !empty($exp['location']) ? ' · ' . e((string) $exp['location']) : ''; ?>
                                    </div>
                                    <div class="small text-muted mb-1">
                                        <?= e(date('M Y', strtotime((string) $exp['start_date']))); ?> –
                                        <?= (int) $exp['is_current'] === 1 ? 'Present' : (!empty($exp['end_date']) ? e(date('M Y', strtotime((string) $exp['end_date']))) : 'N/A'); ?>
                                    </div>
                                    <?php if (!empty($exp['description'])): ?>
                                        <p class="small text-secondary mb-0" style="white-space: pre-line;"><?= e((string) $exp['description']); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Education -->
                <div class="card portal-card p-4">
                    <h2 class="h5 fw-bold mb-3"><i class="bi bi-mortarboard text-primary me-2"></i>Education</h2>
                    <?php if ($educations === []): ?>
                        <p class="text-secondary small mb-0">No education details listed.</p>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($educations as $edu): ?>
                                <div class="p-3 rounded-3 border bg-light bg-opacity-50">
                                    <div class="fw-semibold text-dark">
                                        <?= e((string) $edu['degree']); ?>
                                        <?= !empty($edu['field_of_study']) ? ' — ' . e((string) $edu['field_of_study']) : ''; ?>
                                    </div>
                                    <div class="small text-secondary"><?= e((string) $edu['institution']); ?></div>
                                    <div class="small text-muted">
                                        <?= (int) $edu['start_year']; ?> – <?= !empty($edu['end_year']) ? (int) $edu['end_year'] : 'Present'; ?>
                                        <?= !empty($edu['grade']) ? ' · Grade: ' . e((string) $edu['grade']) : ''; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php
$interviewModalActionUrl = BASE_URL . '/employer/view-candidate.php?application_id=' . $applicationId;
require_once __DIR__ . '/../includes/interview_modal.php';
require_once __DIR__ . '/../includes/footer.php';
?>
