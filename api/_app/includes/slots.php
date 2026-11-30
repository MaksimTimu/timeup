<?php
/**
 * Бизнес-логика окон: текущая цена со снижением, снятие просроченных окон,
 * бронирование в транзакции, рассылка подписчикам, выборка каталога.
 */

const SLOT_STATUS = [
    'moderation' => 'На модерации', 'published' => 'Опубликовано', 'booked' => 'Забронировано',
    'done' => 'Завершено', 'removed' => 'Снято', 'expired' => 'Истекло', 'rejected' => 'Отклонено',
];
const BOOKING_STATUS = ['active' => 'Ожидает визита', 'confirmed' => 'Подтверждена', 'cancelled' => 'Отменена', 'done' => 'Услуга оказана'];

/**
 * Текущая цена окна. Если специалист включил снижение, цена линейно падает
 * от исходной до минимальной в интервале от 24 до 2 часов до начала и округляется до 10 ₽.
 */
function current_price(array $slot, ?int $now = null): float
{
    $now ??= time();
    $price = (float)$slot['price'];
    $min = isset($slot['min_price']) ? (float)$slot['min_price'] : 0.0;
    if (empty($slot['price_drop']) || $min <= 0 || $min >= $price) return $price;
    $left = strtotime($slot['starts_at']) - $now;          // секунд до начала
    $from = 24 * 3600; $to = 2 * 3600;
    if ($left >= $from) return $price;
    if ($left <= $to) return $min;
    $progress = ($from - $left) / ($from - $to);
    return max($min, round(($price - ($price - $min) * $progress) / 10) * 10);
}

function discount_percent(array $slot): int
{
    $old = (float)($slot['old_price'] ?: $slot['service_price'] ?? 0);
    $cur = current_price($slot);
    return $old > $cur ? (int)round(100 - $cur / $old * 100) : 0;
}

