<?php
/**
 * Job Seeker Job Alerts Page (Protected)
 * Keyword, location, category, job type aur frequency preferences save/manage karta hai.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('seeker');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$errors = [];

$allowedJobTypes = [
    'full-time'  => 'Full Time',
    'part-time'  => 'Part Time',
    'contract'   => 'Contract',
    'internship' => 'Internship',
    'remote'     => 'Remote',
];

$old = [
    'keyword'     => '',
    'location_id' => 0,
    'category_id' => 0,
    'job_type'    => '',
    'frequency'   => 'weekly',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('seeker/job-alerts.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_alert') {
        $keyword = (string) sanitize($_POST['keyword'] ?? '');
        $locationId = filter_input(INPUT_POST, 'location_id', FILTER_VALIDATE_INT) ?: 0;
        $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT) ?: 0;
        $jobType = strtolower((string) sanitize($_POST['job_type'] ?? ''));
        $frequency = strtolower((string) sanitize($_POST['frequency'] ?? 'weekly'));

        if (!array_key_exists($jobType, $allowedJobTypes)) {
            $jobType = '';
        }
        if (!in_array($frequency, ['daily', 'weekly'], true)) {
            $frequency = 'weekly';
        }

        $old = [
            'keyword'     => $keyword,
            'location_id' => $locationId,
            'category_id' => $categoryId,
            'job_type'    => $jobType,
            'frequency'   => $frequency,
        ];

        if ($keyword === '' && $locationId <= 0 && $categoryId <= 0 && $jobType === '') {
            $errors[] = 'Please specify at least a keyword, location, category, or job type for your alert.';
        }
        if (mb_strlen($keyword) > 150) {
            $errors[] = 'Keyword cannot exceed 150 characters.';
        }

        if ($errors === []) {
            try {
                $stmtInsert = $pdo->prepare(
                    'INSERT INTO job_alerts (seeker_id, keyword, category_id, location_id, job_type, frequency, is_active)
                     VALUES (:seeker_id, :keyword, :category_id, :location_id, :job_type, :frequency, 1)'
                );
                $stmtInsert->execute([
                    ':seeker_id'   => $userId,
                    ':keyword'     => $keyword !== '' ? $keyword : null,
                    ':category_id' => $categoryId > 0 ? $categoryId : null,
                    ':location_id' => $locationId > 0 ? $locationId : null,
                    ':job_type'    => $jobType !== '' ? $jobType : null,
                    ':frequency'   => $frequency,
                ]);

                set_flash('success', 'Job alert saved! You can view matching openings anytime.');
                redirect('seeker/job-alerts.php');
            } catch (PDOException $e) {
                error_log('Create job alert error: ' . $e->getMessage());
                $errors[] = 'Unable to save job alert. Please check your selected options.';
            }
        }
    } elseif ($action === 'toggle_alert') {
        $alertId = filter_input(INPUT_POST, 'alert_id', FILTER_VALIDATE_INT) ?: 0;
        if ($alertId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE job_alerts SET is_active = 1 - is_active WHERE id = :id AND seeker_id = :seeker_id'
            );
            $stmt->execute([':id' => $alertId, ':seeker_id' => $userId]);
            set_flash('info', 'Job alert status updated.');
        }
        redirect('seeker/job-alerts.php');
    } elseif ($action === 'delete_alert') {
        $alertId = filter_input(INPUT_POST, 'alert_id', FILTER_VALIDATE_INT) ?: 0;
        if ($alertId > 0) {
            $stmt = $pdo->prepare('DELETE FROM job_alerts WHERE id = :id AND seeker_id = :seeker_id');
            $stmt->execute([':id' => $alertId, ':seeker_id' => $userId]);
            set_flash('info', 'Job alert deleted.');
        }
        redirect('seeker/job-alerts.php');
    }
}

// Dropdown options aur saved alerts load karein
$locations = [];
$categories = [];
$alerts = [];

try {
    $locations = $pdo->query('SELECT id, city, state FROM locations WHERE status = 1 ORDER BY city ASC')->fetchAll();
    $categories = $pdo->query('SELECT id, name FROM categories WHERE status = 1 ORDER BY name ASC')->fetchAll();

    $stmtAlerts = $pdo->prepare(
        'SELECT ja.*, c.name AS category_name, l.city, l.state
         FROM job_alerts ja
         LEFT JOIN categories c ON c.id = ja.category_id
         LEFT JOIN locations l ON l.id = ja.location_id
         WHERE ja.seeker_id = :seeker_id
         ORDER BY ja.created_at DESC'
    );
    $stmtAlerts->execute([':seeker_id' => $userId]);
    $alerts = $stmtAlerts->fetchAll();
} catch (PDOException $e) {
    error_log('Load job alerts error: ' . $e->getMessage());
}

$completion = get_seeker_profile_completion($pdo, $userId);

$pageTitle = 'Job Alerts';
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
                <!-- Create Job Alert Card -->
                <div class="card portal-card p-4 mb-4">
                    <h1 class="h3 fw-bold mb-1">Job Alerts</h1>
                    <p class="text-secondary small mb-4">
                        Save custom search criteria for keyword, location, and category to stay on top of matching jobs.
                    </p>

                    <form method="POST" action="<?= e(BASE_URL); ?>/seeker/job-alerts.php">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                        <input type="hidden" name="action" value="create_alert">

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="alertKeyword" class="form-label small fw-semibold">Keyword</label>
                                <input type="text"
                                       class="form-control"
                                       id="alertKeyword"
                                       name="keyword"
                                       value="<?= e($old['keyword']); ?>"
                                       maxlength="150"
                                       placeholder="e.g. PHP Developer, Data Analyst">
                            </div>

                            <div class="col-md-6">
                                <label for="alertLocation" class="form-label small fw-semibold">Location</label>
                                <select class="form-select" id="alertLocation" name="location_id">
                                    <option value="">Any Location</option>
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
                                <label for="alertCategory" class="form-label small fw-semibold">Category</label>
                                <select class="form-select" id="alertCategory" name="category_id">
                                    <option value="">Any Category</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <?php $cid = (int) $cat['id']; ?>
                                        <option value="<?= $cid; ?>" <?= $old['category_id'] === $cid ? 'selected' : ''; ?>>
                                            <?= e((string) $cat['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label for="alertJobType" class="form-label small fw-semibold">Job Type</label>
                                <select class="form-select" id="alertJobType" name="job_type">
                                    <option value="">Any Job Type</option>
                                    <?php foreach ($allowedJobTypes as $key => $label): ?>
                                        <option value="<?= e($key); ?>" <?= $old['job_type'] === $key ? 'selected' : ''; ?>>
                                            <?= e($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label for="alertFrequency" class="form-label small fw-semibold">Alert Frequency</label>
                                <select class="form-select" id="alertFrequency" name="frequency">
                                    <option value="daily" <?= $old['frequency'] === 'daily' ? 'selected' : ''; ?>>Daily</option>
                                    <option value="weekly" <?= $old['frequency'] === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                                </select>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-bell-plus me-1"></i> Save Job Alert
                        </button>
                    </form>
                </div>

                <!-- Saved Alerts List -->
                <div class="card portal-card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 fw-bold mb-0">Saved Alerts</h2>
                        <span class="badge badge-soft-primary"><?= count($alerts); ?> Total</span>
                    </div>

                    <?php if ($alerts === []): ?>
                        <p class="text-secondary small mb-0">
                            You have not created any job alerts yet. Use the form above to set one up.
                        </p>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($alerts as $alert): ?>
                                <?php
                                $isActive = (int) $alert['is_active'] === 1;
                                $searchParams = array_filter([
                                    'q'        => $alert['keyword'] ?? '',
                                    'location' => $alert['location_id'] ?? '',
                                    'category' => $alert['category_id'] ?? '',
                                    'job_type' => $alert['job_type'] ?? '',
                                ], static fn ($v): bool => $v !== null && $v !== '');
                                $matchUrl = BASE_URL . '/jobs.php' . ($searchParams !== [] ? '?' . http_build_query($searchParams) : '');

                                $city = trim((string) ($alert['city'] ?? ''));
                                $state = trim((string) ($alert['state'] ?? ''));
                                $locText = $city !== '' ? ($state !== '' && strcasecmp($city, 'Remote') !== 0 ? $city . ', ' . $state : $city) : '';
                                ?>
                                <div class="p-3 rounded-3 border bg-light bg-opacity-50 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                                    <div>
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                            <span class="badge <?= $isActive ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis'; ?> rounded-pill">
                                                <?= $isActive ? 'Active' : 'Paused'; ?>
                                            </span>
                                            <span class="badge badge-soft-primary">
                                                <?= e(ucfirst((string) $alert['frequency'])); ?>
                                            </span>
                                            <span class="small text-muted">
                                                Created <?= e(time_ago((string) $alert['created_at'])); ?>
                                            </span>
                                        </div>

                                        <div class="d-flex flex-wrap gap-3 small text-secondary">
                                            <?php if (!empty($alert['keyword'])): ?>
                                                <span><strong class="text-dark">Keyword:</strong> <?= e((string) $alert['keyword']); ?></span>
                                            <?php endif; ?>
                                            <?php if ($locText !== ''): ?>
                                                <span><strong class="text-dark">Location:</strong> <?= e($locText); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($alert['category_name'])): ?>
                                                <span><strong class="text-dark">Category:</strong> <?= e((string) $alert['category_name']); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($alert['job_type'])): ?>
                                                <span><strong class="text-dark">Type:</strong> <?= e(ucwords(str_replace('-', ' ', (string) $alert['job_type']))); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                                        <a href="<?= e($matchUrl); ?>" class="btn btn-sm btn-soft-primary">
                                            <i class="bi bi-search me-1"></i>Matching Jobs
                                        </a>
                                        <form method="POST" action="<?= e(BASE_URL); ?>/seeker/job-alerts.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                            <input type="hidden" name="action" value="toggle_alert">
                                            <input type="hidden" name="alert_id" value="<?= (int) $alert['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">
                                                <?= $isActive ? 'Pause' : 'Activate'; ?>
                                            </button>
                                        </form>
                                        <form method="POST" action="<?= e(BASE_URL); ?>/seeker/job-alerts.php" class="d-inline" onsubmit="return confirm('Delete this job alert?');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                            <input type="hidden" name="action" value="delete_alert">
                                            <input type="hidden" name="alert_id" value="<?= (int) $alert['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
