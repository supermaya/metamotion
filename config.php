<?php

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// FastComet 운영 서버의 config.php에서만 기존 DB 연결 정보를 입력하세요.
$fastCometDatabase = [
    'enabled' => false,
    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_NAME' => '',
    'DB_USER' => '',
    'DB_PASS' => null,
];

$dbKeys = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'];
$dbSettings = $fastCometDatabase['enabled']
    ? $fastCometDatabase
    : array_combine($dbKeys, array_map('getenv', $dbKeys));

define('DB_HOST', $dbSettings['DB_HOST'] ?: 'localhost');
define('DB_PORT', $dbSettings['DB_PORT'] === false || $dbSettings['DB_PORT'] === '' ? '3306' : $dbSettings['DB_PORT']);
define('DB_NAME', $dbSettings['DB_NAME']);
define('DB_USER', $dbSettings['DB_USER']);
define('DB_PASS', $dbSettings['DB_PASS'] ?? false);
unset($fastCometDatabase, $dbKeys, $dbSettings);

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_start();
}

function getDBConnection(): PDO
{
    try {
        if (!is_string(DB_NAME) || DB_NAME === '' || !is_string(DB_USER) || DB_USER === '' || !is_string(DB_PASS)) {
            throw new RuntimeException('Set the FastComet database settings in the server copy of config.php or configure DB_NAME, DB_USER and DB_PASS in the PHP environment.');
        }
        if (filter_var(DB_PORT, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) === false) {
            throw new RuntimeException('DB_PORT must be a valid TCP port.');
        }

        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        return new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (Exception $error) {
        if (PHP_SAPI === 'cli') {
            throw $error;
        }
        error_log('Database connection failed: ' . $error->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Database connection failed']);
        exit;
    }
}
