<?php
declare(strict_types=1);
define('BUGBOARD_BOOT', true);
require __DIR__ . '/app/bootstrap.php';
$c = app_config();
if (!empty($c['installed'])) { header('Location: ' . base_path() . '/', true, 302); exit; }
$error = ''; $step = $c ? 2 : 1;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        if ($step === 1) {
            $driver = post_string('db_driver', 10) ?: 'sqlite';
            if (!in_array($driver, ['sqlite', 'mysql'], true)) {
                throw new InvalidArgumentException('Выберите тип базы данных.');
            }
            $c = [
                'installed'=>false,
                'db_driver'=>$driver,
                'app_key'=>bin2hex(random_bytes(32)),
                'setup_secret'=>bin2hex(random_bytes(32)),
            ];
            if ($driver === 'mysql') {
                $c['db_host'] = post_string('db_host', 200);
                $c['db_port'] = (int)($_POST['db_port'] ?? 3306);
                $c['db_name'] = post_string('db_name', 100);
                $c['db_user'] = post_string('db_user', 100);
                $c['db_pass'] = (string)($_POST['db_pass'] ?? '');
                if ($c['db_host'] === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $c['db_name']) ||
                    $c['db_user'] === '' || $c['db_port'] < 1 || $c['db_port'] > 65535) {
                    throw new InvalidArgumentException('Проверьте параметры MySQL. Имя базы — латиница, цифры и _.');
                }
            }
            if (!is_writable(__DIR__.'/storage') || !is_writable(__DIR__.'/storage/uploads')) {
                throw new RuntimeException('Каталоги storage и storage/uploads должны быть доступны для записи PHP.');
            }
            if (!extension_loaded('fileinfo')) { throw new RuntimeException('Нужно PHP-расширение fileinfo.'); }
            $pdo = make_pdo($c);
            $schema = file_get_contents(__DIR__.'/app/schema_'.$driver.'.sql');
            if ($schema === false) { throw new RuntimeException('Отсутствует схема базы данных.'); }
            // CREATE IF NOT EXISTS allows resuming a partially interrupted installation.
            foreach (explode(';', $schema) as $sql) { if (trim($sql) !== '') { $pdo->exec($sql); } }
            foreach (['site_name'=>'BugBoard', 'tagline'=>'Простое управление ошибками',
                'intro'=>'Нашли ошибку? Расскажите о ней — мы разберёмся.',
                'default_theme'=>'system', 'accent_color'=>'#5859e7', 'logo_mime'=>''] as $key=>$v) {
                save_setting($pdo, $key, $v);
            }
            if (!(int)$pdo->query('SELECT COUNT(*) FROM report_types')->fetchColumn()) {
                $q = $pdo->prepare('INSERT INTO report_types (name, sort_order, active) VALUES (?,?,1)');
                foreach (['Ошибка интерфейса','Функциональная ошибка','Производительность','Безопасность','Другое'] as $i=>$name) {
                    $q->execute([$name, $i*10]);
                }
            }
            if (!(int)$pdo->query('SELECT COUNT(*) FROM priorities')->fetchColumn()) {
                $q = $pdo->prepare('INSERT INTO priorities (name, weight, color, active) VALUES (?,?,?,1)');
                foreach ([['Критическая',100,'#ef4444'],['Высокая',75,'#f97316'],
                    ['Средняя',50,'#eab308'],['Низкая',25,'#22c55e']] as [$name,$weight,$color]) {
                    $q->execute([$name,$weight,$color]);
                }
            }
            write_config($c);
            $_SESSION['setup_secret'] = $c['setup_secret'];
            header('Location: install.php', true, 303); exit;
        }
        if (!isset($_SESSION['setup_secret']) || !hash_equals((string)$c['setup_secret'], (string)$_SESSION['setup_secret'])) { throw new RuntimeException('Сессия установщика недействительна. Вернитесь в браузер, где выполнялась установка.'); }
        $username = post_string('username', 45); $display = post_string('display_name', 120);
        $email = strtolower(post_string('email', 190)); $pass = (string)($_POST['password'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9_]{3,45}$/', $username) || mb_len($display)<2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass)<10 || strlen($pass)>4096) { throw new InvalidArgumentException('Проверьте имя, логин, email и пароль (не менее 10 символов).'); }
        if (!hash_equals($pass, (string)($_POST['password_confirm'] ?? ''))) { throw new InvalidArgumentException('Пароли не совпадают.'); }
        $pdo = make_pdo($c);
        if ((int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='master'")->fetchColumn()) { throw new RuntimeException('Мастер-аккаунт уже создан.'); }
        $q = $pdo->prepare('INSERT INTO users (username, display_name, email, password_hash, role, status, theme, created_at, verified_at) VALUES (?,?,?,?,?,?,?,?,?)');
        $now=gmdate('Y-m-d H:i:s');
        $q->execute([$username,$display,$email,password_hash($pass,PASSWORD_DEFAULT),'master','approved','system',$now,$now]);
        $masterId=(int)$pdo->lastInsertId();
        $c['installed'] = true; unset($c['setup_secret']);
        write_config($c);
        unset($_SESSION['setup_secret']);
        session_regenerate_id(true); $_SESSION['uid']=$masterId;
        issue_remember_login($masterId, $pdo);
        header('Location: ' . url('dashboard'), true, 303); exit;
    } catch (Throwable $e) { $error = $e->getMessage(); }
}
$blocked = $step===2 && (empty($_SESSION['setup_secret']) || !hash_equals((string)($c['setup_secret'] ?? ''), (string)$_SESSION['setup_secret']));
?><!doctype html><html lang="ru" data-theme="system"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Установка BugBoard</title><style>html{background:#f7f8fb;color-scheme:light}html[data-theme="dark"]{background:#10141d;color-scheme:dark}@media(prefers-color-scheme:dark){html[data-theme="system"]{background:#10141d;color-scheme:dark}}</style><script src="assets/theme-init.js?v=1.5.0"></script><link rel="stylesheet" href="assets/style.css?v=1.5.0"></head><body>
<div class="install-screen"><div class="install-box">
<div class="brand install-brand"><span class="brand-icon">B</span><span>BugBoard <small>SETUP</small></span></div>
<div class="steps"><span class="<?= $step===1?'on':'done' ?>">1. База данных</span><span class="<?= $step===2?'on':'' ?>">2. Мастер-аккаунт</span></div>
<h1><?= $step===1?'Установка за два шага':'Создайте мастер-аккаунт' ?></h1>
<p class="muted"><?= $step===1?'Выберите SQLite для установки без паролей и отдельного сервера БД. MySQL также поддерживается. Таблицы создадутся автоматически.':'Этот аккаунт получит полный доступ и сможет назначать администраторов. Данные будут сохранены в защищённой базе.' ?></p>
<?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>
<?php if ($blocked): ?><div class="alert alert-error">Для завершения используйте ту же сессию браузера, в которой запускали установку. Если сессия потеряна, удалите <code>storage/config.php</code> и повторите установку с чистой базой данных.</div>
<?php else: ?><form method="post" class="form-stack"><?= csrf_input() ?>
<?php if ($step===1): ?>
<div class="db-options" role="radiogroup" aria-label="Тип базы данных">
<label class="db-option"><input type="radio" name="db_driver" value="sqlite" checked><span><strong>SQLite <em class="db-recommended">Рекомендуем</em></strong><small>Создаётся сама · не нужны сервер, логин и пароль · подходит для небольших проектов</small></span></label>
<label class="db-option"><input type="radio" name="db_driver" value="mysql"><span><strong>MySQL</strong><small>Для существующей базы и более высокой нагрузки · нужны данные подключения</small></span></label>
</div>
<div class="db-sqlite-notice">Готово к установке: BugBoard создаст локальную базу <code>storage/database/bugboard.sqlite</code>. Никаких данных вводить не нужно.</div>
<div class="db-mysql-fields form-stack" id="mysql-fields" hidden>
  <div class="form-row"><label>Сервер MySQL<input name="db_host" value="localhost" placeholder="localhost или db"></label><label>Порт<input name="db_port" type="number" value="3306" min="1" max="65535"></label></div>
  <label>Имя базы данных<input name="db_name" autocomplete="off" placeholder="bugboard"></label>
  <label>Пользователь MySQL<input name="db_user" autocomplete="username"></label>
  <label>Пароль MySQL<input name="db_pass" type="password" autocomplete="new-password"></label>
</div>
<?php else: ?>
<label>Отображаемое имя<input name="display_name" required maxlength="120" placeholder="Главный администратор"></label>
<label>Логин<input name="username" pattern="[A-Za-z0-9_]{3,45}" required placeholder="admin"></label>
<label>Email<input name="email" type="email" required autocomplete="email"></label>
<label>Пароль<input name="password" type="password" minlength="10" required autocomplete="new-password"></label>
<label>Повторите пароль<input name="password_confirm" type="password" minlength="10" required autocomplete="new-password"></label>
<?php endif; ?><button class="btn btn-primary btn-wide" type="submit"><?= $step===1?'Подключить и установить':'Создать мастер-аккаунт' ?> <span aria-hidden="true">→</span></button>
</form><?php endif; ?><p class="install-foot">PHP 8.2+ · PDO SQLite или PDO MySQL · Fileinfo</p>
</div></div><script src="assets/app.js?v=1.5.0" defer></script></body></html>
