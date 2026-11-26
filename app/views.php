<?php
declare(strict_types=1);
if (!defined('BUGBOARD_BOOT')) { http_response_code(403); exit; }

function nav_item(string $page, string $label, string $symbol, string $active): string {
    return '<a class="nav-link '.($active === $page?'active':'').'" href="'.e(url($page)).'"><span class="nav-symbol">'.$symbol.'</span><span>'.e($label).'</span></a>';
}
function public_mobile_link(string $route, string $label, string $icon, string $current): string {
    $selected = $current === $route;
    return '<a class="public-mobile-link'.($selected ? ' is-active' : '').'" href="'.e(url($route)).'"'.($selected ? ' aria-current="page"' : '').'><span aria-hidden="true">'.$icon.'</span>'.e($label).'</a>';
}
function theme_control(): string {
    $current = theme_preference();
    return '<div class="theme-wrap"><span class="theme-icon" aria-hidden="true">◐</span><label class="sr-only" for="theme-control">Тема оформления</label><select id="theme-control" data-initial="'.e($current).'" data-auth="'.(approved()?'1':'0').'" data-csrf="'.e(csrf_token()).'"><option value="system">Авто</option><option value="light">Светлая</option><option value="dark">Тёмная</option></select></div>';
}
function brand_html(): string {
    $logo = setting('logo_mime') !== '' && is_file(ROOT.'/storage/site-logo.bin');
    return '<a class="brand" href="'.e(url('home')).'">'.($logo ? '<img class="brand-image" src="'.e(url('logo')).'" alt="">' : '<span class="brand-icon">B</span>').'<span class="brand-name">'.h(setting('site_name','BugBoard')).'</span></a>';
}
function layout_start(string $title, string $active = '', bool $panel = false): void {
    $site = setting('site_name','BugBoard');
    $person = user();
    $preferredTheme = theme_preference();
    $serverTheme = $preferredTheme === 'system' ? 'system' : $preferredTheme;
    $accent = accent_color();
    $publicRoute = trim((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
    $publicBase = trim(base_path(), '/');
    if ($publicBase !== '' && ($publicRoute === $publicBase || str_starts_with($publicRoute, $publicBase.'/'))) {
        $publicRoute = trim(substr($publicRoute, strlen($publicBase)), '/');
    }
    if ($publicRoute === '' || $publicRoute === 'index.php') { $publicRoute = 'home'; }
    ?><!doctype html><html lang="ru" data-theme="<?= e($serverTheme) ?>" data-theme-preference="<?= e($preferredTheme) ?>" data-theme-cookie="<?= in_array(($_COOKIE['BUGBOARD_THEME'] ?? ''), ['system','light','dark'], true) ? '1' : '0' ?>" data-base-path="<?= e(base_path()) ?>" style="--accent:<?= e($accent) ?>;--accent-ink:<?= accent_ink() ?>;--accent-hover:color-mix(in srgb,<?= e($accent) ?> 82%,black);--accent-wash:color-mix(in srgb,<?= e($accent) ?> 12%,transparent)"><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="description" content="<?= h(setting('tagline','Удобный баг-трекер')) ?>">
    <meta name="theme-color" content="<?= $serverTheme === 'dark' ? '#10141d' : '#f7f8fb' ?>">
    <title><?= h($title.' · '.$site) ?></title>
    <style>html{background:#f7f8fb;color-scheme:light}html[data-theme="dark"]{background:#10141d;color-scheme:dark}@media(prefers-color-scheme:dark){html[data-theme="system"]{background:#10141d;color-scheme:dark}}</style>
    <script src="<?= e(base_path()) ?>/assets/theme-init.js?v=1.7.0"></script>
    <link rel="stylesheet" href="<?= e(base_path()) ?>/assets/style.css?v=1.7.0"><script src="<?= e(base_path()) ?>/assets/app.js?v=1.7.0" defer></script><script src="<?= e(base_path()) ?>/assets/features.js?v=1.7.0" defer></script></head><body>
    <?php if ($panel): ?><div class="app-shell"><aside class="sidebar">
        <div class="sidebar-head"><?= brand_html() ?><button type="button" class="icon-button close-sidebar" aria-label="Закрыть меню" data-sidebar-toggle>✕</button></div>
        <div class="sidebar-subtitle">РАБОЧЕЕ ПРОСТРАНСТВО</div>
        <nav class="side-nav" aria-label="Меню разработчика">
        <?= nav_item('dashboard', 'Обзор', '◫', $active) ?>
        <?= nav_item('reports', 'Баги', '☷', $active==='reports' && (($_GET['assignee'] ?? '')==='mine' || ($_GET['view'] ?? '')==='archive') ? '' : $active) ?>
        <?= nav_item('ideas', 'Предложения', '✧', $active==='ideas' && ($_GET['view'] ?? '')==='archive' ? '' : $active) ?>
        <?= nav_item('tasks', 'Доска задач', '▦', $active) ?>
        <a class="nav-link <?= $active==='reports' && ($_GET['assignee'] ?? '')==='mine' ? 'active' : '' ?>" href="<?= e(url('reports',['assignee'=>'mine'])) ?>"><span class="nav-symbol">◎</span><span>Назначенные баги</span></a>
        <a class="nav-link <?= in_array($active, ['reports','ideas'], true) && ($_GET['view'] ?? '')==='archive' ? 'active' : '' ?>" href="<?= e(url('reports',['view'=>'archive'])) ?>"><span class="nav-symbol">▤</span><span>Архив обращений</span></a>
        <?= nav_item('home', 'Сообщить о баге', '＋', $active) ?>
        <?= nav_item('suggest', 'Предложить идею', '✦', $active) ?>
        <?php if (is_admin()): ?><span class="nav-group">УПРАВЛЕНИЕ</span>
        <?= nav_item('users','Пользователи','♙',$active) ?>
        <?= nav_item('taxonomy','Типы и важность','◇',$active) ?>
        <?= nav_item('settings','Настройки сайта','⚙',$active) ?><?php endif; ?>
        </nav><div class="sidebar-bottom"><div class="sidebar-user"><span class="avatar"><?= h(strtoupper(substr($person['display_name'] ?? 'U',0,1))) ?></span><div><strong><?= h($person['display_name'] ?? '') ?></strong><small><?= h(role_name($person['role'] ?? '')) ?></small></div></div>
        <form method="post" action="<?= e(url('home')) ?>"><?= csrf_input() ?><input type="hidden" name="action" value="logout"><button class="logout-link" type="submit">Выйти из аккаунта <span>↗</span></button></form></div>
    </aside><div class="sidebar-shade" data-sidebar-toggle></div><div class="main-area">
    <header class="topbar"><div class="topbar-left"><button class="icon-button mobile-menu" data-sidebar-toggle aria-label="Открыть меню">☰</button><span class="breadcrumb">Панель / <strong><?= h($title) ?></strong></span></div><div class="topbar-actions"><?= theme_control() ?><button class="icon-button sound-toggle" type="button" data-sound-toggle data-url="<?= e(url('alerts')) ?>" title="Уведомления о новых багах, в том числе в фоновой вкладке" aria-label="Включить уведомления">♫</button><span class="alert-pop" id="bug-alert-live" role="status" aria-live="polite"></span><a class="icon-button topbar-new" href="<?= e(url('home')) ?>" title="Новый репорт">＋</a></div></header>
    <main class="main-content">
    <?php else: ?><header class="public-header"><div class="public-header-inner"><?= brand_html() ?><nav class="public-nav" aria-label="Главная навигация"><a href="<?= e(url('home')) ?>">Сообщить об ошибке</a><a href="<?= e(url('suggest')) ?>">Предложить идею</a><a href="<?= e(url('track')) ?>">Проверить статус</a><?php if (can_manage()): ?><a href="<?= e(url('dashboard')) ?>">Панель</a><?php elseif (approved()): ?><a href="<?= e(url('my')) ?>">Мои репорты</a><?php elseif ($person): ?><a href="<?= e(url('waiting')) ?>">Мой аккаунт</a><?php else: ?><a href="<?= e(url('login')) ?>">Войти</a><?php endif; ?></nav><div class="header-right"><?= theme_control() ?><?php if (!$person): ?><a class="btn btn-small btn-outline" href="<?= e(url('register')) ?>">Регистрация</a><?php else: ?><form method="post" action="<?= e(url('home')) ?>" class="inline-form"><?= csrf_input() ?><input type="hidden" name="action" value="logout"><button class="btn btn-small btn-outline" type="submit">Выйти</button></form><?php endif; ?></div></div>
    <nav class="public-mobile-nav" aria-label="Навигация на телефоне">
      <?= public_mobile_link('home','Репорт','＋',$publicRoute) ?>
      <?= public_mobile_link('suggest','Предложение','✦',$publicRoute) ?>
      <?= public_mobile_link('track','Статус','◎',$publicRoute) ?>
      <?php if (can_manage()): ?>
        <?= public_mobile_link('dashboard','Панель','▦',$publicRoute) ?>
      <?php elseif (approved()): ?>
        <?= public_mobile_link('my','Мои репорты','☷',$publicRoute) ?>
      <?php elseif ($person): ?>
        <?= public_mobile_link('waiting','Аккаунт','♙',$publicRoute) ?>
      <?php else: ?>
        <?= public_mobile_link('login','Войти','↗',$publicRoute) ?>
      <?php endif; ?>
    </nav></header><main class="public-main">
    <?php endif; ?>
    <?php foreach (take_flash() as [$kind,$message]): ?><div class="alert alert-<?= e($kind) ?>" role="status"><?= h($message) ?></div><?php endforeach; ?>
    <?php
}
function layout_end(bool $panel = false): void {
    if ($panel) { echo '</main></div></div>'; }
    else { echo '</main><footer class="public-footer">'.h(setting('site_name','BugBoard')).' <span>· Баги под контролем</span></footer>'; }
    echo '</body></html>';
}
function role_name(string $r): string { return ['master'=>'Мастер','admin'=>'Администратор','developer'=>'Разработчик','tester'=>'Тестер'][$r] ?? $r; }
function page_title(string $title, string $subtitle): void { echo '<div class="page-heading"><div><h1>'.h($title).'</h1><p class="muted">'.h($subtitle).'</p></div></div>'; }
function render_page(string $page): void {
    switch ($page) {
        case 'home': page_home(); break;
        case 'suggest': page_home('suggestion'); break;
        case 'login': page_login(); break;
        case 'register': page_register(); break;
        case 'waiting': page_waiting(); break;
        case 'success': page_success(); break;
        case 'track': page_track(); break;
        case 'my': require_login(); page_my(); break;
        case 'dashboard': require_manager(); page_dashboard(); break;
        case 'reports': require_manager(); page_reports(); break;
        case 'ideas': require_manager(); page_reports('suggestion'); break;
        case 'tasks': require_manager(); page_tasks(); break;
        case 'task': require_manager(); page_task(); break;
        case 'report': require_manager(); page_report(); break;
        case 'users': require_admin(); page_users(); break;
        case 'taxonomy': require_admin(); page_taxonomy(); break;
        case 'settings': require_admin(); page_settings(); break;
        default: http_response_code(404); render_error('Страница не найдена.');
    }
}
function render_error(string $message): void {
    $base=base_path();
    ?><!doctype html><html lang="ru" data-theme="system" data-theme-preference="system" data-theme-cookie="0"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>html{background:#f7f8fb;color-scheme:light}html[data-theme="dark"]{background:#10141d;color-scheme:dark}@media(prefers-color-scheme:dark){html[data-theme="system"]{background:#10141d;color-scheme:dark}}</style><script src="<?= e($base) ?>/assets/theme-init.js?v=1.7.0"></script><link rel="stylesheet" href="<?= e($base) ?>/assets/style.css?v=1.7.0"><title>Ошибка · BugBoard</title></head><body><div class="error-page"><div class="card"><div class="emoji-big">⚠</div><h1>Не удалось открыть страницу</h1><p class="muted"><?= h($message) ?></p><a class="btn btn-primary" href="<?= e(url('home')) ?>">На главную</a></div></div></body></html><?php
}
function page_home(string $kind='bug'): void {
    $suggestion = $kind === 'suggestion';
    $types=type_options(); $priorities=priority_options();
    $defaultPriority = null;
    foreach ($priorities as $pr) { if ((int)($pr['weight'] ?? 0) === 50 || $pr['name'] === 'Средняя') { $defaultPriority = $pr['id']; break; } }
    layout_start($suggestion ? 'Предложить улучшение' : 'Сообщить об ошибке');
    ?><section class="public-hero"><div class="hero-info"><span class="eyebrow"><span class="live-dot"></span> ЦЕНТР ОБРАТНОЙ СВЯЗИ</span>
    <h1><?= $suggestion ? 'Есть идея?' : 'Нашли ошибку?' ?><br><span><?= $suggestion ? 'Предложите улучшение.' : 'Расскажите нам.' ?></span></h1><p><?= $suggestion ? 'Что можно улучшить в проекте? Опишите вашу задумку — команда изучит предложение.' : h(setting('intro','Подробный репорт помогает быстрее найти и исправить проблему.')) ?></p>
    <div class="steps-vertical"><div><span>01</span><div><strong><?= $suggestion ? 'Опишите идею':'Опишите проблему' ?></strong><small><?= $suggestion?'Что хочется улучшить и почему':'Что произошло и как это повторить' ?></small></div></div><div><span>02</span><div><strong>Добавьте материалы</strong><small>Скриншоты, видео или файлы</small></div></div><div><span>03</span><div><strong>Отслеживайте результат</strong><small><?= $suggestion?'Мы сообщим статус предложения':'Мы покажем текущий статус репорта' ?></small></div></div></div>
    <div class="hero-note"><span class="hero-note-icon">✦</span><div><strong><?= $suggestion?'Новые идеи важны':'Каждая деталь помогает' ?></strong><p><?= $suggestion?'Даже небольшое улучшение может сделать продукт удобнее для всех.':'Чем точнее описание, тем быстрее разработчик сможет решить проблему.' ?></p></div></div></div>
    <div class="card submit-card"><div class="card-title-row"><div><span class="eyebrow mini"><?= $suggestion ? 'НОВОЕ ПРЕДЛОЖЕНИЕ' : 'НОВЫЙ РЕПОРТ' ?></span><h2><?= $suggestion ? 'Предложение по улучшению' : 'Сообщение об ошибке' ?></h2></div><span class="form-step">01 / 01</span></div>
    <form method="post" action="<?= e(url('home')) ?>" enctype="multipart/form-data" class="form-stack" id="report-form"><?= csrf_input() ?><input type="hidden" name="action" value="create_report"><input type="hidden" name="kind" value="<?= $suggestion ? 'suggestion' : 'bug' ?>"><input type="hidden" name="tz_offset" id="tz-offset" value="0">
    <div class="honeypot" aria-hidden="true"><label>Сайт компании<input name="company_website" autocomplete="off" tabindex="-1"></label></div>
    <label><?= $suggestion ? 'Название идеи' : 'Короткое название бага' ?> <span class="required">*</span><input name="title" required minlength="5" maxlength="200" placeholder="<?= $suggestion ? 'Например, добавить поиск по тегам' : 'Например, кнопка не работает при нажатии' ?>"></label>
    <div class="form-row"><?php if ($suggestion): ?><input type="hidden" name="type_id" value="<?= (int)($types[0]['id'] ?? 0) ?>"><?php else: ?><label>Тип ошибки <span class="required">*</span><select name="type_id" required><?= form_select_options($types) ?></select></label><?php endif; ?><label><?= $suggestion ? 'Приоритет идеи' : 'Важность' ?> <span class="required">*</span><select name="priority_id" required><?= form_select_options($priorities,$defaultPriority) ?></select></label></div>
    <label><?= $suggestion ? 'Подробно опишите предложение' : 'Подробное описание' ?> <span class="required">*</span><textarea name="description" rows="5" required minlength="15" maxlength="30000" placeholder="<?= $suggestion ? 'Какую функцию хочется добавить? Кому она поможет?' : 'Что произошло, на каком устройстве, что вы делали перед ошибкой…' ?>"></textarea><span class="field-hint"><?= $suggestion ? 'Опишите пользу и предполагаемое поведение функции.' : 'Опишите проблему понятными словами — это главное.' ?></span></label>
    <?php if (!$suggestion): ?><details class="advanced-fields"><summary>＋ Шаги воспроизведения и ожидаемый результат</summary><div class="form-stack"><label>Как воспроизвести<textarea name="steps" rows="3" placeholder="1. Откройте страницу…&#10;2. Нажмите на кнопку…"></textarea></label><label>Ожидаемый результат<textarea name="expected_result" rows="2" placeholder="Что должно было произойти"></textarea></label><label>Фактический результат<textarea name="actual_result" rows="2" placeholder="Что произошло вместо этого"></textarea></label></div></details><?php endif; ?>
    <div class="separator-label"><?= $suggestion ? 'АВТОР ПРЕДЛОЖЕНИЯ' : 'ИНФОРМАЦИЯ ОБ ОШИБКЕ' ?></div>
    <div class="form-row"><label><?= $suggestion ? 'Автор предложения' : 'От кого репорт' ?> <span class="required">*</span><input name="reporter_name" required maxlength="120" value="<?= h(approved()?user()['display_name']:'') ?>" placeholder="Ваше имя или никнейм"></label><?php if (!$suggestion): ?><label>Когда произошёл баг <input id="occurred-at" type="datetime-local" name="occurred_at"><span class="field-hint">Можно выбрать дату в прошлом.</span></label><?php endif; ?></div>
    <label>Email для связи <span class="optional">необязательно</span><input type="email" name="reporter_email" maxlength="190" value="<?= h(approved()?user()['email']:'') ?>" placeholder="example@mail.ru"></label>
    <label>Скриншоты, видео, файлы <span class="optional">необязательно</span><span class="file-drop" id="file-drop"><span class="file-drop-icon">⇧</span><strong>Выберите или перетащите файлы</strong><small>PNG, JPG, WebP, GIF, MP4, WebM, MOV, PDF, TXT, LOG, ZIP<br>До 8 файлов · 100 МБ каждый · 300 МБ суммарно</small><input type="file" name="attachments[]" id="attachments" multiple accept="image/*,video/mp4,video/webm,video/quicktime,.pdf,.txt,.log,.md,.csv,.zip"></span></label>
    <div id="file-list" class="files-selected" aria-live="polite"></div>
    <button type="submit" class="btn btn-primary btn-wide btn-large"><?= $suggestion ? 'Отправить предложение' : 'Отправить репорт' ?> <span>↗</span></button>
    <p class="privacy-text">После отправки вы получите приватную ссылку для проверки статуса.</p>
    </form></div></section><?php layout_end();
}
function auth_card_start(string $title,string $subtitle): void { echo '<div class="auth-shell"><div class="card auth-card"><div class="auth-mark">B</div><h1>'.h($title).'</h1><p class="muted">'.h($subtitle).'</p>'; }
function page_login(): void {
    if (approved()) { redirect(can_manage()?'dashboard':'my'); }
    layout_start('Вход'); auth_card_start('С возвращением','Войдите в свой аккаунт для работы с репортами.'); ?>
    <form action="<?= e(url('home')) ?>" method="post" class="form-stack"><?= csrf_input() ?><input type="hidden" name="action" value="login">
    <label>Логин или email<input name="login" required autocomplete="username" placeholder="Ваш логин"></label>
    <label>Пароль<input name="password" type="password" required autocomplete="current-password" placeholder="••••••••••"></label>
    <label class="checkbox-label remember-choice"><input type="checkbox" name="remember_me" value="1" checked> Оставаться в системе 30 дней</label><button class="btn btn-primary btn-wide" type="submit">Войти <span>→</span></button></form>
    <p class="auth-switch">Нет аккаунта? <a href="<?= e(url('register')) ?>">Зарегистрироваться</a></p></div></div><?php layout_end();
}
function page_register(): void {
    if (approved()) { redirect('home'); }
    layout_start('Регистрация'); auth_card_start('Создайте аккаунт','После регистрации администратор проверит и одобрит заявку.'); ?>
    <form action="<?= e(url('home')) ?>" method="post" class="form-stack"><?= csrf_input() ?><input type="hidden" name="action" value="register">
    <label>Ваше имя<input name="display_name" required maxlength="120" placeholder="Как к вам обращаться"></label>
    <label>Логин<input name="username" pattern="[A-Za-z0-9_]{3,45}" minlength="3" required placeholder="Латиница, цифры, _"></label>
    <label>Email<input name="email" type="email" required autocomplete="email" placeholder="you@example.com"></label>
    <label>Пароль<input name="password" type="password" minlength="10" required autocomplete="new-password" placeholder="Минимум 10 символов"></label><button class="btn btn-primary btn-wide" type="submit">Отправить заявку <span>→</span></button></form>
    <p class="auth-switch">Уже есть аккаунт? <a href="<?= e(url('login')) ?>">Войти</a></p></div></div><?php layout_end();
}
function page_waiting(): void {
    require_login(); layout_start('Статус аккаунта');
    ?><div class="simple-message card"><div class="emoji-big"><?= user()['status']==='blocked'?'⊘':'◷' ?></div><h1><?= user()['status']==='blocked'?'Доступ ограничен':'Аккаунт ожидает проверки' ?></h1><p class="muted"><?= user()['status']==='blocked'?'Администратор ограничил доступ к аккаунту.':'Ваша заявка зарегистрирована. Администратор должен одобрить её и назначить нужную роль.' ?></p><a href="<?= e(url('home')) ?>" class="btn btn-outline">На главную</a></div><?php layout_end();
}
function page_success(): void {
    $data=$_SESSION['last_created']??null;
    if (!$data) { redirect('home'); }
    unset($_SESSION['last_created']);
    $link=url('track',['id'=>$data['id'],'key'=>$data['token']]);
    layout_start(($data['kind']??'bug')==='suggestion'?'Предложение отправлено':'Репорт отправлен'); ?>
    <div class="simple-message card"><div class="success-mark">✓</div><span class="eyebrow">ОБРАЩЕНИЕ ПРИНЯТО</span><h1><?= ($data['kind']??'bug')==='suggestion'?'Спасибо! Предложение записано.':'Спасибо! Ошибка записана.' ?></h1><p class="muted">Ваша карточка <?= h(report_ref($data['id'])) ?> получила статус <?= status_pill('new') ?>. Сохраните приватную ссылку, чтобы вернуться к нему позже.</p>
    <div class="copy-group"><input type="text" readonly id="tracking-link" value="<?= e($link) ?>"><button type="button" class="btn btn-outline" data-copy="tracking-link">Копировать</button></div><div class="button-line"><a href="<?= e($link) ?>" class="btn btn-primary">Проверить статус</a><a href="<?= e(url(($data['kind']??'bug')==='suggestion'?'suggest':'home')) ?>" class="btn btn-outline"><?= ($data['kind']??'bug')==='suggestion'?'Ещё одно предложение':'Ещё один репорт' ?></a></div></div><?php layout_end();
}
function page_track(): void {
    $id=(int)($_GET['id']??0); $token=(string)($_GET['key']??''); $report=null;
    if ($id>0 && preg_match('/^[0-9a-f]{48}$/',$token)) {
        $q=database()->prepare('SELECT id,title,kind,status,created_at,occurred_at,updated_at,tracking_token_hash FROM reports WHERE id=?'); $q->execute([$id]); $r=$q->fetch();
        if ($r && hash_equals($r['tracking_token_hash'],hash('sha256',$token))) { $report=$r; }
    }
    layout_start('Отследить репорт'); ?>
    <div class="track-layout"><div class="track-intro"><span class="eyebrow">ПРОЗРАЧНАЯ РАБОТА</span><h1>Проверьте статус обращения</h1><p class="muted">Для проверки нужна приватная ссылка, которую вы получили после отправки. Она содержит номер репорта и секретный ключ.</p></div>
    <?php if ($report): ?><div class="card track-card"><div class="card-title-row"><span class="report-code"><?= h(report_ref($report['id'])) ?></span><?= status_pill($report['status']) ?></div><h2><?= h($report['title']) ?></h2><div class="info-grid"><div><small>Отправлен</small><strong><?= fmt_date($report['created_at']) ?></strong></div><div><small>Произошёл</small><strong><?= fmt_date($report['occurred_at']) ?></strong></div><div><small>Обновлён</small><strong><?= fmt_date($report['updated_at']) ?></strong></div></div><a class="btn btn-outline" href="<?= e(url('home')) ?>">Сообщить о другой ошибке</a></div>
    <?php else: ?><div class="card track-card"><h2>Вставьте ссылку для отслеживания</h2><p class="muted">Откройте её целиком в адресной строке браузера. По одному номеру репорта доступ не предоставляется.</p><form id="track-form" class="form-stack"><label>Приватная ссылка<input type="url" id="track-url" placeholder="https://site.ru/track?id=..." required></label><button type="submit" class="btn btn-primary btn-wide">Посмотреть статус →</button></form><?php if ($id): ?><div class="alert alert-error">Ссылка недействительна или репорт не найден.</div><?php endif; ?></div><?php endif; ?></div><?php layout_end();
}
function page_my(): void {
    if (!approved()) { redirect('waiting'); }
    if (can_manage()) { redirect('dashboard'); }
    layout_start('Мои репорты');
    $q=database()->prepare('SELECT r.*, t.name type_name FROM reports r JOIN report_types t ON t.id=r.type_id WHERE reporter_user_id=? ORDER BY created_at DESC LIMIT 100'); $q->execute([user()['id']]); $rows=$q->fetchAll();
    ?><div class="my-page"><?php page_title('Мои обращения','Баги и предложения, отправленные из вашего аккаунта.'); ?><div class="button-line"><a class="btn btn-primary" href="<?= e(url('home')) ?>">＋ Сообщить об ошибке</a><a class="btn btn-outline" href="<?= e(url('suggest')) ?>">✦ Предложить идею</a></div><div class="card list-card"><div class="table-wrap"><table><thead><tr><th>Обращение</th><th>Категория</th><th>Статус</th><th>Отправлен</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><span class="report-code"><?= h(report_ref($r['id'])) ?></span><div class="table-title"><?= h($r['title']) ?><?= ($r['kind']??'bug')==='suggestion'?' <span class="kind-pill">Идея</span>':'' ?></div></td><td><?= ($r['kind']??'bug')==='suggestion'?'Предложение':h($r['type_name']) ?></td><td><?= status_pill($r['status']) ?></td><td><?= fmt_date($r['created_at']) ?></td></tr><?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="4" class="empty-table">Пока репортов нет</td></tr><?php endif; ?></tbody></table></div></div></div><?php layout_end();
}
function page_dashboard(): void {
    layout_start('Обзор','dashboard',true);
    $db=database(); $stats=array_fill_keys(array_keys(status_options()),0);
    foreach ($db->query("SELECT status, COUNT(*) total FROM reports WHERE kind='bug' AND archived_at IS NULL GROUP BY status") as $r) { $stats[$r['status']] = (int)$r['total']; }
    $total=array_sum($stats);
    $archived=(int)$db->query("SELECT COUNT(*) FROM reports WHERE kind='bug' AND archived_at IS NOT NULL")->fetchColumn();
    $ideas=(int)$db->query("SELECT COUNT(*) FROM reports WHERE kind='suggestion' AND archived_at IS NULL")->fetchColumn();
    $tasksOpen=(int)$db->query("SELECT COUNT(*) FROM tasks WHERE status<>'done'")->fetchColumn();
    $pending=is_admin()?(int)$db->query("SELECT COUNT(*) FROM users WHERE status='pending'")->fetchColumn():0;
    $recent=$db->query("SELECT r.id,r.title,r.created_at,r.status,r.reporter_name,t.name type_name,pr.name priority_name,pr.color FROM reports r JOIN report_types t ON t.id=r.type_id JOIN priorities pr ON pr.id=r.priority_id WHERE r.kind='bug' AND r.archived_at IS NULL ORDER BY r.created_at DESC LIMIT 8")->fetchAll();
    ?><div class="page-heading"><div><span class="eyebrow mini">ОБЗОР ПРОЕКТА</span><h1>Все ошибки под контролем</h1><p class="muted">Краткая сводка по репортам и текущей работе команды.</p></div><a class="btn btn-primary" href="<?= e(url('reports')) ?>">Смотреть все репорты <span>↗</span></a></div>
    <div class="feature-shortcuts"><a class="feature-shortcut" href="<?= e(url('ideas')) ?>"><span>✧</span><strong><?= $ideas ?> предложений</strong><small>Идеи для развития проекта →</small></a><a class="feature-shortcut" href="<?= e(url('tasks')) ?>"><span>▦</span><strong><?= $tasksOpen ?> задач в работе</strong><small>Открыть канбан-доску →</small></a><a class="feature-shortcut" href="<?= e(url('reports',['view'=>'archive'])) ?>"><span>▤</span><strong><?= $archived ?> в архиве</strong><small>Готовые и отклонённые баги →</small></a></div>
    <div class="stats-grid"><a class="stat-card stat-main" href="<?= e(url('reports')) ?>"><div class="stat-label">Багов вне архива <span>↗</span></div><strong><?= $total ?></strong><small>Текущие обращения</small></a>
    <?php foreach (['new','in_progress','verify','done'] as $s): ?><a class="stat-card" href="<?= e(url('reports',['status'=>$s])) ?>"><div class="stat-label"><?= h(status_name($s)) ?> <span><?= status_pill($s) ?></span></div><strong><?= (int)$stats[$s] ?></strong><small><?= $total>0?round($stats[$s]*100/$total):0 ?>% от всех</small></a><?php endforeach; ?></div>
    <div class="dash-columns"><section class="card"><div class="card-title-row"><div><h2>Последние репорты</h2><p class="muted">Новые обращения от тестеров</p></div><a class="subtle-link" href="<?= e(url('reports')) ?>">Все репорты →</a></div>
    <div class="recent-list"><?php foreach ($recent as $r): ?><a href="<?= e(url('report',['id'=>$r['id']])) ?>" class="recent-item"><span class="recent-icon">⌁</span><span class="recent-body"><strong><?= h($r['title']) ?></strong><small><?= h(report_ref($r['id'])) ?> · <?= h($r['reporter_name']) ?> · <?= fmt_date($r['created_at']) ?></small></span><?= status_pill($r['status']) ?></a><?php endforeach; ?><?php if (!$recent): ?><div class="empty-state">Здесь появятся новые репорты. <a href="<?= e(url('home')) ?>">Создать первый →</a></div><?php endif; ?></div></section>
    <div class="right-stack"><section class="card quick-card"><h2>Быстрые действия</h2><a href="<?= e(url('reports',['status'=>'new'])) ?>"><span>☷</span> Разобрать новые репорты <b>→</b></a><a href="<?= e(url('reports',['status'=>'verify'])) ?>"><span>✓</span> Ожидают проверки <b>→</b></a><a href="<?= e(url('reports',['assignee'=>'mine'])) ?>"><span>◎</span> Назначенные мне баги <b>→</b></a><?php if (is_admin()): ?><a href="<?= e(url('users')) ?>"><span>♙</span> Заявки на доступ <?php if ($pending): ?><em><?= $pending ?></em><?php endif; ?><b>→</b></a><?php endif; ?></section>
    <section class="card summary-card"><div class="eyebrow mini">СОСТОЯНИЕ ПРОЕКТА</div><h2><?= $total ? round(100*$stats['done']/$total).'%' : '0%' ?> завершено</h2><div class="progress-track"><span style="width:<?= $total?round(100*$stats['done']/$total):0 ?>%"></span></div><p class="muted">Из <?= $total ?> зарегистрированных ошибок <?= $stats['done'] ?> отмечены как готовые.</p><div class="summary-bottom">Отклонено <strong><?= $stats['rejected'] ?></strong></div></section></div></div>
    <?php layout_end(true);
}
function page_reports(string $kind='bug'): void {
    $isIdea = $kind==='suggestion';
    $isArchive = ($_GET['view'] ?? '') === 'archive';
    $db=database(); $where=['r.kind=?', $isArchive ? 'r.archived_at IS NOT NULL' : 'r.archived_at IS NULL']; $params=[$kind];
    $status=(string)($_GET['status']??''); $type=(int)($_GET['type']??0); $priority=(int)($_GET['priority']??0);
    $q=trim((string)($_GET['q']??'')); if (mb_len($q)>100) { $q=substr($q,0,100); }
    if (isset(status_options()[$status])) { $where[]='r.status=?'; $params[]=$status; }
    if ($type>0) { $where[]='r.type_id=?'; $params[]=$type; }
    if ($priority>0) { $where[]='r.priority_id=?'; $params[]=$priority; }
    $assignee=(string)($_GET['assignee']??'');
    if ($assignee==='mine') { $where[]='r.assigned_to=?'; $params[]=(int)user()['id']; }
    elseif ($assignee==='none') { $where[]='r.assigned_to IS NULL'; }
    elseif (ctype_digit($assignee) && (int)$assignee>0) { $where[]='r.assigned_to=?'; $params[]=(int)$assignee; }
    if ($q!=='') { $where[]='(r.title LIKE ? OR r.description LIKE ? OR r.reporter_name LIKE ? OR r.id LIKE ?)'; array_push($params,'%'.$q.'%','%'.$q.'%','%'.$q.'%','%'.$q.'%'); }
    $filter=$where?' WHERE '.implode(' AND ',$where):'';
    $sort=(string)($_GET['sort']??($isArchive?'archived':'newest'));
    $order=['newest'=>'r.created_at DESC','oldest'=>'r.created_at ASC','important'=>'pr.weight DESC, r.created_at DESC','updated'=>'r.updated_at DESC','occurred'=>'r.occurred_at DESC','archived'=>'r.archived_at DESC, r.id DESC'][$sort]??'r.created_at DESC';
    $counter=$db->prepare('SELECT COUNT(*) FROM reports r JOIN priorities pr ON pr.id=r.priority_id'.$filter); $counter->execute($params); $total=(int)$counter->fetchColumn();
    $page=max(1,(int)($_GET['page']??1)); $pages=max(1,(int)ceil($total/20)); $page=min($page,$pages); $offset=($page-1)*20;
    $sql='SELECT r.id,r.title,r.status,r.reporter_name,r.created_at,r.occurred_at,r.updated_at,t.name type_name,pr.name priority_name,pr.color,u.display_name assignee_name FROM reports r JOIN report_types t ON t.id=r.type_id JOIN priorities pr ON pr.id=r.priority_id LEFT JOIN users u ON u.id=r.assigned_to'.$filter.' ORDER BY '.$order.' LIMIT 20 OFFSET '.$offset;
    $query=$db->prepare($sql); $query->execute($params); $rows=$query->fetchAll();
    layout_start($isIdea?'Предложения':'Все репорты',$isIdea?'ideas':'reports',true);
    ?><div class="page-heading"><div><h1><?= $isArchive?'Архив ':'' ?><?= $isIdea?'предложений':'багов' ?> <span class="count-heading"><?= $total ?></span></h1><p class="muted"><?= $isArchive?'Здесь сохраняются завершённые и отклонённые обращения. Их можно восстановить.':($isIdea?'Предложения тестеров и идеи для улучшения проекта.':'Находите, сортируйте и обновляйте баги в одном месте.') ?></p></div><a class="btn btn-primary" href="<?= e(url($isIdea?'suggest':'home')) ?>">＋ <?= $isIdea?'Предложить идею':'Новый репорт' ?></a></div>
    <nav class="archive-switch" aria-label="Раздел обращений"><a href="<?= e(url($isIdea?'ideas':'reports')) ?>" class="<?= !$isArchive?'selected':'' ?>">Текущие</a><a href="<?= e(url($isIdea?'ideas':'reports',['view'=>'archive'])) ?>" class="<?= $isArchive?'selected':'' ?>">▤ Архив</a><a href="<?= e(url($isIdea?'reports':'ideas',['view'=>'archive'])) ?>"><?= $isIdea?'Архив багов':'Архив предложений' ?> →</a></nav>
    <div class="status-tabs"><a href="<?= e(url($isIdea?'ideas':'reports',$isArchive?['view'=>'archive']:[])) ?>" class="<?= $status===''?'selected':'' ?>">Все</a><?php foreach(status_options() as $key=>$text): ?><a href="<?= e(url($isIdea?'ideas':'reports',array_merge($isArchive?['view'=>'archive']:[],['status'=>$key]))) ?>" class="<?= $status===$key?'selected':'' ?>"><?= h($text) ?></a><?php endforeach; ?></div>
    <div class="card list-card"><form method="get" action="<?= e(url($isIdea?'ideas':'reports')) ?>" class="filter-bar"><?php if ($isArchive): ?><input type="hidden" name="view" value="archive"><?php endif; ?><label class="search-box"><span>⌕</span><input name="q" value="<?= h($q) ?>" placeholder="Поиск по репортам..."></label>
    <select name="status" aria-label="Статус"><option value="">Все статусы</option><?php foreach (status_options() as $s=>$label): ?><option value="<?= e($s) ?>" <?= $status===$s?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select>
    <?php if (!$isIdea): ?><select name="type" aria-label="Тип"><option value="">Все типы</option><?= form_select_options(type_options(false),$type) ?></select><?php endif; ?>
    <select name="priority" aria-label="Важность"><option value="">Любая важность</option><?= form_select_options(priority_options(false),$priority) ?></select>
    <select name="assignee" aria-label="Исполнитель"><option value="">Все исполнители</option><option value="mine" <?= $assignee==='mine'?'selected':'' ?>>Мои задачи</option><option value="none" <?= $assignee==='none'?'selected':'' ?>>Не назначен</option><?php foreach (database()->query("SELECT id, display_name name FROM users WHERE status='approved' AND role IN ('master','admin','developer') ORDER BY display_name") as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $assignee===(string)$u['id']?'selected':'' ?>><?= h($u['name']) ?></option><?php endforeach; ?></select>
    <select name="sort" aria-label="Сортировка"><?php if ($isArchive): ?><option value="archived" <?= $sort==='archived'?'selected':'' ?>>Недавно в архиве</option><?php endif; ?><option value="newest" <?= $sort==='newest'?'selected':'' ?>>Сначала новые</option><option value="oldest" <?= $sort==='oldest'?'selected':'' ?>>Сначала старые</option><option value="important" <?= $sort==='important'?'selected':'' ?>>По важности</option><option value="updated" <?= $sort==='updated'?'selected':'' ?>>По обновлению</option><option value="occurred" <?= $sort==='occurred'?'selected':'' ?>>По дате бага</option></select>
    <button type="submit" class="btn btn-outline">Найти</button></form>
    <form method="post" action="<?= e(url('home')) ?>"><?= csrf_input() ?><input type="hidden" name="kind" value="<?= e($kind) ?>"><input type="hidden" name="view" value="<?= $isArchive?'archive':'active' ?>"><div class="table-wrap"><table><thead><tr><th class="checkbox-cell"><input type="checkbox" data-check-all aria-label="Выбрать все"></th><th>Репорт</th><th><?= $isIdea?'Категория':'Тип' ?></th><th>Важность</th><th>Статус</th><th>Автор</th><th>Дата отправки</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td class="checkbox-cell"><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" class="row-check"></td><td class="report-cell"><span class="report-code"><?= h(report_ref($r['id'])) ?></span><a href="<?= e(url('report',['id'=>$r['id']])) ?>" class="table-title"><?= h($r['title']) ?></a></td><td><?= $isIdea?'Предложение':h($r['type_name']) ?></td><td><?= severity_pill($r['priority_name'],$r['color']) ?></td><td><?= status_pill($r['status']) ?></td><td><?= h($r['reporter_name']) ?></td><td><?= fmt_date($r['created_at']) ?></td><td><a href="<?= e(url('report',['id'=>$r['id']])) ?>" class="row-arrow">↗</a></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="empty-table"><?= $isArchive?'Архив пока пуст или не совпадают фильтры.':'Ничего не найдено. Попробуйте другие фильтры.' ?></td></tr><?php endif; ?></tbody></table></div><div class="table-bottom"><div class="bulk-actions"><span id="selected-count">Выбрано: 0</span><select name="status" aria-label="Новый статус"><option value="">Изменить статус...</option><?php foreach (status_options() as $s=>$label): ?><option value="<?= e($s) ?>"><?= h($label) ?></option><?php endforeach; ?></select><button type="submit" name="action" value="bulk_status" class="btn btn-small btn-outline">Применить статус</button><?php if ($isArchive): ?><button type="submit" name="action" value="archive_reports" class="btn btn-small btn-outline">↶ Восстановить</button><?php else: ?><button type="submit" name="action" value="archive_reports" class="btn btn-small btn-outline">▤ В архив</button><?php endif; ?><input type="hidden" name="operation" value="<?= $isArchive?'restore':'archive' ?>"></div><span class="muted">Показано <?= count($rows) ?> из <?= $total ?></span></div></form></div>
    <?php if ($pages>1): ?><nav class="pagination" aria-label="Страницы"><?php for ($i=1;$i<=$pages;$i++): ?><a href="<?= e(url($isIdea?'ideas':'reports',array_merge($_GET,['page'=>$i]))) ?>" class="<?= $i===$page?'current':'' ?>"><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>
    <?php layout_end(true);
}
function page_report(): void {
    $id=(int)($_GET['id']??0);
    $q=database()->prepare('SELECT r.*,t.name type_name,pr.name priority_name,pr.color,u.display_name assignee_name FROM reports r JOIN report_types t ON t.id=r.type_id JOIN priorities pr ON pr.id=r.priority_id LEFT JOIN users u ON u.id=r.assigned_to WHERE r.id=?');
    $q->execute([$id]); $r=$q->fetch();
    if (!$r) { http_response_code(404); render_error('Репорт не найден.'); return; }
    $q=database()->prepare('SELECT * FROM attachments WHERE report_id=? ORDER BY id'); $q->execute([$id]); $files=$q->fetchAll();
    $q=database()->prepare('SELECT c.*,u.display_name author_name FROM comments c JOIN users u ON u.id=c.author_id WHERE report_id=? ORDER BY c.created_at DESC,c.id DESC'); $q->execute([$id]); $comments=$q->fetchAll();
    $q=database()->prepare('SELECT a.*,u.display_name actor_name FROM audit_log a LEFT JOIN users u ON u.id=a.actor_id WHERE report_id=? ORDER BY a.id DESC LIMIT 30'); $q->execute([$id]); $history=$q->fetchAll();
    $assignees=database()->query("SELECT id,display_name name FROM users WHERE status='approved' AND role IN ('master','admin','developer') ORDER BY display_name")->fetchAll();
    layout_start(report_ref($id),'reports',true); ?>
    <div class="report-top"><a class="back-link" href="<?= e(url(($r['kind']??'bug')==='suggestion'?'ideas':'reports',$r['archived_at']!==null?['view'=>'archive']:[])) ?>">← Назад к обращениям</a><div class="report-top-line"><span class="report-code"><?= h(report_ref($id)) ?></span><?= status_pill($r['status']) ?><?php if ($r['archived_at']!==null): ?><span class="archive-pill">▤ В архиве</span><?php endif; ?></div><h1><?= h($r['title']) ?></h1><div class="detail-action-row"><span class="kind-pill"><?= ($r['kind']??'bug')==='suggestion'?'✦ Предложение':'⌁ Ошибка' ?></span><form method="post" action="<?= e(url('home')) ?>"><?= csrf_input() ?><input type="hidden" name="action" value="task_from_report"><input type="hidden" name="report_id" value="<?= $id ?>"><button type="submit" class="btn btn-outline btn-small">▦ Создать задачу из карточки</button></form></div><p class="muted">Создал(а) <strong><?= h($r['reporter_name']) ?></strong> · <?= fmt_date($r['created_at']) ?></p></div>
    <div class="detail-layout"><div class="detail-main">
    <section class="card detail-card"><div class="card-title-row"><h2><?= ($r['kind']??'bug')==='suggestion'?'Описание предложения':'Описание ошибки' ?></h2><span class="detail-header-icon">⌘</span></div><div class="prose"><?= nl2br(h($r['description'])) ?></div>
    <?php foreach (['steps'=>'Шаги воспроизведения','expected_result'=>'Ожидаемый результат','actual_result'=>'Фактический результат'] as $key=>$label): if ($r[$key]): ?><div class="detail-section"><h3><?= h($label) ?></h3><div class="prose"><?= nl2br(h($r[$key])) ?></div></div><?php endif; endforeach; ?></section>
    <section class="card detail-card"><div class="card-title-row"><h2>Прикреплённые файлы <span class="count-heading"><?= count($files) ?></span></h2><span class="muted">Нажмите на фото или видео, чтобы открыть</span></div>
    <?php if ($files): ?><div class="attachment-grid media-gallery"><?php foreach ($files as $file):
      $media=str_starts_with($file['mime'],'image/') || str_starts_with($file['mime'],'video/');
      $src=url('file',['id'=>$file['id'],'inline'=>1]); $download=url('file',['id'=>$file['id']]); ?>
      <div class="attachment-item">
      <?php if ($media): ?><button type="button" class="media-open" data-media-src="<?= e($src) ?>" data-media-name="<?= h($file['original_name']) ?>" data-media-mime="<?= e($file['mime']) ?>" data-media-download="<?= e($download) ?>" aria-label="Открыть <?= h($file['original_name']) ?>">
        <?php if (str_starts_with($file['mime'],'image/')): ?><img loading="lazy" class="attachment-preview" src="<?= e($src) ?>" alt="<?= h($file['original_name']) ?>">
        <?php else: ?><span class="video-thumb"><video preload="metadata" muted playsinline src="<?= e($src) ?>#t=0.1"></video><span class="video-play">▶</span></span><?php endif; ?>
      </button><?php else: ?><div class="attachment-placeholder">▤</div><?php endif; ?>
      <div class="attachment-meta"><strong title="<?= h($file['original_name']) ?>"><?= h($file['original_name']) ?></strong><small><?= h(number_format((int)$file['size_bytes']/1048576,2,',',' ')) ?> МБ</small></div>
      <a class="attachment-download" href="<?= e($download) ?>" title="Скачать файл" aria-label="Скачать <?= h($file['original_name']) ?>">↓</a></div>
    <?php endforeach; ?></div>
    <dialog class="media-dialog" id="media-dialog" aria-label="Просмотр вложений">
       <div class="media-dialog-head"><div><strong id="media-name"></strong><small id="media-count"></small></div><div class="media-dialog-tools"><a id="media-download" class="btn btn-small btn-outline" href="#" download>↓ Скачать</a><button type="button" class="icon-button" id="media-close" aria-label="Закрыть">✕</button></div></div>
       <div class="media-stage"><button type="button" class="media-nav prev" id="media-prev" aria-label="Предыдущее вложение">‹</button><div id="media-content" class="media-content"></div><button type="button" class="media-nav next" id="media-next" aria-label="Следующее вложение">›</button></div>
       <p class="media-hint">← → следующее вложение · Esc закрыть · видео с перемоткой и громкостью</p>
    </dialog>
    <?php else: ?><p class="muted">Вложения не добавлены.</p><?php endif; ?></section>
    <section class="card detail-card"><h2>Комментарии команды</h2><p class="muted">Внутреннее обсуждение, которое видят только сотрудники с доступом.</p>
    <form class="form-stack comment-form" method="post" action="<?= e(url('home')) ?>"><?= csrf_input() ?><input type="hidden" name="action" value="comment"><input type="hidden" name="id" value="<?= $id ?>"><textarea name="body" rows="3" maxlength="7000" required placeholder="Добавьте заметку для команды..."></textarea><button class="btn btn-primary" type="submit">Добавить комментарий</button></form>
    <div class="comments-list"><?php foreach ($comments as $comment): ?><div class="comment"><span class="avatar small-avatar"><?= h(strtoupper(substr($comment['author_name'],0,1))) ?></span><div><div class="comment-head"><strong><?= h($comment['author_name']) ?></strong><small><?= fmt_date($comment['created_at']) ?></small></div><p><?= nl2br(h($comment['body'])) ?></p></div></div><?php endforeach; ?><?php if (!$comments): ?><div class="empty-state small-empty">Пока нет комментариев.</div><?php endif; ?></div></section>
    <section class="card detail-card"><h2>История изменений</h2><div class="history-list"><?php foreach ($history as $event): ?><div class="history-event"><span>●</span><div><strong><?= h($event['event']) ?></strong><small><?= h($event['actor_name'] ?: 'Система') ?> · <?= fmt_date($event['created_at']) ?></small><?php if ($event['detail']): ?><p><?= nl2br(h($event['detail'])) ?></p><?php endif; ?></div></div><?php endforeach; ?><?php if (!$history): ?><p class="muted">Изменений пока нет.</p><?php endif; ?></div></section>
    </div><aside class="detail-side">
    <section class="card detail-card report-meta"><h2>Управление репортом</h2><form method="post" action="<?= e(url('home')) ?>" class="form-stack"><?= csrf_input() ?><input type="hidden" name="action" value="update_report"><input type="hidden" name="id" value="<?= $id ?>">
    <label>Статус<select name="status"><?php foreach (status_options() as $key=>$label): ?><option value="<?= e($key) ?>" <?= $key===$r['status']?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
    <?php if (($r['kind']??'bug')==='suggestion'): ?><input type="hidden" name="type_id" value="<?= (int)$r['type_id'] ?>"><?php else: ?><label>Тип ошибки<select name="type_id"><?= form_select_options(type_options(false),$r['type_id']) ?></select></label><?php endif; ?>
    <label>Важность<select name="priority_id"><?= form_select_options(priority_options(false),$r['priority_id']) ?></select></label>
    <label>Исполнитель<select name="assigned_to"><option value="0">Не назначен</option><?= form_select_options($assignees,$r['assigned_to']) ?></select></label>
    <label>Внутренняя заметка<textarea name="internal_note" rows="4" maxlength="16000" placeholder="Краткий итог или задача для разработчика"><?= h($r['internal_note']) ?></textarea></label>
    <button class="btn btn-primary btn-wide" type="submit">Сохранить изменения</button></form></section>
    <section class="card detail-card report-meta"><h2>Архив и удаление</h2>
    <?php if ($r['archived_at'] !== null): ?><p class="muted">Убрано из рабочих списков <?= fmt_date($r['archived_at']) ?>. Карточка и вложения сохранены.</p><form method="post" action="<?= e(url('home')) ?>" class="archive-action"><?= csrf_input() ?><input type="hidden" name="action" value="archive_reports"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="operation" value="restore"><button class="btn btn-outline btn-wide" type="submit">↶ Вернуть из архива</button></form>
    <?php if (is_admin()): ?><form method="post" action="<?= e(url('home')) ?>" class="archive-action"><?= csrf_input() ?><input type="hidden" name="action" value="delete_report"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-danger btn-wide" type="submit" name="confirm_delete" value="1" data-confirm-report-delete="<?= h($r['title']) ?>">Удалить навсегда</button></form><p class="muted danger-note">Удаление необратимо: исчезнут комментарии, история и прикреплённые файлы. Связанные задачи сохранятся.</p><?php endif; ?>
    <?php elseif (in_array($r['status'], ['done','rejected'], true)): ?><p class="muted">Готовый или отклонённый репорт можно убрать из рабочих списков без удаления данных.</p><form method="post" action="<?= e(url('home')) ?>" class="archive-action"><?= csrf_input() ?><input type="hidden" name="action" value="archive_reports"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="operation" value="archive"><button class="btn btn-outline btn-wide" type="submit">▤ Переместить в архив</button></form>
    <?php else: ?><p class="muted">Сначала смените статус на «ГОТОВО» или «ОТКЛОНЕНО», затем сможете архивировать карточку.</p><?php endif; ?></section>
    <section class="card detail-card report-meta"><h2>Детали</h2><div class="meta-line"><span>Автор</span><strong><?= h($r['reporter_name']) ?></strong></div><?php if ($r['reporter_email']): ?><div class="meta-line"><span>Email</span><a href="mailto:<?= e($r['reporter_email']) ?>"><?= h($r['reporter_email']) ?></a></div><?php endif; ?><div class="meta-line"><span>Обнаружен</span><strong><?= fmt_date($r['occurred_at']) ?></strong></div><div class="meta-line"><span>Отправлен</span><strong><?= fmt_date($r['created_at']) ?></strong></div><div class="meta-line"><span>Обновлён</span><strong><?= fmt_date($r['updated_at']) ?></strong></div><div class="meta-line"><span>Исполнитель</span><strong><?= h($r['assignee_name']?:'Не назначен') ?></strong></div></section></aside></div>
    <?php layout_end(true);
}
function page_users(): void {
    $db=database();
    $q=trim((string)($_GET['q'] ?? ''));
    if (mb_len($q)>100) { $q=mb_substr($q,0,100); }
    $status=(string)($_GET['status'] ?? '');
    $role=(string)($_GET['role'] ?? '');
    $where=[]; $params=[];
    if ($q!=='') {
        // Escape LIKE wildcards so a typed % or _ is searched literally.
        $pattern='%'.str_replace(['!','%','_'], ['!!','!%','!_'], $q).'%';
        $where[]="(username LIKE ? ESCAPE '!' OR display_name LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
        array_push($params,$pattern,$pattern,$pattern);
    }
    if (in_array($status,['pending','approved','blocked'],true)) { $where[]='status=?'; $params[]=$status; }
    else { $status=''; }
    if (in_array($role,['master','admin','developer','tester'],true)) { $where[]='role=?'; $params[]=$role; }
    else { $role=''; }
    $filter=$where?' WHERE '.implode(' AND ',$where):'';
    $count=$db->prepare('SELECT COUNT(*) FROM users'.$filter); $count->execute($params);
    $total=(int)$count->fetchColumn();
    $pending=(int)$db->query("SELECT COUNT(*) FROM users WHERE status='pending'")->fetchColumn();
    $page=max(1,(int)($_GET['page']??1)); $pages=max(1,(int)ceil($total/25)); $page=min($page,$pages);
    $query=$db->prepare('SELECT id,username,display_name,email,role,status,created_at FROM users'.$filter." ORDER BY CASE status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 WHEN 'blocked' THEN 2 ELSE 3 END, created_at DESC, id DESC LIMIT 25 OFFSET ".(($page-1)*25));
    $query->execute($params); $rows=$query->fetchAll();
    layout_start('Пользователи','users',true);
    page_title('Пользователи', 'Одобряйте заявки и назначайте роли. Новые аккаунты не получают доступ автоматически.'); ?>
    <div class="card list-card"><div class="section-padding"><h2>Управление доступом <?php if ($pending): ?><span class="pending-counter"><?= $pending ?> на проверке</span><?php endif; ?></h2><p class="muted">Мастер назначает администраторов. Администраторы могут одобрять тестеров и разработчиков.</p>
    <form method="get" action="<?= e(url('users')) ?>" class="user-search-bar"><label class="search-box"><span>⌕</span><input type="search" name="q" value="<?= h($q) ?>" placeholder="Имя, логин или email..." aria-label="Поиск пользователей"></label><select name="status" aria-label="Фильтр статуса"><option value="">Все статусы</option><?php foreach (['pending'=>'На проверке','approved'=>'Подтверждены','blocked'=>'Заблокированы'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= $status===$key?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select><select name="role" aria-label="Фильтр роли"><option value="">Все роли</option><?php foreach (['tester'=>'Тестеры','developer'=>'Разработчики','admin'=>'Администраторы','master'=>'Мастер'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= $role===$key?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select><button type="submit" class="btn btn-primary">Найти</button><a class="btn btn-outline" href="<?= e(url('users')) ?>">Сбросить</a></form><p class="muted search-result-count">Найдено пользователей: <?= $total ?></p></div><div class="table-wrap"><table><thead><tr><th>Пользователь</th><th>Зарегистрирован</th><th>Статус и роль</th><th>Действие</th></tr></thead><tbody>
    <?php foreach ($rows as $u): ?><tr><td><div class="user-cell"><span class="avatar small-avatar"><?= h(strtoupper(substr($u['display_name'],0,1))) ?></span><div><strong><?= h($u['display_name']) ?></strong><small>@<?= h($u['username']) ?> · <?= h($u['email']) ?></small></div></div></td><td><?= fmt_date($u['created_at']) ?></td><td><span class="user-state state-<?= h($u['status']) ?>"><?= ['pending'=>'На проверке','approved'=>'Подтверждён','blocked'=>'Заблокирован'][$u['status']]??h($u['status']) ?></span><small class="muted block-role"><?= h(role_name($u['role'])) ?></small></td><td>
    <?php if ($u['role']==='master' || (int)$u['id']===(int)user()['id']): ?><span class="muted">—</span><?php elseif (!is_master() && $u['role']==='admin'): ?><span class="muted">Только мастер</span>
    <?php else: ?><form action="<?= e(url('home')) ?>" method="post" class="user-edit"><?= csrf_input() ?><input type="hidden" name="action" value="update_user"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><select name="status" aria-label="Статус пользователя"><?php foreach (['pending'=>'На проверке','approved'=>'Одобрить','blocked'=>'Заблокировать'] as $val=>$label): ?><option value="<?= e($val) ?>" <?= $val===$u['status']?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select><select name="role" aria-label="Роль пользователя"><?php foreach (['tester'=>'Тестер','developer'=>'Разработчик','admin'=>'Администратор'] as $val=>$label): if ($val==='admin' && !is_master()) continue; ?><option value="<?= e($val) ?>" <?= $val===$u['role']?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select><button type="submit" class="btn btn-small btn-outline">Сохранить</button></form><?php endif; ?></td></tr><?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="4" class="empty-table">Никого не найдено. Измените запрос или фильтры.</td></tr><?php endif; ?></tbody></table></div></div>
    <?php if ($pages>1): ?><nav class="pagination" aria-label="Страницы пользователей"><?php for ($i=1;$i<=$pages;$i++): ?><a href="<?= e(url('users',array_merge($_GET,['page'=>$i]))) ?>" class="<?= $i===$page?'current':'' ?>"><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>
    <?php layout_end(true);
}
function page_taxonomy(): void {
    layout_start('Типы и важность','taxonomy',true); page_title('Типы и важность','Добавляйте собственные варианты и меняйте порядок. Неактивные варианты не показываются при создании репорта.');
    ?><div class="taxonomy-grid"><section class="card taxonomy-card"><div class="section-padding"><h2>Типы ошибок</h2><p class="muted">Категории для разделения репортов.</p></div>
    <div class="taxonomy-list"><?php foreach (type_options(false) as $r): ?><form action="<?= e(url('home')) ?>" method="post" class="taxonomy-row"><?= csrf_input() ?><input type="hidden" name="action" value="taxonomy"><input type="hidden" name="kind" value="type"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input name="name" value="<?= h($r['name']) ?>" maxlength="90" aria-label="Название" required><input name="number" type="number" value="<?= (int)$r['sort_order'] ?>" class="number-input" title="Порядок" aria-label="Порядок"><label class="active-toggle"><input type="checkbox" name="active" <?= $r['active']?'checked':'' ?>><span>Актив.</span></label><button type="submit" class="btn btn-small btn-outline">✓</button></form><?php endforeach; ?></div>
    <div class="section-padding new-taxonomy"><h3>Добавить тип</h3><form action="<?= e(url('home')) ?>" method="post" class="form-stack"><?= csrf_input() ?><input type="hidden" name="action" value="taxonomy"><input type="hidden" name="kind" value="type"><input name="name" maxlength="90" placeholder="Название нового типа" required><input type="hidden" name="number" value="50"><input type="hidden" name="active" value="1"><button type="submit" class="btn btn-primary">＋ Добавить</button></form></div></section>
    <section class="card taxonomy-card"><div class="section-padding"><h2>Важность ошибок</h2><p class="muted">Вес определяет сортировку по важности.</p></div>
    <div class="taxonomy-list"><?php foreach (priority_options(false) as $r): ?><form action="<?= e(url('home')) ?>" method="post" class="taxonomy-row priority-row"><?= csrf_input() ?><input type="hidden" name="action" value="taxonomy"><input type="hidden" name="kind" value="priority"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input name="name" value="<?= h($r['name']) ?>" maxlength="90" aria-label="Название" required><input name="number" type="number" value="<?= (int)$r['weight'] ?>" class="number-input" title="Вес" aria-label="Вес"><input name="color" type="color" value="<?= h($r['color']) ?>" class="color-input" title="Цвет" aria-label="Цвет"><label class="active-toggle"><input type="checkbox" name="active" <?= $r['active']?'checked':'' ?>><span>Актив.</span></label><button type="submit" class="btn btn-small btn-outline">✓</button></form><?php endforeach; ?></div>
    <div class="section-padding new-taxonomy"><h3>Добавить важность</h3><form action="<?= e(url('home')) ?>" method="post" class="form-stack"><?= csrf_input() ?><input type="hidden" name="action" value="taxonomy"><input type="hidden" name="kind" value="priority"><input name="name" maxlength="90" placeholder="Название" required><div class="form-row"><label>Вес<input type="number" name="number" value="50" required></label><label>Цвет<input type="color" name="color" value="#64748b" class="color-input"></label></div><input type="hidden" name="active" value="1"><button type="submit" class="btn btn-primary">＋ Добавить</button></form></div></section></div><?php layout_end(true);
}
function page_settings(): void {
    layout_start('Настройки сайта','settings',true); page_title('Настройки сайта','Управляйте внешним видом и основными параметрами вашего баг-трекера.'); ?>
    <div class="settings-layout"><form method="post" action="<?= e(url('home')) ?>" enctype="multipart/form-data" class="card settings-form form-stack"><?= csrf_input() ?><input type="hidden" name="action" value="settings"><h2>Основная информация</h2><p class="muted">Отображается в шапке сайта и на странице подачи репорта.</p><label>Название сайта<input name="site_name" maxlength="100" required value="<?= h(setting('site_name','BugBoard')) ?>"></label><label>Подзаголовок<input name="tagline" maxlength="160" value="<?= h(setting('tagline')) ?>"></label><label>Приветственный текст<textarea name="intro" maxlength="700" rows="3"><?= h(setting('intro')) ?></textarea></label>
    <div class="divider-space"></div><h2>Логотип</h2><p class="muted">Загрузите PNG, JPG или WebP до 2 МБ. Лучше всего подходит квадратное изображение.</p><div class="logo-chooser"><?php if (setting('logo_mime') && is_file(ROOT.'/storage/site-logo.bin')): ?><img src="<?= e(url('logo')) ?>" alt="Текущий логотип"><?php else: ?><span class="brand-icon logo-placeholder">B</span><?php endif; ?><input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></div><label class="checkbox-label"><input type="checkbox" name="remove_logo"> Удалить текущий логотип</label>
    <div class="divider-space"></div><h2>Оформление</h2><p class="muted">Тема по умолчанию для посетителей. Пользователи могут выбрать свою.</p><label>Тема по умолчанию<select name="default_theme"><?php foreach (['system'=>'Как на устройстве','light'=>'Светлая','dark'=>'Тёмная'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= setting('default_theme','system')===$key?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select></label><label>Основной цвет сайта<div class="accent-picker"><input type="color" name="accent_color" id="accent-color" value="<?= e(accent_color()) ?>" aria-label="Выберите основной цвет сайта"><output id="accent-value" for="accent-color"><?= e(accent_color()) ?></output></div><span class="field-hint">Акцентный цвет кнопок, ссылок и выделений. Изменения видны сразу, для всех посетителей — после сохранения.</span></label><button class="btn btn-primary" type="submit">Сохранить настройки</button></form>
    <aside class="settings-aside card"><h2>Предпросмотр</h2><div class="preview-site"><div class="preview-header"><?= brand_html() ?></div><div class="preview-body"><span class="eyebrow mini">ЦЕНТР ОБРАТНОЙ СВЯЗИ</span><h3><?= h(setting('site_name','BugBoard')) ?></h3><p><?= h(setting('intro')) ?></p><span class="fake-button">Отправить репорт →</span></div></div><p class="muted">После сохранения изменения появятся для всех посетителей.</p></aside></div><?php layout_end(true);
}
