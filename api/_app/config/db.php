<?php
/**
 * Подключение к базе данных TimeUp.
 * Локально (XAMPP) — база timeup, пользователь root без пароля.
 * На хостинге Beget — общая база с GameZone, таблицы с префиксом tu_;
 * доступ берётся из config.php GameZone, чтобы пароль не хранился в репозитории.
 * Переменные окружения DB_HOST, DB_NAME, DB_USER, DB_PASS имеют приоритет.
 */
$shared = __DIR__ . '/../../GameZone/config.php';
if (!defined('DB_NAME') && is_file($shared)) {
    require_once $shared;
}

$host = $_SERVER['HTTP_HOST'] ?? 'cli';
$isLocal = PHP_SAPI === 'cli' || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host);

if ($isLocal && !getenv('DB_NAME')) {
    $cfg = ['127.0.0.1', 'timeup', 'root', ''];
} else {
    $cfg = [
        getenv('DB_HOST') ?: (defined('DB_HOST') ? DB_HOST : 'localhost'),
        getenv('DB_NAME') ?: (defined('DB_NAME') ? DB_NAME : ''),
        getenv('DB_USER') ?: (defined('DB_USER') ? DB_USER : ''),
        getenv('DB_PASS') ?: (defined('DB_PASS') ? DB_PASS : ''),
    ];
}

$opts = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];
// Облачная БД (TiDB Cloud на Vercel) принимает только TLS-подключения
if (getenv('DB_SSL')) {
    $opts[PDO::MYSQL_ATTR_SSL_CA] = __DIR__ . '/ca.pem';
}
$port = getenv('DB_PORT') ?: '3306';
try {
    $pdo = new PDO("mysql:host={$cfg[0]};port={$port};dbname={$cfg[1]};charset=utf8mb4", $cfg[2], $cfg[3], $opts);
    $pdo->exec("SET time_zone = '+03:00'");
} catch (PDOException $e) {
    error_log('TimeUp DB: ' . $e->getMessage());
    http_response_code(500);
    exit('Сервис временно недоступен. Попробуйте позже.');
}
