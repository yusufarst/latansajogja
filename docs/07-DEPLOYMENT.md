# 07 — Deployment and operations

## Current release procedure · 2027-01-02

The Owner authorized conditional delivery of this application. Keep Basic Auth in place and preserve existing accounts, keys, database, volumes and workers. Confirm the deployed revision and automatic deployment settings before merging. Test the migration separately and release only after mandatory checks clear. The coordinator records the actual release and smoke results in [STATUS](STATUS.md).

For this release only, the Owner waived a separate fresh, verified off-service backup as a gate for obsolete data once a read-only check confirms no operational records or important uploaded documents. Protect any unexpected data first. Preserve identities, secrets, private files and the prior image, keep the migration guards and enable normal automatic backups.

For application rollback retain the additive schema and all newly recorded files. Restore a compatible prior image and its worker versions together. If that version cannot respect the active series or render the new data safely, hold affected writes and deploy a compatible repair. Verify the register, storage and access boundaries before reopening writes. Follow [10-DATA-PROTECTION](10-DATA-PROTECTION.md) for recovery. Never reverse this migration by discarding evidence.

Status: PROPOSED for owner review · Updated: 2026-12-05 (production data protection, separate database identities, ops container, deploy through the Coolify API from a protected environment, encrypted backup packages and safe recovery: [10-DATA-PROTECTION](10-DATA-PROTECTION.md), which overrides this file where they differ)

The shared release, backup, preview and server rules are in [COMMON-STANDARD §12][cs12] and are not repeated here. Data protection, database identities, backups and recovery are owned by [10-DATA-PROTECTION](10-DATA-PROTECTION.md). This file owns Latansa Jogja's boundaries, release pipeline, one-time setup, variables, release, backup and rollback steps, monitoring, go-live sequence, preview use and Hostinger Agent prompt. Runtime design: [02-ARCHITECTURE §1](02-ARCHITECTURE.md#1-system-context); gates and device checks: [06-TEST-SECURITY](06-TEST-SECURITY.md).

Sanitized: host addresses, access details, resource identifiers, credentials and live inventories are never written in this repository; they stay in the owner's private runbook (§11).

## 1. Boundaries

