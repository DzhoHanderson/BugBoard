<?php
declare(strict_types=1);
if (!defined('BUGBOARD_BOOT')) { http_response_code(403); exit; }

function task_assignees(): array {
    return database()->query("SELECT id, display_name AS name FROM users WHERE status='approved' AND role IN ('master','admin','developer') ORDER BY display_name")->fetchAll();
}
function task_priority_badge(string $priority): string {
    return '<span class="task-priority task-priority-'.e($priority).'">'.h(task_priorities()[$priority] ?? $priority).'</span>';
}
function page_tasks(): void {
    $db = database();
    $rows=$db->query("SELECT t.*, u.display_name AS assignee_name, r.title AS source_title, r.kind AS source_kind
        FROM tasks t LEFT JOIN users u ON u.id=t.assigned_to
        LEFT JOIN reports r ON r.id=t.source_report_id
        ORDER BY t.position, t.created_at DESC, t.id DESC LIMIT 600")->fetchAll();
    $columns=[];
    foreach (task_statuses() as $key=>$label) { $columns[$key]=[]; }
    foreach ($rows as $task) { if (isset($columns[$task['status']])) { $columns[$task['status']][]=$task; } }
    layout_start('Доска задач','tasks',true);
    ?>
    <div class="page-heading kanban-page-title"><div><span class="eyebrow mini">РАБОЧЕЕ ПРОСТРАНСТВО</span><h1>Доска задач <span class="count-heading"><?= count($rows) ?></span></h1><p class="muted">Перетаскивайте задачи между колонками мышью или пальцем. Для точного переноса используйте меню «Колонка» на карточке.</p></div><a class="btn btn-outline" href="<?= e(url('ideas')) ?>">✦ Посмотреть предложения</a></div>
    <details class="card task-creator" id="new-task"><summary><span>＋</span> Создать новую задачу</summary>
       <form method="post" action="<?= e(url('home')) ?>" class="form-stack"><?= csrf_input() ?><input type="hidden" name="action" value="task_save">
         <div class="form-row"><label>Название задачи <span class="required">*</span><input name="title" required minlength="3" maxlength="200" placeholder="Например, добавить поиск по обращениям"></label><label>Приоритет<select name="priority"><?php foreach(task_priorities() as $k=>$v): ?><option value="<?= e($k) ?>" <?= $k==='normal'?'selected':'' ?>><?= h($v) ?></option><?php endforeach; ?></select></label></div>
         <label>Описание<textarea name="description" rows="3" maxlength="30000" placeholder="Что требуется реализовать и как проверить выполнение"></textarea></label>
         <div class="form-row"><label>Исполнитель<select name="assigned_to"><option value="0">Пока не назначен</option><?= form_select_options(task_assignees()) ?></select></label><label>Срок<input type="date" name="due_at"></label></div>
         <input type="hidden" name="status" value="backlog"><button class="btn btn-primary" type="submit">Создать задачу →</button>
       </form>
    </details>
    <div class="kanban-board" data-board data-action="<?= e(url('home')) ?>" data-csrf="<?= e(csrf_token()) ?>">
      <?php foreach (task_statuses() as $status=>$label): ?>
       <section class="kanban-column" data-column="<?= e($status) ?>" aria-label="<?= h($label) ?>">
        <header class="kanban-heading"><span class="kanban-marker marker-<?= e($status) ?>"></span><h2><?= h($label) ?></h2><span class="kanban-count"><?= count($columns[$status]) ?></span></header>
        <div class="kanban-cards" data-drop-target="<?= e($status) ?>">
         <?php foreach ($columns[$status] as $task): ?>
          <article class="kanban-card" draggable="true" data-task-id="<?= (int)$task['id'] ?>">
            <div class="kanban-card-top"><span class="report-code">TASK-<?= str_pad((string)$task['id'],4,'0',STR_PAD_LEFT) ?></span><div class="kanban-card-tools"><?= task_priority_badge($task['priority']) ?><button type="button" class="kanban-drag-handle" data-touch-drag aria-label="Перетащить задачу TASK-<?= (int)$task['id'] ?>" title="Перетащить задачу">⠿</button><button type="button" class="kanban-delete" data-task-delete aria-label="Удалить задачу TASK-<?= (int)$task['id'] ?>" title="Удалить задачу">×</button></div></div>
            <a class="kanban-card-title" href="<?= e(url('task',['id'=>$task['id']])) ?>"><?= h($task['title']) ?></a>
            <?php if ($task['description']): ?><p><?= h($task['description']) ?></p><?php endif; ?>
            <?php if ($task['source_report_id']): ?><a class="task-source" href="<?= e(url('report',['id'=>$task['source_report_id']])) ?>">↗ Из <?= ($task['source_kind']??'bug')==='suggestion'?'предложения':'бага' ?> <?= h(report_ref($task['source_report_id'])) ?></a><?php endif; ?>
            <div class="kanban-card-foot"><span><?= $task['assignee_name']?'◉ '.h($task['assignee_name']):'Не назначена' ?></span><?php if ($task['due_at']): ?><time datetime="<?= h($task['due_at']) ?>">◷ <?= h($task['due_at']) ?></time><?php endif; ?></div>
            <label class="kanban-move-label">Колонка <select class="kanban-move-select" data-move-select aria-label="Переместить TASK-<?= (int)$task['id'] ?> в колонку">
              <?php foreach (task_statuses() as $key=>$name): ?><option value="<?= e($key) ?>" <?= $key === $status ? 'selected' : '' ?>><?= h($name) ?></option><?php endforeach; ?>
            </select></label>
          </article>
         <?php endforeach; ?>
         <?php if (!$columns[$status]): ?><p class="kanban-empty">Перетащите сюда задачу</p><?php endif; ?>
        </div>
       </section>
      <?php endforeach; ?>
    </div>
    <p class="muted kanban-note">На телефоне перетяните карточку за значок ⠿ или выберите колонку в её меню. Доска показывает последние 600 задач.</p>
    <?php layout_end(true);
}
function page_task(): void {
    $id=(int)($_GET['id']??0);
    $q=database()->prepare("SELECT t.*, u.display_name AS created_by_name, r.title AS source_title, r.kind AS source_kind
        FROM tasks t LEFT JOIN users u ON u.id=t.created_by LEFT JOIN reports r ON r.id=t.source_report_id WHERE t.id=?");
    $q->execute([$id]); $task=$q->fetch();
    if (!$task) { http_response_code(404); render_error('Задача не найдена.'); return; }
    layout_start('Задача TASK-'.$id,'tasks',true);
    ?>
    <div class="report-top"><a class="back-link" href="<?= e(url('tasks')) ?>">← К доске задач</a><div class="report-top-line"><span class="report-code">TASK-<?= str_pad((string)$id,4,'0',STR_PAD_LEFT) ?></span><?= task_priority_badge($task['priority']) ?></div><h1><?= h($task['title']) ?></h1><p class="muted">Создана <?= fmt_date($task['created_at']) ?><?= $task['created_by_name']?' · '.h($task['created_by_name']):'' ?></p></div>
    <div class="detail-layout"><div class="detail-main"><section class="card detail-card"><h2>Редактирование задачи</h2>
    <form class="form-stack" action="<?= e(url('home')) ?>" method="post"><?= csrf_input() ?><input type="hidden" name="action" value="task_save"><input type="hidden" name="id" value="<?= $id ?>">
       <label>Название<input name="title" value="<?= h($task['title']) ?>" required minlength="3" maxlength="200"></label>
       <label>Описание<textarea name="description" rows="9" maxlength="30000" placeholder="Подробности задачи, условия и критерии готовности"><?= h($task['description']) ?></textarea></label>
       <div class="form-row"><label>Статус<select name="status"><?php foreach(task_statuses() as $key=>$label): ?><option value="<?= e($key) ?>" <?= $task['status']===$key?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
       <label>Приоритет<select name="priority"><?php foreach(task_priorities() as $key=>$label): ?><option value="<?= e($key) ?>" <?= $task['priority']===$key?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select></label></div>
       <div class="form-row"><label>Исполнитель<select name="assigned_to"><option value="0">Не назначен</option><?= form_select_options(task_assignees(), $task['assigned_to']) ?></select></label><label>Дедлайн<input type="date" name="due_at" value="<?= h($task['due_at']) ?>"></label></div>
       <button type="submit" class="btn btn-primary">Сохранить изменения</button>
    </form>
    <details class="task-delete-zone"><summary>Удалить задачу</summary>
      <p class="muted">Удаление необратимо. Связанный баг или предложение останутся в системе.</p>
      <form method="post" action="<?= e(url('home')) ?>" class="task-delete-form">
        <?= csrf_input() ?><input type="hidden" name="action" value="task_delete"><input type="hidden" name="id" value="<?= $id ?>">
        <label><input type="checkbox" name="confirm_delete" value="1" required> Подтверждаю удаление TASK-<?= $id ?></label>
        <button class="btn btn-danger" type="submit">Удалить задачу навсегда</button>
      </form>
    </details></section></div>
    <aside class="detail-side"><section class="card detail-card"><h2>Связи и история</h2>
     <?php if ($task['source_report_id']): ?><p class="muted">Карточка создана из <?= ($task['source_kind']??'bug')==='suggestion'?'предложения':'репорта' ?>:</p><a class="btn btn-outline btn-wide" href="<?= e(url('report',['id'=>$task['source_report_id']])) ?>">↗ <?= h(report_ref($task['source_report_id'])) ?> · <?= h($task['source_title']??'Исходная карточка') ?></a><?php else: ?><p class="muted">Задача создана вручную. Она не привязана к багу или предложению.</p><?php endif; ?>
     <div class="meta-line"><span>Создана</span><strong><?= fmt_date($task['created_at']) ?></strong></div><div class="meta-line"><span>Обновлена</span><strong><?= fmt_date($task['updated_at']) ?></strong></div>
    </section></aside></div>
    <?php layout_end(true);
}
