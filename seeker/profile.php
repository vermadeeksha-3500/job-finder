<?php
/**
 * Job Seeker Profile Page (Protected)
 * Basic info, photo upload, headline, about, plus add/edit/delete for education, experience aur skills.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('seeker');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$errors = [];

/**
 * Valid YYYY-MM-DD date check helper.
 */
$isValidDate = static function (string $date): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
};

/**
 * URL-safe slug banata hai skill names ke liye.
 */
$slugify = static function (string $text): string {
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? $slug;
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'skill-' . bin2hex(random_bytes(4));
};

// -----------------------------------------------------------------------------
// Handle POST Actions (Profile, Photo, Education, Experience, Skills)
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('seeker/profile.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $name = (string) sanitize($_POST['name'] ?? '');
        $mobile = (string) sanitize($_POST['mobile'] ?? '');
        $headline = (string) sanitize($_POST['headline'] ?? '');
        $currentLocation = (string) sanitize($_POST['current_location'] ?? '');
        $expectedSalaryRaw = trim((string) ($_POST['expected_salary'] ?? ''));
        $about = (string) sanitize($_POST['about'] ?? '');

        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors[] = 'Full name must be between 2 and 120 characters.';
        }

        $cleanMobile = null;
        if ($mobile !== '') {
            $stripped = preg_replace('/[\s\-\(\)]/', '', $mobile) ?? $mobile;
            if (!preg_match('/^\+?[0-9]{10,15}$/', $stripped)) {
                $errors[] = 'Mobile number must be 10 to 15 digits.';
            } else {
                $cleanMobile = $stripped;
            }
        }

        if (mb_strlen($headline) > 180) {
            $errors[] = 'Headline cannot exceed 180 characters.';
        }
        if (mb_strlen($currentLocation) > 120) {
            $errors[] = 'Current location cannot exceed 120 characters.';
        }
        if (mb_strlen($about) > 3000) {
            $errors[] = 'About summary cannot exceed 3000 characters.';
        }

        $expectedSalary = null;
        if ($expectedSalaryRaw !== '') {
            if (!is_numeric($expectedSalaryRaw) || (float) $expectedSalaryRaw < 0 || (float) $expectedSalaryRaw > 999999999) {
                $errors[] = 'Please enter a valid expected annual salary.';
            } else {
                $expectedSalary = round((float) $expectedSalaryRaw, 2);
            }
        }

        // Existing photo fetch karein taaki replace par old file delete kar sakein
        $oldPhoto = null;
        $stmtOldPhoto = $pdo->prepare('SELECT photo FROM seeker_profiles WHERE user_id = :id LIMIT 1');
        $stmtOldPhoto->execute([':id' => $userId]);
        $oldPhotoVal = $stmtOldPhoto->fetchColumn();
        if ($oldPhotoVal !== false && $oldPhotoVal !== null && $oldPhotoVal !== '') {
            $oldPhoto = (string) $oldPhotoVal;
        }

        $newPhoto = $oldPhoto;
        $uploadedNewPhoto = false;

        if (!empty($_FILES['photo']) && (int) ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadResult = upload_file(
                $_FILES['photo'],
                PHOTO_UPLOAD_PATH,
                ['jpg', 'jpeg', 'png', 'webp'],
                MAX_IMAGE_SIZE,
                'photo_'
            );
            if (!$uploadResult['success']) {
                $errors[] = (string) $uploadResult['error'];
            } else {
                $newPhoto = (string) $uploadResult['filename'];
                $uploadedNewPhoto = true;
            }
        }

        if ($errors === []) {
            try {
                $pdo->beginTransaction();

                $stmtUser = $pdo->prepare('UPDATE users SET name = :name, mobile = :mobile WHERE id = :id');
                $stmtUser->execute([
                    ':name'   => $name,
                    ':mobile' => $cleanMobile,
                    ':id'     => $userId,
                ]);

                $stmtProfile = $pdo->prepare(
                    'INSERT INTO seeker_profiles (user_id, photo, headline, about, current_location, expected_salary)
                     VALUES (:user_id, :photo, :headline, :about, :current_location, :expected_salary)
                     ON DUPLICATE KEY UPDATE
                        photo = VALUES(photo),
                        headline = VALUES(headline),
                        about = VALUES(about),
                        current_location = VALUES(current_location),
                        expected_salary = VALUES(expected_salary)'
                );
                $stmtProfile->execute([
                    ':user_id'          => $userId,
                    ':photo'            => $newPhoto,
                    ':headline'         => $headline !== '' ? $headline : null,
                    ':about'            => $about !== '' ? $about : null,
                    ':current_location' => $currentLocation !== '' ? $currentLocation : null,
                    ':expected_salary'  => $expectedSalary,
                ]);

                $pdo->commit();

                $_SESSION['user_name'] = $name;

                // Nayi photo save hone ke baad purani photo disk se delete karein
                if ($uploadedNewPhoto && $oldPhoto !== null && $oldPhoto !== $newPhoto) {
                    $oldPath = PHOTO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($oldPhoto);
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }

                set_flash('success', 'Profile details updated successfully.');
                redirect('seeker/profile.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($uploadedNewPhoto && $newPhoto !== null) {
                    $newPath = PHOTO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($newPhoto);
                    if (is_file($newPath)) {
                        @unlink($newPath);
                    }
                }
                error_log('Update seeker profile error: ' . $e->getMessage());
                $errors[] = 'Failed to update profile. Please try again.';
            }
        } elseif ($uploadedNewPhoto && $newPhoto !== null) {
            $newPath = PHOTO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($newPhoto);
            if (is_file($newPath)) {
                @unlink($newPath);
            }
        }
    } elseif ($action === 'save_education') {
        $eduId = filter_input(INPUT_POST, 'edu_id', FILTER_VALIDATE_INT) ?: 0;
        $degree = (string) sanitize($_POST['degree'] ?? '');
        $institution = (string) sanitize($_POST['institution'] ?? '');
        $fieldOfStudy = (string) sanitize($_POST['field_of_study'] ?? '');
        $startYear = (int) ($_POST['start_year'] ?? 0);
        $endYearRaw = trim((string) ($_POST['end_year'] ?? ''));
        $endYear = $endYearRaw !== '' ? (int) $endYearRaw : null;
        $grade = (string) sanitize($_POST['grade'] ?? '');

        $maxYear = (int) date('Y') + 10;
        if ($degree === '' || mb_strlen($degree) > 120) {
            $errors[] = 'Degree is required (max 120 characters).';
        }
        if ($institution === '' || mb_strlen($institution) > 180) {
            $errors[] = 'Institution name is required (max 180 characters).';
        }
        if ($startYear < 1950 || $startYear > (int) date('Y') + 1) {
            $errors[] = 'Please enter a valid start year.';
        }
        if ($endYear !== null && ($endYear < $startYear || $endYear > $maxYear)) {
            $errors[] = 'End year must be greater than or equal to start year.';
        }

        if ($errors === []) {
            try {
                if ($eduId > 0) {
                    $stmt = $pdo->prepare(
                        'UPDATE education
                         SET degree = :degree, institution = :institution, field_of_study = :field,
                             start_year = :start_year, end_year = :end_year, grade = :grade
                         WHERE id = :id AND user_id = :user_id'
                    );
                    $stmt->execute([
                        ':degree'      => $degree,
                        ':institution' => $institution,
                        ':field'       => $fieldOfStudy !== '' ? $fieldOfStudy : null,
                        ':start_year'  => $startYear,
                        ':end_year'    => $endYear,
                        ':grade'       => $grade !== '' ? $grade : null,
                        ':id'          => $eduId,
                        ':user_id'     => $userId,
                    ]);
                    set_flash('success', 'Education entry updated.');
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO education (user_id, degree, institution, field_of_study, start_year, end_year, grade)
                         VALUES (:user_id, :degree, :institution, :field, :start_year, :end_year, :grade)'
                    );
                    $stmt->execute([
                        ':user_id'     => $userId,
                        ':degree'      => $degree,
                        ':institution' => $institution,
                        ':field'       => $fieldOfStudy !== '' ? $fieldOfStudy : null,
                        ':start_year'  => $startYear,
                        ':end_year'    => $endYear,
                        ':grade'       => $grade !== '' ? $grade : null,
                    ]);
                    set_flash('success', 'Education entry added.');
                }
                redirect('seeker/profile.php#educationSection');
            } catch (PDOException $e) {
                error_log('Save education error: ' . $e->getMessage());
                $errors[] = 'Unable to save education details.';
            }
        }
    } elseif ($action === 'delete_education') {
        $eduId = filter_input(INPUT_POST, 'edu_id', FILTER_VALIDATE_INT) ?: 0;
        if ($eduId > 0) {
            $stmt = $pdo->prepare('DELETE FROM education WHERE id = :id AND user_id = :user_id');
            $stmt->execute([':id' => $eduId, ':user_id' => $userId]);
            set_flash('info', 'Education entry deleted.');
        }
        redirect('seeker/profile.php#educationSection');
    } elseif ($action === 'save_experience') {
        $expId = filter_input(INPUT_POST, 'exp_id', FILTER_VALIDATE_INT) ?: 0;
        $jobTitle = (string) sanitize($_POST['job_title'] ?? '');
        $companyName = (string) sanitize($_POST['company_name'] ?? '');
        $location = (string) sanitize($_POST['location'] ?? '');
        $startDate = trim((string) ($_POST['start_date'] ?? ''));
        $isCurrent = isset($_POST['is_current']) ? 1 : 0;
        $endDateRaw = trim((string) ($_POST['end_date'] ?? ''));
        $endDate = ($isCurrent === 1 || $endDateRaw === '') ? null : $endDateRaw;
        $description = (string) sanitize($_POST['description'] ?? '');

        if ($jobTitle === '' || mb_strlen($jobTitle) > 150) {
            $errors[] = 'Job title is required (max 150 characters).';
        }
        if ($companyName === '' || mb_strlen($companyName) > 150) {
            $errors[] = 'Company name is required (max 150 characters).';
        }
        if (!$isValidDate($startDate)) {
            $errors[] = 'Please provide a valid start date.';
        }
        if ($endDate !== null) {
            if (!$isValidDate($endDate)) {
                $errors[] = 'Please provide a valid end date.';
            } elseif ($isValidDate($startDate) && $endDate < $startDate) {
                $errors[] = 'End date cannot be earlier than start date.';
            }
        }

        if ($errors === []) {
            try {
                if ($expId > 0) {
                    $stmt = $pdo->prepare(
                        'UPDATE experience
                         SET job_title = :job_title, company_name = :company_name, location = :location,
                             start_date = :start_date, end_date = :end_date, is_current = :is_current, description = :description
                         WHERE id = :id AND user_id = :user_id'
                    );
                    $stmt->execute([
                        ':job_title'    => $jobTitle,
                        ':company_name' => $companyName,
                        ':location'     => $location !== '' ? $location : null,
                        ':start_date'   => $startDate,
                        ':end_date'     => $endDate,
                        ':is_current'   => $isCurrent,
                        ':description'  => $description !== '' ? $description : null,
                        ':id'           => $expId,
                        ':user_id'      => $userId,
                    ]);
                    set_flash('success', 'Work experience updated.');
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO experience (user_id, job_title, company_name, location, start_date, end_date, is_current, description)
                         VALUES (:user_id, :job_title, :company_name, :location, :start_date, :end_date, :is_current, :description)'
                    );
                    $stmt->execute([
                        ':user_id'      => $userId,
                        ':job_title'    => $jobTitle,
                        ':company_name' => $companyName,
                        ':location'     => $location !== '' ? $location : null,
                        ':start_date'   => $startDate,
                        ':end_date'     => $endDate,
                        ':is_current'   => $isCurrent,
                        ':description'  => $description !== '' ? $description : null,
                    ]);
                    set_flash('success', 'Work experience added.');
                }
                redirect('seeker/profile.php#experienceSection');
            } catch (PDOException $e) {
                error_log('Save experience error: ' . $e->getMessage());
                $errors[] = 'Unable to save work experience.';
            }
        }
    } elseif ($action === 'delete_experience') {
        $expId = filter_input(INPUT_POST, 'exp_id', FILTER_VALIDATE_INT) ?: 0;
        if ($expId > 0) {
            $stmt = $pdo->prepare('DELETE FROM experience WHERE id = :id AND user_id = :user_id');
            $stmt->execute([':id' => $expId, ':user_id' => $userId]);
            set_flash('info', 'Work experience deleted.');
        }
        redirect('seeker/profile.php#experienceSection');
    } elseif ($action === 'add_skill') {
        $skillName = (string) sanitize($_POST['skill_name'] ?? '');
        $proficiency = strtolower((string) sanitize($_POST['proficiency'] ?? 'intermediate'));
        $allowedProf = ['beginner', 'intermediate', 'advanced', 'expert'];

        if ($skillName === '' || mb_strlen($skillName) > 100) {
            $errors[] = 'Skill name is required (max 100 characters).';
        }
        if (!in_array($proficiency, $allowedProf, true)) {
            $proficiency = 'intermediate';
        }

        if ($errors === []) {
            try {
                $pdo->beginTransaction();

                $stmtFind = $pdo->prepare('SELECT id FROM skills WHERE LOWER(name) = LOWER(:name) LIMIT 1');
                $stmtFind->execute([':name' => $skillName]);
                $skillId = $stmtFind->fetchColumn();

                if ($skillId === false) {
                    $baseSlug = $slugify($skillName);
                    $slug = $baseSlug;
                    $stmtSlug = $pdo->prepare('SELECT id FROM skills WHERE slug = :slug LIMIT 1');
                    $stmtSlug->execute([':slug' => $slug]);
                    if ($stmtSlug->fetch()) {
                        $slug = $baseSlug . '-' . bin2hex(random_bytes(2));
                    }

                    $stmtCreateSkill = $pdo->prepare('INSERT INTO skills (name, slug) VALUES (:name, :slug)');
                    $stmtCreateSkill->execute([
                        ':name' => $skillName,
                        ':slug' => $slug,
                    ]);
                    $skillId = (int) $pdo->lastInsertId();
                } else {
                    $skillId = (int) $skillId;
                }

                $stmtAttach = $pdo->prepare(
                    'INSERT INTO seeker_skills (user_id, skill_id, proficiency)
                     VALUES (:user_id, :skill_id, :proficiency)
                     ON DUPLICATE KEY UPDATE proficiency = VALUES(proficiency)'
                );
                $stmtAttach->execute([
                    ':user_id'     => $userId,
                    ':skill_id'    => $skillId,
                    ':proficiency' => $proficiency,
                ]);

                $pdo->commit();
                set_flash('success', 'Skill saved to your profile.');
                redirect('seeker/profile.php#skillsSection');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Add skill error: ' . $e->getMessage());
                $errors[] = 'Unable to save skill.';
            }
        }
    } elseif ($action === 'edit_skill') {
        $seekerSkillId = filter_input(INPUT_POST, 'seeker_skill_id', FILTER_VALIDATE_INT) ?: 0;
        $proficiency = strtolower((string) sanitize($_POST['proficiency'] ?? 'intermediate'));
        if ($seekerSkillId > 0 && in_array($proficiency, ['beginner', 'intermediate', 'advanced', 'expert'], true)) {
            $stmt = $pdo->prepare(
                'UPDATE seeker_skills SET proficiency = :proficiency WHERE id = :id AND user_id = :user_id'
            );
            $stmt->execute([
                ':proficiency' => $proficiency,
                ':id'          => $seekerSkillId,
                ':user_id'     => $userId,
            ]);
            set_flash('success', 'Skill proficiency updated.');
        }
        redirect('seeker/profile.php#skillsSection');
    } elseif ($action === 'delete_skill') {
        $seekerSkillId = filter_input(INPUT_POST, 'seeker_skill_id', FILTER_VALIDATE_INT) ?: 0;
        if ($seekerSkillId > 0) {
            $stmt = $pdo->prepare('DELETE FROM seeker_skills WHERE id = :id AND user_id = :user_id');
            $stmt->execute([':id' => $seekerSkillId, ':user_id' => $userId]);
            set_flash('info', 'Skill removed from your profile.');
        }
        redirect('seeker/profile.php#skillsSection');
    }
}

