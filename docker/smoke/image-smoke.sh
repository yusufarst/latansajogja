#!/usr/bin/env bash
# Image smoke of release.yml (docs/07-DEPLOYMENT.md §2; T-OPS-01 and T-DP-04, with the image side of T-DP-03): starts the exact
# release image as the web and the ops resources with PostgreSQL 18 and the real database roles, and checks:
#   phase1: the image's contents; that a container never migrates on start (/up answers 503 SCHEMA_BEHIND on an empty
#           database and the guards refuse plain migrate, seeding and ops commands in the web resource); app:migrate
#           from empty as the migrator; /up 200, /version = the commit SHA, app:integrity; synthetic data for the journey.
#   (the workflow then runs the finalize-and-download journey of tests/e2e against http://127.0.0.1:8080)
#   phase2: a deployment keeps every row and file (counts and hashes equal) with the same image and with a new image that
#           carries an additive migration; that new image stays unhealthy (503 SCHEMA_BEHIND) until app:migrate, which refuses
#           without a verified backup in production mode; a failed health check changes nothing and runs no down-migration.
# Usage: LJ_IMAGE=<image> EXPECTED_VERSION=<sha> docker/smoke/image-smoke.sh phase1|phase2|logs
# CI only. The runner is discarded afterwards, so nothing is torn down here (no volume or system clean-up commands).
set -euo pipefail
cd "$(dirname "$0")/../.."

: "${LJ_IMAGE:?set LJ_IMAGE}" "${EXPECTED_VERSION:?set EXPECTED_VERSION}"
STATE="${SMOKE_STATE_DIR:-/tmp/lj-smoke}"
mkdir -p "$STATE"
[ -s "$STATE/app-key" ] || echo "base64:$(head -c 32 /dev/urandom | base64)" > "$STATE/app-key"
SMOKE_APP_KEY="$(cat "$STATE/app-key")"
export SMOKE_APP_KEY LJ_IMAGE
export LJ_OPS_IMAGE="${LJ_OPS_IMAGE:-${LJ_IMAGE}-ops}"
export SMOKE_DEMO_PASSWORD="${SMOKE_DEMO_PASSWORD:-smoke-synthetic}"
NEXT_VERSION=smoke-next

