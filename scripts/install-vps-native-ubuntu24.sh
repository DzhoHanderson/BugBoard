#!/usr/bin/env bash
# BugBoard v1.2 — clean Ubuntu 24.04 VPS: SQLite default, optional --mysql.
set -euo pipefail
umask 077
SOURCE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEST='/var/www/bugboard'
CONF='/etc/nginx/sites-available/bugboard.conf'
CREDENTIALS='/root/bugboard-install-credentials.txt'

if [[ "${EUID:-$(id -u)}" -ne 0 ]]; then
  echo 'Запустите от root: sudo bash scripts/install-vps-native-ubuntu24.sh ДОМЕН [--mysql]' >&2
  exit 1
fi
if [[ ! -r /etc/os-release ]]; then echo 'Не удалось определить ОС.' >&2; exit 1; fi
. /etc/os-release
if [[ "$ID" != 'ubuntu' || "$VERSION_ID" != '24.04' ]]; then
  echo 'Установщик поддерживает только Ubuntu 24.04. Используйте Docker или ручную установку.' >&2
  exit 1
fi
site="${1:-}"
if [[ -z "$site" && -t 0 ]]; then read -r -p 'Домен или IP сервера: ' site; fi
if [[ -z "$site" || ! "$site" =~ ^[a-zA-Z0-9][a-zA-Z0-9.-]*$ || "$site" == *..* ]]; then
  echo 'Укажите корректный домен или IP.' >&2; exit 1
fi
mode="${2:---sqlite}"
if [[ "$mode" != '--sqlite' && "$mode" != '--mysql' ]]; then
  echo 'Использование: sudo bash scripts/install-vps-native-ubuntu24.sh ДОМЕН [--sqlite|--mysql]' >&2
  exit 1
fi
if [[ -e "$DEST/index.php" || -e "$DEST/storage/config.php" || -e "$CONF" || -e "$CREDENTIALS" ]]; then
  echo "Найдена существующая установка ($DEST или $CONF). Для сохранности данных скрипт прекращает работу." >&2
  exit 1
fi
if [[ "$(readlink -f "$SOURCE")" == "$(readlink -m "$DEST")" ]]; then
  echo "Распакуйте ZIP во временный каталог, а не в $DEST." >&2; exit 1
fi

export DEBIAN_FRONTEND=noninteractive
apt-get update
packages=(nginx php-fpm php-cli php-sqlite3 php-mbstring php-xml openssl)
if [[ "$mode" == '--mysql' ]]; then packages+=(mysql-server php-mysql); fi
apt-get install -y "${packages[@]}"
php_version="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
if ! php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'; then
  echo 'На сервере PHP ниже версии 8.2.' >&2; exit 1
fi
if [[ ! -f "/etc/php/$php_version/fpm/php.ini" ]]; then
  echo 'PHP-FPM выбранной версии не найден.' >&2; exit 1
fi
systemctl enable --now nginx "php${php_version}-fpm"

if [[ "$mode" == '--mysql' ]]; then
  systemctl enable --now mysql
  if [[ "$(mysql -N -B -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='bugboard'")" != '0' ]]; then
    echo 'База bugboard уже существует; установка прервана.' >&2; exit 1
  fi
  db_user="bb_$(openssl rand -hex 5)"
  db_password="$(openssl rand -hex 32)"
  cat > "$CREDENTIALS" <<TXT
BugBoard: данные для веб-установщика (удалите файл после установки)
Сервер: localhost
Порт: 3306
База: bugboard
Пользователь: $db_user
Пароль: $db_password
TXT
  chmod 600 "$CREDENTIALS"
  mysql <<SQL
CREATE DATABASE \`bugboard\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '$db_user'@'localhost' IDENTIFIED BY '$db_password';
GRANT ALL PRIVILEGES ON \`bugboard\`.* TO '$db_user'@'localhost';
SQL
fi

mkdir -p "$DEST/app" "$DEST/assets" "$DEST/storage/uploads" "$DEST/storage/database"
cp "$SOURCE/index.php" "$SOURCE/install.php" "$SOURCE/.htaccess" "$DEST/"
cp -a "$SOURCE/app/." "$DEST/app/"
cp -a "$SOURCE/assets/." "$DEST/assets/"
for dir in storage storage/uploads storage/database; do
  cp "$SOURCE/$dir/.htaccess" "$DEST/$dir/.htaccess"
done
chown -R root:root "$DEST"
find "$DEST" -type f -exec chmod 644 {} +
find "$DEST" -type d -exec chmod 755 {} +
chown -R www-data:www-data "$DEST/storage"
chmod 750 "$DEST/storage" "$DEST/storage/uploads" "$DEST/storage/database"

cat > "/etc/php/$php_version/fpm/conf.d/99-bugboard.ini" <<'INI'
upload_max_filesize = 100M
post_max_size = 310M
max_file_uploads = 10
max_input_time = 600
max_execution_time = 120
INI
systemctl restart "php${php_version}-fpm"
sed -e "s/__DOMAIN__/$site/g" -e "s/__PHP_VERSION__/$php_version/g" \
  "$SOURCE/deploy/nginx/bugboard.conf.example" > "$CONF"
ln -s "$CONF" /etc/nginx/sites-enabled/bugboard.conf
nginx -t
systemctl reload nginx

printf '\nBugBoard подготовлен (%s).\n' "$mode"
printf 'Откройте http://%s/install.php и завершите установку.\n' "$site"
if [[ "$mode" == '--sqlite' ]]; then
  echo 'Выберите SQLite и создайте мастер-аккаунт. Ни пароль, ни сервер БД не нужны.'
else
  echo "Выберите MySQL, данные: sudo cat $CREDENTIALS"
  echo "После установки удалите $CREDENTIALS"
fi
cat <<'TXT'
Для публичного домена настройте DNS, порты 80/443 и HTTPS:
  sudo apt install certbot python3-certbot-nginx
  sudo certbot --nginx -d ВАШ_ДОМЕН
Храните бэкапы каталога storage, включая SQLite и вложения.
TXT
