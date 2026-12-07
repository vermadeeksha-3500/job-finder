<?php
/**
 * Admin View All Applications Page (Protected)
 * Portal-wide applications listing with search, status filter aur pagination.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

ensure_interviews_table($pdo);

$searchQuery = (string) sanitize($_GET['q'] ?? '');
$allowedStatuses = ['applied', 'viewed', 'shortlisted', 'interview', 'selected', 'rejected'];
$statusFilter = strtolower((string) sanitize($_GET['status'] ?? ''));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

$conditions = ['1 = 1'];
$params = [];

if ($searchQuery !== '') {
    $escapedLike = '%' . addcslashes($searchQuery, '%_\\') . '%';
    $conditions[] = '(u.name LIKE :q1 OR u.email LIKE :q2 OR j.title LIKE :q3 OR co.name LIKE :q4)';
    $params[':q1'] = $escapedLike;
    $params[':q2'] = $escapedLike;
    $params[':q3'] = $escapedLike;
    $params[':q4'] = $escapedLike;
}
if ($statusFilter !== '') {
    $conditions[] = 'a.status = :status';
    $params[':status'] = $statusFilter;
}

$whereSql = implode(' AND ', $conditions);
$totalApplications = 0;
$applications = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $stmtCount = $pdo->prepare(
        "SELECT COUNT(*)
         FROM applications a
         INNER JOIN jobs j ON j.id = a.job_id
         INNER JOIN companies co ON co.id = j.company_id
         INNER JOIN users u ON u.id = a.seeker_id
         WHERE {$whereSql}"
    );
    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalApplications = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalApplications, $currentPage, ITEMS_PER_PAGE);

    if ($totalApplications > 0) {
        $stmtList = $pdo->prepare(
            "SELECT a.id AS application_id, a.status, a.applied_at, a.cover_letter,
                    j.id AS job_id, j.title AS job_title,
                    co.id AS company_id, co.name AS company_name,
                    u.name AS seeker_name, u.email AS seeker_email,
                    iv.interview_date, iv.interview_time, iv.mode AS interview_mode
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             INNER JOIN companies co ON co.id = j.company_id
             INNER JOIN users u ON u.id = a.seeker_id
             LEFT JOIN interviews iv ON iv.application_id = a.id
             WHERE {$whereSql}
             ORDER BY a.applied_at DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmtList->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmtList->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $stmtList->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmtList->execute();
        $applications = $stmtList->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Admin applications list error: ' . $e->getMessage());
}

$pageTitle = 'All Applications';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>

            <section class="col-lg-9">
                <div class="card portal-card p-4 mb-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                        <div>
                            <h1 class="h3 fw-bold mb-1">All Applications</h1>
                            <p class="text-secondary small mb-0">
                                View and monitor all candidate applications across the platform.
                            </p>
                        </div>
                        <span class="badge badge-soft-primary fs-6">
                            <?= e(number_format($totalApplications)); ?> Applications
                        </span>
                    </div>

                    <form method="GET" action="<?= e(BASE_URL); ?>/admin/applications.php" class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label for="appSearch" class="form-label small fw-semibold">Search</label>
                            <input type="text" class="form-control form-control-sm" id="appSearch" name="q"
                                   value="<?= e($searchQuery); ?>" placeholder="Seeker name, email, job title, or company...">
                        </div>
                        <div class="col-md-4">
                            <label for="appStatus" class="form-label small fw-semibold">Status</label>
                            <select class="form-select form-select-sm" id="appStatus" name="status">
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

                <div class="card portal-card p-4">
                    <?php if ($applications === []): ?>
                        <div class="text-center py-5 text-secondary">
                            <div class="text-primary fs-1 mb-2"><i class="bi bi-file-earmark-text"></i></div>
                            <h2 class="h5 fw-semibold mb-1">No applications found</h2>
                            <p class="small mb-3">No candidate applications match your current filter criteria.</p>
                            <?php if ($searchQuery !== '' || $statusFilter !== ''): ?>
                                <a href="<?= e(BASE_URL); ?>/admin/applications.php" class="btn btn-soft-primary btn-sm">Reset Filters</a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-secondary">
                                    <tr>
                                        <th>Applicant</th>
                                        <th>Job &amp; Company</th>
                                        <th>Status</th>
                                        <th>Applied</th>
                                        <th class="text-end">Details</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($applications as $app): ?>
                                        <?php
                                        $appId = (int) $app['application_id'];
                                        $st = strtolower((string) $app['status']);
                                        $badgeClass = match ($st) {
                                            'viewed'      => 'bg-primary-subtle text-primary-emphasis',
                                            'shortlisted' => 'bg-info-subtle text-info-emphasis',
                                            'interview'   => 'bg-warning-subtle text-warning-emphasis',
                                            'selected'    => 'bg-success-subtle text-success-emphasis',
                                            'rejected'    => 'bg-danger-subtle text-danger-emphasis',
                                            default       => 'bg-secondary-subtle text-secondary-emphasis',
                                        };
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold text-dark"><?= e((string) $app['seeker_name']); ?></div>
                                                <div class="small text-secondary"><?= e((string) $app['seeker_email']); ?></div>
                                            </td>
                                            <td>
                                                <a href="<?= e(BASE_URL); ?>/job-details.php?id=<?= (int) $app['job_id']; ?>" class="fw-semibold text-dark" target="_blank">
                                                    <?= e((string) $app['job_title']); ?>
                                                </a>
                                                <div class="small text-secondary">
                                                    <a href="<?= e(BASE_URL); ?>/company.php?id=<?= (int) $app['company_id']; ?>" class="text-secondary" target="_blank">
                                                        <?= e((string) $app['company_name']); ?>
                                                    </a>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge rounded-pill <?= $badgeClass; ?>">
                                                    <?= e(ucfirst($st)); ?>
                                                </span>
                                                <?php if (!empty($app['interview_date'])): ?>
                                                    <div class="small text-muted mt-1">
                                                        <?= e(date('d M Y', strtotime((string) $app['interview_date']))); ?>
                                                        (<?= e(ucfirst((string) $app['interview_mode'])); ?>)
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small text-muted text-nowrap">
                                                <div><?= e(date('d M Y', strtotime((string) $app['applied_at']))); ?></div>
                                                <div><?= e(time_ago((string) $app['applied_at'])); ?></div>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <?php if (!empty($app['cover_letter'])): ?>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-secondary"
                                                            data-bs-toggle="collapse"
                                                            data-bs-target="#adminCover<?= $appId; ?>"
                                                            aria-expanded="false">
                                                        Cover Letter
                                                    </button>
                                                <?php else: ?>
                                                    <span class="small text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php if (!empty($app['cover_letter'])): ?>
                                            <tr class="collapse" id="adminCover<?= $appId; ?>">
                                                <td colspan="5" class="bg-light small text-secondary p-3">
                                                    <strong class="text-dark d-block mb-1">Cover Letter:</strong>
                                                    <span style="white-space: pre-line;"><?= e((string) $app['cover_letter']); ?></span>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($pagination['html'] !== ''): ?>
                            <div class="mt-4"><?= $pagination['html']; ?></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
