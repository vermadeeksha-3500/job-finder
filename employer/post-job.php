<?php
/**
 * Employer Post Job Page (Protected)
 * Nayi job post karne par status 'pending' set hota hai jab tak admin approve na kare.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('employer');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$company = get_employer_company($pdo, $userId);

if ($company === null) {
    set_flash('warning', 'Please complete your company profile before posting a job.');
    redirect('employer/company-profile.php');
}

ensure_jobs_pending_status($pdo);

$categories = [];
$locations = [];
try {
    $categories = $pdo->query('SELECT id, name FROM categories WHERE status = 1 ORDER BY name ASC')->fetchAll();
    $locations = $pdo->query('SELECT id, city, state FROM locations WHERE status = 1 ORDER BY city ASC')->fetchAll();
} catch (PDOException $e) {
    error_log('Post job dropdown query error: ' . $e->getMessage());
}

$errors = [];
$old = [
    'title'        => '',
    'category_id'  => 0,
    'location_id'  => (int) ($company['location_id'] ?? 0),
    'job_type'     => 'full-time',
    'experience'   => '',
    'salary_min'   => '',
    'salary_max'   => '',
    'openings'     => '1',
    'last_date'    => '',
    'description'  => '',
    'requirements' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('employer/post-job.php');
    }

    $validation = validate_job_payload($_POST);
    $errors = $validation['errors'];
    $data = $validation['data'];

    $old = [
        'title'        => (string) $data['title'],
        'category_id'  => (int) $data['category_id'],
        'location_id'  => (int) $data['location_id'],
        'job_type'     => (string) $data['job_type'],
        'experience'   => (string) ($data['experience'] ?? ''),
        'salary_min'   => (string) ($_POST['salary_min'] ?? ''),
        'salary_max'   => (string) ($_POST['salary_max'] ?? ''),
        'openings'     => (string) $data['openings'],
        'last_date'    => (string) ($data['last_date'] ?? ''),
        'description'  => (string) $data['description'],
        'requirements' => (string) ($data['requirements'] ?? ''),
    ];

    if ($data['last_date'] !== null && $data['last_date'] < date('Y-m-d')) {
        $errors[] = 'Application deadline cannot be in the past.';
    }

    if ($errors === []) {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO jobs (
                    company_id, category_id, location_id, title, description, requirements,
                    job_type, experience, salary_min, salary_max, openings, last_date, status
                 ) VALUES (
                    :company_id, :category_id, :location_id, :title, :description, :requirements,
                    :job_type, :experience, :salary_min, :salary_max, :openings, :last_date, 'pending'
                 )"
            );
            $stmt->execute([
                ':company_id'   => (int) $company['id'],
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
            ]);

            set_flash('success', 'Job submitted successfully! It is now pending admin approval.');
            redirect('employer/manage-jobs.php');
        } catch (PDOException $e) {
            error_log('Post job insert error: ' . $e->getMessage());
            $errors[] = 'Unable to post your job right now. Please try again.';
        }
    }
}

$pageTitle = 'Post a Job';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger shadow-sm" role="alert">
                <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Please fix the following:</div>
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
                            <h1 class="h3 fw-bold mb-1">Post a New Job</h1>
                            <p class="text-secondary small mb-0">
                                Posting as <strong><?= e((string) $company['name']); ?></strong>. New listings require admin approval before going live.
                            </p>
                        </div>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3 py-2">
                            <i class="bi bi-hourglass-split me-1"></i>Pending Approval Workflow
                        </span>
                    </div>

                    <form method="POST" action="<?= e(BASE_URL); ?>/employer/post-job.php">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">

                        <div class="mb-3">
                            <label for="jobTitle" class="form-label small fw-semibold">Job Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="jobTitle" name="title"
                                   value="<?= e($old['title']); ?>" maxlength="180"
                                   placeholder="e.g. Senior Core PHP & MySQL Developer" required>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label for="jobCategory" class="form-label small fw-semibold">Category <span class="text-danger">*</span></label>
                                <select class="form-select" id="jobCategory" name="category_id" required>
                                    <option value="">Select Category</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <?php $cid = (int) $cat['id']; ?>
                                        <option value="<?= $cid; ?>" <?= $old['category_id'] === $cid ? 'selected' : ''; ?>>
                                            <?= e((string) $cat['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label for="jobLocation" class="form-label small fw-semibold">Location <span class="text-danger">*</span></label>
                                <select class="form-select" id="jobLocation" name="location_id" required>
                                    <option value="">Select Location</option>
                                    <?php foreach ($locations as $loc): ?>
                                        <?php
                                        $lid = (int) $loc['id'];
                                        $city = (string) $loc['city'];
                                        $state = (string) $loc['state'];
                                        $locLabel = strcasecmp($city, 'Remote') === 0 ? $city : $city . ', ' . $state;
                                        ?>
                                        <option value="<?= $lid; ?>" <?= $old['location_id'] === $lid ? 'selected' : ''; ?>>
                                            <?= e($locLabel); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label for="jobType" class="form-label small fw-semibold">Job Type <span class="text-danger">*</span></label>
                                <select class="form-select" id="jobType" name="job_type" required>
                                    <?php foreach (['full-time' => 'Full Time', 'part-time' => 'Part Time', 'contract' => 'Contract', 'internship' => 'Internship', 'remote' => 'Remote'] as $k => $lbl): ?>
                                        <option value="<?= $k; ?>" <?= $old['job_type'] === $k ? 'selected' : ''; ?>>
                                            <?= e($lbl); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <label for="jobExp" class="form-label small fw-semibold">Experience</label>
                                <input type="text" class="form-control" id="jobExp" name="experience"
                                       list="expSuggestions" value="<?= e($old['experience']); ?>"
                                       placeholder="e.g. 2-4 Years">
                                <datalist id="expSuggestions">
                                    <option value="0-1 Years">
                                    <option value="1-3 Years">
                                    <option value="2-4 Years">
                                    <option value="3-5 Years">
                                    <option value="5+ Years">
                                </datalist>
                            </div>

                            <div class="col-md-3">
                                <label for="salaryMin" class="form-label small fw-semibold">Min Salary (₹/yr)</label>
                                <input type="number" class="form-control" id="salaryMin" name="salary_min"
                                       min="0" step="1000" value="<?= e($old['salary_min']); ?>" placeholder="e.g. 600000">
                            </div>

                            <div class="col-md-3">
                                <label for="salaryMax" class="form-label small fw-semibold">Max Salary (₹/yr)</label>
                                <input type="number" class="form-control" id="salaryMax" name="salary_max"
                                       min="0" step="1000" value="<?= e($old['salary_max']); ?>" placeholder="e.g. 1200000">
                            </div>

                            <div class="col-md-3">
                                <label for="openings" class="form-label small fw-semibold">Openings <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="openings" name="openings"
                                       min="1" max="1000" value="<?= e($old['openings']); ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="lastDate" class="form-label small fw-semibold">Application Deadline</label>
                            <input type="date" class="form-control" id="lastDate" name="last_date"
                                   min="<?= date('Y-m-d'); ?>" value="<?= e($old['last_date']); ?>" style="max-width: 240px;">
                        </div>

                        <div class="mb-3">
                            <label for="jobDesc" class="form-label small fw-semibold">Job Description <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="jobDesc" name="description" rows="5"
                                      placeholder="Describe the role, day-to-day responsibilities, and team..." required><?= e($old['description']); ?></textarea>
                        </div>

                        <div class="mb-4">
                            <label for="jobReqs" class="form-label small fw-semibold">Requirements &amp; Qualifications</label>
                            <textarea class="form-control" id="jobReqs" name="requirements" rows="4"
                                      placeholder="List required technical skills, tools, and educational background..."><?= e($old['requirements']); ?></textarea>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary px-4 fw-semibold">
                                <i class="bi bi-send-check me-1"></i> Submit Job for Approval
                            </button>
                            <a href="<?= e(BASE_URL); ?>/employer/manage-jobs.php" class="btn btn-outline-secondary">
                                Cancel
                            </a>
                        </div>
                    </form>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
