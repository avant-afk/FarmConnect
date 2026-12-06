<?php
require_once __DIR__ . '/includes/app.php';

$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($user === null) {
        redirect('login.php');
    }
    verify_csrf();
    if ($user['role'] !== 'farmer') {
        http_response_code(403);
        exit('Only farmer accounts can change public listing-name preferences.');
    }

    $showFullName = post_string('show_full_name') === '1' ? 1 : 0;
    $stmt = $conn->prepare('UPDATE users SET show_full_name = ? WHERE user_id = ?');
    $stmt->bind_param('ii', $showFullName, $user['user_id']);
    $stmt->execute();
    $stmt->close();
    $_SESSION['show_full_name'] = (bool) $showFullName;
    set_flash('success', 'Your public listing-name preference has been saved.');
    redirect('privacy.php');
}

$pageTitle = 'Privacy';
require __DIR__ . '/includes/header.php';
?>
<section class="page-wrap">
    <div class="page-heading">
        <p class="eyebrow">Your information and choices</p>
        <h1>Privacy at FarmConnect</h1>
        <p>FarmConnect uses account details to operate the marketplace, connect order participants and protect transactions.</p>
    </div>
    <div class="privacy-layout">
        <section class="panel">
            <h2>Information we use</h2>
            <ul class="privacy-list">
                <li>Account name, email, phone number and county are used for registration, account support and marketplace activity.</li>
                <li>Listings, orders, messages, reviews and dispute reports are stored to operate and support transactions.</li>
                <li>Your phone number and email are not displayed on public produce listings.</li>
                <li>Order participants can see the names needed to manage their own transaction and private conversation.</li>
                <li>The weather widget sends the selected county's approximate coordinates to Open-Meteo. FarmConnect does not request device GPS.</li>
            </ul>
            <p>Administrators with authorized access can review account and transaction records to operate the service and resolve reports. CSV exports and database backups contain sensitive data and should be stored privately.</p>
        </section>
        <?php if ($user !== null && $user['role'] === 'farmer'): ?>
            <section class="panel">
                <h2>Public seller name</h2>
                <p>By default, public listings show your first name and last initial. Order participants can see your full name for their transaction.</p>
                <form method="POST" class="privacy-form">
                    <?php echo csrf_field(); ?>
                    <label class="checkbox-row">
                        <input type="checkbox" name="show_full_name" value="1"<?php echo $user['show_full_name'] ? ' checked' : ''; ?>>
                        <span>Show my full name on public produce listings</span>
                    </label>
                    <button class="button button-primary" type="submit">Save privacy preference</button>
                </form>
            </section>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
