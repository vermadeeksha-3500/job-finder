<?php
/**
 * Job Seeker Saved Jobs Page (Protected)
 * Bookmarked jobs list with apply/view status aur remove option.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('seeker');

$userId = (int) ($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('seeker/saved-jobs.php');
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'remove_saved') {
        $savedId = filter_input(INPUT_POST, 'saved_id', FILTER_VALIDATE_INT) ?: 0;
        if ($savedId > 0) {
            try {
                $stmtDel = $pdo->prepare('DELETE FROM saved_jobs WHERE id = :id AND seeker_id = :seeker_id');
                $stmtDel->execute([
                    ':id'        => $savedId,
                    ':seeker_id' => $userId,
                ]);
                set_flash('info', 'Job removed from your saved list.');
            } catch (PDOException $e) {
                error_log('Remove saved job error: ' . $e->getMessage());
                set_flash('danger', 'Unable to remove saved job right now.');
            }
        }
        redirect('seeker/saved-jobs.php');
    }
}

$currentPage = max(1, (int) ($_GET['page'] ?? 1));
$totalSaved = 0;
$savedJobs = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM saved_jobs WHERE seeker_id = :seeker_id');
    $stmtCount->execute([':seeker_id' => $userId]);
    $totalSaved = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalSaved, $currentPage, ITEMS_PER_PAGE);

    if ($totalSaved > 0) {
        $stmtList = $pdo->prepare(
            'SELECT s.id AS saved_id, s.saved_at,
                    j.id AS job_id, j.title AS job_title, j.job_type, j.salary_min, j.salary_max,
                    j.status AS job_status, j.last_date,
                    co.id AS company_id, co.name AS company_name, co.logo AS company_logo,
                    loc.city, loc.state,
                    a.id AS application_id, a.status AS application_status
             FROM saved_jobs s
             INNER JOIN jobs j ON j.id = s.job_id
             INNER JOIN companies co ON co.id = j.company_id
             LEFT JOIN locations loc ON loc.id = j.location_id
             LEFT JOIN applications a ON a.job_id = j.id AND a.seeker_id = s.seeker_id
             WHERE s.seeker_id = :seeker_id
             ORDER BY s.saved_at DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmtList->bindValue(':seeker_id', $userId, PDO::PARAM_INT);
        $stmtList->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $stmtList->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmtList->execute();
        $savedJobs = $stmtList->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Saved jobs query error: ' . $e->getMessage());
}

$completion = get_seeker_profile_completion($pdo, $userId);

$pageTitle = 'Saved Jobs';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/seeker_sidebar.php'; ?>

            <section class="col-lg-9">
                <div class="card portal-card p-4 mb-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                    <div>
                        <h1 class="h3 fw-bold mb-1">Saved Jobs</h1>
                        <p class="text-secondary small mb-0">
                            Positions you bookmarked to review or apply to later.
                        </p>
                    </div>
                    <span class="badge badge-soft-primary fs-6">
                        <?= e(number_format($totalSaved)); ?> Saved
                    </span>
                </div>

                <?php if ($savedJobs === []): ?>
                    <div class="card portal-card p-5 text-center">
                        <div class="text-primary fs-1 mb-3"><i class="bi bi-bookmark"></i></div>
                        <h2 class="h5 fw-semibold mb-2">No saved jobs yet</h2>
                        <p class="text-secondary small mb-4">
                            Bookmark interesting roles while browsing so you can easily revisit them later.
                        </p>
                        <div>
                            <a href="<?= e(BASE_URL); ?>/jobs.php" class="btn btn-primary btn-sm">Browse Jobs</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($savedJobs as $item): ?>
                            <?php
                            $city = trim((string) ($item['city'] ?? ''));
                            $state = trim((string) ($item['state'] ?? ''));
                            $locText = $city !== '' ? ($state !== '' && strcasecmp($city, 'Remote') !== 0 ? $city . ', ' . $state : $city) : 'Location flexible';
                            $salaryText = format_job_salary(
                                isset($item['salary_min']) ? (int) $item['salary_min'] : null,
                                isset($item['salary_max']) ? (int) $item['salary_max'] : null
                            );
                            $isExpired = !empty($item['last_date']) && strtotime((string) $item['last_date']) < strtotime(date('Y-m-d'));
                            $isJobOpen = strtolower((string) $item['job_status']) === 'open' && !$isExpired;
                            $alreadyApplied = !empty($item['application_id']);
                            ?>
                            <article class="card portal-card p-4">
                                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                                    <div class="d-flex align-items-start gap-3 min-w-0">
                                        <?= render_company_logo((string) $item['company_name'], isset($item['company_logo']) ? (string) $item['company_logo'] : null); ?>
                                        <div class="min-w-0">
                                            <h2 class="h6 fw-bold mb-1">
                                                <a href="<?= e(BASE_URL); ?>/job-details.php?id=<?= (int) $item['job_id']; ?>" class="text-dark">
                                                    <?= e((string) $item['job_title']); ?>
                                                </a>
                                            </h2>
                                            <div class="small text-secondary mb-2">
                                                <a href="<?= e(BASE_URL); ?>/company.php?id=<?= (int) $item['company_id']; ?>" class="fw-medium text-secondary">
                                                    <?= e((string) $item['company_name']); ?>
                                                </a>
                                                <span class="mx-2">&bull;</span>
                                                <span><i class="bi bi-geo-alt text-primary me-1"></i><?= e($locText); ?></span>
                                                <span class="mx-2">&bull;</span>
                                                <span><?= e($salaryText); ?></span>
                                            </div>
                                            <div class="small text-muted">
                                                <i class="bi bi-bookmark-check me-1"></i>
                                                Saved <?= e(time_ago((string) $item['saved_at'])); ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
                                        <?php if ($alreadyApplied): ?>
                                            <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle rounded-pill px-3 py-2">
                                                Already applied
                                            </span>
                                        <?php elseif ($isJobOpen): ?>
                                            <a href="<?= e(BASE_URL); ?>/seeker/apply.php?job_id=<?= (int) $item['job_id']; ?>" class="btn btn-sm btn-primary">
                                                Apply Now
                                            </a>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary-emphasis rounded-pill px-3 py-2">
                                                Closed
                                            </span>
                                        <?php endif; ?>

                                        <a href="<?= e(BASE_URL); ?>/job-details.php?id=<?= (int) $item['job_id']; ?>" class="btn btn-sm btn-soft-primary">
                                            Details
                                        </a>

                                        <form method="POST" action="<?= e(BASE_URL); ?>/seeker/saved-jobs.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                            <input type="hidden" name="action" value="remove_saved">
                                            <input type="hidden" name="saved_id" value="<?= (int) $item['saved_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Remove from saved jobs">
                                                <i class="bi bi-trash"></i> Remove
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($pagination['html'] !== ''): ?>
                        <div class="mt-4">
                            <?= $pagination['html']; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
