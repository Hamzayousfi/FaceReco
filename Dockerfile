# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# Frontend assets
# ---------------------------------------------------------------------------
# Wayfinder generates TypeScript route helpers by running artisan during the
# Vite build, so this stage needs the same PHP version as the app plus Node.
FROM php:8.5-cli-bookworm AS assets
WORKDIR /app

COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && apt-get update && apt-get install -y --no-install-recommends unzip libicu-dev \
    && docker-php-ext-install intl \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs

COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts \
    && cp .env.example .env && php artisan key:generate --force \
    && npm run build \
    && rm .env

# ---------------------------------------------------------------------------
# PHP runtime (php-fpm). The same image runs the web app, Horizon and the scheduler.
# ---------------------------------------------------------------------------
FROM php:8.5-fpm-bookworm AS app

ADD --chmod=0755 https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pgsql redis gd intl exif zip bcmath pcntl opcache \
    && apt-get update && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-facematch.ini

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --no-dev --optimize \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/facematch-entrypoint

USER www-data
ENTRYPOINT ["facematch-entrypoint"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# Nginx serving public/ and proxying PHP to the app container.
# ---------------------------------------------------------------------------
FROM nginx:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public
