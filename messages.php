<?php
require_once __DIR__ . '/includes/app.php';

$user = require_role('farmer', 'buyer');
$orderId = filter_var($_GET['order'] ?? null, FILTER_VALIDATE_INT);
if (!$orderId) {
    http_response_code(400);
    exit('A valid order is required.');
}

$order = order_for_participant($conn, (int) $orderId, $user['user_id']);
if ($order === null) {
    http_response_code(404);
    exit('Order conversation not found.');
}

$stmt = $conn->prepare(
    'UPDATE order_messages SET read_at = CURRENT_TIMESTAMP
     WHERE order_id = ? AND sender_id <> ? AND read_at IS NULL'
);
$stmt->bind_param('ii', $orderId, $user['user_id']);
$stmt->execute();
$stmt->close();

$stmt = $conn->prepare(
    'SELECT m.message_id, m.sender_id, m.message, m.created_at, u.full_name AS sender_name
     FROM order_messages m
     INNER JOIN users u ON u.user_id = m.sender_id
     WHERE m.order_id = ? ORDER BY m.message_id ASC LIMIT 200'
);
$stmt->bind_param('i', $orderId);
$stmt->execute();
$messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$lastMessageId = $messages === [] ? 0 : (int) end($messages)['message_id'];

$pageTitle = 'Order conversation';
require __DIR__ . '/includes/header.php';
?>
<section class="page-wrap">
    <div class="page-heading">
        <p class="eyebrow">Private order conversation · #<?php echo (int) $order['order_id']; ?></p>
        <h1><?php echo e($order['produce_name']); ?></h1>
        <p>
            <?php if ($user['role'] === 'farmer'): ?>
                Chat with buyer <?php echo e($order['buyer_name']); ?> about this order.
            <?php else: ?>
                Chat with farmer <?php echo e($order['farmer_name']); ?> about this order.
            <?php endif; ?>
            · <?php echo e($order['county']); ?>
        </p>
    </div>
    <section class="panel conversation" data-conversation data-order-id="<?php echo (int) $orderId; ?>" data-user-id="<?php echo $user['user_id']; ?>" data-csrf="<?php echo e(csrf_token()); ?>" data-last-id="<?php echo $lastMessageId; ?>">
        <div class="conversation-messages" data-message-list aria-live="polite">
            <?php if ($messages === []): ?>
                <p class="conversation-empty" data-conversation-empty>No messages yet. Send a message to start the conversation.</p>
            <?php endif; ?>
            <?php foreach ($messages as $message): ?>
                <article class="message-bubble<?php echo (int) $message['sender_id'] === $user['user_id'] ? ' message-own' : ''; ?>" data-message-id="<?php echo (int) $message['message_id']; ?>">
                    <div class="message-meta"><strong><?php echo e($message['sender_name']); ?></strong><time><?php echo e($message['created_at']); ?></time></div>
                    <p><?php echo nl2br(e($message['message'])); ?></p>
                </article>
            <?php endforeach; ?>
        </div>
        <form class="conversation-form" data-message-form>
            <label for="message-body">Message</label>
            <textarea id="message-body" name="message" maxlength="2000" rows="3" placeholder="Write a message about this order…" required></textarea>
            <div class="conversation-form-footer">
                <p class="form-help" data-message-status>Messages are visible only to this buyer and farmer.</p>
                <button class="button button-primary" type="submit">Send message</button>
            </div>
        </form>
    </section>
    <p class="auth-switch"><a href="dashboard.php">← Back to dashboard</a></p>
</section>
<script src="messages.js?v=<?php echo filemtime(__DIR__ . '/messages.js'); ?>" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
