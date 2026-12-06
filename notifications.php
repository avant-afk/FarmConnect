<?php
require_once __DIR__ . '/includes/app.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post_string('action');
    if ($action === 'mark_read') {
        $notificationId = filter_var(post_string('notification_id'), FILTER_VALIDATE_INT);
        if (!$notificationId) {
            http_response_code(400);
            exit('Choose a valid notification.');
        }
        $stmt = $conn->prepare(
            'UPDATE notifications SET read_at = CURRENT_TIMESTAMP
             WHERE notification_id = ? AND user_id = ? AND read_at IS NULL'
        );
        $stmt->bind_param('ii', $notificationId, $user['user_id']);
        $stmt->execute();
        $stmt->close();
    } elseif ($action === 'mark_all_read') {
        $stmt = $conn->prepare(
            'UPDATE notifications SET read_at = CURRENT_TIMESTAMP
             WHERE user_id = ? AND read_at IS NULL'
        );
        $stmt->bind_param('i', $user['user_id']);
        $stmt->execute();
        $stmt->close();
    } else {
        http_response_code(400);
        exit('Choose a valid notification action.');
    }

    redirect('notifications.php');
}

$stmt = $conn->prepare(
    'SELECT notification_id, notification_type, title, body, target_path, created_at, read_at
     FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT 100'
);
$stmt->bind_param('i', $user['user_id']);
$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Notifications';
require __DIR__ . '/includes/header.php';
?>
<section class="page-wrap">
    <div class="page-heading">
        <p class="eyebrow">Your account updates</p>
        <h1>Notifications</h1>
        <p>Order updates, new messages and marketplace activity for your account.</p>
    </div>
    <?php if ($notifications !== []): ?>
        <form method="POST" class="notification-actions">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button class="button button-outline" type="submit">Mark all as read</button>
        </form>
        <div class="notification-list">
            <?php foreach ($notifications as $notification): ?>
                <article class="notification-card<?php echo $notification['read_at'] === null ? ' notification-unread' : ''; ?>">
                    <div class="notification-copy">
                        <p class="eyebrow"><?php echo e(str_replace('_', ' ', $notification['notification_type'])); ?></p>
                        <h2><?php echo e($notification['title']); ?></h2>
                        <p><?php echo e($notification['body']); ?></p>
                        <time><?php echo e($notification['created_at']); ?></time>
                    </div>
                    <div class="table-actions">
                        <a class="button button-primary" href="<?php echo e($notification['target_path']); ?>">Open</a>
                        <?php if ($notification['read_at'] === null): ?>
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="notification_id" value="<?php echo (int) $notification['notification_id']; ?>">
                                <button class="button button-outline" type="submit">Mark read</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-state"><h2>You're all caught up</h2><p>Important updates about your orders and conversations will appear here.</p></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
