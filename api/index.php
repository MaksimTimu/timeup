<?php
/**
 * Единая точка входа TimeUp на Vercel (runtime vercel-php).
 * Адрес страницы приходит в параметре __p; разрешены только страницы приложения,
 * служебные каталоги (config, includes, tests, migrations) недоступны.
 */
$p = trim((string)($_GET['__p'] ?? ''), '/');
unset($_GET['__p']);
if ($p === '' || $p === 'index.php') $p = 'index.php';
elseif ($p === 'admin') $p = 'admin/index.php';
elseif ($p === 'sitemap.xml') $p = 'sitemap.php';
$app = __DIR__ . '/_app/';
$ok = preg_match('~^(admin/|api/)?[a-z0-9\-]+\.php$~', $p) && !preg_match('~^(config|includes|tests)/~', $p) && is_file($app . $p);
if (!$ok) $p = '404.php';
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/' . $p;
$_SERVER['SCRIPT_FILENAME'] = $app . $p;
chdir(dirname($app . $p));
require $app . $p;
