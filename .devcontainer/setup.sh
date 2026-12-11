#!/usr/bin/env bash
# Runs once when the Codespace is created: PHP extensions, dependencies and the first build.
# The database is migrated and filled with synthetic data by start.sh, which also runs at every start.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
# shellcheck source=.devcontainer/preview-env.sh
. .devcontainer/preview-env.sh

echo "Menyiapkan pratinjau Latansa Jogja (data sintetis)..."

# PHP extensions the app needs (composer.json, docs/02 §2). Skipped when the image already has them.
modules=$(php -m)
missing=()
for ext in pdo_pgsql pgsql gd exif intl zip bcmath; do
    if ! grep -qix "$ext" <<<"$modules"; then
        missing+=("$ext")
    fi
done

if [ "${#missing[@]}" -gt 0 ]; then
    echo "Memasang ekstensi PHP: ${missing[*]}"
    # The base image ships a Yarn APT source whose signing key has expired (NO_PUBKEY 62D54FD4003F6525), which makes
    # `apt-get update` fail. The app uses npm, so the unused source is removed; signature checks stay on.
    { sudo grep -rl 'dl.yarnpkg.com' /etc/apt/sources.list.d 2>/dev/null || true; } | xargs -r sudo rm -f
    if [ -f /etc/apt/sources.list ]; then
        sudo sed -i '/dl\.yarnpkg\.com/d' /etc/apt/sources.list
    fi
    sudo apt-get update -qq
    sudo apt-get install -y -qq libpq-dev libicu-dev libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype-dev >/dev/null

    # sudo drops PHP_INI_DIR and PATH, which docker-php-ext-* need.
    php_env=(env "PHP_INI_DIR=${PHP_INI_DIR:-/usr/local/etc/php}" "PATH=$PATH")
    if grep -qx gd <<<"$(printf '%s\n' "${missing[@]}")"; then
        sudo "${php_env[@]}" docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype >/dev/null
    fi
    sudo "${php_env[@]}" docker-php-ext-install -j"$(nproc)" "${missing[@]}" >/dev/null
fi

composer install --no-interaction --no-progress
npm ci --no-audit --no-fund

# .env first: the route helpers and the build boot the application.
preview_prepare_env
php artisan wayfinder:generate --with-form --no-interaction
npm run build

echo "Persiapan selesai. Aplikasi dijalankan oleh start.sh."
