<?php
require_once __DIR__ . '/includes/app.php';

$user = require_login();
if ($user['role'] === 'admin') {
    redirect('admin.php');
}
if (!in_array($user['role'], ['farmer', 'buyer'], true)) {
    http_response_code(403);
    exit('Your account role is not supported.');
}

$errors = [];
$units = ['kg', 'bag', 'crate', 'piece', 'litre'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post_string('action');

    if ($action === 'create_listing') {
        if ($user['role'] !== 'farmer') {
            http_response_code(403);
            exit('Only farmer accounts can publish produce.');
        }

        $produceId = filter_var(post_string('produce_id'), FILTER_VALIDATE_INT);
        $quantityValue = post_string('quantity');
        $priceValue = post_string('price_per_unit');
        $unit = post_string('unit');
        $county = post_string('county');
        $expiryDate = post_string('expiry_date');
        $quantity = is_numeric($quantityValue) ? (float) $quantityValue : 0;
        $price = is_numeric($priceValue) ? (float) $priceValue : 0;

        if (
            !$produceId
            || !produce_exists($conn, (int) $produceId)
            || !valid_decimal_input($quantityValue)
            || $quantity <= 0
            || $quantity > 10000000
        ) {
            $errors[] = 'Choose a produce item and enter a quantity greater than zero.';
        }
        if (!valid_decimal_input($priceValue) || $price <= 0 || $price > 100000000) {
            $errors[] = 'Enter a price greater than zero.';
        }
        if (!in_array($unit, $units, true)) {
            $errors[] = 'Choose a valid measurement unit.';
        }
        if ($county === '' || strlen($county) > 100) {
            $errors[] = 'Enter a county (up to 100 characters).';
        }
        if ($expiryDate !== '' && (!valid_iso_date($expiryDate) || $expiryDate < date('Y-m-d'))) {
            $errors[] = 'Choose a valid expiry or best-before date today or later.';
        }

        $imagePath = null;
        $savedImage = null;
        $upload = $_FILES['image'] ?? null;
        if (is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $errors[] = 'The image upload failed. Choose another image and try again.';
            } elseif (($upload['size'] ?? 0) > 5 * 1024 * 1024) {
                $errors[] = 'Choose an image smaller than 5 MB.';
            } elseif (!isset($upload['tmp_name']) || !is_string($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name'])) {
                $errors[] = 'The selected image could not be verified.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($upload['tmp_name']);
                $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (!isset($extensions[$mime])) {
                    $errors[] = 'Upload a JPEG, PNG or WebP image.';
                } else {
                    $uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'listings';
                    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                        $errors[] = 'The image upload folder is not available.';
                    } else {
                        $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                        $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
                        if (!move_uploaded_file($upload['tmp_name'], $destination)) {
                            $errors[] = 'The image could not be saved. Please try again.';
                        } else {
                            $imagePath = 'uploads/listings/' . $fileName;
                            $savedImage = $destination;
                        }
                    }
                }
            }
        }

        if ($errors === []) {
            try {
                $stmt = $conn->prepare(
                    'INSERT INTO listings (farmer_id, produce_id, quantity, unit, price_per_unit, county, image_path, expiry_date)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $expiryValue = $expiryDate === '' ? null : $expiryDate;
                $stmt->bind_param(
                    'iidsdsss',
                    $user['user_id'],
                    $produceId,
                    $quantity,
                    $unit,
                    $price,
                    $county,
                    $imagePath,
                    $expiryValue
                );
                $stmt->execute();
                $stmt->close();
                set_flash('success', 'Your produce listing is now available in the marketplace.');
                redirect('dashboard.php');
            } catch (mysqli_sql_exception $exception) {
                if ($savedImage !== null && is_file($savedImage)) {
                    unlink($savedImage);
                }
                error_log('FarmConnect listing database error: ' . $exception->getMessage());
                $errors[] = 'The listing could not be saved. Please check the details and try again.';
            }
        }
    } elseif ($action === 'place_order') {
        if ($user['role'] !== 'buyer') {
            http_response_code(403);
            exit('Only buyer accounts can request produce.');
        }

        $listingId = filter_var(post_string('listing_id'), FILTER_VALIDATE_INT);
        $quantityValue = post_string('quantity');
        $orderQuantity = is_numeric($quantityValue) ? (float) $quantityValue : 0;
        if (!$listingId || !valid_decimal_input($quantityValue) || $orderQuantity <= 0) {
            $errors[] = 'Choose a listing and enter a quantity greater than zero.';
        } else {
            try {
                $conn->begin_transaction();
                $stmt = $conn->prepare(
                    "SELECT quantity, price_per_unit, status, farmer_id, produce_id, expiry_date
                     FROM listings WHERE listing_id = ? FOR UPDATE"
                );
                $stmt->bind_param('i', $listingId);
                $stmt->execute();
                $listing = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (
                    $listing === null
                    || $listing['status'] !== 'available'
                    || ($listing['expiry_date'] !== null && $listing['expiry_date'] < date('Y-m-d'))
                    || $orderQuantity > (float) $listing['quantity']
                ) {
                    $conn->rollback();
                    $errors[] = 'That listing is no longer available in the requested quantity.';
                } else {
                    $total = $orderQuantity * (float) $listing['price_per_unit'];
                    if ($total > 9999999999.99) {
                        $conn->rollback();
                        $errors[] = 'The requested order total is too large.';
                        $listing = null;
                    }
                }

                if ($errors === [] && $listing !== null) {
                    $stmt = $conn->prepare(
                        "INSERT INTO orders (buyer_id, listing_id, quantity, total_amount, status)
                         VALUES (?, ?, ?, ?, 'pending')"
                    );
                    $stmt->bind_param('iidd', $user['user_id'], $listingId, $orderQuantity, $total);
                    $stmt->execute();
                    $orderId = (int) $stmt->insert_id;
                    $stmt->close();
                    record_order_status($conn, $orderId, 'pending', $user['user_id'], 'Order request submitted');
                    $produceStmt = $conn->prepare('SELECT produce_name FROM produce WHERE produce_id = ?');
                    $produceStmt->bind_param('i', $listing['produce_id']);
                    $produceStmt->execute();
                    $produceName = (string) $produceStmt->get_result()->fetch_assoc()['produce_name'];
                    $produceStmt->close();
                    notify_user(
                        $conn,
                        (int) $listing['farmer_id'],
                        'new_order',
                        'New order request',
                        $produceName . ' order #' . $orderId . ' is waiting for your response.',
                        'order.php?id=' . $orderId
                    );
                    $conn->commit();
                    set_flash('success', 'Your order request was sent to the farmer.');
                    redirect('dashboard.php');
                }
            } catch (mysqli_sql_exception $exception) {
                $conn->rollback();
                error_log('FarmConnect order database error: ' . $exception->getMessage());
                $errors[] = 'We could not submit your order. Please try again.';
            }
        }
    } elseif ($action === 'update_listing') {
        if ($user['role'] !== 'farmer') {
            http_response_code(403);
            exit('Only farmer accounts can update their listings.');
        }

        $listingId = filter_var(post_string('listing_id'), FILTER_VALIDATE_INT);
        $status = post_string('status');
        $quantityValue = post_string('quantity');
        $expiryDate = post_string('expiry_date');
        $quantity = is_numeric($quantityValue) ? (float) $quantityValue : -1;
        if (
            !$listingId
            || !in_array($status, ['available', 'sold', 'unavailable'], true)
            || !valid_decimal_input($quantityValue)
            || $quantity < 0
            || $quantity > 10000000
        ) {
            $errors[] = 'Choose a valid listing status and enter a non-negative stock quantity.';
        }
        if ($expiryDate !== '' && (!valid_iso_date($expiryDate) || $expiryDate < date('Y-m-d'))) {
            $errors[] = 'Choose a valid expiry or best-before date today or later.';
        }
        if ($status === 'available' && $quantity <= 0) {
            $errors[] = 'An available listing must have stock greater than zero.';
        }
        if ($status === 'available' && $expiryDate !== '' && $expiryDate < date('Y-m-d')) {
            $errors[] = 'Expired produce cannot be marked available.';
        }
        if ($errors === []) {
            try {
                $conn->begin_transaction();
                $stmt = $conn->prepare(
                    'SELECT listing_id FROM listings WHERE listing_id = ? AND farmer_id = ? FOR UPDATE'
                );
                $stmt->bind_param('ii', $listingId, $user['user_id']);
                $stmt->execute();
                $ownsListing = $stmt->get_result()->num_rows === 1;
                $stmt->close();
                if (!$ownsListing) {
                    $conn->rollback();
                    http_response_code(404);
                    exit('Listing not found.');
                }
                $stmt = $conn->prepare(
                    'UPDATE listings SET quantity = ?, expiry_date = ?, status = ?
                     WHERE listing_id = ? AND farmer_id = ?'
                );
                $expiryValue = $expiryDate === '' ? null : $expiryDate;
                $stmt->bind_param('dssii', $quantity, $expiryValue, $status, $listingId, $user['user_id']);
                $stmt->execute();
                $stmt->close();
                $conn->commit();
                set_flash('success', 'Your stock, expiry date and listing status have been updated.');
                redirect('dashboard.php');
            } catch (mysqli_sql_exception $exception) {
                $conn->rollback();
                error_log('FarmConnect inventory update failed: ' . $exception->getMessage());
                $errors[] = 'Your listing stock could not be updated right now.';
            }
        }
    } elseif ($action === 'update_order') {
        $orderId = filter_var(post_string('order_id'), FILTER_VALIDATE_INT);
        $orderAction = post_string('order_action');
        if (!$orderId) {
            $errors[] = 'Choose a valid order.';
        } else {
            try {
                $conn->begin_transaction();
                $stmt = $conn->prepare(
                    'SELECT o.order_id, o.buyer_id, o.quantity AS order_quantity, o.status AS order_status,
                            l.listing_id, l.farmer_id, l.quantity AS stock, l.status AS listing_status,
                            l.expiry_date, p.produce_name
                     FROM orders o
                     INNER JOIN listings l ON l.listing_id = o.listing_id
                     INNER JOIN produce p ON p.produce_id = l.produce_id
                     WHERE o.order_id = ?
                     FOR UPDATE'
                );
                $stmt->bind_param('i', $orderId);
                $stmt->execute();
                $order = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $newStatus = null;
                if ($order !== null && $user['role'] === 'farmer' && (int) $order['farmer_id'] === $user['user_id']) {
                    if ($orderAction === 'confirm' && $order['order_status'] === 'pending') {
                        if (
                            (float) $order['order_quantity'] <= (float) $order['stock']
                            && $order['listing_status'] === 'available'
                            && ($order['expiry_date'] === null || $order['expiry_date'] >= date('Y-m-d'))
                        ) {
                            $remaining = (float) $order['stock'] - (float) $order['order_quantity'];
                            $listingStatus = $remaining > 0 ? 'available' : 'sold';
                            $stmt = $conn->prepare('UPDATE listings SET quantity = ?, status = ? WHERE listing_id = ?');
                            $stmt->bind_param('dsi', $remaining, $listingStatus, $order['listing_id']);
                            $stmt->execute();
                            $stmt->close();
                            $newStatus = 'confirmed';
                        } else {
                            $errors[] = 'There is not enough available stock to confirm this order.';
                        }
                    } elseif ($orderAction === 'cancel' && $order['order_status'] === 'pending') {
                        $newStatus = 'cancelled';
                    } elseif ($orderAction === 'complete' && $order['order_status'] === 'confirmed') {
                        $newStatus = 'completed';
                    }
                } elseif ($order !== null && $user['role'] === 'buyer' && (int) $order['buyer_id'] === $user['user_id']) {
                    if ($orderAction === 'cancel' && $order['order_status'] === 'pending') {
                        $newStatus = 'cancelled';
                    } elseif ($orderAction === 'complete' && $order['order_status'] === 'confirmed') {
                        $newStatus = 'completed';
                    }
                }

                if ($newStatus === null) {
                    $conn->rollback();
                    if ($errors === []) {
                        $errors[] = 'This order can no longer be updated by your account.';
                    }
                } else {
                    $stmt = $conn->prepare('UPDATE orders SET status = ? WHERE order_id = ?');
                    $stmt->bind_param('si', $newStatus, $orderId);
                    $stmt->execute();
                    $stmt->close();
                    record_order_status($conn, $orderId, $newStatus, $user['user_id'], 'Order status updated to ' . $newStatus);
                    $recipientId = $user['role'] === 'farmer' ? (int) $order['buyer_id'] : (int) $order['farmer_id'];
                    notify_user(
                        $conn,
                        $recipientId,
                        'order_' . $newStatus,
                        'Order ' . ucfirst($newStatus),
                        $order['produce_name'] . ' order #' . $orderId . ' is now ' . $newStatus . '.',
                        'order.php?id=' . $orderId
                    );
                    $conn->commit();
                    set_flash('success', 'The order status is now ' . $newStatus . '.');
                    redirect('dashboard.php');
                }
            } catch (mysqli_sql_exception $exception) {
                $conn->rollback();
                error_log('FarmConnect order update error: ' . $exception->getMessage());
                $errors[] = 'We could not update that order. Please try again.';
            }
        }
    } else {
        $errors[] = 'Choose a valid dashboard action.';
    }
}

