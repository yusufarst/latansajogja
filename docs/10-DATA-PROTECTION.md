# 10 — Production data protection, backup and recovery

Status: APPROVED by owner directive 2026-12-05 (*Permanent production data protection, external backup, safe recovery and autonomous CI/CD*); design PROPOSED for owner review · Updated: 2026-12-10 (S15: operations, `app:migrate`, `ops:lock`, deployment workflows)

This document owns the **Production Data Protection — Zero Destructive Access** policy and everything that implements it:
- database identities and their permissions;
- prohibited operations and the guards against them;
- how a schema change reaches production;
- persistent storage;
- the owner's *Backup & Pemulihan* module and the backup package;
- encryption and keys, schedule and retention;
- safe recovery, disaster recovery and numbering after a restore;
- the delivery pipeline's data-safety rules and the proposed standing deployment policy.

Other documents link here instead of repeating it. Backup, restore and identity rules that both apps share are proposed to Kasir Latansa as a change to COMMON-STANDARD §3.5 and §12; Kasir is the shared-infrastructure coordinator. Until the standard adopts them, this file governs Latansa Jogja and supersedes the conflicting parts of [COMMON-STANDARD §12.3–§12.5][cs12] (see §13).

Sanitized: host addresses, resource identifiers, credentials, key material and live inventories are never written here; they stay in the owner's private runbook ([07 §11](07-DEPLOYMENT.md#11-private-runbook-boundary)).

## 1. Policy

- **Production business data is a protected company asset.** Coding agents never directly read or change the live production database or the production file volume. This covers Claude Code, Codex, Antigravity, Jules, subagents and any future automated coding tool. Specifically, agents never:
  - run SQL, browse data or open a database console;
  - clone production data into a coding environment;
  - change the schema or correct data by hand;
  - see real customer or company records.
- **The application is not an agent.** The running app changes business data only through validated, authorized and logged backend actions (`contracts/actions.json`). That is legitimate runtime work, not agent access.
- **Updates preserve everything.** Records, issued documents, numbers, stock and cost history, stored media, identifiers and the activity log survive every release.
- **Enforced technically, not only in writing:**
  - database roles (§2);
  - network boundaries: no published database port, own Docker network;
  - secret isolation: production credentials exist only in Coolify, per container (§2);
  - command guards (§3);
  - the protected release path (§11).
