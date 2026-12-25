FROM node:22-slim AS web
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY vite.config.js ./
COPY scripts ./scripts
COPY public ./public
COPY resources ./resources
RUN npm run build

FROM dunglas/frankenphp:1-php8.3
RUN install-php-extensions pdo_mysql gd intl zip bcmath opcache pcntl @composer
RUN printf 'upload_max_filesize=20M\npost_max_size=25M\nmemory_limit=256M\nexpose_php=Off\nopcache.validate_timestamps=0\n' > "$PHP_INI_DIR/conf.d/app.ini" \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
COPY --from=web /app/public/build ./public/build
COPY --from=web /app/public/tess ./public/tess
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private bootstrap/cache \
    && composer dump-autoload --optimize --no-dev
CMD ["sh", "scripts/start.sh"]
