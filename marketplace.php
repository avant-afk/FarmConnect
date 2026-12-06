<?php
require_once __DIR__ . '/includes/app.php';

$pageTitle = 'Produce marketplace';
$activePage = 'marketplace';
$search = isset($_GET['q']) && is_string($_GET['q']) ? substr(trim($_GET['q']), 0, 100) : '';
$countyFilter = isset($_GET['county']) && is_string($_GET['county']) ? substr(trim($_GET['county']), 0, 100) : '';
$county = $countyFilter;
if ($countyFilter === 'my-county') {
    $county = current_user()['county'] ?? '';
}
$listings = fetch_listings($conn, $search, $county, 48);
$countyResult = $conn->query(
    "SELECT DISTINCT county FROM listings
     WHERE status = 'available' AND quantity > 0
       AND (expiry_date IS NULL OR expiry_date >= CURRENT_DATE)
     ORDER BY county"
);
$counties = array_column($countyResult->fetch_all(MYSQLI_ASSOC), 'county');
$priceResult = $conn->query(
    'SELECT mp.market_name, mp.county, mp.price_per_unit, mp.unit, mp.recorded_on, p.produce_name
     FROM market_prices mp INNER JOIN produce p ON p.produce_id = mp.produce_id
     ORDER BY mp.recorded_on DESC LIMIT 10'
);
$prices = $priceResult->fetch_all(MYSQLI_ASSOC);

require __DIR__ . '/includes/header.php';
?>
<section class="page-hero marketplace-hero">
    <div>
        <p class="eyebrow">FarmConnect marketplace</p>
        <h1>Find fresh produce from local farms.</h1>
        <p>Search current farmer listings by produce and county. Listings update as farmers share new harvests.</p>
    </div>
</section>
<section class="search-panel" aria-label="Search produce listings">
    <form class="search-form" method="GET" action="marketplace.php">
        <div class="form-field"><label for="q">Produce or category</label><input id="q" name="q" type="search" maxlength="100" value="<?php echo e($search); ?>" placeholder="Tomatoes, fruit, vegetables..."></div>
        <div class="form-field">
            <label for="county">Location / county</label>
            <select id="county" name="county">
                <option value="">All counties</option>
                <?php if (current_user() !== null && current_user()['county'] !== ''): ?>
                    <option value="my-county"<?php echo $countyFilter === 'my-county' ? ' selected' : ''; ?>>My county — <?php echo e(current_user()['county']); ?></option>
                <?php endif; ?>
                <?php foreach ($counties as $availableCounty): ?>
                    <option value="<?php echo e($availableCounty); ?>"<?php echo $countyFilter === $availableCounty ? ' selected' : ''; ?>><?php echo e($availableCounty); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="button button-primary" type="submit">Search marketplace</button>
    </form>
</section>
<div data-live-marketplace data-search="<?php echo e($search); ?>" data-county="<?php echo e($county); ?>" data-role="<?php echo e(current_user()['role'] ?? ''); ?>" data-csrf="<?php echo e(current_user() === null ? '' : csrf_token()); ?>">
<p class="market-refresh-status" data-marketplace-status aria-live="polite">Live marketplace refreshes every 30 seconds.</p>
<section class="content-section">
    <div class="content-inner">
        <div class="section-title-row">
            <div>
                <p class="eyebrow" data-marketplace-count><?php echo count($listings); ?> listing<?php echo count($listings) === 1 ? '' : 's'; ?> found</p>
                <h2><?php echo $search !== '' || $county !== '' ? 'Search results' : 'Available farm produce'; ?></h2>
                <p>Choose a listing to view availability, price, location and seller.</p>
            </div>
            <?php if (current_user() === null): ?>
                <a class="button button-outline" href="farmer-register.php">List your produce</a>
            <?php endif; ?>
        </div>
        <div class="listing-grid" data-marketplace-listings>
                <?php if ($listings !== []): ?>
                <?php foreach ($listings as $listing): ?>
                    <?php require __DIR__ . '/includes/listing_card.php'; ?>
                <?php endforeach; ?>
                <?php endif; ?>
        </div>
        <div class="empty-state"<?php echo $listings !== [] ? ' hidden' : ''; ?> data-marketplace-empty>
                <h3><?php echo $search !== '' || $county !== '' ? 'No matching listings found' : 'The next harvest is on its way'; ?></h3>
                <p><?php echo $search !== '' || $county !== '' ? 'Try another search or clear the filters to see available produce.' : 'Farmers can sign in to publish their first available produce listing.'; ?></p>
                <a class="button button-primary" href="<?php echo $search !== '' || $county !== '' ? 'marketplace.php' : 'farmer-register.php'; ?>"><?php echo $search !== '' || $county !== '' ? 'Clear filters' : 'Register as a farmer'; ?></a>
        </div>
    </div>
</section>
<section class="content-section section-muted">
    <div class="content-inner">
        <div class="section-title-row"><div><p class="eyebrow">Updated by FarmConnect admins</p><h2>Latest market price records</h2></div></div>
        <div class="table-wrap" data-marketplace-prices>
            <table class="data-table">
                <thead><tr><th>Produce</th><th>Market</th><th>County</th><th>Price</th><th>Recorded</th></tr></thead>
                <tbody><?php foreach ($prices as $price): ?><tr><td><?php echo e($price['produce_name']); ?></td><td><?php echo e($price['market_name'] ?: 'Local market'); ?></td><td><?php echo e($price['county']); ?></td><td>KES <?php echo number_format((float) $price['price_per_unit'], 2); ?> / <?php echo e($price['unit']); ?></td><td><?php echo e($price['recorded_on']); ?></td></tr><?php endforeach; ?></tbody>
            </table>
        </div>
        <div class="empty-state"<?php echo $prices !== [] ? ' hidden' : ''; ?> data-price-empty><h3>No price records are available</h3><p>Published market prices will appear here when an administrator adds them.</p></div>
    </div>
</section>
<script src="marketplace-live.js?v=<?php echo filemtime(__DIR__ . '/marketplace-live.js'); ?>" defer></script>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
