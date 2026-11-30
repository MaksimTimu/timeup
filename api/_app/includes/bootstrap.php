<?php
/**
 * Общая загрузка TimeUp: часовой пояс, сессия, БД, вспомогательные функции,
 * авторизация по ролям, CSRF-защита и flash-сообщения.
 */
declare(strict_types=1);
date_default_timezone_set('Europe/Moscow');
ini_set('display_errors', '0');

require_once __DIR__ . '/../config/db.php';

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/**
 * Хранение сессий в таблице tu_sessions. Нужно на бессерверном хостинге (Vercel),
 * где каждый запрос может обработать новый экземпляр функции без общих файлов.
 */
class DbSessionHandler implements SessionHandlerInterface
{
    public function __construct(private PDO $pdo) {}
    public function open($path, $name): bool { return true; }
    public function close(): bool { return true; }
    public function read($id): string|false
    {
        $st = $this->pdo->prepare('SELECT data FROM tu_sessions WHERE id = ? AND updated_at > ?');
        $st->execute([$id, time() - 86400]);
        return (string)($st->fetchColumn() ?: '');
    }
    public function write($id, $data): bool
    {
        $this->pdo->prepare('REPLACE INTO tu_sessions (id, data, updated_at) VALUES (?, ?, ?)')->execute([$id, $data, time()]);
        return true;
    }
    public function destroy($id): bool
    {
        $this->pdo->prepare('DELETE FROM tu_sessions WHERE id = ?')->execute([$id]);
        return true;
    }
    public function gc($max): int|false
    {
        return $this->pdo->prepare('DELETE FROM tu_sessions WHERE updated_at < ?')->execute([time() - 86400]) ? 1 : 0;
    }
}

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    if (getenv('VERCEL') || getenv('TU_DB_SESSIONS')) {
        session_set_save_handler(new DbSessionHandler($pdo), true);
    }
    session_name('TIMEUPSESS');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

require_once __DIR__ . '/slots.php';
require_once __DIR__ . '/layout.php';

const TU_NAME = 'TimeUp';
const TU_ROLES = ['client' => 'Клиент', 'specialist' => 'Специалист', 'admin' => 'Администратор'];

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function money($v): string
{
    return number_format((float)$v, 0, ',', ' ') . ' ₽';
}

function ru_date(string $dt, bool $withTime = true): string
{
    static $m = ['', 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
    $t = strtotime($dt);
    $day = date('Y-m-d', $t);
    $label = $day === date('Y-m-d') ? 'Сегодня' : ($day === date('Y-m-d', strtotime('+1 day')) ? 'Завтра' : date('j', $t) . ' ' . $m[(int)date('n', $t)]);
    return $label . ($withTime ? ', ' . date('H:i', $t) : '');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

// ---------- CSRF ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ошибка безопасности формы. Обновите страницу и повторите.');
    }
}

// ---------- Пользователь и роли ----------
function current_user(): ?array
{
    global $pdo;
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $st = $pdo->prepare("SELECT * FROM tu_users WHERE id = ? AND status = 'active'");
            $st->execute([$_SESSION['uid']]);
            $u = $st->fetch() ?: null;
            if (!$u) unset($_SESSION['uid']);
        }
    }
    return $u;
}

function require_role(string ...$roles): array
{
    $u = current_user();
    if (!$u) {
        flash('Войдите, чтобы продолжить', 'warn');
        redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    }
    if ($roles && !in_array($u['role'], $roles, true)) {
        http_response_code(403);
        page_start(['title' => 'Доступ запрещён', 'robots' => 'noindex']);
        echo '<section class="wrap narrow"><h1>Доступ запрещён</h1><p>Раздел доступен только для роли: ' . e(implode(', ', array_map(fn($r) => TU_ROLES[$r], $roles))) . '.</p></section>';
        page_end();
        exit;
    }
    return $u;
}

function specialist_of(int $userId): ?array
{
    global $pdo;
    $st = $pdo->prepare('SELECT * FROM tu_specialists WHERE user_id = ?');
    $st->execute([$userId]);
    return $st->fetch() ?: null;
}

function notify(int $userId, string $type, string $message, ?string $link = null): void
{
    global $pdo;
    $pdo->prepare('INSERT INTO tu_notifications (user_id, type, message, link) VALUES (?, ?, ?, ?)')->execute([$userId, $type, $message, $link]);
}

function unread_count(int $userId): int
{
    global $pdo;
    $st = $pdo->prepare('SELECT COUNT(*) FROM tu_notifications WHERE user_id = ? AND is_read = 0');
    $st->execute([$userId]);
    return (int)$st->fetchColumn();
}

function dicts(): array
{
    global $pdo;
    static $d = null;
    if ($d === null) {
        $d = [
            'cities' => $pdo->query('SELECT * FROM tu_cities ORDER BY name')->fetchAll(),
            'categories' => $pdo->query('SELECT * FROM tu_categories ORDER BY sort, name')->fetchAll(),
        ];
    }
    return $d;
}

// Снимает просроченные окна и обновляет рейтинги — лёгкая «фоновая» работа при заходе на сайт
try {
    expire_slots();
} catch (PDOException $e) {
    // таблиц ещё нет — идёт первая установка через admin/migrate.php
}

function flash_pending(): bool
{
    return isset($_SESSION['flash']);
}
