<?php
/**
 * Global Helper Functions
 * Sanitization, redirects, flash messages, CSRF protection, file uploads, pagination, aur time formatting.
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/mailer.php';

if (!function_exists('ensure_session')) {
    /**
     * Session start karta hai agar pehle se active na ho aur headers send na hue hon.
     */
    function ensure_session(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
    }
}

if (!function_exists('e')) {
    /**
     * XSS se bachav ke liye HTML output ko safely escape karta hai.
     */
    function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('sanitize')) {
    /**
     * User input (string ya array) ko trim aur clean karta hai.
     *
     * @param mixed $data
     * @return string|array
     */
    function sanitize(mixed $data): string|array
    {
        if (is_array($data)) {
            return array_map('sanitize', $data);
        }

        if ($data === null) {
            return '';
        }

        $value = trim((string) $data);
        // Control characters remove karein (tab, LF, CR ko chhodkar)
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;

        return strip_tags($value);
    }
}

if (!function_exists('redirect')) {
    /**
     * Diye gaye URL ya relative path par redirect karta hai aur script terminate karta hai.
     */
    function redirect(string $url, int $statusCode = 302): never
    {
        $url = str_replace(["\r", "\n"], '', trim($url));

        if ($url === '') {
            $url = BASE_URL . '/index.php';
        } elseif (!preg_match('#^https?://#i', $url)) {
            $base = rtrim(BASE_URL, '/');
            if ($base === '' || ($url !== $base && !str_starts_with($url, $base . '/'))) {
                $url = $base . '/' . ltrim($url, '/');
            }
        }

        header('Location: ' . $url, true, $statusCode);
        exit;
    }
}

if (!function_exists('set_flash')) {
    /**
     * Next request ke liye session mein flash message store karta hai.
     *
     * @param string $type    e.g. 'success', 'danger', 'error', 'warning', 'info'
     * @param string $message Display karne wala message
     */
    function set_flash(string $type, string $message): void
    {
        ensure_session();

        $_SESSION['flash'] = [
            'type'    => trim(strtolower($type)),
            'message' => $message,
        ];
    }
}

if (!function_exists('get_flash')) {
    /**
     * Session se flash message return karke clear karta hai.
     *
     * @param string|null $type Optional filter; match na ho toh null return karega bina clear kiye
     * @return array{type: string, message: string}|null
     */
    function get_flash(?string $type = null): ?array
    {
        ensure_session();

        if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
            return null;
        }

        $flash = $_SESSION['flash'];
        $flashType = (string) ($flash['type'] ?? 'info');

        if ($type !== null && $flashType !== trim(strtolower($type))) {
            return null;
        }

        unset($_SESSION['flash']);

        return [
            'type'    => $flashType,
            'message' => (string) ($flash['message'] ?? ''),
        ];
    }
}

if (!function_exists('render_flash')) {
    /**
     * Flash message ko Bootstrap 5 dismissible alert HTML ke roop mein render karta hai.
     */
    function render_flash(): string
    {
        $flash = get_flash();
        if ($flash === null || $flash['message'] === '') {
            return '';
        }

        $alertType = match ($flash['type']) {
            'error', 'danger' => 'danger',
            'success'         => 'success',
            'warning'         => 'warning',
            default           => 'info',
        };

        $icon = match ($alertType) {
            'danger'  => 'bi-exclamation-triangle-fill',
            'success' => 'bi-check-circle-fill',
            'warning' => 'bi-exclamation-circle-fill',
            default   => 'bi-info-circle-fill',
        };

        return '<div class="alert alert-' . $alertType . ' alert-dismissible fade show d-flex align-items-center gap-2 shadow-sm" role="alert">'
            . '<i class="bi ' . $icon . ' flex-shrink-0"></i>'
            . '<div>' . e($flash['message']) . '</div>'
            . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
            . '</div>';
    }
}

