<?php
/**
 * Browse & Search Jobs Page
 * GET-based search, multi-criteria filtering, sorting, pagination aur active filter preservation.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

// -----------------------------------------------------------------------------
// Read & Normalize GET Parameters
// -----------------------------------------------------------------------------
$keyword = (string) sanitize($_GET['q'] ?? '');
$locationId = filter_input(INPUT_GET, 'location', FILTER_VALIDATE_INT) ?: 0;
$categoryId = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT) ?: 0;
$companyId = filter_input(INPUT_GET, 'company', FILTER_VALIDATE_INT) ?: 0;
$featuredOnly = ((string) ($_GET['featured'] ?? '')) === '1';

$allowedJobTypes = [
    'full-time'  => 'Full Time',
    'part-time'  => 'Part Time',
    'contract'   => 'Contract',
    'internship' => 'Internship',
    'remote'     => 'Remote',
];
$jobType = strtolower((string) sanitize($_GET['job_type'] ?? ''));
if (!array_key_exists($jobType, $allowedJobTypes)) {
    $jobType = '';
}

$experience = (string) sanitize($_GET['experience'] ?? '');

$salaryRanges = [
    '0-500000'        => ['label' => 'Up to ₹5 LPA', 'min' => 0, 'max' => 500000],
    '500000-1000000'  => ['label' => '₹5 LPA – ₹10 LPA', 'min' => 500000, 'max' => 1000000],
    '1000000-1500000' => ['label' => '₹10 LPA – ₹15 LPA', 'min' => 1000000, 'max' => 1500000],
    '1500000+'        => ['label' => '₹15 LPA & Above', 'min' => 1500000, 'max' => null],
];
$salaryRange = (string) sanitize($_GET['salary'] ?? '');
if (!array_key_exists($salaryRange, $salaryRanges)) {
    $salaryRange = '';
}

$sortOptions = [
    'latest'      => 'Latest First',
    'salary_high' => 'Salary: High to Low',
];
$sort = strtolower((string) sanitize($_GET['sort'] ?? 'latest'));
if (!array_key_exists($sort, $sortOptions)) {
    $sort = 'latest';
}

$currentPage = max(1, (int) ($_GET['page'] ?? 1));

// -----------------------------------------------------------------------------
// Filter Dropdown Data (Database se Live Load)
// -----------------------------------------------------------------------------
$locations = [];
$categories = [];
$experienceOptions = [];
$selectedCompanyName = '';

$selectedLocationLabel = '';
$selectedCategoryLabel = '';
try {
    $locations = $pdo->query(
        'SELECT id, city, state FROM locations WHERE status = 1 ORDER BY city ASC'
    )->fetchAll();
    foreach ($locations as $locRow) {
        if ((int) $locRow['id'] === $locationId) {
            $c = (string) $locRow['city'];
            $s = (string) $locRow['state'];
            $selectedLocationLabel = strcasecmp($c, 'Remote') === 0 ? $c : $c . ', ' . $s;
            break;
        }
    }

    $categories = $pdo->query(
        'SELECT id, name FROM categories WHERE status = 1 ORDER BY name ASC'
    )->fetchAll();
    foreach ($categories as $catRow) {
        if ((int) $catRow['id'] === $categoryId) {
            $selectedCategoryLabel = (string) $catRow['name'];
            break;
        }
    }

    $experienceOptions = $pdo->query(
        "SELECT DISTINCT experience
         FROM jobs
         WHERE status = 'open'
           AND (last_date IS NULL OR last_date >= CURDATE())
           AND experience IS NOT NULL
           AND TRIM(experience) <> ''
         ORDER BY experience ASC"
    )->fetchAll(PDO::FETCH_COLUMN);

    if ($companyId > 0) {
        $stmtComp = $pdo->prepare('SELECT name FROM companies WHERE id = :id LIMIT 1');
        $stmtComp->execute([':id' => $companyId]);
        $compName = $stmtComp->fetchColumn();
        if ($compName !== false) {
            $selectedCompanyName = (string) $compName;
        } else {
            $companyId = 0;
        }
    }
} catch (PDOException $e) {
    error_log('Jobs filter options query error: ' . $e->getMessage());
}

// -----------------------------------------------------------------------------
// Build Dynamic WHERE Clause & Bindings (Strict Prepared Statements)
// -----------------------------------------------------------------------------
$conditions = [
    "j.status = 'open'",
    '(j.last_date IS NULL OR j.last_date >= CURDATE())',
];
$params = [];

if ($keyword !== '') {
    $escapedLike = '%' . addcslashes($keyword, '%_\\') . '%';
    $conditions[] = '(j.title LIKE :kw1 OR j.description LIKE :kw2 OR j.requirements LIKE :kw3 OR co.name LIKE :kw4 OR cat.name LIKE :kw5)';
    $params[':kw1'] = $escapedLike;
    $params[':kw2'] = $escapedLike;
    $params[':kw3'] = $escapedLike;
    $params[':kw4'] = $escapedLike;
    $params[':kw5'] = $escapedLike;
}

if ($locationId > 0) {
    $conditions[] = 'j.location_id = :location_id';
    $params[':location_id'] = $locationId;
}

if ($categoryId > 0) {
    $conditions[] = 'j.category_id = :category_id';
    $params[':category_id'] = $categoryId;
}

if ($companyId > 0) {
    $conditions[] = 'j.company_id = :company_id';
    $params[':company_id'] = $companyId;
}

if ($featuredOnly) {
    $conditions[] = 'j.is_featured = 1';
}

if ($jobType !== '') {
    $conditions[] = 'j.job_type = :job_type';
    $params[':job_type'] = $jobType;
}

if ($experience !== '') {
    $conditions[] = 'j.experience = :experience';
    $params[':experience'] = $experience;
}

if ($salaryRange !== '') {
    $range = $salaryRanges[$salaryRange];
    $conditions[] = '(j.salary_min IS NOT NULL OR j.salary_max IS NOT NULL)';
    $conditions[] = 'COALESCE(j.salary_max, j.salary_min) >= :sal_min';
    $params[':sal_min'] = (int) $range['min'];

    if ($range['max'] !== null) {
        $conditions[] = 'COALESCE(j.salary_min, j.salary_max) <= :sal_max';
        $params[':sal_max'] = (int) $range['max'];
    }
}

$whereSql = implode(' AND ', $conditions);

$orderSql = match ($sort) {
    'salary_high' => 'COALESCE(j.salary_max, j.salary_min, 0) DESC, j.created_at DESC, j.id DESC',
    default       => 'j.created_at DESC, j.id DESC',
};

// -----------------------------------------------------------------------------
// Count Total Matches, Compute Pagination & Fetch Jobs
// -----------------------------------------------------------------------------
$totalJobs = 0;
$jobs = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $countSql = "SELECT COUNT(*)
                 FROM jobs j
                 INNER JOIN companies co ON co.id = j.company_id
                 LEFT JOIN categories cat ON cat.id = j.category_id
                 LEFT JOIN locations loc ON loc.id = j.location_id
                 WHERE {$whereSql}";
    $stmtCount = $pdo->prepare($countSql);
    foreach ($params as $key => $value) {
        $stmtCount->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalJobs = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalJobs, $currentPage, ITEMS_PER_PAGE);

    if ($totalJobs > 0) {
        $dataSql = "SELECT j.id, j.title, j.job_type, j.experience, j.salary_min, j.salary_max,
                           j.openings, j.is_featured, j.created_at,
                           co.id AS company_id, co.name AS company_name, co.logo AS company_logo,
                           cat.id AS category_id, cat.name AS category_name,
                           loc.city, loc.state
                    FROM jobs j
                    INNER JOIN companies co ON co.id = j.company_id
                    LEFT JOIN categories cat ON cat.id = j.category_id
                    LEFT JOIN locations loc ON loc.id = j.location_id
                    WHERE {$whereSql}
                    ORDER BY {$orderSql}
                    LIMIT :limit OFFSET :offset";

        $stmtJobs = $pdo->prepare($dataSql);
        foreach ($params as $key => $value) {
            $stmtJobs->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmtJobs->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $stmtJobs->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmtJobs->execute();
        $jobs = $stmtJobs->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Jobs listing query error: ' . $e->getMessage());
}

// Active filter state check (Reset button aur chips ke liye)
$hasActiveFilters = (
    $keyword !== ''
    || $locationId > 0
    || $categoryId > 0
    || $companyId > 0
    || $featuredOnly
    || $jobType !== ''
    || $experience !== ''
    || $salaryRange !== ''
);

// Helper: ek specific query key remove karke clean URL banayein
$removeFilterUrl = static function (string $keyToRemove): string {
    $query = $_GET;
    unset($query[$keyToRemove], $query['page']);
    $qs = http_build_query($query);
    return BASE_URL . '/jobs.php' . ($qs !== '' ? '?' . $qs : '');
};

$pageTitle = 'Browse Jobs';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <!-- Page Heading & Top Keyword Search Bar -->
        <div class="card portal-card p-4 mb-4">
            <div class="row align-items-center g-3">
                <div class="col-lg-5">
                    <h1 class="h3 fw-bold mb-1">Browse Open Jobs</h1>
                    <p class="text-secondary small mb-0">
                        Search and filter verified opportunities tailored to your skills.
                    </p>
                </div>
                <div class="col-lg-7">
                    <form method="GET" action="<?= e(BASE_URL); ?>/jobs.php" class="row g-2">
                        <?php if ($locationId > 0): ?>
                            <input type="hidden" name="location" value="<?= $locationId; ?>">
                        <?php endif; ?>
                        <?php if ($categoryId > 0): ?>
                            <input type="hidden" name="category" value="<?= $categoryId; ?>">
                        <?php endif; ?>
                        <?php if ($companyId > 0): ?>
                            <input type="hidden" name="company" value="<?= $companyId; ?>">
                        <?php endif; ?>
                        <?php if ($featuredOnly): ?>
                            <input type="hidden" name="featured" value="1">
                        <?php endif; ?>
                        <?php if ($jobType !== ''): ?>
                            <input type="hidden" name="job_type" value="<?= e($jobType); ?>">
                        <?php endif; ?>
                        <?php if ($experience !== ''): ?>
                            <input type="hidden" name="experience" value="<?= e($experience); ?>">
                        <?php endif; ?>
                        <?php if ($salaryRange !== ''): ?>
                            <input type="hidden" name="salary" value="<?= e($salaryRange); ?>">
                        <?php endif; ?>
                        <?php if ($sort !== 'latest'): ?>
                            <input type="hidden" name="sort" value="<?= e($sort); ?>">
                        <?php endif; ?>

                        <div class="col-sm-9">
                            <label for="topKeyword" class="visually-hidden">Search keyword</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0 text-primary">
                                    <i class="bi bi-search"></i>
                                </span>
                                <input type="text"
                                       class="form-control border-start-0"
                                       id="topKeyword"
                                       name="q"
                                       value="<?= e($keyword); ?>"
                                       placeholder="Search job title, skill, or company...">
                            </div>
                        </div>
                        <div class="col-sm-3 d-grid">
                            <button type="submit" class="btn btn-primary fw-semibold">Search</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- Left Sidebar: Multi-Criteria Filters -->
            <aside class="col-lg-3">
                <div class="card portal-card p-4 sticky-lg-top" style="top: 88px; z-index: 10;">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 class="h6 fw-bold mb-0">
                            <i class="bi bi-funnel text-primary me-1"></i> Filter Jobs
                        </h2>
                        <?php if ($hasActiveFilters): ?>
                            <a href="<?= e(BASE_URL); ?>/jobs.php" class="small fw-semibold">Reset All</a>
                        <?php endif; ?>
                    </div>

                    <form method="GET" action="<?= e(BASE_URL); ?>/jobs.php" id="jobFiltersForm">
                        <?php if ($companyId > 0): ?>
                            <input type="hidden" name="company" value="<?= $companyId; ?>">
                        <?php endif; ?>
                        <?php if ($featuredOnly): ?>
                            <input type="hidden" name="featured" value="1">
                        <?php endif; ?>
                        <input type="hidden" name="sort" value="<?= e($sort); ?>">

                        <!-- Keyword -->
                        <div class="mb-3">
                            <label for="filterKeyword" class="form-label small fw-semibold">Keyword</label>
                            <input type="text"
                                   class="form-control form-control-sm"
                                   id="filterKeyword"
                                   name="q"
                                   value="<?= e($keyword); ?>"
                                   placeholder="Title, skill, company">
                        </div>

                        <!-- Location -->
                        <div class="mb-3">
                            <label for="filterLocation" class="form-label small fw-semibold">Location</label>
                            <select class="form-select form-select-sm" id="filterLocation" name="location">
                                <option value="">All Locations</option>
                                <?php foreach ($locations as $loc): ?>
                                    <?php
                                    $locIdVal = (int) $loc['id'];
                                    $city = (string) $loc['city'];
                                    $state = (string) $loc['state'];
                                    $locLabel = strcasecmp($city, 'Remote') === 0 ? $city : $city . ', ' . $state;
                                    ?>
                                    <option value="<?= $locIdVal; ?>" <?= $locationId === $locIdVal ? 'selected' : ''; ?>>
                                        <?= e($locLabel); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Category -->
                        <div class="mb-3">
                            <label for="filterCategory" class="form-label small fw-semibold">Category</label>
                            <select class="form-select form-select-sm" id="filterCategory" name="category">
                                <option value="">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <?php $catIdVal = (int) $cat['id']; ?>
                                    <option value="<?= $catIdVal; ?>" <?= $categoryId === $catIdVal ? 'selected' : ''; ?>>
                                        <?= e((string) $cat['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Job Type -->
                        <div class="mb-3">
                            <label for="filterJobType" class="form-label small fw-semibold">Job Type</label>
                            <select class="form-select form-select-sm" id="filterJobType" name="job_type">
                                <option value="">All Job Types</option>
                                <?php foreach ($allowedJobTypes as $typeKey => $typeLabel): ?>
                                    <option value="<?= e($typeKey); ?>" <?= $jobType === $typeKey ? 'selected' : ''; ?>>
                                        <?= e($typeLabel); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Experience -->
                        <div class="mb-3">
                            <label for="filterExperience" class="form-label small fw-semibold">Experience</label>
                            <select class="form-select form-select-sm" id="filterExperience" name="experience">
                                <option value="">Any Experience</option>
                                <?php foreach ($experienceOptions as $expVal): ?>
                                    <?php $expStr = (string) $expVal; ?>
                                    <option value="<?= e($expStr); ?>" <?= $experience === $expStr ? 'selected' : ''; ?>>
                                        <?= e($expStr); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Salary Range -->
                        <div class="mb-4">
                            <label for="filterSalary" class="form-label small fw-semibold">Salary Range</label>
                            <select class="form-select form-select-sm" id="filterSalary" name="salary">
                                <option value="">Any Salary</option>
                                <?php foreach ($salaryRanges as $rangeKey => $rangeMeta): ?>
                                    <option value="<?= e($rangeKey); ?>" <?= $salaryRange === $rangeKey ? 'selected' : ''; ?>>
                                        <?= e($rangeMeta['label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary btn-sm py-2 fw-semibold">
                                Apply Filters
                            </button>
                            <?php if ($hasActiveFilters): ?>
                                <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-outline-secondary btn-sm py-2">
                                    Clear Filters
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </aside>

            <!-- Right Main Column: Results Header, Active Chips, Job Cards & Pagination -->
            <section class="col-lg-9">
                <!-- Results Count & Sort Bar -->
                <div class="card portal-card p-3 px-md-4 mb-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
                        <div class="small text-secondary">
                            <?php if ($totalJobs > 0): ?>
                                Showing <strong class="text-dark"><?= $pagination['start_item']; ?>–<?= $pagination['end_item']; ?></strong>
                                of <strong class="text-dark"><?= e(number_format($totalJobs)); ?></strong>
                                <?= $totalJobs === 1 ? 'job' : 'jobs'; ?> found
                            <?php else: ?>
                                <strong class="text-dark">0</strong> jobs found
                            <?php endif; ?>
                        </div>

                        <form method="GET" action="<?= e(BASE_URL); ?>/jobs.php" class="d-flex align-items-center gap-2" id="sortForm">
                            <?php if ($keyword !== ''): ?>
                                <input type="hidden" name="q" value="<?= e($keyword); ?>">
                            <?php endif; ?>
                            <?php if ($locationId > 0): ?>
                                <input type="hidden" name="location" value="<?= $locationId; ?>">
                            <?php endif; ?>
                            <?php if ($categoryId > 0): ?>
                                <input type="hidden" name="category" value="<?= $categoryId; ?>">
                            <?php endif; ?>
                            <?php if ($companyId > 0): ?>
                                <input type="hidden" name="company" value="<?= $companyId; ?>">
                            <?php endif; ?>
                            <?php if ($featuredOnly): ?>
                                <input type="hidden" name="featured" value="1">
                            <?php endif; ?>
                            <?php if ($jobType !== ''): ?>
                                <input type="hidden" name="job_type" value="<?= e($jobType); ?>">
                            <?php endif; ?>
                            <?php if ($experience !== ''): ?>
                                <input type="hidden" name="experience" value="<?= e($experience); ?>">
                            <?php endif; ?>
                            <?php if ($salaryRange !== ''): ?>
                                <input type="hidden" name="salary" value="<?= e($salaryRange); ?>">
                            <?php endif; ?>

                            <label for="sortSelect" class="small text-secondary text-nowrap mb-0">Sort by:</label>
                            <select class="form-select form-select-sm" id="sortSelect" name="sort" style="min-width: 185px;">
                                <?php foreach ($sortOptions as $sortKey => $sortLabel): ?>
                                    <option value="<?= e($sortKey); ?>" <?= $sort === $sortKey ? 'selected' : ''; ?>>
                                        <?= e($sortLabel); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <noscript>
                                <button type="submit" class="btn btn-sm btn-outline-primary">Go</button>
                            </noscript>
                        </form>
                    </div>

                    <?php if ($hasActiveFilters): ?>
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-3 pt-3 border-top border-secondary-subtle small">
                            <span class="text-secondary me-1">Active:</span>

                            <?php if ($keyword !== ''): ?>
                                <a href="<?= e($removeFilterUrl('q')); ?>" class="badge badge-soft-primary text-decoration-none">
                                    Keyword: <?= e($keyword); ?> <i class="bi bi-x ms-1"></i>
                                </a>
                            <?php endif; ?>

                            <?php if ($selectedLocationLabel !== ''): ?>
                                <a href="<?= e($removeFilterUrl('location')); ?>" class="badge badge-soft-primary text-decoration-none">
                                    Location: <?= e($selectedLocationLabel); ?> <i class="bi bi-x ms-1"></i>
                                </a>
                            <?php endif; ?>

                            <?php if ($selectedCategoryLabel !== ''): ?>
                                <a href="<?= e($removeFilterUrl('category')); ?>" class="badge badge-soft-primary text-decoration-none">
                                    Category: <?= e($selectedCategoryLabel); ?> <i class="bi bi-x ms-1"></i>
                                </a>
                            <?php endif; ?>

                            <?php if ($selectedCompanyName !== ''): ?>
                                <a href="<?= e($removeFilterUrl('company')); ?>" class="badge badge-soft-primary text-decoration-none">
                                    Company: <?= e($selectedCompanyName); ?> <i class="bi bi-x ms-1"></i>
                                </a>
                            <?php endif; ?>

                            <?php if ($featuredOnly): ?>
                                <a href="<?= e($removeFilterUrl('featured')); ?>" class="badge badge-soft-primary text-decoration-none">
                                    Featured Only <i class="bi bi-x ms-1"></i>
                                </a>
                            <?php endif; ?>

                            <?php if ($jobType !== ''): ?>
                                <a href="<?= e($removeFilterUrl('job_type')); ?>" class="badge badge-soft-primary text-decoration-none">
                                    <?= e($allowedJobTypes[$jobType]); ?> <i class="bi bi-x ms-1"></i>
                                </a>
                            <?php endif; ?>

                            <?php if ($experience !== ''): ?>
                                <a href="<?= e($removeFilterUrl('experience')); ?>" class="badge badge-soft-primary text-decoration-none">
                                    Exp: <?= e($experience); ?> <i class="bi bi-x ms-1"></i>
                                </a>
                            <?php endif; ?>

                            <?php if ($salaryRange !== ''): ?>
                                <a href="<?= e($removeFilterUrl('salary')); ?>" class="badge badge-soft-primary text-decoration-none">
                                    <?= e($salaryRanges[$salaryRange]['label']); ?> <i class="bi bi-x ms-1"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Job Results Grid or Empty State -->
                <?php if ($jobs === []): ?>
                    <div class="card portal-card p-5 text-center">
                        <div class="text-primary fs-1 mb-3">
                            <i class="bi bi-search"></i>
                        </div>
                        <h2 class="h4 fw-semibold mb-2">No jobs found</h2>
                        <p class="text-secondary mb-4 mx-auto" style="max-width: 460px;">
                            We could not find any open positions matching your current filters. Try broadening your search or clearing active filters.
                        </p>
                        <div>
                            <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-primary">
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Reset All Filters
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="row g-4">
                        <?php foreach ($jobs as $job): ?>
                            <?= render_job_card($job, 'col-md-6'); ?>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($pagination['html'] !== ''): ?>
                        <div class="mt-4 pt-2">
                            <?= $pagination['html']; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const sortSelect = document.getElementById('sortSelect');
    const sortForm = document.getElementById('sortForm');
    if (sortSelect && sortForm) {
        sortSelect.addEventListener('change', function () {
            sortForm.submit();
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
