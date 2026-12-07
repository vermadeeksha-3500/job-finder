<?php
/**
 * Public Contact Us Page
 * Saves inquiries to contact_messages table aur site settings se contact details dikhata hai.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$settings = get_site_settings($pdo);
$siteName = trim($settings['site_name'] ?? '') !== '' ? $settings['site_name'] : SITE_NAME;
$contactEmail = trim($settings['contact_email'] ?? '');
$contactPhone = trim($settings['contact_phone'] ?? '');

$errors = [];
$old = [
    'name'    => is_logged_in() ? (string) ($_SESSION['user_name'] ?? '') : '',
    'email'   => is_logged_in() ? (string) ($_SESSION['user_email'] ?? '') : '',
    'subject' => '',
    'message' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid or expired security token. Please try again.');
        redirect('contact.php');
    }

    $name = (string) sanitize($_POST['name'] ?? '');
    $email = strtolower(trim((string) sanitize($_POST['email'] ?? '')));
    $subject = (string) sanitize($_POST['subject'] ?? '');
    $message = (string) sanitize($_POST['message'] ?? '');

    $old = [
        'name'    => $name,
        'email'   => $email,
        'subject' => $subject,
        'message' => $message,
    ];

    if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $errors['name'] = 'Name must be between 2 and 120 characters.';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 191) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if ($subject === '' || mb_strlen($subject) < 3 || mb_strlen($subject) > 180) {
        $errors['subject'] = 'Subject must be between 3 and 180 characters.';
    }

    if ($message === '' || mb_strlen($message) < 10 || mb_strlen($message) > 3000) {
        $errors['message'] = 'Message must be between 10 and 3000 characters.';
    }

    if ($errors === []) {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO contact_messages (name, email, subject, message, status)
                 VALUES (:name, :email, :subject, :message, 'new')"
            );
            $stmt->execute([
                ':name'    => $name,
                ':email'   => $email,
                ':subject' => $subject,
                ':message' => $message,
            ]);

            set_flash('success', 'Thank you for contacting us! We have received your message and will reply soon.');
            redirect('contact.php');
        } catch (PDOException $e) {
            error_log('Contact message insert error: ' . $e->getMessage());
            $errors['general'] = 'Unable to send your message right now. Please try again later.';
        }
    }
}

$pageTitle = 'Contact Us';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-5 flex-grow-1 bg-light bg-opacity-50">
    <div class="container">
        <?= render_flash(); ?>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card portal-card p-4 h-100">
                    <span class="badge badge-soft-primary align-self-start mb-2">Get in Touch</span>
                    <h1 class="h3 fw-bold mb-2">Contact <?= e($siteName); ?></h1>
                    <p class="text-secondary small mb-4">
                        Have a question about job listings, employer accounts, or support? Send us a message and our team will respond promptly.
                    </p>

                    <ul class="list-unstyled small text-secondary d-flex flex-column gap-3 mb-0">
                        <?php if ($contactEmail !== ''): ?>
                            <li class="d-flex align-items-center gap-3">
                                <span class="icon-box" style="width: 40px; height: 40px; font-size: 1.05rem;">
                                    <i class="bi bi-envelope"></i>
                                </span>
                                <div>
                                    <div class="text-muted">Email</div>
                                    <a href="mailto:<?= e($contactEmail); ?>" class="fw-semibold text-dark"><?= e($contactEmail); ?></a>
                                </div>
                            </li>
                        <?php endif; ?>

                        <?php if ($contactPhone !== ''): ?>
                            <li class="d-flex align-items-center gap-3">
                                <span class="icon-box" style="width: 40px; height: 40px; font-size: 1.05rem;">
                                    <i class="bi bi-telephone"></i>
                                </span>
                                <div>
                                    <div class="text-muted">Phone</div>
                                    <span class="fw-semibold text-dark"><?= e($contactPhone); ?></span>
                                </div>
                            </li>
                        <?php endif; ?>

                        <li class="d-flex align-items-center gap-3">
                            <span class="icon-box" style="width: 40px; height: 40px; font-size: 1.05rem;">
                                <i class="bi bi-question-circle"></i>
                            </span>
                            <div>
                                <div class="text-muted">Quick Answers</div>
                                <a href="<?= e(BASE_URL); ?>/faq.php" class="fw-semibold">Visit our FAQ page</a>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card portal-card p-4 p-md-5">
                    <h2 class="h4 fw-bold mb-1">Send Us a Message</h2>
                    <p class="text-secondary small mb-4">Fill out the form below and we will get back to you.</p>

                    <?php if (!empty($errors['general'])): ?>
                        <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                            <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                            <div><?= e($errors['general']); ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(BASE_URL); ?>/contact.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="contactName" class="form-label small fw-semibold">Your Name <span class="text-danger">*</span></label>
                                <input type="text"
                                       class="form-control <?= !empty($errors['name']) ? 'is-invalid' : ''; ?>"
                                       id="contactName"
                                       name="name"
                                       value="<?= e($old['name']); ?>"
                                       maxlength="120"
                                       required>
                                <?php if (!empty($errors['name'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['name']); ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="col-md-6">
                                <label for="contactEmailInput" class="form-label small fw-semibold">Email Address <span class="text-danger">*</span></label>
                                <input type="email"
                                       class="form-control <?= !empty($errors['email']) ? 'is-invalid' : ''; ?>"
                                       id="contactEmailInput"
                                       name="email"
                                       value="<?= e($old['email']); ?>"
                                       maxlength="191"
                                       required>
                                <?php if (!empty($errors['email'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['email']); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="contactSubject" class="form-label small fw-semibold">Subject <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control <?= !empty($errors['subject']) ? 'is-invalid' : ''; ?>"
                                   id="contactSubject"
                                   name="subject"
                                   value="<?= e($old['subject']); ?>"
                                   maxlength="180"
                                   required>
                            <?php if (!empty($errors['subject'])): ?>
                                <div class="invalid-feedback"><?= e($errors['subject']); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <label for="contactMessage" class="form-label small fw-semibold">Message <span class="text-danger">*</span></label>
                            <textarea class="form-control <?= !empty($errors['message']) ? 'is-invalid' : ''; ?>"
                                      id="contactMessage"
                                      name="message"
                                      rows="5"
                                      maxlength="3000"
                                      required><?= e($old['message']); ?></textarea>
                            <?php if (!empty($errors['message'])): ?>
                                <div class="invalid-feedback"><?= e($errors['message']); ?></div>
                            <?php endif; ?>
                        </div>

                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-send me-1"></i> Send Message
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