if (!function_exists('csrf_token')) {
    /**
     * Session-scoped CSRF token return karta hai (na ho toh generate karta hai).
     */
    function csrf_token(): string
    {
        ensure_session();

        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('verify_csrf')) {
    /**
     * Submitted CSRF token ko session token ke saath timing-safe tareeke se verify karta hai.
     */
    function verify_csrf(?string $token = null): bool
    {
        ensure_session();

        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            return false;
        }

        if ($token === null) {
            $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        }

        if (!is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('upload_file')) {
    /**
     * File upload ko extension, MIME type aur size ke liye validate karke save karta hai.
     *
     * @param array<string, mixed> $file           $_FILES['field'] array
     * @param string               $destinationDir Target filesystem directory
     * @param array<int, string>   $allowedTypes   Allowed extensions (e.g. ['pdf', 'docx']) ya MIME types
     * @param int                  $maxSize        Maximum file size bytes mein
     * @param string|null          $prefix         Optional filename prefix (e.g. 'resume_', 'logo_')
     * @return array{success: bool, filename: ?string, filepath: ?string, error: ?string}
     */
    function upload_file(
        array $file,
        string $destinationDir,
        array $allowedTypes = ['jpg', 'jpeg', 'png', 'webp'],
        int $maxSize = MAX_IMAGE_SIZE,
        ?string $prefix = null
    ): array {
        if (!isset($file['error'], $file['tmp_name'], $file['name'], $file['size'])) {
            return [
                'success'  => false,
                'filename' => null,
                'filepath' => null,
                'error'    => 'Invalid file upload payload.',
            ];
        }

        $uploadError = (int) $file['error'];
        if ($uploadError !== UPLOAD_ERR_OK) {
            $errorMessage = match ($uploadError) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded file exceeds the maximum allowed size.',
                UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded. Please try again.',
                UPLOAD_ERR_NO_FILE    => 'Please select a file to upload.',
                UPLOAD_ERR_NO_TMP_DIR => 'Server error: missing temporary upload directory.',
                UPLOAD_ERR_CANT_WRITE => 'Server error: failed to write uploaded file.',
                UPLOAD_ERR_EXTENSION  => 'File upload was stopped by a server extension.',
                default               => 'Unknown file upload error.',
            };

            return [
                'success'  => false,
                'filename' => null,
                'filepath' => null,
                'error'    => $errorMessage,
            ];
        }

        $tmpPath = (string) $file['tmp_name'];
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return [
                'success'  => false,
                'filename' => null,
                'filepath' => null,
                'error'    => 'Invalid uploaded file source.',
            ];
        }

        $fileSize = (int) $file['size'];
        if ($fileSize <= 0) {
            return [
                'success'  => false,
                'filename' => null,
                'filepath' => null,
                'error'    => 'Uploaded file is empty.',
            ];
        }

        if ($maxSize > 0 && $fileSize > $maxSize) {
            $maxSizeMb = round($maxSize / (1024 * 1024), 2);
            return [
                'success'  => false,
                'filename' => null,
                'filepath' => null,
                'error'    => sprintf('File size exceeds the maximum limit of %s MB.', $maxSizeMb),
            ];
        }

        $originalName = (string) $file['name'];
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        // Extension -> allowed real MIME types mapping
        $mimeMap = [
            'jpg'  => ['image/jpeg', 'image/pjpeg'],
            'jpeg' => ['image/jpeg', 'image/pjpeg'],
            'png'  => ['image/png'],
            'gif'  => ['image/gif'],
            'webp' => ['image/webp'],
            'pdf'  => ['application/pdf', 'application/x-pdf'],
            'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/cdfv2'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'txt'  => ['text/plain'],
        ];

        $allowedExtensions = [];
        $allowedMimes = [];
        foreach ($allowedTypes as $type) {
            $normalized = strtolower(trim((string) $type, " .\t\n\r\0\x0B"));
            if ($normalized === '') {
                continue;
            }
            if (str_contains($normalized, '/')) {
                $allowedMimes[] = $normalized;
            } else {
                $allowedExtensions[] = $normalized;
                if (isset($mimeMap[$normalized])) {
                    array_push($allowedMimes, ...$mimeMap[$normalized]);
                }
            }
        }

        if ($allowedExtensions !== [] && ($extension === '' || !in_array($extension, $allowedExtensions, true))) {
            return [
                'success'  => false,
                'filename' => null,
                'filepath' => null,
                'error'    => 'Invalid file type. Allowed types: ' . strtoupper(implode(', ', $allowedExtensions)) . '.',
            ];
        }

        // Actual file content se MIME type verify karein
        $detectedMime = '';
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->file($tmpPath);
            $detectedMime = is_string($detected) ? strtolower($detected) : '';
        } elseif (function_exists('mime_content_type')) {
            $detected = mime_content_type($tmpPath);
            $detectedMime = is_string($detected) ? strtolower($detected) : '';
        }

        if ($allowedMimes !== [] && $detectedMime !== '' && !in_array($detectedMime, array_unique($allowedMimes), true)) {
            return [
                'success'  => false,
                'filename' => null,
                'filepath' => null,
                'error'    => 'File content does not match an allowed file format.',
            ];
        }

        $destinationDir = rtrim($destinationDir, '/\\');
        if (!is_dir($destinationDir) && !mkdir($destinationDir, 0755, true) && !is_dir($destinationDir)) {
            return [
                'success'  => false,
                'filename' => null,
                'filepath' => null,
                'error'    => 'Failed to prepare upload directory.',
            ];
        }

        $safePrefix = '';
        if ($prefix !== null && $prefix !== '') {
            $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?? '';
        }

        $newFilename = $safePrefix . bin2hex(random_bytes(16)) . ($extension !== '' ? '.' . $extension : '');
        $targetPath = $destinationDir . DIRECTORY_SEPARATOR . $newFilename;

        if (!move_uploaded_file($tmpPath, $targetPath)) {
            return [
                'success'  => false,
                'filename' => null,
                'filepath' => null,
                'error'    => 'Failed to save uploaded file.',
            ];
        }

        return [
            'success'  => true,
            'filename' => $newFilename,
            'filepath' => $targetPath,
            'error'    => null,
        ];
    }
}