/** Окна, время которых прошло, переводятся в «Истекло» (не чаще раза в минуту на сессию). */
function expire_slots(): void
{
    global $pdo;
    if (PHP_SAPI !== 'cli' && ($_SESSION['expire_at'] ?? 0) > time()) return;
    $_SESSION['expire_at'] = time() + 60;
    $pdo->exec("UPDATE tu_slots SET status = 'expired' WHERE status IN ('published','moderation') AND starts_at < NOW()");
    $pdo->exec("UPDATE tu_bookings b JOIN tu_slots s ON s.id = b.slot_id SET b.status = 'done', s.status = 'done'
                WHERE b.status = 'confirmed' AND s.starts_at < NOW() - INTERVAL 3 HOUR");
}

/**
 * Бронирование окна. Строка окна блокируется (SELECT … FOR UPDATE), поэтому
 * два клиента не могут забронировать одно окно одновременно (ФТ-24).
 * @throws RuntimeException с понятным пользователю текстом
 */
function book_slot(PDO $pdo, int $slotId, int $clientId, string $comment = ''): int
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT s.*, sp.user_id AS owner_id, sv.title FROM tu_slots s
            JOIN tu_specialists sp ON sp.id = s.specialist_id JOIN tu_services sv ON sv.id = s.service_id
            WHERE s.id = ? FOR UPDATE');
        $st->execute([$slotId]);
        $slot = $st->fetch();
        if (!$slot) throw new RuntimeException('Окно не найдено');
        if ((int)$slot['owner_id'] === $clientId) throw new RuntimeException('Нельзя забронировать собственное окно');
        if ($slot['status'] !== 'published' || strtotime($slot['starts_at']) <= time()) {
            throw new RuntimeException('Окно уже занято или больше недоступно');
        }
        $price = current_price($slot);
        $pdo->prepare('INSERT INTO tu_bookings (slot_id, client_id, price, comment) VALUES (?, ?, ?, ?)')
            ->execute([$slotId, $clientId, $price, mb_substr($comment, 0, 255)]);
        $bookingId = (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE tu_slots SET status = 'booked' WHERE id = ?")->execute([$slotId]);
        $pdo->prepare("INSERT INTO tu_payments (booking_id, amount, method, status) VALUES (?, ?, 'card', 'new')")->execute([$bookingId, $price]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        if ($e instanceof PDOException && $e->getCode() === '23000') throw new RuntimeException('Окно уже забронировано другим клиентом');
        throw $e;
    }
    $when = ru_date($slot['starts_at']);
    notify((int)$slot['owner_id'], 'booking', "Новая запись: «{$slot['title']}», {$when}", 'pro.php#bookings');
    notify($clientId, 'booking', "Вы записаны: «{$slot['title']}», {$when}. Ждём вас!", 'cabinet.php');
    return $bookingId;
}

/** Уведомляет клиентов, чья подписка подходит под новое опубликованное окно (ФТ-17). */
function notify_subscribers(int $slotId): int
{
    global $pdo;
    $st = $pdo->prepare('SELECT s.*, sv.title, sp.city_id, sp.category_id FROM tu_slots s
        JOIN tu_services sv ON sv.id = s.service_id JOIN tu_specialists sp ON sp.id = s.specialist_id WHERE s.id = ?');
    $st->execute([$slotId]);
    $slot = $st->fetch();
    if (!$slot) return 0;
    $q = $pdo->prepare('SELECT DISTINCT client_id FROM tu_subscriptions WHERE city_id = ?
        AND (category_id IS NULL OR category_id = ?) AND (max_price IS NULL OR max_price >= ?)');
    $q->execute([$slot['city_id'], $slot['category_id'], current_price($slot)]);
    $n = 0;
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        notify((int)$cid, 'subscription', "Новое окно по подписке: «{$slot['title']}», " . ru_date($slot['starts_at']) . ', ' . money(current_price($slot)), 'slot.php?id=' . $slotId);
        $n++;
    }
    return $n;
}

/**
 * Выборка опубликованных окон каталога с фильтрами.
 * $f: city, category, date (today|tomorrow|week|YYYY-MM-DD), max_price, q, sort (soon|cheap|discount|new), specialist
 */
function find_slots(array $f, int $limit = 12, int $offset = 0, ?int &$total = null): array
{
    global $pdo;
    $where = ["s.status = 'published'", 's.starts_at > NOW()', 'sp.is_approved = 1', "u.status = 'active'"];
    $p = [];
    if (!empty($f['city'])) { $where[] = 'c.slug = ?'; $p[] = $f['city']; }
    if (!empty($f['category'])) { $where[] = 'cat.slug = ?'; $p[] = $f['category']; }
    if (!empty($f['specialist'])) { $where[] = 'sp.id = ?'; $p[] = (int)$f['specialist']; }
    if (!empty($f['date'])) {
        if ($f['date'] === 'today') $where[] = 'DATE(s.starts_at) = CURDATE()';
        elseif ($f['date'] === 'tomorrow') $where[] = 'DATE(s.starts_at) = CURDATE() + INTERVAL 1 DAY';
        elseif ($f['date'] === 'week') $where[] = 's.starts_at < CURDATE() + INTERVAL 7 DAY';
        elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['date'])) { $where[] = 'DATE(s.starts_at) = ?'; $p[] = $f['date']; }
    }
    if (!empty($f['max_price'])) { $where[] = 'LEAST(s.price, COALESCE(NULLIF(s.min_price,0), s.price)) <= ?'; $p[] = (float)$f['max_price']; }
    if (!empty($f['q'])) {
        $where[] = '(sv.title LIKE ? OR u.name LIKE ? OR cat.name LIKE ? OR sp.district LIKE ?)';
        $like = '%' . mb_substr(trim($f['q']), 0, 60) . '%';
        array_push($p, $like, $like, $like, $like);
    }
    $order = match ($f['sort'] ?? 'soon') {
        'cheap' => 's.price ASC', 'discount' => '(1 - s.price / GREATEST(s.old_price, 1)) DESC', 'new' => 's.created_at DESC',
        'rating' => 'sp.rating DESC', default => 's.starts_at ASC',
    };
    $from = ' FROM tu_slots s JOIN tu_specialists sp ON sp.id = s.specialist_id JOIN tu_users u ON u.id = sp.user_id
        JOIN tu_services sv ON sv.id = s.service_id JOIN tu_cities c ON c.id = sp.city_id JOIN tu_categories cat ON cat.id = sp.category_id
        WHERE ' . implode(' AND ', $where);
    $cnt = $pdo->prepare('SELECT COUNT(*)' . $from);
    $cnt->execute($p);
    $total = (int)$cnt->fetchColumn();
    $st = $pdo->prepare('SELECT s.*, sv.title, sv.duration_min, sv.price AS service_price, u.name AS specialist_name, sp.photo, sp.rating,
        sp.reviews_count, sp.district, sp.id AS sp_id, c.name AS city_name, cat.name AS category_name, cat.slug AS category_slug'
        . $from . " ORDER BY $order LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset);
    $st->execute($p);
    return $st->fetchAll();
}

function recalc_rating(int $specialistId): void
{
    global $pdo;
    $pdo->prepare('UPDATE tu_specialists sp SET
        rating = (SELECT COALESCE(ROUND(AVG(r.rating), 2), 0) FROM tu_reviews r JOIN tu_bookings b ON b.id = r.booking_id JOIN tu_slots s ON s.id = b.slot_id WHERE s.specialist_id = sp.id AND r.is_visible = 1),
        reviews_count = (SELECT COUNT(*) FROM tu_reviews r JOIN tu_bookings b ON b.id = r.booking_id JOIN tu_slots s ON s.id = b.slot_id WHERE s.specialist_id = sp.id AND r.is_visible = 1)
        WHERE sp.id = ?')->execute([$specialistId]);
}
