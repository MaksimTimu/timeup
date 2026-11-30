<?php
require __DIR__ . '/includes/bootstrap.php';
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT s.*, sv.title, sv.duration_min, sv.price AS service_price, u.name AS specialist_name, u.id AS owner_id,
    sp.id AS sp_id, sp.photo, sp.rating, sp.reviews_count, sp.district, sp.address, sp.about, c.name AS city_name, cat.name AS category_name, cat.slug AS category_slug
    FROM tu_slots s JOIN tu_services sv ON sv.id = s.service_id JOIN tu_specialists sp ON sp.id = s.specialist_id
    JOIN tu_users u ON u.id = sp.user_id JOIN tu_cities c ON c.id = sp.city_id JOIN tu_categories cat ON cat.id = sp.category_id WHERE s.id = ?');
$st->execute([$id]);
$s = $st->fetch();
if (!$s) {
    http_response_code(404);
    page_start(['title' => 'Окно не найдено', 'robots' => 'noindex']);
    echo '<section class="wrap narrow block"><h1>Окно не найдено</h1><p>Возможно, ссылка устарела. <a href="catalog.php">Перейти в каталог окон</a></p></section>';
    page_end();
    exit;
}
$u = current_user();
$isOwner = $u && (int)$u['id'] === (int)$s['owner_id'];
$isAdmin = $u && $u['role'] === 'admin';
// Окно уже недоступно: посетителя переводим в каталог той же категории (ФТ-25, требование SEO 4.9)
if ($s['status'] !== 'published' && !$isOwner && !$isAdmin) {
    $mine = false;
    if ($u) {
        $q = $pdo->prepare('SELECT 1 FROM tu_bookings WHERE slot_id = ? AND client_id = ?');
        $q->execute([$id, $u['id']]);
        $mine = (bool)$q->fetchColumn();
    }
    if (!$mine) {
        flash('Это окно уже занято или снято. Посмотрите другие свободные окна.', 'warn');
        header('Location: catalog.php?category=' . urlencode($s['category_slug']), true, 302);
        exit;
    }
}
$cur = current_price($s);
$old = (float)($s['old_price'] ?: $s['service_price']);
$more = find_slots(['specialist' => $s['sp_id']], 4);
$more = array_values(array_filter($more, fn($x) => (int)$x['id'] !== $id));
$end = date('H:i', strtotime($s['starts_at']) + $s['duration_min'] * 60);

page_start([
    'title' => $s['title'] . ' — ' . ru_date($s['starts_at']) . ', ' . money($cur),
    'description' => "Свободное окно: {$s['title']} у мастера {$s['specialist_name']} ({$s['city_name']}, {$s['district']}). " . ru_date($s['starts_at']) . ', цена ' . money($cur) . ($old > $cur ? ' вместо ' . money($old) : '') . '. Запись онлайн.',
    'path' => 'slot.php?id=' . $id,
    'crumbs' => [['Каталог окон', 'catalog.php'], [$s['category_name'], 'catalog.php?category=' . $s['category_slug']], [$s['title'], 'slot.php?id=' . $id]],
    'jsonld' => [[
        '@context' => 'https://schema.org', '@type' => 'Service', 'name' => $s['title'], 'serviceType' => $s['category_name'],
        'provider' => ['@type' => 'LocalBusiness', 'name' => $s['specialist_name'], 'address' => $s['city_name'] . ', ' . $s['address'],
            'aggregateRating' => $s['reviews_count'] ? ['@type' => 'AggregateRating', 'ratingValue' => (float)$s['rating'], 'reviewCount' => (int)$s['reviews_count']] : null],
        'offers' => ['@type' => 'Offer', 'price' => $cur, 'priceCurrency' => 'RUB', 'availability' => $s['status'] === 'published' ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
            'validThrough' => date('c', strtotime($s['starts_at']))],
    ]],
]);
?>
<section class="wrap block slot-page">
  <div class="slot-page__main">
    <p class="eyebrow"><?= e($s['category_name']) ?></p>
    <h1><?= e($s['title']) ?></h1>
    <p class="slot-page__when"><b><?= e(ru_date($s['starts_at'])) ?>–<?= $end ?></b> · <?= (int)$s['duration_min'] ?> минут</p>
    <?php if ($s['status'] !== 'published'): ?><p class="alert alert--warn">Статус окна: <?= e(SLOT_STATUS[$s['status']]) ?><?= $s['reject_reason'] ? ' — ' . e($s['reject_reason']) : '' ?></p><?php endif; ?>
    <div class="master card">
      <img class="ava ava--lg" src="<?= e($s['photo'] ?: 'img/avatar.svg') ?>" width="72" height="72" alt="<?= e($s['specialist_name']) ?>">
      <div>
        <h2 class="h3"><a href="specialist.php?id=<?= (int)$s['sp_id'] ?>"><?= e($s['specialist_name']) ?></a></h2>
        <p class="muted">★ <?= number_format((float)$s['rating'], 1, ',', '') ?> · <?= (int)$s['reviews_count'] ?> отзывов · <?= e($s['city_name']) ?>, <?= e($s['district']) ?></p>
        <p><?= e($s['about']) ?></p>
        <p class="small">Адрес: <?= e($s['address']) ?></p>
      </div>
    </div>
  </div>
  <aside class="card buy" aria-label="Бронирование">
    <p class="price price--lg"><b data-price><?= money($cur) ?></b><?php if ($old > $cur): ?> <s><?= money($old) ?></s> <span class="tag tag--hot">−<?= (int)round(100 - $cur / $old * 100) ?>%</span><?php endif; ?></p>
    <?php if ($s['price_drop'] && $s['min_price'] > 0): ?><p class="small drop">Цена снижается до <?= money($s['min_price']) ?> за 2 часа до начала</p><?php endif; ?>
    <p class="small muted">Начало через <span data-countdown="<?= e(date('c', strtotime($s['starts_at']))) ?>">…</span></p>
    <?php if ($s['status'] === 'published' && !$isOwner): ?>
      <form method="post" action="book.php" class="stack">
        <?= csrf_field() ?>
        <input type="hidden" name="slot_id" value="<?= $id ?>">
        <label>Комментарий мастеру (необязательно)<textarea name="comment" rows="2" maxlength="255"></textarea></label>
        <button class="btn btn--block" type="submit"><?= $u ? 'Забронировать' : 'Войти и забронировать' ?></button>
      </form>
      <p class="small muted">Бесплатная отмена не позднее чем за 2 часа до начала.</p>
    <?php elseif ($isOwner): ?>
      <a class="btn btn--block btn--ghost" href="pro.php#slots">Управлять окном</a>
    <?php endif; ?>
    <?php if ($u && !$isOwner): ?>
      <details class="complain"><summary>Пожаловаться на окно</summary>
        <form method="post" action="complaint.php" class="stack"><?= csrf_field() ?><input type="hidden" name="slot_id" value="<?= $id ?>">
          <label>Что не так?<textarea name="text" rows="3" required minlength="10" maxlength="1000"></textarea></label>
          <button class="btn btn--sm btn--ghost" type="submit">Отправить жалобу</button></form>
      </details>
    <?php endif; ?>
  </aside>
</section>
<?php if ($more): ?>
<section class="wrap block">
  <h2>Другие окна этого мастера</h2>
  <div class="grid"><?php foreach ($more as $m) echo slot_card($m); ?></div>
</section>
<?php endif;
page_end();
