#!/bin/sh
set -e

# Dev-friendly bootstrap: the image is bind-mounted, so dependencies and
# encryption keys may not exist on a fresh checkout yet.
if [ ! -f vendor/autoload.php ]; then
    echo "Installing Composer dependencies..."
    composer install --no-interaction --prefer-dist --no-progress
fi

if [ ! -f config/jwt/private.pem ]; then
    echo "Generating JWT key pair..."
    php bin/console lexik:jwt:generate-keypair --no-interaction
fi

if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
    echo "Running database migrations..."
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
fi

exec "$@"
