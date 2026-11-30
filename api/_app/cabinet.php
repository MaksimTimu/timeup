<?php
/** Личный кабинет: записи, оплата, отмена, отзывы, подписки и уведомления (ФТ-15 – ФТ-18). */
require __DIR__ . '/includes/bootstrap.php';
$u = require_role();
$uid = (int)$u['id'];
$d = dicts();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? '';
    $bid = (int)($_POST['booking_id'] ?? 0);
    $own = $pdo->prepare('SELECT b.*, s.starts_at, s.id AS slot_id, sv.title, sp.user_id AS master_id, sp.id AS sp_id FROM tu_bookings b
        JOIN tu_slots s ON s.id = b.slot_id JOIN tu_services sv ON sv.id = s.service_id JOIN tu_specialists sp ON sp.id = s.specialist_id
        WHERE b.id = ? AND b.client_id = ?');
    $own->execute([$bid, $uid]);
    $b = $own->fetch();
    if ($act === 'cancel' && $b && in_array($b['status'], ['active', 'confirmed'], true)) {
        if (strtotime($b['starts_at']) - time() < 2 * 3600) {
            flash('Отменить запись можно не позднее чем за 2 часа до начала', 'error');
        } else {
            // Отмена возвращает окно в каталог (переход «Забронировано → Опубликовано» на диаграмме состояний)
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE tu_bookings SET status = 'cancelled', cancelled_at = NOW() WHERE id = ?")->execute([$bid]);
            $pdo->prepare("UPDATE tu_payments SET status = IF(status = 'paid', 'refund', status) WHERE booking_id = ?")->execute([$bid]);
            $pdo->prepare("UPDATE tu_slots SET status = 'published' WHERE id = ?")->execute([$b['slot_id']]);
            $pdo->commit();
            notify((int)$b['master_id'], 'cancel', "Клиент отменил запись «{$b['title']}», " . ru_date($b['starts_at']) . '. Окно снова в каталоге.', 'pro.php#slots');
            notify_subscribers((int)$b['slot_id']);
            flash('Запись отменена, окно снова доступно другим клиентам');
        }
    } elseif ($act === 'pay' && $b) {
        // Учебная эмуляция онлайн-оплаты: в рабочей версии здесь переход на страницу платёжного провайдера (ЮKassa / СБП)
        $pdo->prepare("UPDATE tu_payments SET status = 'paid', method = ?, paid_at = NOW() WHERE booking_id = ? AND status = 'new'")
            ->execute([($_POST['method'] ?? '') === 'sbp' ? 'sbp' : 'card', $bid]);
        notify((int)$b['master_id'], 'payment', "Клиент оплатил запись «{$b['title']}»", 'pro.php#bookings');
        flash('Оплата прошла успешно');
    } elseif ($act === 'review' && $b && $b['status'] === 'done') {
        $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $text = trim(mb_substr((string)($_POST['text'] ?? ''), 0, 1000));
        $pdo->prepare('INSERT INTO tu_reviews (booking_id, rating, text) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE rating = VALUES(rating), text = VALUES(text)')
            ->execute([$bid, $rating, $text]);
        recalc_rating((int)$b['sp_id']);
        flash('Спасибо за отзыв!');
    } elseif ($act === 'subscribe') {
        $city = (int)($_POST['city_id'] ?? 0);
        $cat = (int)($_POST['category_id'] ?? 0) ?: null;
        $max = (int)($_POST['max_price'] ?? 0) ?: null;
        if ($city) {
            $pdo->prepare('INSERT INTO tu_subscriptions (client_id, city_id, category_id, max_price) VALUES (?, ?, ?, ?)')->execute([$uid, $city, $cat, $max]);
            flash('Подписка оформлена — сообщим о новых окнах');
        }
    } elseif ($act === 'unsubscribe') {
        $pdo->prepare('DELETE FROM tu_subscriptions WHERE id = ? AND client_id = ?')->execute([(int)$_POST['sub_id'], $uid]);
        flash('Подписка удалена');
    } elseif ($act === 'read') {
        $pdo->prepare('UPDATE tu_notifications SET is_read = 1 WHERE user_id = ?')->execute([$uid]);
    }
    redirect('cabinet.php');
}

