<?php
declare(strict_types=1);
if (!defined('BUGBOARD_BOOT')) { http_response_code(403); exit; }

const ROOT = __DIR__ . '/..';
date_default_timezone_set('UTC');

/** Trust forwarded headers ONLY when deployed behind the internal Docker reverse proxy.
 *  Never enable BUGBOARD_TRUST_PROXY when PHP is directly reachable from the internet.
 */
function is_https_request(): bool {
    $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
    if ($https === 'on' || $https === '1') { return true; }
    return getenv('BUGBOARD_PUBLIC_HTTPS') === '1'
        || (getenv('BUGBOARD_TRUST_PROXY') === '1'
        && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
}
function request_client_ip(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    if (getenv('BUGBOARD_TRUST_PROXY') === '1') {
        $forwarded = trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        if (filter_var($forwarded, FILTER_VALIDATE_IP)) { return $forwarded; }
    }
    return $ip;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_name('BUGBOARDSESSID');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true,
        'secure' => is_https_request(),
        'samesite' => 'Lax',
    ]);
    session_start();
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; media-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");

function app_config(): array {
    static $config = null;
    if ($config === null) {
        $path = ROOT . '/storage/config.php';
        $config = is_file($path) ? (require $path) : [];
    }
    return $config;
}
function database(?array $override = null): PDO {
    static $db = null;
    if ($override !== null) { return make_pdo($override); }
    if ($db === null) {
        $c = app_config();
        if (empty($c['installed'])) { throw new RuntimeException('Не завершена установка.'); }
        $db = make_pdo($c);
    }
    return $db;
}
/** Old v1.0/v1.1 MySQL installations have no db_driver; keep them working. */
function db_driver(array $config): string {
    return (string)($config['db_driver'] ?? 'mysql');
}
function make_pdo(array $c): PDO {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if (db_driver($c) === 'sqlite') {
        if (!extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('Для локальной базы данных включите PHP-расширение pdo_sqlite (на Ubuntu: sudo apt install php-sqlite3).');
        }
        // The database location is defined server-side; it cannot be injected from the request.
        $path = ROOT . '/storage/database/bugboard.sqlite';
        if (is_link($path) || is_link(dirname($path))) {
            throw new RuntimeException('Недопустимая ссылка в пути локальной базы данных.');
        }
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true) && !is_dir(dirname($path))) {
            throw new RuntimeException('Не удалось создать storage/database. Проверьте права записи.');
        }
        if (!is_writable(dirname($path))) {
            throw new RuntimeException('Нет прав записи в storage/database. Разрешите PHP создавать в этом каталоге файлы SQLite.');
        }
        $db = new PDO('sqlite:' . $path, null, null, $options);
        @chmod($path, 0600);
        // SQLite foreign keys must be enabled on every connection.
        $db->exec('PRAGMA foreign_keys = ON');
        $db->exec('PRAGMA busy_timeout = 5000');
        $db->exec('PRAGMA journal_mode = WAL');
        return $db;
    }
    if (db_driver($c) !== 'mysql') { throw new RuntimeException('Неподдерживаемый тип базы данных.'); }
    if (!extension_loaded('pdo_mysql')) { throw new RuntimeException('На сервере отсутствует расширение pdo_mysql.'); }
    $host = $c['db_host'] ?? 'localhost';
    $port = (int)($c['db_port'] ?? 3306);
    $name = $c['db_name'] ?? '';
    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    $options[PDO::ATTR_EMULATE_PREPARES] = false;
    return new PDO($dsn, (string)($c['db_user'] ?? ''), (string)($c['db_pass'] ?? ''), $options);
}
/** Portable settings write for MySQL and SQLite. */
function save_setting(PDO $pdo, string $key, string $value): void {
    $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? 'INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value'
        : 'INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$key, $value]);
}
function e(?string $v): string { return htmlspecialchars($v ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function h($v): string { return e((string)($v ?? '')); }
function base_path(): string {
    // SCRIPT_NAME is /index.php on root deployments, /bugboard/index.php in subfolders.
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $base = dirname($script);
    return ($base === '/' || $base === '.' || $base === '\\') ? '' : rtrim($base, '/');
}
function url(string $page = 'home', array $params = []): string {
    $routes = ['home','login','register','waiting','success','track','my','dashboard','reports','report','users','taxonomy','settings','logo','file','suggest','ideas','tasks','task','alerts'];
    if (!in_array($page, $routes, true)) {
        // A mismatch between core files is easier to diagnose with the offending route in the server log.
        error_log('BugBoard: unsupported generated route ' . json_encode($page, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        throw new InvalidArgumentException('Неверный маршрут.');
    }
    $uri = base_path() . '/' . ($page === 'home' ? '' : $page);
    return $uri . ($params ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '');
}
function theme_preference(): string {
    $cookie = (string)($_COOKIE['BUGBOARD_THEME'] ?? '');
    if (in_array($cookie, ['light','dark','system'], true)) { return $cookie; }
    $person = user();
    $theme = ($person && $person['status'] === 'approved') ? (string)$person['theme'] : setting('default_theme', 'system');
    return in_array($theme, ['light','dark','system'], true) ? $theme : 'system';
}
function accent_color(): string {
    $color = setting('accent_color', '#5859e7');
    return preg_match('/^#[0-9a-fA-F]{6}$/D', $color) ? $color : '#5859e7';
}
function accent_ink(): string {
    $rgb = substr(accent_color(), 1);
    $values = [hexdec(substr($rgb,0,2))/255, hexdec(substr($rgb,2,2))/255, hexdec(substr($rgb,4,2))/255];
    $linear = array_map(static fn(float $c): float => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $values);
    $luminance = 0.2126*$linear[0] + 0.7152*$linear[1] + 0.0722*$linear[2];
    return $luminance > 0.179 ? '#111827' : '#ffffff';
}
function remember_cookie_options(int $expires): array {
    return ['expires'=>$expires,'path'=>base_path().'/', 'secure'=>is_https_request(), 'httponly'=>true, 'samesite'=>'Lax'];
}
function clear_remember_cookie(): void {
    setcookie('BUGBOARDREMEMBER', '', remember_cookie_options(time()-3600));
    unset($_COOKIE['BUGBOARDREMEMBER']);
}
function remember_tokens_table(?PDO $pdo = null): void {
    static $ready = false;
    if ($ready) { return; }
    // The same SQL runs on SQLite and MySQL, including sites created before v1.4.
    ($pdo ?? database())->exec('CREATE TABLE IF NOT EXISTS remember_tokens (
        selector CHAR(24) PRIMARY KEY,
        user_id INTEGER NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at VARCHAR(19) NOT NULL,
        created_at VARCHAR(19) NOT NULL
    )');
    $ready = true;
}
function forget_remember_login(?PDO $pdo = null): void {
    $cookie = (string)($_COOKIE['BUGBOARDREMEMBER'] ?? '');
    if (preg_match('/^([a-f0-9]{24}):[a-f0-9]{64}$/D', $cookie, $m)) {
        remember_tokens_table($pdo);
        $stmt = ($pdo ?? database())->prepare('DELETE FROM remember_tokens WHERE selector=?');
        $stmt->execute([$m[1]]);
    }
    clear_remember_cookie();
}
function issue_remember_login(int $uid, ?PDO $pdo = null): void {
    forget_remember_login($pdo); // Revoke an existing token from this browser.
    remember_tokens_table($pdo);
    $db = $pdo ?? database();
    $selector = bin2hex(random_bytes(12));
    $token = bin2hex(random_bytes(32));
    $expire = time()+30*86400;
    // Opportunistic cleanup keeps the table bounded without a cron job.
    $db->prepare('DELETE FROM remember_tokens WHERE expires_at < ?')->execute([gmdate('Y-m-d H:i:s')]);
    $stmt = $db->prepare('INSERT INTO remember_tokens (selector,user_id,token_hash,expires_at,created_at) VALUES (?,?,?,?,?)');
    $stmt->execute([$selector, $uid, hash('sha256', $token), gmdate('Y-m-d H:i:s', $expire), gmdate('Y-m-d H:i:s')]);
    $cookie = $selector . ':' . $token;
    setcookie('BUGBOARDREMEMBER', $cookie, remember_cookie_options($expire));
    $_COOKIE['BUGBOARDREMEMBER'] = $cookie;
}
function restore_remember_login(): void {
    if (!empty($_SESSION['uid'])) { return; }
    $cookie = (string)($_COOKIE['BUGBOARDREMEMBER'] ?? '');
    if ($cookie === '') { return; }
    if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/D', $cookie, $parts)) {
        clear_remember_cookie(); return;
    }
    remember_tokens_table();
    $stmt = database()->prepare('SELECT t.user_id,t.token_hash,t.expires_at,u.status FROM remember_tokens t JOIN users u ON u.id=t.user_id WHERE t.selector=?');
    $stmt->execute([$parts[1]]);
    $row = $stmt->fetch();
    if (!$row || !hash_equals((string)$row['token_hash'], hash('sha256', $parts[2])) ||
        $row['expires_at'] <= gmdate('Y-m-d H:i:s') || $row['status'] !== 'approved') {
        forget_remember_login(); return;
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$row['user_id'];
}

function redirect(string $page, array $params = []): never {
    header('Location: ' . url($page, $params), true, 303); exit;
}
function csrf_token(): string {
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function csrf_input(): string { return '<input type="hidden" name="csrf" value="'.e(csrf_token()).'">'; }
function verify_csrf(): void {
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) { http_response_code(419); throw new RuntimeException('Сессия формы устарела. Обновите страницу и повторите отправку.'); }
}
function flash(string $kind, string $message): void { $_SESSION['flash'][] = [$kind, $message]; }
function take_flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
function post_string(string $key, int $limit = 5000): string {
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) { return ''; }
    $value = trim(str_replace("\0", '', $value));
    if (mb_len($value) > $limit) { throw new InvalidArgumentException('Поле «'.$key.'» слишком длинное.'); }
    return $value;
}
function mb_len(string $v): int { return function_exists('mb_strlen') ? mb_strlen($v, 'UTF-8') : strlen($v); }
function setting(string $key, string $fallback = ''): string {
    static $s = null;
    if ($s === null) {
        $s = [];
        foreach (database()->query('SELECT setting_key, setting_value FROM settings') as $r) { $s[$r['setting_key']] = $r['setting_value']; }
    }
    return $s[$key] ?? $fallback;
}
function user(): ?array {
    static $cache = false;
    if ($cache === false) {
        $cache = null;
        if (empty($_SESSION['uid'])) { restore_remember_login(); }
        if (!empty($_SESSION['uid'])) {
            $q = database()->prepare('SELECT id, username, display_name, email, role, status, theme FROM users WHERE id = ?');
            $q->execute([(int)$_SESSION['uid']]);
            $cache = $q->fetch() ?: null;
            if (!$cache) { unset($_SESSION['uid']); }
        }
    }
    return $cache;
}
function approved(): bool { return user() !== null && user()['status'] === 'approved'; }
function can_manage(): bool { return approved() && in_array(user()['role'], ['master','admin','developer'], true); }
function is_admin(): bool { return approved() && in_array(user()['role'], ['master','admin'], true); }
function is_master(): bool { return approved() && user()['role'] === 'master'; }
function require_login(): void { if (!user()) { redirect('login'); } }
function require_manager(): void { if (!can_manage()) { http_response_code(403); throw new RuntimeException('Недостаточно прав.'); } }
function require_admin(): void { if (!is_admin()) { http_response_code(403); throw new RuntimeException('Доступ только для администрации.'); } }
function status_options(): array { return ['new'=>'НОВОЕ','in_progress'=>'В РАБОТЕ','verify'=>'ОЖИДАЕТ ПРОВЕРКИ','rejected'=>'ОТКЛОНЕНО','done'=>'ГОТОВО']; }
function status_name(string $key): string { return status_options()[$key] ?? $key; }
function fmt_date(?string $date): string {
    if (!$date) { return '—'; }
    return '<time data-utc="'.e(str_replace(' ', 'T', $date).'Z').'">'.e($date.' UTC').'</time>';
}
function type_options(bool $activeOnly = true): array {
    return database()->query('SELECT * FROM report_types '.($activeOnly ? 'WHERE active = 1 ' : '').'ORDER BY sort_order, id')->fetchAll();
}
function priority_options(bool $activeOnly = true): array {
    return database()->query('SELECT * FROM priorities '.($activeOnly ? 'WHERE active = 1 ' : '').'ORDER BY weight DESC, id')->fetchAll();
}
function form_select_options(array $rows, $selected = null): string {
    $out = '';
    foreach ($rows as $r) { $out .= '<option value="'.h($r['id']).'"'.((string)$r['id']===(string)$selected ? ' selected' : '').'>'.h($r['name']).'</option>'; }
    return $out;
}
function severity_pill(string $text, string $color): string {
    if (!preg_match('/^#[a-fA-F0-9]{6}$/', $color)) { $color = '#64748b'; }
    return '<span class="priority"><span class="priority-dot" style="background:'.e($color).'"></span>'.h($text).'</span>';
}
function status_pill(string $s): string { return '<span class="status status-'.e($s).'">'.h(status_name($s)).'</span>'; }
function report_ref(int|string $id): string { return 'BUG-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT); }
function write_config(array $config): void {
    $dest = ROOT . '/storage/config.php';
    $tmp = $dest . '.tmp.' . bin2hex(random_bytes(4));
    $bytes = file_put_contents($tmp, '<?php return '.var_export($config, true).";\n", LOCK_EX);
    if ($bytes === false || !rename($tmp, $dest)) { throw new RuntimeException('Не удалось создать storage/config.php. Проверьте права на запись.'); }
    @chmod($dest, 0600);
}
function log_event(int $rid, ?int $uid, string $event, string $detail = ''): void {
    $q = database()->prepare('INSERT INTO audit_log (report_id, actor_id, event, detail, created_at) VALUES (?, ?, ?, ?, ?)');
    $q->execute([$rid, $uid, $event, $detail, gmdate('Y-m-d H:i:s')]);
}
function rate_limit(string $action, int $maximum, int $seconds): void {
    $db = database();
    $c = app_config();
    $ip = hash_hmac('sha256', request_client_ip(), (string)$c['app_key']);
    $window = gmdate('Y-m-d H:i:s', time() - $seconds);
    $q = $db->prepare('SELECT COUNT(*) FROM rate_limits WHERE action_name=? AND ip_hash=? AND created_at >= ?');
    $q->execute([$action, $ip, $window]);
    if ((int)$q->fetchColumn() >= $maximum) { throw new RuntimeException('Слишком много попыток. Повторите позже.'); }
    $q = $db->prepare('INSERT INTO rate_limits (action_name, ip_hash, created_at) VALUES (?, ?, ?)');
    $q->execute([$action, $ip, gmdate('Y-m-d H:i:s')]);
    // Periodic cleanup without a scheduled job.
    if (random_int(1, 50) === 1) {
        $cleanup = $db->prepare('DELETE FROM rate_limits WHERE created_at < ?');
        $cleanup->execute([gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
    }
}
function uploaded_files(string $key): array {
    if (empty($_FILES[$key]) || !is_array($_FILES[$key]['name'])) { return []; }
    $files = [];
    foreach ($_FILES[$key]['name'] as $i => $name) {
        if (($_FILES[$key]['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { continue; }
        $files[] = [
            'name'=>$name, 'tmp_name'=>$_FILES[$key]['tmp_name'][$i],
            'size'=>(int)$_FILES[$key]['size'][$i], 'error'=>(int)$_FILES[$key]['error'][$i],
        ];
    }
    return $files;
}
function allowed_file_mimes(): array {
    return [
        'image/jpeg'=>['jpg','jpeg'], 'image/png'=>['png'], 'image/gif'=>['gif'], 'image/webp'=>['webp'],
        'video/mp4'=>['mp4'], 'video/webm'=>['webm'], 'video/quicktime'=>['mov'],
        'application/pdf'=>['pdf'], 'text/plain'=>['txt','log','md','csv'],
        'application/zip'=>['zip'], 'application/x-zip-compressed'=>['zip'],
        'application/octet-stream'=>['log','txt'],
    ];
}
function validate_files(array $files): array {
    if (count($files) > 8) { throw new InvalidArgumentException('Можно прикрепить максимум 8 файлов.'); }
    $allowed = allowed_file_mimes(); $result = []; $total = 0;
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($files as $file) {
        if ($file['error'] !== UPLOAD_ERR_OK) { throw new InvalidArgumentException('Не удалось загрузить файл. Проверьте размер и настройки PHP.'); }
        if (!is_uploaded_file($file['tmp_name'])) { throw new InvalidArgumentException('Недопустимый файл.'); }
        if ($file['size'] <= 0 || $file['size'] > 100 * 1024 * 1024) { throw new InvalidArgumentException('Каждый файл должен быть не больше 100 МБ.'); }
        $total += $file['size'];
        if ($total > 300 * 1024 * 1024) { throw new InvalidArgumentException('Общий размер файлов не должен превышать 300 МБ.'); }
        $name = basename(str_replace('\\', '/', (string)$file['name']));
        if ($name === '' || mb_len($name) > 230) { throw new InvalidArgumentException('Слишком длинное или пустое имя файла.'); }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = $finfo->file($file['tmp_name']) ?: 'application/octet-stream';
        if (!isset($allowed[$mime]) || !in_array($ext, $allowed[$mime], true)) { throw new InvalidArgumentException('Неподдерживаемый файл: '.$name.'. Поддерживаются изображения, видео, PDF, TXT, LOG, ZIP.'); }
        $result[] = $file + ['safe_name'=>$name, 'mime'=>$mime];
    }
    return $result;
}

/** Safe, automatic additive migration for existing SQLite and MySQL installations. */
/**
 * Idempotent v1.5+ migration, including upgrades from partially-created task tables.
 * v1.6.3: create missing columns BEFORE creating indexes. The older `schema_v15`
 * marker must not skip repair of an incomplete schema.
 */
function ensure_features_v15(): void {
    static $ready = false;
    if ($ready) { return; }
    $db = database();
    $marker = $db->prepare('SELECT setting_value FROM settings WHERE setting_key=?');
    $marker->execute(['schema_v163']);
    if ($marker->fetchColumn() === '1') { $ready = true; return; }

    $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    // Explicit SQLite write transaction serializes two simultaneous first requests.
    // Do not wrap MySQL DDL in a transaction: it performs implicit commits.
    $transactionOpen = false;
    if ($sqlite) { $db->exec('BEGIN IMMEDIATE'); $transactionOpen = true; }
    try {
        if ($sqlite) {
            $reportColumns = array_column($db->query('PRAGMA table_info(reports)')->fetchAll(), 'name');
            if (!in_array('kind', $reportColumns, true)) {
                $db->exec("ALTER TABLE reports ADD COLUMN kind TEXT NOT NULL DEFAULT 'bug'");
            }
            $db->exec("CREATE TABLE IF NOT EXISTS tasks (
                id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL,
                description TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'backlog',
                priority TEXT NOT NULL DEFAULT 'normal', assigned_to INTEGER,
                created_by INTEGER, source_report_id INTEGER, due_at TEXT,
                position INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
                FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (source_report_id) REFERENCES reports(id) ON DELETE SET NULL
            )");
            $taskColumns = array_column($db->query('PRAGMA table_info(tasks)')->fetchAll(), 'name');
            foreach (['id','title'] as $required) {
                if (!in_array($required, $taskColumns, true)) {
                    throw new RuntimeException('Таблица tasks имеет несовместимую структуру: отсутствует '.$required.'.');
                }
            }
            // SQLite can add a NOT NULL column to a populated table only with a DEFAULT.
            // Existing task rows are preserved, with neutral values for missing fields.
            $taskDefinitions = [
                'description' => "TEXT NOT NULL DEFAULT ''",
                'status' => "TEXT NOT NULL DEFAULT 'backlog'",
                'priority' => "TEXT NOT NULL DEFAULT 'normal'",
                'assigned_to' => 'INTEGER',
                'created_by' => 'INTEGER',
                'source_report_id' => 'INTEGER',
                'due_at' => 'TEXT',
                'position' => 'INTEGER NOT NULL DEFAULT 0',
                'created_at' => "TEXT NOT NULL DEFAULT ''",
                'updated_at' => "TEXT NOT NULL DEFAULT ''",
            ];
            foreach ($taskDefinitions as $name => $definition) {
                if (!in_array($name, $taskColumns, true)) {
                    // Column names/definitions originate only from fixed source constants.
                    $db->exec('ALTER TABLE tasks ADD COLUMN '.$name.' '.$definition);
                    $taskColumns[] = $name;
                }
            }
            $db->exec('CREATE INDEX IF NOT EXISTS idx_tasks_board ON tasks(status,position,id)');
            $db->exec('CREATE INDEX IF NOT EXISTS idx_tasks_assignee ON tasks(assigned_to)');
        } else {
            if (!$db->query("SHOW COLUMNS FROM reports LIKE 'kind'")->fetch()) {
                $db->exec("ALTER TABLE reports ADD COLUMN kind VARCHAR(12) NOT NULL DEFAULT 'bug'");
            }
            $db->exec("CREATE TABLE IF NOT EXISTS tasks (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(200) NOT NULL,
                description MEDIUMTEXT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'backlog',
                priority VARCHAR(15) NOT NULL DEFAULT 'normal', assigned_to INT UNSIGNED NULL,
                created_by INT UNSIGNED NULL, source_report_id BIGINT UNSIGNED NULL, due_at DATE NULL,
                position INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
                INDEX idx_tasks_board(status, position, id), INDEX idx_tasks_assignee(assigned_to),
                CONSTRAINT fk_tasks_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
                CONSTRAINT fk_tasks_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
                CONSTRAINT fk_tasks_source FOREIGN KEY (source_report_id) REFERENCES reports(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $taskColumns = array_column($db->query('SHOW COLUMNS FROM tasks')->fetchAll(), 'Field');
            foreach (['id','title'] as $required) {
                if (!in_array($required, $taskColumns, true)) {
                    throw new RuntimeException('Таблица tasks имеет несовместимую структуру: отсутствует '.$required.'.');
                }
            }
            $taskDefinitions = [
                'description' => 'MEDIUMTEXT NULL',
                'status' => "VARCHAR(20) NOT NULL DEFAULT 'backlog'",
                'priority' => "VARCHAR(15) NOT NULL DEFAULT 'normal'",
                'assigned_to' => 'INT UNSIGNED NULL',
                'created_by' => 'INT UNSIGNED NULL',
                'source_report_id' => 'BIGINT UNSIGNED NULL',
                'due_at' => 'DATE NULL',
                'position' => 'INT NOT NULL DEFAULT 0',
                'created_at' => 'DATETIME NULL',
                'updated_at' => 'DATETIME NULL',
            ];
            foreach ($taskDefinitions as $name => $definition) {
                if (!in_array($name, $taskColumns, true)) {
                    $db->exec('ALTER TABLE tasks ADD COLUMN '.$name.' '.$definition);
                }
            }
            $indexNames = array_column($db->query('SHOW INDEX FROM tasks')->fetchAll(), 'Key_name');
            if (!in_array('idx_tasks_board', $indexNames, true)) {
                $db->exec('CREATE INDEX idx_tasks_board ON tasks(status,position,id)');
            }
            if (!in_array('idx_tasks_assignee', $indexNames, true)) {
                $db->exec('CREATE INDEX idx_tasks_assignee ON tasks(assigned_to)');
            }
        }
        save_setting($db, 'schema_v15', '1');
        save_setting($db, 'schema_v163', '1');
        if ($transactionOpen) { $db->exec('COMMIT'); $transactionOpen = false; }
    } catch (Throwable $e) {
        if ($transactionOpen) {
            try { $db->exec('ROLLBACK'); } catch (Throwable $rollbackError) {
                error_log('BugBoard migration rollback failed: '.$rollbackError->getMessage());
            }
        }
        throw $e;
    }
    $ready = true;
}

/** v1.7: reversible archive for bugs and suggestions, additive for existing DBs. */
function ensure_report_archive_v17(): void {
    static $ready = false;
    if ($ready) { return; }
    $db = database();
    $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    if ($sqlite) {
        $columns = array_column($db->query('PRAGMA table_info(reports)')->fetchAll(), 'name');
        $indexExists = (bool)$db->query("SELECT 1 FROM sqlite_master WHERE type='index' AND name='idx_reports_archive'")->fetchColumn();
        if (!in_array('archived_at', $columns, true) || !$indexExists) {
            // Serialize only the first migration, not every page request.
            $db->exec('BEGIN IMMEDIATE');
            try {
                $columns = array_column($db->query('PRAGMA table_info(reports)')->fetchAll(), 'name');
                if (!in_array('archived_at', $columns, true)) {
                    $db->exec('ALTER TABLE reports ADD COLUMN archived_at TEXT DEFAULT NULL');
                }
                $db->exec('CREATE INDEX IF NOT EXISTS idx_reports_archive ON reports(kind,archived_at,created_at)');
                $db->exec('COMMIT');
            } catch (Throwable $e) {
                $db->exec('ROLLBACK');
                throw $e;
            }
        }
    } else {
        if (!$db->query("SHOW COLUMNS FROM reports LIKE 'archived_at'")->fetch()) {
            $db->exec('ALTER TABLE reports ADD COLUMN archived_at DATETIME NULL');
        }
        $names = array_column($db->query('SHOW INDEX FROM reports')->fetchAll(), 'Key_name');
        if (!in_array('idx_reports_archive', $names, true)) {
            $db->exec('CREATE INDEX idx_reports_archive ON reports(kind,archived_at,created_at)');
        }
    }
    $ready = true;
}

function task_statuses(): array { return ['backlog'=>'К выполнению', 'in_progress'=>'В работе', 'review'=>'На проверке', 'done'=>'Готово']; }
function task_priorities(): array { return ['low'=>'Низкий', 'normal'=>'Обычный', 'high'=>'Высокий', 'urgent'=>'Срочно']; }
