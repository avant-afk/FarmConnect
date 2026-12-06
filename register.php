<?php
require_once __DIR__ . '/includes/app.php';

$forcedRole = $registrationRole ?? null;
if (!in_array($forcedRole, ['farmer', 'buyer'], true)) {
    $forcedRole = null;
}
$defaultRole = $forcedRole ?? 'farmer';
$values = ['full_name' => '', 'email' => '', 'phone' => '', 'county' => '', 'role' => $defaultRole];
$errors = [];
$password = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $field => $value) {
        $values[$field] = post_string($field);
    }
    if ($forcedRole !== null) {
        $values['role'] = $forcedRole;
    }
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

    if ($values['full_name'] === '' || strlen($values['full_name']) > 100) {
        $errors[] = 'Enter your name (up to 100 characters).';
    }
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 100) {
        $errors[] = 'Enter a valid email address.';
    }
    if (!preg_match('/^[0-9+() \-]{7,20}$/D', $values['phone'])) {
        $errors[] = 'Enter a valid phone number (7 to 20 digits and common phone symbols).';
    }
    if ($values['county'] === '' || strlen($values['county']) > 100) {
        $errors[] = 'Enter your county (up to 100 characters).';
    }
    if (!in_array($values['role'], ['farmer', 'buyer'], true)) {
        $errors[] = 'Choose either a farmer or buyer account.';
    }
    if (strlen($password) < 8 || strlen($password) > 4096) {
        $errors[] = 'Choose a password between 8 and 4,096 characters.';
    }

    if ($errors === []) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $stmt = $conn->prepare(
                'INSERT INTO users (full_name, email, phone, password, role, county)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param(
                'ssssss',
                $values['full_name'],
                $values['email'],
                $values['phone'],
                $passwordHash,
                $values['role'],
                $values['county']
            );
            $stmt->execute();
            $stmt->close();
            set_flash('success', 'Your account is ready. Log in to get started.');
            redirect('login.php');
        } catch (mysqli_sql_exception $exception) {
            if ($exception->getCode() === 1062) {
                $errors[] = 'That email or phone number is already registered.';
            } else {
                error_log('FarmConnect registration database error: ' . $exception->getMessage());
                $errors[] = 'We could not create your account right now. Please try again later.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create an account | FarmConnect</title>
    <link rel="stylesheet" href="site.css?v=<?php echo filemtime(__DIR__ . '/site.css'); ?>">
</head>
<body class="auth-page">
    <main class="auth-card">
        <section class="auth-visual register-photo" aria-label="FarmConnect">
            <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">🌱</span>Farm<span>Connect</span></a>
            <div class="auth-visual-copy">
                <h1>Let's grow together.</h1>
                <p>Join a community that brings local growers and buyers closer.</p>
            </div>
        </section>
        <section class="auth-form-wrap">
            <h2>Create your account</h2>
            <p class="auth-subtitle"><?php echo $forcedRole === 'farmer' ? 'Register as a farmer to list your harvest.' : ($forcedRole === 'buyer' ? 'Register as a buyer to discover local produce.' : 'Choose your role and join the FarmConnect community.'); ?></p>
            <?php if ($errors !== []): ?>
                <div class="notice notice-error" role="alert">
                    <?php foreach ($errors as $error): ?><p><?php echo e($error); ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>
            <form method="POST" action="<?php echo e($_SERVER['SCRIPT_NAME'] ?? 'register.php'); ?>">
                <?php echo csrf_field(); ?>
                <div class="field-grid">
                    <div class="form-field">
                        <label for="full_name">Full name</label>
                        <input type="text" id="full_name" name="full_name" autocomplete="name" maxlength="100" value="<?php echo e($values['full_name']); ?>" placeholder="Your name" required>
                    </div>
                    <div class="form-field">
                        <label for="email">Email address</label>
                        <input type="email" id="email" name="email" autocomplete="email" maxlength="100" value="<?php echo e($values['email']); ?>" placeholder="you@example.com" required>
                    </div>
                    <div class="form-field">
                        <label for="phone">Phone number</label>
                        <input type="tel" id="phone" name="phone" autocomplete="tel" maxlength="20" value="<?php echo e($values['phone']); ?>" placeholder="Your phone number" required>
                    </div>
                    <div class="form-field">
                        <label for="county">County</label>
                        <input type="text" id="county" name="county" autocomplete="address-level1" maxlength="100" value="<?php echo e($values['county']); ?>" placeholder="Your county" required>
                    </div>
                    <?php if ($forcedRole === null): ?>
                        <div class="form-field field-full">
                            <label for="role">I am joining as a</label>
                            <select id="role" name="role" required>
                                <option value="farmer"<?php echo $values['role'] === 'farmer' ? ' selected' : ''; ?>>Farmer — list and manage produce</option>
                                <option value="buyer"<?php echo $values['role'] === 'buyer' ? ' selected' : ''; ?>>Buyer — find produce and request orders</option>
                            </select>
                        </div>
                    <?php else: ?>
                        <input type="hidden" name="role" value="<?php echo e($forcedRole); ?>">
                    <?php endif; ?>
                    <div class="form-field field-full">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" autocomplete="new-password" minlength="8" maxlength="4096" placeholder="At least 8 characters" required>
                    </div>
                </div>
                <button class="button button-primary auth-submit" type="submit">Create account <span aria-hidden="true">→</span></button>
            </form>
            <p class="auth-switch">Already have an account? <a href="login.php">Log in</a></p>
            <p class="auth-switch">Choose your account type: <a href="farmer-register.php">Farmer sign up</a> · <a href="buyer-register.php">Buyer sign up</a></p>
            <a class="auth-back" href="index.php">← Back to home</a>
        </section>
    </main>
</body>
</html>
