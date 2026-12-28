#!/bin/bash
# First-time setup on BigRock: makes the database and .env. The database password is random and is written only to .env.
set -eo pipefail
D=$HOME/aquashine-app; cd "$D"
[ -f .env ] && { echo "SETUP_SKIPPED: .env already exists"; exit 1; }
N=${USER}_aquashine
P=$(head -c 200 /dev/urandom | tr -dc 'A-Za-z0-9' | head -c 28)
ok() { grep -q '"status":1' <<<"$1" || { echo "FAILED: $2"; sed "s/$P/***/g" <<<"$1"; exit 1; }; }
ok "$(uapi --output=json Mysql create_database name="$N")" "create database"
ok "$(uapi --output=json Mysql create_user name="$N" password="$P")" "create user"
ok "$(uapi --output=json Mysql set_privileges_on_database user="$N" database="$N" privileges='ALL PRIVILEGES')" "privileges"
umask 077
cat > .env <<X
APP_NAME=AquaShine
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://beuniques2.com
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
BCRYPT_ROUNDS=12
LOG_CHANNEL=daily
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=$N
DB_USERNAME=$N
DB_PASSWORD=$P
SESSION_DRIVER=database
SESSION_LIFETIME=43200
SESSION_SECURE_COOKIE=true
FILESYSTEM_DISK=local
QUEUE_CONNECTION=sync
CACHE_STORE=database
MAIL_MAILER=log
X
/opt/cpanel/ea-php83/root/usr/bin/php artisan key:generate --force
echo SETUP_DONE
