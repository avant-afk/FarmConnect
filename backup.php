<?php
require_once __DIR__ . '/includes/app.php';

require_role('admin');

$candidates = [
    getenv('MYSQLDUMP_PATH') ?: '',
    'C:\\xampp\\mysql\\bin\\mysqldump.exe',
    'mysqldump',
];
$dumpProgram = null;
foreach ($candidates as $candidate) {
    if ($candidate !== '' && (is_file($candidate) || $candidate === 'mysqldump')) {
        $dumpProgram = $candidate;
        break;
    }
}
if ($dumpProgram === null) {
    http_response_code(503);
    exit('Database backup is unavailable: mysqldump was not found. Configure MYSQLDUMP_PATH or install MySQL client tools.');
}

foreach ([$host, $username, $password, $database] as $configValue) {
    if (preg_match('/[\r\n]/', $configValue)) {
        http_response_code(500);
        exit('Database backup configuration is invalid.');
    }
}

$optionValue = static function (string $value): string {
    return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
};

$optionFile = tempnam(sys_get_temp_dir(), 'fc-client-');
$backupFile = tempnam(sys_get_temp_dir(), 'fc-backup-');
if ($optionFile === false || $backupFile === false) {
    if (is_string($optionFile) && is_file($optionFile)) {
        unlink($optionFile);
    }
    if (is_string($backupFile) && is_file($backupFile)) {
        unlink($backupFile);
    }
    http_response_code(500);
    exit('Could not create temporary files for the database backup.');
}

$optionContents = "[client]\n"
    . 'host=' . $optionValue($host) . "\n"
    . 'user=' . $optionValue($username) . "\n"
    . 'password=' . $optionValue($password) . "\n"
    . "default-character-set=utf8mb4\n";

if (file_put_contents($optionFile, $optionContents, LOCK_EX) === false) {
    unlink($optionFile);
    unlink($backupFile);
    http_response_code(500);
    exit('Could not prepare database backup settings.');
}
@chmod($optionFile, 0600);

$command = [
    $dumpProgram,
    '--defaults-extra-file=' . $optionFile,
    '--single-transaction',
    '--skip-lock-tables',
    '--routines',
    '--triggers',
    '--databases',
    $database,
];
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $backupFile, 'wb'],
    2 => ['pipe', 'w'],
];

$process = proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
if (!is_resource($process)) {
    unlink($optionFile);
    unlink($backupFile);
    http_response_code(500);
    exit('Could not start the database backup process.');
}

fclose($pipes[0]);
$errorOutput = stream_get_contents($pipes[2]);
fclose($pipes[2]);
$exitCode = proc_close($process);
unlink($optionFile);

if ($exitCode !== 0 || !is_file($backupFile) || filesize($backupFile) === 0) {
    error_log('FarmConnect database backup failed: ' . trim((string) $errorOutput));
    unlink($backupFile);
    http_response_code(500);
    exit('Database backup failed. Check the server error log and MySQL client configuration.');
}

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="farmconnect-backup-' . date('Y-m-d-His') . '.sql"');
header('Content-Length: ' . filesize($backupFile));
header('X-Content-Type-Options: nosniff');
readfile($backupFile);
unlink($backupFile);
