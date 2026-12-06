<?php
require_once __DIR__ . '/includes/app.php';

$pageTitle = 'About us';
$activePage = 'about';
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
    <div>
        <p class="eyebrow">Rooted in community</p>
        <h1>A better connection between farms and families.</h1>
        <p>FarmConnect gives local growers and buyers a simple place to discover each other and make food trade more direct.</p>
    </div>
</section>

<section class="content-section">
    <div class="content-inner split-section">
        <div class="split-copy">
            <p class="eyebrow">Our purpose</p>
            <h2 class="content-heading">Good food deserves a clear path to market.</h2>
            <p>Farmers work hard to grow quality produce. Buyers need a dependable way to find it. We bring those needs together in one accessible online marketplace.</p>
            <p>FarmConnect is built around useful information, trusted connections and a stronger local food community.</p>
            <a class="button button-primary" href="services.php">Explore our services</a>
        </div>
        <img src="https://images.unsplash.com/photo-1499529112087-3cb3b73cec95?auto=format&amp;fit=crop&amp;w=1200&amp;q=85" alt="Farmer tending green crops in a field">
    </div>
</section>

<section class="content-section section-muted">
    <div class="content-inner">
        <div class="section-title-row">
            <div>
                <p class="eyebrow">What matters to us</p>
                <h2>Built for a thriving local food system</h2>
            </div>
        </div>
        <div class="feature-grid">
            <article class="feature-card"><div class="feature-icon" aria-hidden="true">🌾</div><h3>Farmer first</h3><p>Give growers a direct way to share what is ready and reach new buyers.</p></article>
            <article class="feature-card"><div class="feature-icon" aria-hidden="true">🤝</div><h3>Fair connections</h3><p>Make it easier for buyers and sellers to discover one another and communicate.</p></article>
            <article class="feature-card"><div class="feature-icon" aria-hidden="true">🌱</div><h3>Community growth</h3><p>Support more resilient local markets through useful tools and shared information.</p></article>
        </div>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
