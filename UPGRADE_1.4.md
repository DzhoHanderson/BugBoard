# Обновление BugBoard v1.3 → v1.4 на bugs.stattrak.fun

**Применять только после резервного копирования.** На сервере исходники находятся в `/var/www/Bugs`; продакшен запускается через `docker compose` с `bugboard-web-1` и `bugboard-caddy-1`. Основные сайты stattrak.fun и support.stattrak.fun менять не требуется.

## 1. Проверить проект и сохранить конфигурации

```bash
cd /var/www/Bugs
sudo docker compose ps
sudo tar -czf /root/bugboard-code-before-1.4.tar.gz app assets index.php install.php Dockerfile docker-compose.yml docker-compose.override.yml .env deploy 2>/dev/null
sudo docker volume inspect bugboard_bugboard_storage --format '{{ .Mountpoint }}'
```

Для создания полной копии данных остановите на время резервного копирования приём новых репортов либо используйте согласованный снапшот/SQLite Backup API. Не копируйте работающую SQLite WAL-базу в виде одного файла `bugboard.sqlite` без `-wal`/`-shm`.

## 2. Залить PATCH-архив

С компьютера: `scp BugBoard_v1.4_PATCH.zip root@IP_СЕРВЕРА:/tmp/bugboard-patch.zip`

```bash
cd /var/www/Bugs
sudo unzip -o /tmp/bugboard-patch.zip -d /var/www/Bugs
```

PATCH не содержит `.env`, `docker-compose.yml`, `Dockerfile`, `deploy/`, `storage/`. Тома, пароли и контейнеры других сайтов сохраняются.

## 3. Пересобрать только веб-контейнер

```bash
cd /var/www/Bugs
sudo docker compose config --quiet
sudo docker compose up -d --build --no-deps web
```

Если внешний Nginx завершает HTTPS и Caddy передаёт PHP обычный HTTP, добавьте `BUGBOARD_PUBLIC_HTTPS: "1"` в секцию `services.web.environment` существующего `docker-compose.override.yml`, **не удаляя** секцию `services.caddy` и его volumes. Затем `sudo docker compose up -d --no-deps web`.

## 4. Проверить

```bash
curl -I https://bugs.stattrak.fun/
curl -I https://bugs.stattrak.fun/dashboard
curl -I https://bugs.stattrak.fun/assets/theme-init.js?v=1.4.0
curl -I https://stattrak.fun/
```

Для `/dashboard` неавторизованному посетителю допустимо перенаправление на `/login`. Если получаете 404, проверьте `Caddyfile` — ему нужны clean URL routes к index.php, и он должен видеть этот файл в своём файловом дереве.

## Проверить сохранение входа

После обновления выйдите и войдите снова с отмеченной галочкой «Оставаться в системе 30 дней». Закройте браузер и снова откройте `https://bugs.stattrak.fun/dashboard`. **Новые** постоянные cookie появляются при входе, не задним числом для старых сессий.
