<?php
require_once __DIR__ . '/includes/app.php';

$admin = require_role('admin');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post_string('action');

    if ($action === 'update_listing') {
        $listingId = filter_var(post_string('listing_id'), FILTER_VALIDATE_INT);
        $status = post_string('status');
        if (!$listingId || !in_array($status, ['available', 'sold', 'unavailable'], true)) {
            $errors[] = 'Choose a valid listing and status.';
        } else {
            $stmt = $conn->prepare('UPDATE listings SET status = ? WHERE listing_id = ?');
            $stmt->bind_param('si', $status, $listingId);
            $stmt->execute();
            $stmt->close();
            set_flash('success', 'The listing has been updated.');
            redirect('admin.php');
        }
    } elseif ($action === 'read_message') {
        $messageId = filter_var(post_string('message_id'), FILTER_VALIDATE_INT);
        if (!$messageId) {
            $errors[] = 'Choose a valid contact message.';
        } else {
            $stmt = $conn->prepare("UPDATE contact_messages SET status = 'read' WHERE message_id = ?");
            $stmt->bind_param('i', $messageId);
            $stmt->execute();
            $stmt->close();
            set_flash('success', 'The contact message has been marked as read.');
            redirect('admin.php#messages');
        }
    } elseif ($action === 'cancel_order') {
        $orderId = filter_var(post_string('order_id'), FILTER_VALIDATE_INT);
        if (!$orderId) {
            $errors[] = 'Choose a valid order.';
        } else {
            try {
                $conn->begin_transaction();
                $stmt = $conn->prepare(
                    "SELECT o.buyer_id, l.farmer_id, p.produce_name FROM orders o
                     INNER JOIN listings l ON l.listing_id = o.listing_id
                     INNER JOIN produce p ON p.produce_id = l.produce_id
                     WHERE o.order_id = ? AND o.status = 'pending' FOR UPDATE"
                );
                $stmt->bind_param('i', $orderId);
                $stmt->execute();
                $order = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($order === null) {
                    $conn->rollback();
                    $errors[] = 'Only pending orders can be cancelled by an administrator.';
                } else {
                    $stmt = $conn->prepare("UPDATE orders SET status = 'cancelled' WHERE order_id = ?");
                    $stmt->bind_param('i', $orderId);
                    $stmt->execute();
                    $stmt->close();
                    record_order_status($conn, $orderId, 'cancelled', $admin['user_id'], 'Order cancelled by marketplace support');
                    notify_user(
                        $conn,
                        (int) $order['buyer_id'],
                        'order_cancelled',
                        'Order cancelled by support',
                        $order['produce_name'] . ' order #' . $orderId . ' was cancelled by marketplace support.',
                        'order.php?id=' . $orderId
                    );
                    notify_user(
                        $conn,
                        (int) $order['farmer_id'],
                        'order_cancelled',
                        'Order cancelled by support',
                        $order['produce_name'] . ' order #' . $orderId . ' was cancelled by marketplace support.',
                        'notifications.php'
                    );
                    $conn->commit();
                    set_flash('success', 'The pending order has been cancelled and both participants notified.');
                    redirect('admin.php#orders');
                }
            } catch (mysqli_sql_exception $exception) {
                $conn->rollback();
                error_log('FarmConnect admin order cancellation failed: ' . $exception->getMessage());
                $errors[] = 'The order could not be cancelled right now.';
            }
        }
    } elseif ($action === 'create_price') {
        $produceId = filter_var(post_string('produce_id'), FILTER_VALIDATE_INT);
        $county = post_string('county');
        $marketName = post_string('market_name');
        $priceValue = post_string('price_per_unit');
        $unit = post_string('unit');
        $recordedOn = post_string('recorded_on');
        $price = is_numeric($priceValue) ? (float) $priceValue : 0;
        $dateParts = explode('-', $recordedOn);
        $validDate = count($dateParts) === 3
            && checkdate((int) ($dateParts[1] ?? 0), (int) ($dateParts[2] ?? 0), (int) ($dateParts[0] ?? 0));

        if (!$produceId || !produce_exists($conn, (int) $produceId) || $county === '' || strlen($county) > 100) {
            $errors[] = 'Choose produce and enter a county.';
        }
        if ($marketName !== '' && strlen($marketName) > 100) {
            $errors[] = 'Market name must be 100 characters or fewer.';
        }
        if (!valid_decimal_input($priceValue) || $price <= 0 || $price > 100000000) {
            $errors[] = 'Enter a market price greater than zero.';
        }
        if (!in_array($unit, ['kg', 'bag', 'crate', 'piece', 'litre'], true)) {
            $errors[] = 'Choose a valid price unit.';
        }
        if (!$validDate) {
            $errors[] = 'Choose a valid date.';
        }

        if ($errors === []) {
            $stmt = $conn->prepare(
                'INSERT INTO market_prices (produce_id, county, market_name, price_per_unit, unit, recorded_on)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('issdss', $produceId, $county, $marketName, $price, $unit, $recordedOn);
            $stmt->execute();
            $stmt->close();
            set_flash('success', 'The market price has been published.');
            redirect('admin.php#prices');
        }
    } else {
        $errors[] = 'Choose a valid administrator action.';
    }
}

