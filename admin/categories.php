<?php
/**
 * Admin Manage Categories Page (Protected)
 * Full add, edit, delete aur search/pagination support for job categories.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$searchQuery = (string) sanitize($_GET['q'] ?? '');
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('admin/categories.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_category') {
        $catId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT) ?: 0;
        $name = (string) sanitize($_POST['name'] ?? '');
        $slugInput = (string) sanitize($_POST['slug'] ?? '');
        $icon = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) sanitize($_POST['icon'] ?? 'bi-briefcase')) ?: 'bi-briefcase';
        $status = ((string) ($_POST['status'] ?? '1')) === '1' ? 1 : 0;

        if ($name === '' || mb_strlen($name) > 100) {
            set_flash('danger', 'Category name is required (max 100 characters).');
            redirect('admin/categories.php');
        }

        $slug = slugify_text($slugInput !== '' ? $slugInput : $name, 'category');
        if (mb_strlen($slug) > 120) {
            $slug = substr($slug, 0, 120);
        }

        try {
            if ($catId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE categories SET name = :name, slug = :slug, icon = :icon, status = :status WHERE id = :id'
                );
                $stmt->execute([
                    ':name'   => $name,
                    ':slug'   => $slug,
                    ':icon'   => $icon,
                    ':status' => $status,
                    ':id'     => $catId,
                ]);
                set_flash('success', 'Category "' . $name . '" updated.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO categories (name, slug, icon, status) VALUES (:name, :slug, :icon, :status)'
                );
                $stmt->execute([
                    ':name'   => $name,
                    ':slug'   => $slug,
                    ':icon'   => $icon,
                    ':status' => $status,
                ]);
                set_flash('success', 'Category "' . $name . '" added.');
            }
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                set_flash('danger', 'A category with that slug already exists.');
            } else {
                error_log('Save category error: ' . $e->getMessage());
                set_flash('danger', 'Unable to save category right now.');
            }
        }
        redirect('admin/categories.php');
    } elseif ($action === 'delete_category') {
        $catId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT) ?: 0;
        if ($catId > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM categories WHERE id = :id');
                $stmt->execute([':id' => $catId]);
                set_flash('info', 'Category deleted.');
            } catch (PDOException $e) {
                error_log('Delete category error: ' . $e->getMessage());
                set_flash('danger', 'Unable to delete category.');
            }
        }
        redirect('admin/categories.php');
    }
}

$whereSql = '1 = 1';
$params = [];
if ($searchQuery !== '') {
    $escapedLike = '%' . addcslashes($searchQuery, '%_\\') . '%';
    $whereSql = '(c.name LIKE :q1 OR c.slug LIKE :q2)';
    $params[':q1'] = $escapedLike;
    $params[':q2'] = $escapedLike;
}

$totalItems = 0;
$categories = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM categories c WHERE {$whereSql}");
    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalItems = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalItems, $currentPage, ITEMS_PER_PAGE);

    if ($totalItems > 0) {
        $stmtList = $pdo->prepare(
            "SELECT c.*, COUNT(j.id) AS job_count
             FROM categories c
             LEFT JOIN jobs j ON j.category_id = c.id
             WHERE {$whereSql}
             GROUP BY c.id
             ORDER BY c.name ASC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmtList->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmtList->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $stmtList->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmtList->execute();
        $categories = $stmtList->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Categories list error: ' . $e->getMessage());
}

$pageTitle = 'Manage Categories';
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
                            <h1 class="h3 fw-bold mb-1">Manage Categories</h1>
                            <p class="text-secondary small mb-0">Add, edit, or delete job categories and icons.</p>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" id="addCategoryBtn" data-bs-toggle="modal" data-bs-target="#categoryModal">
                            <i class="bi bi-plus-lg me-1"></i> Add Category
                        </button>
                    </div>

                    <form method="GET" action="<?= e(BASE_URL); ?>/admin/categories.php" class="row g-2">
                        <div class="col-sm-9">
                            <input type="text" class="form-control form-control-sm" name="q" value="<?= e($searchQuery); ?>" placeholder="Search category name or slug...">
                        </div>
                        <div class="col-sm-3 d-grid">
                            <button type="submit" class="btn btn-soft-primary btn-sm">Search</button>
                        </div>
                    </form>
                </div>

                <div class="card portal-card p-4">
                    <?php if ($categories === []): ?>
                        <p class="text-secondary text-center py-4 mb-0">No categories found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-secondary">
                                    <tr>
                                        <th>Category</th>
                                        <th>Slug</th>
                                        <th>Jobs</th>
                                        <th>Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($categories as $cat): ?>
                                        <?php $iconCls = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($cat['icon'] ?? 'bi-briefcase')) ?: 'bi-briefcase'; ?>
                                        <tr>
                                            <td class="fw-semibold text-dark">
                                                <i class="bi <?= e($iconCls); ?> text-primary me-2"></i><?= e((string) $cat['name']); ?>
                                            </td>
                                            <td class="small text-secondary"><?= e((string) $cat['slug']); ?></td>
                                            <td><span class="badge badge-soft-primary"><?= (int) $cat['job_count']; ?></span></td>
                                            <td>
                                                <span class="badge rounded-pill <?= (int) $cat['status'] === 1 ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis'; ?>">
                                                    <?= (int) $cat['status'] === 1 ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary edit-cat-btn"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#categoryModal"
                                                        data-id="<?= (int) $cat['id']; ?>"
                                                        data-name="<?= e((string) $cat['name']); ?>"
                                                        data-slug="<?= e((string) $cat['slug']); ?>"
                                                        data-icon="<?= e($iconCls); ?>"
                                                        data-status="<?= (int) $cat['status']; ?>">
                                                    Edit
                                                </button>
                                                <form method="POST" action="<?= e(BASE_URL); ?>/admin/categories.php" class="d-inline" onsubmit="return confirm('Delete this category?');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                    <input type="hidden" name="action" value="delete_category">
                                                    <input type="hidden" name="category_id" value="<?= (int) $cat['id']; ?>">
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

<!-- Add / Edit Category Modal -->
<div class="modal fade" id="categoryModal" tabindex="-1" aria-labelledby="categoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form method="POST" action="<?= e(BASE_URL); ?>/admin/categories.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                <input type="hidden" name="action" value="save_category">
                <input type="hidden" name="category_id" id="catIdInput" value="0">

                <div class="modal-header border-bottom-0">
                    <h2 class="modal-title h5 fw-bold" id="categoryModalLabel">Add Category</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-0">
                    <div class="mb-3">
                        <label for="catNameInput" class="form-label small fw-semibold">Category Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="catNameInput" name="name" maxlength="100" required>
                    </div>
                    <div class="mb-3">
                        <label for="catSlugInput" class="form-label small fw-semibold">Slug <span class="text-muted fw-normal">(Optional, auto-generated)</span></label>
                        <input type="text" class="form-control" id="catSlugInput" name="slug" maxlength="120" placeholder="e.g. it-software">
                    </div>
                    <div class="row g-3">
                        <div class="col-6">
                            <label for="catIconInput" class="form-label small fw-semibold">Bootstrap Icon</label>
                            <input type="text" class="form-control" id="catIconInput" name="icon" value="bi-briefcase" maxlength="80">
                        </div>
                        <div class="col-6">
                            <label for="catStatusInput" class="form-label small fw-semibold">Status</label>
                            <select class="form-select" id="catStatusInput" name="status">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Save Category</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const title = document.getElementById('categoryModalLabel');
    const idIn = document.getElementById('catIdInput');
    const nameIn = document.getElementById('catNameInput');
    const slugIn = document.getElementById('catSlugInput');
    const iconIn = document.getElementById('catIconInput');
    const statusIn = document.getElementById('catStatusInput');

    document.getElementById('addCategoryBtn')?.addEventListener('click', function () {
        title.textContent = 'Add Category';
        idIn.value = '0';
        nameIn.value = '';
        slugIn.value = '';
        iconIn.value = 'bi-briefcase';
        statusIn.value = '1';
    });

    document.querySelectorAll('.edit-cat-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            title.textContent = 'Edit Category';
            idIn.value = btn.dataset.id || '0';
            nameIn.value = btn.dataset.name || '';
            slugIn.value = btn.dataset.slug || '';
            iconIn.value = btn.dataset.icon || 'bi-briefcase';
            statusIn.value = btn.dataset.status || '1';
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
