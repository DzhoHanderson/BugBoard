<?php
declare(strict_types=1);
if (!defined('BUGBOARD_BOOT')) { http_response_code(403); exit; }

function action_handler(): never {
    verify_csrf();
    $action = post_string('action', 50);
    switch ($action) {
        case 'register': action_register(); break;
        case 'login': action_login(); break;
        case 'logout':
            forget_remember_login();
            $_SESSION = []; session_regenerate_id(true);
            redirect('home');
        case 'create_report': action_create_report(); break;
        case 'update_report': action_update_report(); break;
        case 'bulk_status': action_bulk_status(); break;
        case 'archive_reports': action_archive_reports(); break;
        case 'delete_report': action_delete_report(); break;
        case 'comment': action_comment(); break;
        case 'update_user': action_update_user(); break;
        case 'taxonomy': action_taxonomy(); break;
        case 'settings': action_settings(); break;
        case 'theme': action_theme(); break;
        // v1.5 introduced the task functions but missed their dispatch routes.
        case 'task_save': action_task_save(); break;
        case 'task_move': action_task_move(); break;
        case 'task_from_report': action_task_from_report(); break;
        case 'task_delete': action_task_delete(); break;
        default: throw new InvalidArgumentException('Неизвестное действие.');
    }
    redirect('home');
}
function action_register(): never {
    rate_limit('registration', 5, 3600);
    $username = post_string('username', 45);
    $display = post_string('display_name', 120);
    $email = strtolower(post_string('email', 190));
    $pass = (string)($_POST['password'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_]{3,45}$/', $username)) { throw new InvalidArgumentException('Логин: от 3 символов, латиница, цифры и _.'); }
    if (mb_len($display) < 2) { throw new InvalidArgumentException('Укажите ваше имя (минимум 2 символа).'); }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new InvalidArgumentException('Неверный email.'); }
    if (strlen($pass) < 10 || strlen($pass) > 4096) { throw new InvalidArgumentException('Пароль должен содержать от 10 символов.'); }
    $q = database()->prepare('SELECT COUNT(*) FROM users WHERE username=? OR email=?');
    $q->execute([$username, $email]);
    if ($q->fetchColumn()) { throw new InvalidArgumentException('Логин или email уже используется.'); }
    $q = database()->prepare('INSERT INTO users (username, display_name, email, password_hash, role, status, theme, created_at) VALUES (?,?,?,?,?,?,?,?)');
    $q->execute([$username, $display, $email, password_hash($pass, PASSWORD_DEFAULT), 'tester', 'pending', 'system', gmdate('Y-m-d H:i:s')]);
    flash('success', 'Аккаунт создан. После проверки администратором вы получите доступ.');
    redirect('login');
}
function action_login(): never {
    rate_limit('login', 12, 900);
    $login = post_string('login', 190);
    $pass = (string)($_POST['password'] ?? '');
    $q = database()->prepare('SELECT id, password_hash, status, role FROM users WHERE username=? OR email=? LIMIT 1');
    $q->execute([$login, strtolower($login)]);
    $row = $q->fetch();
    if (!$row || !password_verify($pass, $row['password_hash'])) { throw new InvalidArgumentException('Неверный логин или пароль.'); }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$row['id'];
    if (isset($_POST['remember_me']) && $_POST['remember_me'] === '1' && $row['status'] === 'approved') {
        issue_remember_login((int)$row['id']);
    } else {
        forget_remember_login();
    }
    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $r = database()->prepare('UPDATE users SET password_hash=? WHERE id=?');
        $r->execute([password_hash($pass, PASSWORD_DEFAULT), $row['id']]);
    }
    redirect($row['status'] === 'pending' ? 'waiting' : ($row['status'] !== 'approved' ? 'waiting' : ($row['role'] === 'tester' ? 'my' : 'dashboard')));
}
function action_create_report(): never {
    if (post_string('company_website', 200) !== '') { redirect('home'); }
    rate_limit('report', 10, 3600);
    $kind = post_string('kind', 12) ?: 'bug';
    if (!in_array($kind, ['bug','suggestion'], true)) { throw new InvalidArgumentException('Неизвестный тип обращения.'); }
    $title = post_string('title', 200); $description = post_string('description', 30000);
    $reporter = post_string('reporter_name', 120); $email = post_string('reporter_email', 190);
    $steps = post_string('steps', 12000); $expected = post_string('expected_result', 12000); $actual = post_string('actual_result', 12000);
    $type = (int)($_POST['type_id'] ?? 0); $priority = (int)($_POST['priority_id'] ?? 0);
    if (mb_len($title) < 5 || mb_len($description) < 15 || mb_len($reporter) < 2) { throw new InvalidArgumentException('Заполните название (от 5 символов), описание (от 15) и имя автора.'); }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new InvalidArgumentException('Проверьте email автора.'); }
    $q = database()->prepare('SELECT COUNT(*) FROM report_types WHERE id=? AND active=1'); $q->execute([$type]);
    if (!$q->fetchColumn()) { throw new InvalidArgumentException('Выберите действительный тип бага.'); }
    $q = database()->prepare('SELECT COUNT(*) FROM priorities WHERE id=? AND active=1'); $q->execute([$priority]);
    if (!$q->fetchColumn()) { throw new InvalidArgumentException('Выберите действительную важность.'); }
    $occurred = post_string('occurred_at', 16); $occUtc = null;
    if ($occurred !== '') {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $occurred, new DateTimeZone('UTC'));
        if (!$dt || $dt->format('Y-m-d\TH:i') !== $occurred) { throw new InvalidArgumentException('Некорректная дата обнаружения.'); }
        $offset = filter_var($_POST['tz_offset'] ?? '0', FILTER_VALIDATE_INT);
        if ($offset === false || abs($offset) > 840) { throw new InvalidArgumentException('Некорректный часовой пояс.'); }
        $stamp = $dt->getTimestamp() + $offset * 60;
        if ($stamp > time() + 86400 || $stamp < 0) { throw new InvalidArgumentException('Проверьте дату обнаружения.'); }
        $occUtc = gmdate('Y-m-d H:i:s', $stamp);
    }
    $files = validate_files(uploaded_files('attachments'));
    $db = database(); $moved = [];
    $token = bin2hex(random_bytes(24)); $now = gmdate('Y-m-d H:i:s');
    try {
        $db->beginTransaction();
        $q = $db->prepare('INSERT INTO reports (tracking_token_hash, title, kind, description, steps, expected_result, actual_result, reporter_name, reporter_email, reporter_user_id, occurred_at, created_at, updated_at, type_id, priority_id, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([hash('sha256', $token), $title, $kind, $description, $steps, $expected, $actual, $reporter, $email ?: null, approved() ? user()['id'] : null, $occUtc, $now, $now, $type, $priority, 'new']);
        $rid = (int)$db->lastInsertId();
        foreach ($files as $f) {
            $stored = bin2hex(random_bytes(24));
            $dst = ROOT . '/storage/uploads/' . $stored;
            if (!move_uploaded_file($f['tmp_name'], $dst)) { throw new RuntimeException('Не удалось сохранить загруженный файл.'); }
            @chmod($dst, 0600); $moved[] = $dst;
            $q = $db->prepare('INSERT INTO attachments (report_id, original_name, stored_name, mime, size_bytes, created_at) VALUES (?,?,?,?,?,?)');
            $q->execute([$rid, $f['safe_name'], $stored, $f['mime'], $f['size'], $now]);
        }
        log_event($rid, approved() ? (int)user()['id'] : null, $kind === 'suggestion' ? 'Создание предложения' : 'Создание репорта', ($kind === 'suggestion' ? 'Предложение отправлено: ' : 'Репорт отправлен: ').$reporter);
        $db->commit();
    } catch (Throwable $ex) {
        if ($db->inTransaction()) { $db->rollBack(); }
        foreach ($moved as $f) { @unlink($f); }
        throw $ex;
    }
    $_SESSION['last_created'] = ['id'=>$rid, 'token'=>$token, 'kind'=>$kind];
    redirect('success');
}
function action_update_report(): never {
    require_manager();
    $id = (int)($_POST['id'] ?? 0);
    $q = database()->prepare('SELECT * FROM reports WHERE id=?'); $q->execute([$id]); $old = $q->fetch();
    if (!$old) { throw new InvalidArgumentException('Репорт не найден.'); }
    $status = post_string('status', 32); $type = (int)($_POST['type_id'] ?? 0);
    $priority = (int)($_POST['priority_id'] ?? 0); $assignee = (int)($_POST['assigned_to'] ?? 0);
    $note = post_string('internal_note', 16000);
    if (!isset(status_options()[$status])) { throw new InvalidArgumentException('Некорректный статус.'); }
    foreach (['report_types'=>$type, 'priorities'=>$priority] as $table=>$key) {
        $q = database()->prepare("SELECT COUNT(*) FROM {$table} WHERE id=?"); $q->execute([$key]);
        if (!$q->fetchColumn()) { throw new InvalidArgumentException('Неизвестная категория или важность.'); }
    }
    if ($assignee > 0) {
        $q = database()->prepare("SELECT COUNT(*) FROM users WHERE id=? AND status='approved' AND role IN ('master','admin','developer')");
        $q->execute([$assignee]); if (!$q->fetchColumn()) { throw new InvalidArgumentException('Неверный исполнитель.'); }
    }
    $assigned = $assignee ?: null;
    // A report returned to an active status must reappear in the main lists.
    $restore = !in_array($status, ['done','rejected'], true);
    $q = database()->prepare('UPDATE reports SET status=?, type_id=?, priority_id=?, assigned_to=?, internal_note=?, updated_at=?'.($restore?', archived_at=NULL':'').' WHERE id=?');
    $q->execute([$status, $type, $priority, $assigned, $note, gmdate('Y-m-d H:i:s'), $id]);
    $changes = [];
    foreach (['status'=>$status, 'type_id'=>$type, 'priority_id'=>$priority, 'assigned_to'=>$assigned, 'internal_note'=>$note] as $key=>$v) {
        if ((string)($old[$key] ?? '') !== (string)($v ?? '')) { $changes[] = $key . ': ' . (string)($old[$key] ?? '—') . ' → ' . (string)($v ?? '—'); }
    }
    if ($changes) { log_event($id, (int)user()['id'], 'Изменение репорта', implode('; ', $changes)); }
    if ($restore && $old['archived_at'] !== null) { log_event($id, (int)user()['id'], 'Возврат из архива', 'Статус изменён на активный.'); }
    flash('success', 'Изменения сохранены.'); redirect('report', ['id'=>$id]);
}
function action_bulk_status(): never {
    require_manager();
    $ids = $_POST['ids'] ?? [];
    $status = post_string('status', 32);
    if (!is_array($ids) || count($ids) < 1 || count($ids) > 100 || !isset(status_options()[$status])) {
        throw new InvalidArgumentException('Выберите репорты и новый статус (не более 100 за раз).');
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($v) => $v > 0)));
    if (!$ids) { throw new InvalidArgumentException('Не выбраны репорты.'); }
    $db = database(); $db->beginTransaction();
    try {
        $restore = !in_array($status, ['done','rejected'], true);
        $q = $db->prepare('UPDATE reports SET status=?, updated_at=?'.($restore?', archived_at=NULL':'').' WHERE id=?');
        foreach ($ids as $id) {
            $q->execute([$status, gmdate('Y-m-d H:i:s'), $id]);
            if ($q->rowCount()) { log_event($id, (int)user()['id'], 'Массовая смена статуса', status_name($status)); }
        }
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    flash('success', 'Статусы обновлены.');
    redirect(($_POST['kind'] ?? '') === 'suggestion' ? 'ideas' : 'reports', ($_POST['view'] ?? '') === 'archive' ? ['view'=>'archive'] : []);
}
function action_archive_reports(): never {
    require_manager();
    $operation = post_string('operation', 12);
    if (!in_array($operation, ['archive','restore'], true)) { throw new InvalidArgumentException('Неверное действие с архивом.'); }
    $ids = isset($_POST['id']) ? [$_POST['id']] : ($_POST['ids'] ?? []);
    if (!is_array($ids) || !$ids || count($ids) > 100) { throw new InvalidArgumentException('Выберите от 1 до 100 обращений.'); }
    foreach ($ids as $rawId) {
        if (!is_scalar($rawId) || !ctype_digit((string)$rawId) || (int)$rawId <= 0) {
            throw new InvalidArgumentException('Неправильный номер обращения.');
        }
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    $db = database(); $db->beginTransaction(); $updated = 0;
    try {
        $get = $db->prepare('SELECT status,archived_at FROM reports WHERE id=?');
        $set = $db->prepare('UPDATE reports SET archived_at=?, updated_at=? WHERE id=?');
        $now = gmdate('Y-m-d H:i:s');
        foreach ($ids as $id) {
            $get->execute([$id]); $row = $get->fetch();
            if (!$row) { throw new InvalidArgumentException('Одно из обращений не найдено.'); }
            if ($operation === 'archive' && !in_array($row['status'], ['done','rejected'], true)) {
                throw new InvalidArgumentException('В архив можно отправлять только готовые и отклонённые обращения.');
            }
            if (($operation === 'archive') === ($row['archived_at'] !== null)) { continue; }
            $set->execute([$operation === 'archive' ? $now : null, $now, $id]);
            log_event($id, (int)user()['id'], $operation === 'archive' ? 'Перемещение в архив' : 'Возврат из архива', '');
            $updated++;
        }
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    flash('success', $operation === 'archive' ? "Перемещено в архив: {$updated}." : "Восстановлено из архива: {$updated}.");
    if (isset($_POST['id'])) { redirect('report', ['id'=>$ids[0]]); }
    $route = ($_POST['kind'] ?? '') === 'suggestion' ? 'ideas' : 'reports';
    redirect($route, $operation === 'restore' ? ['view'=>'archive'] : []);
}
function action_delete_report(): never {
    require_admin();
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0 || ($_POST['confirm_delete'] ?? '') !== '1') {
        throw new InvalidArgumentException('Удаление не подтверждено.');
    }
    $db = database(); $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT status,archived_at,kind FROM reports WHERE id=?');
        $q->execute([$id]); $report = $q->fetch();
        if (!$report || $report['archived_at'] === null || !in_array($report['status'], ['done','rejected'], true)) {
            throw new InvalidArgumentException('Удалять можно только архивные готовые или отклонённые обращения.');
        }
        $q = $db->prepare('SELECT stored_name FROM attachments WHERE report_id=?');
        $q->execute([$id]); $files = $q->fetchAll(PDO::FETCH_COLUMN);
        // Explicit child deletion also works for older installations without cascades.
        $q = $db->prepare('UPDATE tasks SET source_report_id=NULL WHERE source_report_id=?'); $q->execute([$id]);
        foreach (['attachments','comments','audit_log'] as $table) {
            $q = $db->prepare("DELETE FROM {$table} WHERE report_id=?"); $q->execute([$id]);
        }
        $q = $db->prepare('DELETE FROM reports WHERE id=?'); $q->execute([$id]);
        if ($q->rowCount() !== 1) { throw new RuntimeException('Не удалось удалить обращение.'); }
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    $failedDeletes = 0;
    foreach ($files as $name) {
        if (preg_match('/^[a-f0-9]{48}$/D', $name)) {
            $file = ROOT.'/storage/uploads/'.$name;
            if (is_file($file) && !@unlink($file)) { $failedDeletes++; error_log('BugBoard: orphaned attachment after deletion: '.$name); }
        }
    }
    flash($failedDeletes ? 'error' : 'success', $failedDeletes
        ? 'Обращение удалено, но часть файлов не удалось очистить с диска. Проверьте журнал сервера.'
        : 'Обращение и его вложения удалены.');
    redirect($report['kind'] === 'suggestion' ? 'ideas' : 'reports', ['view'=>'archive']);
}
function action_comment(): never {
    require_manager();
    $id = (int)($_POST['id'] ?? 0); $body = post_string('body', 7000);
    if (mb_len($body) < 2) { throw new InvalidArgumentException('Введите комментарий.'); }
    $q = database()->prepare('SELECT COUNT(*) FROM reports WHERE id=?'); $q->execute([$id]);
    if (!$q->fetchColumn()) { throw new InvalidArgumentException('Репорт не найден.'); }
    $q = database()->prepare('INSERT INTO comments (report_id, author_id, body, created_at) VALUES (?,?,?,?)');
    $now = gmdate('Y-m-d H:i:s');
    $q->execute([$id, user()['id'], $body, $now]);
    $q = database()->prepare('UPDATE reports SET updated_at=? WHERE id=?');
    $q->execute([$now, $id]);
    flash('success', 'Комментарий добавлен.'); redirect('report', ['id'=>$id]);
}
function action_update_user(): never {
    require_admin();
    $id = (int)($_POST['id'] ?? 0); $status = post_string('status', 20); $role = post_string('role', 20);
    if (!in_array($status, ['pending','approved','blocked'], true) || !in_array($role, ['tester','developer','admin'], true)) { throw new InvalidArgumentException('Неверные параметры пользователя.'); }
    $q = database()->prepare('SELECT * FROM users WHERE id=?'); $q->execute([$id]); $old = $q->fetch();
    if (!$old || $old['role'] === 'master') { throw new InvalidArgumentException('Нельзя изменить этот аккаунт.'); }
    if ((int)user()['id'] === $id) { throw new InvalidArgumentException('Нельзя изменить собственную роль или заблокировать себя.'); }
    if (!is_master() && ($role === 'admin' || $old['role'] === 'admin')) { throw new InvalidArgumentException('Назначать и изменять администраторов может только мастер.'); }
    $q = database()->prepare('UPDATE users SET status=?, role=?, verified_at=? WHERE id=?');
    $q->execute([$status, $role, $status === 'approved' ? ($old['verified_at'] ?: gmdate('Y-m-d H:i:s')) : null, $id]);
    flash('success', 'Права пользователя обновлены.'); redirect('users');
}
function action_taxonomy(): never {
    require_admin();
    $kind = post_string('kind', 20); $id = (int)($_POST['id'] ?? 0);
    if (!in_array($kind, ['type','priority'], true)) { throw new InvalidArgumentException('Неправильная категория.'); }
    $name = post_string('name', 90);
    if (mb_len($name) < 2) { throw new InvalidArgumentException('Название слишком короткое.'); }
    $active = isset($_POST['active']) ? 1 : 0;
    $number = filter_var($_POST['number'] ?? 0, FILTER_VALIDATE_INT);
    if ($number === false || $number < -10000 || $number > 10000) { throw new InvalidArgumentException('Неверный порядок или вес.'); }
    if ($kind === 'type') {
        $table = 'report_types'; $col = 'sort_order';
    } else {
        $table = 'priorities'; $col = 'weight';
    }
    $color = post_string('color', 7);
    if ($kind === 'priority' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) { throw new InvalidArgumentException('Цвет должен быть в формате #RRGGBB.'); }
    $db = database();
    if ($id > 0 && !$active) {
        $check = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE active=1 AND id<>?");
        $check->execute([$id]);
        if ((int)$check->fetchColumn() === 0) { throw new InvalidArgumentException('Нельзя отключить последний активный вариант.'); }
    }
    if ($id > 0) {
        $q = $db->prepare("UPDATE {$table} SET name=?, {$col}=?, active=?" . ($kind === 'priority' ? ', color=?' : '') . ' WHERE id=?');
        $args = [$name, $number, $active]; if ($kind === 'priority') { $args[] = $color; } $args[] = $id;
        $q->execute($args);
    } else {
        $q = $db->prepare("INSERT INTO {$table} (name, {$col}, active".($kind === 'priority' ? ', color' : '').') VALUES (?,?,?'.($kind === 'priority' ? ',?' : '').')');
        $args = [$name, $number, $active]; if ($kind === 'priority') { $args[] = $color; }
        $q->execute($args);
    }
    flash('success', 'Справочник обновлён.'); redirect('taxonomy');
}
function action_settings(): never {
    require_admin();
    $name = post_string('site_name', 100); $tagline = post_string('tagline', 160);
    $intro = post_string('intro', 700);
    if (mb_len($name) < 2) { throw new InvalidArgumentException('Название сайта слишком короткое.'); }
    $theme = post_string('default_theme', 10);
    if (!in_array($theme, ['system','light','dark'], true)) { throw new InvalidArgumentException('Некорректная тема.'); }
    $accent = post_string('accent_color', 7);
    if (!preg_match('/^#[0-9a-fA-F]{6}$/D', $accent)) { throw new InvalidArgumentException('Укажите цвет в формате #RRGGBB.'); }
    $db = database();
    foreach (['site_name'=>$name, 'tagline'=>$tagline, 'intro'=>$intro, 'default_theme'=>$theme, 'accent_color'=>$accent] as $key=>$value) {
        save_setting($db, $key, $value);
    }
    if (isset($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $f = $_FILES['logo'];
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 2*1024*1024 || $f['size'] < 1) { throw new InvalidArgumentException('Логотип должен быть изображением до 2 МБ.'); }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!in_array($mime, ['image/png','image/jpeg','image/webp'], true)) { throw new InvalidArgumentException('Для логотипа используйте PNG, JPG или WebP.'); }
        if (@getimagesize($f['tmp_name']) === false) { throw new InvalidArgumentException('Изображение логотипа повреждено.'); }
        $path = ROOT . '/storage/site-logo.bin';
        if (!move_uploaded_file($f['tmp_name'], $path)) { throw new RuntimeException('Не удалось записать логотип.'); }
        @chmod($path, 0600);
        save_setting($db, 'logo_mime', $mime);
    }
    if (!empty($_POST['remove_logo'])) {
        @unlink(ROOT . '/storage/site-logo.bin');
        save_setting($db, 'logo_mime', '');
    }
    flash('success', 'Настройки сохранены.'); redirect('settings');
}
function action_theme(): never {
    $theme = post_string('theme', 10);
    if (!in_array($theme, ['system','light','dark'], true)) { throw new InvalidArgumentException('Неверная тема.'); }
    if (approved()) {
        $q = database()->prepare('UPDATE users SET theme=? WHERE id=?');
        $q->execute([$theme, user()['id']]);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>true, 'theme'=>$theme]); exit;
}
function stream_attachment(): never {
    require_manager();
    $id = (int)($_GET['id'] ?? 0);
    $q = database()->prepare('SELECT * FROM attachments WHERE id=?'); $q->execute([$id]); $a = $q->fetch();
    if (!$a || !preg_match('/^[a-f0-9]{48}$/', $a['stored_name'])) { http_response_code(404); exit('Файл не найден.'); }
    $path = ROOT . '/storage/uploads/' . $a['stored_name'];
    if (!is_file($path)) { http_response_code(404); exit('Файл не найден.'); }
    $inline = !empty($_GET['inline']) && (str_starts_with($a['mime'], 'image/') || str_starts_with($a['mime'], 'video/'));
    header('Content-Type: ' . $a['mime']);
    header('Content-Disposition: '.($inline ? 'inline' : 'attachment').'; filename="file"; filename*=UTF-8\'\''.rawurlencode($a['original_name']));
    header('Cache-Control: private, no-store'); header('Accept-Ranges: bytes');
    $size = filesize($path); $from=0; $to=$size-1;
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] === '' && $m[2] === '') { http_response_code(416); exit; }
        if ($m[1] === '') { $suffix=(int)$m[2]; $from=max(0,$size-$suffix); }
        else { $from=(int)$m[1]; }
        if ($m[2] !== '' && $m[1] !== '') { $to=min($to,(int)$m[2]); }
        if ($from > $to || $from >= $size) { header('Content-Range: bytes */'.$size); http_response_code(416); exit; }
        http_response_code(206); header("Content-Range: bytes {$from}-{$to}/{$size}");
    }
    header('Content-Length: '.($to-$from+1));
    $fp=fopen($path,'rb'); fseek($fp, $from); $left=$to-$from+1;
    while ($left > 0 && !feof($fp)) { $chunk=fread($fp, min(1048576,$left)); if ($chunk === false || $chunk === '') { break; } echo $chunk; $left-=strlen($chunk); if (connection_aborted()) { break; } }
    fclose($fp); exit;
}
function stream_logo(): never {
    $path = ROOT . '/storage/site-logo.bin';
    $mime = setting('logo_mime');
    if (!is_file($path) || !in_array($mime, ['image/jpeg','image/png','image/webp'], true)) { http_response_code(404); exit; }
    header('Content-Type: '.$mime); header('Cache-Control: no-store');
    readfile($path); exit;
}

