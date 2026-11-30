<?php
/** Вспомогательный процесс для теста параллельного бронирования: пытается забронировать окно и печатает OK или FAIL. */
require __DIR__ . '/../includes/bootstrap.php';
usleep(random_int(0, 50000));
try {
    book_slot($pdo, (int)$argv[1], (int)$argv[2]);
    echo 'OK';
} catch (Throwable $e) {
    echo 'FAIL';
}
