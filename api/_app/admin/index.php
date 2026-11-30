<?php
/** Админ-панель: модерация специалистов и окон, пользователи, жалобы, отзывы, справочники, статистика (ФТ-19 – ФТ-23). */
require __DIR__ . '/../includes/bootstrap.php';
$u = require_role('admin');
$tab = $_GET['tab'] ?? 'dash';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    switch ($act) {
        case 'approve_sp':
            $pdo->prepare('UPDATE tu_specialists SET is_approved = 1 WHERE id = ?')->execute([$id]);
            $ids = $pdo->prepare("SELECT id FROM tu_slots WHERE specialist_id = ? AND status = 'moderation' AND starts_at > NOW()");
            $ids->execute([$id]);
            $ids = $ids->fetchAll(PDO::FETCH_COLUMN);
            $pdo->prepare("UPDATE tu_slots SET status = 'published' WHERE specialist_id = ? AND status = 'moderation'")->execute([$id]);
            foreach ($ids as $sid) notify_subscribers((int)$sid);
            $owner = $pdo->prepare('SELECT user_id FROM tu_specialists WHERE id = ?'); $owner->execute([$id]);
            notify((int)$owner->fetchColumn(), 'moderation', 'Профиль проверен! Ваши окна теперь видны в каталоге.', 'pro.php');
            flash('Специалист одобрен, его окна опубликованы');
            break;
        case 'approve_slot':
            $pdo->prepare("UPDATE tu_slots SET status = 'published' WHERE id = ? AND status = 'moderation'")->execute([$id]);
            notify_subscribers($id);
            flash('Окно опубликовано');
            break;
        case 'reject_slot':
            $reason = trim(mb_substr((string)($_POST['reason'] ?? 'Не соответствует правилам сервиса'), 0, 255));
            $pdo->prepare("UPDATE tu_slots SET status = 'rejected', reject_reason = ? WHERE id = ?")->execute([$reason, $id]);
            $o = $pdo->prepare('SELECT sp.user_id FROM tu_slots s JOIN tu_specialists sp ON sp.id = s.specialist_id WHERE s.id = ?'); $o->execute([$id]);
            notify((int)$o->fetchColumn(), 'moderation', 'Окно отклонено модератором: ' . $reason, 'pro.php#slots');
            flash('Окно отклонено', 'warn');
            break;
        case 'hide_slot':
            $pdo->prepare("UPDATE tu_slots SET status = 'removed' WHERE id = ?")->execute([$id]);
            flash('Окно скрыто из каталога', 'warn');
            break;
        case 'block':
        case 'unblock':
            if ($id !== (int)$u['id']) {
                $pdo->prepare('UPDATE tu_users SET status = ? WHERE id = ?')->execute([$act === 'block' ? 'blocked' : 'active', $id]);
                if ($act === 'block') $pdo->prepare("UPDATE tu_slots s JOIN tu_specialists sp ON sp.id = s.specialist_id SET s.status = 'removed' WHERE sp.user_id = ? AND s.status IN ('published','moderation')")->execute([$id]);
                flash($act === 'block' ? 'Пользователь заблокирован, его окна скрыты' : 'Пользователь разблокирован');
            }
            break;
        case 'close_complaint':
            $pdo->prepare("UPDATE tu_complaints SET status = 'closed' WHERE id = ?")->execute([$id]);
            flash('Жалоба закрыта');
            break;
        case 'toggle_review':
            $pdo->prepare('UPDATE tu_reviews SET is_visible = 1 - is_visible WHERE id = ?')->execute([$id]);
            $sp = $pdo->prepare('SELECT s.specialist_id FROM tu_reviews r JOIN tu_bookings b ON b.id = r.booking_id JOIN tu_slots s ON s.id = b.slot_id WHERE r.id = ?');
            $sp->execute([$id]);
            recalc_rating((int)$sp->fetchColumn());
            flash('Видимость отзыва изменена');
            break;
        case 'add_city':
        case 'add_category':
            $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 80));
            $slug = trim(preg_replace('/[^a-z0-9\-]+/', '-', strtolower((string)($_POST['slug'] ?? ''))), '-');
            if ($name && $slug) {
                try {
                    $act === 'add_city'
                        ? $pdo->prepare('INSERT INTO tu_cities (name, slug) VALUES (?, ?)')->execute([$name, $slug])
                        : $pdo->prepare('INSERT INTO tu_categories (name, slug, icon) VALUES (?, ?, ?)')->execute([$name, $slug, mb_substr((string)($_POST['icon'] ?? ''), 0, 4)]);
                    flash('Добавлено');
                } catch (PDOException $e) { flash('Такой адрес (slug) уже есть', 'error'); }
            }
            break;
        case 'demo_refresh':
            // Учебная функция: сдвигает истёкшие демо-окна на ближайшие дни, чтобы каталог не пустел
            $n = $pdo->exec("UPDATE tu_slots s LEFT JOIN tu_bookings b ON b.slot_id = s.id AND b.status <> 'cancelled'
                SET s.starts_at = CURDATE() + INTERVAL FLOOR(1 + RAND() * 6) DAY + INTERVAL FLOOR(10 + RAND() * 10) HOUR, s.status = 'published'
                WHERE s.status = 'expired' AND b.id IS NULL");
            flash("Обновлено демо-окон: $n");
            break;
    }
    redirect('./?tab=' . urlencode($tab));
}

