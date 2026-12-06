<?php
require_once __DIR__ . '/includes/app.php';

$pageTitle = 'Gallery';
$activePage = 'gallery';
$search = isset($_GET['q']) && is_string($_GET['q']) ? substr(trim($_GET['q']), 0, 100) : '';
$county = isset($_GET['county']) && is_string($_GET['county']) ? substr(trim($_GET['county']), 0, 100) : '';
$listings = fetch_listings($conn, $search, $county, 30);
$photos = [
    ['Farm fields at sunrise', 'https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=900&q=80'],
    ['Freshly harvested potatoes', 'https://images.unsplash.com/photo-1518977676601-b53f82aba655?auto=format&fit=crop&w=900&q=80'],
    ['Golden maize in the field', 'https://images.unsplash.com/photo-1551754655-cd27e38d2076?auto=format&fit=crop&w=900&q=80'],
    ['Fresh green avocados', 'https://images.unsplash.com/photo-1523049673857-eb18f1d7b578?auto=format&fit=crop&w=900&q=80'],
    ['Harvest season on a local farm', 'https://images.unsplash.com/photo-1499529112087-3cb3b73cec95?auto=format&fit=crop&w=900&q=80'],
    ['Fresh tomatoes ready for market', 'https://images.unsplash.com/photo-1546094096-0df4bcaaa337?auto=format&fit=crop&w=900&q=80'],
];
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
    <div>
        <p class="eyebrow">Life on the land</p>
        <h1>Good things grow here.</h1>
        <p>A look at the farms, harvests and fresh produce behind our local food community.</p>
    </div>
</section>

<section class="page-wrap">
    <form class="search-panel" method="GET" action="gallery.php" aria-label="Filter gallery listings">
        <div class="search-form">
            <div class="form-field"><label for="q">Find produce in the gallery</label><input id="q" name="q" type="search" maxlength="100" value="<?php echo e($search); ?>" placeholder="Search produce"></div>
            <div class="form-field"><label for="county">County</label><input id="county" name="county" maxlength="100" value="<?php echo e($county); ?>" placeholder="Any county"></div>
            <button class="button button-primary" type="submit">Search gallery</button>
        </div>
    </form>
    <div class="section-title-row">
        <div>
            <p class="eyebrow">FarmConnect in pictures</p>
            <h2>From the field to the market</h2>
        </div>
    </div>
    <div class="gallery-grid">
        <?php foreach ($photos as [$alt, $src]): ?>
            <article class="gallery-card">
                <img src="<?php echo e($src); ?>" alt="<?php echo e($alt); ?>" loading="lazy">
                <div class="gallery-caption"><h2><?php echo e($alt); ?></h2><p>FarmConnect community</p></div>
            </article>
        <?php endforeach; ?>
        <?php foreach ($listings as $listing): ?>
            <article class="gallery-card">
                <img src="<?php echo e(listing_image($listing)); ?>" alt="<?php echo e($listing['produce_name']); ?> listed by a FarmConnect farmer" loading="lazy">
                <div class="gallery-caption"><h2><?php echo e($listing['produce_name']); ?></h2><p><?php echo e($listing['county']); ?> · <?php echo e(marketplace_farmer_name($listing['farmer_name'], (bool) ($listing['farmer_show_full_name'] ?? false))); ?></p></div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if ($listings !== []): ?>
        <p class="form-help">Showing current marketplace produce after the community photographs.</p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
