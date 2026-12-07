<?php
/**
 * Shared Admin User Management Controller (Seekers & Employers)
 * Search, status filter, approve ('active'), block ('suspended'), delete aur pagination handle karta hai.
 *
 * Expects $managedRole = 'seeker' | 'employer' before including.
 */

if (!isset($managedRole) || !in_array($managedRole, ['seeker', 'employer'], true)) {
    throw new InvalidArgumentException('Invalid managedRole specified.');
}

$isEmployerView = ($managedRole === 'employer');
$pageRoute = $isEmployerView ? 'admin/manage-employers.php' : 'admin/manage-seekers.php';
$entityPlural = $isEmployerView ? 'Employers' : 'Job Seekers';
$entitySingular = $isEmployerView ? 'Employer' : 'Job Seeker';

$searchQuery = (string) sanitize($_GET['q'] ?? '');
$allowedStatuses = ['active', 'inactive', 'suspended'];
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
$redirectBack = $pageRoute . ($returnQuery !== '' ? '?' . $returnQuery : '');

// -----------------------------------------------------------------------------
// POST Actions: Approve ('active'), Block ('suspended'), Delete
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postReturnQuery = trim((string) ($_POST['return_query'] ?? ''));
    $postRedirect = $pageRoute . ($postReturnQuery !== '' ? '?' . ltrim($postReturnQuery, '?') : '');

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect($postRedirect);
    }

    $action = (string) ($_POST['action'] ?? '');
    $targetUserId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT) ?: 0;

    if ($targetUserId <= 0) {
        set_flash('danger', 'Invalid user selected.');
        redirect($postRedirect);
    }

    try {
        $stmtCheck = $pdo->prepare('SELECT id, name, status FROM users WHERE id = :id AND role = :role LIMIT 1');
        $stmtCheck->execute([
            ':id'   => $targetUserId,
            ':role' => $managedRole,
        ]);
        $targetUser = $stmtCheck->fetch();

        if (!$targetUser) {
            set_flash('danger', $entitySingular . ' account not found.');
            redirect($postRedirect);
        }

        if ($action === 'approve') {
            $stmtUpd = $pdo->prepare("UPDATE users SET status = 'active' WHERE id = :id AND role = :role");
            $stmtUpd->execute([':id' => $targetUserId, ':role' => $managedRole]);
            set_flash('success', $entitySingular . ' "' . (string) $targetUser['name'] . '" has been approved (Active).');
        } elseif ($action === 'block') {
            $stmtUpd = $pdo->prepare("UPDATE users SET status = 'suspended' WHERE id = :id AND role = :role");
            $stmtUpd->execute([':id' => $targetUserId, ':role' => $managedRole]);
            set_flash('warning', $entitySingular . ' "' . (string) $targetUser['name'] . '" has been blocked.');
        } elseif ($action === 'delete') {
            $stmtDel = $pdo->prepare('DELETE FROM users WHERE id = :id AND role = :role');
            $stmtDel->execute([':id' => $targetUserId, ':role' => $managedRole]);
            set_flash('info', $entitySingular . ' "' . (string) $targetUser['name'] . '" has been deleted.');
        }
    } catch (PDOException $e) {
        error_log('Admin manage ' . $managedRole . ' error: ' . $e->getMessage());
        set_flash('danger', 'Unable to complete action right now.');
    }

    redirect($postRedirect);
}

// -----------------------------------------------------------------------------
// Build Search & Filter Query
// -----------------------------------------------------------------------------
$conditions = ['u.role = :role'];
$params = [':role' => $managedRole];

if ($searchQuery !== '') {
    $escapedLike = '%' . addcslashes($searchQuery, '%_\\') . '%';
    if ($isEmployerView) {
        $conditions[] = '(u.name LIKE :q1 OR u.email LIKE :q2 OR u.mobile LIKE :q3 OR co.name LIKE :q4)';
        $params[':q1'] = $escapedLike;
        $params[':q2'] = $escapedLike;
        $params[':q3'] = $escapedLike;
        $params[':q4'] = $escapedLike;
    } else {
        $conditions[] = '(u.name LIKE :q1 OR u.email LIKE :q2 OR u.mobile LIKE :q3 OR sp.headline LIKE :q4)';
        $params[':q1'] = $escapedLike;
        $params[':q2'] = $escapedLike;
        $params[':q3'] = $escapedLike;
        $params[':q4'] = $escapedLike;
    }
}

