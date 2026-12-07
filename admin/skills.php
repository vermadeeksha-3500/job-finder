<?php
/**
 * Admin Manage Skills Page (Protected)
 * Full add, edit, delete aur search/pagination support for skills catalog.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$searchQuery = (string) sanitize($_GET['q'] ?? '');
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('admin/skills.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_skill') {
        $skillId = filter_input(INPUT_POST, 'skill_id', FILTER_VALIDATE_INT) ?: 0;
        $name = (string) sanitize($_POST['name'] ?? '');
        $slugInput = (string) sanitize($_POST['slug'] ?? '');

        if ($name === '' || mb_strlen($name) > 100) {
            set_flash('danger', 'Skill name is required (max 100 characters).');
            redirect('admin/skills.php');
        }

        $slug = slugify_text($slugInput !== '' ? $slugInput : $name, 'skill');
        if (mb_strlen($slug) > 120) {
            $slug = substr($slug, 0, 120);
        }

        try {
            if ($skillId > 0) {
                $stmt = $pdo->prepare('UPDATE skills SET name = :name, slug = :slug WHERE id = :id');
                $stmt->execute([
                    ':name' => $name,
                    ':slug' => $slug,
                    ':id'   => $skillId,
                ]);
                set_flash('success', 'Skill "' . $name . '" updated.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO skills (name, slug) VALUES (:name, :slug)');
                $stmt->execute([
                    ':name' => $name,
                    ':slug' => $slug,
                ]);
                set_flash('success', 'Skill "' . $name . '" added.');
            }
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                set_flash('danger', 'A skill with that name or slug already exists.');
            } else {
                error_log('Save skill error: ' . $e->getMessage());
                set_flash('danger', 'Unable to save skill right now.');
            }
        }
        redirect('admin/skills.php');
    } elseif ($action === 'delete_skill') {
        $skillId = filter_input(INPUT_POST, 'skill_id', FILTER_VALIDATE_INT) ?: 0;
        if ($skillId > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM skills WHERE id = :id');
                $stmt->execute([':id' => $skillId]);
                set_flash('info', 'Skill deleted.');
            } catch (PDOException $e) {
                error_log('Delete skill error: ' . $e->getMessage());
                set_flash('danger', 'Unable to delete skill.');
            }
        }
        redirect('admin/skills.php');
    }
}

$whereSql = '1 = 1';
$params = [];
if ($searchQuery !== '') {
    $escapedLike = '%' . addcslashes($searchQuery, '%_\\') . '%';
    $whereSql = '(s.name LIKE :q1 OR s.slug LIKE :q2)';
    $params[':q1'] = $escapedLike;
    $params[':q2'] = $escapedLike;
}

$totalItems = 0;
$skills = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM skills s WHERE {$whereSql}");
    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalItems = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalItems, $currentPage, ITEMS_PER_PAGE);

    if ($totalItems > 0) {
        $stmtList = $pdo->prepare(
            "SELECT s.*, COUNT(ss.id) AS seeker_count
             FROM skills s
             LEFT JOIN seeker_skills ss ON ss.skill_id = s.id
             WHERE {$whereSql}
             GROUP BY s.id
             ORDER BY s.name ASC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmtList->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmtList->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $stmtList->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmtList->execute();
        $skills = $stmtList->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Skills list error: ' . $e->getMessage());
}

$pageTitle = 'Manage Skills';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>

            <section class="col-lg-9">
                <div class="card portal-card p-4 mb-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-3">
                        <div>
                            <h1 class="h3 fw-bold mb-1">Manage Skills</h1>
                            <p class="text-secondary small mb-0">Add, edit, or delete master skills used by job seekers.</p>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" id="addSkillBtn" data-bs-toggle="modal" data-bs-target="#skillModal">
                            <i class="bi bi-plus-lg me-1"></i> Add Skill
                        </button>
                    </div>

                    <form method="GET" action="<?= e(BASE_URL); ?>/admin/skills.php" class="row g-2">
                        <div class="col-sm-9">
                            <input type="text" class="form-control form-control-sm" name="q" value="<?= e($searchQuery); ?>" placeholder="Search skill name or slug...">
                        </div>
                        <div class="col-sm-3 d-grid">
                            <button type="submit" class="btn btn-soft-primary btn-sm">Search</button>
                        </div>
                    </form>
                </div>

                <div class="card portal-card p-4">
                    <?php if ($skills === []): ?>
                        <p class="text-secondary text-center py-4 mb-0">No skills found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-secondary">
                                    <tr>
                                        <th>Skill Name</th>
                                        <th>Slug</th>
                                        <th>Seekers</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($skills as $sk): ?>
                                        <tr>
                                            <td class="fw-semibold text-dark"><?= e((string) $sk['name']); ?></td>
                                            <td class="small text-secondary"><?= e((string) $sk['slug']); ?></td>
                                            <td><span class="badge badge-soft-primary"><?= (int) $sk['seeker_count']; ?></span></td>
                                            <td class="text-end text-nowrap">
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary edit-skill-btn"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#skillModal"
                                                        data-id="<?= (int) $sk['id']; ?>"
                                                        data-name="<?= e((string) $sk['name']); ?>"
                                                        data-slug="<?= e((string) $sk['slug']); ?>">
                                                    Edit
                                                </button>
                                                <form method="POST" action="<?= e(BASE_URL); ?>/admin/skills.php" class="d-inline" onsubmit="return confirm('Delete this skill?');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                    <input type="hidden" name="action" value="delete_skill">
                                                    <input type="hidden" name="skill_id" value="<?= (int) $sk['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($pagination['html'] !== ''): ?>
                            <div class="mt-4"><?= $pagination['html']; ?></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<!-- Add / Edit Skill Modal -->
<div class="modal fade" id="skillModal" tabindex="-1" aria-labelledby="skillModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form method="POST" action="<?= e(BASE_URL); ?>/admin/skills.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                <input type="hidden" name="action" value="save_skill">
                <input type="hidden" name="skill_id" id="skillIdInput" value="0">

                <div class="modal-header border-bottom-0">
                    <h2 class="modal-title h5 fw-bold" id="skillModalLabel">Add Skill</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-0">
                    <div class="mb-3">
                        <label for="skillNameInput" class="form-label small fw-semibold">Skill Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="skillNameInput" name="name" maxlength="100" required>
                    </div>
                    <div>
                        <label for="skillSlugInput" class="form-label small fw-semibold">Slug <span class="text-muted fw-normal">(Optional, auto-generated)</span></label>
                        <input type="text" class="form-control" id="skillSlugInput" name="slug" maxlength="120" placeholder="e.g. php, react">
                    </div>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Save Skill</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const title = document.getElementById('skillModalLabel');
    const idIn = document.getElementById('skillIdInput');
    const nameIn = document.getElementById('skillNameInput');
    const slugIn = document.getElementById('skillSlugInput');

    document.getElementById('addSkillBtn')?.addEventListener('click', function () {
        title.textContent = 'Add Skill';
        idIn.value = '0';
        nameIn.value = '';
        slugIn.value = '';
    });

    document.querySelectorAll('.edit-skill-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            title.textContent = 'Edit Skill';
            idIn.value = btn.dataset.id || '0';
            nameIn.value = btn.dataset.name || '';
            slugIn.value = btn.dataset.slug || '';
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
