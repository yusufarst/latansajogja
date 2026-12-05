# 07 — Deployment and operations

Status: PROPOSED for owner review · Updated: 2026-12-04 (conforms to COMMON-STANDARD 1.4.1 §12: release pull request, standalone PostgreSQL, Coolify backups, Codespace preview, Hostinger Agent prompt; a restore reconciles numbering before reopening)

The shared release, backup, preview and server rules are in [COMMON-STANDARD §12][cs12] and are not repeated here. This file owns Latansa Jogja's boundaries, release pipeline, one-time setup, variables, release, backup and rollback steps, monitoring, go-live sequence, preview use and Hostinger Agent prompt. Runtime design: [02-ARCHITECTURE §1](02-ARCHITECTURE.md#1-system-context); gates and device checks: [06-TEST-SECURITY](06-TEST-SECURITY.md).

Sanitized: host addresses, access details, resource identifiers, credentials and live inventories are never written in this repository; they stay in the owner's private runbook (§11).

## 1. Boundaries

| Latansa Jogja may use | Never touched |
| --- | --- |
| Its own Coolify project `latansajogja`, destination network `latansajogja-net`, application `latansajogja`, PostgreSQL resource `latansajogja-db`, file volume `latansajogja-files`, one scheduled task and its backups | Kasir Latansa and every legacy resource on the VPS, including the MultipleCorp applications, their staging, databases, volumes and networks |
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
  REL --> RPR["Release PR: deploy/Dockerfile pinned to the digest"]
  RPR -->|"merged only on owner authorization"| W["Coolify GitHub App webhook, watch path deploy/**, queue of one"]
  W --> C["New container: migrate isolated, caches"]
  C --> H{"Healthy on /up?"}
  H -->|"yes"| TR["Traefik switches traffic, old container stops"]
  H -->|"no"| KEEP["Old container keeps serving, deploy marked failed"]
  TR --> SM["smoke.yml and app:integrity in the deploy log"]
  SM -->|"failure"| RB["Revert the release PR"]
