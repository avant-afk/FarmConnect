<?php
require_once __DIR__ . '/includes/app.php';

require_role('admin');

$periodOptions = [7, 30, 90, 365];
$period = filter_var($_GET['days'] ?? '30', FILTER_VALIDATE_INT);
if ($period === false || !in_array($period, $periodOptions, true)) {
    $period = 30;
}
$startDate = date('Y-m-d', strtotime('-' . $period . ' days'));
$endDate = date('Y-m-d');

$stmt = $conn->prepare(
    'SELECT COUNT(*) AS order_count,
            COALESCE(SUM(CASE WHEN o.status IN ("confirmed", "completed") THEN o.total_amount ELSE 0 END), 0) AS confirmed_value,
            SUM(CASE WHEN o.status = "completed" THEN 1 ELSE 0 END) AS completed_count
     FROM orders o WHERE o.order_date >= ?'
);
$stmt->bind_param('s', $startDate);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();
$stmt->close();

$ratingResult = $conn->query('SELECT ROUND(AVG(rating), 2) AS average_rating, COUNT(*) AS review_count FROM reviews');
$ratingSummary = $ratingResult->fetch_assoc();
$disputeResult = $conn->query("SELECT COUNT(*) AS open_disputes FROM order_disputes WHERE status IN ('open', 'investigating')");
$openDisputes = (int) $disputeResult->fetch_assoc()['open_disputes'];

$stmt = $conn->prepare(
    'SELECT l.county, COUNT(o.order_id) AS order_count,
            COALESCE(SUM(CASE WHEN o.status IN ("confirmed", "completed") THEN o.total_amount ELSE 0 END), 0) AS order_value
     FROM orders o
     INNER JOIN listings l ON l.listing_id = o.listing_id
     WHERE o.order_date >= ?
     GROUP BY l.county ORDER BY order_count DESC, l.county ASC LIMIT 10'
);
$stmt->bind_param('s', $startDate);
$stmt->execute();
$countyMetrics = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare(
    'SELECT p.produce_name, COUNT(o.order_id) AS order_count,
            COALESCE(SUM(o.quantity), 0) AS quantity_ordered,
            COALESCE(SUM(CASE WHEN o.status IN ("confirmed", "completed") THEN o.total_amount ELSE 0 END), 0) AS order_value
     FROM orders o
     INNER JOIN listings l ON l.listing_id = o.listing_id
     INNER JOIN produce p ON p.produce_id = l.produce_id
     WHERE o.order_date >= ?
     GROUP BY p.produce_id, p.produce_name
     ORDER BY quantity_ordered DESC, order_count DESC LIMIT 10'
);
$stmt->bind_param('s', $startDate);
$stmt->execute();
$produceMetrics = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$statusResult = $conn->query('SELECT status, COUNT(*) AS order_count FROM orders GROUP BY status ORDER BY order_count DESC');
$statusMetrics = $statusResult->fetch_all(MYSQLI_ASSOC);

$expiryResult = $conn->query(
    "SELECT COUNT(*) AS expiring_count FROM listings
     WHERE status = 'available' AND quantity > 0
       AND expiry_date BETWEEN CURRENT_DATE AND DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY)"
);
$expiringCount = (int) $expiryResult->fetch_assoc()['expiring_count'];

$pageTitle = 'Marketplace analytics';
require __DIR__ . '/includes/header.php';
?>
<section class="page-wrap">
    <div class="page-heading">
        <p class="eyebrow">FarmConnect operations</p>
        <h1>Marketplace analytics</h1>
        <p>Order demand, confirmed transaction value, seller feedback and fulfilment signals. Metrics exclude order values for pending and cancelled requests.</p>
    </div>
    <form method="GET" class="analytics-filter">
        <label for="days">Reporting period</label>
        <select id="days" name="days">
            <?php foreach ($periodOptions as $days): ?>
                <option value="<?php echo $days; ?>"<?php echo $period === $days ? ' selected' : ''; ?>>Last <?php echo $days; ?> days</option>
            <?php endforeach; ?>
        </select>
        <button class="button button-outline" type="submit">Update report</button>
        <span class="panel-muted"><?php echo e($startDate); ?> to <?php echo e($endDate); ?></span>
    </form>

    <div class="stat-grid analytics-kpis">
        <div class="stat-card"><span>Order requests</span><strong><?php echo (int) $summary['order_count']; ?></strong></div>
        <div class="stat-card"><span>Confirmed order value</span><strong>KES <?php echo number_format((float) $summary['confirmed_value'], 0); ?></strong></div>
        <div class="stat-card"><span>Completed orders</span><strong><?php echo (int) $summary['completed_count']; ?></strong></div>
        <div class="stat-card"><span>Average farmer rating</span><strong><?php echo $ratingSummary['average_rating'] === null ? '—' : number_format((float) $ratingSummary['average_rating'], 1) . '/5'; ?></strong><span><?php echo (int) $ratingSummary['review_count']; ?> reviews</span></div>
        <div class="stat-card"><span>Open support reports</span><strong><?php echo $openDisputes; ?></strong></div>
        <div class="stat-card"><span>Listings expiring in 7 days</span><strong><?php echo $expiringCount; ?></strong></div>
    </div>

    <div class="analytics-grid">
        <section class="panel">
            <div class="panel-heading"><h2>Demand by county</h2></div>
            <?php if ($countyMetrics === []): ?>
                <p class="panel-muted">No order activity in this reporting period.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>County</th><th>Orders</th><th>Confirmed value</th></tr></thead>
                        <tbody><?php foreach ($countyMetrics as $metric): ?><tr><td><?php echo e($metric['county']); ?></td><td><?php echo (int) $metric['order_count']; ?></td><td>KES <?php echo number_format((float) $metric['order_value'], 2); ?></td></tr><?php endforeach; ?></tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <section class="panel">
            <div class="panel-heading"><h2>Produce demand</h2></div>
            <?php if ($produceMetrics === []): ?>
                <p class="panel-muted">No produce orders in this reporting period.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>Produce</th><th>Orders</th><th>Quantity</th><th>Confirmed value</th></tr></thead>
                        <tbody><?php foreach ($produceMetrics as $metric): ?><tr><td><?php echo e($metric['produce_name']); ?></td><td><?php echo (int) $metric['order_count']; ?></td><td><?php echo number_format((float) $metric['quantity_ordered'], 2); ?></td><td>KES <?php echo number_format((float) $metric['order_value'], 2); ?></td></tr><?php endforeach; ?></tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <section class="panel">
            <div class="panel-heading"><h2>Order status overview</h2></div>
            <?php if ($statusMetrics === []): ?>
                <p class="panel-muted">No orders have been placed yet.</p>
            <?php else: ?>
                <ul class="status-overview"><?php foreach ($statusMetrics as $metric): ?><li><span class="status-pill status-<?php echo e($metric['status']); ?>"><?php echo e($metric['status']); ?></span><strong><?php echo (int) $metric['order_count']; ?></strong></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
    </div>
    <p class="auth-switch"><a href="admin.php">← Back to admin dashboard</a></p>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