if (!function_exists('paginate')) {
    /**
     * Pagination metadata (SQL offset/limit) aur Bootstrap 5 pagination HTML generate karta hai.
     *
     * @return array{
     *     total_items: int,
     *     per_page: int,
     *     total_pages: int,
     *     current_page: int,
     *     offset: int,
     *     limit: int,
     *     has_prev: bool,
     *     has_next: bool,
     *     prev_page: ?int,
     *     next_page: ?int,
     *     start_item: int,
     *     end_item: int,
     *     pages: array<int, int>,
     *     html: string
     * }
     */
    function paginate(
        int $totalItems,
        int $currentPage = 1,
        int $perPage = ITEMS_PER_PAGE,
        string $baseUrl = ''
    ): array {
        $totalItems = max(0, $totalItems);
        $perPage = max(1, $perPage);
        $totalPages = (int) max(1, (int) ceil($totalItems / $perPage));
        $currentPage = max(1, min($currentPage, $totalPages));
        $offset = ($currentPage - 1) * $perPage;

        $hasPrev = $currentPage > 1;
        $hasNext = $currentPage < $totalPages;
        $prevPage = $hasPrev ? $currentPage - 1 : null;
        $nextPage = $hasNext ? $currentPage + 1 : null;

        $startItem = $totalItems > 0 ? $offset + 1 : 0;
        $endItem = $totalItems > 0 ? min($offset + $perPage, $totalItems) : 0;

        $windowStart = max(1, $currentPage - 2);
        $windowEnd = min($totalPages, $currentPage + 2);
        $pages = range($windowStart, $windowEnd);

        // Bootstrap 5 pagination links banayein
        $html = '';
        if ($totalPages > 1) {
            if ($baseUrl === '') {
                $requestUri = $_SERVER['REQUEST_URI'] ?? '';
                $path = parse_url($requestUri, PHP_URL_PATH) ?: '';
                $queryParams = $_GET;
            } else {
                $parsed = parse_url($baseUrl);
                $path = $parsed['path'] ?? '';
                $queryParams = [];
                if (!empty($parsed['query'])) {
                    parse_str($parsed['query'], $queryParams);
                }
            }

            $buildUrl = static function (int $page) use ($path, $queryParams): string {
                $params = $queryParams;
                $params['page'] = $page;
                return $path . '?' . http_build_query($params);
            };

            $html .= '<nav aria-label="Page navigation"><ul class="pagination justify-content-center mb-0">';

            // Previous link
            if ($hasPrev && $prevPage !== null) {
                $html .= '<li class="page-item"><a class="page-link" href="' . e($buildUrl($prevPage)) . '" aria-label="Previous">&laquo;</a></li>';
            } else {
                $html .= '<li class="page-item disabled"><span class="page-link" aria-hidden="true">&laquo;</span></li>';
            }

            if ($windowStart > 1) {
                $html .= '<li class="page-item"><a class="page-link" href="' . e($buildUrl(1)) . '">1</a></li>';
                if ($windowStart > 2) {
                    $html .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
                }
            }

            foreach ($pages as $page) {
                if ($page === $currentPage) {
                    $html .= '<li class="page-item active" aria-current="page"><span class="page-link">' . $page . '</span></li>';
                } else {
                    $html .= '<li class="page-item"><a class="page-link" href="' . e($buildUrl($page)) . '">' . $page . '</a></li>';
                }
            }

            if ($windowEnd < $totalPages) {
                if ($windowEnd < $totalPages - 1) {
                    $html .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
                }
                $html .= '<li class="page-item"><a class="page-link" href="' . e($buildUrl($totalPages)) . '">' . $totalPages . '</a></li>';
            }

            // Next link
            if ($hasNext && $nextPage !== null) {
                $html .= '<li class="page-item"><a class="page-link" href="' . e($buildUrl($nextPage)) . '" aria-label="Next">&raquo;</a></li>';
            } else {
                $html .= '<li class="page-item disabled"><span class="page-link" aria-hidden="true">&raquo;</span></li>';
            }

            $html .= '</ul></nav>';
        }

        return [
            'total_items'  => $totalItems,
            'per_page'     => $perPage,
            'total_pages'  => $totalPages,
            'current_page' => $currentPage,
            'offset'       => $offset,
            'limit'        => $perPage,
            'has_prev'     => $hasPrev,
            'has_next'     => $hasNext,
            'prev_page'    => $prevPage,
            'next_page'    => $nextPage,
            'start_item'   => $startItem,
            'end_item'     => $endItem,
            'pages'        => $pages,
            'html'         => $html,
        ];
    }
}

if (!function_exists('time_ago')) {
    /**
     * Timestamp ya datetime string ko human-readable relative format mein badalta hai (e.g. "2 hours ago").
     */
    function time_ago(string|int $datetime): string
    {
        if (is_int($datetime) || ctype_digit((string) $datetime)) {
            $timestamp = (int) $datetime;
        } else {
            $datetimeStr = trim((string) $datetime);
            if ($datetimeStr === '') {
                return '';
            }
            $timestamp = strtotime($datetimeStr);
            if ($timestamp === false) {
                return '';
            }
        }

        $diff = time() - $timestamp;

        if ($diff < 60) {
            return 'Just now';
        }

        $intervals = [
            31536000 => 'year',
            2592000  => 'month',
            604800   => 'week',
            86400    => 'day',
            3600     => 'hour',
            60       => 'minute',
        ];

        foreach ($intervals as $seconds => $label) {
            if ($diff >= $seconds) {
                $count = (int) floor($diff / $seconds);
                return $count . ' ' . $label . ($count > 1 ? 's' : '') . ' ago';
            }
        }

        return 'Just now';
    }
}