$bk = $pdo->prepare("SELECT b.*, s.starts_at, s.id AS slot_id, sv.title, sv.duration_min, u.name AS master, sp.id AS sp_id, sp.address, c.name AS city,
    p.status AS pay_status, r.rating AS my_rating FROM tu_bookings b JOIN tu_slots s ON s.id = b.slot_id JOIN tu_services sv ON sv.id = s.service_id
    JOIN tu_specialists sp ON sp.id = s.specialist_id JOIN tu_users u ON u.id = sp.user_id JOIN tu_cities c ON c.id = sp.city_id
    LEFT JOIN tu_payments p ON p.booking_id = b.id LEFT JOIN tu_reviews r ON r.booking_id = b.id
    WHERE b.client_id = ? ORDER BY s.starts_at DESC");
$bk->execute([$uid]);
$all = $bk->fetchAll();
$upcoming = array_filter($all, fn($b) => in_array($b['status'], ['active', 'confirmed'], true));
$past = array_filter($all, fn($b) => $b['status'] === 'done');
$subs = $pdo->prepare('SELECT s.*, c.name AS city, cat.name AS cat FROM tu_subscriptions s JOIN tu_cities c ON c.id = s.city_id
    LEFT JOIN tu_categories cat ON cat.id = s.category_id WHERE s.client_id = ?');
$subs->execute([$uid]);
$subs = $subs->fetchAll();
$nt = $pdo->prepare('SELECT * FROM tu_notifications WHERE user_id = ? ORDER BY id DESC LIMIT 15');
$nt->execute([$uid]);
$notes = $nt->fetchAll();
$unread = count(array_filter($notes, fn($n) => !$n['is_read']));

page_start(['title' => 'Мои записи', 'robots' => 'noindex, nofollow']);
?>
<section class="wrap block">
  <h1>Здравствуйте, <?= e($u['name']) ?>!</h1>
  <div class="cab">
    <div>
      <h2 id="upcoming">Предстоящие записи</h2>
      <?php foreach ($upcoming as $b): ?>
        <article class="card booking<?= (int)($_GET['booked'] ?? 0) === (int)$b['id'] ? ' booking--new' : '' ?>">
          <div><p class="h3"><?= e($b['title']) ?></p>
            <p><b><?= e(ru_date($b['starts_at'])) ?></b> · <?= (int)$b['duration_min'] ?> мин · <?= money($b['price']) ?></p>
            <p class="small muted"><?= e($b['master']) ?> · <?= e($b['city']) ?>, <?= e($b['address']) ?></p>
            <p class="small">Статус: <b><?= e(BOOKING_STATUS[$b['status']]) ?></b> · Оплата: <b><?= $b['pay_status'] === 'paid' ? 'оплачено' : 'не оплачено' ?></b></p></div>
          <div class="booking__act">
            <?php if ($b['pay_status'] === 'new'): ?>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="pay"><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                <select name="method" aria-label="Способ оплаты"><option value="card">Картой</option><option value="sbp">СБП</option></select>
                <button class="btn btn--sm" type="submit">Оплатить <?= money($b['price']) ?></button></form>
            <?php endif; ?>
            <form method="post" data-confirm="Отменить запись? Окно вернётся в каталог."><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
              <button class="btn btn--sm btn--ghost" type="submit">Отменить</button></form>
          </div>
        </article>
      <?php endforeach; ?>
      <?php if (!$upcoming): ?><p class="muted">Предстоящих записей нет. <a href="catalog.php">Найти свободное окно</a></p><?php endif; ?>

      <h2>История и отзывы</h2>
      <?php foreach ($past as $b): ?>
        <article class="card booking">
          <div><p class="h3"><?= e($b['title']) ?></p><p class="small muted"><?= e(ru_date($b['starts_at'])) ?> · <a href="specialist.php?id=<?= (int)$b['sp_id'] ?>"><?= e($b['master']) ?></a> · <?= money($b['price']) ?></p></div>
          <?php if ($b['my_rating']): ?><p class="stars" aria-label="Ваша оценка <?= (int)$b['my_rating'] ?>"><?= str_repeat('★', (int)$b['my_rating']) ?></p>
          <?php else: ?>
            <form method="post" class="review-form"><?= csrf_field() ?><input type="hidden" name="act" value="review"><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
              <label>Оценка<select name="rating"><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= $i ?> ★</option><?php endfor; ?></select></label>
              <label>Отзыв<input name="text" maxlength="1000" placeholder="Как всё прошло?"></label>
              <button class="btn btn--sm" type="submit">Оставить отзыв</button></form>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
      <?php if (!$past): ?><p class="muted">Здесь появятся завершённые визиты.</p><?php endif; ?>
    </div>

    <aside>
      <div class="card">
        <div class="block__head"><h2 class="h3">Уведомления<?= $unread ? ' (' . $unread . ')' : '' ?></h2>
          <?php if ($unread): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="read"><button class="link" type="submit">Прочитать все</button></form><?php endif; ?></div>
        <ul class="notes">
          <?php foreach ($notes as $n): ?><li class="<?= $n['is_read'] ? '' : 'unread' ?>"><?php if ($n['link']): ?><a href="<?= e($n['link']) ?>"><?= e($n['message']) ?></a><?php else: ?><?= e($n['message']) ?><?php endif; ?><time class="small muted"><?= e(ru_date($n['created_at'])) ?></time></li><?php endforeach; ?>
          <?php if (!$notes): ?><li class="muted">Пока нет уведомлений</li><?php endif; ?>
        </ul>
      </div>
      <div class="card" id="subscriptions">
        <h2 class="h3">Подписки на окна</h2>
        <?php foreach ($subs as $s): ?>
          <form method="post" class="sub"><?= csrf_field() ?><input type="hidden" name="act" value="unsubscribe"><input type="hidden" name="sub_id" value="<?= (int)$s['id'] ?>">
            <span><?= e($s['city']) ?> · <?= e($s['cat'] ?: 'все услуги') ?><?= $s['max_price'] ? ' · до ' . money($s['max_price']) : '' ?></span><button class="link" type="submit" aria-label="Удалить подписку">✕</button></form>
        <?php endforeach; ?>
        <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="subscribe">
          <label>Город<select name="city_id" required><?php foreach ($d['cities'] as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
          <label>Услуга<select name="category_id"><option value="">Любая</option><?php foreach ($d['categories'] as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
          <label>Цена до, ₽<input type="number" name="max_price" min="0" step="100"></label>
          <button class="btn btn--sm" type="submit">Подписаться</button></form>
      </div>
    </aside>
  </div>
</section>
<?php page_end();
