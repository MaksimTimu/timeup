<?php
/** Бронирование окна (POST). Логика транзакции — book_slot() в includes/slots.php. */
require __DIR__ . '/includes/bootstrap.php';
csrf_check();
$slotId = (int)($_POST['slot_id'] ?? 0);
$u = current_user();
if (!$u) {
    flash('Войдите или зарегистрируйтесь — окно останется доступным, если его не займут', 'warn');
    redirect('login.php?next=' . urlencode('slot.php?id=' . $slotId));
}
try {
    $bookingId = book_slot($pdo, $slotId, (int)$u['id'], trim((string)($_POST['comment'] ?? '')));
    flash('Запись оформлена! Подтверждение и детали — в разделе «Мои записи».');
    redirect('cabinet.php?booked=' . $bookingId);
} catch (RuntimeException $e) {
    flash($e->getMessage(), 'error');
    redirect('slot.php?id=' . $slotId);
}