```

### Workflows

**`ci.yml`** runs on pull requests and on `main`:

- `checks`: Pint, ESLint, Prettier and `tsc`; Vitest; Pest (unit, feature, render) with a `postgres:18` service; Vite build; `composer audit` and `npm audit --audit-level=high`; contract check (generated files current, every scenario ID has a test, route registry equals `route:list`);
- `e2e`: Playwright Chromium on the `phone` and `desktop` projects with axe and reduced motion; uploads the report, the screenshot pack and one sample PDF per document type (kept 7 days);
- `secrets`: Gitleaks over the full history, redacted output;
- `gate`: needs all of the above; the only required status check.

**`release.yml`** runs on pushes to `main` outside `deploy/` and `docs/`:

1. Builds the root `Dockerfile` (base `serversideup/php:8.4-fpm-nginx` pinned by digest, `APP_VERSION` set to the commit SHA). Per COMMON-STANDARD §12.2 the runtime stage runs `install-php-extensions gd exif intl`, sets `PHP_OPCACHE_ENABLE=1`, adds the pinned `rclone` binary and labels the image with its source and commit.
2. Runs the image smoke (T-OPS-01) with `postgres:18` through Docker Compose: migrations from empty and again, `/up` and `/version`, `app:integrity`, non-root user, no `.env`, tests or docs in the image, then the synthetic seed and the finalize-and-download journey against the image (dompdf, fonts and the file folder as in production).
3. Pushes `ghcr.io/yusufarst/latansajogja` and records the digest.
4. Opens or updates the single release pull request: it changes `deploy/Dockerfile` to `FROM ghcr.io/yusufarst/latansajogja@sha256:…`, lists the commits, a migration flag and the gate results, and posts the `gate` commit status on it (a pull request opened with the workflow token starts no other workflow).

**`smoke.yml`** runs on pushes touching `deploy/`, or by hand: it waits until `/version` returns the released SHA (15-minute limit), then runs the read-only checks of G-07 and G-08 ([06 §8](06-TEST-SECURITY.md#8-release-gate)).

### Permissions and protection

- Default workflow permissions `contents: read`; only the release job gets `packages: write`, `contents: write`, `pull-requests: write` and `statuses: write`. Checkout with `persist-credentials: false`; superseded runs cancelled; each job ≤ 15 minutes.
- No `pull_request_target`, no deployment credentials or Coolify tokens in GitHub, no self-hosted runner; actions pinned by commit SHA; Dependabot security updates are never auto-merged.
- `main` requires a pull request and the `gate` status; force pushes are blocked. The execution agent squash-merges slice pull requests when `gate` is green; the release pull request is merged only on owner authorization (G-12).
- Image contents: code, `vendor`, built assets, generated contract files and fonts. Never `.env`, keys, tests, docs, `contracts/` or private files (`.dockerignore`).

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
4. **Database:** standalone PostgreSQL 18 resource `latansajogja-db` on `latansajogja-net`; public access off; limits 1 vCPU / 768 MB; custom configuration `shared_buffers = 192MB`, `max_connections = 30`. In its terminal, create the login role `latansajogja_app` (no superuser, create-database or create-role rights) owning database `latansajogja`.
5. **Source:** a Coolify GitHub App limited to `yusufarst/latansajogja`; the owner confirms the installation on GitHub. Watch paths need it; a public-URL source has none.
6. **Application `latansajogja`:** source the GitHub App, branch `main`; build pack Dockerfile with base directory `/deploy`; destination `latansajogja-net`; port 8080; domain `https://app.latansajogja.co.id`; health check `/up`; auto-deploy on push with watch path `deploy/**`; rolling update; limits 1 vCPU / 1 GB; post-deployment command `php artisan app:integrity`. Save it without deploying: the first deployment is the merge of the first release pull request (step 13).
7. **File volume:** persistent storage `latansajogja-files` on the application, mounted at `/var/www/html/storage/app/private`. The image creates that folder owned by its non-root user, so the new volume starts with the right owner.
8. **Variables:** the names of [02 §15](02-ARCHITECTURE.md#15-configuration) with production values (§4); secrets generated on the server and stored only in Coolify; the bucket keys entered by the owner (Q-11).
9. **Scheduled task** on the application: name `scheduler`, command `php artisan schedule:run`, frequency `* * * * *`.
10. **DNS:** confirm that no record or blocking CAA exists for `app.latansajogja.co.id`; if one exists, stop and ask the owner. Create only this record, pointing where the other subdomains point, with a short TTL for the first week. Traefik obtains the certificate.
11. **Shared deployment lock:** Server → Advanced → **Concurrent builds = 1**. It affects Kasir Latansa too, so it needs owner approval; if Kasir's setup already set it, only confirm the value.
12. **Backups:** `latansajogja-db` daily at 02:30 WIB (cron `30 19 * * *` when the server clock is UTC), 14 copies kept on the server; the off-server S3-compatible destination of Q-11 with 30-day retention. The file backup runs from the schedule at 03:00 WIB once the variables of step 8 exist.
13. **First release**, when the owner authorizes it:
    1. Merge the first release pull request and wait until the deployment is healthy.
    2. The owner opens the application terminal in Coolify and runs `php artisan app:create-owner`; the temporary password is shown once, to the owner only.
    3. The owner signs in, sets a new password and 2FA, and stores the recovery codes offline.
14. **Verify** G-07 to G-10 ([06 §8](06-TEST-SECURITY.md#8-release-gate)), including the first restore drill (§6), and record the setup date in the private runbook.

## 4. Variables

Names, meanings and production values are listed once, in [02 §15](02-ARCHITECTURE.md#15-configuration); `.env.example` mirrors them with placeholders.

| Where | What |
| --- | --- |
| Coolify, marked secret | `APP_KEY`, `APP_PREVIOUS_KEYS` (only during a rotation), `DB_PASSWORD`, `RCLONE_CONFIG_OFFSITE_ACCESS_KEY_ID`, `RCLONE_CONFIG_OFFSITE_SECRET_ACCESS_KEY`, SMTP password when SMTP exists (Q-12) |
| Coolify, plain | Every other key of 02 §15, including the image runtime keys |
| Baked into the image | `APP_VERSION` (the commit SHA) |
| GitHub Actions | No deployment secret; the release job pushes with the workflow token |
| Codespace and CI | Generated or synthetic values only, never production values |
| Owner, offline (password manager or a sealed paper copy) | `APP_KEY`, the bucket keys and the owner's 2FA recovery codes: needed to restore if the server is lost |

Rotation: the database password and bucket keys after staff changes or any suspicion; `APP_KEY` with `APP_PREVIOUS_KEYS`, so sessions and 2FA secrets stay readable.

## 5. Release procedure

1. `release.yml` opens or updates the release pull request with the digest, changes, migration flag and gate results.
2. The owner authorizes the release, either by merging it or by telling the execution agent to merge that pull request. The first release waits for Q-20: Kasir Latansa released first and passing its stability and resource checks; no calendar date.
3. Before merging, the operator checks:
   - the Coolify deployment queue is idle;
   - Kasir Latansa answers on its `/up` (G-08 baseline);
   - the latest database backup and the latest file backup are less than 26 hours old.
4. If the release has migrations: run **Back up now** for `latansajogja-db`, wait for success, and release outside office hours.
5. Merge the release pull request (G-12).
6. Watch the Coolify deployment: migrations, health check, and the post-deployment `app:integrity` output.
7. After the deployment, `smoke.yml` confirms G-07 and G-08; the operator opens Beranda and one final PDF without changing data, and records the result on the release pull request.
8. On any failure, go to §7.

## 6. Backups and restore

These follow [COMMON-STANDARD §12.5][cs125]; targets RPO 24 hours (less with a manual backup before risky work) and RTO 4 hours.

- **Database:** the Coolify scheduled backup of `latansajogja-db` at 02:30 WIB, 30 minutes after Kasir Latansa's; 14 copies on the server and the off-server copy in the app's own private bucket (Q-11; provider-side encryption) with 30-day retention.
- **Files:** `app:backup-files` at 03:00 WIB ([02 §13](02-ARCHITECTURE.md#13-background-work-and-observability)) syncs the file volume, without `preview-cache/` and `tmp/`, to `files/current/` in the same bucket; files removed or replaced on the volume move to `files/deleted/<date>/` and are purged after 90 days. Each run is recorded in `system_runs`.
- **Before go-live:** go-live with real data waits for Q-11 (blocking); without an off-server copy there is no go-live.
- **Before releases with migrations:** a manual **Back up now** (§5).
- **Restore drill** (G-10; before go-live, then monthly):
  1. Create a temporary PostgreSQL 18 resource in the project, on `latansajogja-net`, with public access off.
  2. Import the latest database backup into it.
  3. From the application terminal, copy the latest file backup into a temporary folder: `rclone copy offsite:<bucket>/files/current tmp/restore-drill`.
  4. Run `php artisan app:integrity --db-url=… --files=tmp/restore-drill` against them (typed in the terminal, never pasted in chat). Besides the database checks, it confirms that every `photo_sha256` has both of its files and that every final PDF of the register is present with a matching SHA-256.
  5. Record the result privately, then delete the temporary resource and `tmp/restore-drill`.

  Never restore over production during a drill.
- **Real data loss** (incident only, owner approval required):
  1. Put the app in maintenance (`php artisan down`).
  2. Back up the current database first.
  3. Restore into a new database and verify it with `app:integrity`.
  4. Switch `DB_HOST` or `DB_DATABASE` to it in Coolify and redeploy; keep the damaged database until the owner confirms.
  5. Copy missing files back from the bucket into the volume; never delete files on the volume.
  6. Reconcile anything recorded after the backup time from final PDFs, uploads and the activity log. Project and stock records are entered again; their numbers continue from the restored counters, which are outside the restore guard ([03 §3.6](03-DATABASE.md#36-documents-and-uploads)).
  7. Run `php artisan app:numbering-reconcile`, with `--floor=` set to the highest number known only from paper or sent documents, so that no document number is issued twice and no product code printed on a label goes to another product ([02 §6.6](02-ARCHITECTURE.md#66-numbering-guard-and-reconciliation)); then `php artisan up`. The owner checks Beranda and the latest documents.

  A whole-server restore is never a routine rollback.
- **Server lost:** set up §3 on a new server with Coolify, deploy the same image digest, enter the secrets from the owner's offline copies, then follow the steps above.

## 7. Rollback

| Situation | Action |
| --- | --- |
| Bad code, schema unchanged or expanded | Revert the release pull request (previous digest in `deploy/Dockerfile`); expand-only migrations keep the old code working ([03 §8](03-DATABASE.md#8-migrations-seeding-and-rollback)) |
| Health check fails | Nothing to do for users: the old container keeps serving; fix forward |
| Migration defect | Fix forward with a new migration; never `migrate:rollback`, `migrate:fresh` or `db:wipe` in production |
| First release fails | Stop the `latansajogja` application in Coolify; nothing else on the server changes |
| Data damaged | Real data loss procedure (§6) |

## 8. Monitoring and incidents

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
2. **Setup and first release** (§3), then `app:create-owner`, the owner's password and 2FA.
3. **Restore drill** passes (G-10).
4. **Owner checks in the preview Codespace** (§12) with synthetic data: the visual verdict and UAT Part A, which is also the UX validation with a new admin and a warehouse person ([06 §5](06-TEST-SECURITY.md#5-ux-validation), [UAT script](06-TEST-SECURITY.md#uat-script)); HW-04 to HW-07 on the real phones and printers.
5. **Real setup in production** (UAT Part B): companies with their permanent codes, bank accounts, signatories and tax settings (U-20); master data import and admin accounts (U-21); HW-01, HW-02 and HW-03 with *Perangkat ini* and labels of real products, which store nothing; opening stock as *Stok awal* receipts per company (U-22, Q-22).
6. **Parallel run with Excel** on the next real job (U-23), then the owner's decision after two weeks (U-24).
7. **Each day after:** observe, log issues and fix them through the normal release procedure.

## 10. Owner checklist

**Approvals:** the GitHub settings GH-1 to GH-4; the GitHub App installation (§3 step 5); Concurrent builds = 1 (§3 step 11); the DNS record (§3 step 10); the backup provider and bucket (Q-11); the first and each later release (G-12).

**Kept offline by the owner:** `APP_KEY`, the bucket keys and the 2FA recovery codes (§4).

**Then:** run `app:create-owner` personally (§3 step 13); review the restore drill result; give the visual verdict and run UAT Part A in the preview; give the go-live decision.

## 11. Private runbook boundary

Kept outside this repository: the VPS address and access; the Coolify URL and accounts; resource identifiers; database and bucket credentials and `APP_KEY`; live inventory and VPS reports; Kasir Latansa internals; restore-drill evidence and `app:integrity` outputs with real figures; the go-live device checklist with device details.

## 12. Preview environment

The preview is a GitHub Codespace as defined in [COMMON-STANDARD §12.6][cs126]: synthetic data only, no secrets, never connected to production or the shared server, deleted after each checkpoint, and not a staging environment.

- `.devcontainer/` starts PHP 8.4, Node LTS and `postgres:18` through Docker Compose; on creation it installs dependencies, migrates, runs `DemoSeeder` (companies CV Contoh Jaya and PT Contoh Abadi, clients, products with barcodes, stock, projects in every state) and prints demo sign-in details generated for that Codespace.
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
3. Never run docker prune; never delete volumes or networks, except the temporary restore-drill resource of
   section 6 once its result is recorded; never delete images you did not create; never drop or reset a
   database or run migrate:fresh, migrate:rollback or db:wipe; never restart Coolify or Traefik; never change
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
1 vCPU / 768 MB, shared_buffers 192MB, max_connections 30, login role latansajogja_app owning database
latansajogja, no superuser, create-database or create-role rights); GitHub App source limited to
yusufarst/latansajogja (I approve the installation on GitHub); application latansajogja (Dockerfile build
pack, base directory /deploy, port 8080, health check /up, watch path deploy/**, rolling update,
1 vCPU / 1 GB, post-deployment command php artisan app:integrity; save it without deploying, because the
first deployment is my merge of the first release PR); persistent volume latansajogja-files at
/var/www/html/storage/app/private; variables from docs/02-ARCHITECTURE.md section 15 (I enter the bucket
keys myself); scheduled task "php artisan schedule:run" every minute on the application; DNS record after a
conflict check; Concurrent builds = 1 (only after I confirm; if it is already 1, leave it); daily database
backup at 02:30 WIB keeping 14, plus the off-server destination I provide.

Deploy: when I say a release PR is merged, watch the Coolify deployment and report the migration output,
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
