<?php
/**
 * Применяет SQL-миграции из admin/migrations/*.sql по порядку, каждую один раз.
 * Запуск: администратором из браузера или из консоли (php admin/migrate.php).
 * База общая с другими сайтами, поэтому каждая команда может работать только с таблицами tu_*.
 */
require_once __DIR__ . '/../config/db.php';
if (PHP_SAPI !== 'cli') {
    require_once __DIR__ . '/../includes/bootstrap.php';
    $u = current_user();
    $hasUsers = (bool)$pdo->query("SHOW TABLES LIKE 'tu_users'")->fetchColumn();
    // До первой установки таблиц пользователей нет — разрешаем только первую установку
    if ($hasUsers && (!$u || $u['role'] !== 'admin')) { http_response_code(403); exit('Доступ только администратору'); }
    session_write_close();
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
}

$pdo->exec('CREATE TABLE IF NOT EXISTS tu_migrations (name VARCHAR(190) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$done = $pdo->query('SELECT name FROM tu_migrations')->fetchAll(PDO::FETCH_COLUMN);

function only_tu_tables(string $sql): bool
{
    $clean = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "''", $sql);
    preg_match_all('/\b(?:FROM|JOIN|INTO|UPDATE|TABLE|REFERENCES|EXISTS)\s+`?([A-Za-z_][A-Za-z0-9_]*)/i', $clean, $m);
    foreach ($m[1] as $t) {
        if (stripos($t, 'tu_') !== 0 && !in_array(strtoupper($t), ['IF', 'SELECT'], true)) return false;
    }
    return !preg_match('/\b(DROP\s+DATABASE|CREATE\s+DATABASE|USE\s)/i', $clean);
}

$files = glob(__DIR__ . '/migrations/*.sql');
sort($files);
$applied = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $done, true)) continue;
    $sql = preg_replace('/^--[^\n]*\n/m', '', file_get_contents($file));
    $statements = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql)), fn($s) => $s !== '');
    foreach ($statements as $s) {
        if (!only_tu_tables($s)) { echo "СТОП: $name затрагивает чужие таблицы:\n" . mb_substr($s, 0, 200) . "\n"; exit(1); }
    }
    try {
        foreach ($statements as $s) $pdo->exec($s);
        $pdo->prepare('INSERT INTO tu_migrations (name) VALUES (?)')->execute([$name]);
        echo "OK: $name (" . count($statements) . " команд)\n";
        $applied++;
    } catch (PDOException $e) {
        echo "ОШИБКА в $name: " . $e->getMessage() . "\n";
        exit(1);
    }
}
echo $applied ? "Применено миграций: $applied\n" : "Новых миграций нет\n";
