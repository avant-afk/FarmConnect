<?php
require_once __DIR__ . '/includes/app.php';

$pageTitle = 'Services';
$activePage = 'services';
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
    <div>
        <p class="eyebrow">Simple tools, stronger trade</p>
        <h1>Everything starts with a good connection.</h1>
        <p>Discover the tools FarmConnect provides for farmers, buyers and the people who support local agriculture.</p>
    </div>
</section>

<section class="content-section">
    <div class="content-inner">
        <div class="section-title-row">
            <div>
                <p class="eyebrow">How we help</p>
                <h2>Services for the whole community</h2>
                <p>Practical marketplace features to make finding and sharing local produce easier.</p>
            </div>
        </div>
        <div class="service-grid">
            <article class="service-card"><div class="feature-icon" aria-hidden="true">🧺</div><h3>Farm produce listings</h3><p>Farmers can publish available produce with price, quantity, location and a photo.</p></article>
            <article class="service-card"><div class="feature-icon" aria-hidden="true">🔎</div><h3>Search and discovery</h3><p>Buyers can search listings by produce and county, then send a purchase request.</p></article>
            <article class="service-card"><div class="feature-icon" aria-hidden="true">📦</div><h3>Order management</h3><p>Buyers and farmers can track requests as they move from pending to confirmed and complete.</p></article>
            <article class="service-card"><div class="feature-icon" aria-hidden="true">📈</div><h3>Market information</h3><p>Browse market price records when they are available in the FarmConnect database.</p></article>
            <article class="service-card"><div class="feature-icon" aria-hidden="true">🖼️</div><h3>Community gallery</h3><p>See fresh produce and farm photographs alongside current marketplace listings.</p></article>
            <article class="service-card"><div class="feature-icon" aria-hidden="true">🛡️</div><h3>Account support</h3><p>Separate farmer, buyer and administrator tools help keep each account experience relevant.</p></article>
        </div>
    </div>
</section>

<section class="content-section section-muted">
    <div class="content-inner section-title-row">
        <div>
            <p class="eyebrow">Ready to get started?</p>
            <h2>Join the FarmConnect community</h2>
            <p>Create a farmer or buyer account to explore the marketplace.</p>
        </div>
        <a class="button button-primary" href="register.php">Create an account</a>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
