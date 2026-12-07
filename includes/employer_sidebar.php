<?php
/**
 * Employer Sidebar Navigation Partial
 */

$employerNavItems = [
    [
        'route' => 'employer/dashboard.php',
        'label' => 'Dashboard',
        'icon'  => 'bi-speedometer2',
    ],
    [
        'route' => 'employer/post-job.php',
        'label' => 'Post a Job',
        'icon'  => 'bi-plus-circle',
    ],
    [
        'route' => 'employer/manage-jobs.php',
        'label' => 'Manage Jobs',
        'icon'  => 'bi-card-list',
    ],
    [
        'route' => 'employer/applications.php',
        'label' => 'Applicants',
        'icon'  => 'bi-person-check',
    ],
    [
        'route' => 'employer/company-profile.php',
        'label' => 'Company Profile',
        'icon'  => 'bi-building',
    ],
];

$currentReqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
?>
<aside class="col-lg-3">
    <div class="card portal-card p-3 mb-4">
        <div class="px-2 pt-1 pb-3 border-bottom border-secondary-subtle mb-2">
            <div class="fw-bold text-dark text-truncate">
                <?= e((string) ($company['name'] ?? $_SESSION['user_name'] ?? 'Employer')); ?>
            </div>
            <div class="small text-secondary text-truncate">
                <?= e((string) ($_SESSION['user_email'] ?? '')); ?>
            </div>
        </div>

        <nav class="nav flex-column gap-1" aria-label="Employer navigation">
            <?php foreach ($employerNavItems as $item): ?>
                <?php
                $targetUrl = rtrim(BASE_URL, '/') . '/' . $item['route'];
                $isActive = ($currentReqPath === $targetUrl);
                ?>
                <a class="nav-link rounded-3 px-3 py-2 d-flex align-items-center gap-2 <?= $isActive ? 'bg-primary text-white fw-semibold' : 'text-secondary'; ?>"
                   href="<?= e($targetUrl); ?>">
                    <i class="bi <?= e($item['icon']); ?>"></i>
                    <span><?= e($item['label']); ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
</aside>
