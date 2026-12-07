<?php
/**
 * Employer Dashboard (Protected)
 * Total jobs, active jobs, total applications, shortlisted counts aur recent job listings dikhata hai.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('employer');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$company = get_employer_company($pdo, $userId);
$companyId = $company ? (int) $company['id'] : 0;

$totalJobs = 0;
$activeJobs = 0;
$pendingJobs = 0;
$totalApplications = 0;
$shortlistedCount = 0;
$recentJobs = [];

if ($companyId > 0) {
    try {
        $stmtTotal = $pdo->prepare('SELECT COUNT(*) FROM jobs WHERE company_id = :cid');
        $stmtTotal->execute([':cid' => $companyId]);
        $totalJobs = (int) $stmtTotal->fetchColumn();

        $stmtActive = $pdo->prepare(
            "SELECT COUNT(*) FROM jobs
             WHERE company_id = :cid
               AND status = 'open'
               AND (last_date IS NULL OR last_date >= CURDATE())"
        );
        $stmtActive->execute([':cid' => $companyId]);
        $activeJobs = (int) $stmtActive->fetchColumn();

        $stmtPending = $pdo->prepare(
            "SELECT COUNT(*) FROM jobs WHERE company_id = :cid AND status = 'pending'"
        );
        $stmtPending->execute([':cid' => $companyId]);
        $pendingJobs = (int) $stmtPending->fetchColumn();

        $stmtApps = $pdo->prepare(
            'SELECT COUNT(*)
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             WHERE j.company_id = :cid'
        );
        $stmtApps->execute([':cid' => $companyId]);
        $totalApplications = (int) $stmtApps->fetchColumn();

        $stmtShort = $pdo->prepare(
            "SELECT COUNT(*)
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             WHERE j.company_id = :cid AND a.status = 'shortlisted'"
        );
        $stmtShort->execute([':cid' => $companyId]);
        $shortlistedCount = (int) $stmtShort->fetchColumn();

        $stmtRecent = $pdo->prepare(
            'SELECT j.id, j.title, j.job_type, j.status, j.created_at,
                    COUNT(a.id) AS applicant_count
             FROM jobs j
             LEFT JOIN applications a ON a.job_id = j.id
             WHERE j.company_id = :cid
             GROUP BY j.id, j.title, j.job_type, j.status, j.created_at
             ORDER BY j.created_at DESC
             LIMIT 5'
        );
        $stmtRecent->execute([':cid' => $companyId]);
        $recentJobs = $stmtRecent->fetchAll();
    } catch (PDOException $e) {
        error_log('Employer dashboard query error: ' . $e->getMessage());
    }
}

$pageTitle = 'Employer Dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/employer_sidebar.php'; ?>

            <section class="col-lg-9">
                <!-- Header -->
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
                    <div>
                        <span class="badge badge-soft-primary mb-2">Employer</span>
                        <h1 class="h3 fw-bold mb-1">Welcome, <?= e((string) ($_SESSION['user_name'] ?? 'Employer')); ?></h1>
                        <p class="text-secondary small mb-0">
                            <?= $company ? e((string) $company['name']) : 'Complete your company profile to start hiring.'; ?>
                        </p>
                    </div>
                    <a href="<?= e(BASE_URL); ?>/employer/post-job.php" class="btn btn-primary">
                        <i class="bi bi-plus-circle me-1"></i> Post a New Job
                    </a>
                </div>

                <?php if ($company === null): ?>
                    <div class="alert alert-warning d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-4">
                        <div>
                            <i class="bi bi-exclamation-circle-fill me-2"></i>
                            Please set up your company profile before posting job openings.
                        </div>
                        <a href="<?= e(BASE_URL); ?>/employer/company-profile.php" class="btn btn-sm btn-warning fw-semibold">
                            Setup Company Profile
                        </a>
                    </div>
                <?php endif; ?>

                <!-- 4 Stat Cards: Total Jobs, Active Jobs, Total Applications, Shortlisted -->
                <div class="row g-3 g-md-4 mb-4">
                    <div class="col-6 col-xl-3">
                        <div class="card portal-card portal-card-hover p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Total Jobs</span>
                                <span class="icon-box" style="width: 38px; height: 38px; font-size: 1.05rem;">
                                    <i class="bi bi-briefcase"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold mb-1"><?= e(number_format($totalJobs)); ?></div>
                            <?php if ($pendingJobs > 0): ?>
                                <span class="small text-warning-emphasis"><?= e(number_format($pendingJobs)); ?> pending approval</span>
                            <?php else: ?>
                                <span class="small text-secondary">All posted listings</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="col-6 col-xl-3">
                        <div class="card portal-card portal-card-hover p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Active Jobs</span>
                                <span class="icon-box" style="width: 38px; height: 38px; font-size: 1.05rem;">
                                    <i class="bi bi-check-circle"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold mb-1"><?= e(number_format($activeJobs)); ?></div>
                            <span class="small text-secondary">Live for candidates</span>
                        </div>
                    </div>

                    <div class="col-6 col-xl-3">
                        <div class="card portal-card portal-card-hover p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Applications</span>
                                <span class="icon-box" style="width: 38px; height: 38px; font-size: 1.05rem;">
                                    <i class="bi bi-people"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold mb-1"><?= e(number_format($totalApplications)); ?></div>
                            <a href="<?= e(BASE_URL); ?>/employer/applications.php" class="small fw-semibold">
                                View applicants <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-6 col-xl-3">
                        <div class="card portal-card portal-card-hover p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Shortlisted</span>
                                <span class="icon-box" style="width: 38px; height: 38px; font-size: 1.05rem;">
                                    <i class="bi bi-star"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold mb-1"><?= e(number_format($shortlistedCount)); ?></div>
                            <span class="small text-secondary">Top candidates</span>
                        </div>
                    </div>
                </div>

                <!-- Recent Job Listings -->
                <div class="card portal-card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 fw-bold mb-0">Recent Job Postings</h2>
                        <a href="<?= e(BASE_URL); ?>/employer/manage-jobs.php" class="small fw-semibold">Manage All Jobs</a>
                    </div>

                    <?php if ($recentJobs === []): ?>
                        <div class="text-center py-4 text-secondary">
                            <p class="mb-3">You have not posted any jobs yet.</p>
                            <a href="<?= e(BASE_URL); ?>/employer/post-job.php" class="btn btn-soft-primary btn-sm">Post Your First Job</a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-secondary">
                                    <tr>
                                        <th>Job Title</th>
                                        <th>Type</th>
                                        <th>Status</th>
                                        <th>Applicants</th>
                                        <th>Posted</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentJobs as $job): ?>
                                        <?php
                                        $st = strtolower((string) $job['status']);
                                        $badgeClass = match ($st) {
                                            'open'     => 'bg-success-subtle text-success-emphasis',
                                            'pending'  => 'bg-warning-subtle text-warning-emphasis',
                                            'rejected' => 'bg-danger-subtle text-danger-emphasis',
                                            default    => 'bg-secondary-subtle text-secondary-emphasis',
                                        };
                                        ?>
                                        <tr>
                                            <td class="fw-semibold text-dark">
                                                <?= e((string) $job['title']); ?>
                                            </td>
                                            <td class="small text-secondary">
                                                <?= e(ucwords(str_replace('-', ' ', (string) $job['job_type']))); ?>
                                            </td>
                                            <td>
                                                <span class="badge rounded-pill <?= $badgeClass; ?>">
                                                    <?= $st === 'pending' ? 'Pending Approval' : e(ucfirst($st)); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="<?= e(BASE_URL); ?>/employer/applications.php?job_id=<?= (int) $job['id']; ?>" class="badge badge-soft-primary">
                                                    <?= (int) $job['applicant_count']; ?>
                                                </a>
                                            </td>
                                            <td class="small text-muted"><?= e(time_ago((string) $job['created_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