if (!function_exists('format_job_salary')) {
    /**
     * Salary range ko readable INR format mein badalta hai.
     */
    function format_job_salary(?int $min, ?int $max): string
    {
        $formatAmount = static function (int $amount): string {
            if ($amount >= 100000) {
                $lakhs = $amount / 100000;
                $formatted = fmod($lakhs, 1.0) === 0.0
                    ? number_format($lakhs, 0)
                    : number_format($lakhs, 1);
                return '₹' . $formatted . 'L';
            }
            return '₹' . number_format($amount);
        };

        if ($min !== null && $min > 0 && $max !== null && $max > 0) {
            return $formatAmount($min) . ' – ' . $formatAmount($max) . ' / yr';
        }
        if ($min !== null && $min > 0) {
            return 'From ' . $formatAmount($min) . ' / yr';
        }
        if ($max !== null && $max > 0) {
            return 'Up to ' . $formatAmount($max) . ' / yr';
        }
        return 'Not disclosed';
    }
}

if (!function_exists('render_company_logo')) {
    /**
     * Company logo image ya fallback monogram markup return karta hai.
     */
    function render_company_logo(string $companyName, ?string $logoFile): string
    {
        $safeName = e($companyName);
        if ($logoFile !== null && $logoFile !== '') {
            $diskPath = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . basename($logoFile);
            if (is_file($diskPath)) {
                $logoUrl = e(LOGO_UPLOAD_URL . '/' . basename($logoFile));
                return '<div class="company-logo-box"><img src="' . $logoUrl . '" alt="' . $safeName . ' logo"></div>';
            }
        }

        $initial = mb_strtoupper(mb_substr(trim($companyName), 0, 1, 'UTF-8'), 'UTF-8');
        return '<div class="company-logo-box" aria-hidden="true">' . e($initial !== '' ? $initial : 'C') . '</div>';
    }
}

if (!function_exists('render_job_card')) {
    /**
     * Job listings aur homepage ke liye reusable job card HTML render karta hai.
     *
     * @param array<string, mixed> $job
     */
    function render_job_card(array $job, string $colClass = 'col-md-6 col-lg-4'): string
    {
        $jobId = (int) $job['id'];
        $title = (string) $job['title'];
        $companyName = (string) $job['company_name'];
        $companyLogo = isset($job['company_logo']) ? (string) $job['company_logo'] : null;
        $categoryName = (string) ($job['category_name'] ?? 'General');
        $jobTypeLabel = ucwords(str_replace('-', ' ', (string) ($job['job_type'] ?? 'full-time')));
        $experience = trim((string) ($job['experience'] ?? ''));
        $isFeatured = (int) ($job['is_featured'] ?? 0) === 1;

        $city = trim((string) ($job['city'] ?? ''));
        $state = trim((string) ($job['state'] ?? ''));
        $locationLabel = $city !== ''
            ? ($state !== '' && strcasecmp($city, 'Remote') !== 0 ? $city . ', ' . $state : $city)
            : 'Location flexible';

        $salaryMin = isset($job['salary_min']) ? (int) $job['salary_min'] : null;
        $salaryMax = isset($job['salary_max']) ? (int) $job['salary_max'] : null;
        $salaryText = format_job_salary($salaryMin, $salaryMax);
        $postedAgo = time_ago((string) $job['created_at']);

        ob_start();
        ?>
        <div class="<?= e($colClass); ?>">
            <article class="card portal-card job-card h-100 p-4 d-flex flex-column">
                <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <?= render_company_logo($companyName, $companyLogo); ?>
                        <div class="min-w-0">
                            <h3 class="h6 fw-semibold mb-1 text-truncate">
                                <a href="<?= e(BASE_URL); ?>/job-details.php?id=<?= $jobId; ?>" class="text-dark stretched-link">
                                    <?= e($title); ?>
                                </a>
                            </h3>
                            <p class="small text-secondary mb-0 text-truncate"><?= e($companyName); ?></p>
                        </div>
                    </div>
                    <?php if ($isFeatured): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill flex-shrink-0">
                            <i class="bi bi-star-fill me-1"></i>Featured
                        </span>
                    <?php endif; ?>
                </div>

                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge badge-soft-primary"><?= e($jobTypeLabel); ?></span>
                    <span class="badge bg-light text-secondary border rounded-pill fw-normal">
                        <?= e($categoryName); ?>
                    </span>
                </div>

                <ul class="list-unstyled small text-secondary mb-4 d-flex flex-column gap-1">
                    <li>
                        <i class="bi bi-geo-alt text-primary me-2"></i><?= e($locationLabel); ?>
                    </li>
                    <?php if ($experience !== ''): ?>
                        <li>
                            <i class="bi bi-briefcase text-primary me-2"></i><?= e($experience); ?>
                        </li>
                    <?php endif; ?>
                    <li>
                        <i class="bi bi-currency-rupee text-primary me-1"></i><?= e($salaryText); ?>
                    </li>
                </ul>

                <div class="mt-auto pt-3 border-top border-secondary-subtle d-flex align-items-center justify-content-between small">
                    <span class="text-muted">
                        <i class="bi bi-clock me-1"></i><?= e($postedAgo !== '' ? $postedAgo : 'Recently'); ?>
                    </span>
                    <span class="fw-semibold text-primary">
                        View Details <i class="bi bi-arrow-right ms-1"></i>
                    </span>
                </div>
            </article>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('get_seeker_profile_completion')) {
    /**
     * Job seeker ki profile completion percentage aur missing items calculate karta hai.
     *
     * @return array{percentage: int, missing: array<int, string>}
     */
    function get_seeker_profile_completion(PDO $pdo, int $userId): array
    {
        $percentage = 0;
        $missing = [];

        try {
            $stmt = $pdo->prepare(
                'SELECT u.mobile,
                        sp.photo, sp.headline, sp.about, sp.resume, sp.current_location
                 FROM users u
                 LEFT JOIN seeker_profiles sp ON sp.user_id = u.id
                 WHERE u.id = :user_id
                 LIMIT 1'
            );
            $stmt->execute([':user_id' => $userId]);
            $row = $stmt->fetch() ?: [];

            $stmtEdu = $pdo->prepare('SELECT COUNT(*) FROM education WHERE user_id = :user_id');
            $stmtEdu->execute([':user_id' => $userId]);
            $eduCount = (int) $stmtEdu->fetchColumn();

            $stmtExp = $pdo->prepare('SELECT COUNT(*) FROM experience WHERE user_id = :user_id');
            $stmtExp->execute([':user_id' => $userId]);
            $expCount = (int) $stmtExp->fetchColumn();

            $stmtSkill = $pdo->prepare('SELECT COUNT(*) FROM seeker_skills WHERE user_id = :user_id');
            $stmtSkill->execute([':user_id' => $userId]);
            $skillCount = (int) $stmtSkill->fetchColumn();

            $checks = [
                [!empty(trim((string) ($row['mobile'] ?? ''))), 10, 'Add mobile number'],
                [!empty(trim((string) ($row['photo'] ?? ''))), 10, 'Upload profile photo'],
                [!empty(trim((string) ($row['headline'] ?? ''))), 15, 'Add professional headline'],
                [!empty(trim((string) ($row['about'] ?? ''))), 15, 'Write an about summary'],
                [!empty(trim((string) ($row['current_location'] ?? ''))), 10, 'Set current location'],
                [!empty(trim((string) ($row['resume'] ?? ''))), 15, 'Upload your resume'],
                [$eduCount > 0, 10, 'Add education history'],
                [$expCount > 0, 5, 'Add work experience'],
                [$skillCount > 0, 10, 'Add key skills'],
            ];

            foreach ($checks as [$passed, $weight, $label]) {
                if ($passed) {
                    $percentage += $weight;
                } else {
                    $missing[] = $label;
                }
            }
        } catch (PDOException $e) {
            error_log('Profile completion calculation error: ' . $e->getMessage());
        }

        return [
            'percentage' => min(100, max(0, $percentage)),
            'missing'    => $missing,
        ];
    }
}

if (!function_exists('ensure_jobs_pending_status')) {
    /**
     * Ensure karta hai ki jobs.status ENUM mein 'pending' aur 'rejected' values maujood hain.
     */
    function ensure_jobs_pending_status(PDO $pdo): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            $stmt = $pdo->prepare(
                "SELECT COLUMN_TYPE
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'jobs'
                   AND COLUMN_NAME = 'status'
                 LIMIT 1"
            );
            $stmt->execute();
            $columnType = strtolower((string) $stmt->fetchColumn());

            if ($columnType !== '' && !str_contains($columnType, "'pending'")) {
                $pdo->exec(
                    "ALTER TABLE `jobs`
                     MODIFY COLUMN `status` ENUM('pending', 'open', 'closed', 'draft', 'paused', 'rejected')
                     NOT NULL DEFAULT 'pending'"
                );
            }
        } catch (PDOException $e) {
            error_log('Ensure jobs pending status error: ' . $e->getMessage());
        }
    }
}

