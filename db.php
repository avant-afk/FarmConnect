<?php

$appEnvironment = strtolower((string) (getenv('APP_ENV') ?: 'development'));
$configPath = getenv('FARMCONNECT_CONFIG_FILE')
    ?: dirname(__DIR__) . DIRECTORY_SEPARATOR . 'farmer-market-config.php';
$databaseConfig = [];

if (is_file($configPath)) {
    $loadedConfig = require $configPath;
    if (!is_array($loadedConfig)) {
        http_response_code(500);
        exit('FarmConnect database configuration must return an array.');
    }
    $databaseConfig = $loadedConfig;
}

$configValue = static function (string $key, string $environmentVariable, string $default) use ($databaseConfig): string {
    $environmentValue = getenv($environmentVariable);
    if ($environmentValue !== false) {
        return $environmentValue;
    }

    $configuredValue = $databaseConfig[$key] ?? null;
    return is_string($configuredValue) ? $configuredValue : $default;
};

$host = $configValue('host', 'DB_HOST', $appEnvironment === 'production' ? '' : 'localhost');
$username = $configValue('username', 'DB_USER', $appEnvironment === 'production' ? '' : 'root');
$password = $configValue('password', 'DB_PASSWORD', '');
$database = $configValue('database', 'DB_NAME', $appEnvironment === 'production' ? '' : 'farmer_market_db');

if (
    $appEnvironment === 'production'
    && ($host === '' || $username === '' || $password === '' || $database === '')
) {
    http_response_code(500);
    exit('FarmConnect production database settings are incomplete. Contact the site administrator.');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($host, $username, $password, $database);
    $conn->set_charset("utf8mb4");
} catch (mysqli_sql_exception $exception) {
    error_log("FarmConnect database connection failed: " . $exception->getMessage());
    http_response_code(500);
    exit("FarmConnect is temporarily unable to reach its database. Please try again later.");
}

?>