// -----------------------------------------------------------------------------
// Load Current Profile, Education, Experience, Skills & Completion
// -----------------------------------------------------------------------------
$profile = [];
$educations = [];
$experiences = [];
$seekerSkills = [];
$allSkillNames = [];

try {
    $stmtUser = $pdo->prepare(
        'SELECT u.name, u.email, u.mobile,
                sp.photo, sp.headline, sp.about, sp.resume, sp.current_location, sp.expected_salary
         FROM users u
         LEFT JOIN seeker_profiles sp ON sp.user_id = u.id
         WHERE u.id = :id
         LIMIT 1'
    );
    $stmtUser->execute([':id' => $userId]);
    $profile = $stmtUser->fetch() ?: [];

    $stmtEdu = $pdo->prepare(
        'SELECT * FROM education WHERE user_id = :id ORDER BY start_year DESC, id DESC'
    );
    $stmtEdu->execute([':id' => $userId]);
    $educations = $stmtEdu->fetchAll();

    $stmtExp = $pdo->prepare(
        'SELECT * FROM experience WHERE user_id = :id ORDER BY is_current DESC, start_date DESC, id DESC'
    );
    $stmtExp->execute([':id' => $userId]);
    $experiences = $stmtExp->fetchAll();

    $stmtSkills = $pdo->prepare(
        'SELECT ss.id AS seeker_skill_id, ss.proficiency, s.name
         FROM seeker_skills ss
         INNER JOIN skills s ON s.id = ss.skill_id
         WHERE ss.user_id = :id
         ORDER BY s.name ASC'
    );
    $stmtSkills->execute([':id' => $userId]);
    $seekerSkills = $stmtSkills->fetchAll();

    $allSkillNames = $pdo->query('SELECT name FROM skills ORDER BY name ASC')->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    error_log('Load seeker profile error: ' . $e->getMessage());
}

