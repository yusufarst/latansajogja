# Continuation handoff — Latansa Jogja R1

## Current entry point · 2027-01-02

Start with [AGENTS](../AGENTS.md), [STATUS](STATUS.md), [04-UI-UX](04-UI-UX.md) and [07-DEPLOYMENT](07-DEPLOYMENT.md). They take precedence over the historical handoff below. Keep the integrated application and the frozen design separate. Release evidence belongs in STATUS. No credential or real business record belongs in this repository.

This document owns the state a replacement agent needs to continue Latansa Jogja R1 without losing or repeating work. It was written on 2026-12-10 (WIB) at a quota-safe checkpoint ordered by the owner. Requirements stay in docs/01–10, `contracts/` and AGENTS.md; this file only points to them.

## 1. Ownership

- **Current implementation owner (since 2026-12-10, owner authorization in [issue #18](https://github.com/yusufarst/latansajogja/issues/18#issuecomment-7579504038)):** the Claude Code cloud session on the Aurra Beauty account, environment `LATANSA-JOGJA-R1`. The `yusufarst` session that built S1–S13 stays on standby.
- **Live checkpoints** are posted as comments on issue #18 (latest commit per branch). Branches: `s14-hardening` (S14, merged as #19), `s15-operations` (S15, merged as #20), `fix-release-pin` (LJ-010, merged as #21), `s20-backup` (the S20 worker's branch, built on the S15 checkpoint; kept as history) and `s20-backup-recovery` (S20 replayed onto `main`, merged as #23) and `fix-final-visual` (the final visual review fixes and this handback). The release pull request #22 (`release/next`) is never merged without the owner's separate authorization.
- **Ownership is not transferred.** A replacement agent (for example the Aurra Beauty account) takes over only after **explicit owner authorization** in its own session.
- **One writer per branch.** Never let two sessions modify the same implementation branch at the same time. Before starting, check the coordination issue for the latest owner decision.

## 2. Repository state

| Item | Value |
| --- | --- |
| Repository | `yusufarst/latansajogja` |
| `main` | `0d2442e` (S20, PR #23); main CI green (run 48662160648) |
| Merged slices | S1–S15 and S20 (PRs #1–#23); each squash-merged after a green `gate` |
| Open pull requests | the final visual review fixes (`fix-final-visual`); release PR #22 (`release/next`), never merged without the owner's separate authorization |
| Production | nothing deployed |
| Status | R1 coding complete; **MENUNGGU OTORISASI DEPLOYMENT** once the final visual review PR is merged |

## 3. S14 Hardening: checkpoint content (historical; S14 merged as #19)

The S14 worker was stopped at the owner's quota directive. Its uncommitted work is committed on `s14-hardening` as a **WIP checkpoint**. Nothing in it was re-run or reviewed by the lead: **treat every part as unverified** until the checks of §6 pass.

Present in the checkpoint:

- **LJ-007 fix:** `database/migrations/2026_12_10_000001_freeze_stock_record_lines_by_transaction.php` and a change to `tests/Concurrency/ParallelStockTest.php`. These freeze posted stock record lines by transaction instead of by second.
- **Security tests (new):** `tests/Feature/Security/{InputOutputTest,RateLimitTest,ScopeMatrixTest}.php` and `tests/Support/MatrixRecords.php`. `AuthorizationMatrixTest` and `HeadersAndErrorPagesTest` are extended.
- **Next-step rules:** `tests/Feature/Projects/NextStepRulesTest.php` and `tests/Unit/Projects/NextStepPrecedenceTest.php` (T-PRJ-04).
- **UI states and reachability:**
    - `resources/js/hooks/use-list-load.ts`, applied to the list pages (clients, documents, invoices, products, projects, purchases, stock, suppliers);
    - `tests/e2e/reachability.spec.ts` and `tests/e2e/ui-helpers.ts`. The worker was restructuring the reachability spec (serial; a restricted admin created through the _Pengguna_ dialog; an Inertia marker fix) when it was stopped. **This spec is unfinished.**
- **Copy review:** `tests/js/copy-review.test.ts`, `lang/id/errors.php`, `app/Support/ErrorPages.php`.
- **Small fixes:**
    - `stage-rail.tsx` (the _Pilih tahap_ placeholder on the phone);
    - `DeliveryController` (the duplicate S-33 message);
    - route throttles in `routes/*.php`;
    - `AppServiceProvider`;
    - `DemoSeeder`.
- **Docs edited by the worker:** docs/02, docs/03, docs/04 and docs/05.
- **`tests/contract-pending.json`:** S14 entries edited.

**Not yet done in S14** (docs/08 §2 row S14):

1. The E2E journeys J2–J6 and J13–J15 on `phone` and `desktop` (none written yet).
2. Finishing `reachability.spec.ts` (T-UI-01…T-UI-04).
3. Checking that the CI e2e jobs stay under ~15 min each. If they would not, shard the matrix (`--shard`) and keep `gate` needing every e2e job; document it in docs/07.
4. A full check run (§6), a lead review of the diff, and a visual review of the error pages and list states at 390, 820 and 1440 px.
5. docs/08 §10: fill the S13 row (merge `b3a52d0`; first run red on `fd75aee`, an e2e race in T-SRCH-01 fixed by `77d1607`; main CI run 48445331452) and add the S14 row. Update docs/STATUS.md, then open the PR "S14: hardening".

## 4. Remaining R1 slices after S14 (historical; all merged, final visual review done)

- **S15 Operations** (docs/08 §2 row S15):
    - root `Dockerfile` with the pinned `age` and PostgreSQL 18 client binaries, `.dockerignore`, `deploy/`;
    - no migration at start-up; `/up` returns 503 `SCHEMA_BEHIND`;
    - `ops:work` and `app:migrate` (docs/10 §4);
    - `release.yml`, `release-approval.yml`, `smoke.yml` (no Coolify token in GitHub; the GitHub App source deploys a merged release, COMMON-STANDARD §12.4);
    - `app:integrity`, `app:prune`, `system_runs`, the backup line in _Perlu perhatian_, `/up` and `/version`;
    - tests T-OPS-01…04 and T-DP-03/04.
    - Also align docs/10 with COMMON-STANDARD 1.5.0 §12.3–§12.10.
- **S20 Backup & Pemulihan** (docs/08 §2 row S20, docs/10): the owner-only S-76, as described there; tests T-BAK-01…07. It must pass before CODING SELESAI — SIAP DEPLOYMENT.
- **Then:**
    - the mandatory final visual review of every role at three widths with locale `id-ID` (STATUS §8b; open UX-06 realistic showcase seed and UX-07 locale);
    - a report with status **MENUNGGU OTORISASI DEPLOYMENT**;
    - stop there.

## 5. Requirements that must hold

- **Sources of truth:** AGENTS.md; COMMON-STANDARD **1.5.0** (in the Kasir Latansa repository, linked and never copied; SHA-256 `15171eabd46f5d4300634aa3943042b2af118ed1b45611674485635aff7ce131`); docs/01–10; `contracts/actions.json` and `contracts/permissions.json`.
- **Product rules:**
    - input once, generate many;
    - finals never change silently;
    - no fake events;
    - the issuing company is the identity;
    - integer rupiah, and the figures of docs/01 §6 never mixed;
    - a scan never commits;
    - every action follows its contract; out of scope = 404.
- **Security and data protection** (AGENTS.md, docs/10):
    - synthetic data only;
    - no agent access to production, the VPS, Coolify or DNS;
    - destructive commands only on disposable databases (`DB_DISPOSABLE=true`, `APP_ENV` local/testing);
    - additive migrations;
    - never weaken `App\Support\DataProtection`, `database/sql/roles.sql` or the T-DP/T-BAK tests;
    - Gitleaks before every push;
    - logos, letterhead, signatures and stamps never in the repository (text wordmark fallback).
- **Design:** Inter, Lucide, shadcn, Corporate Navy; mobile-first; _No._ column; five list states; responsive dialogs; sticky phone bars; ≥44 px targets; reduced-motion aware.
- **Git:**
    - one branch and one pull request per slice;
    - squash-merge only after a green `gate`;
    - never bypass a check or force-push `main`;
    - commits use the configured identity with no AI co-author or attribution trailers;
    - the release pull request is merged only on the owner's explicit word for that release.
- **Kasir Latansa:**
    - never touch its repository, branches or resources;
    - Kasir VS15 is owned by the Aurra Beauty Kasir session;
    - the release order stays **Kasir first**;
    - shared infrastructure safeguards stay (shared lock `/srv/latansa/shared/locks`, Coolify concurrent builds = 1).
- **Cost:** Rp0. No paid services, no Fast mode, no overages.

## 6. Runtime setup and recovery (cloud session)

```bash
git fetch origin s14-hardening && git checkout s14-hardening
composer install && npm ci
cp .env.example .env   # set APP_ENV=local, DB_DISPOSABLE=true, a disposable DB name
php artisan key:generate
npm run contracts && php artisan wayfinder:generate --with-form && npm run build
```

- **PostgreSQL 18:** in this environment it ran as a docker container `pg18` with user `latansajogja`.
- **After a container restart:**
    1. Remove the stale pid files: `rm -f /var/run/docker.pid /var/run/docker/containerd/containerd.pid`.
    2. Start `dockerd` in the background.
    3. Run `docker start pg18` and wait for `pg_isready`.
- **Dev server:** the PHP built-in server with `DB_DATABASE` exported. `php artisan serve` drops it (LJ-004).
- **Checks** (CI runs the same):
    - Pest: `DB_DATABASE=<test db> DB_DISPOSABLE=true php -d memory_limit=1G artisan test --parallel --processes=4 --exclude-testsuite=Concurrency`, then `--testsuite=Concurrency` serially.
    - Front end: `npx vitest run`, `npm run lint`, `npm run types:check`, `vendor/bin/pint --test`, `npm run format:check`, `npm run contracts:check`.
    - E2E: reseed with `DB_DATABASE=<dev db> DB_DISPOSABLE=true DEMO_PASSWORD=<synthetic> php artisan migrate:fresh --seed --seeder=DemoSeeder --force`, then `E2E_BASE_URL=http://127.0.0.1:<port> DEMO_PASSWORD=<synthetic> npx playwright test --trace off --project=phone|desktop`.
    - Secrets: `gitleaks git --redact .` before every push.

### 6.1 Runtime in the Aurra Beauty session (network policy blocks Debian, Alpine and PPA mirrors)

- **PHP 8.4:** compiled from the source tarball inside the official `php:8.4-cli` image (`docker cp $(docker create php:8.4-cli):/usr/src/php.tar.xz .`), configured with `--prefix=/opt/php84` and the CI extensions (`pdo_pgsql`, `pgsql`, `gd` with JPEG/WebP/FreeType, `exif`, `intl`, `zip`, `bcmath`, `pcntl`, `sodium`), build libraries from the Ubuntu archive; `/usr/local/bin/php` links to it and `memory_limit=1G`.
- **PostgreSQL 18:** container `pg18` (`postgres:18`, user `latansajogja`, synthetic password); databases `latansajogja_dev`, `latansajogja_test`, `latansajogja_s15`, `latansajogja_s15_test`, all disposable.
- **After a container restart:** remove the stale docker pid files, start `dockerd`, `docker start pg18`, then the dev server from `public/`: `cd public && DB_DATABASE=latansajogja_dev PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` (it must start in `public/`).
- **Playwright:** `PW_CHROMIUM_PATH=/opt/pw-browsers/chromium-1243/chrome-linux64/chrome`.
- **Backup tests (S20):** the host's `pg_dump` is version 16; the Backup suite needs the PostgreSQL 18 client. Small wrappers in the session scratchpad (`pg18bin/pg_dump`, `pg_restore`, `psql`) run the client inside the `pg18` container (`docker exec -i pg18 …`); point `BACKUP_PG_DUMP_BIN` and `BACKUP_PG_RESTORE_BIN` at them. `age`, `rclone` and `jq` come from the Ubuntu archive. CI installs the real PostgreSQL 18 client.
- **Gitleaks:** 8.30.1 from the GitHub release with the SHA-256 of `ci.yml`; `gitleaks git --pre-commit --staged --redact .` before every commit and push.
- **Kasir Latansa** is read only from a shallow, read-only clone in the session scratchpad (COMMON-STANDARD 1.5.0 SHA-256 checked equal); nothing is pushed there.

## 7. Agent tooling

- **Router Picks Adaptive v6.0.0** (CLAUDE.md §Model routing):
    - The lead is `claude-opus-5-5` at high effort. It owns architecture, invariants (money, stock, numbering, authorization, scope, migrations), review and acceptance.
    - Workers use the plugin profiles `sonnet-55-{low…max}` and `haiku-55-*`. Slices S8–S14 used `router-picks-adaptive:sonnet-55-xhigh` workers.
    - Haiku never owns critical logic.
    - There is no cheap-first ladder and no nested agents.
    - Pass the Indonesian-reporting and data-protection rules to every worker.
- **codebase-memory-mcp v0.12.1** (AGENTS.md _Code graph_):
    - Cloud sessions only. Install with `scripts/agent/cbm-install.sh` (pinned, checksum-verified) and never run its own `install`.
    - Use it in CLI mode: `$HOME/.local/share/cbm/cbm cli <tool>`.
    - Index this repository only, re-index after pulling, and keep the index outside the repository.
    - Confirm every finding in the source.

## 8. Known defects and risks

- **LJ-007**: SOLVED in S14 (#19). Open and solved issues are tracked in docs/STATUS.md §11.
- **S13 default:** voiding a payment or invoice of a completed project stays allowed, because the contract refuses it only for _Batal_; reopening is the correction path. This is an owner question.
- **E2E duration:** each CI e2e job is sharded in two per project (6–10 min each). New journeys need lean specs or more shards.
- **Local PHP memory:** Pest needs `-d memory_limit=1G` in the docker PHP of the cloud session (ProductPhotosTest). CI is unaffected.
- **Owner questions open:** Q-24 (separate GitHub identity for agents), Q-25 (standing deployment policy), Q-11 (optional bucket), palette approval (COMMON-STANDARD §6.3).

## 9. Deployment prerequisites (owner only)

None of these is done, and none may be done by an agent (details in docs/STATUS.md §12 and §14):

- Kasir Latansa released first.
- Recovery key created and stored in two places; external copy stored and verified (HW-08).
- Go-live decision and server preparation (S19), including the Coolify GitHub App source with watch path `deploy/**` and the owner's decision to turn its automatic deployment on.
- Confirm or change the S15 defaults (STATUS §12) and answer Q-24, Q-25 and Q-11.
- A separate owner authorization for the Latansa Jogja release. No agent connects to production, Coolify or DNS.

## 10. Continuation instructions for an authorized replacement agent

1. Read the coordination issue, AGENTS.md, CLAUDE.md, this file and docs/STATUS.md. Confirm in your session that the owner authorized you to take over.
2. Check that no other session is pushing to `s14-hardening`: compare the latest commit with the coordination issue.
3. Set up the runtime (§6) and run the full checks on `s14-hardening`.
4. Review the WIP diff against §3 and §5. Finish the reachability spec and the J2–J6, J13–J15 journeys. Fix what fails.
5. Update docs/08 §10 and STATUS in the same branch.
6. Push, open "S14: hardening", wait for a green `gate`, and squash-merge.
7. Continue with S15 and S20 as in §4, and report to the owner in Indonesian with the status labels of CLAUDE.md.
8. Stop at **MENUNGGU OTORISASI DEPLOYMENT**.

R1 coding reached this point on 2026-12-11. A later session starts by reading the CI status and issue #18; it never merges release PR #22 or touches production without the owner's separate authorization.
