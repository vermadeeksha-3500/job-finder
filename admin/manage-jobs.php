<?php
/**
 * Admin Manage Jobs Page (Protected)
 * Search, filter, approve, reject, mark featured aur delete job listings.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

ensure_jobs_pending_status($pdo);

$searchQuery = (string) sanitize($_GET['q'] ?? '');
$allowedStatuses = ['pending', 'open', 'closed', 'paused', 'rejected'];
$statusFilter = strtolower((string) sanitize($_GET['status'] ?? ''));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$featuredFilter = (string) ($_GET['featured'] ?? '');
if (!in_array($featuredFilter, ['1', '0'], true)) {
    $featuredFilter = '';
}
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

$returnQuery = http_build_query(array_filter([
    'q'        => $searchQuery !== '' ? $searchQuery : null,
    'status'   => $statusFilter !== '' ? $statusFilter : null,
    'featured' => $featuredFilter !== '' ? $featuredFilter : null,
    'page'     => $currentPage > 1 ? $currentPage : null,
], static fn ($v): bool => $v !== null));

// -----------------------------------------------------------------------------
// POST Actions: Approve, Reject, Mark Featured, Delete
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postReturnQuery = trim((string) ($_POST['return_query'] ?? ''));
    $redirectBack = 'admin/manage-jobs.php' . ($postReturnQuery !== '' ? '?' . ltrim($postReturnQuery, '?') : '');

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect($redirectBack);
    }

    $action = (string) ($_POST['action'] ?? '');
    $jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT) ?: 0;

    if ($jobId <= 0) {
        set_flash('danger', 'Invalid job selected.');
        redirect($redirectBack);
    }

    try {
        $stmtJob = $pdo->prepare(
            'SELECT j.id, j.title, j.status, j.is_featured, co.user_id AS employer_user_id
             FROM jobs j
             INNER JOIN companies co ON co.id = j.company_id
             WHERE j.id = :id
             LIMIT 1'
        );
        $stmtJob->execute([':id' => $jobId]);
        $targetJob = $stmtJob->fetch();

        if (!$targetJob) {
            set_flash('danger', 'Job listing not found.');
            redirect($redirectBack);
        }

        $jobTitle = (string) $targetJob['title'];
        $employerUserId = (int) ($targetJob['employer_user_id'] ?? 0);

        if ($action === 'approve') {
            $stmt = $pdo->prepare("UPDATE jobs SET status = 'open' WHERE id = :id");
            $stmt->execute([':id' => $jobId]);

            if ($employerUserId > 0) {
                $stmtNotif = $pdo->prepare(
                    'INSERT INTO notifications (user_id, title, message, link)
                     VALUES (:uid, :title, :msg, :link)'
                );
                $stmtNotif->execute([
                    ':uid'   => $employerUserId,
                    ':title' => 'Job Approved',
                    ':msg'   => 'Your job listing "' . $jobTitle . '" has been approved and is now live.',
                    ':link'  => BASE_URL . '/employer/manage-jobs.php',
                ]);
            }

            set_flash('success', 'Job "' . $jobTitle . '" approved and published.');
        } elseif ($action === 'reject') {
            $stmt = $pdo->prepare("UPDATE jobs SET status = 'rejected' WHERE id = :id");
            $stmt->execute([':id' => $jobId]);

            if ($employerUserId > 0) {
                $stmtNotif = $pdo->prepare(
                    'INSERT INTO notifications (user_id, title, message, link)
                     VALUES (:uid, :title, :msg, :link)'
                );
                $stmtNotif->execute([
                    ':uid'   => $employerUserId,
                    ':title' => 'Job Rejected',
                    ':msg'   => 'Your job listing "' . $jobTitle . '" was rejected by the administrator. Please edit and resubmit.',
                    ':link'  => BASE_URL . '/employer/manage-jobs.php',
                ]);
            }

            set_flash('warning', 'Job "' . $jobTitle . '" has been rejected.');
        } elseif ($action === 'toggle_featured') {
            $newFeatured = (int) $targetJob['is_featured'] === 1 ? 0 : 1;
            $stmt = $pdo->prepare('UPDATE jobs SET is_featured = :featured WHERE id = :id');
            $stmt->execute([
                ':featured' => $newFeatured,
                ':id'       => $jobId,
            ]);
            set_flash(
                'info',
                $newFeatured === 1
                    ? 'Job "' . $jobTitle . '" marked as Featured.'
                    : 'Job "' . $jobTitle . '" removed from Featured.'
            );
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM jobs WHERE id = :id');
            $stmt->execute([':id' => $jobId]);
            set_flash('info', 'Job "' . $jobTitle . '" has been deleted.');
        }
    } catch (PDOException $e) {
        error_log('Admin manage jobs action error: ' . $e->getMessage());
        set_flash('danger', 'Unable to process job action right now.');
    }

    redirect($redirectBack);
}

// -----------------------------------------------------------------------------
// Query Jobs with Filters & Pagination
// -----------------------------------------------------------------------------
$conditions = ['1 = 1'];
$params = [];

if ($searchQuery !== '') {
    $escapedLike = '%' . addcslashes($searchQuery, '%_\\') . '%';
    $conditions[] = '(j.title LIKE :q1 OR co.name LIKE :q2 OR cat.name LIKE :q3)';
    $params[':q1'] = $escapedLike;
    $params[':q2'] = $escapedLike;
    $params[':q3'] = $escapedLike;
}
if ($statusFilter !== '') {
    $conditions[] = 'j.status = :status';
    $params[':status'] = $statusFilter;
}
if ($featuredFilter !== '') {
    $conditions[] = 'j.is_featured = :featured';
    $params[':featured'] = (int) $featuredFilter;
}

$whereSql = implode(' AND ', $conditions);
$totalJobs = 0;
$jobs = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $stmtCount = $pdo->prepare(
        "SELECT COUNT(*)
         FROM jobs j
         INNER JOIN companies co ON co.id = j.company_id
         LEFT JOIN categories cat ON cat.id = j.category_id
         WHERE {$whereSql}"
    );
    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalJobs = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalJobs, $currentPage, ITEMS_PER_PAGE);

    if ($totalJobs > 0) {
        $stmtList = $pdo->prepare(
            "SELECT j.id, j.title, j.job_type, j.status, j.is_featured, j.created_at,
                    co.id AS company_id, co.name AS company_name,
                    cat.name AS category_name,
                    loc.city, loc.state,
                    (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.id) AS applicant_count
             FROM jobs j
             INNER JOIN companies co ON co.id = j.company_id
             LEFT JOIN categories cat ON cat.id = j.category_id
             LEFT JOIN locations loc ON loc.id = j.location_id
             WHERE {$whereSql}
             ORDER BY (j.status = 'pending') DESC, j.created_at DESC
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
    error_log('Admin manage jobs list error: ' . $e->getMessage());
}

$pageTitle = 'Manage Jobs';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>

            <section class="col-lg-9">
                <!-- Filter Header -->
                <div class="card portal-card p-4 mb-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                        <div>
                            <h1 class="h3 fw-bold mb-1">Manage Jobs</h1>
                            <p class="text-secondary small mb-0">
                                Approve pending listings, reject invalid posts, mark featured jobs, or delete listings.
                            </p>
                        </div>
                        <span class="badge badge-soft-primary fs-6">
                            <?= e(number_format($totalJobs)); ?> Jobs
                        </span>
                    </div>

                    <form method="GET" action="<?= e(BASE_URL); ?>/admin/manage-jobs.php" class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <label for="jobSearch" class="form-label small fw-semibold">Search</label>
                            <input type="text" class="form-control form-control-sm" id="jobSearch" name="q"
                                   value="<?= e($searchQuery); ?>" placeholder="Job title, company, or category...">
                        </div>

                        <div class="col-md-3">
                            <label for="jobStatus" class="form-label small fw-semibold">Status</label>
                            <select class="form-select form-select-sm" id="jobStatus" name="status">
                                <option value="">All Statuses</option>
                                <?php foreach ($allowedStatuses as $st): ?>
                                    <option value="<?= e($st); ?>" <?= $statusFilter === $st ? 'selected' : ''; ?>>
                                        <?= $st === 'pending' ? 'Pending Approval' : e(ucfirst($st)); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label for="jobFeatured" class="form-label small fw-semibold">Featured</label>
                            <select class="form-select form-select-sm" id="jobFeatured" name="featured">
                                <option value="">All</option>
                                <option value="1" <?= $featuredFilter === '1' ? 'selected' : ''; ?>>Featured</option>
                                <option value="0" <?= $featuredFilter === '0' ? 'selected' : ''; ?>>Standard</option>
                            </select>
                        </div>

                        <div class="col-md-2 d-grid">
                            <button type="submit" class="btn btn-primary btn-sm py-2 fw-semibold">Filter</button>
                        </div>
                    </form>
                </div>

                <!-- Jobs Table -->
                <div class="card portal-card p-4">
                    <?php if ($jobs === []): ?>
                        <div class="text-center py-5 text-secondary">
                            <div class="text-primary fs-1 mb-2"><i class="bi bi-briefcase"></i></div>
                            <h2 class="h5 fw-semibold mb-1">No jobs found</h2>
                            <p class="small mb-3">No job listings match your current filter criteria.</p>
                            <?php if ($searchQuery !== '' || $statusFilter !== '' || $featuredFilter !== ''): ?>
                                <a href="<?= e(BASE_URL); ?>/admin/manage-jobs.php" class="btn btn-soft-primary btn-sm">Reset Filters</a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-secondary">
                                    <tr>
                                        <th>Job &amp; Company</th>
                                        <th>Location</th>
                                        <th>Status</th>
                                        <th>Apps</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($jobs as $job): ?>
                                        <?php
                                        $jid = (int) $job['id'];
                                        $st = strtolower((string) $job['status']);
                                        $isFeatured = (int) $job['is_featured'] === 1;
                                        $badgeClass = match ($st) {
                                            'open'     => 'bg-success-subtle text-success-emphasis',
                                            'pending'  => 'bg-warning-subtle text-warning-emphasis',
                                            'rejected' => 'bg-danger-subtle text-danger-emphasis',
                                            default    => 'bg-secondary-subtle text-secondary-emphasis',
                                        };
                                        $city = trim((string) ($job['city'] ?? ''));
                                        $state = trim((string) ($job['state'] ?? ''));
                                        $locText = $city !== '' ? ($state !== '' && strcasecmp($city, 'Remote') !== 0 ? $city . ', ' . $state : $city) : 'Flexible';
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <a href="<?= e(BASE_URL); ?>/job-details.php?id=<?= $jid; ?>" class="fw-semibold text-dark" target="_blank">
                                                        <?= e((string) $job['title']); ?>
                                                    </a>
                                                    <?php if ($isFeatured): ?>
                                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill">
                                                            <i class="bi bi-star-fill"></i> Featured
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="small text-secondary">
                                                    <a href="<?= e(BASE_URL); ?>/company.php?id=<?= (int) $job['company_id']; ?>" class="text-secondary" target="_blank">
                                                        <?= e((string) $job['company_name']); ?>
                                                    </a>
                                                    <span class="mx-1">&bull;</span>
                                                    <span><?= e((string) ($job['category_name'] ?? 'General')); ?></span>
                                                </div>
                                            </td>
                                            <td class="small text-secondary"><?= e($locText); ?></td>
                                            <td>
                                                <span class="badge rounded-pill <?= $badgeClass; ?>">
                                                    <?= $st === 'pending' ? 'Pending' : e(ucfirst($st)); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge badge-soft-primary"><?= (int) $job['applicant_count']; ?></span>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <div class="d-inline-flex gap-1">
                                                    <?php if ($st !== 'open'): ?>
                                                        <form method="POST" action="<?= e(BASE_URL); ?>/admin/manage-jobs.php" class="d-inline">
                                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                            <input type="hidden" name="action" value="approve">
                                                            <input type="hidden" name="job_id" value="<?= $jid; ?>">
                                                            <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-success">Approve</button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <?php if ($st !== 'rejected'): ?>
                                                        <form method="POST" action="<?= e(BASE_URL); ?>/admin/manage-jobs.php" class="d-inline">
                                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                            <input type="hidden" name="action" value="reject">
                                                            <input type="hidden" name="job_id" value="<?= $jid; ?>">
                                                            <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-warning">Reject</button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <form method="POST" action="<?= e(BASE_URL); ?>/admin/manage-jobs.php" class="d-inline">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                        <input type="hidden" name="action" value="toggle_featured">
                                                        <input type="hidden" name="job_id" value="<?= $jid; ?>">
                                                        <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                                        <button type="submit" class="btn btn-sm <?= $isFeatured ? 'btn-warning' : 'btn-outline-secondary'; ?>" title="Toggle Featured">
                                                            <i class="bi bi-star<?= $isFeatured ? '-fill' : ''; ?>"></i>
                                                        </button>
                                                    </form>

                                                    <form method="POST"
                                                          action="<?= e(BASE_URL); ?>/admin/manage-jobs.php"
                                                          class="d-inline"
                                                          onsubmit="return confirm('Permanently delete this job listing?');">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="job_id" value="<?= $jid; ?>">
                                                        <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete job">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($pagination['html'] !== ''): ?>
                            <div class="mt-4">
                                <?= $pagination['html']; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
