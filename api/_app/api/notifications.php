<?php
/** Количество непрочитанных уведомлений текущего пользователя (опрос раз в минуту из js/app.js). */
require __DIR__ . '/../includes/bootstrap.php';
$u = current_user();
session_write_close();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['unread' => $u ? unread_count((int)$u['id']) : 0]);
