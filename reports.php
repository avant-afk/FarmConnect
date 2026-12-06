<?php
require_once __DIR__ . '/includes/app.php';

require_role('admin');

$reports = [
    'accounts' => [
        'filename' => 'farmconnect-accounts.csv',
        'query' => 'SELECT user_id, full_name, email, phone, role, county, created_at FROM users ORDER BY created_at DESC',
    ],
    'listings' => [
        'filename' => 'farmconnect-listings.csv',
        'query' => 'SELECT l.listing_id, p.produce_name, u.full_name AS farmer, l.quantity, l.unit, l.price_per_unit, l.county, l.expiry_date, l.status, l.created_at FROM listings l INNER JOIN produce p ON p.produce_id = l.produce_id INNER JOIN users u ON u.user_id = l.farmer_id ORDER BY l.created_at DESC',
    ],
    'orders' => [
        'filename' => 'farmconnect-orders.csv',
        'query' => 'SELECT o.order_id, p.produce_name, buyer.full_name AS buyer, farmer.full_name AS farmer, o.quantity, l.unit, o.total_amount, o.status, o.order_date FROM orders o INNER JOIN listings l ON l.listing_id = o.listing_id INNER JOIN produce p ON p.produce_id = l.produce_id INNER JOIN users buyer ON buyer.user_id = o.buyer_id INNER JOIN users farmer ON farmer.user_id = l.farmer_id ORDER BY o.order_date DESC',
    ],
    'prices' => [
        'filename' => 'farmconnect-market-prices.csv',
        'query' => 'SELECT mp.price_id, p.produce_name, mp.county, mp.market_name, mp.price_per_unit, mp.unit, mp.recorded_on FROM market_prices mp INNER JOIN produce p ON p.produce_id = mp.produce_id ORDER BY mp.recorded_on DESC',
    ],
    'messages' => [
        'filename' => 'farmconnect-contact-messages.csv',
        'query' => 'SELECT message_id, full_name, email, subject, message, status, created_at FROM contact_messages ORDER BY created_at DESC',
    ],
    'reviews' => [
        'filename' => 'farmconnect-reviews.csv',
        'query' => 'SELECT r.review_id, r.order_id, reviewer.full_name AS reviewer, farmer.full_name AS farmer, r.rating, r.review_text, r.created_at FROM reviews r INNER JOIN users reviewer ON reviewer.user_id = r.reviewer_id INNER JOIN users farmer ON farmer.user_id = r.farmer_id ORDER BY r.created_at DESC',
    ],
    'disputes' => [
        'filename' => 'farmconnect-disputes.csv',
        'query' => 'SELECT d.dispute_id, d.order_id, reporter.full_name AS reporter, d.category, d.details, d.status, d.admin_response, d.created_at, d.updated_at FROM order_disputes d INNER JOIN users reporter ON reporter.user_id = d.reported_by ORDER BY d.created_at DESC',
    ],
    'analytics' => [
        'filename' => 'farmconnect-order-analytics.csv',
        'query' => 'SELECT DATE_FORMAT(o.order_date, "%Y-%m") AS order_month, l.county, COUNT(*) AS order_requests, SUM(CASE WHEN o.status IN ("confirmed", "completed") THEN o.total_amount ELSE 0 END) AS confirmed_order_value, SUM(CASE WHEN o.status = "completed" THEN 1 ELSE 0 END) AS completed_orders FROM orders o INNER JOIN listings l ON l.listing_id = o.listing_id GROUP BY DATE_FORMAT(o.order_date, "%Y-%m"), l.county ORDER BY order_month DESC, l.county',
    ],
];

$type = isset($_GET['type']) && is_string($_GET['type']) ? $_GET['type'] : '';
if (!isset($reports[$type])) {
    http_response_code(400);
    exit('Choose a valid report.');
}

$result = $conn->query($reports[$type]['query']);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $reports[$type]['filename'] . '"');
header('X-Content-Type-Options: nosniff');
$output = fopen('php://output', 'wb');
fwrite($output, "\xEF\xBB\xBF");

$headers = [];
foreach ($result->fetch_fields() as $field) {
    $headers[] = $field->name;
}
fputcsv($output, $headers, ',', '"', '');

while ($row = $result->fetch_assoc()) {
    foreach ($row as &$value) {
        if (is_string($value) && preg_match('/^[\s]*[=+\-@]/u', $value)) {
            $value = "'" . $value;
        }
    }
    unset($value);
    fputcsv($output, array_values($row), ',', '"', '');
}

fclose($output);
