<?php
/**
 * Khởi tạo kết nối PDO tới MySQL/MariaDB.
 */

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
    DB_HOST,
    DB_PORT,
    DB_NAME,
    DB_CHARSET
);

$pdoOptions = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $pdoOptions);
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $e) {
    $logFile = (defined('LOG_PATH') ? LOG_PATH : dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs')
        . DIRECTORY_SEPARATOR . 'app.log';
    $logLine = sprintf("[%s] [DB_ERROR] %s\n", date('Y-m-d H:i:s'), $e->getMessage());
    @file_put_contents($logFile, $logLine, FILE_APPEND);

    throw $e;
}

$GLOBALS['pdo'] = $pdo;

return $pdo;
