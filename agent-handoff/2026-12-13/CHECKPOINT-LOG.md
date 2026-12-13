# Integration checkpoints (owner authorization 2026-12-13)
- #35 merged: squash d77f451 (head 9ff0509, gate green run on exact head; main unchanged since)

## 2026-12-13 #36 merged
- PR #36 head 0ee6e65 (gate green, all 7 checks success), squash 44f2156 on main (base d77f451).
- Next: #37 (fix-audit-batch-4, head 2342754): merge origin/main, resolve, CI, merge.
- b7 worktree: local commits 6f42d4e (J-03 tests) + uncommitted fix (clientLocked -> invoices non-draft) + docs edits; contracts A-PRJ-03 enabled_when still to update.
- #44 closed with reproduction comment (3 failed: IssuesTest DEF-009 500 via stock_records_freeze; PurchasesTest DEF-009; T-CAP-01).
- #37 merged main -> fbc5ab4 pushed, CI running.
- Local test runner: <scratchpad>/php84/php (PHP 8.4.5 from plucky debs, PHPRC), local PG16 cluster `pg_ctlcluster 16 main start`, role latansajogja/ci-only-synthetic, db latansajogja_test; DB_PASSWORD=ci-only-synthetic; worktrees must be under a path without digit-only dirs (use /home/user/wt-*), vendor via `cp -al`.
- Batch 7 J-03: worktree /home/user/wt-b7 branch b7-j03 (0347725 test, 657a788 fix) — verified locally red on old code, green on fix. Not pushed yet.
- #37 merged: head fbc5ab4, squash 01d8aa3.
- #38 merged: head 78709b5, squash 428ec4e.
- #39 merged: head 27c52e3, squash 41e031f.
- Pre-integrated chain (local): wt-b6b (pushed b81a528 #40, CI running) -> wt-b6c (wt-b6c-int) -> wt-b6d (wt-b6d-int) -> wt-b7 (b7-j03; J-03 test 0347725 pushed to fix-audit-batch-7 for red CI evidence).
- After each squash: merge origin/main into next worktree with `git checkout --ours` on conflicts (ours ⊇ squashed tree; verify `git diff HEAD^1 HEAD` empty), markmerged.py, sed Sekarang, push, watch CI.
- Workers (background, sonnet): GAP-005 in /home/user/wt-rpt (DB latansajogja_rpt_test), GAP-010 in /home/user/wt-oar (DB latansajogja_oar_test), GAP-021 in /home/user/wt-kwp (DB latansajogja_kwp_test); all based on b7-j03 head d047008; workers commit locally only.
- Design: <scratchpad>/DESIGN-GAP010-021.md
- #40 merged: head b81a528, squash e9b6885.
- #41 merged: head c885b4e, squash 700b05b.