$completion = get_seeker_profile_completion($pdo, $userId);
$completionPct = $completion['percentage'];

$photoFile = trim((string) ($profile['photo'] ?? ''));
$hasPhoto = $photoFile !== '' && is_file(PHOTO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($photoFile));
$photoUrl = $hasPhoto ? PHOTO_UPLOAD_URL . '/' . basename($photoFile) : '';

$pageTitle = 'My Profile';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger shadow-sm" role="alert">
                <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Please fix the following:</div>
                <ul class="mb-0 small">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/seeker_sidebar.php'; ?>

            <section class="col-lg-9">
                <!-- Profile Completion Banner -->
                <div class="card portal-card p-4 mb-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-2">
                        <div>
                            <h1 class="h4 fw-bold mb-0">My Profile</h1>
                            <p class="small text-secondary mb-0">Keep your details complete to stand out to employers.</p>
                        </div>
                        <span class="badge badge-soft-primary fs-6"><?= $completionPct; ?>% Complete</span>
                    </div>
                    <div class="progress mb-2" style="height: 10px;">
                        <div class="progress-bar <?= $completionPct === 100 ? 'bg-success' : 'bg-primary'; ?>"
                             style="width: <?= $completionPct; ?>%;"></div>
                    </div>
                    <?php if ($completion['missing'] !== []): ?>
                        <div class="small text-secondary">
                            <strong>Missing:</strong> <?= e(implode(' · ', $completion['missing'])); ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- 1. Basic Info, Photo, Headline & About -->
                <div class="card portal-card p-4 mb-4">
                    <h2 class="h5 fw-bold mb-3">Basic Information</h2>
                    <form method="POST" action="<?= e(BASE_URL); ?>/seeker/profile.php" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                        <input type="hidden" name="action" value="update_profile">

                        <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3 mb-4 pb-3 border-bottom border-secondary-subtle">
                            <?php if ($hasPhoto): ?>
                                <img src="<?= e($photoUrl); ?>"
                                     alt="Profile photo"
                                     class="rounded-circle border object-fit-cover"
                                     style="width: 76px; height: 76px;">
                            <?php else: ?>
                                <div class="rounded-circle bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center fw-bold fs-4"
                                     style="width: 76px; height: 76px;">
                                    <?= e(mb_strtoupper(mb_substr((string) ($profile['name'] ?? 'S'), 0, 1))); ?>
                                </div>
                            <?php endif; ?>

                            <div>
                                <label for="photo" class="form-label small fw-semibold mb-1">Profile Photo (JPG, PNG, WEBP — max 2 MB)</label>
                                <input type="file" class="form-control form-control-sm" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp">
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="name" class="form-label small fw-semibold">Full Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="name" name="name"
                                       value="<?= e((string) ($profile['name'] ?? '')); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="form-label small fw-semibold">Email Address</label>
                                <input type="email" class="form-control bg-light" id="email"
                                       value="<?= e((string) ($profile['email'] ?? '')); ?>" readonly>
                            </div>
                            <div class="col-md-4">
                                <label for="mobile" class="form-label small fw-semibold">Mobile Number</label>
                                <input type="tel" class="form-control" id="mobile" name="mobile"
                                       value="<?= e((string) ($profile['mobile'] ?? '')); ?>" placeholder="e.g. 9876543210">
                            </div>
                            <div class="col-md-4">
                                <label for="current_location" class="form-label small fw-semibold">Current Location</label>
                                <input type="text" class="form-control" id="current_location" name="current_location"
                                       value="<?= e((string) ($profile['current_location'] ?? '')); ?>" placeholder="e.g. Bengaluru">
                            </div>
                            <div class="col-md-4">
                                <label for="expected_salary" class="form-label small fw-semibold">Expected Salary (Annual ₹)</label>
                                <input type="number" class="form-control" id="expected_salary" name="expected_salary"
                                       min="0" step="1000"
                                       value="<?= e((string) ($profile['expected_salary'] ?? '')); ?>" placeholder="e.g. 900000">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="headline" class="form-label small fw-semibold">Professional Headline</label>
                            <input type="text" class="form-control" id="headline" name="headline" maxlength="180"
                                   value="<?= e((string) ($profile['headline'] ?? '')); ?>"
                                   placeholder="e.g. Full Stack PHP & MySQL Developer | 3+ Years Experience">
                        </div>

                        <div class="mb-4">
                            <label for="about" class="form-label small fw-semibold">About / Career Summary</label>
                            <textarea class="form-control" id="about" name="about" rows="4" maxlength="3000"
                                      placeholder="Summarize your core strengths, projects, and career goals..."><?= e((string) ($profile['about'] ?? '')); ?></textarea>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <a href="<?= e(BASE_URL); ?>/seeker/resume.php" class="btn btn-soft-primary btn-sm">
                                <i class="bi bi-file-earmark-arrow-up me-1"></i>
                                <?= !empty($profile['resume']) ? 'Manage / Replace Resume' : 'Upload Resume'; ?>
                            </a>
                            <button type="submit" class="btn btn-primary px-4 fw-semibold">
                                Save Basic Info
                            </button>
                        </div>
                    </form>
                </div>

                <!-- 2. Education Section -->
                <div class="card portal-card p-4 mb-4" id="educationSection">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 fw-bold mb-0"><i class="bi bi-mortarboard text-primary me-2"></i>Education</h2>
                        <button type="button" class="btn btn-soft-primary btn-sm" id="addEducationBtn" data-bs-toggle="modal" data-bs-target="#educationModal">
                            <i class="bi bi-plus-lg me-1"></i> Add Education
                        </button>
                    </div>

                    <?php if ($educations === []): ?>
                        <p class="text-secondary small mb-0">No education details added yet.</p>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($educations as $edu): ?>
                                <div class="p-3 rounded-3 border bg-light bg-opacity-50 d-flex flex-column flex-sm-row justify-content-between gap-2">
                                    <div>
                                        <div class="fw-semibold text-dark">
                                            <?= e((string) $edu['degree']); ?>
                                            <?= !empty($edu['field_of_study']) ? '— ' . e((string) $edu['field_of_study']) : ''; ?>
                                        </div>
                                        <div class="small text-secondary"><?= e((string) $edu['institution']); ?></div>
                                        <div class="small text-muted">
                                            <?= (int) $edu['start_year']; ?> – <?= !empty($edu['end_year']) ? (int) $edu['end_year'] : 'Present'; ?>
                                            <?= !empty($edu['grade']) ? ' · Grade: ' . e((string) $edu['grade']) : ''; ?>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-start gap-2 flex-shrink-0">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary edit-edu-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#educationModal"
                                                data-id="<?= (int) $edu['id']; ?>"
                                                data-degree="<?= e((string) $edu['degree']); ?>"
                                                data-institution="<?= e((string) $edu['institution']); ?>"
                                                data-field="<?= e((string) ($edu['field_of_study'] ?? '')); ?>"
                                                data-start="<?= (int) $edu['start_year']; ?>"
                                                data-end="<?= e((string) ($edu['end_year'] ?? '')); ?>"
                                                data-grade="<?= e((string) ($edu['grade'] ?? '')); ?>">
                                            Edit
                                        </button>
                                        <form method="POST" action="<?= e(BASE_URL); ?>/seeker/profile.php" onsubmit="return confirm('Delete this education entry?');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                            <input type="hidden" name="action" value="delete_education">
                                            <input type="hidden" name="edu_id" value="<?= (int) $edu['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- 3. Work Experience Section -->
                <div class="card portal-card p-4 mb-4" id="experienceSection">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 fw-bold mb-0"><i class="bi bi-briefcase text-primary me-2"></i>Work Experience</h2>
                        <button type="button" class="btn btn-soft-primary btn-sm" id="addExperienceBtn" data-bs-toggle="modal" data-bs-target="#experienceModal">
                            <i class="bi bi-plus-lg me-1"></i> Add Experience
                        </button>
                    </div>

                    <?php if ($experiences === []): ?>
                        <p class="text-secondary small mb-0">No work experience added yet.</p>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($experiences as $exp): ?>
                                <div class="p-3 rounded-3 border bg-light bg-opacity-50 d-flex flex-column flex-sm-row justify-content-between gap-2">
                                    <div>
                                        <div class="fw-semibold text-dark"><?= e((string) $exp['job_title']); ?></div>
                                        <div class="small text-secondary">
                                            <?= e((string) $exp['company_name']); ?>
                                            <?= !empty($exp['location']) ? ' · ' . e((string) $exp['location']) : ''; ?>
                                        </div>
                                        <div class="small text-muted mb-1">
                                            <?= e(date('M Y', strtotime((string) $exp['start_date']))); ?> –
                                            <?= (int) $exp['is_current'] === 1 ? 'Present' : (!empty($exp['end_date']) ? e(date('M Y', strtotime((string) $exp['end_date']))) : 'N/A'); ?>
                                        </div>
                                        <?php if (!empty($exp['description'])): ?>
                                            <p class="small text-secondary mb-0"><?= e((string) $exp['description']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="d-flex align-items-start gap-2 flex-shrink-0">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary edit-exp-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#experienceModal"
                                                data-id="<?= (int) $exp['id']; ?>"
                                                data-title="<?= e((string) $exp['job_title']); ?>"
                                                data-company="<?= e((string) $exp['company_name']); ?>"
                                                data-location="<?= e((string) ($exp['location'] ?? '')); ?>"
                                                data-start="<?= e((string) $exp['start_date']); ?>"
                                                data-end="<?= e((string) ($exp['end_date'] ?? '')); ?>"
                                                data-current="<?= (int) $exp['is_current']; ?>"
                                                data-description="<?= e((string) ($exp['description'] ?? '')); ?>">
                                            Edit
                                        </button>
                                        <form method="POST" action="<?= e(BASE_URL); ?>/seeker/profile.php" onsubmit="return confirm('Delete this experience entry?');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                            <input type="hidden" name="action" value="delete_experience">
                                            <input type="hidden" name="exp_id" value="<?= (int) $exp['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- 4. Skills Section -->
                <div class="card portal-card p-4" id="skillsSection">
                    <h2 class="h5 fw-bold mb-3"><i class="bi bi-lightning-charge text-primary me-2"></i>Skills</h2>

                    <!-- Add Skill Form -->
                    <form method="POST" action="<?= e(BASE_URL); ?>/seeker/profile.php" class="row g-2 align-items-end mb-4">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                        <input type="hidden" name="action" value="add_skill">

                        <div class="col-md-6">
                            <label for="skillName" class="form-label small fw-semibold">Skill Name</label>
                            <input type="text" class="form-control form-control-sm" id="skillName" name="skill_name"
                                   list="skillsCatalog" placeholder="e.g. PHP, MySQL, React" required>
                            <datalist id="skillsCatalog">
                                <?php foreach ($allSkillNames as $sName): ?>
                                    <option value="<?= e((string) $sName); ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>

                        <div class="col-md-4">
                            <label for="skillProficiency" class="form-label small fw-semibold">Proficiency</label>
                            <select class="form-select form-select-sm" id="skillProficiency" name="proficiency">
                                <option value="beginner">Beginner</option>
                                <option value="intermediate" selected>Intermediate</option>
                                <option value="advanced">Advanced</option>
                                <option value="expert">Expert</option>
                            </select>
                        </div>

                        <div class="col-md-2 d-grid">
                            <button type="submit" class="btn btn-primary btn-sm py-2 fw-semibold">Add Skill</button>
                        </div>
                    </form>

                    <?php if ($seekerSkills === []): ?>
                        <p class="text-secondary small mb-0">No skills added yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light small text-secondary">
                                    <tr>
                                        <th>Skill</th>
                                        <th>Proficiency</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($seekerSkills as $sk): ?>
                                        <tr>
                                            <td class="fw-semibold text-dark"><?= e((string) $sk['name']); ?></td>
                                            <td>
                                                <form method="POST" action="<?= e(BASE_URL); ?>/seeker/profile.php" class="d-inline-flex align-items-center gap-2">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                    <input type="hidden" name="action" value="edit_skill">
                                                    <input type="hidden" name="seeker_skill_id" value="<?= (int) $sk['seeker_skill_id']; ?>">
                                                    <select name="proficiency" class="form-select form-select-sm" style="width: 140px;">
                                                        <?php foreach (['beginner', 'intermediate', 'advanced', 'expert'] as $lvl): ?>
                                                            <option value="<?= $lvl; ?>" <?= $sk['proficiency'] === $lvl ? 'selected' : ''; ?>>
                                                                <?= ucfirst($lvl); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="submit" class="btn btn-sm btn-soft-primary">Save</button>
                                                </form>
                                            </td>
                                            <td class="text-end">
                                                <form method="POST" action="<?= e(BASE_URL); ?>/seeker/profile.php" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                    <input type="hidden" name="action" value="delete_skill">
                                                    <input type="hidden" name="seeker_skill_id" value="<?= (int) $sk['seeker_skill_id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<!-- Add / Edit Education Modal -->
<div class="modal fade" id="educationModal" tabindex="-1" aria-labelledby="educationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form method="POST" action="<?= e(BASE_URL); ?>/seeker/profile.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                <input type="hidden" name="action" value="save_education">
                <input type="hidden" name="edu_id" id="eduIdInput" value="0">

                <div class="modal-header border-bottom-0">
                    <h2 class="modal-title h5 fw-bold" id="educationModalLabel">Add Education</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-0">
                    <div class="mb-3">
                        <label for="eduDegree" class="form-label small fw-semibold">Degree / Qualification <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="eduDegree" name="degree" placeholder="e.g. B.Tech, BCA, MBA" required>
                    </div>
                    <div class="mb-3">
                        <label for="eduInstitution" class="form-label small fw-semibold">Institution <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="eduInstitution" name="institution" placeholder="University or College Name" required>
                    </div>
                    <div class="mb-3">
                        <label for="eduField" class="form-label small fw-semibold">Field of Study</label>
                        <input type="text" class="form-control" id="eduField" name="field_of_study" placeholder="e.g. Computer Science">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label for="eduStart" class="form-label small fw-semibold">Start Year <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="eduStart" name="start_year" min="1950" max="<?= (int) date('Y') + 1; ?>" required>
                        </div>
                        <div class="col-6">
                            <label for="eduEnd" class="form-label small fw-semibold">End Year</label>
                            <input type="number" class="form-control" id="eduEnd" name="end_year" min="1950" max="<?= (int) date('Y') + 10; ?>" placeholder="Leave blank if current">
                        </div>
                    </div>
                    <div>
                        <label for="eduGrade" class="form-label small fw-semibold">Grade / CGPA / Percentage</label>
                        <input type="text" class="form-control" id="eduGrade" name="grade" placeholder="e.g. 8.5 CGPA">
                    </div>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Save Education</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add / Edit Experience Modal -->
<div class="modal fade" id="experienceModal" tabindex="-1" aria-labelledby="experienceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form method="POST" action="<?= e(BASE_URL); ?>/seeker/profile.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                <input type="hidden" name="action" value="save_experience">
                <input type="hidden" name="exp_id" id="expIdInput" value="0">

                <div class="modal-header border-bottom-0">
                    <h2 class="modal-title h5 fw-bold" id="experienceModalLabel">Add Work Experience</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-0">
                    <div class="mb-3">
                        <label for="expTitle" class="form-label small fw-semibold">Job Title <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="expTitle" name="job_title" placeholder="e.g. PHP Developer" required>
                    </div>
                    <div class="mb-3">
                        <label for="expCompany" class="form-label small fw-semibold">Company Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="expCompany" name="company_name" placeholder="e.g. NexusTech Solutions" required>
                    </div>
                    <div class="mb-3">
                        <label for="expLocation" class="form-label small fw-semibold">Location</label>
                        <input type="text" class="form-control" id="expLocation" name="location" placeholder="e.g. Bengaluru / Remote">
                    </div>
                    <div class="row g-3 mb-2">
                        <div class="col-6">
                            <label for="expStart" class="form-label small fw-semibold">Start Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="expStart" name="start_date" required>
                        </div>
                        <div class="col-6">
                            <label for="expEnd" class="form-label small fw-semibold">End Date</label>
                            <input type="date" class="form-control" id="expEnd" name="end_date">
                        </div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="expIsCurrent" name="is_current" value="1">
                        <label class="form-check-label small" for="expIsCurrent">I currently work here</label>
                    </div>
                    <div>
                        <label for="expDesc" class="form-label small fw-semibold">Role Summary</label>
                        <textarea class="form-control" id="expDesc" name="description" rows="3" maxlength="2000" placeholder="Key responsibilities and achievements..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Save Experience</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Education Modal Add/Edit Handler
    const eduLabel = document.getElementById('educationModalLabel');
    const eduId = document.getElementById('eduIdInput');
    const eduDegree = document.getElementById('eduDegree');
    const eduInst = document.getElementById('eduInstitution');
    const eduField = document.getElementById('eduField');
    const eduStart = document.getElementById('eduStart');
    const eduEnd = document.getElementById('eduEnd');
    const eduGrade = document.getElementById('eduGrade');

    document.getElementById('addEducationBtn')?.addEventListener('click', function () {
        eduLabel.textContent = 'Add Education';
        eduId.value = '0';
        eduDegree.value = '';
        eduInst.value = '';
        eduField.value = '';
        eduStart.value = '';
        eduEnd.value = '';
        eduGrade.value = '';
    });

    document.querySelectorAll('.edit-edu-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            eduLabel.textContent = 'Edit Education';
            eduId.value = btn.dataset.id || '0';
            eduDegree.value = btn.dataset.degree || '';
            eduInst.value = btn.dataset.institution || '';
            eduField.value = btn.dataset.field || '';
            eduStart.value = btn.dataset.start || '';
            eduEnd.value = btn.dataset.end || '';
            eduGrade.value = btn.dataset.grade || '';
        });
    });

    // Experience Modal Add/Edit Handler
    const expLabel = document.getElementById('experienceModalLabel');
    const expId = document.getElementById('expIdInput');
    const expTitle = document.getElementById('expTitle');
    const expComp = document.getElementById('expCompany');
    const expLoc = document.getElementById('expLocation');
    const expStart = document.getElementById('expStart');
    const expEnd = document.getElementById('expEnd');
    const expCur = document.getElementById('expIsCurrent');
    const expDesc = document.getElementById('expDesc');

    function syncExpEndDate() {
        if (!expCur || !expEnd) return;
        expEnd.disabled = expCur.checked;
        if (expCur.checked) expEnd.value = '';
    }
    expCur?.addEventListener('change', syncExpEndDate);

    document.getElementById('addExperienceBtn')?.addEventListener('click', function () {
        expLabel.textContent = 'Add Work Experience';
        expId.value = '0';
        expTitle.value = '';
        expComp.value = '';
        expLoc.value = '';
        expStart.value = '';
        expEnd.value = '';
        expCur.checked = false;
        expDesc.value = '';
        syncExpEndDate();
    });

    document.querySelectorAll('.edit-exp-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            expLabel.textContent = 'Edit Work Experience';
            expId.value = btn.dataset.id || '0';
            expTitle.value = btn.dataset.title || '';
            expComp.value = btn.dataset.company || '';
            expLoc.value = btn.dataset.location || '';
            expStart.value = btn.dataset.start || '';
            expEnd.value = btn.dataset.end || '';
            expCur.checked = btn.dataset.current === '1';
            expDesc.value = btn.dataset.description || '';
            syncExpEndDate();
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