$listings = [];
$orders = [];
$produce = [];
if ($user['role'] === 'farmer') {
    $stmt = $conn->prepare(
        'SELECT l.listing_id, l.quantity, l.unit, l.price_per_unit, l.county, l.status,
                l.expiry_date, l.created_at,
                p.produce_name
         FROM listings l INNER JOIN produce p ON p.produce_id = l.produce_id
         WHERE l.farmer_id = ? ORDER BY l.created_at DESC'
    );
    $stmt->bind_param('i', $user['user_id']);
    $stmt->execute();
    $listings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare(
        'SELECT o.order_id, o.quantity, o.total_amount, o.status, o.order_date, l.unit,
                p.produce_name, u.full_name AS buyer_name
         FROM orders o
         INNER JOIN listings l ON l.listing_id = o.listing_id
         INNER JOIN produce p ON p.produce_id = l.produce_id
         INNER JOIN users u ON u.user_id = o.buyer_id
         WHERE l.farmer_id = ? ORDER BY o.order_date DESC'
    );
    $stmt->bind_param('i', $user['user_id']);
    $stmt->execute();
    $orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $produceResult = $conn->query('SELECT produce_id, produce_name FROM produce ORDER BY produce_name');
    $produce = $produceResult->fetch_all(MYSQLI_ASSOC);
} else {
    $stmt = $conn->prepare(
        'SELECT o.order_id, o.quantity, o.total_amount, o.status, o.order_date, l.unit,
                p.produce_name, l.county, u.full_name AS farmer_name
         FROM orders o
         INNER JOIN listings l ON l.listing_id = o.listing_id
         INNER JOIN produce p ON p.produce_id = l.produce_id
         INNER JOIN users u ON u.user_id = l.farmer_id
         WHERE o.buyer_id = ? ORDER BY o.order_date DESC'
    );
    $stmt->bind_param('i', $user['user_id']);
    $stmt->execute();
    $orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<section class="page-wrap">
    <div class="page-heading">
        <p class="eyebrow"><?php echo $user['role'] === 'farmer' ? 'Farmer workspace' : 'Buyer workspace'; ?></p>
        <h1>Welcome, <?php echo e($user['full_name']); ?>.</h1>
        <p><?php echo $user['role'] === 'farmer' ? 'Manage your farm listings and respond to buyer orders.' : 'Keep track of your requests and find fresh local produce.'; ?></p>
    </div>

    <?php if ($user['role'] === 'farmer'): ?>
        <?php $weatherCounty = $user['county'] !== '' ? $user['county'] : 'Nakuru'; require __DIR__ . '/includes/weather.php'; ?>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="notice notice-error" role="alert">
            <?php foreach ($errors as $error): ?><p><?php echo e($error); ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($user['role'] === 'farmer'): ?>
        <div class="dashboard-layout">
            <section class="panel">
                <div class="panel-heading"><h2>Add farm produce</h2></div>
                <?php if ($produce === []): ?>
                    <p class="panel-muted">Produce categories are not set up yet. Run the database setup file first.</p>
                <?php else: ?>
                    <form method="POST" action="dashboard.php" enctype="multipart/form-data">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="create_listing">
                        <div class="form-field">
                            <label for="produce_id">Produce</label>
                            <select id="produce_id" name="produce_id" required>
                                <option value="">Choose produce</option>
                                <?php foreach ($produce as $item): ?>
                                    <option value="<?php echo (int) $item['produce_id']; ?>"><?php echo e($item['produce_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field-grid">
                            <div class="form-field">
                                <label for="quantity">Quantity</label>
                                <input type="number" id="quantity" name="quantity" min="0.01" max="10000000" step="0.01" required>
                            </div>
                            <div class="form-field">
                                <label for="unit">Unit</label>
                                <select id="unit" name="unit" required>
                                    <?php foreach ($units as $unit): ?><option value="<?php echo e($unit); ?>"><?php echo e(ucfirst($unit)); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-field">
                            <label for="price_per_unit">Price per unit (KES)</label>
                            <input type="number" id="price_per_unit" name="price_per_unit" min="0.01" max="100000000" step="0.01" required>
                        </div>
                        <div class="form-field">
                            <label for="county">County</label>
                            <input id="county" name="county" maxlength="100" value="<?php echo e($_SESSION['county'] ?? ''); ?>" required>
                        </div>
                        <div class="form-field">
                            <label for="expiry_date">Expiry / best-before date <span class="panel-muted">(optional)</span></label>
                            <input id="expiry_date" name="expiry_date" type="date" min="<?php echo e(date('Y-m-d')); ?>">
                            <p class="form-help">Expired produce is automatically hidden from buyers.</p>
                        </div>
                        <div class="form-field">
                            <label for="image">Produce photo <span class="panel-muted">(optional)</span></label>
                            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp">
                            <p class="form-help">JPEG, PNG or WebP; maximum 5 MB.</p>
                        </div>
                        <button class="button button-primary" type="submit">Publish listing</button>
                    </form>
                <?php endif; ?>
            </section>

            <div class="dashboard-stack">
                <section>
                    <div class="panel-heading"><h2>Your listings</h2><a class="text-link" href="index.php">View marketplace →</a></div>
                    <?php if ($listings === []): ?>
                        <div class="empty-state"><h3>No listings yet</h3><p>Add your first produce listing to reach buyers.</p></div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Produce</th><th>Stock</th><th>Price</th><th>Expiry</th><th>Status</th><th>Manage stock</th></tr></thead>
                                <tbody>
                                    <?php foreach ($listings as $listing): ?>
                                        <tr>
                                            <td><?php echo e($listing['produce_name']); ?><br><span class="panel-muted"><?php echo e($listing['county']); ?></span></td>
                                            <td><?php echo number_format((float) $listing['quantity'], 2); ?> <?php echo e($listing['unit']); ?></td>
                                            <td>KES <?php echo number_format((float) $listing['price_per_unit'], 2); ?></td>
                                            <td><?php echo $listing['expiry_date'] === null ? 'Not set' : e($listing['expiry_date']); ?></td>
                                            <?php $displayStatus = $listing['status'] === 'available' && $listing['expiry_date'] !== null && $listing['expiry_date'] < date('Y-m-d') ? 'expired' : $listing['status']; ?>
                                            <td><span class="status-pill status-<?php echo e($displayStatus); ?>"><?php echo e($displayStatus); ?></span></td>
                                            <td>
                                                <form method="POST" action="dashboard.php" class="table-actions">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="update_listing">
                                                    <input type="hidden" name="listing_id" value="<?php echo (int) $listing['listing_id']; ?>">
                                                    <input type="number" name="quantity" aria-label="Available quantity for <?php echo e($listing['produce_name']); ?>" min="0" max="10000000" step="0.01" value="<?php echo e($listing['quantity']); ?>" required>
                                                    <input type="date" name="expiry_date" aria-label="Expiry date for <?php echo e($listing['produce_name']); ?>" min="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($listing['expiry_date'] ?? ''); ?>">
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

                <section>
                    <div class="panel-heading"><h2>Buyer orders</h2></div>
                    <?php if ($orders === []): ?>
                        <div class="empty-state"><h3>No order requests yet</h3><p>New buyer requests for your listings will show here.</p></div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Order</th><th>Buyer</th><th>Quantity</th><th>Total</th><th>Status</th><th>Actions</th></tr></thead>
                                <tbody>
                                    <?php foreach ($orders as $order): ?>
                                        <tr>
                                            <td><?php echo e($order['produce_name']); ?><br><span class="panel-muted">#<?php echo (int) $order['order_id']; ?></span></td>
                                            <td><?php echo e($order['buyer_name']); ?></td>
                                            <td><?php echo number_format((float) $order['quantity'], 2); ?> <?php echo e($order['unit']); ?></td>
                                            <td>KES <?php echo number_format((float) $order['total_amount'], 2); ?></td>
                                            <td><span class="status-pill status-<?php echo e($order['status']); ?>"><?php echo e($order['status']); ?></span></td>
                                            <td>
                                                <div class="table-actions">
                                                    <a class="button button-outline" href="order.php?id=<?php echo (int) $order['order_id']; ?>">Track</a>
                                                    <a class="button button-outline" href="messages.php?order=<?php echo (int) $order['order_id']; ?>">Messages</a>
                                                <?php if ($order['status'] === 'pending' || $order['status'] === 'confirmed'): ?>
                                                        <?php if ($order['status'] === 'pending'): ?>
                                                            <form method="POST" action="dashboard.php" class="inline-form">
                                                                <?php echo csrf_field(); ?><input type="hidden" name="action" value="update_order"><input type="hidden" name="order_id" value="<?php echo (int) $order['order_id']; ?>"><input type="hidden" name="order_action" value="confirm"><button class="button button-primary" type="submit">Confirm</button>
                                                            </form>
                                                            <form method="POST" action="dashboard.php" class="inline-form">
                                                                <?php echo csrf_field(); ?><input type="hidden" name="action" value="update_order"><input type="hidden" name="order_id" value="<?php echo (int) $order['order_id']; ?>"><input type="hidden" name="order_action" value="cancel"><button class="button button-outline" type="submit">Decline</button>
                                                            </form>
                                                        <?php else: ?>
                                                            <form method="POST" action="dashboard.php" class="inline-form">
                                                                <?php echo csrf_field(); ?><input type="hidden" name="action" value="update_order"><input type="hidden" name="order_id" value="<?php echo (int) $order['order_id']; ?>"><input type="hidden" name="order_action" value="complete"><button class="button button-primary" type="submit">Mark complete</button>
                                                            </form>
                                                        <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="panel-muted">No action needed</span>
                                                <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    <?php else: ?>
        <div class="stat-grid">
            <div class="stat-card"><span>Orders placed</span><strong><?php echo count($orders); ?></strong></div>
            <div class="stat-card"><span>Pending requests</span><strong><?php echo count(array_filter($orders, static function ($order) { return $order['status'] === 'pending'; })); ?></strong></div>
            <div class="stat-card"><span>Confirmed</span><strong><?php echo count(array_filter($orders, static function ($order) { return $order['status'] === 'confirmed'; })); ?></strong></div>
            <div class="stat-card"><span>Completed</span><strong><?php echo count(array_filter($orders, static function ($order) { return $order['status'] === 'completed'; })); ?></strong></div>
        </div>
        <section>
            <div class="panel-heading"><h2>Your orders</h2><a class="button button-primary" href="marketplace.php">Find produce</a></div>
            <?php if ($orders === []): ?>
                <div class="empty-state"><h3>Your order list is empty</h3><p>Search local listings and request the produce you need.</p><a class="button button-primary" href="marketplace.php">Browse marketplace</a></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>Produce</th><th>Farmer</th><th>Location</th><th>Quantity</th><th>Total</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td><?php echo e($order['produce_name']); ?><br><span class="panel-muted">Order #<?php echo (int) $order['order_id']; ?></span></td>
                                    <td><?php echo e($order['farmer_name']); ?></td>
                                    <td><?php echo e($order['county']); ?></td>
                                    <td><?php echo number_format((float) $order['quantity'], 2); ?> <?php echo e($order['unit']); ?></td>
                                    <td>KES <?php echo number_format((float) $order['total_amount'], 2); ?></td>
                                    <td><span class="status-pill status-<?php echo e($order['status']); ?>"><?php echo e($order['status']); ?></span></td>
                                    <td>
                                        <div class="table-actions">
                                        <a class="button button-outline" href="order.php?id=<?php echo (int) $order['order_id']; ?>">Track</a>
                                        <a class="button button-outline" href="messages.php?order=<?php echo (int) $order['order_id']; ?>">Messages</a>
                                        <?php if ($order['status'] === 'pending' || $order['status'] === 'confirmed'): ?>
                                            <form method="POST" action="dashboard.php" class="inline-form">
                                                <?php echo csrf_field(); ?><input type="hidden" name="action" value="update_order"><input type="hidden" name="order_id" value="<?php echo (int) $order['order_id']; ?>"><input type="hidden" name="order_action" value="<?php echo $order['status'] === 'pending' ? 'cancel' : 'complete'; ?>"><button class="button button-outline" type="submit"><?php echo $order['status'] === 'pending' ? 'Cancel request' : 'Confirm received'; ?></button>
                                            </form>
                                        <?php else: ?>
                                            <span class="panel-muted">No action needed</span>
                                        <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
