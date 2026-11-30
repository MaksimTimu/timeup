<?php
/** Динамическая карта сайта: отдаётся по адресу sitemap.xml (правило в .htaccess). */
require __DIR__ . '/includes/bootstrap.php';
session_write_close();
header('Content-Type: application/xml; charset=utf-8');
$b = base_url();
$urls = [[$b, 'daily', '1.0'], [$b . 'catalog.php', 'hourly', '0.9'], [$b . 'for-pro.php', 'monthly', '0.6'], [$b . 'register.php', 'yearly', '0.3'], [$b . 'privacy.php', 'yearly', '0.2']];
foreach (dicts()['categories'] as $c) $urls[] = [$b . 'catalog.php?category=' . $c['slug'], 'hourly', '0.8'];
foreach (dicts()['cities'] as $c) $urls[] = [$b . 'catalog.php?city=' . $c['slug'], 'hourly', '0.7'];
foreach ($pdo->query('SELECT id FROM tu_specialists WHERE is_approved = 1') as $r) $urls[] = [$b . 'specialist.php?id=' . $r['id'], 'daily', '0.7'];
foreach ($pdo->query("SELECT id, created_at FROM tu_slots WHERE status = 'published' AND starts_at > NOW()") as $r) $urls[] = [$b . 'slot.php?id=' . $r['id'], 'hourly', '0.5', $r['created_at']];
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo '  <url><loc>' . e($u[0]) . '</loc><lastmod>' . date('Y-m-d', strtotime($u[3] ?? 'today')) . '</lastmod><changefreq>' . $u[1] . '</changefreq><priority>' . $u[2] . "</priority></url>\n";
}
echo '</urlset>';
