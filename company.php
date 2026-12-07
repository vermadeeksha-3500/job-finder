<?php
/**
 * Company Profile & Open Jobs Page (company.php?id=)
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$companyId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$company = null;
$openJobs = [];

if ($companyId > 0) {
    try {
        $stmt = $pdo->prepare(
            'SELECT co.*, loc.city, loc.state, loc.country
             FROM companies co
             LEFT JOIN locations loc ON loc.id = co.location_id
             WHERE co.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $companyId]);
        $company = $stmt->fetch() ?: null;

        if ($company !== null) {
            $stmtJobs = $pdo->prepare(
                "SELECT j.id, j.title, j.job_type, j.experience, j.salary_min, j.salary_max,
                        j.openings, j.is_featured, j.created_at,
                        co.id AS company_id, co.name AS company_name, co.logo AS company_logo,
                        cat.id AS category_id, cat.name AS category_name,
                        loc.city, loc.state
                 FROM jobs j
                 INNER JOIN companies co ON co.id = j.company_id
                 LEFT JOIN categories cat ON cat.id = j.category_id
                 LEFT JOIN locations loc ON loc.id = j.location_id
                 WHERE j.company_id = :company_id
                   AND j.status = 'open'
                   AND (j.last_date IS NULL OR j.last_date >= CURDATE())
                 ORDER BY j.is_featured DESC, j.created_at DESC"
            );
            $stmtJobs->execute([':company_id' => $companyId]);
            $openJobs = $stmtJobs->fetchAll();
        }
    } catch (PDOException $e) {
        error_log('Company profile query error: ' . $e->getMessage());
    }
}

if ($company === null) {
    http_response_code(404);
}

$pageTitle = $company !== null ? (string) $company['name'] : 'Company Not Found';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <?php if ($company === null): ?>
            <div class="card portal-card p-5 text-center my-4">
                <div class="text-primary fs-1 mb-3"><i class="bi bi-building"></i></div>
                <h1 class="h3 fw-bold mb-2">Company Not Found</h1>
                <p class="text-secondary mb-4">
                    The company profile you requested does not exist or has been removed.
                </p>
                <div class="d-flex justify-content-center gap-2">
                    <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-primary">Browse Jobs</a>
                    <a href="<?= e(BASE_URL); ?>/index.php" class="btn btn-outline-secondary">Back to Home</a>
                </div>
            </div>
        <?php else: ?>
            <?php
            $city = trim((string) ($company['city'] ?? ''));
            $state = trim((string) ($company['state'] ?? ''));
            $country = trim((string) ($company['country'] ?? ''));
            $locParts = array_filter([$city, $state, $country], static fn (string $v): bool => $v !== '');
            $locationText = implode(', ', $locParts);

            $website = trim((string) ($company['website'] ?? ''));
            $validWebsite = $website !== '' && preg_match('#^https?://#i', $website) ? $website : '';
            $openCount = count($openJobs);
            ?>

            <!-- Breadcrumb -->
            <nav aria-label="breadcrumb" class="mb-3">
                <ol class="breadcrumb small mb-0">
                    <li class="breadcrumb-item"><a href="<?= e(BASE_URL); ?>/index.php">Home</a></li>
                    <li class="breadcrumb-item"><a href="<?= e(BASE_URL); ?>/jobs.php">Jobs</a></li>
                    <li class="breadcrumb-item active" aria-current="page"><?= e((string) $company['name']); ?></li>
                </ol>
            </nav>

            <!-- Company Header & Details Card -->
            <div class="card portal-card p-4 p-md-5 mb-4">
                <div class="row align-items-center g-4">
                    <div class="col-lg-8">
                        <div class="d-flex align-items-start gap-3">
                            <?= render_company_logo((string) $company['name'], isset($company['logo']) ? (string) $company['logo'] : null); ?>
                            <div>
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span class="badge badge-soft-primary">
                                        <?= e(number_format($openCount)); ?> <?= $openCount === 1 ? 'Open Job' : 'Open Jobs'; ?>
                                    </span>
                                    <?php if (!empty($company['industry'])): ?>
                                        <span class="badge bg-light text-secondary border rounded-pill fw-normal">
                                            <?= e((string) $company['industry']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <h1 class="h2 fw-bold mb-2"><?= e((string) $company['name']); ?></h1>
                                <div class="d-flex flex-wrap gap-3 small text-secondary">
                                    <?php if ($locationText !== ''): ?>
                                        <span><i class="bi bi-geo-alt text-primary me-1"></i><?= e($locationText); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($company['size'])): ?>
                                        <span><i class="bi bi-people text-primary me-1"></i><?= e((string) $company['size']); ?> employees</span>
                                    <?php endif; ?>
                                    <?php if ($validWebsite !== ''): ?>
                                        <span>
                                            <i class="bi bi-globe text-primary me-1"></i>
                                            <a href="<?= e($validWebsite); ?>" target="_blank" rel="noopener noreferrer">
                                                <?= e((string) (parse_url($validWebsite, PHP_URL_HOST) ?: $validWebsite)); ?>
                                            </a>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4 text-lg-end">
                        <a href="<?= e(BASE_URL); ?>/jobs.php?company=<?= (int) $company['id']; ?>" class="btn btn-outline-primary">
                            <i class="bi bi-funnel me-1"></i> Filter in Job Search
                        </a>
                    </div>
                </div>

                <?php if (!empty($company['about'])): ?>
                    <hr class="my-4 border-secondary-subtle">
                    <h2 class="h5 fw-bold mb-2">About <?= e((string) $company['name']); ?></h2>
                    <p class="text-secondary mb-0" style="white-space: pre-line;"><?= e((string) $company['about']); ?></p>
                <?php endif; ?>
            </div>

            <!-- Open Jobs at This Company -->
            <section>
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                    <h2 class="h4 fw-bold mb-0">
                        Open Positions at <?= e((string) $company['name']); ?>
                    </h2>
                    <span class="small text-secondary">
                        <?= e(number_format($openCount)); ?> active <?= $openCount === 1 ? 'opening' : 'openings'; ?>
                    </span>
                </div>

                <?php if ($openJobs === []): ?>
                    <div class="card portal-card p-5 text-center">
                        <div class="text-primary fs-1 mb-2"><i class="bi bi-briefcase"></i></div>
                        <h3 class="h5 fw-semibold mb-2">No Open Positions Right Now</h3>
                        <p class="text-secondary small mb-3">
                            <?= e((string) $company['name']); ?> does not have any active job listings at the moment.
                        </p>
                        <div>
                            <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-soft-primary btn-sm">
                                Browse Other Jobs
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="row g-4">
                        <?php foreach ($openJobs as $job): ?>
                            <?= render_job_card($job, 'col-md-6 col-lg-4'); ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
