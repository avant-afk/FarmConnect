<?php
require_once __DIR__ . '/includes/app.php';

$pageTitle = 'Home';
$activePage = 'home';
$search = isset($_GET['q']) && is_string($_GET['q']) ? substr(trim($_GET['q']), 0, 100) : '';
$county = isset($_GET['county']) && is_string($_GET['county']) ? substr(trim($_GET['county']), 0, 100) : '';
$listings = fetch_listings($conn, $search, $county, 6);
$priceResult = $conn->query(
    'SELECT mp.market_name, mp.county, mp.price_per_unit, mp.unit, mp.recorded_on, p.produce_name
     FROM market_prices mp
     INNER JOIN produce p ON p.produce_id = mp.produce_id
     ORDER BY mp.recorded_on DESC
     LIMIT 6'
);
$marketPrices = $priceResult->fetch_all(MYSQLI_ASSOC);

require __DIR__ . '/includes/header.php';
?>
<section class="page-hero home-hero">
    <div class="hero-inner">
        <p class="eyebrow">Good food starts with good connections</p>
        <h1>Farm to market.<br>Made more connected.</h1>
        <p>Discover fresh local produce, meet the farmers growing it and find better ways to bring food to your community.</p>
        <div class="hero-actions">
            <a class="button button-light" href="#marketplace">Explore the marketplace <span aria-hidden="true">→</span></a>
            <a class="button button-quiet" href="about.php">Our story</a>
        </div>
    </div>
</section>

<section class="search-panel" aria-label="Search marketplace">
    <form class="search-form" method="GET" action="index.php">
        <div class="form-field">
            <label for="q">What are you looking for?</label>
            <input id="q" name="q" type="search" maxlength="100" value="<?php echo e($search); ?>" placeholder="Search maize, vegetables, fruit...">
        </div>
        <div class="form-field">
            <label for="county">County</label>
            <input id="county" name="county" maxlength="100" value="<?php echo e($county); ?>" placeholder="Any county">
        </div>
        <button class="button button-primary" type="submit">Search produce</button>
    </form>
</section>

<section class="content-section" id="marketplace">
    <div class="content-inner">
        <div class="section-title-row">
            <div>
                <p class="eyebrow">Fresh from local farms</p>
                <h2><?php echo $search !== '' || $county !== '' ? 'Marketplace results' : 'Find your next harvest'; ?></h2>
                <p>Browse available produce shared by FarmConnect farmers.</p>
            </div>
            <a class="text-link" href="marketplace.php">Open the full marketplace <span aria-hidden="true">→</span></a>
        </div>

        <?php if ($listings !== []): ?>
            <div class="listing-grid">
                <?php foreach ($listings as $listing): ?>
                    <?php require __DIR__ . '/includes/listing_card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <h3><?php echo $search !== '' || $county !== '' ? 'No matching produce just yet' : 'The marketplace is getting ready for harvest'; ?></h3>
                <p><?php echo $search !== '' || $county !== '' ? 'Try another produce name or county, or clear your search to see all available listings.' : 'There are no active produce listings at the moment. Farmers can sign in to add the first listing.'; ?></p>
                <?php if ($search !== '' || $county !== ''): ?>
                    <a class="button button-outline" href="index.php#marketplace">Clear search</a>
                <?php else: ?>
                    <a class="button button-primary" href="register.php">Join as a farmer</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
            </div>
        </section>

<section class="content-section section-muted">
    <div class="content-inner">
        <div class="section-title-row">
            <div>
                <p class="eyebrow">Useful local information</p>
                <h2>Latest market prices</h2>
                <p>Price records are shown from the FarmConnect database.</p>
            </div>
        </div>
        <?php if ($marketPrices !== []): ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th scope="col">Produce</th><th scope="col">Market</th><th scope="col">County</th><th scope="col">Price</th><th scope="col">Date</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($marketPrices as $price): ?>
                            <tr>
                                <td><?php echo e($price['produce_name']); ?></td>
                                <td><?php echo e($price['market_name'] ?: 'Local market'); ?></td>
                                <td><?php echo e($price['county']); ?></td>
                                <td>KES <?php echo number_format((float) $price['price_per_unit'], 2); ?> / <?php echo e($price['unit']); ?></td>
                                <td><?php echo e($price['recorded_on']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <h3>No market prices have been published yet</h3>
                <p>Prices will appear here when an administrator adds market records to the database.</p>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
$weatherCounty = current_user()['county'] ?? 'Nakuru';
require __DIR__ . '/includes/weather.php';
?>

<section class="content-section">
    <div class="content-inner">
        <div class="section-title-row">
            <div>
                <p class="eyebrow">Simple for everyone</p>
                <h2>One community. Better connections.</h2>
            </div>
        </div>
        <div class="feature-grid">
            <article class="feature-card"><div class="feature-icon" aria-hidden="true">🌾</div><h3>For farmers</h3><p>Share your available harvest, set a price and connect directly with interested buyers.</p><a class="text-link" href="farmer-register.php">Join as a farmer →</a></article>
            <article class="feature-card"><div class="feature-icon" aria-hidden="true">🧺</div><h3>For buyers</h3><p>Search local produce, compare current listings and send an order request to a farmer.</p><a class="text-link" href="buyer-register.php">Join as a buyer →</a></article>
            <article class="feature-card"><div class="feature-icon" aria-hidden="true">🤝</div><h3>For the community</h3><p>Learn about our services, see local farm stories and get in touch with the FarmConnect team.</p><a class="text-link" href="services.php">Explore services →</a></article>
        </div>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
