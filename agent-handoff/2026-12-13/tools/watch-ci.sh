#!/bin/bash
# Prints one line per commit when its `checks` job finishes and one when every check run has finished.
cd /home/user/latansajogja || exit 1
state=<scratchpad>/watch-state
mkdir -p "$state"
while true; do
  remaining=0
  for sha in "$@"; do
    if [ -f "$state/all-$sha" ]; then
      continue
    fi
    remaining=1
    runs=$(gh api "repos/yusufarst/latansajogja/commits/$sha/check-runs" --jq '.check_runs[] | "\(.name)|\(.status)|\(.conclusion)"' 2>/dev/null)
    checks=$(echo "$runs" | grep '^checks|completed|' | cut -d'|' -f3)
    if [ -n "$checks" ] && [ ! -f "$state/checks-$sha" ]; then
      echo "$sha checks=$checks"
      touch "$state/checks-$sha"
    fi
    pending=$(echo "$runs" | grep -vc '|completed|')
    if echo "$runs" | grep -q '^gate|completed|' && [ "$pending" = "0" ]; then
      echo "$sha ALL: $(echo "$runs" | cut -d'|' -f1,3 | tr '\n' ' ')"
      touch "$state/all-$sha"
    fi
  done
  if [ "$remaining" = "0" ]; then
    break
  fi
  sleep 60
done
