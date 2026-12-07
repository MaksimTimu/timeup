<?php
/**
 * Общий шаблон страниц: <head> с SEO-тегами и JSON-LD, шапка с меню по роли, подвал.
 */

function base_url(): string
{
    $https = is_https();
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (str_ends_with($dir, '/admin') || str_ends_with($dir, '/api')) $dir = dirname($dir);
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim($dir, '/') . '/';
}

function asset(string $path): string
{
    $file = __DIR__ . '/../' . $path;
    return base_url() . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/**
 * $p: title, description, path (адрес для canonical), robots, jsonld (массив), crumbs [[текст, ссылка]...], body
 */
function page_start(array $p = []): void
{
    $title = ($p['title'] ?? TU_NAME) . (isset($p['title']) ? ' — ' . TU_NAME : ' — горящие окна у мастеров рядом');
    $desc = $p['description'] ?? 'TimeUp — сервис, где мастера и специалисты продают освободившиеся окна со скидкой, а клиенты записываются в один клик.';
    $robots = $p['robots'] ?? 'index, follow';
    header('X-Robots-Tag: ' . $robots);
    $u = current_user();
    $crumbs = $p['crumbs'] ?? [];
    $ld = $p['jsonld'] ?? [];
    if ($crumbs) {
        $items = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Главная', 'item' => base_url()]];
        foreach ($crumbs as $i => $c) $items[] = ['@type' => 'ListItem', 'position' => $i + 2, 'name' => $c[0], 'item' => base_url() . ($c[1] ?? '')];
        $ld[] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }
    $f = flash();
    ?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<meta name="robots" content="<?= e($robots) ?>">
<?php if (isset($p['path'])): ?><link rel="canonical" href="<?= e(base_url() . $p['path']) ?>">
<?php endif; ?>
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:type" content="<?= e($p['og_type'] ?? 'website') ?>">
<meta property="og:url" content="<?= e(base_url() . ($p['path'] ?? '')) ?>">
<meta property="og:site_name" content="<?= e(TU_NAME) ?>">
<meta property="og:locale" content="ru_RU">
<meta property="og:image" content="<?= e(base_url() . 'img/og-image.png') ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="TimeUp — горящие окна у мастеров рядом">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#1f2a5a">
<link rel="icon" href="<?= e(asset('img/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
<?php foreach ($ld as $j): ?><script type="application/ld+json"><?= json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php endforeach; ?>
</head>
<body class="<?= e($p['body'] ?? '') ?>">
<a class="skip" href="#main">Перейти к содержимому</a>
<header class="top">
  <div class="wrap top__in">
    <a class="logo" href="<?= e(base_url()) ?>" aria-label="TimeUp — на главную"><img src="<?= e(asset('img/logo.svg')) ?>" width="34" height="34" alt=""><span>Time<b>Up</b></span></a>
    <button class="burger" type="button" aria-label="Меню" aria-expanded="false" aria-controls="nav"><span></span><span></span><span></span></button>
    <nav id="nav" class="nav">
      <a href="<?= e(base_url()) ?>catalog.php">Каталог окон</a>
      <a href="<?= e(base_url()) ?>catalog.php?date=today">Сегодня</a>
      <a href="<?= e(base_url()) ?>for-pro.php">Мастерам</a>
      <?php if (!$u): ?>
        <a href="<?= e(base_url()) ?>login.php">Вход</a>
        <a class="btn btn--sm" href="<?= e(base_url()) ?>register.php">Регистрация</a>
      <?php else: $n = unread_count((int)$u['id']); ?>
        <?php if ($u['role'] === 'specialist'): ?><a href="<?= e(base_url()) ?>pro.php">Кабинет мастера</a><?php endif; ?>
        <?php if ($u['role'] === 'admin'): ?><a href="<?= e(base_url()) ?>admin/">Админ-панель</a><?php endif; ?>
        <a href="<?= e(base_url()) ?>cabinet.php" class="bell" data-bell>Мои записи<?php if ($n): ?> <i class="badge"><?= $n ?></i><?php endif; ?></a>
        <a href="<?= e(base_url()) ?>logout.php">Выйти</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main id="main">
<?php if ($crumbs): ?>
<nav class="wrap crumbs" aria-label="Хлебные крошки"><a href="<?= e(base_url()) ?>">Главная</a><?php foreach ($crumbs as $i => $c): ?> / <?php if ($i < count($crumbs) - 1): ?><a href="<?= e(base_url() . $c[1]) ?>"><?= e($c[0]) ?></a><?php else: ?><span><?= e($c[0]) ?></span><?php endif; endforeach; ?></nav>
<?php endif; ?>
<?php if ($f): ?><div class="wrap"><div class="alert alert--<?= e($f['type']) ?>" role="status"><?= e($f['msg']) ?></div></div><?php endif;
}

function page_end(): void
{
    ?>
</main>
<footer class="foot">
  <div class="wrap foot__in">
    <div>
      <a class="logo logo--light" href="<?= e(base_url()) ?>"><img src="<?= e(asset('img/logo.svg')) ?>" width="30" height="30" alt=""><span>Time<b>Up</b></span></a>
      <p>Освободившиеся окна у мастеров рядом с вами — со скидкой и записью в один клик.</p>
    </div>
    <div>
      <h2>Клиентам</h2>
      <a href="<?= e(base_url()) ?>catalog.php">Каталог окон</a>
      <a href="<?= e(base_url()) ?>catalog.php?date=today">Окна на сегодня</a>
      <a href="<?= e(base_url()) ?>cabinet.php">Мои записи</a>
    </div>
    <div>
      <h2>Специалистам</h2>
      <a href="<?= e(base_url()) ?>for-pro.php">Как продавать окна</a>
      <a href="<?= e(base_url()) ?>register.php?role=specialist">Стать мастером TimeUp</a>
      <a href="<?= e(base_url()) ?>privacy.php">Политика конфиденциальности</a>
    </div>
  </div>
  <p class="wrap foot__copy">© <?= date('Y') ?> TimeUp · support@timeup.ru · +7 (900) 123-45-67</p>
</footer>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
<?php
}

/** Карточка окна для каталога и главной. */
function slot_card(array $s): string
{
    $cur = current_price($s);
    $old = (float)($s['old_price'] ?: $s['service_price']);
    $disc = $old > $cur ? (int)round(100 - $cur / $old * 100) : 0;
    $hours = (strtotime($s['starts_at']) - time()) / 3600;
    $photo = $s['photo'] ?: 'img/avatar.svg';
    ob_start(); ?>
<article class="card slot">
  <a class="slot__link" href="<?= e(base_url()) ?>slot.php?id=<?= (int)$s['id'] ?>" aria-label="<?= e($s['title'] . ', ' . ru_date($s['starts_at'])) ?>"></a>
  <div class="slot__top">
    <img class="ava" src="<?= e(base_url() . $photo) ?>" width="48" height="48" alt="" loading="lazy">
    <div>
      <p class="slot__who"><?= e($s['specialist_name']) ?></p>
      <p class="muted small"><?= e($s['category_name']) ?> · <?= e($s['district'] ?: $s['city_name']) ?></p>
    </div>
    <?php if ($disc): ?><span class="tag tag--hot">−<?= $disc ?>%</span><?php endif; ?>
  </div>
  <h3 class="slot__title"><?= e($s['title']) ?></h3>
  <p class="slot__time"><?= e(ru_date($s['starts_at'])) ?> · <?= (int)$s['duration_min'] ?> мин<?php if ($hours < 6): ?> <span class="tag tag--soon">скоро</span><?php endif; ?></p>
  <div class="slot__bottom">
    <p class="price"><b><?= money($cur) ?></b><?php if ($old > $cur): ?> <s><?= money($old) ?></s><?php endif; ?></p>
    <p class="small muted">★ <?= number_format((float)$s['rating'], 1, ',', '') ?> (<?= (int)$s['reviews_count'] ?>)</p>
  </div>
  <?php if (!empty($s['price_drop']) && $s['min_price'] > 0): ?><p class="small drop">Цена снижается до <?= money($s['min_price']) ?> ближе ко времени</p><?php endif; ?>
</article>
<?php return ob_get_clean();
}

function pager(int $total, int $per, int $page, array $query): string
{
    $pages = (int)ceil($total / $per);
    if ($pages < 2) return '';
    $h = '<nav class="pager" aria-label="Страницы">';
    for ($i = 1; $i <= $pages; $i++) {
        $q = http_build_query(array_merge($query, ['page' => $i]));
        $h .= $i === $page ? '<span aria-current="page">' . $i . '</span>' : '<a href="?' . e($q) . '">' . $i . '</a>';
    }
    return $h . '</nav>';
}
