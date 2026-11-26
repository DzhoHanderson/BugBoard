# BugBoard v1.5 — обновление уже работающего сайта

Добавлено: просмотр фото/видео в модальном плеере; звуковые уведомления о новых багах;
отдельный поток предложений по улучшению; задачи/канбан с переносом карточек репортов;
анимации, поддерживающие `prefers-reduced-motion`.

## Важно перед началом

- Это **PATCH**, а не чистая переустановка. Данные SQLite и файлы в `storage` не трогаем.
- Для существующего `bugs.stattrak.fun` с Ubuntu + Nginx → Caddy → PHP в Docker используй PATCH.
- PATCH **не содержит** `docker-compose.yml`, `.env`, `Dockerfile`, `deploy/Caddyfile` и `storage`.
- Подходит для уже установленного BugBoard v1.4 (и v1.3 при наличии чистых маршрутов).
- PHP 8.2+ и расширение `pdo_sqlite` или `pdo_mysql` обязательны; SQLite как прежде подходит по умолчанию.

## 1. Передай PATCH с Windows на VPS

В PowerShell на своём компьютере (замени `<VPS_IP>` на настоящий адрес сервера):

```powershell
scp "$env:USERPROFILE\Downloads\BugBoard_v1.5_PATCH.zip" root@<VPS_IP>:/tmp/bugboard-v15.zip
```

Затем подключись к VPS по SSH и выполни:

```bash
cd /var/www/Bugs
sudo tar -czf /root/bugboard-code-before-v15.tar.gz index.php app assets
```

## 2. Резервная копия действующей SQLite

Убедись, что файл существует (можно пропустить этот пункт при MySQL):

```bash
sudo docker exec bugboard-web-1 ls -lh /var/www/html/storage/database/bugboard.sqlite
```

Создай **согласованную копию** с помощью SQLite `VACUUM INTO` (внутри контейнера установлен драйвер SQLite):

```bash
sudo docker exec bugboard-web-1 php -r '
$source="/var/www/html/storage/database/bugboard.sqlite";
$target="/var/www/html/storage/database/backup-before-v15.sqlite";
if (!is_file($source) || is_file($target)) { exit(1); }
$db=new PDO("sqlite:".$source);
$db->exec("VACUUM INTO ".$db->quote($target));
echo "Копия базы создана\n";
'
```

Вынеси её из контейнера:

```bash
sudo docker cp bugboard-web-1:/var/www/html/storage/database/backup-before-v15.sqlite /root/bugboard-backup-before-v15.sqlite
```

Не используй обычный `cp` живой базы в режиме WAL как единственную резервную копию.
Если `backup-before-v15.sqlite` уже существует, не перезаписывай его: используй другое имя в команде.

## 3. Установи PATCH

```bash
cd /var/www/Bugs
sudo unzip -oq /tmp/bugboard-v15.zip -d /var/www/Bugs
sudo php -l app/bootstrap.php
sudo php -l app/actions.php
sudo php -l app/views.php
sudo php -l app/features.php
sudo docker compose config --quiet
sudo docker compose up -d --build --no-deps web
```

Последняя команда пересобирает и обновляет **только PHP-контейнер BugBoard**. Не выполняй `docker compose down -v`.
Caddy/Nginx, `stattrak.fun`, `support.stattrak.fun` и прочие Docker-проекты не требуют изменения.

**Миграция SQLite/MySQL v1.5 запускается автоматически** при первом запросе к BugBoard:
добавляется `reports.kind` (`bug` для старых репортов) и таблица `tasks`.
Вручную SQL запускать не нужно.

## 4. Проверка

```bash
sudo docker compose ps
curl -I https://bugs.stattrak.fun/assets/features.js
curl -I https://bugs.stattrak.fun/suggest
curl -I https://bugs.stattrak.fun/tasks
```

Ожидается `200` на JS и `/suggest`; на `/tasks` без входа разрешён `303` на `/login`.

В браузере после `Ctrl + F5`:

1. `/suggest`: отправить тестовое предложение с файлом.
2. `/ideas`: увидеть предложение в отдельном разделе панели.
3. `/tasks`: создать задачу, переместить в другую колонку, открыть и изменить исполнителя.
4. `/report?id=...`: создать связанную задачу из бага/предложения и открыть вложения в плеере.
5. В панели нажать значок `♪`, чтобы разрешить звук; отправить новый баг в другом браузере, не закрывая панель (проверка через ~20 с).
6. Проверить светлую/тёмную тему и основные страницы.

Срабатывание звука зависит от ограничений браузера: требуется жест пользователя на странице (нажатие), браузер может блокировать звук в фоне или заглушённых вкладках. Уведомления действуют **пока открыта панель** — это не push-уведомления после закрытия браузера.

## Если нужно откатиться

Восстановить предыдущий код:

```bash
cd /var/www/Bugs
sudo tar -xzf /root/bugboard-code-before-v15.tar.gz -C /var/www/Bugs
sudo docker compose up -d --build --no-deps web
```

Добавленные столбец `reports.kind` и таблица `tasks` остаются в базе и не мешают старому коду.
Это **откат кода**, не восстановление БД. При необходимости восстановления базы сперва сохрани текущую и восстанови backup по процедуре SQLite с остановкой записей.

## Встроенные ограничения v1.5

- Доска показывает до 600 последних задач; старые задачи остаются в базе.
- Звук проверяет новые баги каждые 20 с и требует разрешения через нажатие; push-уведомлений вне открытой панели нет.
- Перетаскивание перемещает карточку между статусами. Редактирование на мобильных доступно через карточку задачи.
- Создание связанной задачи из бага или предложения не дублирует уже существующую задачу, а открывает её.