| Latansa Jogja may use | Never touched |
| --- | --- |
| Its own Coolify project `latansajogja`, destination network `latansajogja-net`, applications `latansajogja` (web) and `latansajogja-ops` (schedule, backups, recovery, migrations), PostgreSQL resource `latansajogja-db`, volumes `latansajogja-files` and `latansajogja-backups`, and the shared operations lock file agreed with Kasir Latansa ([10 §10](10-DATA-PROTECTION.md#10-operations-lock)) | Kasir Latansa and every legacy resource on the VPS, including the MultipleCorp applications, their staging, databases, volumes and networks |
| The DNS record `app.latansajogja.co.id`, after a conflict check | Any other DNS record |
| The public repository, its Actions and its GHCR package `latansajogja` | Global Coolify, Traefik and firewall settings; Docker prune; deleting volumes or networks, except the temporary restore-drill resource of §6; host reinstall |
| The server setting **Concurrent builds = 1**, shared with Kasir Latansa, only with owner approval | Whole-VPS restore as a routine rollback; destructive database resets in production; a permanent staging environment |

The legacy application keeps running until the owner decides otherwise. Production never holds practice or test data (§9) and is never wiped.

## 2. Release pipeline

```mermaid
flowchart LR
  PR["Slice pull request"] --> CI["ci.yml: checks, e2e, secrets, gate"]
  CI -->|"agent squash-merges when gate is green"| M["main"]
  M --> REL["release.yml: image, image smoke, push to GHCR by digest"]
  REL --> RPR["Release PR: deploy/Dockerfile pinned to the digest; gate status, pending until a migration is approved"]
  RPR -->|"merged only on owner authorization"| W["Coolify GitHub App source, watch path deploy/**, queue of one (no token in GitHub)"]
  W --> C["New containers: caches, no migrations (an approved migration runs first through app:migrate)"]
  C --> H{"Healthy on /up?"}
  H -->|"yes"| TR["Traefik switches traffic, old container stops"]
  H -->|"no"| KEEP["Old container keeps serving, deploy marked failed"]
  TR --> SM["smoke.yml and app:integrity in the deploy log"]
  SM -->|"failure"| RB["Hold writes and check compatibility under §7"]
```

### Workflows

**`ci.yml`** runs on pull requests and on `main`:

- `checks`: Pint, ESLint, Prettier and `tsc`; Vitest; Pest (unit, feature, backup, concurrency) with a `postgres:18` service and, since S20, the tools the backup tests run for real: `age` and `age-keygen`, `rclone`, `jq` and the PostgreSQL 18 client from the PGDG repository (`BACKUP_PG_DUMP_BIN` and `BACKUP_PG_RESTORE_BIN` name it), installed on the runner only and never in the image (the job's limit is 20 minutes since S20, because the Backup suite makes, reads and restores real packages); Vite build; `composer audit` and `npm audit --audit-level=high`; contract check (generated files current, every scenario ID has a test, route registry equals `route:list`);
- `e2e`: Playwright Chromium on the `phone` and `desktop` projects, each split into two shards by spec file (`--shard=n/2`, since S14), so four parallel jobs each with its own seeded database and a 20-minute limit, with axe and reduced motion (S20 adds the `age` package for the key check of S-76; the seeder makes eight synthetic packages, so the phone and desktop legs never share one); uploads the report, the screenshot pack and one sample PDF per document type (kept 7 days);
- `secrets`: Gitleaks over the full history, redacted output;
- `gate`: needs all of the above; the only required status check.

**`release.yml`** runs on pushes to `main` outside `deploy/` and `docs/`, and (build and image smoke only) on pull requests that change `Dockerfile`, `deploy/**`, `.dockerignore`, `docker/**` or the workflow itself, so a broken image fails before it reaches `main`. Its jobs, each inside 15 minutes, hand the image on as an artifact of the run:

1. `build`: builds the root `Dockerfile` (bases pinned by digest, `APP_VERSION` set to the commit SHA, no network fetch of release assets). Per COMMON-STANDARD §12.2 the runtime stage runs `install-php-extensions gd exif intl zip bcmath`, sets `PHP_OPCACHE_ENABLE=1` and `AUTORUN_LARAVEL_MIGRATION=false`, adds the pinned `rclone`, `age` and PostgreSQL 18 client binaries (`pg_dump`, `pg_restore`, `psql`), each verified by checksum or version at build time, warms the PDF fonts (`app:warm-fonts`) and labels the image with its source and commit.
2. `smoke` (`docker/smoke/image-smoke.sh`, [02 §15](02-ARCHITECTURE.md#15-configuration) settings, `postgres:18` and `database/sql/roles.sql` through Docker Compose; T-OPS-01, T-DP-03, T-DP-04):
   - the image: non-root user, no `.env`, tests, docs or `contracts/`, the label equals the commit, `AUTORUN_LARAVEL_MIGRATION=false`, fonts warmed;
   - a web container on an empty database does not migrate (`/up` answers 503 `SCHEMA_BEHIND`, no table exists) and refuses plain `migrate`, seeding and the ops commands;
   - the ops container refuses a wrong `--release`, then `app:migrate` builds the schema from empty as the migrator (tables owned by `latansajogja_owner`) and a second run has nothing to do; `/up` 200, `/version` equals the SHA, `app:integrity` passes;
   - the synthetic seed and the finalize-and-download journey against the image (dompdf, fonts and the file folder as in production);
   - T-DP-04: the same image redeployed, then a second image with one additive migration: every row and file keeps its count and hash, the new image stays unhealthy (503) until `app:migrate`, which refuses without a verified backup in production mode and applies the migration on a disposable database.
3. `gate` (main only): waits for the `ci` gate of the same commit (14 minutes; re-run the job when `ci` is still running after that).
4. `publish` (main only, the only job with write permissions): pushes `ghcr.io/yusufarst/latansajogja` by digest; classifies the release by its changed paths (`docker/release/classify.sh`, [10 §11](10-DATA-PROTECTION.md#11-delivery-pipeline-and-data-safety)); opens or updates the single release pull request, which changes only the `FROM` lines of `deploy/Dockerfile` and `deploy/ops/Dockerfile` to `FROM ghcr.io/yusufarst/latansajogja@sha256:…`, lists the commits, the classification, the migration flag with its note and the gate results; and posts the `gate` commit status on it after every check passed (a pull request opened with the workflow token starts no other workflow).

**Deployment** ([COMMON-STANDARD §12.4][cs12]): merging the release pull request is the deployment. Coolify's GitHub App source watches `deploy/**` on `main` for both applications and queues `latansajogja`, then `latansajogja-ops` (Concurrent builds = 1). GitHub holds no Coolify token and no deployment secret, and no workflow calls Coolify. Coolify's automatic deployment of that watch path is turned on by the owner at go-live (§3 step 6); until then the owner starts the deployment of the merged commit in Coolify. Nothing runs a migration: a release with migrations was authorized and migrated beforehand with `app:migrate` (§5 step 4); an image deployed before its migration never becomes healthy (`/up` answers 503 `SCHEMA_BEHIND`) and the old container keeps serving. Because the merge deploys, every check of a release runs before the merge, on the release pull request's required `gate` status:

- `release.yml` posts it after the checks of its `publish` job (the released commit's `ci` gate, the image smoke, T-DP-04, the push by digest, a release commit that changes only the two `FROM` lines) as success, or as **pending** when the release adds migrations and the pull request does not carry the owner's label `migration-approved-<first 12 characters of the SHA>` (the approved migration note, [10 §4](10-DATA-PROTECTION.md#4-schema-changes));
- **`release-approval.yml`** runs when a label of the release pull request changes (never for another branch or a fork, no secret, only `statuses: write`). It checks again that both pins hold one digest of `ghcr.io/yusufarst/latansajogja` built from the released commit, that this commit is on `main` with a green `ci` gate, that the release commit changes only the two pins, and counts the migrations over the digest `main` pins now; then it posts `gate` success, or pending while a release with migrations lacks the label that names it (removing the label sets it back), or failure.

**`smoke.yml`** runs when a release pull request lands on `main` (`deploy/**` changed), or by hand (again after a deployment the owner started later): it holds no secret and posts nothing. It waits until `/version` returns the released SHA (15-minute limit), then runs the read-only checks of G-07 and G-08 ([06 §8](06-TEST-SECURITY.md#8-release-gate)): `/up`, the sign-in page, HSTS, the session cookie flags, HTTP to HTTPS, a TLS certificate valid for at least 14 days, no debug output, and Kasir Latansa's `/up` before and after. The post-deployment `app:integrity` result is read from the Coolify deployment log by the operator (step 6 of §5). While Coolify Basic Auth restricts an app before acceptance ([COMMON-STANDARD §0.2](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#02-deployment-first-overlay-2026-12-11) item 3), it cannot see behind the restriction and holds no credential to try: it checks only the edge (HTTP to HTTPS, a trusted certificate valid for 14 days, `/up`, `/version`, `/login` and `/` answering 401 with a Basic challenge) and reports G-07 and G-08 as **not verified**; a 401 never passes an application check. The application checks then run on the server with `ops:smoke` (§5 step 7). Without Basic Auth it runs every check as before.

### Permissions and protection

- Default workflow permissions `contents: read`; only the `publish` job of `release.yml` gets `packages: write`, `contents: write`, `pull-requests: write` and `statuses: write`, and it never runs for a pull request (the pull-request path of `release.yml` has `contents: read` and `actions: read` to fetch its own artifact, nothing else). Checkout with `persist-credentials: false`; superseded pull-request runs cancelled; each job ≤ 15 minutes (the `e2e` legs of `ci.yml` keep 20).
- No `pull_request_target`, no self-hosted runner, no deployment credential or Coolify token in GitHub (COMMON-STANDARD §12.4 item 2; T-DP-04); actions pinned by commit SHA; Dependabot security updates are never auto-merged.
- `main` requires a pull request and the `gate` status; force pushes are blocked. The execution agent squash-merges slice pull requests when `gate` is green; the release pull request is merged only on owner authorization (G-12).
- Image contents: code, `vendor`, built assets, generated contract files and fonts. Never `.env`, keys, tests, docs, `contracts/` or private files (`.dockerignore`).
- Deployment secrets: none in GitHub. Coolify pulls the public GHCR image by digest (GH-3) and its GitHub App receives only the signed push events of this repository.

## 3. One-time setup (owner or Hostinger Agent)

Server steps are run by the Hostinger Agent with the prompt of §13, or by the owner, each after the owner's approval ([COMMON-STANDARD §12.7][cs127]).

**GitHub** (the owner, or the execution agent with the owner's account):

- **GH-1** Settings → Actions → General: workflow permissions read-only by default; allow GitHub Actions to create and approve pull requests.
- **GH-2** Branch protection or a ruleset on `main` as in §2; private vulnerability reporting and Dependabot security updates on.
- **GH-3** After the first image push, set the GHCR package `latansajogja` to **Public** and link it to the repository, so Coolify pulls without credentials.
- **GH-4** Codespaces: no prebuilds; the spending limit stays at 0 (check in GitHub billing settings).

**Server, through the existing Coolify:**

1. **Inventory, read-only.** Collect the Coolify version; free CPU, RAM and disk; existing project, destination and resource names; the server's Concurrent builds value; Kasir Latansa's health on its `/up`; DNS and CAA records for `app.latansajogja.co.id`. Stop if the headroom rule of [COMMON-STANDARD §12.8][cs128] fails or a name used in this section already exists.
2. **Destination:** a new Docker network `latansajogja-net` on the existing server.
3. **Project:** `latansajogja`, environment `production`.
4. **Database:** standalone PostgreSQL 18 resource `latansajogja-db` on `latansajogja-net`; public access off; limits 1 vCPU / 768 MB; custom configuration `shared_buffers = 192MB`, `max_connections = 30`. In its terminal, as the superuser: create database `latansajogja`, run `database/sql/roles.sql` connected to it, set each login's password with `\password` (generated, stored only in Coolify), and mark the database `COMMENT ON DATABASE latansajogja IS 'latansajogja:production'` ([10 §2–§3](10-DATA-PROTECTION.md#2-database-identities)). Then, in the ops container once it exists, `php artisan app:migrate --release=<sha>` creates the schema.
5. **Source:** a Coolify GitHub App limited to `yusufarst/latansajogja`; the owner confirms the installation on GitHub. Watch paths need it; a public-URL source has none.
6. **Application `latansajogja`:** source the GitHub App, branch `main`; build pack Dockerfile with base directory `/deploy`; destination `latansajogja-net`; port 8080; domain `https://app.latansajogja.co.id`; health check `/up`; watch path `deploy/**`; auto-deploy **off** until the owner turns it on at go-live ([COMMON-STANDARD §0.2](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#02-deployment-first-overlay-2026-12-11) item 4: the trigger is the GitHub App push of a merged release pull request, never a token in GitHub; until then the owner starts each deployment in Coolify); rolling update; limits 1 vCPU / 1 GB; post-deployment command `php artisan app:integrity`; database login `latansajogja_app`. No Coolify API token is created for GitHub.
   - **Ops application `latansajogja-ops`:** same source and watch path `deploy/**`, base directory `/deploy/ops` (its `Dockerfile` pins the same digest as `/deploy` and adds the command `php artisan ops:work`, a graceful stop on SIGTERM and a heartbeat health check), no domain and no port, variable `OPS_CONTAINER=true` (only here), limits 0.5 vCPU / 512 MB, the logins `latansajogja_backup`, `latansajogja_recovery` and `latansajogja_migrator` (variables `DB_BACKUP_*`, `DB_RECOVERY_*`, `DB_MIGRATOR_*`) and `latansajogja_app` as its default connection (the rows its jobs write), the two volumes below and the shared operations-lock directory as a bind mount whose in-container path is `OPS_LOCK_FILE`. Save it without deploying: the first deployment is the merge of the first release pull request (step 13).
7. **Volumes:** persistent storage `latansajogja-files` mounted at `/var/www/html/storage/app/private` and `latansajogja-backups` mounted at `/var/www/html/storage/backups`, on both applications. The image creates those folders owned by its non-root user, so new volumes start with the right owner. Deployments never remove or recreate them. One volume cannot be read-only for one resource and writable for the other, so the separation is in the code: the web resource only reads `packages/` (downloads) and writes `incoming/` (upload chunks) and `recovery/` (the control file of a queued recovery); everything else on the volume is written by the ops resource. **Upload size:** the recovery upload sends 8 MiB chunks as the body of a `PUT`; the base image's request limit (100 MB) and Traefik's defaults allow it, so no proxy setting is lowered or needs raising. The key check of a package (A-BAK-13) is one web request bounded by 15 minutes of work; for a package so large that the web resource's request time limit is not enough, use the runbook ([10 §12](10-DATA-PROTECTION.md#12-disaster-recovery-runbook-application-unavailable)).
8. **Variables:** the names of [02 §15](02-ARCHITECTURE.md#15-configuration) with production values (§4); secrets generated on the server and stored only in Coolify; the bucket keys entered by the owner (Q-11).
9. **Schedule:** no scheduled task on the web application; `latansajogja-ops` runs the Laravel schedule itself (`ops:work`). One Coolify scheduled task on `latansajogja-ops`, named `smoke`, command `php artisan ops:smoke`, run on demand after each deployment while Basic Auth is on (any rare frequency, for example `0 0 1 1 *`: a run only reads). Its variables (§4): the owner enters `SMOKE_BASIC_AUTH` (this app's Basic Auth, `username:password`) and `SMOKE_SIBLING_BASIC_AUTH` (Kasir Latansa's) as secrets; `SMOKE_CONNECT_TO=coolify-proxy:443`.
10. **DNS (owner, at Cloudflare):** the domain’s authoritative nameservers are Cloudflare’s, so a record in Hostinger’s DNS zone has no effect. Confirm that no record or blocking CAA exists for `app.latansajogja.co.id`; if one exists, stop and ask the owner. Create only `A app → <VPS IPv4>` with proxy status **DNS only**, so Traefik obtains the certificate. Never change the root or `www`.
11. **Shared deployment lock:** Server → Advanced → **Concurrent builds = 1**. It affects Kasir Latansa too, so it needs owner approval; if Kasir's setup already set it, only confirm the value. *Set to 1 on 2026-12-11 under the owner’s Phase 1 authorization.*
12. **Backups:** the app's encrypted packages run from `latansajogja-ops` at 02:30 WIB once the owner has created the recovery key in *Backup & Pemulihan* ([10 §8.2](10-DATA-PROTECTION.md#82-schedule-retention-and-copies)). As an extra, independent layer, Coolify's scheduled backup of `latansajogja-db` runs at 04:30 WIB (cron `30 21 * * *` when the server clock is UTC) keeping 7 copies. The optional off-site bucket of Q-11 receives the newest encrypted package.
13. **First release**, when the owner authorizes it:
    1. Merge the first release pull request and wait until the deployment is healthy.
    2. The owner opens the application terminal in Coolify and runs `php artisan app:create-owner --private`. Enter the verified email and name, then enter the authorized initial password twice at hidden prompts.
    3. The owner signs in, sets a new password and 2FA, and stores the recovery codes offline.
14. **Verify** G-07 to G-10 ([06 §8](06-TEST-SECURITY.md#8-release-gate)), including the first recovery rehearsal (§6), and record the setup date in the private runbook.

## 4. Variables

Names, meanings and production values are listed once, in [02 §15](02-ARCHITECTURE.md#15-configuration); `.env.example` mirrors them with placeholders.

| Where | What |
| --- | --- |
| Coolify, marked secret | Web: `APP_KEY`, `APP_PREVIOUS_KEYS` (only during a rotation), `DB_PASSWORD` of `latansajogja_app`, SMTP password when SMTP exists (Q-12). Ops: `APP_KEY` and the passwords of `latansajogja_app` (default connection), `latansajogja_backup`, `latansajogja_recovery` and `latansajogja_migrator`; the bucket keys when Q-11 is used; while Basic Auth restricts the apps, `SMOKE_BASIC_AUTH` and `SMOKE_SIBLING_BASIC_AUTH` (`username:password`, entered by the owner only, removed after go-live). Never the same password for two roles |
| Coolify, plain | Every other key of 02 §15, including the image runtime keys and, on the ops resource only, `OPS_CONTAINER=true`, `OPS_LOCK_FILE`, `DB_RECOVERY_OWNER_ROLE` (`latansajogja_owner`), `BACKUP_OFFSITE_REMOTE` (only when Q-11 is used), the optional `APP_IMAGE_DIGEST` and `SMOKE_CONNECT_TO=coolify-proxy:443`; `BACKUPS_PATH` stays empty because the volume is mounted at the default |
| Baked into the image | `APP_VERSION` (the commit SHA) |
| GitHub Actions | The release job pushes with the workflow token; no deployment secret and no Coolify token (COMMON-STANDARD §12.4) |
| Codespace and CI | Generated or synthetic values only, never production values |
| Owner, offline (password manager or a sealed paper copy) | `APP_KEY`, the backup recovery key, the bucket keys and the owner's 2FA recovery codes: needed to restore if the server is lost ([10 §12](10-DATA-PROTECTION.md#12-disaster-recovery-runbook-application-unavailable)) |

Rotation: the database password and bucket keys after staff changes or any suspicion; `APP_KEY` with `APP_PREVIOUS_KEYS`, so sessions and 2FA secrets stay readable.

## 5. Release procedure

1. `release.yml` opens or updates the release pull request with the digest, changes, migration flag and gate results.
2. The owner authorizes the release, either by merging it or by telling the execution agent to merge that pull request. The first release waits for Q-20: Kasir Latansa released first and passing its stability and resource checks; no calendar date.
3. Before merging, the operator checks:
   - the Coolify deployment queue is idle;
   - no operation is running: *Backup & Pemulihan* shows none, and `php artisan ops:lock --status` in `latansajogja-ops` prints `FREE` (`STALE …` is a row no process holds: `php artisan ops:lock --clear-stale` closes it, refused while any job holds the lock) (a backup, migration, drill or recovery would be stopped by the replacement of the ops container; [10 §10](10-DATA-PROTECTION.md#10-operations-lock));
     - **Prerequisite sequence while production still runs a pre-`c0b589d` image (such as `c2fff3e`, which has no `--clear-stale`) and PR `#61` is pending:** never run manual `UPDATE` SQL on `ops_requests`. Instead: (1) close any `awaiting_close` recovery in *Backup & Pemulihan* (S-76 / `A-BAK-15`; closing takes no operations lock); (2) wait for the next scheduled backup (`02:30` WIB) or run an authorized locked job (`backup:run` / `app:prune`) so lock acquisition closes any stale row safely; (3) re-verify immediately before merge that `php artisan ops:lock --status` prints `FREE`; (4) merge PR `#61` only upon the owner's authorization; (5) after deployment, `ops:work` clears any remaining stale `running` rows automatically at start-up and each minute;
   - Kasir Latansa answers on its `/up` (G-08 baseline);
   - a verified backup package is less than 26 hours old.

   First install only ([COMMON-STANDARD §0.2](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#02-deployment-first-overlay-2026-12-11) item 5): a database that has never been migrated replaces the backup check with an empty-database attestation, and the first verified package is made right after migration and before any business data. The installation is pre-acceptance only (item 3): access restricted by Coolify Basic Auth set by the owner, no real business use.
4. If the release has migrations: the owner authorizes the migration separately after reading its migration note, with the label `migration-approved-<sha12>` on the release pull request (its `gate` status stays pending until then); the operator runs `php artisan app:migrate --release=<sha>` in `latansajogja-ops`, which makes and verifies the pre-migration package first; release outside office hours ([10 §4](10-DATA-PROTECTION.md#4-schema-changes)).
5. Merge the release pull request (G-12). Coolify deploys the merged commit through its GitHub App source (the owner starts it in Coolify while auto-deploy is still off).
6. Watch the Coolify deployment: health check and the post-deployment `app:integrity` output (no migration runs at start-up).
7. After the deployment, `smoke.yml` confirms G-07 and G-08; the operator opens Beranda and one final PDF without changing data, and records the result on the release pull request. While Basic Auth restricts the apps (pre-acceptance), `smoke.yml` verifies only the edge and reports G-07 and G-08 as not verified; then:
   - the coordinator or the owner runs the Coolify scheduled task `smoke` of `latansajogja-ops` (Execute) and records its output. `php artisan ops:smoke` reaches the proxy (`SMOKE_CONNECT_TO=coolify-proxy:443`) with the real host and certificate, authenticated with `SMOKE_BASIC_AUTH` for this app and `SMOKE_SIBLING_BASIC_AUTH` for Kasir Latansa's `/up`, each request with its own app's credential;
   - it checks `/version` = the image's `APP_VERSION` (waiting `SMOKE_WAIT` seconds at most), `/up` 200, the sign-in page, HSTS, the session cookie flags, that the app's redirects stay on `https://app.latansajogja.co.id`, no debug output, and Kasir Latansa's `/up` 200 (G-08). Every request ends within `SMOKE_TIMEOUT` seconds; a 401 fails the check; a credential that is not `username:password` stops the run before any request (exit 2) without showing it; the output never contains a credential;
   - G-07 and G-08 pass only when it prints `smoke: passed` and exits 0, and the deployment log shows `app:integrity` passed. After go-live (Basic Auth removed, the two credentials deleted) `smoke.yml` runs every check again.
8. On any failure, go to §7.

### 5.1 M1 readiness on the existing Hostinger / Coolify stack

Operator procedure only. Keep Basic Auth, Q-20, §5 approvals and the shared deployment lock. No production change or provisioning is authorized by this note.

1. Record the release SHA, previous web and ops digests, intended database identity, sibling health and the latest clean restore rehearsal. Check the operations lock. Before the change, make and verify a fresh encrypted package from *Backup & Pemulihan* or `php artisan backup:run --kind=manual` in ops, save the external copy privately and compare `php artisan app:integrity` with the baseline. Preserve the complete document volume and signing material through the established backup process.
2. M1 uses the existing email schema. Compare pending migrations to the approved release. Stop for unexpected differences. Only a separately authorized migration goes through §5 with `php artisan app:migrate --release=<sha>` in the matching ops image and its verified pre-migration package. Never migrate at startup. Deploy the approved digest pair serially under §5 only after authorization.
3. Verify §5 authenticated `php artisan ops:smoke`, integrity, exact version and Kasir health. Check email and Owner 2FA with authorized accounts. Verify a restricted admin's company scope, existing project selection, document list and final PDF, invoice balance and absence of unauthorized purchase prices. Use read-only navigation. Do not create business events to smoke-test production.
4. Provision the client only with separate account authorization. Check the normalized address and existing role first. Never duplicate, promote or reset an existing identity implicitly. For an approved new Owner use §3 in a private terminal. No password arguments, logs or screen recordings. The Owner must replace the initial password, enroll 2FA and retain recovery codes privately.
5. Stop on any mismatch. Keep traffic restricted and follow §7 with the previous compatible web and ops digests, preserving the database and files. Run integrity and authenticated smoke again before reopening. Restore only through the separately approved §6 recovery process after a successful rehearsal.

The optional approved product PNGs are private volume files `storage/app/private/branding/mark.png` and `mark-white.png` (up to 32 KiB each). Document logos remain company-specific.

## 6. Backups and restore

Owned by [10-DATA-PROTECTION](10-DATA-PROTECTION.md): packages, schedule and retention (§8–§8.2), external copies (§7), the owner's recovery workflow (§9), numbering after a restore (§10.1) and the disaster runbook (§12). Targets: RPO 24 hours (less with *Cadangkan sekarang* before risky work); RTO 4 hours.

- **Recovery rehearsal** (G-10; before go-live, then monthly): the owner runs *Pulihkan dari cadangan* in rehearsal mode, which performs §9 steps 1–9 of 10-DATA-PROTECTION into the isolated database and folder, records the result and removes them; it never cuts over. Without the app, the operator follows 10 §12 steps 1–4 on a temporary database.
- **Real data loss** (incident only, owner approval required): the owner's recovery workflow (10 §9); never a restore over the live database, never as a reaction to a failed deployment.
- **Server lost:** 10 §12.

## 7. Rollback

The previous integrity reader passed eight checks on a synthetic upgraded schema. A separate rehearsal showed that its backup selector found the final PDF but neither signed version. The candidate selected all three files. After a signed upload or new numbering configuration, keep the compatible backup worker and number guard in place and repair forward. An earlier image alone cannot establish safe recovery. Before reopening writes verify both image versions, authenticated smoke, PDF and signed-version hashes, numbering continuity, company boundaries and sibling health.

| Situation | Action |
| --- | --- |
| Failed candidate before new writes | Confirm the old version can still serve the recorded schema, identities, and files. If safe, restore the previously recorded digest pair for web and ops through the protected release path. Keep the database and persistent storage in place. |
| Writes after cutover or uncertain compatibility | Keep writes and queue consumption on hold. Preserve current data, verify the full backup and repair forward. Never restore a pre-release database over subsequent activity. |
| Health check fails | Verify which version is still serving and whether the old worker is safe. Preserve healthy routing, limit writes and repair forward. |
| Migration defect | Fix forward with a new migration; never `migrate:rollback`, `migrate:fresh` or `db:wipe` in production |
| First release fails | Stop the `latansajogja` application in Coolify; nothing else on the server changes |
| Data damaged | Real data loss procedure (§6); a failed deployment never triggers a restore |

## 8. Monitoring and incidents

- **Budget** ([COMMON-STANDARD §0.2](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#02-deployment-first-overlay-2026-12-11) item 6): 3 GB RAM and 40 GB storage for the whole project. Enforced memory limits: web 1 GB + database 768 MB + ops 512 MB = 2,304 MB. The 40 GB storage figure is a reservation and is **not enforced** (no volume quota).
- **Limits** are in [02 §16](02-ARCHITECTURE.md#16-performance-and-resource-budget). After go-live, review container CPU and RAM in Coolify, database size and bucket usage against the free quota; server disk stays below 80 %.
- **Signals:** Coolify container status, health checks, logs and notifications (by e-mail when SMTP exists, Q-12); the post-deployment `app:integrity` output; the owner's *Perlu perhatian* list on Beranda (failed or missing file backup in the last 26 hours). Weekly, the owner also confirms in Coolify that the last database backup succeeded. No paid monitoring; an external free uptime check on `/up` is optional later.
- **Incident steps:**
  1. Note the time and the reference code shown to the user.
  2. In Coolify, check the application status and search the logs for the reference code.
  3. If the app is unhealthy, restart the `latansajogja` application only, never other resources.
  4. If data damage is suspected, enable maintenance mode and let the owner decide on a restore (§6).
  5. If misuse or a leak is suspected, deactivate the affected accounts, rotate secrets, keep the logs and follow the breach rule of [06 §6](06-TEST-SECURITY.md#6-privacy-uu-272022-on-personal-data-protection).
  6. Record what happened and the fix privately; a GitHub issue may describe the defect only, without personal data, figures or secrets.

## 9. Go-live sequence

1. **Decisions:** Q-01 (companies), Q-11 (backup provider), Q-20 (release date); D-18 production authorization rule confirmed.
2. **Setup and first release** (§3), then `app:create-owner --private`, the owner's password and 2FA.
3. **Restore drill** passes (G-10).
4. **Owner checks in the preview Codespace** (§12) with synthetic data: the visual verdict and UAT Part A, which is also the UX validation with a new admin and a warehouse person ([06 §5](06-TEST-SECURITY.md#5-ux-validation), [UAT script](06-TEST-SECURITY.md#uat-script)); HW-04 to HW-07 on the real phones and printers.
5. **Real setup in production** (UAT Part B): companies with their permanent codes, bank accounts, signatories and tax settings (U-20); master data import and admin accounts (U-21); HW-01, HW-02 and HW-03 with *Perangkat ini* and labels of real products, which store nothing; opening stock as *Stok awal* receipts per company (U-22, Q-22).
6. **Parallel run with Excel** on the next real job (U-23), then the owner's decision after two weeks (U-24).
7. **Each day after:** observe, log issues and fix them through the normal release procedure.

## 10. Owner checklist

**Approvals:** the GitHub settings GH-1 to GH-4; the GitHub App installation (§3 step 5); Concurrent builds = 1 (§3 step 11); the DNS record (§3 step 10); the backup provider and bucket (Q-11); the first and each later release (G-12).

**Kept offline by the owner:** `APP_KEY`, the backup recovery key, the bucket keys and the 2FA recovery codes (§4).

**Then:** run `app:create-owner --private` personally (§3 step 13); create the recovery key in *Backup & Pemulihan*, save an external copy (HW-08) and review the recovery rehearsal result; give the visual verdict and run UAT Part A in the preview; give the go-live decision.

## 11. Private runbook boundary

Kept outside this repository: the VPS address and access; the Coolify URL and accounts; resource identifiers; database and bucket credentials and `APP_KEY`; live inventory and VPS reports; Kasir Latansa internals; restore-drill evidence and `app:integrity` outputs with real figures; the go-live device checklist with device details.

## 12. Preview environment

The preview is a GitHub Codespace as defined in [COMMON-STANDARD §12.6][cs126]: synthetic data only, no secrets, never connected to production or the shared server, deleted after each checkpoint, and not a staging environment.

- `.devcontainer/` starts PHP 8.4, Node LTS and `postgres:18` through Docker Compose; on creation it installs dependencies and builds, and at every start it migrates (additively), runs `DemoSeeder` when the database has no users (companies CV Contoh Jaya and PT Contoh Abadi, clients, products with barcodes, stock, projects in every state) and prints the demo sign-in details generated for that Codespace.
- After `DemoSeeder`, every start runs `ShowcaseSeeder` (`php artisan db:seed --class=ShowcaseSeeder`, about 40 seconds the first time, a no-op afterwards): two more companies, 22 more clients, suppliers, about 70 products with generated photos and about 45 projects over the last twelve months in every status and ageing bucket, all built through the application's own routes with the clock moved to each date. It refuses outside a disposable database, a failure leaves the preview running with the `DemoSeeder` data, and it is not part of the CI end-to-end data ([06 T-DEMO-01](06-TEST-SECURITY.md)).
- **Runtime details** (what `setup.sh` and `start.sh` do, the preview `.env`, the trusted-proxy boundary, sign-in with 2FA through `php artisan demo:totp`, troubleshooting) are in [PREVIEW-GUIDE](PREVIEW-GUIDE.md); the preview is checked in CI by `preview-smoke.yml` (T-PRV-01).
- **Owner steps:** open the repository on GitHub → **Code** → **Codespaces** → **Create codespace** on `main` (or on the branch named in the checkpoint) → wait until the terminal says the app is ready → open the forwarded port → sign in with the demo details shown in the terminal.
- **Phones and scanners:** the owner's own phone opens the private forwarded port after signing in to GitHub. For a staff phone, set the port to Public only for that session, then back to Private; nobody signs in to GitHub on a shared device.
- **Cost:** within the free personal Codespaces allowance when stopped after use; it stops after 30 idle minutes.

## 13. Hostinger Agent prompt (copy-ready)

The owner pastes this into the Hostinger Agent of the existing VPS. It holds no secrets and no host details.

```text
You are the server operator for Latansa Jogja on this VPS. Work only through the existing Coolify.
Specification (public): https://github.com/yusufarst/latansajogja - docs/07-DEPLOYMENT.md sections 1, 3-8
and https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md section 12. Goal: provision
https://app.latansajogja.co.id exactly as specified, deploy it when I authorize a release, verify health,
and troubleshoot only this application.

Rules for every step:
1. Start read-only. Report the Coolify version; free CPU, RAM and disk; existing project, destination and
   resource names; the server's "Concurrent builds" value; whether https://kasir.latansajogja.co.id/up
   answers; and any DNS or CAA records for app.latansajogja.co.id. Then propose a numbered plan and wait for
   my approval before each change.
2. Create or change only resources named latansajogja, latansajogja-net, latansajogja-db or
   latansajogja-files. If one of these names already exists, stop and report. Treat everything else
   (Kasir Latansa, the legacy MultipleCorp applications, their databases, volumes and networks, global
   Coolify, Traefik, firewall and DNS settings) as read-only.
3. Never run docker prune or docker compose down -v; never delete volumes or networks; never delete images
   you did not create; never drop, truncate, reset or restore over a database, run migrate:fresh,
   migrate:refresh, migrate:reset, migrate:rollback, db:wipe, db:seed or DemoSeeder, or query or change
   business data (docs/10-DATA-PROTECTION.md); never restart Coolify or Traefik; never change
   the firewall, reinstall packages or restore the whole server; never change DNS beyond the app record.
4. Never show secrets in chat. Generate them on the server and store them only as Coolify variables. Do not
   run php artisan app:create-owner; I run it myself.
5. Do not bypass Coolify with raw docker commands. If a step cannot be done through Coolify, stop and give
   me the exact Coolify UI steps instead.
6. One deployment at a time: confirm the Coolify deployment queue is idle first.
7. After every change, check that https://kasir.latansajogja.co.id/up still answers as before and, once
   deployed, that https://app.latansajogja.co.id/up returns 200. If anything degrades, stop and report.

Setup (docs/07-DEPLOYMENT.md section 3, steps 1-12, each after my approval): inventory; destination network
latansajogja-net; project latansajogja; PostgreSQL 18 resource latansajogja-db (public access off,
1 vCPU / 768 MB, shared_buffers 192MB, max_connections 30; database latansajogja with the roles of
database/sql/roles.sql, passwords generated and stored only in Coolify, and the production mark of
docs/10-DATA-PROTECTION.md section 3); GitHub App source limited to yusufarst/latansajogja (I approve the
installation on GitHub); application latansajogja (Dockerfile build pack, base directory /deploy, port 8080,
health check /up, watch path deploy/**, auto-deploy off until I turn it on, rolling update, 1 vCPU / 1 GB, post-deployment command
php artisan app:integrity; save it without deploying); application latansajogja-ops (same source, base
directory /deploy/ops, no domain, variable OPS_CONTAINER=true, command php artisan ops:work, 0.5 vCPU / 512 MB); volumes latansajogja-files at
/var/www/html/storage/app/private and latansajogja-backups at /var/www/html/storage/backups on both; the
operations-lock directory agreed with Kasir Latansa; variables from docs/02-ARCHITECTURE.md section 15;
no Coolify API token for GitHub; DNS
record after a conflict check; Concurrent builds = 1 (only after I confirm; if it is already 1, leave it);
extra Coolify database backup at 04:30 WIB keeping 7; on latansajogja-ops a scheduled task named smoke with
command php artisan ops:smoke (rare frequency, run on demand) and the plain variable SMOKE_CONNECT_TO=coolify-proxy:443.
I enter SMOKE_BASIC_AUTH and SMOKE_SIBLING_BASIC_AUTH myself; never ask for, read or print them.

Deploy: merging the release pull request deploys through the GitHub App source (I start it in Coolify while
auto-deploy is off). When I authorize a migration, run
php artisan app:migrate --release=<sha> in latansajogja-ops and report its output; then report the
health check and app:integrity result.

Troubleshoot: read the logs, report the cause and propose a fix. You may restart only the latansajogja
application. Finish every session with a short report: what changed (names only), verification results,
and anything left for me.
```

[cs12]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#12-delivery-and-operations
[cs125]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#125-backups-and-restore
[cs126]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#126-preview-environment
[cs127]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#127-server-operations-and-the-hostinger-agent
[cs128]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#128-resources-and-monitoring
