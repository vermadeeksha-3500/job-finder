<?php
/**
 * Job Seeker Notifications Page (Protected)
 * Read/Unread filter, single read/unread toggle, mark all read aur delete support.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('seeker');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$filter = strtolower((string) sanitize($_GET['filter'] ?? 'all'));
if (!in_array($filter, ['all', 'unread', 'read'], true)) {
    $filter = 'all';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('seeker/notifications.php');
    }

    $action = (string) ($_POST['action'] ?? '');
    $notifId = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT) ?: 0;
    $returnFilter = in_array((string) ($_POST['filter'] ?? 'all'), ['all', 'unread', 'read'], true)
        ? (string) $_POST['filter']
        : 'all';

    try {
        if ($action === 'mark_read' && $notifId > 0) {
            $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :user_id');
            $stmt->execute([':id' => $notifId, ':user_id' => $userId]);
            set_flash('info', 'Notification marked as read.');
        } elseif ($action === 'mark_unread' && $notifId > 0) {
            $stmt = $pdo->prepare('UPDATE notifications SET is_read = 0 WHERE id = :id AND user_id = :user_id');
            $stmt->execute([':id' => $notifId, ':user_id' => $userId]);
            set_flash('info', 'Notification marked as unread.');
        } elseif ($action === 'mark_all_read') {
            $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :user_id AND is_read = 0');
            $stmt->execute([':user_id' => $userId]);
            set_flash('success', 'All notifications marked as read.');
        } elseif ($action === 'delete_notification' && $notifId > 0) {
            $stmt = $pdo->prepare('DELETE FROM notifications WHERE id = :id AND user_id = :user_id');
            $stmt->execute([':id' => $notifId, ':user_id' => $userId]);
            set_flash('info', 'Notification deleted.');
        }
    } catch (PDOException $e) {
        error_log('Notification action error: ' . $e->getMessage());
        set_flash('danger', 'Unable to update notification right now.');
    }

    $suffix = $returnFilter !== 'all' ? '?filter=' . urlencode($returnFilter) : '';
    redirect('seeker/notifications.php' . $suffix);
}

$currentPage = max(1, (int) ($_GET['page'] ?? 1));
$unreadCount = 0;
$totalFiltered = 0;
$notifications = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $stmtUnread = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0');
    $stmtUnread->execute([':user_id' => $userId]);
    $unreadCount = (int) $stmtUnread->fetchColumn();

    $whereSql = 'user_id = :user_id';
    if ($filter === 'unread') {
        $whereSql .= ' AND is_read = 0';
    } elseif ($filter === 'read') {
        $whereSql .= ' AND is_read = 1';
    }

    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE {$whereSql}");
    $stmtCount->execute([':user_id' => $userId]);
    $totalFiltered = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalFiltered, $currentPage, ITEMS_PER_PAGE);

    if ($totalFiltered > 0) {
        $stmtList = $pdo->prepare(
            "SELECT * FROM notifications
             WHERE {$whereSql}
             ORDER BY is_read ASC, created_at DESC
             LIMIT :limit OFFSET :offset"
        );
        $stmtList->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmtList->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $stmtList->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmtList->execute();
        $notifications = $stmtList->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Notifications query error: ' . $e->getMessage());
}

$completion = get_seeker_profile_completion($pdo, $userId);

$pageTitle = 'Notifications';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/seeker_sidebar.php'; ?>

            <section class="col-lg-9">
                <div class="card portal-card p-4 mb-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-3">
                        <div>
                            <h1 class="h3 fw-bold mb-1">Notifications</h1>
                            <p class="text-secondary small mb-0">
                                Stay updated on application status changes and employer activity.
                            </p>
                        </div>

                        <?php if ($unreadCount > 0): ?>
                            <form method="POST" action="<?= e(BASE_URL); ?>/seeker/notifications.php">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                <input type="hidden" name="action" value="mark_all_read">
                                <input type="hidden" name="filter" value="<?= e($filter); ?>">
                                <button type="submit" class="btn btn-soft-primary btn-sm fw-semibold">
                                    <i class="bi bi-check2-all me-1"></i> Mark All as Read (<?= $unreadCount; ?>)
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= e(BASE_URL); ?>/seeker/notifications.php"
                           class="btn btn-sm <?= $filter === 'all' ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                            All
                        </a>
                        <a href="<?= e(BASE_URL); ?>/seeker/notifications.php?filter=unread"
                           class="btn btn-sm <?= $filter === 'unread' ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                            Unread <?= $unreadCount > 0 ? '(' . $unreadCount . ')' : ''; ?>
                        </a>
                        <a href="<?= e(BASE_URL); ?>/seeker/notifications.php?filter=read"
                           class="btn btn-sm <?= $filter === 'read' ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                            Read
                        </a>
                    </div>
                </div>

                <?php if ($notifications === []): ?>
                    <div class="card portal-card p-5 text-center">
                        <div class="text-primary fs-1 mb-3"><i class="bi bi-bell"></i></div>
                        <h2 class="h5 fw-semibold mb-2">No notifications found</h2>
                        <p class="text-secondary small mb-0">
                            <?= $filter === 'unread' ? 'You are all caught up with zero unread notifications.' : 'Notifications about your job applications will appear here.'; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($notifications as $notif): ?>
                            <?php
                            $isRead = (int) $notif['is_read'] === 1;
                            $rawLink = trim((string) ($notif['link'] ?? ''));
                            $safeLink = ($rawLink !== '' && (str_starts_with($rawLink, BASE_URL . '/') || preg_match('#^https?://#i', $rawLink)))
                                ? $rawLink
                                : '';
                            ?>
                            <article class="card portal-card p-4 <?= $isRead ? '' : 'border-primary border-opacity-50 bg-primary bg-opacity-10'; ?>">
                                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
                                    <div>
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                            <?php if (!$isRead): ?>
                                                <span class="badge bg-primary rounded-pill">Unread</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary-emphasis rounded-pill">Read</span>
                                            <?php endif; ?>
                                            <h2 class="h6 fw-bold mb-0"><?= e((string) $notif['title']); ?></h2>
                                        </div>
                                        <p class="small text-secondary mb-2"><?= e((string) $notif['message']); ?></p>
                                        <div class="small text-muted">
                                            <i class="bi bi-clock me-1"></i><?= e(time_ago((string) $notif['created_at'])); ?>
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                                        <?php if ($safeLink !== ''): ?>
                                            <a href="<?= e($safeLink); ?>" class="btn btn-sm btn-soft-primary">View</a>
                                        <?php endif; ?>

                                        <form method="POST" action="<?= e(BASE_URL); ?>/seeker/notifications.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                            <input type="hidden" name="notification_id" value="<?= (int) $notif['id']; ?>">
                                            <input type="hidden" name="filter" value="<?= e($filter); ?>">
                                            <input type="hidden" name="action" value="<?= $isRead ? 'mark_unread' : 'mark_read'; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">
                                                <?= $isRead ? 'Mark Unread' : 'Mark Read'; ?>
                                            </button>
                                        </form>

                                        <form method="POST" action="<?= e(BASE_URL); ?>/seeker/notifications.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                            <input type="hidden" name="notification_id" value="<?= (int) $notif['id']; ?>">
                                            <input type="hidden" name="filter" value="<?= e($filter); ?>">
                                            <input type="hidden" name="action" value="delete_notification">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete notification">
                                                <i class="bi bi-trash"></i>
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
