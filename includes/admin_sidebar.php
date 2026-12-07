<?php
/**
 * Admin Sidebar Navigation Partial
 */

$adminNavItems = [
    [
        'route' => 'admin/dashboard.php',
        'label' => 'Dashboard',
        'icon'  => 'bi-speedometer2',
    ],
    [
        'route' => 'admin/manage-seekers.php',
        'label' => 'Manage Seekers',
        'icon'  => 'bi-people',
    ],
    [
        'route' => 'admin/manage-employers.php',
        'label' => 'Manage Employers',
        'icon'  => 'bi-building',
    ],
    [
        'route' => 'admin/manage-jobs.php',
        'label' => 'Manage Jobs',
        'icon'  => 'bi-briefcase',
    ],
    [
        'route' => 'admin/applications.php',
        'label' => 'Applications',
        'icon'  => 'bi-file-earmark-text',
    ],
    [
        'route' => 'admin/categories.php',
        'label' => 'Categories',
        'icon'  => 'bi-tags',
    ],
    [
        'route' => 'admin/locations.php',
        'label' => 'Locations',
        'icon'  => 'bi-geo-alt',
    ],
    [
        'route' => 'admin/skills.php',
        'label' => 'Skills',
        'icon'  => 'bi-lightning-charge',
    ],
    [
        'route' => 'admin/pages.php',
        'label' => 'CMS Pages',
        'icon'  => 'bi-file-richtext',
    ],
    [
        'route' => 'admin/contact-messages.php',
        'label' => 'Contact Messages',
        'icon'  => 'bi-envelope',
    ],
    [
        'route' => 'admin/settings.php',
        'label' => 'Site Settings',
        'icon'  => 'bi-gear',
    ],
];

$currentReqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
?>
<aside class="col-lg-3">
    <div class="card portal-card p-3 mb-4">
        <div class="px-2 pt-1 pb-3 border-bottom border-secondary-subtle mb-2">
            <span class="role-badge mb-1 d-inline-block">Administrator</span>
            <div class="fw-bold text-dark text-truncate"><?= e((string) ($_SESSION['user_name'] ?? 'Admin')); ?></div>
            <div class="small text-secondary text-truncate"><?= e((string) ($_SESSION['user_email'] ?? '')); ?></div>
        </div>

        <nav class="nav flex-column gap-1" aria-label="Admin navigation">
            <?php foreach ($adminNavItems as $item): ?>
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
