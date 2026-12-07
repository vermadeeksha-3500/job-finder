<?php
/**
 * Global Footer Template
 * Sabhi pages ke end mein is file ko include karein.
 */

if (!defined('BASE_URL')) {
    define('BASE_URL', '/jobfinder');
}

if (!function_exists('e')) {
    function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
?>
<footer class="footer-portal pt-5 pb-4 mt-auto">
    <div class="container">
        <div class="row g-4">
            <!-- Brand Info Column -->
            <div class="col-lg-4 col-md-6">
                <a class="navbar-brand d-inline-flex align-items-center gap-2 mb-2" href="<?= e(BASE_URL); ?>/index.php">
                    <span class="brand-mark d-inline-flex align-items-center justify-content-center rounded-3 text-white" style="width: 32px; height: 32px; background-color: var(--color-primary);">
                        <i class="bi bi-briefcase-fill"></i>
                    </span>
                    <span class="fw-bold fs-5 text-dark">JobPortal</span>
                </a>
                <p class="small text-secondary mb-0">
                    Connect with verified employers and discover career opportunities tailored to your skills.
                </p>
            </div>

            <!-- Job Seekers Links -->
            <div class="col-lg-3 col-md-6 col-6">
                <h6 class="footer-heading">Job Seekers</h6>
                <ul class="list-unstyled mb-0">
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/jobs.php">Browse Jobs</a></li>
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/companies.php">Companies</a></li>
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/register.php">Create Account</a></li>
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/seeker/dashboard.php">Candidate Dashboard</a></li>
                </ul>
            </div>

            <!-- Employers Links -->
            <div class="col-lg-3 col-md-6 col-6">
                <h6 class="footer-heading">Employers</h6>
                <ul class="list-unstyled mb-0">
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/employer/post-job.php">Post a Job</a></li>
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/employer/manage-jobs.php">Manage Listings</a></li>
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/employer/applications.php">View Applicants</a></li>
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/employer/dashboard.php">Employer Dashboard</a></li>
                </ul>
            </div>

            <!-- Account & Resources -->
            <div class="col-lg-2 col-md-6">
                <h6 class="footer-heading">Resources</h6>
                <ul class="list-unstyled mb-0">
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/about.php">About Us</a></li>
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/faq.php">FAQ</a></li>
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/contact.php">Contact Us</a></li>
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/page.php?slug=privacy-policy">Privacy Policy</a></li>
                    <li><a class="footer-link" href="<?= e(BASE_URL); ?>/page.php?slug=terms-conditions">Terms &amp; Conditions</a></li>
                </ul>
            </div>
        </div>

        <hr class="my-4 border-secondary-subtle">

        <!-- Bottom Copyright Bar -->
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 small text-secondary">
            <span>&copy; <?= date('Y'); ?> JobPortal. All rights reserved.</span>
            <span>Built with Core PHP &amp; Bootstrap 5</span>
        </div>
    </div>
</footer>

<!-- Bootstrap 5 JS Bundle (Popper included) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
