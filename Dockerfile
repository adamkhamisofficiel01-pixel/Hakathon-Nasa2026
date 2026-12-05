# TERRA SCOPE: Laravel API + React interface in ONE image (works on Render, Railway, Fly.io, any Docker host).

# --- Stage 1: build the React interface into /app/public (app.html, assets/, data/) ---
FROM node:22-alpine AS web
WORKDIR /app/frontend
COPY frontend/package.json frontend/.npmrc ./
RUN npm install --no-audit --no-fund
COPY frontend/ ./
RUN mkdir -p /app/public && npm run build

# --- Stage 2: PHP 8.4 + Laravel ---
FROM php:8.4-cli
RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip libsqlite3-dev libzip-dev libicu-dev libonig-dev \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_sqlite zip intl mbstring bcmath pcntl opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
COPY --from=web /app/public ./public
RUN composer dump-autoload --optimize --no-dev --no-interaction \
 && chmod -R ug+rwx storage bootstrap/cache

ENV APP_ENV=production APP_DEBUG=false DB_CONNECTION=sqlite LOG_CHANNEL=stderr PORT=8000 PHP_CLI_SERVER_WORKERS=4
EXPOSE 8000
# The SQLite database (database/database.sqlite) is baked into the image; migrate only adds what is missing.
CMD ["sh", "-c", "php artisan migrate --force && php artisan serve --host=0.0.0.0 --port=${PORT}"]
