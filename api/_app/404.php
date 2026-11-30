<?php
require __DIR__ . '/includes/bootstrap.php';
http_response_code(404);
page_start(['title' => 'Страница не найдена', 'robots' => 'noindex']);
?>
<section class="wrap narrow block">
  <h1>Страница не найдена</h1>
  <p>Возможно, окно уже забронировали или ссылка устарела.</p>
  <p><a class="btn" href="<?= e(base_url()) ?>catalog.php">Смотреть свободные окна</a></p>
</section>
<?php page_end();
