#!/bin/sh
# Container start: bring the database up to date, run the scheduler in the background, then serve.
set -e
mkdir -p storage/app/private

tries=0
until php artisan migrate --force; do
    tries=$((tries + 1))
    [ "$tries" -ge 10 ] && exit 1
    echo "Database not ready, trying again..."
    sleep 3
done
php artisan db:seed --force
php artisan optimize

php artisan schedule:work &

export SERVER_NAME=":${PORT:-8080}"
exec frankenphp run --config /etc/caddy/Caddyfile --adapter caddyfile
