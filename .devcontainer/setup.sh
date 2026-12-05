#!/usr/bin/env bash
# Runs once when the Codespace is created: installs, migrates and fills the database with synthetic data.
set -euo pipefail

sudo apt-get update -qq
sudo apt-get install -y -qq libpq-dev libicu-dev libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype-dev >/dev/null
sudo docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype >/dev/null
sudo docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql gd exif intl zip bcmath >/dev/null

composer install --no-interaction --no-progress
npm ci --no-audit --no-fund

if [ ! -f .env ]; then
    cp .env.example .env
    sed -i -e 's/^APP_ENV=.*/APP_ENV=local/' -e 's/^APP_DEBUG=.*/APP_DEBUG=true/' \
        -e 's/^SESSION_SECURE_COOKIE=.*/SESSION_SECURE_COOKIE=true/' -e 's/^LOG_CHANNEL=.*/LOG_CHANNEL=single/' -e 's/^DB_DISPOSABLE=.*/DB_DISPOSABLE=true/' .env
    if [ -n "${CODESPACE_NAME:-}" ]; then
        sed -i "s#^APP_URL=.*#APP_URL=https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}#" .env
        # The Codespace port forwarder terminates HTTPS in front of `artisan serve`.
        sed -i 's/^TRUSTED_PROXIES=.*/TRUSTED_PROXIES=*/' .env
    fi
    php artisan key:generate --no-interaction
fi

npm run build
php artisan migrate --force --no-interaction
php artisan db:seed --class=DemoSeeder --force --no-interaction | tee storage/logs/demo-akun.txt
