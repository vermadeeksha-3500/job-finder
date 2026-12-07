<?php
/**
 * Shared Public CMS Page Renderer
 * Expects $cmsSlugs (array of slug strings) before including.
 */

ensure_default_cms_pages($pdo);

$slugCandidates = array_values(array_filter(
    array_map(static fn ($s): string => trim((string) $s), (array) ($cmsSlugs ?? [])),
    static fn (string $s): bool => $s !== ''
));

$cmsPage = null;
if ($slugCandidates !== []) {
    try {
        $placeholders = implode(', ', array_fill(0, count($slugCandidates), '?'));
        $stmt = $pdo->prepare(
            "SELECT * FROM pages WHERE slug IN ({$placeholders}) AND status = 'published' LIMIT 1"
        );
        foreach ($slugCandidates as $idx => $slugVal) {
            $stmt->bindValue($idx + 1, $slugVal, PDO::PARAM_STR);
        }
        $stmt->execute();
        $cmsPage = $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        error_log('Load CMS page error: ' . $e->getMessage());
    }
}

if ($cmsPage === null) {
    http_response_code(404);
}

$pageTitle = $cmsPage !== null ? (string) $cmsPage['title'] : 'Page Not Found';
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/navbar.php';
?>

<main class="py-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <?php if ($cmsPage === null): ?>
            <div class="card portal-card p-5 text-center my-4">
                <div class="text-primary fs-1 mb-3"><i class="bi bi-file-earmark-x"></i></div>
                <h1 class="h3 fw-bold mb-2">Page Not Found</h1>
                <p class="text-secondary mb-4">
                    The page you requested does not exist or is currently unpublished.
                </p>
                <div>
                    <a href="<?= e(BASE_URL); ?>/index.php" class="btn btn-primary">Back to Home</a>
                </div>
            </div>
        <?php else: ?>
            <div class="row justify-content-center">
                <div class="col-lg-9">
                    <nav aria-label="breadcrumb" class="mb-3">
                        <ol class="breadcrumb small mb-0">
                            <li class="breadcrumb-item"><a href="<?= e(BASE_URL); ?>/index.php">Home</a></li>
                            <li class="breadcrumb-item active" aria-current="page"><?= e((string) $cmsPage['title']); ?></li>
                        </ol>
                    </nav>

                    <article class="card portal-card p-4 p-md-5">
                        <header class="mb-4 pb-3 border-bottom border-secondary-subtle">
                            <h1 class="h2 fw-bold mb-2"><?= e((string) $cmsPage['title']); ?></h1>
                            <div class="small text-muted">
                                Last updated: <?= e(date('d M Y', strtotime((string) $cmsPage['updated_at']))); ?>
                            </div>
                        </header>

                        <div class="cms-content text-secondary lh-lg">
                            <?= sanitize_cms_html((string) $cmsPage['content']); ?>
                        </div>
                    </article>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require_once __DIR__ . '/footer.php'; ?>
