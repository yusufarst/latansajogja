#!/usr/bin/env bash
# Release classification (docs/10-DATA-PROTECTION.md §11): a release is routine only when none of its changed paths is
# one that always needs the owner's separate authorization. Prints `key=value` lines for release.yml:
#   class=routine|owner-authorization   reasons=<semicolon separated list>   migrations=<count>   migration_names=<comma separated>
# Usage: classify.sh <base-sha|-> <head-sha>   ("-" or an unknown base: the first release, everything counts as changed)
# Run it inside a checkout that has both commits. It reads git history only.
set -euo pipefail
base="${1:--}"
head="${2:?usage: classify.sh <base-sha|-> <head-sha>}"

list_files() {
  if [ "$base" != "-" ] && git cat-file -e "$base^{commit}" 2>/dev/null; then
    git diff --name-only "$base" "$head"
  else
    git ls-tree -r --name-only "$head"
  fi
}

# Paths that never make a routine release (docs/10 §11): the database, the business domain, the data-protection guards and
# operations code, authentication and authorization, and the delivery pipeline itself.
sensitive='^(database/|app/Domain/|app/Ops/|app/Support/DataProtection|app/Console/Commands/(Migrate|Integrity|OpsLock|OpsWork|Prune|Backup)|app/Policies/|app/Http/Middleware/(CompanyScope|EnsureActiveUser|EnsureOwnerTwoFactor|EnsurePasswordChanged)|app/Enums/(Capability|Role)\.php|app/Actions/Fortify/|app/Providers/FortifyServiceProvider\.php|config/(auth|fortify|database|ops)\.php|contracts/permissions\.json|deploy/|\.github/|Dockerfile$|docker/|\.dockerignore$)'

reasons=""
while IFS= read -r path; do
  [ -n "$path" ] || continue
  if printf '%s\n' "$path" | grep -Eq "$sensitive"; then
    area="${path%%/*}"
    case "$path" in
      database/*) area="database" ;;
      app/Domain/*) area="app/Domain" ;;
      app/Ops/*) area="app/Ops" ;;
      app/Support/DataProtection*) area="data-protection guard" ;;
      app/Console/Commands/*) area="operations commands" ;;
      app/Policies/* | app/Http/Middleware/* | app/Enums/* | app/Actions/Fortify/* | app/Providers/FortifyServiceProvider.php | config/auth.php | config/fortify.php | contracts/permissions.json) area="authentication or authorization" ;;
      config/*) area="database or operations config" ;;
      deploy/* | Dockerfile | docker/* | .dockerignore) area="image and deploy files" ;;
      .github/*) area=".github" ;;
    esac
    case ";$reasons;" in *";$area;"*) ;; *) reasons="${reasons:+$reasons;}$area" ;; esac
  fi
done < <(list_files)

# Migrations the release adds over the previous one (names without .php).
list_migrations() { git ls-tree --name-only "$1" database/migrations/ | sed -nE 's#^database/migrations/(.+)\.php$#\1#p' | LC_ALL=C sort; }
if [ "$base" != "-" ] && git cat-file -e "$base^{commit}" 2>/dev/null; then
  new="$(LC_ALL=C comm -13 <(list_migrations "$base") <(list_migrations "$head"))"
else
  new="$(list_migrations "$head")"
fi
count=0
[ -z "$new" ] || count="$(printf '%s\n' "$new" | wc -l | tr -d ' ')"

if [ -n "$reasons" ]; then echo "class=owner-authorization"; else echo "class=routine"; fi
echo "reasons=$reasons"
echo "migrations=$count"
echo "migration_names=$(printf '%s' "$new" | paste -sd, -)"
