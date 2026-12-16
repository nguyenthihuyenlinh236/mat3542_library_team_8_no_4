<?php
declare(strict_types=1);

function env_value(string $name, ?string $default = null, bool $required = false): string
{
    $value = getenv($name);
    if ($value === false) {
        $value = $default;
    }

    if ($required && ($value === null || $value === '')) {
        throw new RuntimeException('Missing required database configuration: ' . $name);
    }

    return (string) $value;
}

function db(): PDO
{
    // Reuse one connection per request instead of opening one for every query.
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $port = filter_var(env_value('DB_PORT', '3306'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    if ($port === false) {
        throw new RuntimeException('Invalid database configuration: DB_PORT must be between 1 and 65535.');
    }

    $config = [
        'host' => env_value('DB_HOST', '127.0.0.1'),
        'port' => $port,
        'name' => env_value('DB_NAME', null, true),
        'username' => env_value('DB_USER', null, true),
        'password' => env_value('DB_PASSWORD', ''),
        'timezone' => env_value('DB_TIMEZONE', '+07:00'),
    ];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['name']
    );

    $connection = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);
    $timezone = $connection->quote($config['timezone']);
    $connection->exec('SET time_zone = ' . $timezone);
    return $connection;
}
