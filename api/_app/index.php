<?php
require __DIR__ . '/includes/bootstrap.php';
$d = dicts();
$hot = find_slots(['sort' => 'soon'], 6);
$discount = find_slots(['sort' => 'discount'], 3);
$stats = $pdo->query("SELECT
    (SELECT COUNT(*) FROM tu_slots WHERE status = 'published' AND starts_at > NOW()) AS open_slots,
    (SELECT COUNT(*) FROM tu_specialists WHERE is_approved = 1) AS masters,
    (SELECT COUNT(*) FROM tu_bookings) AS bookings")->fetch();
$counts = $pdo->query("SELECT sp.category_id, COUNT(*) n FROM tu_slots s JOIN tu_specialists sp ON sp.id = s.specialist_id
    WHERE s.status = 'published' AND s.starts_at > NOW() GROUP BY sp.category_id")->fetchAll(PDO::FETCH_KEY_PAIR);

page_start([
    'path' => '',
    'description' => 'Горящие окна у мастеров маникюра, парикмахеров, массажистов, репетиторов и фотографов со скидкой до 30%. Найдите свободное время рядом и запишитесь в один клик.',
    'jsonld' => [[
        '@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'TimeUp', 'url' => base_url(),
        'potentialAction' => ['@type' => 'SearchAction', 'target' => base_url() . 'catalog.php?q={query}', 'query-input' => 'required name=query'],
    ], ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'TimeUp', 'url' => base_url(), 'logo' => base_url() . 'img/logo.svg', 'email' => 'support@timeup.ru']],
]);
?>
<section class="hero">
  <div class="wrap hero__in">
    <div>
      <p class="eyebrow">Освободилось время у мастера? Оно уже здесь</p>
      <h1>Горящие окна у мастеров рядом — со скидкой и записью в один клик</h1>
      <p class="lead">Мастера публикуют свободное время после отмен, а вы записываетесь без переписки. Окно бронируется сразу и исчезает из каталога — никаких двойных записей.</p>
      <form class="search" action="catalog.php" method="get" role="search">
        <label class="sr" for="h-q">Услуга или мастер</label>
        <input id="h-q" name="q" type="search" placeholder="Маникюр, стрижка, массаж…">
        <label class="sr" for="h-city">Город</label>
        <select id="h-city" name="city">
          <option value="">Все города</option>
          <?php foreach ($d['cities'] as $c): ?><option value="<?= e($c['slug']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
        <label class="sr" for="h-date">Когда</label>
        <select id="h-date" name="date">
          <option value="">Любая дата</option><option value="today">Сегодня</option><option value="tomorrow">Завтра</option><option value="week">На неделе</option>
        </select>
        <button class="btn" type="submit">Найти окно</button>
      </form>
      <ul class="hero__stats">
        <li><b><?= (int)$stats['open_slots'] ?></b> свободных окон</li>
        <li><b><?= (int)$stats['masters'] ?></b> проверенных мастеров</li>
        <li><b><?= (int)$stats['bookings'] ?></b> записей через сервис</li>
      </ul>
    </div>
    <div class="hero__cards" aria-hidden="true">
      <?php foreach ($discount as $s) echo slot_card($s); ?>
    </div>
  </div>
</section>

<section class="wrap block">
  <h2>Категории услуг</h2>
  <div class="cats">
    <?php foreach ($d['categories'] as $c): ?>
      <a class="cat" href="catalog.php?category=<?= e($c['slug']) ?>"><span class="cat__ic" aria-hidden="true"><?= e($c['icon']) ?></span><span><?= e($c['name']) ?></span><small><?= (int)($counts[$c['id']] ?? 0) ?> окон</small></a>
    <?php endforeach; ?>
  </div>
</section>

<section class="wrap block">
  <div class="block__head"><h2>Ближайшие окна</h2><a href="catalog.php">Все окна →</a></div>
  <div class="grid"><?php foreach ($hot as $s) echo slot_card($s); ?></div>
  <?php if (!$hot): ?><p class="muted">Свободных окон пока нет — подпишитесь на уведомления в личном кабинете.</p><?php endif; ?>
</section>

<section class="wrap block how">
  <h2>Как это работает</h2>
  <ol class="steps">
    <li><b>Мастер публикует окно</b><span>Отменилась запись — специалист за три действия выставляет время, услугу и цену со скидкой.</span></li>
    <li><b>Вы находите время рядом</b><span>Фильтры по городу, дате, услуге и цене. В каталоге — только свободные окна.</span></li>
    <li><b>Бронируете в один клик</b><span>Регистрация нужна только на этом шаге. Окно сразу закрепляется за вами.</span></li>
    <li><b>Приходите и оставляете отзыв</b><span>Напоминание придёт заранее, а после визита можно оценить мастера.</span></li>
  </ol>
</section>

<section class="wrap block pro-cta">
  <div>
    <h2>Вы мастер? Продавайте пустые окна</h2>
    <p>Публикация бесплатна, комиссия — только с состоявшейся записи. Цена может снижаться сама по мере приближения времени.</p>
  </div>
  <a class="btn btn--light" href="for-pro.php">Как это работает для мастеров</a>
</section>
<?php page_end();
