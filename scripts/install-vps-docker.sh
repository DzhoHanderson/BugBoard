#!/usr/bin/env bash
# BugBoard v1.2 — SQLite default. Optional --mysql starts a MySQL service.
set -euo pipefail
umask 077
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

mode='sqlite'
case "${1:-}" in
  '') ;;
  --mysql) mode='mysql' ;;
  --sqlite) ;;
  *) echo 'Использование: sudo bash scripts/install-vps-docker.sh [--sqlite|--mysql]' >&2; exit 1 ;;
esac
for executable in docker openssl; do
  if ! command -v "$executable" >/dev/null 2>&1; then
    echo "Ошибка: требуется $executable. См. README.md." >&2
    exit 1
  fi
done
if ! docker compose version >/dev/null 2>&1; then
  echo 'Ошибка: Docker Compose v2 не установлен или нет доступа к Docker.' >&2
  exit 1
fi

if [[ ! -e .env ]]; then
  if [[ -n "${SITE_ADDRESS:-}" ]]; then
    site="$SITE_ADDRESS"
  elif [[ -t 0 ]]; then
    read -r -p 'Домен (bugs.example.com), либо Enter для временного HTTP по IP: ' site
    site="${site:-:80}"
  else
    site=':80'
  fi
  if [[ "$site" != ':80' && ! "$site" =~ ^[a-zA-Z0-9][a-zA-Z0-9.-]*\.[a-zA-Z]{2,}$ ]]; then
    echo 'Ошибка: укажите домен или оставьте пустым для HTTP по IP.' >&2
    exit 1
  fi
  printf 'SITE_ADDRESS=%s\n' "$site" > .env
  chmod 600 .env
  echo 'Создан .env с адресом сайта.'
else
  echo 'Найден существующий .env — настройки не перезаписываются.'
fi

compose=(-f docker-compose.yml)
if [[ "$mode" == 'mysql' ]]; then
  compose+=(-f docker-compose.mysql.yml)
  mkdir -p deploy/secrets
  for secret in mysql_root_password mysql_password; do
    if [[ ! -s "deploy/secrets/$secret" ]]; then
      if [[ -e "deploy/secrets/$secret" ]]; then
        echo "Ошибка: deploy/secrets/$secret пуст." >&2; exit 1
      fi
      openssl rand -hex 32 > "deploy/secrets/$secret"
      chmod 600 "deploy/secrets/$secret"
      echo "Сгенерирован пароль: deploy/secrets/$secret"
    fi
  done
fi

docker compose "${compose[@]}" config --quiet
docker compose "${compose[@]}" up -d --build
printf '\nBugBoard запущен (%s).\n' "$mode"
site="$(sed -n 's/^SITE_ADDRESS=//p' .env | tail -1)"
if [[ "$site" == ':80' ]]; then
  echo 'Откройте http://IP_ВАШЕГО_СЕРВЕРА/install.php (временно без HTTPS).'
  echo 'Для HTTPS настройте DNS, замените SITE_ADDRESS в .env и перезапустите Docker Compose.'
else
  echo "Домен $site должен указывать на VPS, порты 80/443 — доступны."
  echo "Откройте https://$site/install.php (Caddy настроит HTTPS)."
fi
if [[ "$mode" == 'mysql' ]]; then
  cat <<'TXT'
Выберите MySQL в веб-установщике: сервер=db, порт=3306, база=bugboard, пользователь=bugboard.
Пароль: sudo cat deploy/secrets/mysql_password
При обновлениях используйте оба Compose-файла (см. README).
TXT
else
  cat <<'TXT'
Выберите SQLite (по умолчанию), нажмите «Создать базу» и создайте мастер-аккаунт.
MySQL НЕ требуется; база сохранится в постоянном Docker-томе storage.
TXT
fi
cat <<'TXT'
Управление: docker compose ps; docker compose logs --tail=100
ВАЖНО: не выполняйте docker compose down -v — потеряете базу и вложения!
TXT