function stream_alerts(): never {
    require_manager();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    $since = max(0, (int)($_GET['since'] ?? 0));
    $latest = (int)database()->query("SELECT COALESCE(MAX(id),0) FROM reports WHERE kind='bug'")->fetchColumn();
    $items=[];
    if ($since > 0 && $latest > $since) {
        $q=database()->prepare("SELECT id,title FROM reports WHERE kind='bug' AND id>? ORDER BY id DESC LIMIT 5");
        $q->execute([$since]);
        foreach ($q->fetchAll() as $r) { $items[]=['id'=>(int)$r['id'],'title'=>$r['title'],'url'=>url('report',['id'=>$r['id']])]; }
    }
    echo json_encode(['latest'=>$latest, 'items'=>$items], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
function action_task_save(): never {
    require_manager();
    $db=database(); $id=(int)($_POST['id'] ?? 0);
    $title=post_string('title',200); $description=post_string('description',30000);
    $status=post_string('status',20); $priority=post_string('priority',15);
    $assigned=(int)($_POST['assigned_to'] ?? 0);
    $due=post_string('due_at',10);
    if (mb_len($title)<3) { throw new InvalidArgumentException('Название задачи должно содержать минимум 3 символа.'); }
    if (!isset(task_statuses()[$status]) || !isset(task_priorities()[$priority])) { throw new InvalidArgumentException('Неизвестный статус или приоритет задачи.'); }
    if ($due !== '') {
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$due);
        if (!$date || $date->format('Y-m-d') !== $due) { throw new InvalidArgumentException('Некорректный срок задачи.'); }
    }
    if ($assigned > 0) {
        $q=$db->prepare("SELECT COUNT(*) FROM users WHERE id=? AND status='approved' AND role IN ('master','admin','developer')");
        $q->execute([$assigned]); if (!$q->fetchColumn()) { throw new InvalidArgumentException('Выберите существующего исполнителя.'); }
    }
    $now=gmdate('Y-m-d H:i:s');
    if ($id > 0) {
        $q=$db->prepare('SELECT id FROM tasks WHERE id=?'); $q->execute([$id]);
        if (!$q->fetch()) { throw new InvalidArgumentException('Задача не найдена.'); }
        $q=$db->prepare('UPDATE tasks SET title=?,description=?,status=?,priority=?,assigned_to=?,due_at=?,updated_at=? WHERE id=?');
        $q->execute([$title,$description,$status,$priority,$assigned?:null,$due?:null,$now,$id]);
    } else {
        $q=$db->prepare('INSERT INTO tasks (title,description,status,priority,assigned_to,created_by,due_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)');
        $q->execute([$title,$description,$status,$priority,$assigned?:null,(int)user()['id'],$due?:null,$now,$now]);
        $id=(int)$db->lastInsertId();
    }
    flash('success', 'Задача сохранена.'); redirect('task',['id'=>$id]);
}
function action_task_move(): never {
    require_manager();
    $id=(int)($_POST['id'] ?? 0); $status=post_string('status',20);
    if ($id <= 0 || !isset(task_statuses()[$status])) { throw new InvalidArgumentException('Недопустимая задача или колонка.'); }
    $q=database()->prepare('UPDATE tasks SET status=?,updated_at=? WHERE id=?');
    $q->execute([$status,gmdate('Y-m-d H:i:s'),$id]);
    if (!$q->rowCount()) {
        $q=database()->prepare('SELECT COUNT(*) FROM tasks WHERE id=?'); $q->execute([$id]);
        if (!$q->fetchColumn()) { throw new InvalidArgumentException('Задача не найдена.'); }
    }
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store'); echo json_encode(['ok'=>true]); exit;
    }
    redirect('tasks');
}
function action_task_delete(): never {
    require_manager();
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0 || ($_POST['confirm_delete'] ?? '') !== '1') {
        throw new InvalidArgumentException('Подтвердите удаление задачи.');
    }
    $stmt = database()->prepare('DELETE FROM tasks WHERE id=?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() !== 1) { throw new InvalidArgumentException('Задача не найдена или уже удалена.'); }
    // We only remove the task. Linked bug/suggestion, comments and attachments survive.
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok'=>true,'id'=>$id]); exit;
    }
    flash('success', 'Задача удалена.');
    redirect('tasks');
}
function action_task_from_report(): never {
    require_manager();
    $rid=(int)($_POST['report_id'] ?? 0);
    $q=database()->prepare('SELECT id,title,description,kind FROM reports WHERE id=?'); $q->execute([$rid]);
    $r=$q->fetch(); if (!$r) { throw new InvalidArgumentException('Исходная карточка не найдена.'); }
    // One task per source card; repeated clicks open the existing task.
    $q=database()->prepare('SELECT id FROM tasks WHERE source_report_id=? ORDER BY id LIMIT 1'); $q->execute([$rid]);
    $existing=$q->fetchColumn(); if ($existing) { redirect('task',['id'=>(int)$existing]); }
    $now=gmdate('Y-m-d H:i:s');
    $q=database()->prepare('INSERT INTO tasks (title,description,status,priority,created_by,source_report_id,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)');
    $newTitle = ($r['kind']==='suggestion'?'Идея: ':'Баг: ').$r['title'];
    $newTitle = function_exists('mb_substr') ? mb_substr($newTitle,0,200,'UTF-8') : implode('',array_slice(preg_split('//u',$newTitle,-1,PREG_SPLIT_NO_EMPTY) ?: [],0,200));
    $q->execute([$newTitle,$r['description'],'backlog','normal',(int)user()['id'],$rid,$now,$now]);
    flash('success', 'Карточка скопирована в задачи.'); redirect('task',['id'=>(int)database()->lastInsertId()]);
}
