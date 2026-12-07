<?php
/**
 * Admin Dashboard (Protected)
 * Stats cards (total seekers, employers, jobs, applications) aur monthly applications Chart.js chart.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$stats = [
    'seekers' => 0,
    'employers' => 0,
    'jobs' => 0,
    'pending_jobs' => 0,
    'applications' => 0,
];

$monthlyLabels = [];
$monthlyCounts = [];

try {
    $stats['seekers'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'seeker'")->fetchColumn();
    $stats['employers'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'employer'")->fetchColumn();
    $stats['jobs'] = (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
    $stats['pending_jobs'] = (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'pending'")->fetchColumn();
    $stats['applications'] = (int) $pdo->query('SELECT COUNT(*) FROM applications')->fetchColumn();

    // Last 12 months ke applications per month fetch karein (0-filled timeline ke saath)
    $startMonth = new DateTimeImmutable('first day of -11 months 00:00:00');
    $stmtMonthly = $pdo->prepare(
        "SELECT DATE_FORMAT(applied_at, '%Y-%m') AS ym, COUNT(*) AS total
         FROM applications
         WHERE applied_at >= :start_date
         GROUP BY DATE_FORMAT(applied_at, '%Y-%m')
         ORDER BY ym ASC"
    );
    $stmtMonthly->execute([':start_date' => $startMonth->format('Y-m-d H:i:s')]);
    $rawCounts = [];
    foreach ($stmtMonthly->fetchAll() as $row) {
        $rawCounts[(string) $row['ym']] = (int) $row['total'];
    }

    for ($i = 0; $i < 12; $i++) {
        $monthDt = $startMonth->modify("+{$i} months");
        $ymKey = $monthDt->format('Y-m');
        $monthlyLabels[] = $monthDt->format('M Y');
        $monthlyCounts[] = $rawCounts[$ymKey] ?? 0;
    }
} catch (PDOException $e) {
    error_log('Admin dashboard query error: ' . $e->getMessage());
}

$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<style>
    /* Dashboard layout: existing blue/white color palette ko preserve kiya hai */
    main .container {
        max-width: 1440px;
    }

    main .row.g-4 {
        align-items: flex-start;
    }

    /* Sidebar column: desktop par navbar ke neeche sticky */
    @media (min-width: 992px) {
        main .row.g-4 > .col-lg-3,
        main .row.g-4 > .col-lg-3.col-md-4,
        main .row.g-4 > [class*="col-"]:first-child {
            position: sticky;
            top: 88px;
            align-self: flex-start;
            height: fit-content;
            max-height: calc(100vh - 104px);
            overflow-y: auto;
            overscroll-behavior: contain;
            z-index: 5;
        }
    }

    /* Mobile: sidebar content ko sticky na karein */
    @media (max-width: 991.98px) {
        main .row.g-4 > [class*="col-"]:first-child {
            position: static;
            top: auto;
            max-height: none;
            overflow: visible;
        }
    }

    /* Dashboard cards ko consistent, clean spacing */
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

    #applicationsPerMonthChart {
        max-width: 100%;
    }
</style>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>

            <section class="col-lg-9">
                <!-- Header -->
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
                    <div>
                        <span class="role-badge mb-2 d-inline-block">Administrator</span>
                        <h1 class="h3 fw-bold mb-1">Admin Dashboard</h1>
                        <p class="text-secondary small mb-0">
                            Platform-wide overview of job seekers, employers, listings, and application trends.
                        </p>
                    </div>
                </div>

                <!-- 4 Stats Cards -->
                <div class="row g-3 g-md-4 mb-4">
                    <div class="col-6 col-xl-3">
                        <div class="card portal-card portal-card-hover p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Total Seekers</span>
                                <span class="icon-box" style="width: 38px; height: 38px; font-size: 1.05rem;">
                                    <i class="bi bi-people"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold mb-1"><?= e(number_format($stats['seekers'])); ?></div>
                            <a href="<?= e(BASE_URL); ?>/admin/manage-seekers.php" class="small fw-semibold">
                                Manage seekers <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-6 col-xl-3">
                        <div class="card portal-card portal-card-hover p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Total Employers</span>
                                <span class="icon-box" style="width: 38px; height: 38px; font-size: 1.05rem;">
                                    <i class="bi bi-building"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold mb-1"><?= e(number_format($stats['employers'])); ?></div>
                            <a href="<?= e(BASE_URL); ?>/admin/manage-employers.php" class="small fw-semibold">
                                Manage employers <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-6 col-xl-3">
                        <div class="card portal-card portal-card-hover p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Total Jobs</span>
                                <span class="icon-box" style="width: 38px; height: 38px; font-size: 1.05rem;">
                                    <i class="bi bi-briefcase"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold mb-1"><?= e(number_format($stats['jobs'])); ?></div>
                            <?php if ($stats['pending_jobs'] > 0): ?>
                                <span class="small text-warning-emphasis fw-medium">
                                    <?= e(number_format($stats['pending_jobs'])); ?> pending approval
                                </span>
                            <?php else: ?>
                                <span class="small text-secondary">All job listings</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="col-6 col-xl-3">
                        <div class="card portal-card portal-card-hover p-4 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-secondary small fw-semibold">Applications</span>
                                <span class="icon-box" style="width: 38px; height: 38px; font-size: 1.05rem;">
                                    <i class="bi bi-file-earmark-check"></i>
                                </span>
                            </div>
                            <div class="h2 fw-bold mb-1"><?= e(number_format($stats['applications'])); ?></div>
                            <span class="small text-secondary">Total submissions</span>
                        </div>
                    </div>
                </div>

                <!-- Applications Per Month Chart -->
                <div class="card portal-card p-4">
                    <div
                        class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                        <div>
                            <h2 class="h5 fw-bold mb-0">Applications Per Month</h2>
                            <p class="small text-secondary mb-0">Last 12 months application activity across the portal
                            </p>
                        </div>
                        <span class="badge badge-soft-primary">
                            <?= e(number_format(array_sum($monthlyCounts))); ?> in last 12 months
                        </span>
                    </div>

                    <div style="position: relative; height: 320px;">
                        <canvas id="applicationsPerMonthChart" aria-label="Applications per month chart"
                            role="img"></canvas>
                    </div>
                </div>
            </section>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const canvas = document.getElementById('applicationsPerMonthChart');
        if (!canvas || typeof Chart === 'undefined') return;

        const labels = <?= json_encode($monthlyLabels, JSON_UNESCAPED_UNICODE); ?>;
        const dataValues = <?= json_encode($monthlyCounts); ?>;

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Applications',
                    data: dataValues,
                    backgroundColor: 'rgba(37, 99, 235, 0.85)',
                    borderColor: '#1D4ED8',
                    borderWidth: 1,
                    borderRadius: 6,
                    maxBarThickness: 42
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                const val = ctx.parsed.y ?? 0;
                                return val + (val === 1 ? ' application' : ' applications');
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0,
                            stepSize: 1
                        },
                        grid: {
                            color: 'rgba(148, 163, 184, 0.2)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>