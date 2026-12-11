#!/usr/bin/env bash
# Smoke test of a started preview (T-PRV-01): run it after start.sh, in the same container. It talks to the server on
# 127.0.0.1 the way the Codespace port forwarder does (public Host plus X-Forwarded-* headers) and proves that no
# address leaks, that assets are served, and that the admin and the owner (with 2FA) can sign in.
# Needs CODESPACE_NAME and GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN (fake values are fine) and the demo password in .env.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
# shellcheck source=.devcontainer/preview-env.sh
. .devcontainer/preview-env.sh

PUBLIC_URL=$(preview_public_url)
HOST=${PUBLIC_URL#https://}
case "$PUBLIC_URL" in
    https://*) ;;
    *) echo "FAIL: set CODESPACE_NAME and GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN for the smoke test." >&2; exit 2 ;;
esac
BASE="http://127.0.0.1:${PREVIEW_PORT}"
PASSWORD=$(env_get .env DEMO_PASSWORD)
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT

declare -A JAR=()
STATUS=""
LOCATION=""
BODY="$WORK/body"
FAILED=0

pass() { echo "ok   $*"; }
fail() { echo "FAIL $*" >&2; FAILED=1; }
check() { # check DESCRIPTION CONDITION-RESULT(0 = true)
    if [ "$2" = "0" ]; then pass "$1"; else fail "$1"; fi
}

# req METHOD PATH [extra curl arguments]: sets STATUS, LOCATION and BODY; keeps the cookies by hand, because the session
# cookie is Secure and a client would not send it back over plain HTTP.
req() {
    local method=$1 path=$2 cookies="" name hdr="$WORK/headers" line
    shift 2
    for name in "${!JAR[@]}"; do
        cookies+="${name}=${JAR[$name]}; "
    done
    curl -sS -o "$BODY" -D "$hdr" -X "$method" "$BASE$path" \
        -H "Host: ${HOST}" -H "X-Forwarded-Host: ${HOST}" -H "X-Forwarded-Proto: https" -H "X-Forwarded-Port: 443" \
        ${cookies:+-H "Cookie: ${cookies%; }"} "$@"
    STATUS=$(head -n 1 "$hdr" | awk '{print $2}')
    LOCATION=$(grep -i '^location:' "$hdr" | head -n 1 | sed 's/^[Ll]ocation: *//' | tr -d '\r' || true)
    while IFS= read -r line; do
        line=${line#*: }
        line=${line%%;*}
        JAR[${line%%=*}]=${line#*=}
    done < <(grep -i '^set-cookie:' "$hdr" | tr -d '\r' || true)
}

# shellcheck disable=SC2016 # PHP code, expanded by PHP, not the shell
xsrf() { php -r 'echo urldecode($argv[1]);' "${JAR[XSRF-TOKEN]:-}"; }

# post_form PATH field=value ...: a browser form post with the CSRF token of the session.
post_form() {
    local path=$1 args=() field
    shift
    for field in "$@"; do
        args+=(--data-urlencode "$field")
    done
    req POST "$path" -H "X-XSRF-TOKEN: $(xsrf)" "${args[@]}"
}

leaks() { grep -Eci 'localhost|127\.0\.0\.1|\[::1\]' "$BODY" || true; }

echo "Pratinjau diuji di ${PUBLIC_URL} (lewat ${BASE})"

# 1. The sign-in page: 200, public asset URLs, no local address.
req GET /login
check "GET /login answers 200 (got ${STATUS})" "$([ "$STATUS" = 200 ] && echo 0 || echo 1)"
check "the sign-in page names no localhost, 127.0.0.1 or [::1]" "$([ "$(leaks)" = 0 ] && echo 0 || echo 1)"
asset=$(grep -Eo "https://${HOST//./\\.}/build/[^\"' ]+\.(css|js)" "$BODY" | head -n 1 || true)
check "asset URLs are ${PUBLIC_URL}/build/... (${asset:-none})" "$([ -n "$asset" ] && echo 0 || echo 1)"
if [ -n "$asset" ]; then
    req GET "${asset#"$PUBLIC_URL"}"
    check "the built asset answers 200 (got ${STATUS})" "$([ "$STATUS" = 200 ] && echo 0 || echo 1)"
fi
if [ -f public/hot ]; then fail "public/hot exists (a stale Vite dev server address)"; else pass "public/hot is absent"; fi

# 2. An unauthenticated visit is redirected to the public host.
req GET /
check "GET / redirects (got ${STATUS} to ${LOCATION})" "$([ "$STATUS" = 302 ] && echo 0 || echo 1)"
case "$LOCATION" in
    "${PUBLIC_URL}"/*) pass "the redirect stays on ${PUBLIC_URL}" ;;
    *) fail "the redirect leaves the public host: ${LOCATION}" ;;
esac

# 3. The demo admin signs in.
JAR=()
req GET /login
post_form /login email=admin1@example.test "password=${PASSWORD}"
check "admin sign-in redirects (got ${STATUS} to ${LOCATION})" "$([ "$STATUS" = 302 ] && echo 0 || echo 1)"
case "$LOCATION" in
    "${PUBLIC_URL}/dashboard") pass "admin lands on the dashboard of the public host" ;;
    *) fail "admin redirect is not the public dashboard: ${LOCATION}" ;;
esac
req GET /dashboard
check "admin GET /dashboard answers 200 (got ${STATUS})" "$([ "$STATUS" = 200 ] && echo 0 || echo 1)"
check "the dashboard names no localhost, 127.0.0.1 or [::1]" "$([ "$(leaks)" = 0 ] && echo 0 || echo 1)"

# 4. The demo owner signs in through the 2FA challenge.
JAR=()
req GET /login
post_form /login email=owner1@example.test "password=${PASSWORD}"
case "$LOCATION" in
    "${PUBLIC_URL}/two-factor-challenge") pass "owner is sent to the 2FA challenge" ;;
    *) fail "owner is not sent to the 2FA challenge: ${STATUS} ${LOCATION}" ;;
esac
req GET /two-factor-challenge
check "the 2FA challenge answers 200 (got ${STATUS})" "$([ "$STATUS" = 200 ] && echo 0 || echo 1)"
code=$(php artisan demo:totp --code-only --no-interaction | tail -n 1)
post_form /two-factor-challenge "code=${code}"
case "$LOCATION" in
    "${PUBLIC_URL}/dashboard") pass "the demo:totp code is accepted" ;;
    *) fail "the 2FA code was not accepted: ${STATUS} ${LOCATION}" ;;
esac
req GET /dashboard
check "owner GET /dashboard answers 200 (got ${STATUS})" "$([ "$STATUS" = 200 ] && echo 0 || echo 1)"

if [ "$FAILED" != 0 ]; then
    echo "Uji asap pratinjau GAGAL. Akhir log server:" >&2
    tail -n 40 storage/logs/serve.log >&2 || true
    exit 1
fi
echo "Uji asap pratinjau LULUS."
