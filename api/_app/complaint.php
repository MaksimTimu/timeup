<?php
require __DIR__ . '/includes/bootstrap.php';
csrf_check();
$u = require_role();
$slotId = (int)($_POST['slot_id'] ?? 0);
$text = trim(mb_substr((string)($_POST['text'] ?? ''), 0, 1000));
if ($slotId && mb_strlen($text) >= 10) {
    $pdo->prepare('INSERT INTO tu_complaints (user_id, slot_id, text) VALUES (?, ?, ?)')->execute([$u['id'], $slotId, $text]);
    foreach ($pdo->query("SELECT id FROM tu_users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN) as $a) {
        notify((int)$a, 'complaint', 'Новая жалоба на окно №' . $slotId, 'admin/?tab=complaints');
    }
    flash('Жалоба отправлена администратору. Спасибо!');
} else {
    flash('Опишите проблему подробнее (от 10 символов)', 'error');
}
redirect('slot.php?id=' . $slotId);