- **Agent tools are not a bypass.** A Hostinger or Coolify connector, a deployment token or a terminal never gives a coding session the access this policy denies:
  - Infrastructure work happens in a separate, owner-approved operational session or by the owner ([07 §13](07-DEPLOYMENT.md#13-hostinger-agent-prompt-copy-ready)).
  - Inventory through such tools is read-only.
  - Its findings are kept out of the repository.

## 2. Database identities

One standalone PostgreSQL 18 database per app (`latansajogja`), never published, on `latansajogja-net`. The roles are created by the operator at setup from the versioned grant script `database/sql/roles.sql`. That script is run with each role's password set separately, and CI tests it (T-DP-02).

| Identity | Login | Rights | Used by | Credential lives in |
| --- | --- | --- | --- | --- |
| Coolify superuser | yes | Superuser | Coolify and the operator only | Coolify |
| `latansajogja_owner` | **no** | Owns the database, the `public` schema and every object; creates `pg_trgm` | Nobody directly. `latansajogja_migrator` and `latansajogja_recovery` act through it | — |
| `latansajogja_migrator` | yes | Member of `latansajogja_owner` (DDL) | `app:migrate` in the ops container, per owner-approved release (§4) | Ops container only |
| `latansajogja_app` | yes | `CONNECT`; `SELECT, INSERT, UPDATE, DELETE` on tables; `USAGE, SELECT, UPDATE` on sequences; through default privileges, also on future objects. No ownership, `CREATE`, `TRUNCATE`, `REFERENCES`, `TRIGGER`, `CREATEDB`, `CREATEROLE` or superuser | The web runtime (`latansajogja`) | Web container only |
| `latansajogja_backup` | yes | `CONNECT` plus `pg_read_all_data`; read-only | Backups in the ops container (§8) | Ops container only |
| `latansajogja_recovery` | yes | `CREATEDB`, `pg_signal_backend`, member of `latansajogja_owner` | Fixed recovery steps in the ops container (§9) | Ops container only |
| Disposable DBs (CI, cloud sessions, preview) | yes | Anything | Tests and development, synthetic data only | Generated per run, never production values |

Notes:
- **What triggers do and do not stop.** The immutability and append-only triggers stop application mistakes. Separating `latansajogja_app` from the owner of those triggers means the web runtime can neither disable nor drop them.
- **Recovery is the strongest login.** `latansajogja_recovery` has the most rights, so it is reachable only from the ops container's fixed commands (§9). The ops container has no domain, no inbound port and no shell exposed to the app.
- **Two containers, one image.** Both are Coolify resources from the same image digest:
  - `latansajogja` serves the web and holds only the runtime credential;
  - `latansajogja-ops` runs `php artisan ops:work` (the schedule, backup and recovery jobs) and holds the backup, recovery and migrator credentials. It also holds the runtime login `latansajogja_app` as its default connection, because the rows its jobs write (`system_runs`, `ops_requests`, pruning of sessions) are data rights, not administration; the privileged logins are used only by the fixed commands that need them (`app:migrate` opens the migrator connection and nothing else does).

  The web container queues an owner's request in `ops_requests`; the ops container performs it. Only the ops resource has `OPS_CONTAINER=true`, and `ops:work`, `ops:lock`, `app:migrate` and the schedule refuse to act without it.

## 3. Prohibited operations and guards

Never run against a populated production database, by an agent, a workflow or a routine deployment:
- `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DemoSeeder` or any synthetic data;
- `DROP DATABASE`, `DROP SCHEMA`, `TRUNCATE`;
- an unapproved `DROP TABLE` or `DROP COLUMN`, mass `DELETE` or `UPDATE`, or destructive schema sync;
- a restore over the active database;
- `docker compose down -v`, `docker volume prune`, `docker system prune` with volumes, removing database, file or backup volumes, or global or unrelated cleanup.

A destructive command is never a workaround for a failed migration or deployment.

Guards:
1. **Disposable-database check** (`App\Support\DataProtection`, T-DP-01). A database counts as disposable only when all three hold:
   - `APP_ENV` is `local` or `testing`;
   - `DB_DISPOSABLE=true` is set explicitly;
   - the database carries no production mark.

   The production mark is the database comment `latansajogja:production`, set by the operator at setup ([07 §3](07-DEPLOYMENT.md#3-one-time-setup-owner-or-hostinger-agent)). It survives `APP_ENV` mistakes and copied `.env` files.

   Unless the database is disposable:
   - Laravel's destructive commands are prohibited;
   - `db:seed` and `DemoSeeder` refuse to run;
   - plain `migrate` refuses outside `app:migrate`.

   `APP_ENV` alone is never trusted. The check runs when a command is started from the console (`php artisan …`); a programmatic `Artisan::call('migrate')` is not intercepted by it (Laravel dispatches the console events only on the console path), which is why no application code calls it and why the privileges of guard 2 matter: the runtime login cannot run DDL whatever code asks for it.
2. **Privileges (§2).** In production the web runtime physically cannot run DDL, `TRUNCATE` or `DROP` (T-DP-02).
3. **No start-up migrations.** The image sets `AUTORUN_LARAVEL_MIGRATION=false` and nothing in its entry points runs `migrate`. A container whose code expects migrations the database lacks answers `/up` with 503 `SCHEMA_BEHIND` (the database itself answers 503 `UNAVAILABLE`), so Coolify keeps the previous container serving (T-DP-03, and the image smoke).
4. **The release path (§11)** carries no command that resets data. The image smoke proves that deployments keep data (T-DP-04).

## 4. Schema changes

1. Write the migration in source code, **additive and backward compatible** ([03 §8](03-DATABASE.md#8-migrations-seeding-and-rollback)). A destructive change never ships with a routine feature, and this directive authorizes none.
2. Test it on a disposable database, both from empty and from the previous release's schema with synthetic data, and verify that historical data is preserved (CI and the image smoke).
3. The release pull request carries the migration flag and a **migration note**: the exact schema changes, risks, data preserved, forward-fix plan and the expected duration.
4. The owner authorizes that production migration explicitly. Authorizing the release is not enough.
5. The operator runs `php artisan app:migrate --release=<sha>` in the ops container. It refuses unless, checked in this order and before it touches the database:
   - it runs in the ops container (`OPS_CONTAINER=true`);
   - the image's `APP_VERSION` equals `--release`;
   - the shared operations lock is taken for the whole run (§10; a busy lock answers *Proses lain sedang berjalan*);
   - a **pre-migration backup** of this release was created and verified within the last 60 minutes, or it makes one now and verifies it;
   - the migration login (`DB_MIGRATOR_*`) is configured and is not the runtime login.

   Then it migrates as `latansajogja_migrator` on its own `migrator` connection with Laravel's `Migrator` service, runs the checks of `app:integrity`, and records the outcome in `system_runs`, `ops_requests` and the activity log. A failing migration leaves the schema as it was (PostgreSQL runs each migration in a transaction) and is recorded as failed; a failed integrity check after the migrations is recorded as failed too, and either is fixed forward.

   `app:migrate` never calls the `migrate` command and never opens, flags or relaxes the guard of §3: it only asks `DataProtection::disposable()`, so plain `php artisan migrate` stays refused on a protected database, also while `app:migrate` runs (T-DP-03). The one waiver of the backup is a database with nothing to lose: a disposable database (never one with the production mark), or one with no application tables at all, which is how the very first schema is created.
   - **The backup seam.** The backup module is slice S20. `app:migrate` asks only the interface `App\Ops\PreMigrationBackup` (`verifiedWithin(release, minutes)` and `makeAndVerify(release)`), whose S15 binding, `NoPreMigrationBackup`, never has a verified package: until S20 binds the real one, `app:migrate` refuses every migration of a populated production database. S20 binds `PreMigrationBackup` and `RecoveryState` (whether a recovery is open, which suspends `app:prune`) in `AppServiceProvider`; no other change to `app:migrate` is needed. Tests drive it with a fake.
6. The web deployment becomes healthy only after that. If a release needs a migration that is not approved, the release is blocked and the owner is told what is needed. Rollback is never a down-migration; it is a forward fix (§11).

## 5. Persistent storage

- Coolify manages three things independently of the application container:
  - the database resource `latansajogja-db`;
  - the file volume `latansajogja-files`;
  - the backup volume `latansajogja-backups`.
- Containers are replaceable; these are not. Deployments never recreate, prune or detach them (T-DP-04).
- Files are immutable: content-addressed or uniquely named, never overwritten ([02 §11](02-ARCHITECTURE.md#11-files-zip-excel-and-search)). Only `app:prune` deletes them, and it holds the operations lock (§10) and is suspended while a recovery is open. This is what lets a database snapshot and its files form one consistent package.
- Kasir Latansa keeps its own database, volumes, credentials, keys and packages. Nothing is shared except the operations lock (§10).

## 6. *Pengaturan › Backup & Pemulihan* (S-76)

Owner only. The server checks the capability `backups.manage` (owner-only) on every route. Admin Operasional gets 403 and the page is absent from navigation (T-BAK-01). Restore and key actions also need a password confirmation from the last 5 minutes.

The page is mobile-first and uncluttered ([04-UI-UX](04-UI-UX.md) S-76, written with S20). From top to bottom:

1. **Status.** One summary line plus three facts:
   - last successful automatic backup;
   - last verified external copy, with its age;
   - health: *Sehat*, *Perlu perhatian* or *Gagal*, with the reason.

   An external copy older than 7 days shows *Salinan eksternal terakhir {n} hari lalu* (also on Beranda's *Perlu perhatian*).
2. **Actions.**
   - *Cadangkan sekarang*.
   - *Simpan ke penyimpanan eksternal*, for the selected package.
   - *Periksa file cadangan*.
   - *Pulihkan dari cadangan*.
   - *Kunci pemulihan*: shown first if no key exists, and it blocks every backup until one exists.
3. **Progress.** Steps of the running job with live status: *Membuat*, *Memeriksa*, *Mengenkripsi*, *Menyalin*, *Memverifikasi* and *Selesai*, or the failure and what to do next.
4. **History.** A numbered list, newest first. Each row has the kind (*Harian*, *Mingguan*, *Bulanan*, *Manual*, *Sebelum migrasi*, *Sebelum pemulihan*), date `DD-MM-YYYY HH:mm:ss WIB`, size, verification state and external-copy state. The full long-form date shows on open.

A package moves through separate, visible states. A later state is never shown before its check has passed:
- **dibuat** (generated);
- **terverifikasi** (contents checked before encryption, encrypted file hash recorded);
- **tersalin** (the external file was written completely);
- **salinan cocok** (the external file read back matches the hash);
- **dikonfirmasi pemilik** (the owner confirms it is on external media).

## 7. Manual backup to external storage

- **Where the browser can stream to disk** (`showSaveFilePicker`, File System Access API; desktop Chrome and Edge over HTTPS):
  1. The owner picks the file location in the browser's own save dialog.
  2. The page streams the download (`fetch` body piped into `FileSystemWritableFileStream`) without buffering it in memory.
  3. It closes the file, reads it back through the handle and compares its SHA-256, computed incrementally with an audited library, with the server's hash.
  4. The owner then ticks *File ini tersimpan di flashdisk, SSD atau HDD eksternal*. The browser cannot tell whether a location is a removable drive, and the page says so.
  5. The chosen directory handle may be remembered (IndexedDB) so the next save starts there. Permission is requested again whenever the browser requires it.
- **Fallback for other browsers and phones:**
  1. A normal download, through a short-lived link.
  2. Guidance: *Pindahkan atau salin file ini ke flashdisk/SSD eksternal, lalu periksa dengan Periksa file cadangan*.
  3. *Periksa file cadangan* reads a file the owner picks and checks it in the browser against the recorded hash. It works in every browser.
  4. A finished HTTP download alone is never called verified.
- **Failures:** cancel, a broken connection, a removed drive, a full disk or a write error.
  - The writable stream is aborted, so the browser discards the partial file, and the copy stays *belum tersalin*.
  - *Coba lagi* restarts from zero with a new link.
- **Downloads:** a single-use URL, valid 10 minutes, bound to the owner's session. Responses carry `Cache-Control: no-store` and an attachment filename the server generates. Every download is logged.
- **Physical media verification is an owner device check (HW-08)**, not an automated test result.

## 8. Backup package

**File name:** `latansajogja-{YYYYMMDD}-{HHmmss}-{kind}.backup.age`.

**Content:** an [age](https://age-encryption.org/v1)-encrypted POSIX tar holding:
- `manifest.json`:
  - format version `1`;
  - application `latansajogja`;
  - the release SHA and image digest;
  - the last migration;
  - PostgreSQL server and dump versions;
  - created at (UTC and WIB);
  - the kind;
  - row counts per table;
  - the numbering high-water marks (document sequence, product code sequence, register maximum);
  - one entry per file with path, size and SHA-256.
- `db.dump`: `pg_dump --format=custom` as `latansajogja_backup`, one consistent snapshot.

  It holds every table:
  - users, companies, master data, projects, purchases, stock and its moving-average history;
  - documents, the issuance register, settings, number counters and the activity log;
  - sessions excepted.
- `files/`: every file the snapshot references, read after the snapshot. Files are immutable (§5), so the set is consistent:
  - final PDFs, uploads, product photos;
  - company logos, signatures and stamps;
  - `numbering/last-issued`.

  It never includes `preview-cache/`, `tmp/`, other applications, `.env`, `APP_KEY` or infrastructure secrets.

**Build and integrity:**
1. The package is built in `latansajogja-backups/tmp/` under a temporary name with mode 0600.
2. Before encryption it is checked: `pg_restore --list` succeeds, file hashes match the manifest, and the tar is complete.
3. It is then encrypted by streaming through the pinned `age` binary to the app's recipient.
4. Its SHA-256 is recorded, and it is renamed into place.

Only then is the row marked *terverifikasi*. A failure deletes the temporary file and records the reason (T-BAK-02).

**Reading a package** (restore, *Periksa file cadangan*): checked in this order, before anything else happens:
1. age authentication (the payload is authenticated);
2. tar safety: no absolute paths, no `..`, no links, at most 200,000 entries, every entry size declared, total expanded size at most 4 × the package and below the free space;
3. manifest application and format;
4. per-file hashes.

A wrong application, a newer format or a schema newer than this release is refused (T-BAK-03).

## 8.1 Keys

- **age X25519 key pair, created in the owner's browser** with the `age-encryption` (typage) library when the owner chooses *Buat kunci pemulihan*.
  - The private key is shown once, downloaded as `latansajogja-kunci-pemulihan-{tanggal}.txt` and offered as a printable page.
  - The server stores only the public recipient, so a stolen server or backup volume cannot decrypt any package.
- **What the owner is told plainly:** *Simpan kunci ini di dua tempat terpisah (misalnya flashdisk dan kertas di brankas). Tanpa kunci ini, cadangan tidak bisa dipulihkan oleh siapa pun.*
- **At restore time** the owner provides the key file or text. It is used in memory to decrypt into the isolated staging area and is never stored, logged or sent anywhere else.
- **Changing the key** creates a new recipient for future packages. Older packages still need the older key, and the page lists which key each package uses (by its public fingerprint).
- **Separate from backups:**
  - `APP_KEY`, needed for sessions and 2FA secrets;
  - the database passwords;
  - the Coolify settings.

  These stay in the owner's offline copy ([07 §4](07-DEPLOYMENT.md#4-variables)). The disaster runbook (§12) lists them.

## 8.2 Schedule, retention and copies

**When packages are made:**
- daily at **02:30 WIB**, 30 minutes after Kasir Latansa's;
- before every approved production migration (§4);
- before every recovery, when the current database is reachable (§9);
- on *Cadangkan sekarang*;
- before a release when its risk note asks for one.

**Retention on `latansajogja-backups`:**
- 7 daily, 4 weekly (Sunday) and 12 monthly (1st of the month);
- manual, pre-migration and pre-recovery packages are kept 30 days.

Pruning:
- runs only after a new package is verified;
- never removes the newest verified package or a package of an open recovery;
- stops with *Perlu perhatian* when free disk would drop below 20 % or below 3 × the newest package.

Targets are subject to the measured disk headroom.

**Copies and the 3-2-1 rule:**
1. the live data;
2. the server-local packages (same disk, so not enough alone);
3. the owner's external copy, which goes off-site when the drive is kept elsewhere.

The VPS provider's own weekly machine backups are a further, whole-server layer outside this app's control.

Full 3-2-1 compliance is claimed only after the owner has verified an off-site copy. The status page shows what is proven.

An automatic off-site copy needs another storage account. The zero-cost option is Q-11's free-tier S3-compatible bucket, receiving the already encrypted package. It is optional and never a paid service.

## 9. Owner recovery

The recovery workflow is a guided flow on S-76 (A-BAK-05). Every step is a fixed operation of the ops container, never free SQL or shell. It holds the operations lock and has a time limit per step. Every step is logged in the activity log and in `ops_requests`.

1. **Choose.** The owner selects the encrypted package from external storage. It is uploaded in resumable 8 MB chunks with per-chunk hashes into `latansajogja-backups/incoming/`.
2. **Validate (§8):**
   - key;
   - authentication;
   - archive safety;
   - manifest;
   - application identity;
   - format and schema compatibility.
3. **Show:**
   - the package date in long form;
   - the counts per area: companies, projects, documents, stock records, files;
   - what will be lost: *Data yang dibuat setelah {tanggal} {jam} WIB tidak ada di cadangan ini*, with the current counts of records newer than the package.
4. **Confirm:**
   - password confirmation;
   - type the company-neutral phrase `PULIHKAN`;
   - an explicit *Pulihkan* button.
5. **Capacity check.** Refuse, with the free space needed, unless the disk holds 3 × (current database size + package) plus a 20 % reserve. Without the room, the safe alternative is the disaster runbook on a second machine (§12).
6. **Maintenance.** Turn on maintenance mode with a bypass for the owner's session and stop the scheduler.
7. **Safety backup.** Create and verify a *Sebelum pemulihan* package of the current state. If it fails, stop and change nothing.
8. **Isolated restore.** Restore into a new database `latansajogja_restore_{id}` (`pg_restore --no-owner --role=latansajogja_owner`, then the grants of §2) and the files into `latansajogja-files/restore/{id}/`.
9. **Validate the restored copy.** Run `app:integrity` against it:
   - schema at a known migration;
   - balances recomputed from movements;
   - money invariants;
   - every document's file and SHA-256;
   - photos;
   - permissions and owners present;
   - row counts equal to the manifest.

   Any failure ends the attempt: the live database and files are untouched, and maintenance is lifted (T-BAK-05).
10. **Numbering.** Reconcile with the guard and the high-water marks (§10.1) before reopening.
11. **Cutover:**
    1. Terminate runtime sessions.
    2. Rename the live database to `latansajogja_pre_restore_{id}`, then the restored one to `latansajogja`.
    3. Move the restored files into place additively. Nothing on the volume is deleted.

    If anything fails, rename back.
12. **Preserve.** Keep the previous database and the pre-restore package until the owner closes the recovery. `app:prune` stays suspended until then.
13. **Verify.** Health and `/up` checks, then *Pemulihan selesai* with a summary. The owner checks Beranda and the latest documents, then closes the recovery.

Further rules:
- Records made after the package time are re-entered from final PDFs, uploads and the activity log. A historical backup is never merged into current data without an approved reconciliation procedure.
- A failed software deployment never triggers a restore.

## 10. Operations lock

- **Within the app:** one job at a time, with a PostgreSQL advisory lock plus a row in `ops_requests`. A second request is refused with *Proses lain sedang berjalan* (T-BAK-06).
- **Across the apps on the VPS:** an exclusive `flock` on a file in a host directory bind-mounted into both apps' ops containers. Both apps take it around:
  - backups;
  - migrations;
  - restores;
  - drills;
  - and, via the deploy workflow, deployments, through the ops container's `ops:lock` command.

  The path is chosen with Kasir Latansa and kept private; the app reads it from `OPS_LOCK_FILE` and never writes a host path into code (tests use a temporary file).
- **How a job takes it** (`App\Ops\OperationsLock`, refused without waiting): the exclusive `flock` first, then the PostgreSQL advisory lock, then a `running` row in `ops_requests`, which a partial unique index keeps to one. Because the advisory lock is held, a `running` row found at the start belongs to a process that died and is closed as `failed`. A process holds at most one lock, so a nested request is refused like any other. While `ops_requests` does not exist yet (the migration that creates it), the first two carry the exclusion.
- **`ops:lock`** (ops container only) is how `deploy.yml` holds it around a deployment: it takes the same three layers as kind `deploy`, prints `LOCK_ACQUIRED`, holds them until `--ttl` seconds pass (default 30 minutes), SIGTERM or `ops:lock --release`, and prints `LOCK_BUSY` with exit code 75 when another job holds the lock. `--status` prints `FREE` or `HELD …`; `--release` ends only a `deploy` lock, never a backup, migration or recovery. A crashed holder frees everything with its process.
- GitHub Actions concurrency only orders one repository's runs, so it is no cross-app lock.

## 10.1 Numbering after a restore

The existing restore guard remains authoritative ([02 §6.6](02-ARCHITECTURE.md#66-numbering-guard-and-reconciliation), [03 §3.6](03-DATABASE.md#36-documents-and-uploads), BR-42). It works as follows:
- `numbering/last-issued` on the file volume is never restored downward. A restored package's copy is used only if it is higher.
- The final PDFs on the volume name every issued sequence.
- A guard above the register locks finalizing with `NUMBERING_LOCKED` until reconciliation.

Recovery step 10 runs `app:numbering-reconcile` with the highest of:
- the guard;
- the live database's sequence, which is readable from the pre-restore package;
- the PDFs.

It also moves `product_code_seq` forward. If the marks disagree in a way it cannot resolve, finalizing stays locked and the owner is asked. A number range is never guessed (T-BAK-04).

## 11. Delivery pipeline and data safety

**Path:** Claude Code → GitHub → GitHub Actions → GHCR → Coolify → VPS.

**Build:**
1. Images are built and verified only in GitHub Actions (`release.yml`, image smoke including T-DP-04) and pushed by digest.
2. Coolify pulls that digest; it never builds the application on the VPS.

**Deploy:** `deploy.yml` runs after the release pull request is merged. It runs in the GitHub Environment `production`, which:
- allows deployments from `main` only;
- requires the owner as reviewer;
- holds the single deploy secret, a Coolify API token with the `deploy` scope only.

The workflow (`plan` without secrets, then `deploy` in the Environment):
1. checks that the digest is the one both deploy files pin, that its revision is a commit of `main` whose `gate` was green, that the merged pull request is the release pull request naming that version, and that a migration flag has the owner's approval (label `migration-approved-<sha12>`, which names the release it approves, so a later release needs its own);
2. takes the operations lock (`ops:lock` through the ops container, §10); a busy lock, or no way into the ops container, refuses the deployment;
3. calls the Coolify deploy endpoint for `latansajogja` and waits for it, gives the lock back, then does the same for `latansajogja-ops`;
4. leaves `/version` and the read-only smoke to `smoke.yml`, which waits until `/version` returns the SHA.

Coolify's push-to-deploy and auto-deploy are off, so no second, uncontrolled path exists.

Untrusted workflows never see the token: pull requests and forks don't, and neither does `pull_request_target`, which is never used.

Docs-only changes, `docs/**` including `STATUS.md`, build no image and deploy nothing.

**One GitHub account limit:** the owner and the agents use the same GitHub account, so GitHub cannot technically tell the owner's approval from an agent's. Until Q-24 is answered:
- agents never approve a deployment;
- agents never edit environment protection, rulesets or `deploy.yml` outside a pull request that names the change;
- the owner's approval in the GitHub UI is the authorization.

**Before deploying:**
- `gate` is green;
- the image digest matches;
- the schema is compatible (no unapproved migration);
- the resource headroom check passes (COMMON-STANDARD §12.8);
- the volumes have the expected identity;
- a backup newer than 26 hours exists.

**After deploying:**
- `/version` returns the expected SHA;
- non-destructive smoke checks pass;
- the sibling app is healthy.

Smoke checks never run seeders, destructive tests or financial test transactions against live data.

**On failure:**
- Stop further releases and diagnose.
- Software rollback is the previous verified digest, which is compatible because migrations are additive.
- There is never an automatic down-migration or database restore.
- If the previous image cannot run on the current schema, use an approved forward fix.

Kasir Latansa deploys first; Jogja follows after Kasir's stability and resource checks.

**Proposed standing deployment policy.** It is **not yet approved** and becomes active only after the first successful production release and an explicit owner approval.

| Automatic after approval | Always needs a separate owner authorization |
| --- | --- |
| UI and UX improvements, motion, ordinary bug fixes, approved features without database changes, verified performance work | Production migrations; database permissions; financial or inventory integrity changes with real business risk; authentication or authorization changes with security impact; backup and recovery policy; data deletion or restore; shared infrastructure; DNS or firewall; any expenditure |

`release.yml` classifies each release from its changed paths (`docker/release/classify.sh`) and labels it in the release pull request (`release-routine` or `release-needs-owner`). A release touching any of these is never classified as routine:
- `database/` (migrations and seeders);
- `app/Domain/`, `app/Support/DataProtection*`, `app/Ops/` and the operations commands (`app:migrate`, `app:integrity`, `ops:lock`, `ops:work`, `app:prune`, backup);
- authentication, authorization or contracts permissions: `app/Policies/`, the access middleware (`CompanyScope`, `EnsureActiveUser`, `EnsureOwnerTwoFactor`, `EnsurePasswordChanged`), `app/Enums/Capability.php` and `Role.php`, `app/Actions/Fortify/`, the Fortify provider, `config/auth.php`, `config/fortify.php`, `contracts/permissions.json`;
- `config/database.php` and `config/ops.php`;
- `deploy/`, `.github/`, the `Dockerfile`, `docker/` and `.dockerignore`.

## 12. Disaster recovery runbook (application unavailable)

The procedure for the owner or an authorized operator, for when the VPS or the app is gone. It is kept as a printed and private copy, and summarized here without identifiers.

1. **Need:**
   - the latest external package;
   - the matching recovery key;
   - `APP_KEY` and the owner's 2FA recovery codes (offline copy);
   - the release SHA and image digest from the package manifest;
   - this runbook.
2. **Bootstrap.** Set up a compatible server with Coolify as in [07 §3](07-DEPLOYMENT.md#3-one-time-setup-owner-or-hostinger-agent):
   - PostgreSQL 18;
   - the roles from `database/sql/roles.sql`;
   - volumes;
   - the web and ops resources at the manifest's digest;
   - `APP_KEY` from the offline copy.
3. **Isolated restore.**
   1. On the operator's machine or the new server: `age -d -i key.txt package.backup.age | tar -x` into an empty folder.
   2. Check the hashes listed in `manifest.json`.
   3. `pg_restore --no-owner --role=latansajogja_owner -d latansajogja_restore db.dump`.
   4. Copy `files/` into the files volume.
4. **Validate.** Run `php artisan app:integrity --database=latansajogja_restore --files=…` in the ops container.
5. **Configuration.** Re-enter the variables of [02 §15](02-ARCHITECTURE.md#15-configuration) from the owner's offline copy.
6. **Numbering.** Run `app:numbering-reconcile` with the floor from paper or sent documents (§10.1).
7. **Cutover and acceptance:**
   - rename the restored database to `latansajogja`;
   - deploy;
   - `/up` and `/version`;
   - the owner signs in, checks Beranda, the latest documents and stock;
   - only then point DNS.
8. **Rollback.** Keep the restored database and package untouched until the owner accepts. If acceptance fails, fix and repeat from step 3.

The tools needed are `age`, `tar` and `pg_restore` 18. All are free, and they work without the original application.

## 13. Changes to COMMON-STANDARD (proposed to Kasir Latansa)

These are recorded here instead of being applied silently:
- **§12.3 Start-up:**
  - no `migrate` at start;
  - a separate ops container;
  - role separation.
- **§12.4 Releases:** deployment is triggered by `deploy.yml` with a deploy-scoped Coolify token in a reviewer-protected environment, replacing "no Coolify tokens in GitHub". The release pull request remains the digest record.
- **§12.5 Backups:**
  - app-made encrypted packages (database and files together) with external copies, replacing Coolify database backups plus rclone file sync as the primary mechanism;
  - Coolify database backups may stay as an extra layer;
  - the cross-app `flock` lock;
  - schedules 02:00 WIB (Kasir) and 02:30 WIB (Jogja).
- **§12.7:** coding sessions use infrastructure connectors read-only, and only when the owner asks.

Differences from COMMON-STANDARD 1.5.0 §12.3–§12.10, recorded by S15 so that none is silent (each is a proposal to the standard, not a change to it):
- **§12.3 Ops identities:** the standard names the ops role set generically; Jogja's are `latansajogja_owner` (no login), `_migrator`, `_app`, `_backup` and `_recovery` ([§2](#2-database-identities)). The ops container also holds the runtime login `latansajogja_app` as its default connection for the rows its jobs write.
- **§12.3 Ops resource:** the second Coolify application builds `/deploy/ops` (the same digest, its own `ops:work` command, a SIGTERM stop and a heartbeat health check), the same arrangement as Kasir's `deploy/ops/Dockerfile`; the Jogja pipeline's release pull request rewrites only the `FROM` line of both files.
- **§12.3 Storage:** named volumes `latansajogja-files` and `latansajogja-backups` instead of host paths `/srv/latansa/<slug>/…`; only the lock directory is a host bind mount, named by `OPS_LOCK_FILE` (the standard's `/srv/latansa/shared/locks/ops.lock` is the suggested value, agreed with Kasir).
- **§12.3 Scheduler:** `ops:work` runs `schedule:run` in the ops container, replacing the Coolify scheduled task of the standard, so the web container never runs a job.
- **§12.4 Deployment:** `deploy.yml` with a `deploy`-scoped Coolify token in a reviewer-protected Environment (above), a lock taken with `ops:lock`, and the release classification and migration approval label of §11.
- **§12.5 Backups:** app-made encrypted packages (above); `rclone` serves only the optional off-site copy of finished packages, not a `files/current` sync, so there is no `app:backup-files`.
- **§12.10 Backup key:** an X25519 `age` recipient whose private key the owner's browser generates and the server never sees (docs/10 §8.1), replacing the libsodium key derived from a recovery code.
- **§12.2 Image:** the `age` binary is built from its tagged source in a digest-pinned Go image and verified by the SHA-256 of the (reproducible) binary, because no release asset can be fetched during a build; the `rclone` and PostgreSQL 18 client binaries come from digest-pinned images.

[cs12]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#12-delivery-and-operations