if ($statusFilter !== '') {
    $conditions[] = 'u.status = :status';
    $params[':status'] = $statusFilter;
}

$whereSql = implode(' AND ', $conditions);
$totalUsers = 0;
$users = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $joinSql = $isEmployerView
        ? 'LEFT JOIN companies co ON co.user_id = u.id'
        : 'LEFT JOIN seeker_profiles sp ON sp.user_id = u.id';

    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM users u {$joinSql} WHERE {$whereSql}");
    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalUsers = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalUsers, $currentPage, ITEMS_PER_PAGE);

    if ($totalUsers > 0) {
        if ($isEmployerView) {
            $sql = "SELECT u.id, u.name, u.email, u.mobile, u.status, u.created_at,
                           co.id AS company_id, co.name AS company_name, co.industry,
                           (SELECT COUNT(*) FROM jobs j WHERE j.company_id = co.id) AS activity_count
                    FROM users u
                    LEFT JOIN companies co ON co.user_id = u.id
                    WHERE {$whereSql}
                    ORDER BY u.created_at DESC
                    LIMIT :limit OFFSET :offset";
        } else {
            $sql = "SELECT u.id, u.name, u.email, u.mobile, u.status, u.created_at,
                           sp.headline, sp.current_location,
                           (SELECT COUNT(*) FROM applications a WHERE a.seeker_id = u.id) AS activity_count
                    FROM users u
                    LEFT JOIN seeker_profiles sp ON sp.user_id = u.id
                    WHERE {$whereSql}
                    ORDER BY u.created_at DESC
                    LIMIT :limit OFFSET :offset";
        }

        $stmtList = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmtList->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmtList->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $stmtList->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmtList->execute();
        $users = $stmtList->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Admin list ' . $managedRole . ' error: ' . $e->getMessage());
}

