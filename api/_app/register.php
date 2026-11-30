<?php
require __DIR__ . '/includes/bootstrap.php';
$d = dicts();
$next = (string)($_GET['next'] ?? $_POST['next'] ?? '');
if (!preg_match('~^[a-z0-9_\-]+\.php(\?[^\s]*)?$~i', $next)) $next = '';
$role = ($_POST['role'] ?? $_GET['role'] ?? 'client') === 'specialist' ? 'specialist' : 'client';
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!empty($_POST['website'])) exit;   // honeypot от ботов
    $name = trim((string)($_POST['name'] ?? ''));
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = preg_replace('/[^\d+]/', '', (string)($_POST['phone'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    if (mb_strlen($name) < 2) $errors[] = 'Укажите имя';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Неверный e-mail';
    if (!preg_match('/^\+?\d{10,12}$/', $phone)) $errors[] = 'Телефон в формате +7XXXXXXXXXX';
    if (mb_strlen($pass) < 8 || !preg_match('/\d/', $pass) || !preg_match('/\pL/u', $pass)) $errors[] = 'Пароль — от 8 символов, буквы и цифры';
    if (empty($_POST['agree'])) $errors[] = 'Нужно согласие на обработку персональных данных';
    if ($role === 'specialist') {
        $cityId = (int)($_POST['city_id'] ?? 0);
        $catId = (int)($_POST['category_id'] ?? 0);
        if (!$cityId || !$catId) $errors[] = 'Выберите город и категорию услуг';
    }
    if (!$errors) {
        $chk = $pdo->prepare('SELECT 1 FROM tu_users WHERE email = ?');
        $chk->execute([$email]);
        if ($chk->fetchColumn()) $errors[] = 'Этот e-mail уже зарегистрирован';
    }
    if (!$errors) {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO tu_users (role, name, email, phone, password_hash) VALUES (?, ?, ?, ?, ?)')
            ->execute([$role, $name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT)]);
        $uid = (int)$pdo->lastInsertId();
        if ($role === 'specialist') {
            $pdo->prepare('INSERT INTO tu_specialists (user_id, city_id, category_id, district, about) VALUES (?, ?, ?, ?, ?)')
                ->execute([$uid, $cityId, $catId, trim((string)($_POST['district'] ?? '')), '']);
            $admins = $pdo->query("SELECT id FROM tu_users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($admins as $a) notify((int)$a, 'moderation', "Новый специалист на проверку: $name", 'admin/?tab=specialists');
        }
        $pdo->commit();
        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        flash($role === 'specialist' ? 'Профиль создан! Заполните услуги — после проверки администратором ваши окна появятся в каталоге.' : 'Добро пожаловать в TimeUp!');
        redirect($next ?: ($role === 'specialist' ? 'pro.php' : 'catalog.php'));
    }
}
page_start(['title' => 'Регистрация', 'path' => 'register.php', 'description' => 'Регистрация в TimeUp: клиентам — запись в свободные окна мастеров со скидкой, специалистам — продажа освободившегося времени.']);
?>
<section class="wrap narrow block">
  <h1>Регистрация</h1>
  <div class="tabs" role="tablist">
    <a role="tab" aria-selected="<?= $role === 'client' ? 'true' : 'false' ?>" href="?role=client<?= $next ? '&next=' . urlencode($next) : '' ?>">Я клиент</a>
    <a role="tab" aria-selected="<?= $role === 'specialist' ? 'true' : 'false' ?>" href="?role=specialist">Я мастер</a>
  </div>
  <?php foreach ($errors as $er): ?><p class="alert alert--error" role="alert"><?= e($er) ?></p><?php endforeach; ?>
  <form method="post" class="card stack">
    <?= csrf_field() ?>
    <input type="hidden" name="role" value="<?= $role ?>"><input type="hidden" name="next" value="<?= e($next) ?>">
    <div class="hp" aria-hidden="true"><label>Сайт<input name="website" tabindex="-1" autocomplete="off"></label></div>
    <label>Имя<input name="name" required maxlength="100" autocomplete="name" value="<?= e($_POST['name'] ?? '') ?>"></label>
    <label>E-mail<input type="email" name="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>"></label>
    <label>Телефон<input type="tel" name="phone" required placeholder="+79001234567" autocomplete="tel" value="<?= e($_POST['phone'] ?? '') ?>"></label>
    <label>Пароль<input type="password" name="password" required minlength="8" autocomplete="new-password"><small class="muted">От 8 символов, буквы и цифры</small></label>
    <?php if ($role === 'specialist'): ?>
      <label>Город<select name="city_id" required><option value="">Выберите</option><?php foreach ($d['cities'] as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
      <label>Категория услуг<select name="category_id" required><option value="">Выберите</option><?php foreach ($d['categories'] as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
      <label>Район или метро<input name="district" maxlength="100"></label>
    <?php endif; ?>
    <label class="check"><input type="checkbox" name="agree" value="1" required> Согласен на обработку персональных данных по <a href="privacy.php" target="_blank">политике конфиденциальности</a> (152-ФЗ)</label>
    <button class="btn btn--block" type="submit">Создать аккаунт</button>
  </form>
  <p>Уже есть аккаунт? <a href="login.php">Войти</a></p>
</section>
<?php page_end();
