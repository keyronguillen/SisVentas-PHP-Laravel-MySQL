#!/bin/sh
# Prepara el contenedor de desarrollo y luego ejecuta el comando recibido.
set -e
if [ -f composer.lock ] && ! cmp -s composer.lock vendor/.composer.lock; then
    composer install --no-interaction --prefer-dist
    cp composer.lock vendor/.composer.lock
fi
if [ -f .env ] && grep -q '^APP_KEY=$' .env; then
    php artisan key:generate --ansi
fi
exec "$@"
