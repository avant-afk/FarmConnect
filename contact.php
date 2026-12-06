<?php
require_once __DIR__ . '/includes/app.php';

$pageTitle = 'Contact us';
$activePage = 'contact';
$errors = [];
$values = ['full_name' => '', 'email' => '', 'subject' => '', 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $field => $value) {
        $values[$field] = post_string($field);
    }

    if ($values['full_name'] === '' || strlen($values['full_name']) > 100) {
        $errors[] = 'Enter your name (up to 100 characters).';
    }
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 100) {
        $errors[] = 'Enter a valid email address.';
    }
    if ($values['subject'] === '' || strlen($values['subject']) > 160) {
        $errors[] = 'Enter a subject (up to 160 characters).';
    }
    if ($values['message'] === '' || strlen($values['message']) > 5000) {
        $errors[] = 'Enter a message (up to 5,000 characters).';
    }

    if ($errors === []) {
        try {
            $stmt = $conn->prepare(
                'INSERT INTO contact_messages (full_name, email, subject, message) VALUES (?, ?, ?, ?)'
            );
            $stmt->bind_param('ssss', $values['full_name'], $values['email'], $values['subject'], $values['message']);
            $stmt->execute();
            $stmt->close();
            set_flash('success', 'Thanks for getting in touch. Your message has been received.');
            redirect('contact.php');
        } catch (mysqli_sql_exception $exception) {
            error_log('FarmConnect contact form database error: ' . $exception->getMessage());
            $errors[] = 'We could not save your message right now. Please try again later.';
        }
    }
}

require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
    <div>
        <p class="eyebrow">We are here to help</p>
        <h1>Let's talk about growing together.</h1>
        <p>Have a question about a listing, your account or the marketplace? Send us a message.</p>
    </div>
</section>

<section class="page-wrap">
    <div class="contact-layout">
        <section class="panel">
            <div class="panel-heading"><h2>Send us a message</h2></div>
            <?php if ($errors !== []): ?>
                <div class="notice notice-error" role="alert">
                    <?php foreach ($errors as $error): ?><p><?php echo e($error); ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>
            <form method="POST" action="contact.php">
                <?php echo csrf_field(); ?>
                <div class="field-grid">
                    <div class="form-field">
                        <label for="full_name">Your name</label>
                        <input id="full_name" name="full_name" autocomplete="name" maxlength="100" value="<?php echo e($values['full_name']); ?>" required>
                    </div>
                    <div class="form-field">
                        <label for="email">Email address</label>
                        <input type="email" id="email" name="email" autocomplete="email" maxlength="100" value="<?php echo e($values['email']); ?>" required>
                    </div>
                    <div class="form-field field-full">
                        <label for="subject">Subject</label>
                        <input id="subject" name="subject" maxlength="160" value="<?php echo e($values['subject']); ?>" required>
                    </div>
                    <div class="form-field field-full">
                        <label for="message">Message</label>
                        <textarea id="message" name="message" maxlength="5000" required><?php echo e($values['message']); ?></textarea>
                    </div>
                </div>
                <button class="button button-primary" type="submit">Send message</button>
            </form>
        </section>
        <aside class="contact-aside">
            <p class="eyebrow">FarmConnect support</p>
            <h2>Every good connection starts with a conversation.</h2>
            <p>Send your message using the form and our team can follow up using the email address you provide.</p>
            <p>For orders, sign in to your account to contact the farmer through your marketplace workflow.</p>
        </aside>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
