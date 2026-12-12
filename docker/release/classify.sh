#!/usr/bin/env bash
# Release classification (docs/10-DATA-PROTECTION.md §11): a release is routine only when none of its changed paths is
# one that always needs the owner's separate authorization. Prints `key=value` lines for release.yml:
#   class=routine|owner-authorization   reasons=<semicolon separated list>   migrations=<count>   migration_names=<comma separated>
# Usage: classify.sh <base-sha|-> <head-sha>   ("-" or an unknown base: the first release, everything counts as changed)
# Run it inside a checkout that has both commits. It reads git history only.
set -euo pipefail
base="${1:--}"
head="${2:?usage: classify.sh <base-sha|-> <head-sha>}"

# Every changed path, NUL-separated and unquoted, so a path with quotes, spaces or other special characters is still read
# as itself. Renames are listed as a deletion and an addition, so the old path of a moved file is classified too.
list_files() {
  if [ "$base" != "-" ] && git cat-file -e "$base^{commit}" 2>/dev/null; then
    git diff --name-status -z --no-renames "$base" "$head" | while IFS= read -r -d '' _status && IFS= read -r -d '' path; do
      printf '%s\0' "$path"
    done
  else
    git ls-tree -r -z --name-only "$head"
  fi
}

# Paths that never make a routine release (docs/10 §11): the database, the business domain, the data-protection guards and
# operations code, authentication and authorization, and the delivery pipeline itself.
sensitive='^(database/|app/Domain/|app/Ops/|app/Support/DataProtection|app/Console/Commands/(Migrate|Integrity|OpsLock|OpsWork|Prune|Backup)|app/Policies/|app/Http/Middleware/(CompanyScope|EnsureActiveUser|EnsureOwnerTwoFactor|EnsurePasswordChanged)|app/Enums/(Capability|Role)\.php|app/Actions/Fortify/|app/Providers/FortifyServiceProvider\.php|config/(auth|fortify|database|ops)\.php|contracts/permissions\.json|deploy/|\.github/|Dockerfile$|docker/|\.dockerignore$)'

reasons=""
while IFS= read -r -d '' path; do
  [ -n "$path" ] || continue
  if [[ $path =~ $sensitive ]]; then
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
# A name outside a-z, 0-9 and _ becomes a marker (`!invalid-<hash>`) that the check below refuses.
list_migrations() {
  git ls-tree -z --name-only "$1" database/migrations/ | while IFS= read -r -d '' path; do
    case "$path" in
      database/migrations/*.php)
        name="${path#database/migrations/}"
        name="${name%.php}"
        if [[ $name =~ ^[0-9a-z_]+$ ]]; then echo "$name"; else echo "!invalid-$(printf '%s' "$name" | sha256sum | cut -c1-12)"; fi
        ;;
    esac
  done | LC_ALL=C sort
}
if [ "$base" != "-" ] && git cat-file -e "$base^{commit}" 2>/dev/null; then
  new="$(LC_ALL=C comm -13 <(list_migrations "$base") <(list_migrations "$head"))"
else
  new="$(list_migrations "$head")"
fi
count=0
[ -z "$new" ] || count="$(printf '%s\n' "$new" | wc -l | tr -d ' ')"
# A migration name is only lower-case letters, digits and underscores: release.yml builds paths and notes from it, so any
# other name stops the release here instead of reaching a shell.
if [ -n "$new" ] && printf '%s\n' "$new" | grep -Evq '^[0-9a-z_]+$'; then
  echo "classify.sh: a migration file name has characters other than a-z, 0-9 and _; rename it before releasing" >&2
  exit 1
fi

if [ -n "$reasons" ]; then echo "class=owner-authorization"; else echo "class=routine"; fi
echo "reasons=$reasons"
echo "migrations=$count"
echo "migration_names=$(printf '%s' "$new" | paste -sd, -)"