compose() { docker compose -f docker/smoke/compose.yaml "$@"; }
sql() { compose exec -T db psql -U smoke_admin -d latansajogja -v ON_ERROR_STOP=1 -tA "$@"; }
fail() {
  echo "::error::image smoke: $1"
  compose logs --tail=80 web ops 2>/dev/null || true
  exit 1
}
code() { curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$1" || true; }
body() { curl -s --max-time 10 "$1" || true; }
wait_code() { # url, wanted code, seconds
  for _ in $(seq 1 "$(( $3 / 2 ))"); do
    [ "$(code "$1")" = "$2" ] && return 0
    sleep 2
  done
  return 1
}
ops_image() { sed -E "s#^FROM .*#FROM $1#" deploy/ops/Dockerfile | docker build -q -t "$2" - > /dev/null; }

# Rows and files of the business data, to compare before and after a deployment. Volatile framework tables are left out
# and the activity log may only grow; the column the additive migration adds is left out of the row hash.
fingerprint() {
  local t
  for t in $(sql -c "select tablename from pg_tables where schemaname = 'public' and tablename not in ('sessions', 'cache', 'cache_locks', 'migrations', 'system_runs', 'ops_requests', 'activity_log') order by 1"); do
    sql -c "select '$t', count(*), md5(coalesce(string_agg(r, '|' order by r), '')) from (select (to_jsonb(x) - 'smoke_note')::text as r from public.\"$t\" x) s"
  done
  compose exec -T web sh -c 'cd storage/app/private && find . -type f -print0 | sort -z | xargs -0 -r sha256sum | sha256sum && find . -type f | wc -l'
}

phase1() {
  echo "== the image"
  [ "$(docker image inspect "$LJ_IMAGE" --format '{{ index .Config.Labels "org.opencontainers.image.revision" }}')" = "$EXPECTED_VERSION" ] || fail 'the revision label is not the commit SHA'
  docker run --rm -e EXPECTED_VERSION --entrypoint sh "$LJ_IMAGE" -c '
    set -eu
    [ "$(id -u)" != 0 ] || { echo "runs as root"; exit 1; }
    for p in .env tests docs contracts node_modules .git; do [ ! -e "/var/www/html/$p" ] || { echo "the image contains $p"; exit 1; }; done
    [ "$APP_VERSION" = "$EXPECTED_VERSION" ] || { echo "APP_VERSION is $APP_VERSION"; exit 1; }
    [ "$AUTORUN_LARAVEL_MIGRATION" = false ] || { echo "start-up migration is not off"; exit 1; }
    [ "$PHP_OPCACHE_ENABLE" = 1 ] || { echo "OPcache is not on"; exit 1; }
    age --version; rclone version | head -1; pg_restore --version
    pg_dump --version | grep -q "PostgreSQL) 18\." || { echo "pg_dump is not 18"; exit 1; }
    [ "$(ls /var/www/html/storage/fonts/*.ufm | wc -l)" -ge 6 ] || { echo "PDF fonts are not warmed"; exit 1; }
    php -r "foreach ([\"gd\", \"exif\", \"intl\", \"zip\", \"pdo_pgsql\", \"Zend OPcache\"] as \$e) { if (! extension_loaded(\$e)) { echo \"missing \$e\n\"; exit(1); } }"
  ' || fail 'the image contents are not as specified'
  ops_image "$LJ_IMAGE" "$LJ_OPS_IMAGE"

  echo "== database and roles"
  compose up -d --no-deps --wait --wait-timeout 120 db || fail 'the database did not start'
  compose exec -T db psql -U smoke_admin -d latansajogja -v ON_ERROR_STOP=1 -q -f - < database/sql/roles.sql > /dev/null || fail 'roles.sql failed'
  for role in latansajogja_app latansajogja_migrator latansajogja_backup latansajogja_recovery; do
    sql -c "alter role $role password 'smoke-only'" > /dev/null
  done

  echo "== the web container never migrates on start"
  compose up -d --no-deps web || fail 'the web container did not start'
  wait_code http://127.0.0.1:8080/up 503 120 || fail "/up before the migrations is '$(code http://127.0.0.1:8080/up)', expected 503"
  body http://127.0.0.1:8080/up | grep -q '"code":"SCHEMA_BEHIND"' || fail '/up does not answer SCHEMA_BEHIND'
  [ "$(sql -c "select count(*) from pg_tables where schemaname = 'public'")" = 0 ] || fail 'the container created tables on start'
  for forbidden in 'migrate --force' 'db:seed --force' 'migrate:fresh --force' 'app:migrate --release='"$EXPECTED_VERSION" 'ops:work --once'; do
    # shellcheck disable=SC2086
    if compose exec -T web php artisan $forbidden > /dev/null 2>&1; then fail "the web container ran: php artisan $forbidden"; fi
  done
  [ "$(sql -c "select count(*) from pg_tables where schemaname = 'public'")" = 0 ] || fail 'a refused command changed the database'

  echo "== the ops container: app:migrate"
  compose up -d --no-deps --wait --wait-timeout 180 ops || fail 'the ops container did not become healthy'
  compose exec -T ops php artisan ops:lock --status | grep -qx FREE || fail 'the operations lock is not free'
  if compose exec -T ops php artisan app:migrate --release=not-this-release > /dev/null 2>&1; then fail 'app:migrate accepted a wrong --release'; fi
  [ "$(sql -c "select count(*) from pg_tables where schemaname = 'public'")" = 0 ] || fail 'a refused app:migrate changed the database'
  compose exec -T ops php artisan app:migrate --release="$EXPECTED_VERSION" || fail 'app:migrate from empty failed'
  compose exec -T ops php artisan app:migrate --release="$EXPECTED_VERSION" | grep -q 'Nothing to migrate' || fail 'a second app:migrate found something to migrate'
  [ "$(sql -c "select count(*) from pg_tables where schemaname = 'public' and tableowner <> 'latansajogja_owner'")" = 0 ] || fail 'a table is not owned by the schema owner'
  [ "$(sql -c "select count(*) from system_runs where task = 'migrate' and ok")" = 1 ] || fail 'the migration outcome was not recorded'

  echo "== healthy, version, integrity"
  compose up -d --no-deps --wait --wait-timeout 300 web || fail 'the web container did not become healthy after app:migrate'
  [ "$(code http://127.0.0.1:8080/up)" = 200 ] || fail '/up is not 200'
  [ "$(body http://127.0.0.1:8080/version)" = "{\"version\":\"$EXPECTED_VERSION\"}" ] || fail "/version is not the commit SHA ($(body http://127.0.0.1:8080/version))"
  compose exec -T web php artisan app:integrity || fail 'app:integrity failed'
  [ "$(code http://127.0.0.1:8080/login)" = 200 ] || fail 'the sign-in page does not render'
  worker="$(compose exec -T web sh -c 'ls public/build/assets/pdf.worker*.mjs' | head -1 | sed 's#^public##')"
  [ -n "$worker" ] || fail 'the pdf.js worker is not in the image'
  curl -sI --max-time 10 "http://127.0.0.1:8080$worker" | tr -d '\r' | grep -qiE '^content-type: (application|text)/javascript' \
    || fail "the pdf.js worker $worker is not served as JavaScript"

  echo "== synthetic data for the journey (one-off container: disposable settings, never the running ones)"
  compose run --rm --no-deps -T --entrypoint php -e APP_ENV=local -e DB_DISPOSABLE=true web artisan db:seed --class='Database\Seeders\DemoSeeder' --force > /dev/null \
    || fail 'DemoSeeder failed'
  echo 'image smoke phase 1: passed'
}

phase2() {
  echo "== a deployment of the same image keeps every row and file"
  compose exec -T web sh -c 'echo smoke > storage/app/private/deploy-marker.txt' || fail 'cannot write to the files volume'
  fingerprint > "$STATE/before.txt"
  activity_before="$(sql -c 'select count(*) from activity_log')"
  [ -s "$STATE/before.txt" ] || fail 'cannot fingerprint the data'
  compose up -d --no-deps --force-recreate --wait --wait-timeout 300 web ops || fail 'the redeployed containers did not become healthy'
  fingerprint > "$STATE/after.txt"
  diff -u "$STATE/before.txt" "$STATE/after.txt" || fail 'rows or files changed across the redeploy'
  compose exec -T web test -f storage/app/private/deploy-marker.txt || fail 'the files volume did not survive the redeploy'
  migrations_before="$(sql -c 'select count(*) from migrations')"

  echo "== a new image with an additive migration: unhealthy until app:migrate, data untouched meanwhile"
  local next="${LJ_IMAGE}-next"
  docker build -q -t "$next" --build-arg BASE="$LJ_IMAGE" --build-arg NEXT_VERSION="$NEXT_VERSION" -f docker/smoke/next.Dockerfile docker/smoke > /dev/null
  ops_image "$next" "${next}-ops"
  export LJ_IMAGE="$next" LJ_OPS_IMAGE="${next}-ops"
  compose up -d --no-deps --force-recreate web ops || fail 'the new containers did not start'
  wait_code http://127.0.0.1:8080/up 503 120 || fail "/up of the new image is '$(code http://127.0.0.1:8080/up)', expected 503 while its migration is pending"
  body http://127.0.0.1:8080/up | grep -q '"code":"SCHEMA_BEHIND"' || fail 'the new image does not answer SCHEMA_BEHIND'
  [ "$(sql -c 'select count(*) from migrations')" = "$migrations_before" ] || fail 'the failed health check changed the migrations'
  [ "$(sql -c "select count(*) from pg_tables where tablename = 'smoke_additive'")" = 0 ] || fail 'the container migrated on start'
  fingerprint > "$STATE/unhealthy.txt"
  diff -u "$STATE/before.txt" "$STATE/unhealthy.txt" || fail 'the unhealthy deployment changed rows or files'

  echo "== app:migrate refuses without a verified pre-migration backup (production settings), then runs on a disposable database"
  wait_ops_ready
  if compose exec -T ops php artisan app:migrate --release="$NEXT_VERSION"; then fail 'app:migrate ran on a populated production database without a verified backup'; fi
  [ "$(sql -c "select count(*) from pg_tables where tablename = 'smoke_additive'")" = 0 ] || fail 'a refused app:migrate changed the schema'
  compose run --rm --no-deps -T --entrypoint php -e APP_ENV=local -e DB_DISPOSABLE=true -e OPS_CONTAINER=true \
    -e DB_MIGRATOR_USERNAME=latansajogja_migrator -e DB_MIGRATOR_PASSWORD=smoke-only ops artisan app:migrate --release="$NEXT_VERSION" \
    || fail 'app:migrate of the additive migration failed'
  compose up -d --no-deps --wait --wait-timeout 300 web || fail 'the new web container did not become healthy after app:migrate'
  [ "$(body http://127.0.0.1:8080/version)" = "{\"version\":\"$NEXT_VERSION\"}" ] || fail '/version is not the new release'
  [ "$(sql -c "select count(*) from pg_tables where tablename = 'smoke_additive'")" = 1 ] || fail 'the additive migration did not run'
  [ "$(sql -c 'select count(*) from migrations')" = "$((migrations_before + 1))" ] || fail 'the migrations table does not show exactly one new migration'
  # The additive migration adds one empty table: every other table and every file must be as before.
  fingerprint > "$STATE/migrated.txt"
  grep -qx 'smoke_additive|0|d41d8cd98f00b204e9800998ecf8427e' "$STATE/migrated.txt" || fail 'the new table of the additive migration is not empty'
  grep -vx 'smoke_additive|0|d41d8cd98f00b204e9800998ecf8427e' "$STATE/migrated.txt" > "$STATE/migrated-existing.txt"
  diff -u "$STATE/before.txt" "$STATE/migrated-existing.txt" || fail 'rows or files changed across the additive migration'
  [ "$(sql -c 'select count(*) from activity_log')" -ge "$activity_before" ] || fail 'the activity log lost rows'
  compose exec -T web php artisan app:integrity || fail 'app:integrity failed after the additive migration'
  echo 'image smoke phase 2: passed'
}

# The recreated ops container needs a moment before exec works.
wait_ops_ready() {
  for _ in $(seq 1 30); do
    compose exec -T ops php artisan ops:lock --status 2>/dev/null | grep -qx FREE && return 0
    sleep 2
  done
  fail 'the ops container is not ready'
}

case "${1:-}" in
  phase1) phase1 ;;
  phase2) phase2 ;;
  logs) compose logs --tail=120 web ops db || true ;;
  *) echo "usage: image-smoke.sh phase1|phase2|logs" >&2; exit 2 ;;
esac
