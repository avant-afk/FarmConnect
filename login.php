<?php
require_once __DIR__ . '/includes/app.php';

$user = current_user();
if ($user !== null) {
    redirect($user['role'] === 'admin' ? 'admin.php' : 'dashboard.php');
}

$error = '';
$flash = take_flash();
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = post_string('email');
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter a valid email address and password.';
    } else {
        $stmt = $conn->prepare(
            'SELECT user_id, full_name, email, password, role, county, show_full_name FROM users WHERE email = ? LIMIT 1'
        );
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $account = $result->fetch_assoc();
        $stmt->close();

        if ($account !== null && password_verify($password, $account['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $account['user_id'];
            $_SESSION['full_name'] = $account['full_name'];
            $_SESSION['role'] = $account['role'];
            $_SESSION['county'] = $account['county'];
            $_SESSION['show_full_name'] = (bool) $account['show_full_name'];
            $_SESSION['last_login'] = time();
            redirect($account['role'] === 'admin' ? 'admin.php' : 'dashboard.php');
        }

        $error = 'That email and password combination was not recognized.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log in | FarmConnect</title>
    <link rel="stylesheet" href="site.css?v=<?php echo filemtime(__DIR__ . '/site.css'); ?>">
</head>
<body class="auth-page">
    <main class="auth-card">
        <section class="auth-visual login-photo" aria-label="FarmConnect">
            <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">🌱</span>Farm<span>Connect</span></a>
            <div class="auth-visual-copy">
                <h1>Welcome back to better farming.</h1>
                <p>Reconnect with the people and produce that help your community thrive.</p>
            </div>
        </section>
        <section class="auth-form-wrap">
            <h2>Welcome back</h2>
            <p class="auth-subtitle">Log in to continue to FarmConnect.</p>
            <?php if ($flash !== null): ?>
                <div class="notice<?php echo ($flash['type'] ?? '') === 'error' ? ' notice-error' : ''; ?>" role="status"><?php echo e($flash['message'] ?? ''); ?></div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="notice notice-error" role="alert"><?php echo e($error); ?></div>
            <?php endif; ?>
            <form method="POST" action="login.php">
                <?php echo csrf_field(); ?>
                <div class="form-field">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" autocomplete="email" maxlength="100" value="<?php echo e($email); ?>" placeholder="you@example.com" required>
                </div>
                <div class="form-field">
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input type="password" id="password" name="password" autocomplete="current-password" placeholder="Enter your password" required>
                        <button class="show-password" type="button" aria-controls="password" aria-pressed="false" onclick="togglePassword(this)">Show</button>
                    </div>
                </div>
                <button class="button button-primary auth-submit" type="submit">Log in to your account <span aria-hidden="true">→</span></button>
            </form>
            <p class="auth-switch">New to FarmConnect? <a href="register.php">Create an account</a></p>
            <a class="auth-back" href="index.php">← Back to home</a>
        </section>
    </main>
    <script>
        function togglePassword(button) {
            const password = document.getElementById(button.getAttribute('aria-controls'));
            const visible = password.type === 'password';
            password.type = visible ? 'text' : 'password';
            button.textContent = visible ? 'Hide' : 'Show';
            button.setAttribute('aria-pressed', String(visible));
        }
    </script>
</body>
</html>
