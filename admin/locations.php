<?php
/**
 * Admin Manage Locations Page (Protected)
 * Full add, edit, delete aur search/pagination support for job locations.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$searchQuery = (string) sanitize($_GET['q'] ?? '');
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('admin/locations.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_location') {
        $locId = filter_input(INPUT_POST, 'location_id', FILTER_VALIDATE_INT) ?: 0;
        $city = (string) sanitize($_POST['city'] ?? '');
        $state = (string) sanitize($_POST['state'] ?? '');
        $country = (string) sanitize($_POST['country'] ?? 'India');
        $status = ((string) ($_POST['status'] ?? '1')) === '1' ? 1 : 0;

        if ($city === '' || mb_strlen($city) > 100 || $state === '' || mb_strlen($state) > 100 || $country === '' || mb_strlen($country) > 100) {
            set_flash('danger', 'City, state, and country are required (max 100 characters each).');
            redirect('admin/locations.php');
        }

        try {
            if ($locId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE locations SET city = :city, state = :state, country = :country, status = :status WHERE id = :id'
                );
                $stmt->execute([
                    ':city'    => $city,
                    ':state'   => $state,
                    ':country' => $country,
                    ':status'  => $status,
                    ':id'      => $locId,
                ]);
                set_flash('success', 'Location "' . $city . ', ' . $state . '" updated.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO locations (city, state, country, status) VALUES (:city, :state, :country, :status)'
                );
                $stmt->execute([
                    ':city'    => $city,
                    ':state'   => $state,
                    ':country' => $country,
                    ':status'  => $status,
                ]);
                set_flash('success', 'Location "' . $city . ', ' . $state . '" added.');
            }
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                set_flash('danger', 'This city, state, and country combination already exists.');
            } else {
                error_log('Save location error: ' . $e->getMessage());
                set_flash('danger', 'Unable to save location right now.');
            }
        }
        redirect('admin/locations.php');
    } elseif ($action === 'delete_location') {
        $locId = filter_input(INPUT_POST, 'location_id', FILTER_VALIDATE_INT) ?: 0;
        if ($locId > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM locations WHERE id = :id');
                $stmt->execute([':id' => $locId]);
                set_flash('info', 'Location deleted.');
            } catch (PDOException $e) {
                error_log('Delete location error: ' . $e->getMessage());
                set_flash('danger', 'Unable to delete location.');
            }
        }
        redirect('admin/locations.php');
    }
}

$whereSql = '1 = 1';
$params = [];
if ($searchQuery !== '') {
    $escapedLike = '%' . addcslashes($searchQuery, '%_\\') . '%';
    $whereSql = '(l.city LIKE :q1 OR l.state LIKE :q2 OR l.country LIKE :q3)';
    $params[':q1'] = $escapedLike;
    $params[':q2'] = $escapedLike;
    $params[':q3'] = $escapedLike;
}

$totalItems = 0;
$locations = [];
$pagination = paginate(0, 1, ITEMS_PER_PAGE);

try {
    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM locations l WHERE {$whereSql}");
    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalItems = (int) $stmtCount->fetchColumn();

    $pagination = paginate($totalItems, $currentPage, ITEMS_PER_PAGE);

    if ($totalItems > 0) {
        $stmtList = $pdo->prepare(
            "SELECT l.*, COUNT(j.id) AS job_count
             FROM locations l
             LEFT JOIN jobs j ON j.location_id = l.id
             WHERE {$whereSql}
             GROUP BY l.id
             ORDER BY l.city ASC, l.state ASC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmtList->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmtList->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $stmtList->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmtList->execute();
        $locations = $stmtList->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Locations list error: ' . $e->getMessage());
}

$pageTitle = 'Manage Locations';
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
                            <h1 class="h3 fw-bold mb-1">Manage Locations</h1>
                            <p class="text-secondary small mb-0">Add, edit, or delete cities, states, and countries.</p>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" id="addLocationBtn" data-bs-toggle="modal" data-bs-target="#locationModal">
                            <i class="bi bi-plus-lg me-1"></i> Add Location
                        </button>
                    </div>

                    <form method="GET" action="<?= e(BASE_URL); ?>/admin/locations.php" class="row g-2">
                        <div class="col-sm-9">
                            <input type="text" class="form-control form-control-sm" name="q" value="<?= e($searchQuery); ?>" placeholder="Search city, state, or country...">
                        </div>
                        <div class="col-sm-3 d-grid">
                            <button type="submit" class="btn btn-soft-primary btn-sm">Search</button>
                        </div>
                    </form>
                </div>

                <div class="card portal-card p-4">
                    <?php if ($locations === []): ?>
                        <p class="text-secondary text-center py-4 mb-0">No locations found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-secondary">
                                    <tr>
                                        <th>City</th>
                                        <th>State</th>
                                        <th>Country</th>
                                        <th>Jobs</th>
                                        <th>Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($locations as $loc): ?>
                                        <tr>
                                            <td class="fw-semibold text-dark"><?= e((string) $loc['city']); ?></td>
                                            <td class="small text-secondary"><?= e((string) $loc['state']); ?></td>
                                            <td class="small text-secondary"><?= e((string) $loc['country']); ?></td>
                                            <td><span class="badge badge-soft-primary"><?= (int) $loc['job_count']; ?></span></td>
                                            <td>
                                                <span class="badge rounded-pill <?= (int) $loc['status'] === 1 ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis'; ?>">
                                                    <?= (int) $loc['status'] === 1 ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary edit-loc-btn"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#locationModal"
                                                        data-id="<?= (int) $loc['id']; ?>"
                                                        data-city="<?= e((string) $loc['city']); ?>"
                                                        data-state="<?= e((string) $loc['state']); ?>"
                                                        data-country="<?= e((string) $loc['country']); ?>"
                                                        data-status="<?= (int) $loc['status']; ?>">
                                                    Edit
                                                </button>
                                                <form method="POST" action="<?= e(BASE_URL); ?>/admin/locations.php" class="d-inline" onsubmit="return confirm('Delete this location?');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                                                    <input type="hidden" name="action" value="delete_location">
                                                    <input type="hidden" name="location_id" value="<?= (int) $loc['id']; ?>">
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

<!-- Add / Edit Location Modal -->
<div class="modal fade" id="locationModal" tabindex="-1" aria-labelledby="locationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form method="POST" action="<?= e(BASE_URL); ?>/admin/locations.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                <input type="hidden" name="action" value="save_location">
                <input type="hidden" name="location_id" id="locIdInput" value="0">

                <div class="modal-header border-bottom-0">
                    <h2 class="modal-title h5 fw-bold" id="locationModalLabel">Add Location</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-0">
                    <div class="mb-3">
                        <label for="locCityInput" class="form-label small fw-semibold">City <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="locCityInput" name="city" maxlength="100" required>
                    </div>
                    <div class="mb-3">
                        <label for="locStateInput" class="form-label small fw-semibold">State <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="locStateInput" name="state" maxlength="100" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-6">
                            <label for="locCountryInput" class="form-label small fw-semibold">Country <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="locCountryInput" name="country" value="India" maxlength="100" required>
                        </div>
                        <div class="col-6">
                            <label for="locStatusInput" class="form-label small fw-semibold">Status</label>
                            <select class="form-select" id="locStatusInput" name="status">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Save Location</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const title = document.getElementById('locationModalLabel');
    const idIn = document.getElementById('locIdInput');
    const cityIn = document.getElementById('locCityInput');
    const stateIn = document.getElementById('locStateInput');
    const countryIn = document.getElementById('locCountryInput');
    const statusIn = document.getElementById('locStatusInput');

    document.getElementById('addLocationBtn')?.addEventListener('click', function () {
        title.textContent = 'Add Location';
        idIn.value = '0';
        cityIn.value = '';
        stateIn.value = '';
        countryIn.value = 'India';
        statusIn.value = '1';
    });

    document.querySelectorAll('.edit-loc-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            title.textContent = 'Edit Location';
            idIn.value = btn.dataset.id || '0';
            cityIn.value = btn.dataset.city || '';
            stateIn.value = btn.dataset.state || '';
            countryIn.value = btn.dataset.country || 'India';
            statusIn.value = btn.dataset.status || '1';
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
