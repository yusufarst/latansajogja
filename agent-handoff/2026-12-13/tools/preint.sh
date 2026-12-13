#!/bin/bash
# preint.sh WORKTREE BRANCH BASE_REF : pre-integrate a PR branch on top of BASE_REF in its own worktree.
set -u
wt=$1; branch=$2; base=$3
S=<scratchpad>
cd /home/user/latansajogja || exit 1
git fetch -q origin "$branch"
[ -d "$wt" ] || git worktree add -q "$wt" -b "$(basename "$wt")-int" "origin/$branch"
cd "$wt" || exit 1
[ -e vendor ] || cp -al /home/user/latansajogja/vendor vendor
[ -e node_modules ] || cp -al /home/user/latansajogja/node_modules node_modules
cp /home/user/latansajogja/.env .env
git merge --no-edit "$base" 2>&1 | grep -E "CONFLICT|Merge made|Already"
conflicted=$(git diff --name-only --diff-filter=U)
if [ -n "$conflicted" ]; then
  for f in $(echo "$conflicted" | grep -E '^contracts/(capability-matrix|forms)\.json$|^contracts/props/|^docs/BACKEND-CAPABILITY-MATRIX\.md$'); do git checkout --theirs "$f"; done
  echo "$conflicted" | grep -q '^tests/contract-pending.json$' && python3 $S/pendingmerge.py tests/contract-pending.json
  md=$(echo "$conflicted" | grep '\.md$' | grep -v BACKEND-CAPABILITY-MATRIX)
  [ -n "$md" ] && python3 $S/rowmerge.py $md
  rest=$(git diff --name-only --diff-filter=U | xargs -r grep -l '^<<<<<<<' 2>/dev/null)
  if [ -n "$rest" ]; then echo "UNRESOLVED: $rest"; exit 2; fi
  git add -A && git commit -q --no-edit
fi
echo "duplicate migration prefixes:"; ls database/migrations | sed 's/_[a-z].*//' | sort | uniq -d
npm run -s contracts >/dev/null && npm run -s contracts:check 2>&1 | tail -1
export DB_PASSWORD=ci-only-synthetic
P=$S/php84/php
for v in CAPABILITY_MATRIX_WRITE:T-CAP-01 FORMS_CONTRACT_WRITE:T-CAP-02 PROPS_CONTRACT_WRITE:T-CAP-03; do
  env "${v%%:*}=1" timeout 900 $P artisan test --compact --filter="${v##*:}" 2>&1 | sed 's/\x1b\[[0-9;]*m//g' | grep "Tests:"
done
git status --short