$pageTitle = 'Manage ' . $entityPlural;
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="py-4 py-md-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>

            <section class="col-lg-9">
                <!-- Header & Search Form -->
                <div class="card portal-card p-4 mb-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                        <div>
                            <h1 class="h3 fw-bold mb-1">Manage <?= e($entityPlural); ?></h1>
                            <p class="text-secondary small mb-0">
                                Search, approve, block, or remove registered <?= e(strtolower($entityPlural)); ?>.
                            </p>
                        </div>
                        <span class="badge badge-soft-primary fs-6">
                            <?= e(number_format($totalUsers)); ?> <?= e($entityPlural); ?>
                        </span>
                    </div>

                    <form method="GET" action="<?= e(BASE_URL . '/' . $pageRoute); ?>" class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label for="userSearch" class="form-label small fw-semibold">Search</label>
                            <input type="text"
                                   class="form-control form-control-sm"
                                   id="userSearch"
                                   name="q"
                                   value="<?= e($searchQuery); ?>"
                                   placeholder="<?= $isEmployerView ? 'Name, email, mobile, or company...' : 'Name, email, mobile, or headline...'; ?>">
                        </div>

                        <div class="col-md-4">
                            <label for="userStatus" class="form-label small fw-semibold">Account Status</label>
                            <select class="form-select form-select-sm" id="userStatus" name="status">
                                <option value="">All Statuses</option>
                                <option value="active" <?= $statusFilter === 'active' ? 'selected' : ''; ?>>Active (Approved)</option>
                                <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : ''; ?>>Blocked (Suspended)</option>
                            </select>
                        </div>

                        <div class="col-md-2 d-grid">
                            <button type="submit" class="btn btn-primary btn-sm py-2 fw-semibold">Search</button>
                        </div>
                    </form>
                </div>

                <!-- Users Table -->
                <div class="card portal-card p-4">
                    <?php if ($users === []): ?>
                        <div class="text-center py-5 text-secondary">
                            <div class="text-primary fs-1 mb-2"><i class="bi bi-people"></i></div>
                            <h2 class="h5 fw-semibold mb-1">No <?= e(strtolower($entityPlural)); ?> found</h2>
                            <p class="small mb-3">Try adjusting your search or status filter.</p>
                            <?php if ($searchQuery !== '' || $statusFilter !== ''): ?>
                                <a href="<?= e(BASE_URL . '/' . $pageRoute); ?>" class="btn btn-soft-primary btn-sm">Reset Filters</a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-secondary">
                                    <tr>
                                        <th><?= e($entitySingular); ?></th>
                                        <th><?= $isEmployerView ? 'Company' : 'Profile'; ?></th>
                                        <th><?= $isEmployerView ? 'Jobs' : 'Applied'; ?></th>
                                        <th>Status</th>
                                        <th>Joined</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $u): ?>
                                        <?php
                                        $uid = (int) $u['id'];
                                        $st = strtolower((string) $u['status']);
                                        $badgeClass = match ($st) {
                                            'active'    => 'bg-success-subtle text-success-emphasis',
                                            'suspended' => 'bg-danger-subtle text-danger-emphasis',
                                            default     => 'bg-warning-subtle text-warning-emphasis',
                                        };
                                        $statusLabel = $st === 'suspended' ? 'Blocked' : ucfirst($st);
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold text-dark"><?= e((string) $u['name']); ?></div>
                                                <div class="small text-secondary"><?= e((string) $u['email']); ?></div>
                                                <?php if (!empty($u['mobile'])): ?>
                                                    <div class="small text-muted"><?= e((string) $u['mobile']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small text-secondary">
                                                <?php if ($isEmployerView): ?>
                                                    <?php if (!empty($u['company_name'])): ?>
                                                        <a href="<?= e(BASE_URL); ?>/company.php?id=<?= (int) $u['company_id']; ?>" class="fw-medium">
                                                            <?= e((string) $u['company_name']); ?>
                                                        </a>
                                                        <?php if (!empty($u['industry'])): ?>
                                                            <div class="text-muted"><?= e((string) $u['industry']); ?></div>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">No company profile</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <?= !empty($u['headline']) ? e((string) $u['headline']) : '<span class="text-muted">No headline</span>'; ?>
                                                    <?php if (!empty($u['current_location'])): ?>
                                                        <div class="text-muted"><?= e((string) $u['current_location']); ?></div>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge badge-soft-primary"><?= (int) $u['activity_count']; ?></span>
                                            </td>
                                            <td>
                                                <span class="badge rounded-pill <?= $badgeClass; ?>"><?= e($statusLabel); ?></span>
                                            </td>
                                            <td class="small text-muted text-nowrap">
                                                <?= e(date('d M Y', strtotime((string) $u['created_at']))); ?>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <div class="d-inline-flex gap-1">
                                                    <?php if ($st !== 'active'): ?>
                                                        <form method="POST" action="<?= e(BASE_URL . '/' . $pageRoute); ?>" class="d-inline">
                                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                            <input type="hidden" name="action" value="approve">
                                                            <input type="hidden" name="user_id" value="<?= $uid; ?>">
                                                            <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-success">Approve</button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <?php if ($st !== 'suspended'): ?>
                                                        <form method="POST" action="<?= e(BASE_URL . '/' . $pageRoute); ?>" class="d-inline">
                                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                            <input type="hidden" name="action" value="block">
                                                            <input type="hidden" name="user_id" value="<?= $uid; ?>">
                                                            <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-warning">Block</button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <form method="POST"
                                                          action="<?= e(BASE_URL . '/' . $pageRoute); ?>"
                                                          class="d-inline"
                                                          onsubmit="return confirm('Permanently delete this account and all associated data?');">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="user_id" value="<?= $uid; ?>">
                                                        <input type="hidden" name="return_query" value="<?= e($returnQuery); ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete account">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($pagination['html'] !== ''): ?>
                            <div class="mt-4">
                                <?= $pagination['html']; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
