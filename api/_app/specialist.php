<?php
require __DIR__ . '/includes/bootstrap.php';
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT sp.*, u.name, c.name AS city_name, cat.name AS category_name, cat.slug AS category_slug FROM tu_specialists sp
    JOIN tu_users u ON u.id = sp.user_id JOIN tu_cities c ON c.id = sp.city_id JOIN tu_categories cat ON cat.id = sp.category_id
    WHERE sp.id = ? AND sp.is_approved = 1 AND u.status = 'active'");
$st->execute([$id]);
$sp = $st->fetch();
if (!$sp) {
    http_response_code(404);
    page_start(['title' => 'Мастер не найден', 'robots' => 'noindex']);
    echo '<section class="wrap narrow block"><h1>Мастер не найден</h1><p><a href="catalog.php">Перейти в каталог окон</a></p></section>';
    page_end();
    exit;
}
$services = $pdo->prepare('SELECT * FROM tu_services WHERE specialist_id = ? AND is_active = 1 ORDER BY price');
$services->execute([$id]);
$services = $services->fetchAll();
$slots = find_slots(['specialist' => $id], 12);
$rv = $pdo->prepare('SELECT r.*, u.name, sv.title FROM tu_reviews r JOIN tu_bookings b ON b.id = r.booking_id JOIN tu_users u ON u.id = b.client_id
    JOIN tu_slots s ON s.id = b.slot_id JOIN tu_services sv ON sv.id = s.service_id WHERE s.specialist_id = ? AND r.is_visible = 1 ORDER BY r.created_at DESC LIMIT 20');
$rv->execute([$id]);
$reviews = $rv->fetchAll();

page_start([
    'title' => $sp['name'] . ' — ' . mb_strtolower($sp['category_name']) . ', ' . $sp['city_name'],
    'description' => "{$sp['name']}: {$sp['about']} Свободные окна со скидкой, отзывы клиентов и запись онлайн в TimeUp.",
    'path' => 'specialist.php?id=' . $id,
    'crumbs' => [[$sp['category_name'], 'catalog.php?category=' . $sp['category_slug']], [$sp['name'], 'specialist.php?id=' . $id]],
    'jsonld' => [[
        '@context' => 'https://schema.org', '@type' => 'LocalBusiness', 'name' => $sp['name'], 'description' => $sp['about'],
        'image' => base_url() . ($sp['photo'] ?: 'img/avatar.svg'), 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $sp['city_name'], 'streetAddress' => $sp['address']],
        'aggregateRating' => $sp['reviews_count'] ? ['@type' => 'AggregateRating', 'ratingValue' => (float)$sp['rating'], 'reviewCount' => (int)$sp['reviews_count']] : null,
        'review' => array_map(fn($r) => ['@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => $r['name']], 'reviewRating' => ['@type' => 'Rating', 'ratingValue' => (int)$r['rating']], 'reviewBody' => $r['text']], array_slice($reviews, 0, 5)),
    ]],
]);
?>
<section class="wrap block profile">
  <img class="ava ava--xl" src="<?= e($sp['photo'] ?: 'img/avatar.svg') ?>" width="120" height="120" alt="<?= e($sp['name']) ?>">
  <div>
    <p class="eyebrow"><?= e($sp['category_name']) ?></p>
    <h1><?= e($sp['name']) ?></h1>
    <p class="muted">★ <?= number_format((float)$sp['rating'], 1, ',', '') ?> · <?= (int)$sp['reviews_count'] ?> отзывов · <?= e($sp['city_name']) ?>, <?= e($sp['district']) ?> · <?= e($sp['address']) ?></p>
    <p><?= e($sp['about']) ?></p>
  </div>
</section>
<section class="wrap block">
  <h2>Свободные окна</h2>
  <div class="grid"><?php foreach ($slots as $s) echo slot_card($s); ?></div>
  <?php if (!$slots): ?><p class="muted">Сейчас свободных окон нет.</p><?php endif; ?>
</section>
<section class="wrap block two">
  <div>
    <h2>Услуги и цены</h2>
    <table class="table">
      <thead><tr><th>Услуга</th><th>Длительность</th><th>Цена</th></tr></thead>
      <tbody><?php foreach ($services as $v): ?><tr><td><?= e($v['title']) ?></td><td><?= (int)$v['duration_min'] ?> мин</td><td><?= money($v['price']) ?></td></tr><?php endforeach; ?></tbody>
    </table>
  </div>
  <div>
    <h2>Отзывы</h2>
    <?php foreach ($reviews as $r): ?>
      <blockquote class="review"><p class="stars" aria-label="Оценка <?= (int)$r['rating'] ?> из 5"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></p>
        <p><?= e($r['text']) ?></p><footer class="small muted"><?= e($r['name']) ?> · <?= e($r['title']) ?> · <?= e(ru_date($r['created_at'], false)) ?></footer></blockquote>
    <?php endforeach; ?>
    <?php if (!$reviews): ?><p class="muted">Отзывов пока нет.</p><?php endif; ?>
  </div>
</section>
<?php page_end();