$counts = $pdo->query("SELECT
    (SELECT COUNT(*) FROM tu_users) users, (SELECT COUNT(*) FROM tu_specialists WHERE is_approved = 0) sp_wait,
    (SELECT COUNT(*) FROM tu_slots WHERE status = 'moderation') slot_wait, (SELECT COUNT(*) FROM tu_complaints WHERE status = 'new') compl,
    (SELECT COUNT(*) FROM tu_slots WHERE status = 'published' AND starts_at > NOW()) open_slots,
    (SELECT COUNT(*) FROM tu_bookings WHERE status <> 'cancelled') bookings,
    (SELECT COALESCE(SUM(amount), 0) FROM tu_payments WHERE status = 'paid') paid,
    (SELECT COUNT(*) FROM tu_slots WHERE status = 'expired') expired")->fetch();
$tabs = ['dash' => 'Сводка', 'moderation' => 'Модерация (' . ($counts['sp_wait'] + $counts['slot_wait']) . ')', 'users' => 'Пользователи',
    'complaints' => 'Жалобы (' . $counts['compl'] . ')', 'reviews' => 'Отзывы', 'dicts' => 'Справочники'];
if (!isset($tabs[$tab])) $tab = 'dash';

page_start(['title' => 'Админ-панель', 'robots' => 'noindex, nofollow']);
?>
<section class="wrap block">
  <h1>Админ-панель TimeUp</h1>
  <nav class="tabs" aria-label="Разделы"><?php foreach ($tabs as $k => $v): ?><a href="?tab=<?= $k ?>" aria-selected="<?= $k === $tab ? 'true' : 'false' ?>"><?= e($v) ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'dash'):
    $byCat = $pdo->query("SELECT cat.name, COUNT(b.id) sold, COALESCE(SUM(b.price), 0) sum FROM tu_categories cat
        LEFT JOIN tu_specialists sp ON sp.category_id = cat.id LEFT JOIN tu_slots s ON s.specialist_id = sp.id
        LEFT JOIN tu_bookings b ON b.slot_id = s.id AND b.status <> 'cancelled' GROUP BY cat.id, cat.name ORDER BY sold DESC")->fetchAll();
    $max = max(1, ...array_map(fn($r) => (int)$r['sold'], $byCat)); ?>
  <ul class="kpi">
    <li><b><?= (int)$counts['users'] ?></b><span>пользователей</span></li>
    <li><b><?= (int)$counts['open_slots'] ?></b><span>окон в каталоге</span></li>
    <li><b><?= (int)$counts['bookings'] ?></b><span>записей</span></li>
    <li><b><?= money($counts['paid']) ?></b><span>оплачено онлайн</span></li>
    <li><b><?= money($counts['paid'] * 0.07) ?></b><span>комиссия сервиса (7%)</span></li>
  </ul>
  <h2>Продажи окон по категориям</h2>
  <div class="bars"><?php foreach ($byCat as $r): ?><div class="bar"><span><?= e($r['name']) ?></span><i style="width:<?= round($r['sold'] / $max * 100) ?>%"></i><b><?= (int)$r['sold'] ?></b></div><?php endforeach; ?></div>
  <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="act" value="demo_refresh">
    <button class="btn btn--ghost btn--sm">Обновить демо-окна (истекло: <?= (int)$counts['expired'] ?>)</button></form>
  <p class="small muted"><a href="migrate.php">Применить миграции БД</a> · <a href="../sitemap.xml">sitemap.xml</a></p>

<?php elseif ($tab === 'moderation'):
    $sps = $pdo->query('SELECT sp.*, u.name, u.email, u.phone, c.name city, cat.name cat FROM tu_specialists sp JOIN tu_users u ON u.id = sp.user_id
        JOIN tu_cities c ON c.id = sp.city_id JOIN tu_categories cat ON cat.id = sp.category_id WHERE sp.is_approved = 0')->fetchAll();
    $sl = $pdo->query("SELECT s.*, v.title, u.name FROM tu_slots s JOIN tu_services v ON v.id = s.service_id JOIN tu_specialists sp ON sp.id = s.specialist_id
        JOIN tu_users u ON u.id = sp.user_id WHERE s.status = 'moderation' AND sp.is_approved = 1 ORDER BY s.starts_at")->fetchAll(); ?>
  <h2>Специалисты на проверке</h2>
  <table class="table"><thead><tr><th>Имя</th><th>Контакты</th><th>Город, категория</th><th>О себе</th><th></th></tr></thead><tbody>
  <?php foreach ($sps as $s): ?><tr><td><?= e($s['name']) ?></td><td class="small"><?= e($s['email']) ?><br><?= e($s['phone']) ?></td><td><?= e($s['city']) ?>, <?= e($s['cat']) ?></td><td class="small"><?= e(mb_substr((string)$s['about'], 0, 120)) ?></td>
    <td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="approve_sp"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn--sm">Одобрить</button></form></td></tr><?php endforeach; ?>
  <?php if (!$sps): ?><tr><td colspan="5" class="muted">Нет заявок</td></tr><?php endif; ?></tbody></table>
  <h2>Окна на модерации</h2>
  <table class="table"><thead><tr><th>Когда</th><th>Мастер</th><th>Услуга</th><th>Цена</th><th></th></tr></thead><tbody>
  <?php foreach ($sl as $s): ?><tr><td><?= e(ru_date($s['starts_at'])) ?></td><td><?= e($s['name']) ?></td><td><?= e($s['title']) ?></td><td><?= money($s['price']) ?></td>
    <td class="actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="approve_slot"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn--sm">Опубликовать</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="reject_slot"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input name="reason" placeholder="Причина" aria-label="Причина отклонения"><button class="btn btn--sm btn--ghost">Отклонить</button></form></td></tr><?php endforeach; ?>
  <?php if (!$sl): ?><tr><td colspan="5" class="muted">Нет окон на проверке</td></tr><?php endif; ?></tbody></table>

<?php elseif ($tab === 'users'):
    $q = trim((string)($_GET['q'] ?? ''));
    $st = $pdo->prepare('SELECT * FROM tu_users WHERE name LIKE ? OR email LIKE ? ORDER BY id DESC LIMIT 100');
    $st->execute(["%$q%", "%$q%"]); ?>
  <form class="filters" method="get"><input type="hidden" name="tab" value="users"><label>Поиск<input name="q" value="<?= e($q) ?>" placeholder="Имя или e-mail"></label><button class="btn btn--sm">Найти</button></form>
  <table class="table"><thead><tr><th>ID</th><th>Имя</th><th>E-mail</th><th>Роль</th><th>Статус</th><th></th></tr></thead><tbody>
  <?php foreach ($st as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td><td><?= e(TU_ROLES[$r['role']]) ?></td><td><?= $r['status'] === 'active' ? 'активен' : '<b>заблокирован</b>' ?></td>
    <td><?php if ($r['role'] !== 'admin'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="<?= $r['status'] === 'active' ? 'block' : 'unblock' ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="link"><?= $r['status'] === 'active' ? 'Заблокировать' : 'Разблокировать' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table>

<?php elseif ($tab === 'complaints'):
    $rows = $pdo->query('SELECT c.*, u.name, s.id slot, s.status slot_status FROM tu_complaints c JOIN tu_users u ON u.id = c.user_id JOIN tu_slots s ON s.id = c.slot_id ORDER BY c.status, c.id DESC')->fetchAll(); ?>
  <table class="table"><thead><tr><th>Дата</th><th>Автор</th><th>Окно</th><th>Текст</th><th>Статус</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><?= e(ru_date($r['created_at'])) ?></td><td><?= e($r['name']) ?></td><td><a href="../slot.php?id=<?= (int)$r['slot'] ?>">№<?= (int)$r['slot'] ?></a> (<?= e(SLOT_STATUS[$r['slot_status']]) ?>)</td><td class="small"><?= e($r['text']) ?></td><td><?= $r['status'] === 'new' ? 'новая' : 'закрыта' ?></td>
    <td class="actions"><?php if ($r['status'] === 'new'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="hide_slot"><input type="hidden" name="id" value="<?= (int)$r['slot'] ?>"><button class="link">Скрыть окно</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="close_complaint"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="link">Закрыть</button></form><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted">Жалоб нет</td></tr><?php endif; ?></tbody></table>

<?php elseif ($tab === 'reviews'):
    $rows = $pdo->query('SELECT r.*, u.name client, m.name master FROM tu_reviews r JOIN tu_bookings b ON b.id = r.booking_id JOIN tu_users u ON u.id = b.client_id
        JOIN tu_slots s ON s.id = b.slot_id JOIN tu_specialists sp ON sp.id = s.specialist_id JOIN tu_users m ON m.id = sp.user_id ORDER BY r.id DESC LIMIT 100')->fetchAll(); ?>
  <table class="table"><thead><tr><th>Клиент → мастер</th><th>Оценка</th><th>Текст</th><th>Виден</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><?= e($r['client']) ?> → <?= e($r['master']) ?></td><td><?= str_repeat('★', (int)$r['rating']) ?></td><td class="small"><?= e($r['text']) ?></td><td><?= $r['is_visible'] ? 'да' : 'нет' ?></td>
    <td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="toggle_review"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="link"><?= $r['is_visible'] ? 'Скрыть' : 'Показать' ?></button></form></td></tr><?php endforeach; ?>
  </tbody></table>

<?php else: $d = dicts(); ?>
  <div class="two">
    <div class="card"><h2 class="h3">Города</h2><ul><?php foreach ($d['cities'] as $c): ?><li><?= e($c['name']) ?> <span class="small muted">/<?= e($c['slug']) ?></span></li><?php endforeach; ?></ul>
      <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="add_city"><label>Название<input name="name" required></label><label>Адрес (латиницей)<input name="slug" required pattern="[a-z0-9\-]+"></label><button class="btn btn--sm">Добавить город</button></form></div>
    <div class="card"><h2 class="h3">Категории услуг</h2><ul><?php foreach ($d['categories'] as $c): ?><li><?= e($c['icon'] . ' ' . $c['name']) ?> <span class="small muted">/<?= e($c['slug']) ?></span></li><?php endforeach; ?></ul>
      <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="add_category"><label>Название<input name="name" required></label><label>Адрес (латиницей)<input name="slug" required pattern="[a-z0-9\-]+"></label><label>Иконка (эмодзи)<input name="icon" maxlength="4"></label><button class="btn btn--sm">Добавить категорию</button></form></div>
  </div>
<?php endif; ?>
</section>
<?php page_end();
