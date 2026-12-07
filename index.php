<?php
/**
 * Dynamic Home Page
 * Database se live categories, featured jobs, latest jobs, companies aur portal stats fetch karta hai.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

// -----------------------------------------------------------------------------
// Database Queries (Sabhi Sections Live Data Fetch Karte Hain)
// -----------------------------------------------------------------------------

$siteSettings = [];
try {
    $stmtSettings = $pdo->query('SELECT setting_key, setting_value FROM settings');
    foreach ($stmtSettings->fetchAll() as $row) {
        $siteSettings[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
    }
} catch (PDOException $e) {
    error_log('Homepage settings query error: ' . $e->getMessage());
}

$portalName = trim($siteSettings['site_name'] ?? '') !== '' ? $siteSettings['site_name'] : SITE_NAME;
$portalTagline = trim($siteSettings['site_tagline'] ?? '') !== ''
    ? $siteSettings['site_tagline']
    : 'Find Your Next Career Opportunity';

// Live platform stats
$stats = [
    'open_jobs' => 0,
    'companies' => 0,
    'active_seekers' => 0,
];
try {
    $stats['open_jobs'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM jobs
         WHERE status = 'open' AND (last_date IS NULL OR last_date >= CURDATE())"
    )->fetchColumn();

    $stats['companies'] = (int) $pdo->query('SELECT COUNT(*) FROM companies')->fetchColumn();

    $stats['active_seekers'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM users WHERE role = 'seeker' AND status = 'active'"
    )->fetchColumn();
} catch (PDOException $e) {
    error_log('Homepage stats query error: ' . $e->getMessage());
}

// Hero search dropdowns: active locations aur categories
$locations = [];
$allCategories = [];
try {
    $locations = $pdo->query(
        'SELECT id, city, state FROM locations WHERE status = 1 ORDER BY city ASC'
    )->fetchAll();

    $allCategories = $pdo->query(
        'SELECT id, name FROM categories WHERE status = 1 ORDER BY name ASC'
    )->fetchAll();
} catch (PDOException $e) {
    error_log('Homepage dropdowns query error: ' . $e->getMessage());
}

// Top Categories with live open job counts
$topCategories = [];
try {
    $stmtTopCats = $pdo->query(
        "SELECT c.id, c.name, c.slug, c.icon, COUNT(j.id) AS job_count
         FROM categories c
         LEFT JOIN jobs j
             ON j.category_id = c.id
            AND j.status = 'open'
            AND (j.last_date IS NULL OR j.last_date >= CURDATE())
         WHERE c.status = 1
         GROUP BY c.id, c.name, c.slug, c.icon
         ORDER BY job_count DESC, c.name ASC
         LIMIT 8"
    );
    $topCategories = $stmtTopCats->fetchAll();
} catch (PDOException $e) {
    error_log('Homepage top categories query error: ' . $e->getMessage());
}

// Shared job fetcher for Featured Jobs & Latest Jobs
$fetchJobs = static function (PDO $pdo, bool $featuredOnly, int $limit): array {
    $whereFeatured = $featuredOnly ? 'AND j.is_featured = 1' : '';
    $sql = "SELECT j.id, j.title, j.job_type, j.experience, j.salary_min, j.salary_max,
                   j.openings, j.is_featured, j.created_at,
                   co.id AS company_id, co.name AS company_name, co.logo AS company_logo,
                   cat.id AS category_id, cat.name AS category_name,
                   loc.city, loc.state
            FROM jobs j
            INNER JOIN companies co ON co.id = j.company_id
            LEFT JOIN categories cat ON cat.id = j.category_id
            LEFT JOIN locations loc ON loc.id = j.location_id
            WHERE j.status = 'open'
              AND (j.last_date IS NULL OR j.last_date >= CURDATE())
              {$whereFeatured}
            ORDER BY j.created_at DESC
            LIMIT :limit";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
};

$featuredJobs = [];
$latestJobs = [];
try {
    $featuredJobs = $fetchJobs($pdo, true, 6);
    $latestJobs = $fetchJobs($pdo, false, 6);
} catch (PDOException $e) {
    error_log('Homepage jobs query error: ' . $e->getMessage());
}

// Top Hiring Companies (live open jobs count ke saath)
$topCompanies = [];
try {
    $stmtCompanies = $pdo->query(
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
         ORDER BY open_jobs_count DESC, co.name ASC
         LIMIT 6"
    );
    $topCompanies = $stmtCompanies->fetchAll();
} catch (PDOException $e) {
    error_log('Homepage companies query error: ' . $e->getMessage());
}

$isEmployer = is_logged_in() && strtolower((string) ($_SESSION['role'] ?? '')) === 'employer';
$employerCtaUrl = $isEmployer ? BASE_URL . '/employer/post-job.php' : BASE_URL . '/register.php?role=employer';

$pageTitle = 'Home';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="flex-grow-1">
    <!-- Flash Notifications -->
    <?php $flashHtml = render_flash(); ?>
    <?php if ($flashHtml !== ''): ?>
        <div class="container pt-3">
            <?= $flashHtml; ?>
        </div>
    <?php endif; ?>

    <!-- 1. Hero Section with Live Search -->
    <section class="hero-section py-5 py-lg-6">
        <div class="container py-lg-4">
            <div class="row justify-content-center text-center">
                <div class="col-lg-9">
                    <span class="badge badge-soft-primary mb-3">
                        <i class="bi bi-stars me-1"></i><?= e(number_format($stats['open_jobs'])); ?> Live Openings
                        Available
                    </span>
                    <h1 class="display-5 fw-bold mb-3">
                        <?= e($portalTagline); ?>
                    </h1>
                    <p class="lead text-secondary mb-4 mx-auto" style="max-width: 680px;">
                        Explore verified roles across <?= e(number_format($stats['companies'])); ?> hiring companies on
                        <?= e($portalName); ?>.
                    </p>
                </div>
            </div>

            <!-- Search Form (Keyword, Location Dropdown, Category Dropdown) -->
            <div class="row justify-content-center mt-2">
                <div class="col-xl-10">
                    <form method="GET" action="<?= e(BASE_URL); ?>/jobs.php" class="hero-search-card p-3 p-md-4">
                        <div class="row g-2 g-md-3 align-items-center">
                            <div class="col-lg-4 col-md-12">
                                <label for="heroKeyword" class="visually-hidden">Job title or keyword</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-0 text-primary">
                                        <i class="bi bi-search"></i>
                                    </span>
                                    <input type="text" class="form-control" id="heroKeyword" name="q"
                                        placeholder="Job title, skill, or keyword...">
                                </div>
                            </div>

                            <div class="col-lg-3 col-md-6">
                                <label for="heroLocation" class="visually-hidden">Location</label>
                                <select class="form-select" id="heroLocation" name="location">
                                    <option value="">All Locations</option>
                                    <?php foreach ($locations as $loc): ?>
                                        <?php
                                        $city = (string) $loc['city'];
                                        $state = (string) $loc['state'];
                                        $locDisplay = strcasecmp($city, 'Remote') === 0 ? $city : $city . ', ' . $state;
                                        ?>
                                        <option value="<?= (int) $loc['id']; ?>"><?= e($locDisplay); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-lg-3 col-md-6">
                                <label for="heroCategory" class="visually-hidden">Category</label>
                                <select class="form-select" id="heroCategory" name="category">
                                    <option value="">All Categories</option>
                                    <?php foreach ($allCategories as $cat): ?>
                                        <option value="<?= (int) $cat['id']; ?>"><?= e((string) $cat['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-lg-2 col-md-12 d-grid">
                                <button type="submit" class="btn btn-primary py-2 fw-semibold">
                                    Find Jobs
                                </button>
                            </div>
                        </div>
                    </form>

                    <!-- Live Hero Counters -->
                    <div class="d-flex flex-wrap justify-content-center gap-4 mt-4 small text-secondary">
                        <span>
                            <i class="bi bi-briefcase-fill text-primary me-1"></i>
                            <strong class="text-dark"><?= e(number_format($stats['open_jobs'])); ?></strong> Active Jobs
                        </span>
                        <span>
                            <i class="bi bi-building-fill text-primary me-1"></i>
                            <strong class="text-dark"><?= e(number_format($stats['companies'])); ?></strong> Registered
                            Companies
                        </span>
                        <span>
                            <i class="bi bi-grid-fill text-primary me-1"></i>
                            <strong class="text-dark"><?= e(number_format(count($allCategories))); ?></strong> Job
                            Categories
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- 2. Top Categories with Live Job Counts -->
    <section class="py-5">
        <div class="container">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-2 mb-4">
                <div>
                    <h2 class="h3 fw-bold mb-1">Top Job Categories</h2>
                    <p class="text-secondary mb-0">Explore opportunities by domain with live opening counts.</p>
                </div>
                <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-soft-primary btn-sm">
                    Browse All Jobs <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>

            <?php if ($topCategories === []): ?>
                <div class="card portal-card p-4 text-center text-secondary">
                    No active job categories found in the database yet.
                </div>
            <?php else: ?>
                <div class="row g-3 g-md-4">
                    <?php foreach ($topCategories as $cat): ?>
                        <?php
                        $catId = (int) $cat['id'];
                        $catCount = (int) $cat['job_count'];
                        $iconClass = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($cat['icon'] ?? 'bi-briefcase')) ?: 'bi-briefcase';
                        ?>
                        <div class="col-6 col-md-4 col-lg-3">
                            <a href="<?= e(BASE_URL); ?>/jobs.php?category=<?= $catId; ?>"
                                class="card portal-card portal-card-hover p-3 p-md-4 h-100 text-decoration-none">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="icon-box">
                                        <i class="bi <?= e($iconClass); ?>"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <h3 class="h6 fw-semibold text-dark mb-1 text-truncate">
                                            <?= e((string) $cat['name']); ?>
                                        </h3>
                                        <span class="small text-secondary">
                                            <?= e(number_format($catCount)); ?>
                                            <?= $catCount === 1 ? 'Open Job' : 'Open Jobs'; ?>
                                        </span>
                                    </div>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- 3. Featured Jobs -->
    <section class="py-5 bg-light bg-opacity-50 border-top border-bottom">
        <div class="container">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-2 mb-4">
                <div>
                    <span class="badge badge-soft-primary mb-2">Spotlight</span>
                    <h2 class="h3 fw-bold mb-1">Featured Jobs</h2>
                    <p class="text-secondary mb-0">Highlighted positions from top employers hiring now.</p>
                </div>
                <a href="<?= e(BASE_URL); ?>/jobs.php?featured=1" class="btn btn-outline-primary btn-sm">
                    View All Featured
                </a>
            </div>

            <?php if ($featuredJobs === []): ?>
                <div class="card portal-card p-4 text-center text-secondary">
                    No featured jobs are currently active.
                </div>
            <?php else: ?>
                <div class="row g-4">
                    <?php foreach ($featuredJobs as $job): ?>
                        <?= render_job_card($job); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- 4. Latest Jobs -->
    <section class="py-5">
        <div class="container">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-2 mb-4">
                <div>
                    <h2 class="h3 fw-bold mb-1">Latest Job Openings</h2>
                    <p class="text-secondary mb-0">Freshly posted roles ordered by most recent.</p>
                </div>
                <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-outline-primary btn-sm">
                    Explore All <?= e(number_format($stats['open_jobs'])); ?> Jobs
                </a>
            </div>

            <?php if ($latestJobs === []): ?>
                <div class="card portal-card p-4 text-center text-secondary">
                    No open jobs found at the moment.
                </div>
            <?php else: ?>
                <div class="row g-4">
                    <?php foreach ($latestJobs as $job): ?>
                        <?= render_job_card($job); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- 5. Top Hiring Companies -->
    <section class="py-5 bg-light bg-opacity-50 border-top border-bottom">
        <div class="container">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-2 mb-4">
                <div>
                    <h2 class="h3 fw-bold mb-1">Top Hiring Companies</h2>
                    <p class="text-secondary mb-0">Verified organizations actively recruiting talent.</p>
                </div>
                <a href="<?= e(BASE_URL); ?>/companies.php" class="btn btn-soft-primary btn-sm">
                    All Companies <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>

            <?php if ($topCompanies === []): ?>
                <div class="card portal-card p-4 text-center text-secondary">
                    No companies registered yet.
                </div>
            <?php else: ?>
                <div class="row g-4">
                    <?php foreach ($topCompanies as $company): ?>
                        <?php
                        $companyId = (int) $company['id'];
                        $companyName = (string) $company['name'];
                        $companyLogo = isset($company['logo']) ? (string) $company['logo'] : null;
                        $openCount = (int) $company['open_jobs_count'];
                        $industry = trim((string) ($company['industry'] ?? ''));
                        $city = trim((string) ($company['city'] ?? ''));
                        $state = trim((string) ($company['state'] ?? ''));
                        $locText = $city !== '' ? ($state !== '' && strcasecmp($city, 'Remote') !== 0 ? $city . ', ' . $state : $city) : '';
                        ?>
                        <div class="col-md-6 col-lg-4">
                            <div class="card portal-card portal-card-hover p-4 h-100 d-flex flex-column">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    <?= render_company_logo($companyName, $companyLogo); ?>
                                    <div class="min-w-0">
                                        <h3 class="h6 fw-semibold mb-1 text-truncate">
                                            <a href="<?= e(BASE_URL); ?>/company.php?id=<?= $companyId; ?>" class="text-dark">
                                                <?= e($companyName); ?>
                                            </a>
                                        </h3>
                                        <?php if ($industry !== ''): ?>
                                            <p class="small text-secondary mb-0 text-truncate"><?= e($industry); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap gap-3 small text-secondary mb-3">
                                    <?php if ($locText !== ''): ?>
                                        <span><i class="bi bi-geo-alt text-primary me-1"></i><?= e($locText); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($company['size'])): ?>
                                        <span><i class="bi bi-people text-primary me-1"></i><?= e((string) $company['size']); ?>
                                            employees</span>
                                    <?php endif; ?>
                                </div>

                                <div
                                    class="mt-auto pt-3 border-top border-secondary-subtle d-flex align-items-center justify-content-between">
                                    <span class="badge badge-soft-primary">
                                        <?= e(number_format($openCount)); ?>
                                        <?= $openCount === 1 ? 'Open Position' : 'Open Positions'; ?>
                                    </span>
                                    <a href="<?= e(BASE_URL); ?>/jobs.php?company=<?= $companyId; ?>" class="small fw-semibold">
                                        View Jobs <i class="bi bi-arrow-right ms-1"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- 6. How It Works (3 Steps) -->
    <section class="py-5">
        <div class="container">
            <div class="text-center mb-5">
                <span class="badge badge-soft-primary mb-2">Simple Process</span>
                <h2 class="h3 fw-bold mb-1">How <?= e($portalName); ?> Works</h2>
                <p class="text-secondary mb-0">Go from profile setup to your next offer in three straightforward steps.
                </p>
            </div>

            <div class="row g-4">
                <div class="col-md-4">
                    <div class="card portal-card p-4 h-100 text-center">
                        <div class="step-number mx-auto mb-3">1</div>
                        <h3 class="h5 fw-semibold mb-2">Create Your Profile</h3>
                        <p class="text-secondary small mb-0">
                            Register as a Job Seeker, add your skills and experience, and upload your latest resume.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card portal-card p-4 h-100 text-center">
                        <div class="step-number mx-auto mb-3">2</div>
                        <h3 class="h5 fw-semibold mb-2">Discover Matching Roles</h3>
                        <p class="text-secondary small mb-0">
                            Filter across <?= e(number_format($stats['open_jobs'])); ?> live openings by keyword,
                            location, and category.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card portal-card p-4 h-100 text-center">
                        <div class="step-number mx-auto mb-3">3</div>
                        <h3 class="h5 fw-semibold mb-2">Apply &amp; Track Progress</h3>
                        <p class="text-secondary small mb-0">
                            Submit applications to <?= e(number_format($stats['companies'])); ?>+ employers and follow
                            shortlist updates in real time.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- 7. Call-to-Action for Employers -->
    <section class="pb-5 pt-2">
        <div class="container">
            <div class="cta-employer-banner p-4 p-md-5 shadow">
                <div class="row align-items-center g-4">
                    <div class="col-lg-8">
                        <span class="badge bg-white bg-opacity-25 text-white rounded-pill px-3 py-2 mb-3">
                            For Employers &amp; Recruiters
                        </span>
                        <h2 class="h2 fw-bold text-white mb-2">Hiring Great Talent for Your Team?</h2>
                        <p class="mb-0 text-white text-opacity-75">
                            Publish your openings on <?= e($portalName); ?> and reach
                            <?= e(number_format($stats['active_seekers'])); ?> active candidates ready for their next
                            role.
                        </p>
                    </div>
                    <div class="col-lg-4 text-lg-end d-flex flex-wrap gap-2 justify-content-lg-end">
                        <a href="<?= e($employerCtaUrl); ?>" class="btn btn-light text-primary fw-semibold px-4 py-2">
                            <i class="bi bi-plus-circle me-1"></i> Post a Job
                        </a>
                        <?php if (!$isEmployer): ?>
                            <a href="<?= e(BASE_URL); ?>/login.php" class="btn btn-outline-light fw-semibold px-4 py-2">
                                Employer Login
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>