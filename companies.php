<?php
/**
 * Company Directory
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$companies = [];
$loadFailed = false;

try {
    $stmt = $pdo->query(
        "SELECT co.id, co.name, co.logo, co.industry, co.size,
                loc.city, loc.state,
                COUNT(j.id) AS open_jobs_count
         FROM companies co
         LEFT JOIN locations loc ON loc.id = co.location_id
         LEFT JOIN jobs j
             ON j.company_id = co.id
            AND j.status = 'open'
            AND (j.last_date IS NULL OR j.last_date >= CURDATE())
         GROUP BY co.id, co.name, co.logo, co.industry, co.size, loc.city, loc.state
         ORDER BY open_jobs_count DESC, co.name ASC"
    );
    $companies = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Company directory query error: ' . $e->getMessage());
    $loadFailed = true;
}

$pageTitle = 'Companies';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="mb-4">
            <span class="badge badge-soft-primary mb-2">Explore Employers</span>
            <h1 class="h2 fw-bold mb-1">Companies</h1>
            <p class="text-secondary mb-0">Discover organizations hiring on <?= e(SITE_NAME); ?>.</p>
        </div>

        <?php if ($loadFailed): ?>
            <div class="alert alert-danger" role="alert">
                Company listings could not be loaded. Please try again later.
            </div>
        <?php elseif ($companies === []): ?>
            <div class="card portal-card p-4 text-center text-secondary">
                No companies are registered yet.
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($companies as $company): ?>
                    <?php
                    $companyId = (int) $company['id'];
                    $companyName = (string) $company['name'];
                    $city = trim((string) ($company['city'] ?? ''));
                    $state = trim((string) ($company['state'] ?? ''));
                    $location = $city !== ''
                        ? ($state !== '' && strcasecmp($city, 'Remote') !== 0 ? $city . ', ' . $state : $city)
                        : '';
                    $openJobsCount = (int) $company['open_jobs_count'];
                    ?>
                    <div class="col-md-6 col-lg-4">
                        <article class="card portal-card portal-card-hover p-4 h-100 d-flex flex-column">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <?= render_company_logo($companyName, isset($company['logo']) ? (string) $company['logo'] : null); ?>
                                <div class="min-w-0">
                                    <h2 class="h6 fw-semibold mb-1 text-truncate">
                                        <a href="<?= e(BASE_URL); ?>/company.php?id=<?= $companyId; ?>" class="text-dark">
                                            <?= e($companyName); ?>
                                        </a>
                                    </h2>
                                    <?php if (trim((string) ($company['industry'] ?? '')) !== ''): ?>
                                        <p class="small text-secondary mb-0 text-truncate"><?= e((string) $company['industry']); ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-3 small text-secondary mb-3">
                                <?php if ($location !== ''): ?>
                                    <span><i class="bi bi-geo-alt text-primary me-1"></i><?= e($location); ?></span>
                                <?php endif; ?>
                                <?php if (trim((string) ($company['size'] ?? '')) !== ''): ?>
                                    <span><i class="bi bi-people text-primary me-1"></i><?= e((string) $company['size']); ?> employees</span>
                                <?php endif; ?>
                            </div>

                            <div class="mt-auto pt-3 border-top border-secondary-subtle d-flex align-items-center justify-content-between">
                                <span class="badge badge-soft-primary">
                                    <?= e(number_format($openJobsCount)); ?>
                                    <?= $openJobsCount === 1 ? 'Open Position' : 'Open Positions'; ?>
                                </span>
                                <a href="<?= e(BASE_URL); ?>/jobs.php?company=<?= $companyId; ?>" class="small fw-semibold">
                                    View Jobs <i class="bi bi-arrow-right ms-1"></i>
                                </a>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
