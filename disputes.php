<?php
require_once __DIR__ . '/includes/app.php';

$user = require_role('farmer', 'buyer', 'admin');
$errors = [];
$requestedOrderId = filter_var($_GET['order'] ?? null, FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post_string('action');

    if ($action === 'report_dispute' && in_array($user['role'], ['farmer', 'buyer'], true)) {
        $orderId = filter_var(post_string('order_id'), FILTER_VALIDATE_INT);
        $category = post_string('category');
        $details = post_string('details');
        $categories = ['produce_quality', 'quantity_mismatch', 'delivery', 'payment', 'communication', 'other'];

        if (!$orderId) {
            $errors[] = 'Choose a valid order.';
        }
        if (!in_array($category, $categories, true)) {
            $errors[] = 'Choose a valid issue type.';
        }
        if ($details === '' || strlen($details) > 4000) {
            $errors[] = 'Describe the issue in 1 to 4,000 characters.';
        }

        $order = $orderId ? order_for_participant($conn, (int) $orderId, $user['user_id']) : null;
        if ($orderId && $order === null) {
            http_response_code(404);
            exit('Order not found.');
        }
        if ($order !== null && $order['status'] === 'cancelled') {
            $errors[] = 'A cancelled order cannot receive a new dispute.';
        }

        if ($errors === [] && $order !== null) {
            try {
                $conn->begin_transaction();
                $stmt = $conn->prepare(
                    'INSERT INTO order_disputes (order_id, reported_by, category, details)
                     VALUES (?, ?, ?, ?)'
                );
                $stmt->bind_param('iiss', $orderId, $user['user_id'], $category, $details);
                $stmt->execute();
                $disputeId = (int) $stmt->insert_id;
                $stmt->close();
                $otherPartyId = $user['role'] === 'buyer' ? (int) $order['farmer_id'] : (int) $order['buyer_id'];
                notify_user(
                    $conn,
                    $otherPartyId,
                    'order_dispute',
                    'An issue was reported for order #' . $orderId,
                    'A participant has submitted an order issue for ' . $order['produce_name'] . '.',
                    'disputes.php?order=' . $orderId
                );
                notify_admins(
                    $conn,
                    'new_dispute',
                    'New order issue reported',
                    'Order #' . $orderId . ' needs support review.',
                    'disputes.php?id=' . $disputeId
                );
                $conn->commit();
                set_flash('success', 'Your private report has been sent to FarmConnect support.');
                redirect('disputes.php?order=' . $orderId);
            } catch (mysqli_sql_exception $exception) {
                $conn->rollback();
                if ($exception->getCode() === 1062) {
                    $errors[] = 'A report already exists for this order. You can view its status below.';
                } else {
                    error_log('FarmConnect dispute save failed: ' . $exception->getMessage());
                    $errors[] = 'Your report could not be saved right now. Please try again.';
                }
            }
        }
    } elseif ($action === 'update_dispute' && $user['role'] === 'admin') {
        $disputeId = filter_var(post_string('dispute_id'), FILTER_VALIDATE_INT);
        $status = post_string('status');
        $responseText = post_string('admin_response');
        if (!$disputeId || !in_array($status, ['open', 'investigating', 'resolved', 'closed'], true)) {
            $errors[] = 'Choose a valid dispute and status.';
        }
        if (strlen($responseText) > 4000) {
            $errors[] = 'Keep the support response to 4,000 characters or fewer.';
        }

        if ($errors === []) {
            $stmt = $conn->prepare('SELECT order_id, reported_by FROM order_disputes WHERE dispute_id = ?');
            $stmt->bind_param('i', $disputeId);
            $stmt->execute();
            $dispute = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($dispute === null) {
                http_response_code(404);
                exit('Dispute not found.');
            }

            try {
                $conn->begin_transaction();
                $stmt = $conn->prepare(
                    'UPDATE order_disputes SET status = ?, admin_response = ? WHERE dispute_id = ?'
                );
                $stmt->bind_param('ssi', $status, $responseText, $disputeId);
                $stmt->execute();
                $stmt->close();
                notify_user(
                    $conn,
                    (int) $dispute['reported_by'],
                    'dispute_update',
                    'Your order report was updated',
                    'Support updated the report for order #' . $dispute['order_id'] . ' to ' . $status . '.',
                    'disputes.php?order=' . (int) $dispute['order_id']
                );
                $conn->commit();
                set_flash('success', 'The dispute has been updated and the reporter notified.');
                redirect('disputes.php?id=' . $disputeId);
            } catch (mysqli_sql_exception $exception) {
                $conn->rollback();
                error_log('FarmConnect dispute update failed: ' . $exception->getMessage());
                $errors[] = 'The report could not be updated right now.';
            }
        }
    } else {
        http_response_code(403);
        exit('This action is not available for your account.');
    }
}

