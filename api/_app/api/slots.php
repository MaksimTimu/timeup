<?php
/**
 * REST API каталога: GET api/slots.php?city=&category=&date=&max_price=&q=&sort=&limit=
 * Возвращает JSON со списком свободных окон и текущей ценой (используется для живого обновления цен на странице).
 */
require __DIR__ . '/../includes/bootstrap.php';
session_write_close();
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
if (!empty($_GET['ids'])) {
    // Текущие цены и статусы конкретных окон
    $ids = array_slice(array_filter(array_map('intval', explode(',', (string)$_GET['ids']))), 0, 50);
    $out = [];
    if ($ids) {
        $st = $pdo->prepare('SELECT id, starts_at, price, min_price, price_drop, status FROM tu_slots WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute($ids);
        foreach ($st as $s) $out[] = ['id' => (int)$s['id'], 'status' => $s['status'], 'price' => current_price($s)];
    }
    echo json_encode(['items' => $out], JSON_UNESCAPED_UNICODE);
    exit;
}
$total = 0;
$limit = max(1, min(50, (int)($_GET['limit'] ?? 20)));
$items = find_slots($_GET, $limit, 0, $total);
echo json_encode([
    'total' => $total,
    'items' => array_map(fn($s) => [
        'id' => (int)$s['id'], 'title' => $s['title'], 'starts_at' => date('c', strtotime($s['starts_at'])), 'duration_min' => (int)$s['duration_min'],
        'price' => current_price($s), 'old_price' => (float)($s['old_price'] ?: $s['service_price']), 'specialist' => $s['specialist_name'],
        'category' => $s['category_name'], 'city' => $s['city_name'], 'district' => $s['district'], 'rating' => (float)$s['rating'],
        'url' => base_url() . 'slot.php?id=' . $s['id'],
    ], $items),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