if (!function_exists('get_employer_company')) {
    /**
     * Logged-in employer ki company profile row return karta hai (ya null).
     *
     * @return array<string, mixed>|null
     */
    function get_employer_company(PDO $pdo, int $userId): ?array
    {
        try {
            $stmt = $pdo->prepare('SELECT * FROM companies WHERE user_id = :user_id LIMIT 1');
            $stmt->execute([':user_id' => $userId]);
            $company = $stmt->fetch();
            return $company ?: null;
        } catch (PDOException $e) {
            error_log('Get employer company error: ' . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('validate_job_payload')) {
    /**
     * Employer post/edit job form input ko validate aur normalize karta hai.
     *
     * @param array<string, mixed> $input
     * @return array{errors: array<int, string>, data: array<string, mixed>}
     */
    function validate_job_payload(array $input): array
    {
        $errors = [];

        $title = (string) sanitize($input['title'] ?? '');
        $categoryId = isset($input['category_id']) && is_numeric($input['category_id']) ? (int) $input['category_id'] : 0;
        $locationId = isset($input['location_id']) && is_numeric($input['location_id']) ? (int) $input['location_id'] : 0;
        $jobType = strtolower((string) sanitize($input['job_type'] ?? 'full-time'));
        $experience = (string) sanitize($input['experience'] ?? '');
        $salaryMinRaw = trim((string) ($input['salary_min'] ?? ''));
        $salaryMaxRaw = trim((string) ($input['salary_max'] ?? ''));
        $openings = isset($input['openings']) && is_numeric($input['openings']) ? (int) $input['openings'] : 1;
        $lastDate = trim((string) ($input['last_date'] ?? ''));
        $description = (string) sanitize($input['description'] ?? '');
        $requirements = (string) sanitize($input['requirements'] ?? '');

        $allowedJobTypes = ['full-time', 'part-time', 'contract', 'internship', 'remote'];

        if ($title === '' || mb_strlen($title) < 3 || mb_strlen($title) > 180) {
            $errors[] = 'Job title must be between 3 and 180 characters.';
        }

        if ($categoryId <= 0) {
            $errors[] = 'Please select a job category.';
        }

        if ($locationId <= 0) {
            $errors[] = 'Please select a job location.';
        }

        if (!in_array($jobType, $allowedJobTypes, true)) {
            $errors[] = 'Please select a valid job type.';
        }

        if (mb_strlen($experience) > 60) {
            $errors[] = 'Experience field cannot exceed 60 characters.';
        }

        $salaryMin = null;
        $salaryMax = null;
        if ($salaryMinRaw !== '') {
            if (!ctype_digit($salaryMinRaw) || (int) $salaryMinRaw < 0) {
                $errors[] = 'Minimum salary must be a valid positive number.';
            } else {
                $salaryMin = (int) $salaryMinRaw;
            }
        }
        if ($salaryMaxRaw !== '') {
            if (!ctype_digit($salaryMaxRaw) || (int) $salaryMaxRaw < 0) {
                $errors[] = 'Maximum salary must be a valid positive number.';
            } else {
                $salaryMax = (int) $salaryMaxRaw;
            }
        }
        if ($salaryMin !== null && $salaryMax !== null && $salaryMax < $salaryMin) {
            $errors[] = 'Maximum salary cannot be less than minimum salary.';
        }

        if ($openings < 1 || $openings > 1000) {
            $errors[] = 'Number of openings must be between 1 and 1000.';
        }

        if ($lastDate !== '') {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $lastDate);
            if ($dt === false || $dt->format('Y-m-d') !== $lastDate) {
                $errors[] = 'Please provide a valid application deadline date.';
            }
        }

        if ($description === '' || mb_strlen($description) < 20) {
            $errors[] = 'Job description must be at least 20 characters long.';
        }

        return [
            'errors' => $errors,
            'data'   => [
                'title'        => $title,
                'category_id'  => $categoryId,
                'location_id'  => $locationId,
                'job_type'     => $jobType,
                'experience'   => $experience !== '' ? $experience : null,
                'salary_min'   => $salaryMin,
                'salary_max'   => $salaryMax,
                'openings'     => $openings,
                'last_date'    => $lastDate !== '' ? $lastDate : null,
                'description'  => $description,
                'requirements' => $requirements !== '' ? $requirements : null,
            ],
        ];
    }
}

if (!function_exists('ensure_interviews_table')) {
    /**
     * Interview scheduling ke liye interviews table ensure karta hai.
     */
    function ensure_interviews_table(PDO $pdo): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `interviews` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `application_id` INT UNSIGNED NOT NULL,
                    `interview_date` DATE NOT NULL,
                    `interview_time` TIME NOT NULL,
                    `mode` ENUM('online', 'in-person', 'phone') NOT NULL DEFAULT 'online',
                    `meeting_link` VARCHAR(255) DEFAULT NULL,
                    `notes` TEXT DEFAULT NULL,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_interviews_application` (`application_id`),
                    CONSTRAINT `fk_interviews_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (PDOException $e) {
            error_log('Ensure interviews table error: ' . $e->getMessage());
        }
    }
}

if (!function_exists('update_application_status_with_notification')) {
    /**
     * Employer dwara application status update (aur optional interview schedule) karke
     * job seeker ke liye notification create karta hai.
     *
     * @param array<string, mixed>|null $interviewData ['date' => Y-m-d, 'time' => H:i, 'mode' => ..., 'link' => ..., 'notes' => ...]
     * @return array{success: bool, message: string}
     */
    function update_application_status_with_notification(
        PDO $pdo,
        int $applicationId,
        int $companyId,
        string $newStatus,
        ?array $interviewData = null
    ): array {
        $allowedStatuses = ['viewed', 'shortlisted', 'interview', 'selected', 'rejected'];
        $newStatus = strtolower(trim($newStatus));

        if (!in_array($newStatus, $allowedStatuses, true)) {
            return ['success' => false, 'message' => 'Invalid application status selected.'];
        }

        if ($interviewData !== null) {
            ensure_interviews_table($pdo);
        }

        try {
            $stmtApp = $pdo->prepare(
                'SELECT a.id, a.seeker_id, a.status,
                        u.name AS seeker_name, u.email AS seeker_email,
                        j.id AS job_id, j.title AS job_title,
                        co.name AS company_name
                 FROM applications a
                 INNER JOIN users u ON u.id = a.seeker_id
                 INNER JOIN jobs j ON j.id = a.job_id
                 INNER JOIN companies co ON co.id = j.company_id
                 WHERE a.id = :app_id AND j.company_id = :company_id
                 LIMIT 1'
            );
            $stmtApp->execute([
                ':app_id'     => $applicationId,
                ':company_id' => $companyId,
            ]);
            $app = $stmtApp->fetch();

            if (!$app) {
                return ['success' => false, 'message' => 'Application not found or unauthorized.'];
            }

            $pdo->beginTransaction();

            $stmtUpd = $pdo->prepare('UPDATE applications SET status = :status WHERE id = :id');
            $stmtUpd->execute([
                ':status' => $newStatus,
                ':id'     => $applicationId,
            ]);

            $notifTitle = 'Application Status Updated: ' . ucfirst($newStatus);
            $notifMessage = sprintf(
                'Your application for "%s" at %s is now marked as %s.',
                (string) $app['job_title'],
                (string) $app['company_name'],
                ucfirst($newStatus)
            );

            if ($interviewData !== null) {
                $stmtInt = $pdo->prepare(
                    'INSERT INTO interviews (application_id, interview_date, interview_time, mode, meeting_link, notes)
                     VALUES (:app_id, :interview_date, :interview_time, :mode, :meeting_link, :notes)
                     ON DUPLICATE KEY UPDATE
                        interview_date = VALUES(interview_date),
                        interview_time = VALUES(interview_time),
                        mode = VALUES(mode),
                        meeting_link = VALUES(meeting_link),
                        notes = VALUES(notes)'
                );
                $stmtInt->execute([
                    ':app_id'         => $applicationId,
                    ':interview_date' => (string) $interviewData['date'],
                    ':interview_time' => (string) $interviewData['time'],
                    ':mode'           => (string) $interviewData['mode'],
                    ':meeting_link'   => $interviewData['link'] !== '' ? (string) $interviewData['link'] : null,
                    ':notes'          => $interviewData['notes'] !== '' ? (string) $interviewData['notes'] : null,
                ]);

                $formattedDate = date('d M Y', strtotime((string) $interviewData['date']));
                $formattedTime = date('h:i A', strtotime((string) $interviewData['time']));
                $modeLabel = ucfirst((string) $interviewData['mode']);

                $notifTitle = 'Interview Scheduled: ' . (string) $app['job_title'];
                $notifMessage = sprintf(
                    'An interview has been scheduled by %s for "%s" on %s at %s (%s).',
                    (string) $app['company_name'],
                    (string) $app['job_title'],
                    $formattedDate,
                    $formattedTime,
                    $modeLabel
                );
                if (!empty($interviewData['link'])) {
                    $notifMessage .= ' Details/Link: ' . (string) $interviewData['link'];
                }
            }

            $stmtNotif = $pdo->prepare(
                'INSERT INTO notifications (user_id, title, message, link)
                 VALUES (:user_id, :title, :message, :link)'
            );
            $stmtNotif->execute([
                ':user_id' => (int) $app['seeker_id'],
                ':title'   => $notifTitle,
                ':message' => $notifMessage,
                ':link'    => BASE_URL . '/seeker/applied-jobs.php',
            ]);

            $pdo->commit();

            // Seeker ko status change ya interview scheduled email send karein
            $seekerEmail = (string) ($app['seeker_email'] ?? '');
            $seekerName = (string) ($app['seeker_name'] ?? 'Candidate');
            $appliedJobsUrl = portal_base_url_full() . '/seeker/applied-jobs.php';

            if ($seekerEmail !== '') {
                if ($interviewData !== null) {
                    $formattedDate = date('d M Y', strtotime((string) $interviewData['date']));
                    $formattedTime = date('h:i A', strtotime((string) $interviewData['time']));
                    $modeLabel = ucfirst((string) $interviewData['mode']);
                    $emailHtml = '<h2 style="margin-top:0;color:#0F172A;">Interview Scheduled</h2>'
                        . '<p>Hello ' . e($seekerName) . ',</p>'
                        . '<p><strong>' . e((string) $app['company_name']) . '</strong> has scheduled an interview for your application to <strong>' . e((string) $app['job_title']) . '</strong>.</p>'
                        . '<ul style="padding-left:18px;">'
                        . '<li><strong>Date:</strong> ' . e($formattedDate) . '</li>'
                        . '<li><strong>Time:</strong> ' . e($formattedTime) . '</li>'
                        . '<li><strong>Mode:</strong> ' . e($modeLabel) . '</li>'
                        . (!empty($interviewData['link']) ? '<li><strong>Link / Venue:</strong> ' . e((string) $interviewData['link']) . '</li>' : '')
                        . (!empty($interviewData['notes']) ? '<li><strong>Notes:</strong> ' . e((string) $interviewData['notes']) . '</li>' : '')
                        . '</ul>'
                        . '<p style="margin-top:20px;"><a href="' . e($appliedJobsUrl) . '" style="background:#2563EB;color:#FFFFFF;padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:600;">View Application</a></p>';
                    send_portal_email($seekerEmail, $seekerName, $notifTitle, $emailHtml);
                } else {
                    $emailHtml = '<h2 style="margin-top:0;color:#0F172A;">Application Status Update</h2>'
                        . '<p>Hello ' . e($seekerName) . ',</p>'
                        . '<p>Your application for <strong>' . e((string) $app['job_title']) . '</strong> at <strong>' . e((string) $app['company_name']) . '</strong> has been updated to: <strong>' . e(ucfirst($newStatus)) . '</strong>.</p>'
                        . '<p style="margin-top:20px;"><a href="' . e($appliedJobsUrl) . '" style="background:#2563EB;color:#FFFFFF;padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:600;">View Applied Jobs</a></p>';
                    send_portal_email($seekerEmail, $seekerName, $notifTitle, $emailHtml);
                }
            }

            return [
                'success' => true,
                'message' => $interviewData !== null
                    ? 'Interview scheduled and candidate notified.'
                    : 'Application status updated to ' . ucfirst($newStatus) . ' and candidate notified.',
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Update application status error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Unable to update application status right now.'];
        }
    }
}

if (!function_exists('validate_interview_payload')) {
    /**
     * Interview schedule form input ko validate karta hai.
     *
     * @param array<string, mixed> $input
     * @return array{errors: array<int, string>, data: array<string, string>}
     */
    function validate_interview_payload(array $input): array
    {
        $errors = [];
        $date = trim((string) ($input['interview_date'] ?? ''));
        $time = trim((string) ($input['interview_time'] ?? ''));
        $mode = strtolower((string) sanitize($input['mode'] ?? 'online'));
        $link = trim((string) sanitize($input['meeting_link'] ?? ''));
        $notes = (string) sanitize($input['notes'] ?? '');

        $dtDate = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($dtDate === false || $dtDate->format('Y-m-d') !== $date) {
            $errors[] = 'Please select a valid interview date.';
        }

        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
            $errors[] = 'Please select a valid interview time.';
        } elseif (strlen($time) === 5) {
            $time .= ':00';
        }

        if (!in_array($mode, ['online', 'in-person', 'phone'], true)) {
            $errors[] = 'Please select a valid interview mode.';
        }

        if ($mode === 'online' && $link === '') {
            $errors[] = 'Please provide a meeting link for an online interview.';
        }

        if ($link !== '' && mb_strlen($link) > 255) {
            $errors[] = 'Meeting link / venue cannot exceed 255 characters.';
        }

        if ($link !== '' && preg_match('#^https?://#i', $link) && !filter_var($link, FILTER_VALIDATE_URL)) {
            $errors[] = 'Please enter a valid meeting URL.';
        }

        if (mb_strlen($notes) > 1500) {
            $errors[] = 'Interview notes cannot exceed 1500 characters.';
        }

        return [
            'errors' => $errors,
            'data'   => [
                'date'  => $date,
                'time'  => $time,
                'mode'  => $mode,
                'link'  => $link,
                'notes' => $notes,
            ],
        ];
    }
}

if (!function_exists('slugify_text')) {
    /**
     * Text ko URL-friendly lowercase slug mein convert karta hai.
     */
    function slugify_text(string $text, string $fallbackPrefix = 'item'): string
    {
        $slug = strtolower(trim($text));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? $slug;
        $slug = trim($slug, '-');
        return $slug !== '' ? $slug : $fallbackPrefix . '-' . bin2hex(random_bytes(3));
    }
}

if (!function_exists('get_site_settings')) {
    /**
     * Settings table se key-value site configuration fetch karta hai.
     *
     * @return array<string, string>
     */
    function get_site_settings(PDO $pdo): array
    {
        $settings = [];
        try {
            $stmt = $pdo->query('SELECT setting_key, setting_value FROM settings');
            foreach ($stmt->fetchAll() as $row) {
                $settings[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }
        } catch (PDOException $e) {
            error_log('Get site settings error: ' . $e->getMessage());
        }
        return $settings;
    }
}

if (!function_exists('ensure_default_cms_pages')) {
    /**
     * Default CMS pages (About, FAQ, Terms, Privacy) ko database mein ensure karta hai.
     */
    function ensure_default_cms_pages(PDO $pdo): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        $defaults = [
            ['About Us', 'about-us', '<p>JobPortal connects skilled professionals with verified employers across industries.</p>'],
            ['Frequently Asked Questions', 'faq', '<h3>How do I apply for a job?</h3><p>Create a Job Seeker account, complete your profile, upload your resume, and click Apply on any open listing.</p><h3>How can employers post jobs?</h3><p>Register as an Employer, complete your company profile, and submit a job opening for admin approval.</p>'],
            ['Privacy Policy', 'privacy-policy', '<p>We respect your privacy and protect all candidate and employer data securely.</p>'],
            ['Terms & Conditions', 'terms-conditions', '<p>By using JobPortal, you agree to maintain accurate profile and job listing information.</p>'],
        ];

        try {
            $stmt = $pdo->prepare(
                "INSERT IGNORE INTO pages (title, slug, content, status) VALUES (:title, :slug, :content, 'published')"
            );
            foreach ($defaults as [$title, $slug, $content]) {
                $stmt->execute([
                    ':title'   => $title,
                    ':slug'    => $slug,
                    ':content' => $content,
                ]);
            }
        } catch (PDOException $e) {
            error_log('Ensure default CMS pages error: ' . $e->getMessage());
        }
    }
}

if (!function_exists('sanitize_cms_html')) {
    /**
     * CMS HTML content se unsafe scripts/event handlers hatakar safe formatting tags allow karta hai.
     */
    function sanitize_cms_html(string $html): string
    {
        $allowedTags = '<p><br><h1><h2><h3><h4><h5><h6><ul><ol><li><strong><b><em><i><u><a><blockquote><code><pre><hr>';
        $clean = strip_tags($html, $allowedTags);
        // Inline JS event handlers, style attributes, aur dangerous URI schemes remove karein
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;
        $clean = preg_replace('/\s+style\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;
        $clean = preg_replace('/(?:javascript|vbscript|data)\s*:/i', '#blocked:', $clean) ?? $clean;
        return $clean;
    }
}
