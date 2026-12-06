<?php
require_once __DIR__ . '/includes/app.php';

$user = require_role('farmer', 'buyer');
$orderId = filter_var($_POST['order_id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$orderId) {
    http_response_code(400);
    exit('A valid order is required.');
}

$order = order_for_participant($conn, (int) $orderId, $user['user_id']);
if ($order === null) {
    http_response_code(404);
    exit('Order not found.');
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (post_string('action') !== 'submit_review' || $user['role'] !== 'buyer') {
        http_response_code(403);
        exit('This action is not available for your account.');
    }

    $rating = filter_var(post_string('rating'), FILTER_VALIDATE_INT);
    $reviewText = post_string('review_text');
    if ($order['status'] !== 'completed') {
        $errors[] = 'Only completed orders can be reviewed.';
    }
    if ($rating === false || $rating < 1 || $rating > 5) {
        $errors[] = 'Choose a rating from 1 to 5 stars.';
    }
    if (strlen($reviewText) > 1000) {
        $errors[] = 'Keep your review to 1,000 characters or fewer.';
    }

    if ($errors === []) {
        try {
            $conn->begin_transaction();
            $stmt = $conn->prepare(
                'INSERT INTO reviews (order_id, reviewer_id, farmer_id, rating, review_text)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->bind_param(
                'iiiis',
                $orderId,
                $user['user_id'],
                $order['farmer_id'],
                $rating,
                $reviewText
            );
            $stmt->execute();
            $stmt->close();
            notify_user(
                $conn,
                (int) $order['farmer_id'],
                'new_review',
                'A buyer reviewed your produce',
                'Order #' . $orderId . ' received a ' . $rating . '-star rating.',
                'order.php?id=' . $orderId
            );
            $conn->commit();
            set_flash('success', 'Thank you. Your order review has been submitted.');
            redirect('order.php?id=' . $orderId);
        } catch (mysqli_sql_exception $exception) {
            $conn->rollback();
            if ($exception->getCode() === 1062) {
                $errors[] = 'This order has already been reviewed.';
            } else {
                error_log('FarmConnect review save failed: ' . $exception->getMessage());
                $errors[] = 'Your review could not be saved right now. Please try again.';
            }
        }
    }
}

$stmt = $conn->prepare(
    'SELECT status, note, created_at FROM order_status_history
     WHERE order_id = ? ORDER BY history_id ASC'
);
$stmt->bind_param('i', $orderId);
$stmt->execute();
$history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$review = null;
if ($user['role'] === 'buyer') {
    $stmt = $conn->prepare('SELECT rating, review_text, created_at FROM reviews WHERE order_id = ? AND reviewer_id = ?');
    $stmt->bind_param('ii', $orderId, $user['user_id']);
    $stmt->execute();
    $review = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$stmt = $conn->prepare('SELECT dispute_id, status FROM order_disputes WHERE order_id = ?');
$stmt->bind_param('i', $orderId);
$stmt->execute();
$dispute = $stmt->get_result()->fetch_assoc();
$stmt->close();

$pageTitle = 'Track order';
require __DIR__ . '/includes/header.php';
?>
<section class="page-wrap">
    <div class="page-heading">
        <p class="eyebrow">Order tracking · #<?php echo (int) $order['order_id']; ?></p>
        <h1><?php echo e($order['produce_name']); ?></h1>
        <p><?php echo e($order['quantity']); ?> <?php echo e($order['unit']); ?> · KES <?php echo number_format((float) $order['total_amount'], 2); ?> · Current status: <strong><?php echo e($order['status']); ?></strong></p>
    </div>
    <?php if ($errors !== []): ?>
        <div class="notice notice-error" role="alert"><?php foreach ($errors as $error): ?><p><?php echo e($error); ?></p><?php endforeach; ?></div>
    <?php endif; ?>
    <div class="order-tracking-layout">
        <section class="panel">
            <div class="panel-heading"><h2>Order timeline</h2><a class="button button-outline" href="messages.php?order=<?php echo (int) $orderId; ?>">Message <?php echo $user['role'] === 'buyer' ? 'farmer' : 'buyer'; ?></a></div>
            <ol class="order-timeline">
                <?php foreach ($history as $event): ?>
                    <li>
                        <span class="timeline-marker" aria-hidden="true"></span>
                        <div>
                            <strong><?php echo e(ucfirst($event['status'])); ?></strong>
                            <?php if ($event['note'] !== ''): ?><p><?php echo e($event['note']); ?></p><?php endif; ?>
                            <time><?php echo e($event['created_at']); ?></time>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
        <aside class="panel">
            <h2>Order support</h2>
            <?php if ($dispute !== null): ?>
                <p>Dispute status: <span class="status-pill status-<?php echo e($dispute['status']); ?>"><?php echo e($dispute['status']); ?></span></p>
                <a class="button button-outline" href="disputes.php?order=<?php echo (int) $orderId; ?>">View dispute</a>
            <?php else: ?>
                <p>If there is a problem with this order, send a private report to the FarmConnect support team.</p>
                <a class="button button-outline" href="disputes.php?order=<?php echo (int) $orderId; ?>">Report an order issue</a>
            <?php endif; ?>

            <?php if ($user['role'] === 'buyer' && $order['status'] === 'completed'): ?>
                <hr class="panel-divider">
                <h2>Rate this farmer</h2>
                <?php if ($review !== null): ?>
                    <p class="listing-rating">Your rating: ★ <?php echo (int) $review['rating']; ?>/5</p>
                    <?php if ($review['review_text'] !== ''): ?><p><?php echo e($review['review_text']); ?></p><?php endif; ?>
                <?php else: ?>
                    <form method="POST" class="review-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="submit_review">
                        <input type="hidden" name="order_id" value="<?php echo (int) $orderId; ?>">
                        <div class="form-field">
                            <label for="rating">Rating</label>
                            <select id="rating" name="rating" required>
                                <option value="">Choose a rating</option>
                                <?php for ($stars = 5; $stars >= 1; $stars--): ?>
                                    <option value="<?php echo $stars; ?>"<?php echo isset($rating) && $rating === $stars ? ' selected' : ''; ?>><?php echo $stars; ?> star<?php echo $stars === 1 ? '' : 's'; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="form-field">
                            <label for="review_text">Review <span class="panel-muted">(optional)</span></label>
                            <textarea id="review_text" name="review_text" rows="4" maxlength="1000"><?php echo e($reviewText ?? ''); ?></textarea>
                        </div>
                        <button class="button button-primary" type="submit">Submit review</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </aside>
    </div>
    <p class="auth-switch"><a href="dashboard.php">← Back to dashboard</a></p>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
