<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

loadProjectEnv(dirname(__DIR__) . '/.env');

/**
 * Returns a hardened PDO connection to MySQL using least-privilege credentials from .env.
 */
function getDbConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = envValue('DB_HOST', '127.0.0.1');
    $port = envValue('DB_PORT', '8889');
    $socket = envValue('DB_SOCKET', '');
    $dbName = envValue('DB_NAME', 'marriage_abuy');
    $dbUser = envValue('DB_USER', '');
    $dbPass = envValue('DB_PASS', '');

    if ($dbUser === '' || $dbPass === '') {
        throw new RuntimeException('Database credentials are not configured in .env');
    }

    // TODO(security): Configure MySQL TLS/mTLS (PDO::MYSQL_ATTR_SSL_CA / KEY / CERT) when connecting to a remote database host in production.
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if ($socket !== '' && file_exists($socket)) {
        $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $socket, $dbName);
    } else {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbName);
    }

    $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
    return $pdo;
}
