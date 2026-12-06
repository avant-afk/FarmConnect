<?php
require_once __DIR__ . '/includes/app.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function message_api_response(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$user = current_user();
if ($user === null) {
    message_api_response(401, ['error' => 'Log in to access order messages.']);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $orderId = filter_var($_GET['order'] ?? null, FILTER_VALIDATE_INT);
    $after = filter_var($_GET['after'] ?? '0', FILTER_VALIDATE_INT);
    if (!$orderId || $after === false || $after < 0) {
        message_api_response(400, ['error' => 'Choose a valid order conversation.']);
    }

    $order = order_for_participant($conn, (int) $orderId, $user['user_id']);
    if ($order === null) {
        message_api_response(404, ['error' => 'Order conversation not found.']);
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
         WHERE m.order_id = ? AND m.message_id > ?
         ORDER BY m.message_id ASC
         LIMIT 100'
    );
    $stmt->bind_param('ii', $orderId, $after);
    $stmt->execute();
    $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    message_api_response(200, ['messages' => $messages]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    message_api_response(405, ['error' => 'Method not allowed.']);
}

verify_csrf();
$orderId = filter_var(post_string('order_id'), FILTER_VALIDATE_INT);
$message = post_string('message');
if (!$orderId || $message === '' || strlen($message) > 2000) {
    message_api_response(422, ['error' => 'Messages must contain 1 to 2,000 characters.']);
}

$order = order_for_participant($conn, (int) $orderId, $user['user_id']);
if ($order === null) {
    message_api_response(404, ['error' => 'Order conversation not found.']);
}

try {
    $conn->begin_transaction();
    $stmt = $conn->prepare(
        'INSERT INTO order_messages (order_id, sender_id, message) VALUES (?, ?, ?)'
    );
    $stmt->bind_param('iis', $orderId, $user['user_id'], $message);
    $stmt->execute();
    $messageId = $stmt->insert_id;
    $stmt->close();
    $recipientId = (int) $user['user_id'] === (int) $order['buyer_id']
        ? (int) $order['farmer_id']
        : (int) $order['buyer_id'];
    notify_user(
        $conn,
        $recipientId,
        'order_message',
        'New order message',
        'You have a new message about order #' . $orderId . '.',
        'messages.php?order=' . $orderId
    );
    $conn->commit();

    message_api_response(201, [
        'message' => [
            'message_id' => $messageId,
            'sender_id' => $user['user_id'],
            'message' => $message,
            'created_at' => date('Y-m-d H:i:s'),
            'sender_name' => $user['full_name'],
        ],
    ]);
} catch (mysqli_sql_exception $exception) {
    $conn->rollback();
    error_log('FarmConnect message database error: ' . $exception->getMessage());
    message_api_response(500, ['error' => 'The message could not be sent right now.']);
}
