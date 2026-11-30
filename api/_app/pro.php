<?php
/** Кабинет специалиста: профиль, услуги, публикация окон, записи клиентов, статистика (ФТ-01 – ФТ-09). */
require __DIR__ . '/includes/bootstrap.php';
$u = require_role('specialist');
$sp = specialist_of((int)$u['id']);
if (!$sp) exit('Профиль специалиста не найден');
$spId = (int)$sp['id'];
$d = dicts();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? '';
    if ($act === 'profile') {
        $photo = $sp['photo'];
        if (!empty($_FILES['photo']['tmp_name']) && !is_writable(__DIR__ . '/uploads')) {
            flash('Загрузка фото недоступна на демонстрационном хостинге — остальные данные профиля сохранены', 'warn');
        } elseif (!empty($_FILES['photo']['tmp_name']) && is_uploaded_file($_FILES['photo']['tmp_name'])) {
            $info = getimagesize($_FILES['photo']['tmp_name']);
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
            if ($ext && $_FILES['photo']['size'] <= 2 * 1024 * 1024) {
                $photo = 'uploads/sp' . $spId . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/' . $photo);
            } else {
                flash('Фото: JPG, PNG или WebP до 2 МБ', 'error');
                redirect('pro.php#profile');
            }
        }
        $pdo->prepare('UPDATE tu_specialists SET city_id = ?, category_id = ?, district = ?, address = ?, about = ?, photo = ? WHERE id = ?')
            ->execute([(int)$_POST['city_id'], (int)$_POST['category_id'], trim(mb_substr($_POST['district'] ?? '', 0, 100)),
                trim(mb_substr($_POST['address'] ?? '', 0, 200)), trim(mb_substr($_POST['about'] ?? '', 0, 2000)), $photo, $spId]);
        $pdo->prepare('UPDATE tu_users SET name = ?, phone = ? WHERE id = ?')->execute([trim(mb_substr($_POST['name'] ?? $u['name'], 0, 100)), preg_replace('/[^\d+]/', '', $_POST['phone'] ?? ''), $u['id']]);
        if (!flash_pending()) flash('Профиль сохранён');
    } elseif ($act === 'service') {
        $title = trim(mb_substr((string)($_POST['title'] ?? ''), 0, 150));
        $dur = max(15, min(480, (int)($_POST['duration_min'] ?? 60)));
        $price = max(0, (float)($_POST['price'] ?? 0));
        if ($title && $price > 0) {
            if (!empty($_POST['service_id'])) {
                $pdo->prepare('UPDATE tu_services SET title = ?, duration_min = ?, price = ?, is_active = ? WHERE id = ? AND specialist_id = ?')
                    ->execute([$title, $dur, $price, empty($_POST['is_active']) ? 0 : 1, (int)$_POST['service_id'], $spId]);
            } else {
                $pdo->prepare('INSERT INTO tu_services (specialist_id, title, duration_min, price) VALUES (?, ?, ?, ?)')->execute([$spId, $title, $dur, $price]);
            }
            flash('Услуга сохранена');
        }
    } elseif ($act === 'slot') {
        // Публикация окна за три действия: услуга → дата и время → цена (ФТ-04)
        $sv = $pdo->prepare('SELECT * FROM tu_services WHERE id = ? AND specialist_id = ? AND is_active = 1');
        $sv->execute([(int)($_POST['service_id'] ?? 0), $spId]);
        $service = $sv->fetch();
        $start = strtotime(($_POST['date'] ?? '') . ' ' . ($_POST['time'] ?? ''));
        $price = (float)($_POST['price'] ?? 0);
        $drop = !empty($_POST['price_drop']);
        $min = $drop ? (float)($_POST['min_price'] ?? 0) : 0;
        if (!$service || !$start || $start < time() + 15 * 60) {
            flash('Выберите услугу и время не раньше чем через 15 минут', 'error');
        } elseif ($price <= 0 || $price > $service['price'] * 2) {
            flash('Укажите корректную цену окна', 'error');
        } elseif ($drop && ($min <= 0 || $min >= $price)) {
            flash('Минимальная цена должна быть меньше цены окна', 'error');
        } else {
            $busy = $pdo->prepare("SELECT COUNT(*) FROM tu_slots s JOIN tu_services v ON v.id = s.service_id WHERE s.specialist_id = ?
                AND s.status IN ('moderation','published','booked') AND s.starts_at < ? AND s.starts_at + INTERVAL v.duration_min MINUTE > ?");
            $busy->execute([$spId, date('Y-m-d H:i:s', $start + $service['duration_min'] * 60), date('Y-m-d H:i:s', $start)]);
            if ($busy->fetchColumn()) {
                flash('Это время пересекается с другим вашим окном', 'error');
            } else {
                $status = $sp['is_approved'] ? 'published' : 'moderation';
                $pdo->prepare('INSERT INTO tu_slots (specialist_id, service_id, starts_at, price, old_price, min_price, price_drop, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$spId, $service['id'], date('Y-m-d H:i:s', $start), $price, $service['price'], $min, (int)$drop, $status]);
                $slotId = (int)$pdo->lastInsertId();
                if ($status === 'published') {
                    $n = notify_subscribers($slotId);
                    flash('Окно опубликовано' . ($n ? " — уведомлено подписчиков: $n" : ''));
                } else {
                    flash('Окно отправлено на модерацию. После проверки профиля оно появится в каталоге.', 'warn');
                }
            }
        }
    } elseif ($act === 'remove') {
        $pdo->prepare("UPDATE tu_slots SET status = 'removed' WHERE id = ? AND specialist_id = ? AND status IN ('moderation','published')")->execute([(int)$_POST['slot_id'], $spId]);
        flash('Окно снято с продажи');
    } elseif (in_array($act, ['confirm', 'decline', 'done'], true)) {
        $q = $pdo->prepare('SELECT b.*, s.starts_at, sv.title FROM tu_bookings b JOIN tu_slots s ON s.id = b.slot_id JOIN tu_services sv ON sv.id = s.service_id WHERE b.id = ? AND s.specialist_id = ?');
        $q->execute([(int)$_POST['booking_id'], $spId]);
        if ($b = $q->fetch()) {
            if ($act === 'confirm' && $b['status'] === 'active') {
                $pdo->prepare("UPDATE tu_bookings SET status = 'confirmed' WHERE id = ?")->execute([$b['id']]);
                notify((int)$b['client_id'], 'confirm', "Мастер подтвердил запись «{$b['title']}», " . ru_date($b['starts_at']), 'cabinet.php');
                flash('Запись подтверждена');
            } elseif ($act === 'decline' && in_array($b['status'], ['active', 'confirmed'], true)) {
                $pdo->prepare("UPDATE tu_bookings SET status = 'cancelled', cancelled_at = NOW() WHERE id = ?")->execute([$b['id']]);
                $pdo->prepare("UPDATE tu_slots SET status = 'removed' WHERE id = ?")->execute([$b['slot_id']]);
                $pdo->prepare("UPDATE tu_payments SET status = IF(status = 'paid', 'refund', status) WHERE booking_id = ?")->execute([$b['id']]);
                notify((int)$b['client_id'], 'cancel', "К сожалению, мастер отменил запись «{$b['title']}». Деньги вернутся на карту, если была оплата.", 'catalog.php');
                flash('Запись отменена, клиент уведомлён', 'warn');
            } elseif ($act === 'done' && $b['status'] === 'confirmed') {
                $pdo->prepare("UPDATE tu_bookings SET status = 'done' WHERE id = ?")->execute([$b['id']]);
                $pdo->prepare("UPDATE tu_slots SET status = 'done' WHERE id = ?")->execute([$b['slot_id']]);
                notify((int)$b['client_id'], 'review', "Как прошёл визит «{$b['title']}»? Оставьте отзыв мастеру", 'cabinet.php');
                flash('Отмечено: услуга оказана');
            }
        }
    }
    redirect('pro.php');
}

$sp = specialist_of((int)$u['id']);
$services = $pdo->prepare('SELECT * FROM tu_services WHERE specialist_id = ? ORDER BY is_active DESC, title');
$services->execute([$spId]);
$services = $services->fetchAll();
$slots = $pdo->prepare("SELECT s.*, v.title, v.duration_min FROM tu_slots s JOIN tu_services v ON v.id = s.service_id
    WHERE s.specialist_id = ? AND s.status IN ('moderation','published','rejected') AND s.starts_at > NOW() - INTERVAL 1 DAY ORDER BY s.starts_at");
$slots->execute([$spId]);
$slots = $slots->fetchAll();
$bookings = $pdo->prepare("SELECT b.*, s.starts_at, v.title, u.name AS client, u.phone, p.status AS pay_status FROM tu_bookings b
    JOIN tu_slots s ON s.id = b.slot_id JOIN tu_services v ON v.id = s.service_id JOIN tu_users u ON u.id = b.client_id
    LEFT JOIN tu_payments p ON p.booking_id = b.id WHERE s.specialist_id = ? AND b.status IN ('active','confirmed') ORDER BY s.starts_at");
$bookings->execute([$spId]);
$bookings = $bookings->fetchAll();
$stat = $pdo->prepare("SELECT
    (SELECT COUNT(*) FROM tu_slots WHERE specialist_id = :a) AS published,
    (SELECT COUNT(*) FROM tu_bookings b JOIN tu_slots s ON s.id = b.slot_id WHERE s.specialist_id = :b AND b.status <> 'cancelled') AS sold,
    (SELECT COALESCE(SUM(b.price), 0) FROM tu_bookings b JOIN tu_slots s ON s.id = b.slot_id WHERE s.specialist_id = :c AND b.status = 'done') AS income,
    (SELECT COALESCE(SUM(b.price), 0) FROM tu_bookings b JOIN tu_slots s ON s.id = b.slot_id WHERE s.specialist_id = :d AND b.status = 'done' AND s.starts_at > NOW() - INTERVAL 30 DAY) AS income30");
$stat->execute(['a' => $spId, 'b' => $spId, 'c' => $spId, 'd' => $spId]);
$stat = $stat->fetch();
$conv = $stat['published'] ? round($stat['sold'] / $stat['published'] * 100) : 0;

page_start(['title' => 'Кабинет мастера', 'robots' => 'noindex, nofollow']);
?>
<section class="wrap block">
  <div class="block__head"><h1>Кабинет мастера</h1><?php if ($sp['is_approved']): ?><a href="specialist.php?id=<?= $spId ?>">Моя страница в каталоге →</a><?php endif; ?></div>
  <?php if (!$sp['is_approved']): ?><p class="alert alert--warn">Профиль на проверке у администратора. Окна можно создавать — они появятся в каталоге после одобрения.</p><?php endif; ?>
  <ul class="kpi">
    <li><b><?= (int)$stat['published'] ?></b><span>опубликовано окон</span></li>
    <li><b><?= (int)$stat['sold'] ?></b><span>продано окон (<?= $conv ?>%)</span></li>
    <li><b><?= money($stat['income30']) ?></b><span>доход от окон за 30 дней</span></li>
    <li><b><?= money($stat['income']) ?></b><span>доход от окон всего</span></li>
  </ul>
</section>

<section class="wrap block two">
  <div class="card" id="publish">
    <h2>Опубликовать окно</h2>
    <?php if (!$services): ?><p class="muted">Сначала добавьте хотя бы одну услугу.</p><?php else: ?>
    <form method="post" class="stack" data-slot-form><?= csrf_field() ?><input type="hidden" name="act" value="slot">
      <label>1. Услуга<select name="service_id" required data-service>
        <?php foreach ($services as $v): if (!$v['is_active']) continue; ?><option value="<?= (int)$v['id'] ?>" data-price="<?= (float)$v['price'] ?>"><?= e($v['title']) ?> — <?= money($v['price']) ?>, <?= (int)$v['duration_min'] ?> мин</option><?php endforeach; ?></select></label>
      <div class="row"><label>2. Дата<input type="date" name="date" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
        <label>Время<input type="time" name="time" required step="900" value="<?= date('H:00', strtotime('+2 hour')) ?>"></label></div>
      <div class="row"><label>3. Цена окна, ₽<input type="number" name="price" required min="100" step="50" data-price-input></label>
        <div class="quick" role="group" aria-label="Быстрая скидка"><?php foreach ([10, 20, 30] as $p): ?><button type="button" class="chip" data-discount="<?= $p ?>">−<?= $p ?>%</button><?php endforeach; ?></div></div>
      <label class="check"><input type="checkbox" name="price_drop" value="1" data-drop> Снижать цену ближе ко времени</label>
      <label data-min hidden>Минимальная цена, ₽<input type="number" name="min_price" min="100" step="50"></label>
      <button class="btn" type="submit">Опубликовать</button>
    </form>
    <?php endif; ?>
  </div>
  <div class="card" id="bookings">
    <h2>Записи клиентов</h2>
    <?php foreach ($bookings as $b): ?>
      <div class="booking booking--row">
        <div><b><?= e(ru_date($b['starts_at'])) ?></b> · <?= e($b['title']) ?><br><span class="small"><?= e($b['client']) ?>, <a href="tel:<?= e($b['phone']) ?>"><?= e($b['phone']) ?></a> · <?= money($b['price']) ?> · <?= $b['pay_status'] === 'paid' ? 'оплачено' : 'оплата на месте' ?></span>
          <?php if ($b['comment']): ?><br><span class="small muted">«<?= e($b['comment']) ?>»</span><?php endif; ?></div>
        <div class="booking__act">
          <?php if ($b['status'] === 'active'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="confirm"><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>"><button class="btn btn--sm">Подтвердить</button></form><?php endif; ?>
          <?php if ($b['status'] === 'confirmed' && strtotime($b['starts_at']) < time()): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="done"><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>"><button class="btn btn--sm">Услуга оказана</button></form><?php endif; ?>
          <form method="post" data-confirm="Отменить запись клиента?"><?= csrf_field() ?><input type="hidden" name="act" value="decline"><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>"><button class="btn btn--sm btn--ghost">Отменить</button></form>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$bookings): ?><p class="muted">Активных записей нет.</p><?php endif; ?>
  </div>
</section>

<section class="wrap block" id="slots">
  <h2>Мои окна</h2>
  <table class="table">
    <thead><tr><th>Когда</th><th>Услуга</th><th>Цена сейчас</th><th>Статус</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($slots as $s): ?>
      <tr><td><?= e(ru_date($s['starts_at'])) ?></td><td><?= e($s['title']) ?></td><td><?= money(current_price($s)) ?><?= $s['price_drop'] ? ' <span class="small muted">→ ' . money($s['min_price']) . '</span>' : '' ?></td>
        <td><?= e(SLOT_STATUS[$s['status']]) ?><?= $s['reject_reason'] ? '<br><span class="small muted">' . e($s['reject_reason']) . '</span>' : '' ?></td>
        <td><?php if (in_array($s['status'], ['moderation', 'published'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="remove"><input type="hidden" name="slot_id" value="<?= (int)$s['id'] ?>"><button class="link">Снять</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$slots): ?><tr><td colspan="5" class="muted">Нет открытых окон</td></tr><?php endif; ?>
    </tbody>
  </table>
</section>

<section class="wrap block two">
  <div class="card" id="services">
    <h2>Услуги</h2>
    <?php foreach ($services as $v): ?>
      <form method="post" class="svc"><?= csrf_field() ?><input type="hidden" name="act" value="service"><input type="hidden" name="service_id" value="<?= (int)$v['id'] ?>">
        <input name="title" value="<?= e($v['title']) ?>" aria-label="Название" required>
        <input type="number" name="duration_min" value="<?= (int)$v['duration_min'] ?>" aria-label="Минут" min="15" step="5">
        <input type="number" name="price" value="<?= (float)$v['price'] ?>" aria-label="Цена" min="0" step="50">
        <label class="check small"><input type="checkbox" name="is_active" value="1"<?= $v['is_active'] ? ' checked' : '' ?>> активна</label>
        <button class="link" type="submit">Сохранить</button></form>
    <?php endforeach; ?>
    <form method="post" class="svc svc--new"><?= csrf_field() ?><input type="hidden" name="act" value="service">
      <input name="title" placeholder="Новая услуга" aria-label="Название новой услуги" required>
      <input type="number" name="duration_min" value="60" aria-label="Минут" min="15" step="5">
      <input type="number" name="price" placeholder="Цена" aria-label="Цена" min="0" step="50" required>
      <button class="btn btn--sm" type="submit">Добавить</button></form>
  </div>
  <div class="card" id="profile">
    <h2>Профиль</h2>
    <form method="post" enctype="multipart/form-data" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="profile">
      <div class="row"><label>Имя<input name="name" value="<?= e($u['name']) ?>" required></label><label>Телефон<input name="phone" value="<?= e($u['phone']) ?>"></label></div>
      <div class="row"><label>Город<select name="city_id"><?php foreach ($d['cities'] as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $c['id'] == $sp['city_id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
        <label>Категория<select name="category_id"><?php foreach ($d['categories'] as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $c['id'] == $sp['category_id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label></div>
      <div class="row"><label>Район / метро<input name="district" value="<?= e($sp['district']) ?>"></label><label>Адрес<input name="address" value="<?= e($sp['address']) ?>"></label></div>
      <label>О себе<textarea name="about" rows="3" maxlength="2000"><?= e($sp['about']) ?></textarea></label>
      <label>Фото (JPG, PNG, WebP до 2 МБ)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
      <button class="btn" type="submit">Сохранить профиль</button></form>
  </div>
</section>
<?php page_end();
