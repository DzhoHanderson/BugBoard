<?php
declare(strict_types=1);
define('BUGBOARD_BOOT', true);
require __DIR__ . '/app/bootstrap.php';
if (empty(app_config()['installed'])) { header('Location: ' . base_path() . '/install.php', true, 302); exit; }
ensure_features_v15();
ensure_report_archive_v17();
require __DIR__ . '/app/actions.php';
require __DIR__ . '/app/views.php';
require __DIR__ . '/app/features.php';
// Keep old bookmarks working, while hiding index.php in the address bar.
$requestedPath = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $requestedPath === base_path().'/index.php') {
    $oldPage = (string)($_GET['p'] ?? 'home');
    $allowed = ['home','login','register','waiting','success','track','my','dashboard','reports','report','users','taxonomy','settings','logo','file','suggest','ideas','tasks','task','alerts'];
    if (in_array($oldPage, $allowed, true)) {
        $parameters = $_GET;
        unset($parameters['p']);
        header('Location: '.url($oldPage, $parameters), true, 302);
        exit;
    }
}
// Keep HTML buffered until the view completes. An exception in a template must not
// send a half-rendered page before the error handler can set the HTTP status.
$renderBufferLevel = null;
try {
    $route = trim((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
    $base = trim(base_path(), '/');
    if ($base !== '' && ($route === $base || str_starts_with($route, $base . '/'))) {
        $route = trim(substr($route, strlen($base)), '/');
    }
    $page = (string)($_GET['p'] ?? ($route === '' || $route === 'index.php' ? 'home' : $route));
    // Binary file/JSON responses must not be buffered with HTML.
    if ($page === 'logo') { stream_logo(); }
    if ($page === 'file') { stream_attachment(); }
    if ($page === 'alerts') { stream_alerts(); }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { action_handler(); }

    $renderBufferLevel = ob_get_level();
    ob_start();
    render_page($page);
    ob_end_flush();
    $renderBufferLevel = null;
} catch (Throwable $e) {
    if ($renderBufferLevel !== null) {
        // Discard any partial HTML, including buffers opened by nested templates.
        while (ob_get_level() > $renderBufferLevel) { ob_end_clean(); }
        $renderBufferLevel = null;
    }
    error_log('BugBoard request failed: ' . get_class($e) . ': ' . $e->getMessage()
        . ' at ' . $e->getFile() . ':' . $e->getLine());
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        flash('error', ($e instanceof PDOException) ? 'Ошибка базы данных. Обратитесь к администратору.' : (($e instanceof InvalidArgumentException || $e instanceof RuntimeException) ? $e->getMessage() : 'Не удалось выполнить действие.'));
        $back = (string)($_SERVER['HTTP_REFERER'] ?? '');
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($back !== '' && (parse_url($back, PHP_URL_HOST) === explode(':', $host)[0])) { header('Location: '.$back, true, 303); exit; }
        redirect('home');
    }
    $status = http_response_code();
    http_response_code(is_int($status) && $status >= 400 ? $status : 500);
    if ($e instanceof PDOException) {
        render_error('Не удалось подключиться к базе данных. Проверьте настройки сервера.');
    } elseif ($e instanceof InvalidArgumentException && $e->getMessage() === 'Неверный маршрут.') {
        render_error('Некорректная ссылка внутри сайта. Проверьте совместимость файлов обновления.');
    } elseif ($e instanceof InvalidArgumentException || $e instanceof RuntimeException) {
        render_error($e->getMessage());
    } else {
        render_error('Внутренняя ошибка сайта. Обратитесь к администратору.');
    }
}