$order = null;
if ($requestedOrderId && $user['role'] !== 'admin') {
    $order = order_for_participant($conn, (int) $requestedOrderId, $user['user_id']);
    if ($order === null) {
        http_response_code(404);
        exit('Order not found.');
    }
}

if ($user['role'] === 'admin') {
    $stmt = $conn->prepare(
        'SELECT d.dispute_id, d.order_id, d.reported_by, d.category, d.details, d.status,
                d.admin_response, d.created_at, u.full_name AS reporter_name,
                p.produce_name, buyer.full_name AS buyer_name, farmer.full_name AS farmer_name
         FROM order_disputes d
         INNER JOIN orders o ON o.order_id = d.order_id
         INNER JOIN listings l ON l.listing_id = o.listing_id
         INNER JOIN produce p ON p.produce_id = l.produce_id
         INNER JOIN users buyer ON buyer.user_id = o.buyer_id
         INNER JOIN users farmer ON farmer.user_id = l.farmer_id
         INNER JOIN users u ON u.user_id = d.reported_by
         ORDER BY FIELD(d.status, "open", "investigating", "resolved", "closed"), d.created_at DESC
         LIMIT 100'
    );
    $stmt->execute();
    $disputes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $stmt = $conn->prepare(
        'SELECT d.dispute_id, d.order_id, d.reported_by, d.category, d.details, d.status,
                d.admin_response, d.created_at, p.produce_name
         FROM order_disputes d
         INNER JOIN orders o ON o.order_id = d.order_id
         INNER JOIN listings l ON l.listing_id = o.listing_id
         INNER JOIN produce p ON p.produce_id = l.produce_id
         WHERE (o.buyer_id = ? OR l.farmer_id = ?)
           AND (? = 0 OR o.order_id = ?)
         ORDER BY d.created_at DESC'
    );
    $stmt->bind_param('iiii', $user['user_id'], $user['user_id'], $requestedOrderId, $requestedOrderId);
    $stmt->execute();
    $disputes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$existingDispute = null;
if ($requestedOrderId && $user['role'] !== 'admin') {
    foreach ($disputes as $disputeRow) {
        if ((int) $disputeRow['order_id'] === (int) $requestedOrderId) {
            $existingDispute = $disputeRow;
            break;
        }
    }
}

$pageTitle = $user['role'] === 'admin' ? 'Order support' : 'Report an order issue';
require __DIR__ . '/includes/header.php';
?>
<section class="page-wrap">
    <div class="page-heading">
        <p class="eyebrow"><?php echo $user['role'] === 'admin' ? 'Private marketplace support' : 'Private order support'; ?></p>
        <h1><?php echo $user['role'] === 'admin' ? 'Order issue reports' : 'Report an order issue'; ?></h1>
        <p><?php echo $user['role'] === 'admin' ? 'Review reports privately and keep participants informed.' : 'Reports are shared only with the order participants and authorized support administrators.'; ?></p>
    </div>
    <?php if ($errors !== []): ?>
        <div class="notice notice-error" role="alert"><?php foreach ($errors as $error): ?><p><?php echo e($error); ?></p><?php endforeach; ?></div>
    <?php endif; ?>

    <?php if ($user['role'] !== 'admin' && $order !== null && $existingDispute === null && $order['status'] !== 'cancelled'): ?>
        <section class="panel dispute-form-panel">
            <h2>Order #<?php echo (int) $order['order_id']; ?> · <?php echo e($order['produce_name']); ?></h2>
            <form method="POST" class="review-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="report_dispute">
                <input type="hidden" name="order_id" value="<?php echo (int) $order['order_id']; ?>">
                <div class="form-field">
                    <label for="category">Issue type</label>
                    <select id="category" name="category" required>
                        <option value="">Choose an issue</option>
                        <option value="produce_quality">Produce quality</option>
                        <option value="quantity_mismatch">Quantity mismatch</option>
                        <option value="delivery">Delivery or collection</option>
                        <option value="payment">Payment</option>
                        <option value="communication">Communication</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="form-field">
                    <label for="details">Describe what happened</label>
                    <textarea id="details" name="details" rows="5" maxlength="4000" required><?php echo e(post_string('details')); ?></textarea>
                    <p class="form-help">Avoid sharing passwords, financial account credentials or other sensitive information.</p>
                </div>
                <button class="button button-primary" type="submit">Send private report</button>
            </form>
        </section>
    <?php endif; ?>

    <?php if ($disputes !== []): ?>
        <div class="dispute-list">
            <?php foreach ($disputes as $disputeRow): ?>
                <article class="panel dispute-card">
                    <div class="panel-heading">
                        <div>
                            <p class="eyebrow">Order #<?php echo (int) $disputeRow['order_id']; ?> · <?php echo e($disputeRow['produce_name']); ?></p>
                            <h2><?php echo e(ucwords(str_replace('_', ' ', $disputeRow['category']))); ?></h2>
                        </div>
                        <span class="status-pill status-<?php echo e($disputeRow['status']); ?>"><?php echo e($disputeRow['status']); ?></span>
                    </div>
                    <p><?php echo nl2br(e($disputeRow['details'])); ?></p>
                    <p class="panel-muted">Reported <?php echo e($disputeRow['created_at']); ?><?php if ($user['role'] === 'admin'): ?> by <?php echo e($disputeRow['reporter_name']); ?><?php endif; ?></p>
                    <?php if ($user['role'] === 'admin'): ?><p><strong>Buyer:</strong> <?php echo e($disputeRow['buyer_name']); ?> · <strong>Farmer:</strong> <?php echo e($disputeRow['farmer_name']); ?></p><?php endif; ?>
                    <?php if ($disputeRow['admin_response'] !== null && $disputeRow['admin_response'] !== ''): ?>
                        <div class="support-response"><strong>Support response</strong><p><?php echo nl2br(e($disputeRow['admin_response'])); ?></p></div>
                    <?php endif; ?>
                    <?php if ($user['role'] === 'admin'): ?>
                        <form method="POST" class="review-form">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="update_dispute">
                            <input type="hidden" name="dispute_id" value="<?php echo (int) $disputeRow['dispute_id']; ?>">
                            <div class="form-field">
                                <label for="status-<?php echo (int) $disputeRow['dispute_id']; ?>">Support status</label>
                                <select id="status-<?php echo (int) $disputeRow['dispute_id']; ?>" name="status">
                                    <?php foreach (['open', 'investigating', 'resolved', 'closed'] as $status): ?>
                                        <option value="<?php echo e($status); ?>"<?php echo $status === $disputeRow['status'] ? ' selected' : ''; ?>><?php echo e(ucfirst($status)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-field">
                                <label for="response-<?php echo (int) $disputeRow['dispute_id']; ?>">Reply to reporter</label>
                                <textarea id="response-<?php echo (int) $disputeRow['dispute_id']; ?>" name="admin_response" rows="3" maxlength="4000"><?php echo e($disputeRow['admin_response'] ?? ''); ?></textarea>
                            </div>
                            <button class="button button-primary" type="submit">Save and notify</button>
                        </form>
                    <?php else: ?>
                        <a class="button button-outline" href="order.php?id=<?php echo (int) $disputeRow['order_id']; ?>">Back to order</a>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php elseif ($user['role'] === 'admin'): ?>
        <div class="empty-state"><h2>No order issues reported</h2><p>New reports will appear here for private support review.</p></div>
    <?php elseif ($requestedOrderId && $existingDispute === null && ($order === null || $order['status'] === 'cancelled')): ?>
        <div class="empty-state"><h2>Order support is unavailable</h2><p>Cancelled orders cannot receive a new issue report.</p><a class="button button-outline" href="order.php?id=<?php echo (int) $requestedOrderId; ?>">Back to order</a></div>
    <?php else: ?>
        <div class="empty-state"><h2>No reports yet</h2><p>Your private order reports will appear here.</p><a class="button button-outline" href="dashboard.php">Back to dashboard</a></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
