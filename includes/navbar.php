<?php
/**
 * Role-Based Navigation Bar
 * User ke login status aur role (admin / employer / seeker / guest) ke hisaab se links change hote hain.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!defined('BASE_URL')) {
    define('BASE_URL', '/jobfinder');
}

if (!function_exists('e')) {
    function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}

// Current script path nikaalte hain taaki active nav link highlight ho sake
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';

/**
 * Helper: Check karta hai ki current URL path target route se match karta hai ya nahi
 */
if (!function_exists('isNavActive')) {
    function isNavActive(string $routePath, string $currentPath): string
    {
        $fullRoute = rtrim(BASE_URL, '/') . '/' . ltrim($routePath, '/');
        return ($currentPath === $fullRoute) ? 'active' : '';
    }
}

// Login state aur role check karein
$isLoggedIn = !empty($_SESSION['user_id']) && !empty($_SESSION['role']);
$userRole   = $isLoggedIn ? strtolower((string) $_SESSION['role']) : 'guest';
$userName   = !empty($_SESSION['user_name']) ? (string) $_SESSION['user_name'] : 'Account';

// Brand logo click karne par role ke mutabik sahi home/dashboard URL set karein
$brandUrl = match ($userRole) {
    'admin'    => BASE_URL . '/admin/dashboard.php',
    'employer' => BASE_URL . '/employer/dashboard.php',
    'seeker'   => BASE_URL . '/seeker/dashboard.php',
    default    => BASE_URL . '/index.php',
};
?>
<header class="sticky-top">
    <nav class="navbar navbar-expand-lg navbar-portal" aria-label="Main navigation">
        <div class="container">
            <!-- Portal Brand Logo -->
            <a class="navbar-brand" href="<?= e($brandUrl); ?>">
                <span class="brand-mark"><i class="bi bi-briefcase-fill"></i></span>
                <span>JobPortal</span>
            </a>

            <!-- Mobile Hamburger Toggle -->
            <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNavbar">
                <!-- Left / Center Navigation Links (Role ke hisaab se badalte hain) -->
                <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-4 gap-lg-1">
                    <?php if ($userRole === 'admin'): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('admin/dashboard.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/admin/dashboard.php">
                                <i class="bi bi-speedometer2 me-1"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('admin/manage-seekers.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/admin/manage-seekers.php">
                                <i class="bi bi-people me-1"></i>Seekers
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('admin/manage-employers.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/admin/manage-employers.php">
                                <i class="bi bi-building me-1"></i>Employers
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('admin/manage-jobs.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/admin/manage-jobs.php">
                                <i class="bi bi-briefcase me-1"></i>Jobs
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('admin/applications.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/admin/applications.php">
                                <i class="bi bi-file-earmark-text me-1"></i>Applications
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('admin/categories.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/admin/categories.php">
                                <i class="bi bi-tags me-1"></i>Categories
                            </a>
                        </li>

                    <?php elseif ($userRole === 'employer'): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('employer/dashboard.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/employer/dashboard.php">
                                <i class="bi bi-speedometer2 me-1"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('employer/post-job.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/employer/post-job.php">
                                <i class="bi bi-plus-circle me-1"></i>Post Job
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('employer/manage-jobs.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/employer/manage-jobs.php">
                                <i class="bi bi-card-list me-1"></i>Manage Jobs
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('employer/applications.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/employer/applications.php">
                                <i class="bi bi-person-check me-1"></i>Applicants
                            </a>
                        </li>

                    <?php elseif ($userRole === 'seeker'): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('jobs.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/jobs.php">
                                <i class="bi bi-search me-1"></i>Find Jobs
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('seeker/dashboard.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/seeker/dashboard.php">
                                <i class="bi bi-speedometer2 me-1"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('seeker/applied-jobs.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/seeker/applied-jobs.php">
                                <i class="bi bi-file-earmark-text me-1"></i>My Applications
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('seeker/saved-jobs.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/seeker/saved-jobs.php">
                                <i class="bi bi-bookmark me-1"></i>Saved Jobs
                            </a>
                        </li>

                    <?php else: ?>
                        <!-- Guest User Navigation -->
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('index.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/index.php">Home</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('jobs.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/jobs.php">Browse Jobs</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= e(isNavActive('companies.php', $currentPath)); ?>" href="<?= e(BASE_URL); ?>/companies.php">Companies</a>
                        </li>
                    <?php endif; ?>
                </ul>

                <!-- Right Side Auth / Profile Actions -->
                <div class="d-flex align-items-center gap-2 nav-actions">
                    <?php if ($isLoggedIn): ?>
                        <div class="dropdown">
                            <button class="btn btn-soft-primary dropdown-toggle d-inline-flex align-items-center gap-2" type="button" id="userMenuDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-person-circle"></i>
                                <span><?= e($userName); ?></span>
                                <span class="role-badge"><?= e($userRole); ?></span>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userMenuDropdown">
                                <?php if ($userRole === 'seeker'): ?>
                                    <li>
                                        <a class="dropdown-item" href="<?= e(BASE_URL); ?>/seeker/profile.php">
                                            <i class="bi bi-person me-2"></i>My Profile
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="<?= e(BASE_URL); ?>/seeker/resume.php">
                                            <i class="bi bi-file-earmark-arrow-up me-2"></i>Resume
                                        </a>
                                    </li>
                                <?php elseif ($userRole === 'employer'): ?>
                                    <li>
                                        <a class="dropdown-item" href="<?= e(BASE_URL); ?>/employer/company-profile.php">
                                            <i class="bi bi-building me-2"></i>Company Profile
                                        </a>
                                    </li>
                                <?php elseif ($userRole === 'admin'): ?>
                                    <li>
                                        <a class="dropdown-item" href="<?= e(BASE_URL); ?>/admin/dashboard.php">
                                            <i class="bi bi-shield-lock me-2"></i>Admin Panel
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item text-danger" href="<?= e(BASE_URL); ?>/logout.php">
                                        <i class="bi bi-box-arrow-right me-2"></i>Logout
                                    </a>
                                </li>
                            </ul>
                        </div>
                    <?php else: ?>
                        <a href="<?= e(BASE_URL); ?>/login.php" class="btn btn-outline-primary">Login</a>
                        <a href="<?= e(BASE_URL); ?>/register.php" class="btn btn-primary">Register</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>
</header>
