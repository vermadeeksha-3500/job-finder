<?php
/**
 * Job Seeker Applied Jobs Page (Protected)
 * Status filter, status badges, applied date, cover letter preview aur pagination ke saath.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('seeker');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$allowedStatuses = ['applied', 'viewed', 'shortlisted', 'interview', 'selected', 'rejected'];
$statusFilter = strtolower((string) sanitize($_GET['status'] ?? ''));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

$totalApplications = 0;
$applications = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $whereSql = 'a.seeker_id = :seeker_id';
    $params = [':seeker_id' => $userId];
    if ($statusFilter !== '') {
        $whereSql .= ' AND a.status = :status';
        $params[':status'] = $statusFilter;
    }

    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM applications a WHERE {$whereSql}");
    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalApplications = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalApplications, $currentPage, ITEMS_PER_PAGE);

    if ($totalApplications > 0) {
        $stmtList = $pdo->prepare(
            "SELECT a.id AS application_id, a.cover_letter, a.status, a.applied_at, a.updated_at,
                    j.id AS job_id, j.title AS job_title, j.job_type, j.status AS job_status,
                    co.id AS company_id, co.name AS company_name, co.logo AS company_logo,
                    loc.city, loc.state
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             INNER JOIN companies co ON co.id = j.company_id
             LEFT JOIN locations loc ON loc.id = j.location_id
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
        $applications = $stmtList->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Applied jobs query error: ' . $e->getMessage());
}

$completion = get_seeker_profile_completion($pdo, $userId);

$pageTitle = 'Applied Jobs';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/seeker_sidebar.php'; ?>

            <section class="col-lg-9">
                <div class="card portal-card p-4 mb-4">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
                        <div>
                            <h1 class="h3 fw-bold mb-1">My Applied Jobs</h1>
                            <p class="text-secondary small mb-0">
                                Track every application and its hiring status update.
                            </p>
                        </div>
                        <span class="badge badge-soft-primary fs-6">
                            <?= e(number_format($totalApplications)); ?> <?= $totalApplications === 1 ? 'Application' : 'Applications'; ?>
                        </span>
                    </div>

                    <!-- Status Filter Pills -->
                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= e(BASE_URL); ?>/seeker/applied-jobs.php"
                           class="btn btn-sm <?= $statusFilter === '' ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                            All
                        </a>
                        <?php foreach ($allowedStatuses as $st): ?>
                            <a href="<?= e(BASE_URL); ?>/seeker/applied-jobs.php?status=<?= e($st); ?>"
                               class="btn btn-sm <?= $statusFilter === $st ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                                <?= e(ucfirst($st)); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if ($applications === []): ?>
                    <div class="card portal-card p-5 text-center">
                        <div class="text-primary fs-1 mb-3"><i class="bi bi-file-earmark-text"></i></div>
                        <h2 class="h5 fw-semibold mb-2">
                            <?= $statusFilter !== '' ? 'No applications with status "' . e(ucfirst($statusFilter)) . '"' : 'No applications yet'; ?>
                        </h2>
                        <p class="text-secondary small mb-4">
                            <?= $statusFilter !== '' ? 'Try viewing all applications or search for new opportunities.' : 'Start applying to jobs that match your skills and experience.'; ?>
                        </p>
                        <div class="d-flex justify-content-center gap-2">
                            <?php if ($statusFilter !== ''): ?>
                                <a href="<?= e(BASE_URL); ?>/seeker/applied-jobs.php" class="btn btn-outline-primary btn-sm">Show All</a>
                            <?php endif; ?>
                            <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-primary btn-sm">Browse Open Jobs</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($applications as $app): ?>
                            <?php
                            $appStatus = strtolower((string) $app['status']);
                            $badgeClass = match ($appStatus) {
                                'viewed'      => 'bg-primary-subtle text-primary-emphasis border border-primary-subtle',
                                'shortlisted' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                                'interview'   => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                'selected'    => 'bg-success-subtle text-success-emphasis border border-success-subtle',
                                'rejected'    => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
                                default       => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
                            };
                            $city = trim((string) ($app['city'] ?? ''));
                            $state = trim((string) ($app['state'] ?? ''));
                            $locText = $city !== '' ? ($state !== '' && strcasecmp($city, 'Remote') !== 0 ? $city . ', ' . $state : $city) : 'Location flexible';
                            $appId = (int) $app['application_id'];
                            ?>
                            <article class="card portal-card p-4">
                                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                                    <div class="d-flex align-items-start gap-3 min-w-0">
                                        <?= render_company_logo((string) $app['company_name'], isset($app['company_logo']) ? (string) $app['company_logo'] : null); ?>
                                        <div class="min-w-0">
                                            <h2 class="h6 fw-bold mb-1">
                                                <a href="<?= e(BASE_URL); ?>/job-details.php?id=<?= (int) $app['job_id']; ?>" class="text-dark">
                                                    <?= e((string) $app['job_title']); ?>
                                                </a>
                                            </h2>
                                            <div class="small text-secondary mb-2">
                                                <a href="<?= e(BASE_URL); ?>/company.php?id=<?= (int) $app['company_id']; ?>" class="fw-medium text-secondary">
                                                    <?= e((string) $app['company_name']); ?>
                                                </a>
                                                <span class="mx-2">&bull;</span>
                                                <span><i class="bi bi-geo-alt text-primary me-1"></i><?= e($locText); ?></span>
                                                <span class="mx-2">&bull;</span>
                                                <span><?= e(ucwords(str_replace('-', ' ', (string) $app['job_type']))); ?></span>
                                            </div>
                                            <div class="small text-muted">
                                                <i class="bi bi-calendar3 me-1"></i>
                                                Applied on <?= e(date('d M Y, h:i A', strtotime((string) $app['applied_at']))); ?>
                                                (<?= e(time_ago((string) $app['applied_at'])); ?>)
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
                                        <span class="badge rounded-pill px-3 py-2 <?= $badgeClass; ?>">
                                            <?= e(ucfirst($appStatus)); ?>
                                        </span>
                                        <?php if (!empty($app['cover_letter'])): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary"
                                                    data-bs-toggle="collapse"
                                                    data-bs-target="#coverLetter<?= $appId; ?>"
                                                    aria-expanded="false">
                                                Cover Letter
                                            </button>
                                        <?php endif; ?>
                                        <a href="<?= e(BASE_URL); ?>/job-details.php?id=<?= (int) $app['job_id']; ?>" class="btn btn-sm btn-soft-primary">
                                            View Job
                                        </a>
                                    </div>
                                </div>

                                <?php if (!empty($app['cover_letter'])): ?>
                                    <div class="collapse mt-3 pt-3 border-top border-secondary-subtle" id="coverLetter<?= $appId; ?>">
                                        <div class="small fw-semibold text-dark mb-1">Your Cover Letter</div>
                                        <p class="small text-secondary mb-0" style="white-space: pre-line;"><?= e((string) $app['cover_letter']); ?></p>
                                    </div>
                                <?php endif; ?>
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