$counts = [];
$countResult = $conn->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS users,
        (SELECT COUNT(*) FROM listings) AS listings,
        (SELECT COUNT(*) FROM orders WHERE status = 'pending') AS pending_orders,
        (SELECT COUNT(*) FROM contact_messages WHERE status = 'new') AS new_messages,
        (SELECT COUNT(*) FROM order_disputes WHERE status IN ('open', 'investigating')) AS open_disputes,
        (SELECT COUNT(*) FROM listings WHERE status = 'available' AND expiry_date BETWEEN CURRENT_DATE AND DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY)) AS expiring_listings"
);
$counts = $countResult->fetch_assoc();

$userResult = $conn->query(
    'SELECT full_name, email, phone, role, county, created_at
     FROM users ORDER BY created_at DESC LIMIT 50'
);
$accounts = $userResult->fetch_all(MYSQLI_ASSOC);

$listingResult = $conn->query(
    'SELECT l.listing_id, l.quantity, l.unit, l.price_per_unit, l.county, l.status, l.expiry_date, l.created_at,
            p.produce_name, u.full_name AS farmer_name
     FROM listings l
     INNER JOIN produce p ON p.produce_id = l.produce_id
     INNER JOIN users u ON u.user_id = l.farmer_id
     ORDER BY l.created_at DESC LIMIT 50'
);
$listings = $listingResult->fetch_all(MYSQLI_ASSOC);

$orderResult = $conn->query(
    'SELECT o.order_id, o.quantity, o.total_amount, o.status, o.order_date,
            p.produce_name, buyer.full_name AS buyer_name, farmer.full_name AS farmer_name, l.unit
     FROM orders o
     INNER JOIN listings l ON l.listing_id = o.listing_id
     INNER JOIN produce p ON p.produce_id = l.produce_id
     INNER JOIN users buyer ON buyer.user_id = o.buyer_id
     INNER JOIN users farmer ON farmer.user_id = l.farmer_id
     ORDER BY o.order_date DESC LIMIT 50'
);
$orders = $orderResult->fetch_all(MYSQLI_ASSOC);

$messageResult = $conn->query(
    'SELECT message_id, full_name, email, subject, message, status, created_at
     FROM contact_messages ORDER BY created_at DESC LIMIT 50'
);
$messages = $messageResult->fetch_all(MYSQLI_ASSOC);

