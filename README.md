# JobPortal — Core PHP 8 & MySQL Job Portal

A full-featured Job Portal built with **Core PHP 8**, **PDO (MySQL/MariaDB)**, **Bootstrap 5**, and **PHPMailer**, supporting **Job Seekers**, **Employers**, and **Administrators**.

---

## Features

- **Public Portal**: Dynamic homepage (`index.php`), multi-filter job search (`jobs.php`), job details with Apply/Save (`job-details.php`), company directory (`companies.php`) and profiles (`company.php`), and CMS pages (`about.php`, `faq.php`, `contact.php`, `page.php?slug=`).
- **Job Seeker (`/seeker`)**: Dashboard with applied/saved counts & profile completion %, profile & photo editor, education/experience/skills CRUD, resume upload/replace (PDF/DOC/DOCX, max 2 MB), apply with cover letter, applied jobs tracker, saved jobs, job alerts, notifications, and password management.
- **Employer (`/employer`)**: Dashboard stats, company profile & logo upload, job posting (`pending` admin approval workflow), manage jobs (edit, close, reopen, delete), applicant tracking (`applications.php`), candidate profile view with resume download (`view-candidate.php`), status updates, and interview scheduling.
- **Admin (`/admin`)**: Separate admin login (`admin/login.php`), analytics dashboard with Chart.js monthly applications chart, seeker & employer management (search, approve, block, delete), job moderation (approve, reject, feature, delete), categories/locations/skills CRUD, applications viewer, CMS pages editor, contact messages inbox, and site settings.

---

## XAMPP Setup Steps

### 1. Prerequisites
- [XAMPP](https://www.apachefriends.org/) with **PHP 8.0+** (tested on PHP 8.2), **Apache**, and **MySQL / MariaDB**.

### 2. Place Project in `htdocs`
1. Copy or clone the project folder into your XAMPP `htdocs` directory as **`jobfinder`**:
   ```
   C:\xampp_2\htdocs\jobfinder
   ```
   *(If you use a different folder name, update `BASE_URL` in `config/constants.php`.)*
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Ensure Apache `mod_rewrite` and `.htaccess` overrides (`AllowOverride All`) are enabled in `httpd.conf` so `/config`, `/includes`, and `/uploads` access rules are enforced.

### 3. Import the Database (`job_portal.sql`)

#### Option A: Using phpMyAdmin (Recommended)
1. Open `http://localhost/phpmyadmin` in your browser.
2. Click **Import** in the top navigation bar.
3. Click **Choose File** and select `database/job_portal.sql` from the project folder.
4. Click **Import** (or **Go**). This creates the `job_portal` database, all tables, and seed data (categories, locations, skills, sample companies, 10 jobs, CMS pages, and default accounts).

#### Option B: Using MySQL CLI
```bash
mysql -u root -p < database/job_portal.sql
```

### 4. Configure Database & SMTP Credentials
Credentials are stored in `config/secrets.php` (ignored by Git via `.gitignore`):
1. Copy `config/secrets.example.php` to `config/secrets.php`:
   ```bash
   copy config\secrets.example.php config\secrets.php
   ```
2. Edit `config/secrets.php` with your MySQL and SMTP details:
   - Default XAMPP MySQL: `DB_HOST = 'localhost'`, `DB_NAME = 'job_portal'`, `DB_USER = 'root'`, `DB_PASS = ''`.
   - SMTP (optional for local dev): Set `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`, and `MAIL_FROM_EMAIL`.

### 5. Install PHPMailer (Manual, No Composer)
1. Download the latest release zip from [PHPMailer Releases](https://github.com/PHPMailer/PHPMailer/releases).
2. Extract it and copy these 3 files from `src/` into `includes/phpmailer/`:
   - `Exception.php`
   - `PHPMailer.php`
   - `SMTP.php`

### 6. Open in Browser
- Public Portal: `http://localhost/jobfinder/`
- Admin Portal: `http://localhost/jobfinder/admin/login.php`

---

## Default Seeded Accounts

| Role | Email | Password |
| :--- | :--- | :--- |
| **Admin** | `admin@jobportal.local` | `Admin@123` |
| **Employer** | `hr@nexustech.in` | `Employer@123` |
| **Employer** | `careers@finbridge.in` | `Employer@123` |
| **Employer** | `talent@pixelcraft.in` | `Employer@123` |

> **Note:** Change default passwords and configure SMTP credentials before deploying to any public server.
