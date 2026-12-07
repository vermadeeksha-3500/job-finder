<?php
/**
 * Job Seeker Dashboard (Protected)
 * Applied jobs count, saved jobs count, profile completion % aur recent applications dikhata hai.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('seeker');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$appliedCount = 0;
$savedCount = 0;
$shortlistedCount = 0;
$recentApplications = [];

try {
    $stmtApplied = $pdo->prepare('SELECT COUNT(*) FROM applications WHERE seeker_id = :id');
    $stmtApplied->execute([':id' => $userId]);
    $appliedCount = (int) $stmtApplied->fetchColumn();

    $stmtSaved = $pdo->prepare('SELECT COUNT(*) FROM saved_jobs WHERE seeker_id = :id');
    $stmtSaved->execute([':id' => $userId]);
    $savedCount = (int) $stmtSaved->fetchColumn();

    $stmtShort = $pdo->prepare(
        "SELECT COUNT(*) FROM applications
         WHERE seeker_id = :id AND status IN ('shortlisted', 'interview', 'selected')"
    );
    $stmtShort->execute([':id' => $userId]);
    $shortlistedCount = (int) $stmtShort->fetchColumn();

    $stmtRecent = $pdo->prepare(
        'SELECT a.id, a.status, a.applied_at,
                j.id AS job_id, j.title AS job_title,
                co.name AS company_name
         FROM applications a
         INNER JOIN jobs j ON j.id = a.job_id
         INNER JOIN companies co ON co.id = j.company_id
         WHERE a.seeker_id = :id
         ORDER BY a.applied_at DESC
         LIMIT 5'
    );
    $stmtRecent->execute([':id' => $userId]);
    $recentApplications = $stmtRecent->fetchAll();
} catch (PDOException $e) {
    error_log('Seeker dashboard query error: ' . $e->getMessage());
}

$completion = get_seeker_profile_completion($pdo, $userId);
$completionPct = $completion['percentage'];
$missingItems = $completion['missing'];

$pageTitle = 'Seeker Dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<style>
    /* Dashboard viewport: navbar remains in place; only the right content pane scrolls. */
    @media (min-width: 992px) {

        html,
        body {
            height: 100%;
            overflow: hidden;
        }

        main.dashboard-shell {
            height: calc(100dvh - 208px);
            min-height: 0;
            box-sizing: border-box;
            overflow: hidden;
            padding-top: 1rem !important;
            padding-bottom: 1rem !important;
        }

        main.dashboard-shell>.dashboard-container {
            height: 100%;
            max-width: 1440px;
        }

        .dashboard-layout {
            height: 100%;
            align-items: stretch !important;
        }

        /* Sidebar remains stationary and has no separate scrollbar. */
        .dashboard-layout>[class*="col-"]:first-child {
            position: sticky;
            top: 0;
            align-self: stretch;
            height: 100%;
            max-height: 100%;
            overflow: hidden !important;
            z-index: 5;
        }

        /* The dashboard's main panel is the only scrolling region. */
        .dashboard-content-scroll {
            height: 100%;
            min-height: 0;
            overflow-y: auto;
            overflow-x: hidden;
            overscroll-behavior: contain;
            scrollbar-gutter: stable;
            padding: 0 .35rem .75rem 0;
        }
    }

    @media (max-width: 991.98px) {

        html,
        body {
            height: auto;
            overflow: auto;
        }

        main.dashboard-shell {
            height: auto;
            overflow: visible;
        }

        .dashboard-layout>[class*="col-"]:first-child {
            position: static;
            height: auto;
            max-height: none;
            overflow: visible !important;
        }

        .dashboard-content-scroll {
            height: auto;
            overflow: visible;
        }
    }

    .portal-card {
        border: 1px solid rgba(148, 163, 184, .18);
        border-radius: 16px;
        box-shadow: 0 4px 18px rgba(15, 23, 42, .035);
    }

    .portal-card-hover {
        transition: transform .2s ease, box-shadow .2s ease;
    }

    .portal-card-hover:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 26px rgba(37, 99, 235, .10);
    }

    .dashboard-welcome {
        background: linear-gradient(135deg, rgba(37, 99, 235, .08), rgba(239, 246, 255, .72));
        border: 1px solid rgba(37, 99, 235, .10);
        border-radius: 18px;
        padding: 1.25rem;
    }

    .dashboard-stat-number {
        letter-spacing: -.03em;
    }

    .dashboard-table-card {
        overflow: hidden;
    }

    @media (max-width: 575.98px) {
        .dashboard-welcome {
            padding: 1rem;
        }

        .dashboard-stat-card {
            padding: 1.1rem !important;
        }
    }
</style>