$produceResult = $conn->query('SELECT produce_id, produce_name FROM produce ORDER BY produce_name');
$produce = $produceResult->fetch_all(MYSQLI_ASSOC);
$priceResult = $conn->query(
    'SELECT mp.price_id, mp.county, mp.market_name, mp.price_per_unit, mp.unit, mp.recorded_on, p.produce_name
     FROM market_prices mp INNER JOIN produce p ON p.produce_id = mp.produce_id
     ORDER BY mp.recorded_on DESC LIMIT 20'
);
$prices = $priceResult->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Admin dashboard';
require __DIR__ . '/includes/header.php';
?>
<section class="page-wrap">
    <div class="page-heading">
        <p class="eyebrow">FarmConnect administration</p>
        <h1>Admin dashboard</h1>
        <p>Review marketplace activity, manage listings, publish market prices and respond to contact messages.</p>
    </div>
    <?php if ($errors !== []): ?>
        <div class="notice notice-error" role="alert">
            <?php foreach ($errors as $error): ?><p><?php echo e($error); ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="stat-grid">
        <div class="stat-card"><span>Registered accounts</span><strong><?php echo (int) $counts['users']; ?></strong></div>
        <div class="stat-card"><span>Produce listings</span><strong><?php echo (int) $counts['listings']; ?></strong></div>
        <div class="stat-card"><span>Pending orders</span><strong><?php echo (int) $counts['pending_orders']; ?></strong></div>
        <div class="stat-card"><span>Unread messages</span><strong><?php echo (int) $counts['new_messages']; ?></strong></div>
        <div class="stat-card"><span>Open disputes</span><strong><?php echo (int) $counts['open_disputes']; ?></strong></div>
        <div class="stat-card"><span>Expiring in 7 days</span><strong><?php echo (int) $counts['expiring_listings']; ?></strong></div>
    </div>
    <div class="admin-tools">
        <a class="button button-primary" href="analytics.php">Marketplace analytics</a>
        <a class="button button-outline" href="disputes.php">Order support (<?php echo (int) $counts['open_disputes']; ?>)</a>
        <a class="button button-outline" href="reports.php?type=accounts">Download account report</a>
        <a class="button button-outline" href="reports.php?type=listings">Download listing report</a>
        <a class="button button-outline" href="reports.php?type=orders">Download order report</a>
        <a class="button button-outline" href="reports.php?type=prices">Download price report</a>
        <a class="button button-outline" href="reports.php?type=messages">Download contact report</a>
        <a class="button button-outline" href="reports.php?type=reviews">Download reviews</a>
        <a class="button button-outline" href="reports.php?type=disputes">Download dispute report</a>
        <a class="button button-outline" href="reports.php?type=analytics">Download analytics</a>
        <a class="button button-primary" href="backup.php">Download database backup</a>
    </div>

    <section class="dashboard-stack">
        <section id="accounts">
            <div class="panel-heading"><h2>Recent accounts</h2></div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>County</th><th>Role</th><th>Joined</th></tr></thead>
                    <tbody>
                        <?php foreach ($accounts as $account): ?>
                            <tr>
                                <td><?php echo e($account['full_name']); ?></td>
                                <td><?php echo e($account['email']); ?></td>
                                <td><?php echo e($account['phone']); ?></td>
                                <td><?php echo e($account['county']); ?></td>
                                <td><span class="status-pill"><?php echo e($account['role']); ?></span></td>
                                <td><?php echo e($account['created_at']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section id="listings">
            <div class="panel-heading"><h2>Marketplace listings</h2></div>
            <?php if ($listings === []): ?>
                <div class="empty-state"><h3>No listings have been published</h3><p>Farmer listings will appear here for review.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>Produce</th><th>Farmer</th><th>Location</th><th>Quantity</th><th>Expiry</th><th>Price</th><th>Status</th><th>Update</th></tr></thead>
                        <tbody>
                            <?php foreach ($listings as $listing): ?>
                                <tr>
                                    <td><?php echo e($listing['produce_name']); ?></td>
                                    <td><?php echo e($listing['farmer_name']); ?></td>
                                    <td><?php echo e($listing['county']); ?></td>
                                    <td><?php echo number_format((float) $listing['quantity'], 2); ?> <?php echo e($listing['unit']); ?></td>
                                    <td><?php echo $listing['expiry_date'] === null ? 'Not set' : e($listing['expiry_date']); ?></td>
                                    <td>KES <?php echo number_format((float) $listing['price_per_unit'], 2); ?></td>
                                    <?php $displayStatus = $listing['status'] === 'available' && $listing['expiry_date'] !== null && $listing['expiry_date'] < date('Y-m-d') ? 'expired' : $listing['status']; ?>
                                    <td><span class="status-pill status-<?php echo e($displayStatus); ?>"><?php echo e($displayStatus); ?></span></td>
                                    <td>
                                        <form method="POST" action="admin.php#listings" class="table-actions">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="update_listing">
                                            <input type="hidden" name="listing_id" value="<?php echo (int) $listing['listing_id']; ?>">
                                            <select name="status" aria-label="Status for <?php echo e($listing['produce_name']); ?>">
                                                <?php foreach (['available', 'sold', 'unavailable'] as $status): ?>
                                                    <option value="<?php echo e($status); ?>"<?php echo $status === $listing['status'] ? ' selected' : ''; ?>><?php echo e(ucfirst($status)); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="button button-outline" type="submit">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section id="orders">
            <div class="panel-heading"><h2>Recent orders</h2></div>
            <?php if ($orders === []): ?>
                <div class="empty-state"><h3>No orders have been placed</h3><p>New buyer requests will appear here.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>Order</th><th>Buyer</th><th>Farmer</th><th>Quantity</th><th>Total</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td><?php echo e($order['produce_name']); ?> #<?php echo (int) $order['order_id']; ?></td>
                                    <td><?php echo e($order['buyer_name']); ?></td>
                                    <td><?php echo e($order['farmer_name']); ?></td>
                                    <td><?php echo number_format((float) $order['quantity'], 2); ?> <?php echo e($order['unit']); ?></td>
                                    <td>KES <?php echo number_format((float) $order['total_amount'], 2); ?></td>
                                    <td><span class="status-pill status-<?php echo e($order['status']); ?>"><?php echo e($order['status']); ?></span></td>
                                    <td>
                                        <?php if ($order['status'] === 'pending'): ?>
                                            <form method="POST" action="admin.php#orders" class="inline-form">
                                                <?php echo csrf_field(); ?><input type="hidden" name="action" value="cancel_order"><input type="hidden" name="order_id" value="<?php echo (int) $order['order_id']; ?>"><button class="button button-outline" type="submit">Cancel request</button>
                                            </form>
                                        <?php else: ?><span class="panel-muted">—</span><?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section id="prices" class="dashboard-layout">
            <div class="panel">
                <div class="panel-heading"><h2>Publish market price</h2></div>
                <form method="POST" action="admin.php#prices">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="create_price">
                    <div class="form-field">
                        <label for="produce_id">Produce</label>
                        <select id="produce_id" name="produce_id" required>
                            <option value="">Choose produce</option>
                            <?php foreach ($produce as $item): ?><option value="<?php echo (int) $item['produce_id']; ?>"><?php echo e($item['produce_name']); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field"><label for="county">County</label><input id="county" name="county" maxlength="100" required></div>
                    <div class="form-field"><label for="market_name">Market name</label><input id="market_name" name="market_name" maxlength="100" placeholder="Optional"></div>
                    <div class="field-grid">
                        <div class="form-field"><label for="price_per_unit">Price (KES)</label><input type="number" id="price_per_unit" name="price_per_unit" min="0.01" step="0.01" required></div>
                        <div class="form-field"><label for="unit">Unit</label><select id="unit" name="unit"><?php foreach (['kg', 'bag', 'crate', 'piece', 'litre'] as $unit): ?><option value="<?php echo e($unit); ?>"><?php echo e(ucfirst($unit)); ?></option><?php endforeach; ?></select></div>
                    </div>
                    <div class="form-field"><label for="recorded_on">Date recorded</label><input type="date" id="recorded_on" name="recorded_on" value="<?php echo date('Y-m-d'); ?>" required></div>
                    <button class="button button-primary" type="submit">Publish price</button>
                </form>
            </div>
            <div>
                <div class="panel-heading"><h2>Recent price records</h2></div>
                <?php if ($prices === []): ?>
                    <div class="empty-state"><h3>No price records yet</h3><p>Use the form to publish the first market price.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>Produce</th><th>Market</th><th>Price</th><th>Date</th></tr></thead>
                            <tbody>
                                <?php foreach ($prices as $price): ?>
                                    <tr><td><?php echo e($price['produce_name']); ?></td><td><?php echo e($price['market_name'] ?: $price['county']); ?></td><td>KES <?php echo number_format((float) $price['price_per_unit'], 2); ?> / <?php echo e($price['unit']); ?></td><td><?php echo e($price['recorded_on']); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section id="messages">
            <div class="panel-heading"><h2>Contact messages</h2></div>
            <?php if ($messages === []): ?>
                <div class="empty-state"><h3>No contact messages</h3><p>Messages submitted through the contact form will appear here.</p></div>
            <?php else: ?>
                <div class="dashboard-stack">
                    <?php foreach ($messages as $message): ?>
                        <article class="panel">
                            <div class="panel-heading">
                                <h3><?php echo e($message['subject']); ?></h3>
                                <span class="status-pill status-<?php echo e($message['status']); ?>"><?php echo e($message['status']); ?></span>
                            </div>
                            <p class="panel-muted"><?php echo e($message['full_name']); ?> · <a href="mailto:<?php echo e($message['email']); ?>"><?php echo e($message['email']); ?></a> · <?php echo e($message['created_at']); ?></p>
                            <p><?php echo nl2br(e($message['message'])); ?></p>
                            <?php if ($message['status'] === 'new'): ?>
                                <form method="POST" action="admin.php#messages" class="inline-form">
                                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="read_message"><input type="hidden" name="message_id" value="<?php echo (int) $message['message_id']; ?>"><button class="button button-outline" type="submit">Mark as read</button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </section>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
