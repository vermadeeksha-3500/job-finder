<?php
/**
 * Admin Contact Messages Page (Protected)
 * View, search, mark read/replied aur delete contact inquiries.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$searchQuery = (string) sanitize($_GET['q'] ?? '');
$allowedStatuses = ['new', 'read', 'replied'];
$statusFilter = strtolower((string) sanitize($_GET['status'] ?? ''));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

$returnQuery = http_build_query(array_filter([
    'q'      => $searchQuery !== '' ? $searchQuery : null,
    'status' => $statusFilter !== '' ? $statusFilter : null,
    'page'   => $currentPage > 1 ? $currentPage : null,
], static fn ($v): bool => $v !== null));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postReturn = trim((string) ($_POST['return_query'] ?? ''));
    $redirectBack = 'admin/contact-messages.php' . ($postReturn !== '' ? '?' . ltrim($postReturn, '?') : '');

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect($redirectBack);
    }

    $action = (string) ($_POST['action'] ?? '');
    $msgId = filter_input(INPUT_POST, 'message_id', FILTER_VALIDATE_INT) ?: 0;

    if ($msgId > 0) {
        try {
            if (in_array($action, ['mark_new', 'mark_read', 'mark_replied'], true)) {
                $newStatus = str_replace('mark_', '', $action);
                $stmt = $pdo->prepare('UPDATE contact_messages SET status = :status WHERE id = :id');
                $stmt->execute([':status' => $newStatus, ':id' => $msgId]);
                set_flash('success', 'Message marked as ' . ucfirst($newStatus) . '.');
            } elseif ($action === 'delete_message') {
                $stmt = $pdo->prepare('DELETE FROM contact_messages WHERE id = :id');
                $stmt->execute([':id' => $msgId]);
                set_flash('info', 'Contact message deleted.');
            }
        } catch (PDOException $e) {
            error_log('Contact message action error: ' . $e->getMessage());
            set_flash('danger', 'Unable to update message right now.');
        }
    }

    redirect($redirectBack);
}

$conditions = ['1 = 1'];
$params = [];
if ($searchQuery !== '') {
    $escapedLike = '%' . addcslashes($searchQuery, '%_\\') . '%';
    $conditions[] = '(name LIKE :q1 OR email LIKE :q2 OR subject LIKE :q3 OR message LIKE :q4)';
    $params[':q1'] = $escapedLike;
    $params[':q2'] = $escapedLike;
    $params[':q3'] = $escapedLike;
    $params[':q4'] = $escapedLike;
}
if ($statusFilter !== '') {
    $conditions[] = 'status = :status';
    $params[':status'] = $statusFilter;
}

$whereSql = implode(' AND ', $conditions);
$totalMessages = 0;
$messages = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM contact_messages WHERE {$whereSql}");
    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalMessages = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalMessages, $currentPage, ITEMS_PER_PAGE);

    if ($totalMessages > 0) {
        $stmtList = $pdo->prepare(
            "SELECT * FROM contact_messages
             WHERE {$whereSql}
             ORDER BY (status = 'new') DESC, created_at DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmtList->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmtList->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $stmtList->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmtList->execute();
        $messages = $stmtList->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Contact messages list error: ' . $e->getMessage());
}

$pageTitle = 'Contact Messages';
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
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                        <div>
                            <h1 class="h3 fw-bold mb-1">Contact Messages</h1>
                            <p class="text-secondary small mb-0">Review inquiries submitted via the public Contact Us form.</p>
                        </div>
                        <span class="badge badge-soft-primary fs-6">
                            <?= e(number_format($totalMessages)); ?> Messages
                        </span>
                    </div>

                    <form method="GET" action="<?= e(BASE_URL); ?>/admin/contact-messages.php" class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label for="msgSearch" class="form-label small fw-semibold">Search</label>
                            <input type="text" class="form-control form-control-sm" id="msgSearch" name="q"
                                   value="<?= e($searchQuery); ?>" placeholder="Name, email, subject, or message...">
                        </div>
                        <div class="col-md-4">
                            <label for="msgStatus" class="form-label small fw-semibold">Status</label>
                            <select class="form-select form-select-sm" id="msgStatus" name="status">
                                <option value="">All Statuses</option>
                                <option value="new" <?= $statusFilter === 'new' ? 'selected' : ''; ?>>New</option>
                                <option value="read" <?= $statusFilter === 'read' ? 'selected' : ''; ?>>Read</option>
                                <option value="replied" <?= $statusFilter === 'replied' ? 'selected' : ''; ?>>Replied</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-grid">
                            <button type="submit" class="btn btn-primary btn-sm py-2 fw-semibold">Filter</button>
                        </div>
                    </form>
                </div>

                <?php if ($messages === []): ?>
                    <div class="card portal-card p-5 text-center text-secondary">
                        <div class="text-primary fs-1 mb-2"><i class="bi bi-envelope"></i></div>
                        <h2 class="h5 fw-semibold mb-1">No messages found</h2>
                        <p class="small mb-0">No contact inquiries match your current filter.</p>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($messages as $msg): ?>
                            <?php
                            $mid = (int) $msg['id'];
                            $st = strtolower((string) $msg['status']);
                            $badgeClass = match ($st) {
                                'new'     => 'bg-primary text-white',
                                'replied' => 'bg-success-subtle text-success-emphasis',
                                default   => 'bg-secondary-subtle text-secondary-emphasis',
                            };
                            ?>
                            <article class="card portal-card p-4">
                                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3 mb-2">
                                    <div>
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                            <span class="badge rounded-pill <?= $badgeClass; ?>"><?= e(ucfirst($st)); ?></span>
                                            <h2 class="h6 fw-bold mb-0"><?= e((string) $msg['subject']); ?></h2>
                                        </div>
                                        <div class="small text-secondary">
                                            <strong><?= e((string) $msg['name']); ?></strong>
                                            (<a href="mailto:<?= e((string) $msg['email']); ?>"><?= e((string) $msg['email']); ?></a>)
                                            <span class="mx-1">&bull;</span>
                                            <span><?= e(time_ago((string) $msg['created_at'])); ?></span>
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap gap-1 flex-shrink-0">
                                        <?php if ($st !== 'read'): ?>
                                            <form method="POST" action="<?= e(BASE_URL); ?>/admin/contact-messages.php" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                <input type="hidden" name="action" value="mark_read">
                                                <input type="hidden" name="message_id" value="<?= $mid; ?>">
                                                <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary">Mark Read</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($st !== 'replied'): ?>
                                            <form method="POST" action="<?= e(BASE_URL); ?>/admin/contact-messages.php" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                <input type="hidden" name="action" value="mark_replied">
                                                <input type="hidden" name="message_id" value="<?= $mid; ?>">
                                                <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-success">Mark Replied</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" action="<?= e(BASE_URL); ?>/admin/contact-messages.php" class="d-inline" onsubmit="return confirm('Delete this message?');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                            <input type="hidden" name="action" value="delete_message">
                                            <input type="hidden" name="message_id" value="<?= $mid; ?>">
                                            <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </div>
                                </div>

                                <p class="small text-secondary mb-0 pt-2 border-top border-secondary-subtle" style="white-space: pre-line;">
                                    <?= e((string) $msg['message']); ?>
                                </p>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($pagination['html'] !== ''): ?>
                        <div class="mt-4"><?= $pagination['html']; ?></div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