<main class="dashboard-shell py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container dashboard-container">
        <?= render_flash(); ?>

        <div class="row g-4 dashboard-layout">
            <?php require_once __DIR__ . '/../includes/seeker_sidebar.php'; ?>

            <section class="col-lg-9 dashboard-content-scroll">
                <!-- Header Banner -->
                <div
                    class="dashboard-welcome d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
                    <div>
                        <span class="badge badge-soft-primary mb-2">Job Seeker</span>
                        <h1 class="h3 fw-bold mb-1">Welcome,
                            <?= e((string) ($_SESSION['user_name'] ?? 'Job Seeker')); ?>
                        </h1>
                        <p class="text-secondary small mb-0">
                            Track your applications, saved jobs, and profile strength.
                        </p>
                    </div>
                    <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-primary">
                        <i class="bi bi-search me-1"></i> Browse Jobs
                    </a>
                </div>

                <!-- Summary Stat Cards -->
                <div class="row g-3 g-md-4 mb-4">
                    <div class="col-12 col-sm-6 col-xl-4">
                        <div class="card portal-card portal-card-hover dashboard-stat-card p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Applied Jobs</span>
                                <span class="icon-box" style="width: 40px; height: 40px; font-size: 1.1rem;">
                                    <i class="bi bi-send-check"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold dashboard-stat-number mb-2"><?= e(number_format($appliedCount)); ?>
                            </div>
                            <a href="<?= e(BASE_URL); ?>/seeker/applied-jobs.php" class="small fw-semibold">
                                View applications <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-12 col-sm-6 col-xl-4">
                        <div class="card portal-card portal-card-hover dashboard-stat-card p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Saved Jobs</span>
                                <span class="icon-box" style="width: 40px; height: 40px; font-size: 1.1rem;">
                                    <i class="bi bi-bookmark-fill"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold dashboard-stat-number mb-2"><?= e(number_format($savedCount)); ?>
                            </div>
                            <a href="<?= e(BASE_URL); ?>/seeker/saved-jobs.php" class="small fw-semibold">
                                View saved jobs <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-12 col-sm-6 col-xl-4">
                        <div class="card portal-card portal-card-hover dashboard-stat-card p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Shortlisted / Offers</span>
                                <span class="icon-box" style="width: 40px; height: 40px; font-size: 1.1rem;">
                                    <i class="bi bi-award"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold dashboard-stat-number mb-2">
                                <?= e(number_format($shortlistedCount)); ?></div>
                            <span class="small text-secondary">Active positive updates</span>
                        </div>
                    </div>
                </div>

                <!-- Profile Completion Card -->
                <div class="card portal-card p-4 mb-4">
                    <div
                        class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                        <div>
                            <h2 class="h5 fw-bold mb-1">Profile Completion: <?= $completionPct; ?>%</h2>
                            <p class="text-secondary small mb-0">
                                <?= $completionPct === 100
                                    ? 'Great job! Your profile is complete and ready for recruiters.'
                                    : 'Complete your profile to rank higher in employer searches.'; ?>
                            </p>
                        </div>
                        <a href="<?= e(BASE_URL); ?>/seeker/profile.php" class="btn btn-soft-primary btn-sm">
                            <i class="bi bi-pencil-square me-1"></i> Edit Profile
                        </a>
                    </div>

                    <div class="progress mb-3" style="height: 10px;" role="progressbar"
                        aria-valuenow="<?= $completionPct; ?>" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar <?= $completionPct === 100 ? 'bg-success' : 'bg-primary'; ?>"
                            style="width: <?= $completionPct; ?>%;"></div>
                    </div>

                    <?php if ($missingItems !== []): ?>
                        <div class="d-flex flex-wrap gap-2 small">
                            <span class="text-muted">Next steps:</span>
                            <?php foreach (array_slice($missingItems, 0, 4) as $item): ?>
                                <span class="badge bg-light text-secondary border fw-normal">
                                    <i class="bi bi-plus-circle text-primary me-1"></i><?= e($item); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Recent Applications -->
                <div class="card portal-card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 fw-bold mb-0">Recent Applications</h2>
                        <a href="<?= e(BASE_URL); ?>/seeker/applied-jobs.php" class="small fw-semibold">View All</a>
                    </div>

                    <?php if ($recentApplications === []): ?>
                        <div class="text-center py-4 text-secondary">
                            <p class="mb-3">You haven't applied to any jobs yet.</p>
                            <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-soft-primary btn-sm">Find Open Roles</a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-secondary">
                                    <tr>
                                        <th>Job Title</th>
                                        <th>Company</th>
                                        <th>Status</th>
                                        <th>Applied</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentApplications as $app): ?>
                                        <?php
                                        $appStatus = strtolower((string) $app['status']);
                                        $badgeClass = match ($appStatus) {
                                            'shortlisted', 'interview' => 'bg-info-subtle text-info-emphasis',
                                            'selected' => 'bg-success-subtle text-success-emphasis',
                                            'rejected' => 'bg-danger-subtle text-danger-emphasis',
                                            default => 'bg-secondary-subtle text-secondary-emphasis',
                                        };
                                        ?>
                                        <tr>
                                            <td>
                                                <a href="<?= e(BASE_URL); ?>/job-details.php?id=<?= (int) $app['job_id']; ?>"
                                                    class="fw-semibold text-dark">
                                                    <?= e((string) $app['job_title']); ?>
                                                </a>
                                            </td>
                                            <td class="text-secondary"><?= e((string) $app['company_name']); ?></td>
                                            <td>
                                                <span class="badge rounded-pill <?= $badgeClass; ?>">
                                                    <?= e(ucfirst($appStatus)); ?>
                                                </span>
                                            </td>
                                            <td class="small text-muted"><?= e(time_ago((string) $app['applied_at'])); ?></td>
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