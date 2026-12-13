#!/usr/bin/env bash
# The deployment steps of deploy.yml that talk to Coolify (docs/07-DEPLOYMENT.md §2, docs/10-DATA-PROTECTION.md §10, §11).
# It runs only inside the GitHub Environment `production`, which holds the secrets it reads by name:
#   COOLIFY_URL, COOLIFY_TOKEN (the `deploy`-scoped API token), COOLIFY_WEB_UUID, COOLIFY_OPS_UUID,
#   COOLIFY_OPS_EXEC_URL (optional; see `lock`).
# Nothing here prints a secret, a host name or a response body: failures name the step and the HTTP status only.
#
#   coolify.sh deploy <web|ops>   queue a deployment of that application and wait until it has finished
#                                 (DEPLOY_WAIT_SECONDS, default 360: the deploy job is limited to 15 minutes in all)
#   coolify.sh lock               take the operations lock in the ops container and keep it until `unlock` or its time-to-live
#   coolify.sh unlock             give the operations lock back
#
# ASSUMED, to be verified at the first rehearsal (S19): the Coolify routes below (`GET /api/v1/deploy`, `GET
# /api/v1/deployments/<uuid>` with the statuses `queued`, `in_progress`, `finished`, `failed`, `cancelled-by-user`) and a
# command channel into the running ops container at COOLIFY_OPS_EXEC_URL (POST `{"command": "..."}`). Without that
# channel `lock` fails and so does the deployment: a deployment never goes ahead without the lock (fail closed).
set -euo pipefail

: "${COOLIFY_URL:?COOLIFY_URL is not set}" "${COOLIFY_TOKEN:?COOLIFY_TOKEN is not set}"
base="${COOLIFY_URL%/}/api/v1"
# The token reaches curl through a header file readable only by this user, never as an argument: arguments are visible to
# every process on the runner. The file is removed when the script ends.
header_file="$(umask 077 && mktemp)"
trap 'rm -f "$header_file"' EXIT
printf 'Authorization: Bearer %s\n' "$COOLIFY_TOKEN" > "$header_file"
auth=(-H "@${header_file}" -H 'Accept: application/json')

api() { # method path [curl args...] -> body on stdout; a non-2xx answer is an error naming only the status
  local method="$1" path="$2"
  shift 2
  local out status
  out="$(mktemp)"
  status="$(curl -sS -o "$out" -w '%{http_code}' --max-time 30 -X "$method" "${auth[@]}" "$@" "${base}${path}" 2> /dev/null)" || status=000
  if [ "${status:0:1}" != 2 ]; then
    rm -f "$out"
    echo "Coolify answered HTTP ${status} for ${method} ${path%%\?*}" >&2
    return 1
  fi
  cat "$out"
  rm -f "$out"
}

json_get() { sed -nE "s/.*\"$1\"[[:space:]]*:[[:space:]]*\"([^\"]*)\".*/\1/p" | head -1; }

uuid_of() {
  case "$1" in
    web) : "${COOLIFY_WEB_UUID:?COOLIFY_WEB_UUID is not set}"; echo "$COOLIFY_WEB_UUID" ;;
    ops) : "${COOLIFY_OPS_UUID:?COOLIFY_OPS_UUID is not set}"; echo "$COOLIFY_OPS_UUID" ;;
    *) echo "unknown application: $1" >&2; return 2 ;;
  esac
}

deploy() {
  local which="$1" uuid deployment status
  uuid="$(uuid_of "$which")"
  deployment="$(api GET "/deploy?uuid=${uuid}&force=false" | json_get deployment_uuid)"
  [ -n "$deployment" ] || { echo "Coolify returned no deployment for the ${which} application" >&2; return 1; }
  echo "Deployment of the ${which} application queued."
  for _ in $(seq 1 $(( ${DEPLOY_WAIT_SECONDS:-360} / 10 ))); do
    status="$(api GET "/deployments/${deployment}" | json_get status)"
    case "$status" in
      finished) echo "Deployment of the ${which} application finished."; return 0 ;;
      failed | cancelled-by-user) echo "Deployment of the ${which} application ended as ${status}." >&2; return 1 ;;
    esac
    sleep 10
  done
  echo "Deployment of the ${which} application did not finish in ${DEPLOY_WAIT_SECONDS:-360} seconds." >&2
  return 1
}

ops_exec() { # a shell command inside the running ops container
  : "${COOLIFY_OPS_EXEC_URL:?no command channel into the ops container is configured (COOLIFY_OPS_EXEC_URL): the operations lock cannot be taken}"
  local body
  body="$(printf '{"command": "%s"}' "$1")"
  local out status
  out="$(mktemp)"
  status="$(curl -sS -o "$out" -w '%{http_code}' --max-time 60 -X POST "${auth[@]}" -H 'Content-Type: application/json' --data "$body" "$COOLIFY_OPS_EXEC_URL" 2> /dev/null)" || status=000
  if [ "${status:0:1}" != 2 ]; then
    rm -f "$out"
    echo "The ops container did not accept the command (HTTP ${status})" >&2
    return 1
  fi
  cat "$out"
  rm -f "$out"
}

lock() {
  # `ops:lock` is a process that holds the lock until its time-to-live ends or it is released: start it in the background
  # of the ops container, then read what it printed. A busy lock (another job, or Kasir Latansa's) refuses the deployment.
  local answer
  answer="$(ops_exec "cd /var/www/html && rm -f storage/framework/deploy-lock.log && (nohup php artisan ops:lock --ttl=1800 > storage/framework/deploy-lock.log 2>&1 &) ; sleep 6 ; cat storage/framework/deploy-lock.log")"
  case "$answer" in
    *LOCK_ACQUIRED*) echo "Operations lock taken." ;;
    *LOCK_BUSY*) echo "Another operation holds the operations lock (Proses lain sedang berjalan): the deployment is refused." >&2; return 1 ;;
    *) echo "The operations lock was not confirmed: the deployment is refused." >&2; return 1 ;;
  esac
}

unlock() {
  ops_exec 'cd /var/www/html && php artisan ops:lock --release' > /dev/null || { echo "The operations lock could not be released here; it ends by itself after 30 minutes." >&2; return 1; }
  echo "Operations lock released."
}

case "${1:-}" in
  deploy) deploy "${2:?usage: coolify.sh deploy web|ops}" ;;
  lock) lock ;;
  unlock) unlock ;;
  *) echo "usage: coolify.sh deploy web|ops | lock | unlock" >&2; exit 2 ;;
esac
