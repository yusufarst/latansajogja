#!/usr/bin/env bash
# Runs at every start of the preview Codespace: refreshes .env (public address, database), migrates additively, seeds
# synthetic data when needed, (re)starts the server detached and waits until it answers. Safe to run repeatedly.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
# shellcheck source=.devcontainer/preview-env.sh
. .devcontainer/preview-env.sh

mkdir -p storage/logs
LOG=storage/logs/serve.log
PID_FILE=storage/logs/serve.pid
SEED_MARK=storage/app/.preview-seeded

# A start without a finished setup (for example after a failed first creation) completes it first.
if [ ! -f vendor/autoload.php ] || [ ! -d node_modules ]; then
    bash .devcontainer/setup.sh
fi

preview_prepare_env

# A stale Vite dev-server address in public/hot would make every page load its assets from that address.
rm -f public/hot
if [ ! -f public/build/manifest.json ]; then
    echo "Membangun aset (public/build belum ada)..."
    php artisan wayfinder:generate --with-form --no-interaction
    npm run build
fi

preview_wait_for_db

# Additive only: never migrate:fresh, db:wipe or any other destructive command (docs/10-DATA-PROTECTION.md §3).
php artisan migrate --force --no-interaction

# The demo accounts are seeded when the database has no users, or when the password or the application key changed
# since the last seeding (a recreated .env): the seeder only upserts the two demo accounts and refuses a database
# that is not disposable.
current_mark=$(printf '%s|%s' "$(env_get .env APP_KEY)" "$(env_get .env DEMO_PASSWORD)" | sha256sum | cut -d' ' -f1)
users=$(preview_db_scalar 'select count(*) from users')
if [ "$users" = "0" ] || [ "$(cat "$SEED_MARK" 2>/dev/null || true)" != "$current_mark" ]; then
    echo "Mengisi data sintetis (DemoSeeder)..."
    php artisan db:seed --class=DemoSeeder --force --no-interaction
    printf '%s\n' "$current_mark" > "$SEED_MARK"
fi

# The rich showcase (companies, about fifty projects over a year, product photos) on top of DemoSeeder. It is a no-op once
# finished and refuses a database that is not disposable; a failure leaves the preview running with the DemoSeeder data.
if [ "${PREVIEW_SHOWCASE:-1}" = "1" ]; then
    echo "Memeriksa data showcase (ShowcaseSeeder; pertama kali sekitar 1 menit)..."
    if ! php artisan db:seed --class=ShowcaseSeeder --force --no-interaction; then
        echo "Peringatan: data showcase gagal dimuat. Pratinjau tetap berjalan dengan data DemoSeeder." >&2
    fi
fi

# Stop a server from an earlier start, so a restart never leaves two servers or a server on another port.
stop_server() {
    local pid
    if [ -f "$PID_FILE" ]; then
        pid=$(cat "$PID_FILE" 2>/dev/null || true)
        if [ -n "$pid" ] && kill -0 "$pid" 2>/dev/null; then
            kill -TERM -- "-$pid" 2>/dev/null || kill -TERM "$pid" 2>/dev/null || true
        fi
        rm -f "$PID_FILE"
    fi
    pkill -TERM -f "artisan serve --host=0.0.0.0 --port=${PREVIEW_PORT}" 2>/dev/null || true
    pkill -TERM -f "php -S 0.0.0.0:${PREVIEW_PORT}" 2>/dev/null || true
    sleep 1
    pkill -KILL -f "artisan serve --host=0.0.0.0 --port=${PREVIEW_PORT}" 2>/dev/null || true
    pkill -KILL -f "php -S 0.0.0.0:${PREVIEW_PORT}" 2>/dev/null || true
}
stop_server

# 0.0.0.0 so the Codespace port forwarder can reach it (127.0.0.1 gives a 502). Own session (setsid) and no terminal
# input, so the server outlives this script. Four workers keep one slow request from blocking the rest; --no-reload
# because the workers need no pcntl then and the .env watcher would restart the server mid-request.
PHP_CLI_SERVER_WORKERS=4 setsid nohup php artisan serve --host=0.0.0.0 --port="$PREVIEW_PORT" --no-reload \
    >"$LOG" 2>&1 </dev/null &
echo $! > "$PID_FILE"

ready=0
for _ in $(seq 1 60); do
    if curl -fsS -o /dev/null "http://127.0.0.1:${PREVIEW_PORT}/up" 2>/dev/null; then
        ready=1
        break
    fi
    if ! kill -0 "$(cat "$PID_FILE")" 2>/dev/null; then
        break
    fi
    sleep 1
done
if [ "$ready" != "1" ]; then
    echo "Aplikasi tidak menjawab di port ${PREVIEW_PORT} setelah 60 detik. Akhir log server:" >&2
    tail -n 40 "$LOG" >&2 || true
    exit 1
fi

url=$(env_get .env APP_URL)
password=$(env_get .env DEMO_PASSWORD)
echo
echo "================================================================"
echo " Pratinjau Latansa Jogja siap. Semua data di sini sintetis."
echo "================================================================"
echo " Alamat   : ${url}"
echo " Pemilik  : owner1@example.test  (dengan 2FA)"
echo " Admin    : admin1@example.test"
echo " Kata sandi (kedua akun): ${password}"
echo
echo " Kode 2FA pemilik: jalankan   php artisan demo:totp"
echo " (menampilkan kode 6 digit saat ini dan kunci rahasia untuk aplikasi autentikator)."
echo " Jika tab Ports menampilkan 502 atau halaman kosong, jalankan ulang: bash .devcontainer/start.sh"
echo " Log server: ${LOG}"
echo "================================================================"
