<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/db.php';

$email = $argv[1] ?? '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php promote_admin.php user@example.com\n");
    exit(1);
}

$stmt = $conn->prepare("UPDATE users SET role = 'admin' WHERE email = ?");
$stmt->bind_param('s', $email);
$stmt->execute();

if ($stmt->affected_rows !== 1) {
    fwrite(STDERR, "No matching account was promoted. Check the email and try again.\n");
    exit(1);
}

echo "Admin access granted. The user must log out and back in for the new role to take effect.\n";
