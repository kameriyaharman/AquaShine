#!/bin/sh
# Builds release/aquashine.zip: everything a shared host needs, so no Node or Composer is needed there.
set -e
cd "$(dirname "$0")/.."
npm ci
npm run build
rm -rf release
mkdir -p release/aquashine
git archive HEAD | tar -x -C release/aquashine
cp -r public/build public/tess release/aquashine/public/
cd release/aquashine
composer install --no-dev --optimize-autoloader --no-interaction
rm -rf .github tests Dockerfile .dockerignore scripts resources/js phpunit.xml
cd ..
zip -qr aquashine.zip aquashine
echo "Ready: release/aquashine.zip"
