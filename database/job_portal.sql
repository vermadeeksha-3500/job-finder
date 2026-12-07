-- ============================================================================
-- Job Portal Database Schema & Seed Data
-- Database: job_portal (MySQL 8 / MariaDB - XAMPP compatible)
-- Charset: utf8mb4 (Hindi / Devanagari aur emojis ke full support ke liye)
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+05:30";
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `job_portal`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `job_portal`;

-- ============================================================================
-- 1. USERS TABLE (Admin, Employer aur Job Seeker sabhi ke accounts)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(191) NOT NULL,
    `mobile` VARCHAR(20) DEFAULT NULL,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'employer', 'seeker') NOT NULL DEFAULT 'seeker',
    `status` ENUM('active', 'inactive', 'suspended') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role_status` (`role`, `status`),
    KEY `idx_users_mobile` (`mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. CATEGORIES TABLE (Job Categories)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(120) NOT NULL,
    `icon` VARCHAR(80) DEFAULT 'bi-briefcase',
    `status` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_categories_slug` (`slug`),
    KEY `idx_categories_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. LOCATIONS TABLE (Cities / States / Remote)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `locations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `city` VARCHAR(100) NOT NULL,
    `state` VARCHAR(100) NOT NULL,
    `country` VARCHAR(100) NOT NULL DEFAULT 'India',
    `status` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_locations_city_state_country` (`city`, `state`, `country`),
    KEY `idx_locations_city_status` (`city`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 4. COMPANIES TABLE (Employer ki company profile details)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `companies` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `logo` VARCHAR(255) DEFAULT NULL,
    `website` VARCHAR(255) DEFAULT NULL,
    `about` TEXT DEFAULT NULL,
    `industry` VARCHAR(100) DEFAULT NULL,
    `size` VARCHAR(50) DEFAULT NULL,
    `location_id` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_companies_user_id` (`user_id`),
    KEY `idx_companies_location_id` (`location_id`),
    KEY `idx_companies_name` (`name`),
    KEY `idx_companies_industry` (`industry`),
    CONSTRAINT `fk_companies_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_companies_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 5. SEEKER PROFILES TABLE (Job Seeker ki personal aur resume details)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `seeker_profiles` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `photo` VARCHAR(255) DEFAULT NULL,
    `headline` VARCHAR(180) DEFAULT NULL,
    `about` TEXT DEFAULT NULL,
    `resume` VARCHAR(255) DEFAULT NULL,
    `current_location` VARCHAR(120) DEFAULT NULL,
    `expected_salary` DECIMAL(12, 2) DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_seeker_profiles_user_id` (`user_id`),
    CONSTRAINT `fk_seeker_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 6. EDUCATION TABLE (Job Seeker ki academic qualifications)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `education` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `degree` VARCHAR(120) NOT NULL,
    `institution` VARCHAR(180) NOT NULL,
    `field_of_study` VARCHAR(120) DEFAULT NULL,
    `start_year` YEAR NOT NULL,
    `end_year` YEAR DEFAULT NULL,
    `grade` VARCHAR(40) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_education_user_id` (`user_id`),
    CONSTRAINT `fk_education_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 7. EXPERIENCE TABLE (Job Seeker ka work experience)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `experience` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `job_title` VARCHAR(150) NOT NULL,
    `company_name` VARCHAR(150) NOT NULL,
    `location` VARCHAR(120) DEFAULT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE DEFAULT NULL,
    `is_current` TINYINT(1) NOT NULL DEFAULT 0,
    `description` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_experience_user_id` (`user_id`),
    CONSTRAINT `fk_experience_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 8. SKILLS MASTER TABLE
-- ============================================================================
CREATE TABLE IF NOT EXISTS `skills` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(120) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_skills_name` (`name`),
    UNIQUE KEY `uq_skills_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 9. SEEKER SKILLS PIVOT TABLE
-- ============================================================================
CREATE TABLE IF NOT EXISTS `seeker_skills` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `skill_id` INT UNSIGNED NOT NULL,
    `proficiency` ENUM('beginner', 'intermediate', 'advanced', 'expert') NOT NULL DEFAULT 'intermediate',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_seeker_skills_user_skill` (`user_id`, `skill_id`),
    KEY `idx_seeker_skills_skill_id` (`skill_id`),
    CONSTRAINT `fk_seeker_skills_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_seeker_skills_skill` FOREIGN KEY (`skill_id`) REFERENCES `skills` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 10. JOBS TABLE (Posted job openings)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `jobs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED DEFAULT NULL,
    `location_id` INT UNSIGNED DEFAULT NULL,
    `title` VARCHAR(180) NOT NULL,
    `description` TEXT NOT NULL,
    `requirements` TEXT DEFAULT NULL,
    `job_type` ENUM('full-time', 'part-time', 'contract', 'internship', 'remote') NOT NULL DEFAULT 'full-time',
    `experience` VARCHAR(60) DEFAULT NULL,
    `salary_min` INT UNSIGNED DEFAULT NULL,
    `salary_max` INT UNSIGNED DEFAULT NULL,
    `openings` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `last_date` DATE DEFAULT NULL,
    `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `status` ENUM('pending', 'open', 'closed', 'draft', 'paused', 'rejected') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_jobs_company_id` (`company_id`),
    KEY `idx_jobs_category_id` (`category_id`),
    KEY `idx_jobs_location_id` (`location_id`),
    KEY `idx_jobs_status_featured_created` (`status`, `is_featured`, `created_at`),
    KEY `idx_jobs_job_type` (`job_type`),
    KEY `idx_jobs_last_date` (`last_date`),
    CONSTRAINT `fk_jobs_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_jobs_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_jobs_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 11. APPLICATIONS TABLE (Seekers ke job applications aur hiring status)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `applications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `job_id` INT UNSIGNED NOT NULL,
    `seeker_id` INT UNSIGNED NOT NULL,
    `cover_letter` TEXT DEFAULT NULL,
    `status` ENUM('applied', 'viewed', 'shortlisted', 'interview', 'selected', 'rejected') NOT NULL DEFAULT 'applied',
    `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_applications_job_seeker` (`job_id`, `seeker_id`),
    KEY `idx_applications_seeker_id` (`seeker_id`),
    KEY `idx_applications_status` (`status`),
    KEY `idx_applications_applied_at` (`applied_at`),
    CONSTRAINT `fk_applications_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_applications_seeker` FOREIGN KEY (`seeker_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 12. SAVED JOBS TABLE (Seekers dwara bookmark ki gayi jobs)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `saved_jobs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `job_id` INT UNSIGNED NOT NULL,
    `seeker_id` INT UNSIGNED NOT NULL,
    `saved_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_saved_jobs_job_seeker` (`job_id`, `seeker_id`),
    KEY `idx_saved_jobs_seeker_id` (`seeker_id`),
    CONSTRAINT `fk_saved_jobs_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_saved_jobs_seeker` FOREIGN KEY (`seeker_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 13. JOB ALERTS TABLE (Seekers ke custom job alert preferences)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `job_alerts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `seeker_id` INT UNSIGNED NOT NULL,
    `keyword` VARCHAR(150) DEFAULT NULL,
    `category_id` INT UNSIGNED DEFAULT NULL,
    `location_id` INT UNSIGNED DEFAULT NULL,
    `job_type` VARCHAR(40) DEFAULT NULL,
    `frequency` ENUM('daily', 'weekly') NOT NULL DEFAULT 'weekly',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_job_alerts_seeker_active` (`seeker_id`, `is_active`),
    KEY `idx_job_alerts_category` (`category_id`),
    KEY `idx_job_alerts_location` (`location_id`),
    CONSTRAINT `fk_job_alerts_seeker` FOREIGN KEY (`seeker_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_job_alerts_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_job_alerts_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 14. NOTIFICATIONS TABLE
-- ============================================================================
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(160) NOT NULL,
    `message` TEXT NOT NULL,
    `link` VARCHAR(255) DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 15. CONTACT MESSAGES TABLE
-- ============================================================================
CREATE TABLE IF NOT EXISTS `contact_messages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(191) NOT NULL,
    `subject` VARCHAR(180) NOT NULL,
    `message` TEXT NOT NULL,
    `status` ENUM('new', 'read', 'replied') NOT NULL DEFAULT 'new',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_contact_messages_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 16. PAGES TABLE (CMS static pages: About, Privacy Policy, Terms etc.)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `pages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(150) NOT NULL,
    `slug` VARCHAR(150) NOT NULL,
    `content` LONGTEXT NOT NULL,
    `status` ENUM('published', 'draft') NOT NULL DEFAULT 'published',
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pages_slug` (`slug`),
    KEY `idx_pages_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 17. SETTINGS TABLE (Key-Value Site Settings)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 18. PASSWORD RESETS TABLE (Token-based password recovery)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `password_resets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(191) NOT NULL,
    `token` VARCHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_password_resets_email` (`email`),
    KEY `idx_password_resets_token` (`token`),
    KEY `idx_password_resets_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 19. INTERVIEWS TABLE (Employer dwara scheduled candidate interviews)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `interviews` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED NOT NULL,
    `interview_date` DATE NOT NULL,
    `interview_time` TIME NOT NULL,
    `mode` ENUM('online', 'in-person', 'phone') NOT NULL DEFAULT 'online',
    `meeting_link` VARCHAR(255) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_interviews_application` (`application_id`),
    CONSTRAINT `fk_interviews_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- SEED DATA (Default Admin, Sample Employers, Categories, Locations, 10 Jobs)
-- ============================================================================

-- Default Admin User (Email: admin@jobportal.local | Password: Admin@123)
-- Sample Employer Users (Password: Employer@123)
INSERT IGNORE INTO `users` (`id`, `name`, `email`, `mobile`, `password`, `role`, `status`) VALUES
(1, 'Portal Admin', 'admin@jobportal.local', '9876543210', '$2y$10$YJKvwgtz3M2de7epn0mGEenn5NQbvHOEJWlkP5dspqFHEt3nfmKn6', 'admin', 'active'),
(2, 'Aarav Mehta', 'hr@nexustech.in', '9811122233', '$2y$10$59olnmWua0/psqwl.pkrbOVpUnbCwySyeWPktbttUmPLXHXtzabhi', 'employer', 'active'),
(3, 'Priya Nair', 'careers@finbridge.in', '9822233344', '$2y$10$59olnmWua0/psqwl.pkrbOVpUnbCwySyeWPktbttUmPLXHXtzabhi', 'employer', 'active'),
(4, 'Rohan Kulkarni', 'talent@pixelcraft.in', '9833344455', '$2y$10$59olnmWua0/psqwl.pkrbOVpUnbCwySyeWPktbttUmPLXHXtzabhi', 'employer', 'active');

-- Sample Categories
INSERT IGNORE INTO `categories` (`id`, `name`, `slug`, `icon`, `status`) VALUES
(1, 'IT & Software', 'it-software', 'bi-code-slash', 1),
(2, 'Data & Analytics', 'data-analytics', 'bi-bar-chart-line', 1),
(3, 'UI/UX & Design', 'ui-ux-design', 'bi-palette', 1),
(4, 'Digital Marketing', 'digital-marketing', 'bi-megaphone', 1),
(5, 'Finance & Accounting', 'finance-accounting', 'bi-cash-stack', 1),
(6, 'Human Resources', 'human-resources', 'bi-people', 1),
(7, 'Sales & Business Dev', 'sales-business-dev', 'bi-graph-up-arrow', 1),
(8, 'Operations & Support', 'operations-support', 'bi-headset', 1);

-- Sample Locations
INSERT IGNORE INTO `locations` (`id`, `city`, `state`, `country`, `status`) VALUES
(1, 'Bengaluru', 'Karnataka', 'India', 1),
(2, 'Mumbai', 'Maharashtra', 'India', 1),
(3, 'Gurugram', 'Haryana', 'India', 1),
(4, 'Hyderabad', 'Telangana', 'India', 1),
(5, 'Pune', 'Maharashtra', 'India', 1),
(6, 'Chennai', 'Tamil Nadu', 'India', 1),
(7, 'Noida', 'Uttar Pradesh', 'India', 1),
(8, 'Remote', 'Pan India', 'India', 1);

-- Sample Companies (Employers ke saath linked)
INSERT IGNORE INTO `companies` (`id`, `user_id`, `name`, `logo`, `website`, `about`, `industry`, `size`, `location_id`) VALUES
(1, 2, 'NexusTech Solutions', NULL, 'https://nexustech.example.com', 'Enterprise cloud aur web engineering company jo scalable SaaS platforms banati hai.', 'Information Technology', '201-500', 1),
(2, 3, 'FinBridge Capital', NULL, 'https://finbridge.example.com', 'Modern fintech aur digital lending platform jo MSMEs ko fast credit solutions deta hai.', 'FinTech & Banking', '51-200', 2),
(3, 4, 'PixelCraft Studios', NULL, 'https://pixelcraft.example.com', 'Product design aur growth marketing agency jo fast-growing startups ke saath kaam karti hai.', 'Design & Marketing', '11-50', 5);

-- Sample Skills
INSERT IGNORE INTO `skills` (`id`, `name`, `slug`) VALUES
(1, 'PHP', 'php'),
(2, 'MySQL', 'mysql'),
(3, 'JavaScript', 'javascript'),
(4, 'Bootstrap', 'bootstrap'),
(5, 'Python', 'python'),
(6, 'SQL', 'sql'),
(7, 'Figma', 'figma'),
(8, 'SEO', 'seo'),
(9, 'React', 'react'),
(10, 'Financial Modeling', 'financial-modeling');

-- 10 Sample Jobs
INSERT IGNORE INTO `jobs` (`id`, `company_id`, `category_id`, `location_id`, `title`, `description`, `requirements`, `job_type`, `experience`, `salary_min`, `salary_max`, `openings`, `last_date`, `is_featured`, `status`) VALUES
(1, 1, 1, 1, 'Senior Core PHP & MySQL Developer',
 'Backend APIs aur scalable web modules Core PHP 8 aur MySQL mein design aur maintain karne ke liye experienced developer ki zaroorat hai.',
 'PHP 8+, PDO/MySQL, REST APIs, Git, aur clean MVC architecture ki strong samajh.',
 'full-time', '3-5 Years', 900000, 1400000, 2, DATE_ADD(CURDATE(), INTERVAL 45 DAY), 1, 'open'),

(2, 1, 1, 4, 'Frontend Engineer (JavaScript & Bootstrap 5)',
 'Responsive web interfaces aur reusable UI components build karne ke liye frontend engineer chahiye.',
 'HTML5, CSS3, Bootstrap 5, Vanilla JavaScript (ES6+), aur cross-browser optimization.',
 'full-time', '1-3 Years', 600000, 950000, 3, DATE_ADD(CURDATE(), INTERVAL 40 DAY), 1, 'open'),

(3, 1, 2, 1, 'Data Analyst - SQL & BI Reporting',
 'Business dashboards, funnel metrics, aur product usage reports taiyaar karne ke liye Data Analyst role.',
 'Advanced SQL, Excel/PowerBI, Python basics, aur analytical problem solving.',
 'full-time', '2-4 Years', 750000, 1150000, 1, DATE_ADD(CURDATE(), INTERVAL 35 DAY), 0, 'open'),

(4, 2, 5, 2, 'Financial Analyst - Credit Risk',
 'MSME loan portfolios ka credit assessment aur financial modeling karne ke liye analyst chahiye.',
 'CA Inter/MBA Finance, financial statement analysis, aur risk underwriting experience.',
 'full-time', '2-5 Years', 850000, 1300000, 2, DATE_ADD(CURDATE(), INTERVAL 50 DAY), 1, 'open'),

(5, 2, 1, 2, 'Full Stack Web Developer (PHP + JS)',
 'Customer onboarding portal aur internal CRM tools ko end-to-end develop aur optimize karna.',
 'Core PHP 8, MySQL, JavaScript, AJAX/Fetch API, aur web security best practices.',
 'full-time', '2-4 Years', 800000, 1200000, 2, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, 'open'),

(6, 2, 7, 3, 'Business Development Manager (B2B Fintech)',
 'Enterprise partners aur merchants ke saath strategic tie-ups aur revenue growth drive karna.',
 'B2B sales track record, negotiation skills, aur fintech/banking domain knowledge.',
 'full-time', '3-6 Years', 900000, 1500000, 3, DATE_ADD(CURDATE(), INTERVAL 60 DAY), 1, 'open'),

(7, 3, 3, 5, 'UI/UX Product Designer',
 'Web aur mobile apps ke liye intuitive wireframes, design systems, aur interactive prototypes banana.',
 'Figma, user research, responsive grid systems, aur clean visual hierarchy.',
 'full-time', '2-4 Years', 650000, 1000000, 1, DATE_ADD(CURDATE(), INTERVAL 35 DAY), 1, 'open'),

(8, 3, 4, 8, 'Digital Marketing & SEO Specialist',
 'Organic search rankings improve karna, paid ad campaigns manage karna, aur lead conversion optimize karna.',
 'On-page/off-page SEO, Google Ads, GA4 analytics, aur content strategy.',
 'remote', '1-3 Years', 450000, 750000, 2, DATE_ADD(CURDATE(), INTERVAL 40 DAY), 0, 'open'),

(9, 3, 6, 5, 'Talent Acquisition Executive (Tech Hiring)',
 'Engineering aur design roles ke liye end-to-end sourcing, screening, aur interview coordination handle karna.',
 'IT recruitment experience, ATS handling, aur strong communication skills.',
 'full-time', '1-3 Years', 420000, 650000, 1, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, 'open'),

(10, 1, 8, 8, 'Technical Support Intern (Web Applications)',
 'Live client tickets resolve karne aur QA testing mein engineering team ki madad karne ke liye internship.',
 'Basic HTML/CSS/SQL knowledge, debugging mindset, aur clear written communication.',
 'internship', '0-1 Years', 180000, 240000, 4, DATE_ADD(CURDATE(), INTERVAL 25 DAY), 0, 'open');

-- Default Static Pages
INSERT IGNORE INTO `pages` (`title`, `slug`, `content`, `status`) VALUES
('About Us', 'about-us', '<p>JobPortal connects skilled professionals with verified employers across industries.</p>', 'published'),
('Frequently Asked Questions', 'faq', '<h3>How do I apply for a job?</h3><p>Create a Job Seeker account, complete your profile, upload your resume, and click Apply on any open listing.</p><h3>How can employers post jobs?</h3><p>Register as an Employer, complete your company profile, and submit a job opening for admin approval.</p>', 'published'),
('Privacy Policy', 'privacy-policy', '<p>We respect your privacy and protect all candidate and employer data securely.</p>', 'published'),
('Terms & Conditions', 'terms-conditions', '<p>By using JobPortal, you agree to maintain accurate profile and job listing information.</p>', 'published');

-- Default Site Settings
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
('site_name', 'JobPortal'),
('site_tagline', 'Find Your Next Career Opportunity'),
('contact_email', 'support@jobportal.local'),
('jobs_per_page', '10'),
('allow_registration', '1');

SET FOREIGN_KEY_CHECKS = 1;
