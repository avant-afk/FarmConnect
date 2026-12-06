<?php
require_once __DIR__ . '/includes/app.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$search = isset($_GET['q']) && is_string($_GET['q']) ? substr(trim($_GET['q']), 0, 100) : '';
$county = isset($_GET['county']) && is_string($_GET['county']) ? substr(trim($_GET['county']), 0, 100) : '';
if ($county === 'my-county') {
    $county = current_user()['county'] ?? '';
}
$listings = fetch_listings($conn, $search, $county, 48);
$priceResult = $conn->query(
    'SELECT mp.market_name, mp.county, mp.price_per_unit, mp.unit, mp.recorded_on, p.produce_name
     FROM market_prices mp INNER JOIN produce p ON p.produce_id = mp.produce_id
     ORDER BY mp.recorded_on DESC LIMIT 10'
);
$prices = $priceResult->fetch_all(MYSQLI_ASSOC);

echo json_encode([
    'updated_at' => date(DATE_ATOM),
    'listings' => array_map(static function (array $listing): array {
        return [
            'listing_id' => (int) $listing['listing_id'],
            'produce_id' => (int) $listing['produce_id'],
            'produce_name' => $listing['produce_name'],
            'category' => $listing['category'] ?: 'Farm produce',
            'quantity' => (float) $listing['quantity'],
            'unit' => $listing['unit'],
            'price_per_unit' => (float) $listing['price_per_unit'],
            'county' => $listing['county'],
            'expiry_date' => $listing['expiry_date'],
            'farmer_name' => marketplace_farmer_name(
                $listing['farmer_name'],
                (bool) $listing['farmer_show_full_name']
            ),
            'farmer_rating' => $listing['farmer_rating'] === null ? null : (float) $listing['farmer_rating'],
            'farmer_review_count' => (int) $listing['farmer_review_count'],
            'image' => listing_image($listing),
        ];
    }, $listings),
    'prices' => $prices,
    'csrf_token' => current_user() === null ? null : csrf_token(),
], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
