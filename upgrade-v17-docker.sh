#!/usr/bin/env bash
# Safe update for an existing Docker + SQLite BugBoard install.
# Usage: sudo bash upgrade-v17-docker.sh /var/www/Bugs
set -euo pipefail

SOURCE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
TARGET="${1:-}"
if [[ -z "$TARGET" || "$TARGET" != /* || "$TARGET" == / || "$TARGET" == /var/www ]]; then
  echo 'STOP: укажите абсолютный путь к каталогу BugBoard (например, /var/www/Bugs).' >&2
  exit 1
fi
if [[ $(id -u) -ne 0 ]]; then echo 'STOP: запустите через sudo.' >&2; exit 1; fi
if [[ ! -f "$TARGET/docker-compose.yml" || ! -f "$TARGET/index.php" || ! -d "$TARGET/app" ]]; then
  echo 'STOP: в указанном каталоге не найден установленный BugBoard.' >&2
  exit 1
fi
for tool in php docker tar; do
  if ! command -v "$tool" >/dev/null 2>&1; then echo "STOP: нет команды $tool" >&2; exit 1; fi
done
FILES=(
  index.php app/bootstrap.php app/actions.php app/views.php
  app/schema_sqlite.sql app/schema_mysql.sql app/feature_views.php
  assets/features.js assets/style.css
)
for file in "${FILES[@]}"; do
  if [[ ! -f "$SOURCE/$file" ]]; then echo "STOP: в обновлении отсутствует $file" >&2; exit 1; fi
done
for file in index.php app/bootstrap.php app/actions.php app/views.php app/feature_views.php; do
  php -l "$SOURCE/$file" >/dev/null || { echo "STOP: ошибка PHP в $file" >&2; exit 1; }
done
cd "$TARGET"
docker compose config --quiet
CONTAINER="$(docker compose ps -q web)"
if [[ -z "$CONTAINER" ]]; then echo 'STOP: сервис web не запущен.' >&2; exit 1; fi
DB_DRIVER="$(docker exec "$CONTAINER" php -r '$c=require "/var/www/html/storage/config.php"; echo ($c["db_driver"]??"mysql");')"
if [[ "$DB_DRIVER" != sqlite ]]; then
  echo 'STOP: этот автоматический скрипт рассчитан на SQLite. Сначала сделайте резервную копию MySQL и следуйте UPGRADE_1.7.md.' >&2
  exit 1
fi

install -d -m 700 /root/bugboard-v17-backups
BACKUP="$(mktemp -d /root/bugboard-v17-backups/backup-XXXXXXXX)"
mkdir -p "$BACKUP/code"
for file in "${FILES[@]}"; do
  if [[ -f "$TARGET/$file" ]]; then
    mkdir -p "$BACKUP/code/$(dirname "$file")"
    cp -a "$TARGET/$file" "$BACKUP/code/$file"
  fi
done
SNAPSHOT="bugboard-before-v17-$(date -u +%Y%m%d-%H%M%S)-$RANDOM.sqlite"
docker exec -u www-data -e "BB_SNAPSHOT=$SNAPSHOT" "$CONTAINER" php -r '
  $n=getenv("BB_SNAPSHOT");
  if (!preg_match("/^bugboard-before-v17-[0-9]{8}-[0-9]{6}-[0-9]+\\.sqlite$/D",$n)) exit(2);
  $db=new PDO("sqlite:/var/www/html/storage/database/bugboard.sqlite");
  $db->exec("VACUUM INTO ".$db->quote("/var/www/html/storage/database/".$n));
'
docker cp "$CONTAINER:/var/www/html/storage/database/$SNAPSHOT" "$BACKUP/bugboard.sqlite"
if [[ ! -s "$BACKUP/bugboard.sqlite" ]]; then echo 'STOP: резервная копия SQLite пуста.' >&2; exit 1; fi
echo "Резервная копия кода и БД: $BACKUP"

for file in "${FILES[@]}"; do
  mkdir -p "$TARGET/$(dirname "$file")"
  cp -a "$SOURCE/$file" "$TARGET/$file"
done
for file in index.php app/bootstrap.php app/actions.php app/views.php app/feature_views.php; do
  php -l "$TARGET/$file" >/dev/null
done
docker compose up -d --build --no-deps web
echo 'BugBoard обновлён. Проверяйте /reports, /reports?view=archive, /users и уведомления.'
echo 'Другие сервисы Docker, Nginx и основной сайт не изменялись.'
