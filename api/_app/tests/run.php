<?php
/**
 * Автотесты TimeUp (запуск: php tests/run.php). Работают с локальной базой timeup.
 * Каждый тест создаёт свои данные и удаляет их после себя.
 */
require __DIR__ . '/../includes/bootstrap.php';

$passed = $failed = 0;
function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  [OK]   $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  [FAIL] $name — " . $e->getMessage() . "\n";
    }
}
function same($exp, $act, string $msg = ''): void
{
    if ($exp != $act) throw new Exception("$msg ожидалось " . var_export($exp, true) . ', получено ' . var_export($act, true));
}

/** Создаёт тестового мастера, услугу и окно; возвращает [slotId, clientId, cleanup]. */
function fixture(string $startsAt = '+1 day', float $price = 1000): array
{
    global $pdo;
    $tag = bin2hex(random_bytes(3));
    $pdo->prepare("INSERT INTO tu_users (role, name, email, password_hash) VALUES ('specialist', 'Тест мастер', ?, 'x')")->execute(["m$tag@test.local"]);
    $mid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tu_users (role, name, email, password_hash) VALUES ('client', 'Тест клиент', ?, 'x')")->execute(["c$tag@test.local"]);
    $cid = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO tu_specialists (user_id, city_id, category_id, is_approved) VALUES (?, 1, 1, 1)')->execute([$mid]);
    $sp = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tu_services (specialist_id, title, duration_min, price) VALUES (?, 'Тестовая услуга', 60, ?)")->execute([$sp, $price]);
    $sv = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tu_slots (specialist_id, service_id, starts_at, price, old_price, status) VALUES (?, ?, ?, ?, ?, 'published')")
        ->execute([$sp, $sv, date('Y-m-d H:i:s', strtotime($startsAt)), $price * 0.8, $price]);
    $slot = (int)$pdo->lastInsertId();
    return [$slot, $cid, function () use ($pdo, $mid, $cid) { $pdo->prepare('DELETE FROM tu_users WHERE id IN (?, ?)')->execute([$mid, $cid]); }, $mid];
}

echo "Модуль расчёта цены (current_price)\n";
$now = strtotime('2026-12-10 12:00:00');
$slot = ['price' => 1000, 'min_price' => 800, 'price_drop' => 1];
test('TC-01 без снижения цена не меняется', function () use ($now) {
    same(1000.0, current_price(['price' => 1000, 'min_price' => 0, 'price_drop' => 0, 'starts_at' => '2026-12-10 13:00:00'], $now));
});
test('TC-02 больше чем за 24 ч — исходная цена', function () use ($slot, $now) {
    same(1000.0, current_price($slot + ['starts_at' => '2026-12-11 18:00:00'], $now));
});
test('TC-03 за 13 ч — середина интервала (900 ₽)', function () use ($slot, $now) {
    same(900.0, current_price($slot + ['starts_at' => '2026-12-11 01:00:00'], $now));
});
test('TC-04 менее чем за 2 ч — минимальная цена', function () use ($slot, $now) {
    same(800.0, current_price($slot + ['starts_at' => '2026-12-10 13:30:00'], $now));
});
test('TC-05 минимальная цена выше исходной игнорируется', function () use ($now) {
    same(1000.0, current_price(['price' => 1000, 'min_price' => 1200, 'price_drop' => 1, 'starts_at' => '2026-12-10 13:00:00'], $now));
});
test('TC-06 цена кратна 10 ₽', function () use ($slot, $now) {
    $p = current_price($slot + ['starts_at' => '2026-12-11 03:17:00'], $now);
    same(0, fmod($p, 10), 'остаток');
});

echo "Бронирование (book_slot)\n";
test('TC-07 успешное бронирование меняет статус окна и создаёт платёж', function () use ($pdo) {
    [$s, $c, $clean] = fixture();
    try {
        $b = book_slot($pdo, $s, $c);
        same('booked', $pdo->query("SELECT status FROM tu_slots WHERE id = $s")->fetchColumn(), 'статус окна');
        same('new', $pdo->query("SELECT status FROM tu_payments WHERE booking_id = $b")->fetchColumn(), 'платёж');
    } finally { $clean(); }
});
test('TC-08 повторное бронирование того же окна отклоняется', function () use ($pdo) {
    [$s, $c, $clean] = fixture();
    try {
        book_slot($pdo, $s, $c);
        try { book_slot($pdo, $s, $c); throw new Exception('второе бронирование прошло'); }
        catch (RuntimeException $e) { same('Окно уже занято или больше недоступно', $e->getMessage()); }
    } finally { $clean(); }
});
test('TC-09 нельзя забронировать прошедшее окно', function () use ($pdo) {
    [$s, $c, $clean] = fixture('-1 hour');
    try {
        try { book_slot($pdo, $s, $c); throw new Exception('бронь прошла'); } catch (RuntimeException $e) { /* ожидаемо */ }
    } finally { $clean(); }
});
test('TC-10 мастер не может забронировать своё окно', function () use ($pdo) {
    [$s, $c, $clean, $m] = fixture();
    try {
        try { book_slot($pdo, $s, $m); throw new Exception('бронь прошла'); }
        catch (RuntimeException $e) { same('Нельзя забронировать собственное окно', $e->getMessage()); }
    } finally { $clean(); }
});
test('TC-11 параллельное бронирование: 5 процессов — ровно одна запись', function () use ($pdo) {
    [$s, $c, $clean] = fixture();
    try {
        $procs = [];
        for ($i = 0; $i < 5; $i++) {
            $procs[] = proc_open([PHP_BINARY, __DIR__ . '/book_worker.php', (string)$s, (string)$c], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $out[] = $pipes;
        }
        $ok = 0;
        foreach ($procs as $i => $p) { $ok += trim(stream_get_contents($out[$i][1])) === 'OK' ? 1 : 0; proc_close($p); }
        same(1, $ok, 'успешных бронирований');
        same(1, (int)$pdo->query("SELECT COUNT(*) FROM tu_bookings WHERE slot_id = $s")->fetchColumn(), 'записей в БД');
    } finally { $clean(); }
});

echo "Каталог (find_slots)\n";
test('TC-12 забронированное окно не попадает в каталог', function () use ($pdo) {
    [$s, $c, $clean] = fixture();
    try {
        $ids = fn() => array_column(find_slots(['sort' => 'new'], 200), 'id');
        if (!in_array($s, $ids())) throw new Exception('свободного окна нет в каталоге');
        book_slot($pdo, $s, $c);
        if (in_array($s, $ids())) throw new Exception('занятое окно осталось в каталоге');
    } finally { $clean(); }
});
test('TC-13 фильтр по максимальной цене', function () {
    foreach (find_slots(['max_price' => 1500], 200) as $x) {
        if (min((float)$x['price'], (float)($x['min_price'] ?: $x['price'])) > 1500) throw new Exception("окно {$x['id']} дороже 1500");
    }
});
test('TC-14 SQL-инъекция в поиске не ломает запрос', function () {
    find_slots(['q' => "' OR 1=1 -- ", 'city' => "moskva'; DROP TABLE tu_users; --"], 5);
    global $pdo;
    same(true, (bool)$pdo->query("SHOW TABLES LIKE 'tu_users'")->fetchColumn(), 'таблица пользователей');
});
test('TC-15 экранирование вывода (XSS)', function () {
    same('&lt;script&gt;alert(1)&lt;/script&gt;', e('<script>alert(1)</script>'));
});

echo "\nИтого: пройдено $passed, ошибок $failed\n";
exit($failed ? 1 : 0);
