#!/usr/bin/env bash
# Shared helpers of the preview Codespace (sourced by setup.sh and start.sh, never run alone).
# Everything here is idempotent. The preview database is synthetic and disposable (docs/10-DATA-PROTECTION.md §3).
# Owner-facing console text is Indonesian; comments are English.

PREVIEW_PORT=8000
PREVIEW_ENV_FILE=".env"

# Xdebug is installed in the base image and only slows the preview down.
export XDEBUG_MODE=off

# env_get FILE KEY: prints the value of KEY (last assignment wins), nothing when absent.
env_get() {
    local file=$1 key=$2
    [ -f "$file" ] || return 0
    awk -v k="$key" 'index($0, k "=") == 1 { v = substr($0, length(k) + 2) } END { if (v != "") print v }' "$file"
}

# env_set FILE KEY VALUE: replaces the first KEY= line (dropping repeats) or appends it. Values pass through the
# environment so no character needs escaping.
env_set() {
    local file=$1 key=$2 value=$3 tmp
    tmp=$(mktemp)
    K="$key" V="$value" awk '
        BEGIN { k = ENVIRON["K"]; v = ENVIRON["V"]; done = 0 }
        index($0, k "=") == 1 { if (!done) { print k "=" v; done = 1 } ; next }
        { print }
        END { if (!done) print k "=" v }
    ' "$file" > "$tmp"
    cat "$tmp" > "$file"
    rm -f "$tmp"
}

# env_unset FILE KEY: removes every KEY= line.
env_unset() {
    local file=$1 key=$2 tmp
    tmp=$(mktemp)
    K="$key" awk 'BEGIN { k = ENVIRON["K"] } index($0, k "=") != 1 { print }' "$file" > "$tmp"
    cat "$tmp" > "$file"
    rm -f "$tmp"
}

# preview_public_url: the address the owner opens. A Codespace publishes port 8000 at
# https://<name>-8000.<forwarding domain>; anywhere else the app is served on localhost.
preview_public_url() {
    if [ -n "${CODESPACE_NAME:-}" ] && [ -n "${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-}" ]; then
        printf 'https://%s-%s.%s' "$CODESPACE_NAME" "$PREVIEW_PORT" "$GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN"
    else
        printf 'http://localhost:%s' "$PREVIEW_PORT"
    fi
}

# preview_prepare_env: creates .env when missing and forces the preview values into it. Called at every start, because
# `php artisan serve` does not hand the container's environment to the server it starts: .env is what the app reads.
preview_prepare_env() {
    local file=$PREVIEW_ENV_FILE url scheme generated

    if [ ! -f "$file" ]; then
        cp .env.example "$file"
    fi
    if [ -z "$(env_get "$file" APP_KEY)" ]; then
        php artisan key:generate --force --no-interaction >/dev/null
    fi

    # Synthetic, disposable database: the guards of docs/10 §3 only allow seeding with these two values.
    env_set "$file" APP_ENV local
    env_set "$file" APP_DEBUG true
    env_set "$file" LOG_CHANNEL single
    env_set "$file" DB_CONNECTION pgsql
    env_set "$file" DB_DISPOSABLE true

    # The database service of .devcontainer/compose.yaml. Copy what the container carries; fall back to its values.
    env_set "$file" DB_HOST "${DB_HOST:-db}"
    env_set "$file" DB_PORT "${DB_PORT:-5432}"
    env_set "$file" DB_DATABASE "${DB_DATABASE:-latansajogja}"
    env_set "$file" DB_USERNAME "${DB_USERNAME:-latansajogja}"
    env_set "$file" DB_PASSWORD "${DB_PASSWORD:-codespace-only-synthetic}"

    # Public address, recomputed at every start. No asset URL may point anywhere else.
    url=$(preview_public_url)
    scheme=${url%%://*}
    env_set "$file" APP_URL "$url"
    env_unset "$file" ASSET_URL
    if [ "$scheme" = "https" ]; then
        env_set "$file" SESSION_SECURE_COOKIE true
        # Preview only: the Codespace port forwarder terminates HTTPS and is the sole way to reach port 8000, so every
        # request comes through it. Production keeps the empty default of .env.example (docs/07-DEPLOYMENT.md §12).
        env_set "$file" TRUSTED_PROXIES '*'
    else
        env_set "$file" SESSION_SECURE_COOKIE false
        env_set "$file" TRUSTED_PROXIES ''
    fi

    # One synthetic demo password per Codespace, stable across restarts (the file is gitignored).
    if [ -z "$(env_get "$file" DEMO_PASSWORD)" ]; then
        if [ -n "${DEMO_PASSWORD:-}" ]; then
            generated=$DEMO_PASSWORD
        else
            generated=$(php -r 'echo bin2hex(random_bytes(9));')
        fi
        env_set "$file" DEMO_PASSWORD "$generated"
    fi

    # A stale cached configuration would keep the old values.
    php artisan config:clear --no-interaction >/dev/null 2>&1 || true
    echo "Pengaturan pratinjau disinkronkan (alamat: ${url})."
}

# preview_db_scalar SQL: one value from the preview database, read with PDO from .env (the same values the app uses).
preview_db_scalar() {
    # shellcheck disable=SC2016 # PHP code, expanded by PHP, not the shell
    H=$(env_get "$PREVIEW_ENV_FILE" DB_HOST) P=$(env_get "$PREVIEW_ENV_FILE" DB_PORT) D=$(env_get "$PREVIEW_ENV_FILE" DB_DATABASE) \
        U=$(env_get "$PREVIEW_ENV_FILE" DB_USERNAME) W=$(env_get "$PREVIEW_ENV_FILE" DB_PASSWORD) Q=$1 \
        php -r '$p = new PDO("pgsql:host=".getenv("H").";port=".getenv("P").";dbname=".getenv("D"), getenv("U"), getenv("W"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); echo $p->query(getenv("Q"))->fetchColumn();'
}

# preview_wait_for_db: waits up to 60 seconds for the database service.
preview_wait_for_db() {

    for _ in $(seq 1 30); do
        if preview_db_scalar 'select 1' >/dev/null 2>&1; then
            return 0
        fi
        sleep 2
    done
    echo "Database tidak menjawab setelah 60 detik. Periksa layanan 'db' (docker compose ps)." >&2
    return 1
}
