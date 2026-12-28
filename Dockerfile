# syntax=docker/dockerfile:1

# Única línea con la versión de Node: la comparten desarrollo y producción.
FROM node:26-trixie-slim AS node

# --- Base común: PHP 8.5 + FrankenPHP ---
FROM dunglas/frankenphp:1-php8.5 AS base
RUN install-php-extensions pdo_mysql intl gd zip bcmath pcntl opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV SERVER_NAME=:8000 COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
EXPOSE 8000

# --- Desarrollo: el código se monta desde el equipo ---
FROM base AS dev
RUN apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/*
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
COPY docker/entrypoint-dev.sh /usr/local/bin/entrypoint-dev
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint-dev && chmod +x /usr/local/bin/entrypoint-dev
ENTRYPOINT ["entrypoint-dev"]
CMD ["frankenphp", "php-server", "--root", "public/", "--listen", ":8000"]

# --- Dependencias PHP de producción ---
FROM base AS vendor
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# --- CSS y JS compilados ---
FROM node AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

# --- Producción: imagen autocontenida y sin root ---
FROM base AS production
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY --from=vendor /app ./
COPY --from=assets /app/public/build ./public/build
RUN php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache /data /config
USER www-data
HEALTHCHECK --interval=30s --timeout=3s CMD curl -fsS http://localhost:8000/up || exit 1
CMD ["frankenphp", "php-server", "--root", "public/", "--listen", ":8000"]
