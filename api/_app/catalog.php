<?php
require __DIR__ . '/includes/bootstrap.php';
$d = dicts();
$f = [
    'q' => trim((string)($_GET['q'] ?? '')),
    'city' => (string)($_GET['city'] ?? ''),
    'category' => (string)($_GET['category'] ?? ''),
    'date' => (string)($_GET['date'] ?? ''),
    'max_price' => (int)($_GET['max_price'] ?? 0) ?: '',
    'sort' => (string)($_GET['sort'] ?? 'soon'),
];
$per = 12;
$page = max(1, (int)($_GET['page'] ?? 1));
$total = 0;
$slots = find_slots($f, $per, ($page - 1) * $per, $total);

// Заголовок и описание зависят от выбранной категории и города (посадочные страницы для SEO)
$catName = $cityName = '';
foreach ($d['categories'] as $c) if ($c['slug'] === $f['category']) $catName = $c['name'];
foreach ($d['cities'] as $c) if ($c['slug'] === $f['city']) $cityName = $c['name'];
$h1 = ($catName ? $catName . ': свободные окна' : 'Свободные окна мастеров') . ($cityName ? ' — ' . $cityName : '');
$filtered = $f['q'] || $f['date'] || $f['max_price'] || $page > 1 || ($f['sort'] !== 'soon');
$path = 'catalog.php' . ($f['category'] || $f['city'] ? '?' . http_build_query(array_filter(['category' => $f['category'], 'city' => $f['city']])) : '');

page_start([
    'title' => $h1,
    'description' => ($catName ?: 'Маникюр, стрижки, массаж, репетиторы') . ($cityName ? ' в городе ' . $cityName : '') . ': горящие окна со скидкой до 30%. Фильтры по дате, цене и району, запись онлайн без переписки.',
    'path' => $path,
    'robots' => $filtered ? 'noindex, follow' : 'index, follow',
    'crumbs' => array_values(array_filter([['Каталог окон', 'catalog.php'], $catName ? [$catName, 'catalog.php?category=' . $f['category']] : null])),
    'jsonld' => [['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $h1, 'numberOfItems' => $total,
        'itemListElement' => array_map(fn($s, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => base_url() . 'slot.php?id=' . $s['id'], 'name' => $s['title']], $slots, array_keys($slots))]],
]);
?>
<section class="wrap block">
  <h1><?= e($h1) ?></h1>
  <form class="filters" method="get" data-autosubmit>
    <label>Поиск<input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Услуга, мастер, район"></label>
    <label>Город<select name="city"><option value="">Все</option>
      <?php foreach ($d['cities'] as $c): ?><option value="<?= e($c['slug']) ?>"<?= $c['slug'] === $f['city'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
    <label>Категория<select name="category"><option value="">Все</option>
      <?php foreach ($d['categories'] as $c): ?><option value="<?= e($c['slug']) ?>"<?= $c['slug'] === $f['category'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
    <label>Когда<select name="date">
      <?php foreach (['' => 'Любая дата', 'today' => 'Сегодня', 'tomorrow' => 'Завтра', 'week' => 'Ближайшие 7 дней'] as $k => $v): ?><option value="<?= $k ?>"<?= $k === $f['date'] ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
    <label>Цена до, ₽<input type="number" name="max_price" min="0" step="100" value="<?= e($f['max_price']) ?>" placeholder="любая"></label>
    <label>Сортировка<select name="sort">
      <?php foreach (['soon' => 'Скорее', 'cheap' => 'Дешевле', 'discount' => 'Больше скидка', 'rating' => 'Рейтинг мастера', 'new' => 'Новые'] as $k => $v): ?><option value="<?= $k ?>"<?= $k === $f['sort'] ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
    <button class="btn" type="submit">Показать</button>
  </form>
  <p class="muted" aria-live="polite">Найдено окон: <b><?= $total ?></b></p>
  <div class="grid">
    <?php foreach ($slots as $s) echo slot_card($s); ?>
  </div>
  <?php if (!$slots): ?>
    <div class="empty"><p>По этим условиям окон нет. Попробуйте другую дату или <a href="cabinet.php#subscriptions">подпишитесь на уведомления</a> — сообщим, когда появится подходящее окно.</p></div>
  <?php endif; ?>
  <?= pager($total, $per, $page, array_filter($f)) ?>
</section>
<?php page_end();
