<?php
/**
 * Seeker Sidebar Navigation Partial
 * Sabhi /seeker pages par consistent navigation aur profile completion widget dikhata hai.
 */

$unreadNotifBadge = 0;
if (isset($pdo) && $pdo instanceof PDO && !empty($_SESSION['user_id'])) {
    try {
        $stmtUnreadSidebar = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0');
        $stmtUnreadSidebar->execute([':uid' => (int) $_SESSION['user_id']]);
        $unreadNotifBadge = (int) $stmtUnreadSidebar->fetchColumn();
    } catch (PDOException $e) {
        $unreadNotifBadge = 0;
    }
}

$seekerNavItems = [
    [
        'route' => 'seeker/dashboard.php',
        'label' => 'Dashboard',
        'icon'  => 'bi-speedometer2',
        'badge' => 0,
    ],
    [
        'route' => 'seeker/profile.php',
        'label' => 'My Profile',
        'icon'  => 'bi-person-vcard',
        'badge' => 0,
    ],
    [
        'route' => 'seeker/resume.php',
        'label' => 'Resume',
        'icon'  => 'bi-file-earmark-arrow-up',
        'badge' => 0,
    ],
    [
        'route' => 'seeker/applied-jobs.php',
        'label' => 'Applied Jobs',
        'icon'  => 'bi-file-earmark-text',
        'badge' => 0,
    ],
    [
        'route' => 'seeker/saved-jobs.php',
        'label' => 'Saved Jobs',
        'icon'  => 'bi-bookmark',
        'badge' => 0,
    ],
    [
        'route' => 'seeker/job-alerts.php',
        'label' => 'Job Alerts',
        'icon'  => 'bi-bell',
        'badge' => 0,
    ],
    [
        'route' => 'seeker/notifications.php',
        'label' => 'Notifications',
        'icon'  => 'bi-envelope-check',
        'badge' => $unreadNotifBadge,
    ],
    [
        'route' => 'seeker/change-password.php',
        'label' => 'Change Password',
        'icon'  => 'bi-shield-lock',
        'badge' => 0,
    ],
];

$currentReqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
?>
<aside class="col-lg-3 dashboard-sidebar">
    <div class="card portal-card p-3 mb-4">
        <div class="px-2 pt-1 pb-3 border-bottom border-secondary-subtle mb-2">
            <div class="fw-bold text-dark text-truncate"><?= e((string) ($_SESSION['user_name'] ?? 'Job Seeker')); ?></div>
            <div class="small text-secondary text-truncate"><?= e((string) ($_SESSION['user_email'] ?? '')); ?></div>
        </div>

        <nav class="nav flex-column gap-1" aria-label="Seeker navigation">
            <?php foreach ($seekerNavItems as $item): ?>
                <?php
                $targetUrl = rtrim(BASE_URL, '/') . '/' . $item['route'];
                $isActive = ($currentReqPath === $targetUrl);
                $badgeCount = (int) ($item['badge'] ?? 0);
                ?>
                <a class="nav-link rounded-3 px-3 py-2 d-flex align-items-center justify-content-between <?= $isActive ? 'bg-primary text-white fw-semibold' : 'text-secondary'; ?>"
                   href="<?= e($targetUrl); ?>">
                    <span class="d-flex align-items-center gap-2">
                        <i class="bi <?= e($item['icon']); ?>"></i>
                        <span><?= e($item['label']); ?></span>
                    </span>
                    <?php if ($badgeCount > 0): ?>
                        <span class="badge rounded-pill <?= $isActive ? 'bg-white text-primary' : 'bg-primary text-white'; ?>">
                            <?= $badgeCount; ?>
                        </span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if (isset($completion) && is_array($completion)): ?>
            <?php $pct = (int) ($completion['percentage'] ?? 0); ?>
            <div class="mt-3 pt-3 px-2 border-top border-secondary-subtle">
                <div class="d-flex justify-content-between align-items-center small mb-1">
                    <span class="fw-semibold text-dark">Profile Completion</span>
                    <span class="fw-bold text-primary"><?= $pct; ?>%</span>
                </div>
                <div class="progress" style="height: 8px;" role="progressbar" aria-valuenow="<?= $pct; ?>" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar <?= $pct === 100 ? 'bg-success' : 'bg-primary'; ?>" style="width: <?= $pct; ?>%;"></div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</aside>
