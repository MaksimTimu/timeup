<?php
require __DIR__ . '/includes/bootstrap.php';
$next = (string)($_GET['next'] ?? $_POST['next'] ?? '');
// Переход только внутри сайта (защита от открытого редиректа)
if (!preg_match('~^[a-z0-9_\-]+\.php(\?[^\s]*)?$|^admin/~i', $next)) $next = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    // Ограничение попыток входа: не более 5 ошибок за 10 минут в одной сессии
    $_SESSION['fails'] = array_filter($_SESSION['fails'] ?? [], fn($t) => $t > time() - 600);
    if (count($_SESSION['fails']) >= 5) {
        $error = 'Слишком много попыток. Подождите 10 минут.';
    } else {
        $st = $pdo->prepare('SELECT * FROM tu_users WHERE email = ?');
        $st->execute([$email]);
        $user = $st->fetch();
        if (!$user || !password_verify((string)($_POST['password'] ?? ''), $user['password_hash'])) {
            $_SESSION['fails'][] = time();
            $error = 'Неверный e-mail или пароль';
        } elseif ($user['status'] !== 'active') {
            $error = 'Учётная запись заблокирована. Напишите в поддержку.';
        } else {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$user['id'];
            unset($_SESSION['fails']);
            $home = ['admin' => 'admin/', 'specialist' => 'pro.php', 'client' => 'cabinet.php'][$user['role']];
            redirect($next ?: $home);
        }
    }
}
page_start(['title' => 'Вход', 'robots' => 'noindex, follow', 'path' => 'login.php']);
?>
<section class="wrap narrow block">
  <h1>Вход в TimeUp</h1>
  <?php if ($error): ?><p class="alert alert--error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" class="card stack">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <label>E-mail<input type="email" name="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>"></label>
    <label>Пароль<input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn btn--block" type="submit">Войти</button>
  </form>
  <p>Нет аккаунта? <a href="register.php<?= $next ? '?next=' . urlencode($next) : '' ?>">Зарегистрироваться</a></p>
</section>
<?php page_end();
