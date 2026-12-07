<?php
/**
 * Admin Manage CMS Pages (Protected)
 * Edit About, FAQ, Terms, Privacy content aur add/edit custom pages.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

ensure_default_cms_pages($pdo);

$coreSlugs = ['about-us', 'faq', 'privacy-policy', 'terms-conditions'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('admin/pages.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_page') {
        $pageId = filter_input(INPUT_POST, 'page_id', FILTER_VALIDATE_INT) ?: 0;
        $title = (string) sanitize($_POST['title'] ?? '');
        $slugInput = (string) sanitize($_POST['slug'] ?? '');
        $content = trim((string) ($_POST['content'] ?? ''));
        $status = strtolower((string) sanitize($_POST['status'] ?? 'published'));
        if (!in_array($status, ['published', 'draft'], true)) {
            $status = 'published';
        }

        if ($title === '' || mb_strlen($title) > 150) {
            $errors[] = 'Page title is required (max 150 characters).';
        }

        $slug = slugify_text($slugInput !== '' ? $slugInput : $title, 'page');
        if (mb_strlen($slug) > 150) {
            $slug = substr($slug, 0, 150);
        }

        if ($content === '') {
            $errors[] = 'Page content cannot be empty.';
        }

        if ($errors === []) {
            try {
                if ($pageId > 0) {
                    $stmt = $pdo->prepare(
                        'UPDATE pages SET title = :title, slug = :slug, content = :content, status = :status WHERE id = :id'
                    );
                    $stmt->execute([
                        ':title'   => $title,
                        ':slug'    => $slug,
                        ':content' => $content,
                        ':status'  => $status,
                        ':id'      => $pageId,
                    ]);
                    set_flash('success', 'Page "' . $title . '" updated successfully.');
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO pages (title, slug, content, status) VALUES (:title, :slug, :content, :status)'
                    );
                    $stmt->execute([
                        ':title'   => $title,
                        ':slug'    => $slug,
                        ':content' => $content,
                        ':status'  => $status,
                    ]);
                    set_flash('success', 'Page "' . $title . '" created successfully.');
                }
                redirect('admin/pages.php');
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    $errors[] = 'A page with this slug already exists.';
                } else {
                    error_log('Admin save page error: ' . $e->getMessage());
                    $errors[] = 'Unable to save page right now.';
                }
            }
        }
    } elseif ($action === 'delete_page') {
        $pageId = filter_input(INPUT_POST, 'page_id', FILTER_VALIDATE_INT) ?: 0;
        if ($pageId > 0) {
            $stmtCheck = $pdo->prepare('SELECT slug FROM pages WHERE id = :id LIMIT 1');
            $stmtCheck->execute([':id' => $pageId]);
            $slugVal = (string) $stmtCheck->fetchColumn();

            if (in_array($slugVal, $coreSlugs, true)) {
                set_flash('warning', 'Core portal pages (About, FAQ, Terms, Privacy) cannot be deleted.');
            } else {
                $stmtDel = $pdo->prepare('DELETE FROM pages WHERE id = :id');
                $stmtDel->execute([':id' => $pageId]);
                set_flash('info', 'Custom page deleted.');
            }
        }
        redirect('admin/pages.php');
    }
}

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT)
    ?: (($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_page')
        ? (filter_input(INPUT_POST, 'page_id', FILTER_VALIDATE_INT) ?: 0)
        : 0);
$isNewMode = isset($_GET['new']) && (string) $_GET['new'] === '1';

$editPage = null;
if ($editId > 0) {
    $stmtEdit = $pdo->prepare('SELECT * FROM pages WHERE id = :id LIMIT 1');
    $stmtEdit->execute([':id' => $editId]);
    $editPage = $stmtEdit->fetch() ?: null;
    if ($editPage === null) {
        set_flash('danger', 'Page not found.');
        redirect('admin/pages.php');
    }
} elseif ($isNewMode || ($_SERVER['REQUEST_METHOD'] === 'POST' && $errors !== [] && $editId === 0)) {
    $editPage = [
        'id'      => 0,
        'title'   => '',
        'slug'    => '',
        'content' => '',
        'status'  => 'published',
    ];
}

$pages = [];
if ($editPage === null) {
    try {
        $pages = $pdo->query('SELECT * FROM pages ORDER BY id ASC')->fetchAll();
    } catch (PDOException $e) {
        error_log('Admin list pages error: ' . $e->getMessage());
    }
}

$liveUrlForSlug = static function (string $slug): string {
    return match ($slug) {
        'about-us' => BASE_URL . '/about.php',
        'faq'      => BASE_URL . '/faq.php',
        default    => BASE_URL . '/page.php?slug=' . urlencode($slug),
    };
};

$pageTitle = $editPage !== null ? ((int) $editPage['id'] > 0 ? 'Edit Page' : 'Add Page') : 'Manage CMS Pages';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger shadow-sm" role="alert">
                <ul class="mb-0 small">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>

            <section class="col-lg-9">
                <?php if ($editPage !== null): ?>
                    <?php
                    $formVals = [
                        'id'      => (int) $editPage['id'],
                        'title'   => (string) ($_POST['title'] ?? $editPage['title']),
                        'slug'    => (string) ($_POST['slug'] ?? $editPage['slug']),
                        'content' => (string) ($_POST['content'] ?? $editPage['content']),
                        'status'  => (string) ($_POST['status'] ?? $editPage['status']),
                    ];
                    $isCore = in_array($formVals['slug'], $coreSlugs, true);
                    ?>
                    <div class="card portal-card p-4 p-md-5">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <div>
                                <h1 class="h3 fw-bold mb-1"><?= $formVals['id'] > 0 ? 'Edit Page' : 'Create New Page'; ?></h1>
                                <p class="text-secondary small mb-0">HTML formatting tags (&lt;p&gt;, &lt;h3&gt;, &lt;ul&gt;, &lt;li&gt;, &lt;strong&gt;, &lt;a&gt;) are supported.</p>
                            </div>
                            <a href="<?= e(BASE_URL); ?>/admin/pages.php" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-arrow-left me-1"></i> Back to Pages
                            </a>
                        </div>

                        <form method="POST" action="<?= e(BASE_URL); ?>/admin/pages.php<?= $formVals['id'] > 0 ? '?edit=' . $formVals['id'] : '?new=1'; ?>">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                            <input type="hidden" name="action" value="save_page">
                            <input type="hidden" name="page_id" value="<?= $formVals['id']; ?>">

                            <div class="row g-3 mb-3">
                                <div class="col-md-5">
                                    <label for="pageTitle" class="form-label small fw-semibold">Page Title <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="pageTitle" name="title" value="<?= e($formVals['title']); ?>" maxlength="150" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="pageSlug" class="form-label small fw-semibold">URL Slug</label>
                                    <input type="text" class="form-control <?= $isCore ? 'bg-light' : ''; ?>" id="pageSlug" name="slug"
                                           value="<?= e($formVals['slug']); ?>" maxlength="150" <?= $isCore ? 'readonly' : ''; ?>>
                                </div>
                                <div class="col-md-3">
                                    <label for="pageStatus" class="form-label small fw-semibold">Status</label>
                                    <select class="form-select" id="pageStatus" name="status">
                                        <option value="published" <?= $formVals['status'] === 'published' ? 'selected' : ''; ?>>Published</option>
                                        <option value="draft" <?= $formVals['status'] === 'draft' ? 'selected' : ''; ?>>Draft</option>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="pageContent" class="form-label small fw-semibold">Page Content <span class="text-danger">*</span></label>
                                <textarea class="form-control font-monospace small" id="pageContent" name="content" rows="12" required><?= e($formVals['content']); ?></textarea>
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-primary px-4 fw-semibold">Save Page</button>
                                <a href="<?= e(BASE_URL); ?>/admin/pages.php" class="btn btn-outline-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="card portal-card p-4 mb-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
                        <div>
                            <h1 class="h3 fw-bold mb-1">Manage CMS Pages</h1>
                            <p class="text-secondary small mb-0">
                                Edit About Us, FAQ, Terms &amp; Conditions, Privacy Policy, and custom pages.
                            </p>
                        </div>
                        <a href="<?= e(BASE_URL); ?>/admin/pages.php?new=1" class="btn btn-primary btn-sm">
                            <i class="bi bi-plus-lg me-1"></i> Add Custom Page
                        </a>
                    </div>

                    <div class="card portal-card p-4">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-secondary">
                                    <tr>
                                        <th>Title</th>
                                        <th>Slug</th>
                                        <th>Status</th>
                                        <th>Updated</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pages as $pg): ?>
                                        <?php
                                        $pid = (int) $pg['id'];
                                        $slugVal = (string) $pg['slug'];
                                        $isPublished = strtolower((string) $pg['status']) === 'published';
                                        $isCore = in_array($slugVal, $coreSlugs, true);
                                        ?>
                                        <tr>
                                            <td class="fw-semibold text-dark"><?= e((string) $pg['title']); ?></td>
                                            <td class="small text-secondary"><?= e($slugVal); ?></td>
                                            <td>
                                                <span class="badge rounded-pill <?= $isPublished ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis'; ?>">
                                                    <?= $isPublished ? 'Published' : 'Draft'; ?>
                                                </span>
                                            </td>
                                            <td class="small text-muted"><?= e(time_ago((string) $pg['updated_at'])); ?></td>
                                            <td class="text-end text-nowrap">
                                                <?php if ($isPublished): ?>
                                                    <a href="<?= e($liveUrlForSlug($slugVal)); ?>" target="_blank" class="btn btn-sm btn-soft-primary">View</a>
                                                <?php endif; ?>
                                                <a href="<?= e(BASE_URL); ?>/admin/pages.php?edit=<?= $pid; ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                                <?php if (!$isCore): ?>
                                                    <form method="POST" action="<?= e(BASE_URL); ?>/admin/pages.php" class="d-inline" onsubmit="return confirm('Delete this custom page?');">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                        <input type="hidden" name="action" value="delete_page">
                                                        <input type="hidden" name="page_id" value="<?= $pid; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
