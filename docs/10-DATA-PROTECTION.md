# 10 — Production data protection, backup and recovery

## Recovery extension · 2027-01-02

Back up the database, private storage including signed copies, and the issuance guard together. `FileSet` enumerates signed-copy paths and digests. Verify the chain from issued edition to official PDF and each attachment during isolated recovery. Never backfill an unknown actor with the reader's name.

After a recovery gap, block issuance until the register and guard have been reconciled. For configured printed series also reconcile the last externally issued ordinal and restore a safe next value per company, type and applicable period. A technical sequence alone cannot establish a missing custom ordinal. Preserve intervening writes and files. Escalate ambiguous evidence instead of replacing the live database with an older copy.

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
   - **The backup seam.** `app:migrate` asks only the interface `App\Ops\PreMigrationBackup` (`verifiedWithin(release, minutes)` and `makeAndVerify(release)`). S15 shipped it with `NoPreMigrationBackup`, which never has a verified package, so `app:migrate` refused every migration of a populated production database; S20 binds the real `App\Backup\PackagePreMigrationBackup` and `RecoveryState` (whether a recovery is open, which suspends `app:prune`) in `AppServiceProvider`, and `app:migrate` itself did not change. The real binding accepts only a verified *Sebelum migrasi* package of this release, at most 60 minutes old, whose file is on the volume and matches its hash; otherwise it makes and verifies one under the lock `app:migrate` already holds. It needs a recovery key: **the very first migration of a populated database (a release that adds a table) therefore needs the owner to have made the key first**, and without one `app:migrate` refuses with the message of `BACKUP_NO_KEY` (*Belum ada kunci pemulihan…*). The schema of the first release is created on an empty database, which has nothing to lose and needs no package (above). The S15 fallback and the real binding are each tested (T-DP-03, T-BAK-02).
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

1. **Status.** One summary block plus the facts:
   - health: *Sehat*, *Perlu perhatian* or *Gagal*, with every reason in plain words;
   - last successful automatic backup (and, when the newest attempt failed, that it failed and why);
   - last confirmed external copy, with its age (*belum ada*, *hari ini* or *{n} hari lalu*);
   - the schedule, the free space of the backups volume, and the optional off-site copy (*Belum diatur, jadi tidak ada yang diunggah ke luar server* when no bucket is set).

   The health is one list of reasons that Beranda's *Perlu perhatian* reads too ([05 §6](05-FLOWS.md#6-failure-and-recovery-matrix)), so the two never disagree. *Gagal* means something the owner relied on did not happen (the last backup failed, a recovery needs the operator); *Perlu perhatian* means there is still time to act:
   - no recovery key yet (every environment);
   - no verified backup in the last 26 hours;
   - no external copy confirmed yet, or the newest one older than 7 days (*Salinan eksternal terakhir {n} hari lalu*);
   - the backups volume below 20 % free or below 3 × the newest package;
   - a recovery waiting to be closed;
   - the last off-site copy failed.

   Reasons that depend on the schedule and on the owner's routine (the missing backup, the external copy, the disk) count in production only, so a development installation without a scheduler does not read as broken.
2. **Actions.**
   - *Cadangkan sekarang*.
   - *Simpan ke penyimpanan eksternal*, for the selected package.
   - *Periksa file cadangan*.
   - *Pulihkan dari cadangan*.
   - *Kunci pemulihan*: shown first if no key exists, and it blocks every backup until one exists. *Cadangkan sekarang* is disabled with *Buat kunci pemulihan dulu.* until then.
   - *Tutup pemulihan*, on a finished recovery (§9 step 13).
3. **Progress.** Steps of the running job with live status: *Membuat*, *Memeriksa*, *Mengenkripsi*, *Menyalin*, *Memverifikasi* and *Selesai*, or the failure and what to do next. The page reads the state every 2.5 seconds only while a job or a recovery runs or maintenance is on; a still page makes no requests.
4. **History.** A numbered list, newest first. Each row has the kind (*Harian*, *Mingguan*, *Bulanan*, *Manual*, *Sebelum migrasi*, *Sebelum pemulihan*), date `DD-MM-YYYY HH:mm:ss WIB`, size, verification state and external-copy state. *Rincian* opens the long-form date, the file name, the SHA-256 and the fingerprint of the key. A package whose file is gone from the volume says *File tidak ditemukan di server* and offers no save. Only a package with its sidecar file (`{name}.json`, written with the package and read back to rebuild the rows after a restore) is listed.
5. **Pemulihan.** Under the history, the last recoveries with their state (*Menunggu dijalankan*, *Sedang berjalan*, *Menunggu penutupan*, *Ditutup*, *Gagal, data tidak berubah*, *Gagal, data dikembalikan*, *Perlu tindakan operator*, *Latihan selesai*), the failure in plain words and *Tutup pemulihan* once it finished.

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
  5. S20 does not remember the location: the browser's own dialog decides where the next save starts, so no handle is kept on the device.
- **Fallback for other browsers and phones:**
  1. A normal download, through a short-lived link.
  2. Guidance: *Pindahkan atau salin file ini ke flashdisk/SSD eksternal, lalu periksa dengan Periksa file cadangan*.
  3. *Periksa file cadangan* reads a file the owner picks and checks it in the browser against the recorded hash; nothing is uploaded. It works in every browser, and a file the browser renamed (`salinan (1).backup.age`) still matches by its hash and size and says so. A match can be recorded as the copy (*salinan cocok*); it never confirms the medium.
  4. A finished HTTP download alone is never called verified.
- **Failures:** cancel, a broken connection, a removed drive, a full disk or a write error.
  - The writable stream is aborted, so the browser discards the partial file, and the copy stays *belum tersalin*.
  - *Coba lagi* restarts from zero with a new link.
- **Downloads:** a single-use URL, valid 10 minutes, bound to the owner's session. Responses carry `Cache-Control: no-store`, `X-Content-Type-Options: nosniff` and an attachment filename the server generates. The link is spent before the first byte, so an interrupted download needs a new link. Only the hash of the token is stored. The link (A-BAK-04) and every download (A-BAK-05) are logged with the address of the request. The link needs the password from the last 5 minutes; the page asks for it in place and repeats the request.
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
  - one entry per file with path, size and SHA-256;
  - `mac`, the seal: an HMAC-SHA256 over the canonical manifest (keys sorted at every depth) under a key derived with HKDF-SHA256 from this server's `APP_KEY` (`App\Backup\ManifestSeal`). `age` only proves that a package was encrypted to the app's public recipient, which anyone holding that recipient can do; the seal proves that this server built the manifest, and the manifest binds the SHA-256 of `db.dump` and of every file.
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
2. Before encryption it is checked: `pg_restore --list` succeeds and lists only the entries a restore allows (step 5 of reading below), file hashes match the manifest, and the tar is complete. A database holding an object the application never creates therefore cannot be backed up until the object is removed.
3. It is then encrypted by streaming through the pinned `age` binary to the app's recipient.
4. Its SHA-256 is recorded, and it is renamed into place.

Only then is the row marked *terverifikasi*. A failure deletes the temporary file, leaves no package and records the reason (T-BAK-02).

The data of `sessions`, `cache` and `cache_locks` is left out of `db.dump` (their structure stays). A backup is never made while no recovery key exists, and the manifest never holds a secret.

The one exception to failing closed is the *Sebelum pemulihan* package: it is taken of a system that may already be damaged, which can be the reason for the recovery. When a referenced file is missing or does not match its hash, that package is still made and its manifest lists them under `incomplete` (`missing_files`, `mismatched_files`); every other kind refuses to be made and records which file is wrong.

**Reading a package** (restore, *Periksa file cadangan*): checked in this order, before anything else happens:
1. age authentication (the payload is authenticated);
2. tar safety: no absolute paths, no `..`, no links, at most 200,000 entries, every entry size declared, total expanded size at most 4 × the package and below the free space;
3. manifest application and format, then its seal (`PACKAGE_UNVERIFIED`): the current `APP_KEY` and `APP_PREVIOUS_KEYS` verify it, so a rotated key still reads older packages, and a server reinstalled without the offline `APP_KEY` reads none;
4. per-file hashes;
5. the dump's table of contents (`pg_restore --list`, `App\Backup\Pg::restoreList`): a dump `pg_restore` cannot list is damaged (`PACKAGE_CORRUPT`); every entry must be of a kind the migrations and `database/sql/roles.sql` create (table, table data, sequence and its ownership and value, default, constraint, foreign key, index, view, function, trigger, comment, grant) in the `public` schema, or the `pg_trgm` extension and the `public` schema themselves with their comments and grants. Any other entry (a rule, policy, event trigger, publication, subscription, foreign server or user mapping, large object, procedure, type, another schema or extension) refuses the whole package (`PACKAGE_UNSAFE`).

A wrong application (Kasir Latansa's package included), a newer format, a manifest this server did not seal or a schema newer than this release is refused with its own message, and an older schema is accepted and restored as it is (`/up` then answers `SCHEMA_BEHIND` until the owner-authorized `app:migrate` runs). A package of an application that does not belong here, or one that is cut, damaged or unsafe, is refused whole and nothing is changed (T-BAK-03). The key check of the page (A-BAK-13) reads a package this way inside the web request, bounded by `check_seconds` (15 minutes); a package so large that the web resource's request limit is not enough is restored through the runbook (§12).

## 8.1 Keys

- **age X25519 key pair, created in the owner's browser** with the `age-encryption` (typage) library when the owner chooses *Buat kunci pemulihan*.
  - The private key is shown once, downloaded as `latansajogja-kunci-pemulihan-{tanggal}.txt` and offered as a printable page.
  - The server stores only the public recipient, so a stolen server or backup volume cannot decrypt any package.
- **What the owner is told plainly:** *Simpan kunci ini di dua tempat terpisah (misalnya flashdisk dan kertas di brankas). Tanpa kunci ini, cadangan tidak bisa dipulihkan oleh siapa pun.*
- **At restore time** the owner provides the key file or text. It is used in memory to decrypt into the isolated staging area and is never stored, logged or sent anywhere else.
- **Changing the key** creates a new recipient for future packages. Older packages still need the older key, and the page lists which key each package uses (by its public fingerprint, the first 16 hex characters of the SHA-256 of the recipient, `XXXX-XXXX-XXXX-XXXX`).
- **In the browser** the key pair is proved before it is shown: a random message is encrypted to the recipient and decrypted with the key, and another key must not open it. The key is shown once, can be copied, saved as a file (a valid `age` identity file: comments and the key) and printed, and the page installs the recipient only after the owner ticks that the key is saved. The private key is never sent, stored in the browser or logged; closing the dialog drops it. Creating and changing the key need the password from the last 5 minutes.
- **Separate from backups:**
  - `APP_KEY`, needed for sessions, 2FA secrets and the seal of every package manifest (§8): a server without the `APP_KEY` that made a package refuses to read it;
  - the database passwords;
  - the Coolify settings.

  These stay in the owner's offline copy ([07 §4](07-DEPLOYMENT.md#4-variables)). The disaster runbook (§12) lists them.

## 8.2 Schedule, retention and copies

**When packages are made:**
- daily at **02:30 WIB**, 30 minutes after Kasir Latansa's (the schedule of `ops:work`; a run that did not produce a package is retried at 03:30 and 05:30, never while a recovery holds the application);
- before every approved production migration (§4);
- before every recovery, when the current database is reachable (§9);
- on *Cadangkan sekarang*;
- before a release when its risk note asks for one.

**Retention on `latansajogja-backups`:**
- 7 daily, 4 weekly (Sunday) and 12 monthly (1st of the month);
- manual, pre-migration and pre-recovery packages are kept 30 days.

The outcome of each automatic run is recorded in `system_runs` (`backup`) and shown on S-76 and in *Perlu perhatian* when it failed or when no verified package is newer than 26 hours: the newest successful run or the newest verified package of the catalog, whichever is later, so a restored database that knows no finished run still counts the packages on the volume (LJ-024).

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

An automatic off-site copy needs another storage account. The zero-cost option is Q-11's free-tier S3-compatible bucket, receiving the already encrypted package. It is optional and never a paid service. With `BACKUP_OFFSITE_REMOTE` empty nothing is uploaded and S-76 says so; with it set, `rclone` copies the newest verified package after each backup, mirrors the local retention on the remote, records the outcome in `system_runs` (`offsite_copy`) and shows a failure in *Perlu perhatian*. An upload never deletes a package the database or an open recovery refers to. It is tested against a local rclone remote (T-OPS-03).

## 9. Owner recovery

The recovery workflow is a guided flow on S-76 (A-BAK-09 to A-BAK-15). Every step is a fixed operation of the ops container, never free SQL or shell. It holds the operations lock and has a time limit per step. Every step is logged in the activity log and in `ops_requests`.

**How it is built (S20).** The web resource only accepts the request: the upload, the key check and the confirmation write a control file `recovery/{id}/state.json` on the backups volume and an `ops_requests` row, and `ops:work` in the ops container runs it (`App\Backup\Recovery\RecoveryRunner`, T-BAK-04, T-BAK-05). The phase is written to the control file *before* it starts, because the database itself is swapped and cannot carry its own state. A restart of the ops container decides from the recorded phase and the real database names: before the renames it rolls back, after them it rolls forward (`recovery:resume`). A phase past its time limit stops the recovery as *STEP_TIMEOUT* (the restore itself 2 hours, the drain 2 minutes, the switch 5 minutes, every other phase 30 minutes).

1. **Choose.** The owner selects the encrypted package from external storage. It is uploaded in resumable 8 MB chunks with per-chunk hashes (`X-Chunk-SHA256`) into `latansajogja-backups/incoming/`; a chunk that does not match its hash, the declared size or its position is refused and kept nowhere, a repeat of the same file resumes from the chunks the server holds, and an upload not finished in 48 hours is removed. Starting, sending and finishing an upload need the password from the last 5 minutes.
2. **Validate (§8):**
   - key (the owner pastes or picks the key file; it is read into memory for this one request, never stored or logged, and the page drops it as soon as the check ends);
   - authentication;
   - archive safety;
   - manifest;
   - application identity;
   - format and schema compatibility.

   A refusal says which of these failed in plain Indonesian and changes nothing.
3. **Show:**
   - the package date in long form;
   - the counts per area: companies, projects, documents, stock records, files;
   - what will be lost: *Data yang dibuat setelah {tanggal} {jam} WIB tidak ada di cadangan ini*, with the current counts of records newer than the package.
4. **Confirm:**
   - password confirmation;
   - type the company-neutral phrase `PULIHKAN`;
   - an explicit *Pulihkan* button.
5. **Capacity check.** Refuse, with the free space needed, unless the disk holds 3 × (current database size + package) plus a 20 % reserve. Without the room, the safe alternative is the disaster runbook on a second machine (§12). The page shows the space needed and the space free before the owner confirms, and the check is repeated at the start of the run. S20 measures the backups and files volumes; the database server's own volume is the operator's to watch (07 §8).
6. **Maintenance, drain and write fence.** Turn on maintenance mode with a bypass for the owner's session and stop the scheduler. Drain the writes: let running requests finish for up to 0.75 of the step's time, then terminate the runtime sessions that are still busy. Then fence the live database (LJ-016): take `CONNECT` on it from `PUBLIC` and the application's login (recording who held it, with the database oid, in the control file before anything is revoked) and end every other session on it but the recovery's own. A request that passed the maintenance check before it began, with a session idle during the drain, can otherwise still commit a write that is in neither the safety package nor the restored database. Any undo, and a restart before the cutover, gives `CONNECT` back to exactly that database; a restored database that goes live has the grants of §2, and the previous one stays closed to the application. The backup and recovery logins are never fenced. A superuser login (development only) is not held back by the revoke.
7. **Safety backup.** Create and verify a *Sebelum pemulihan* package of the current state. If it fails, stop and change nothing.
8. **Isolated restore.** Restore into a new database `latansajogja_restore_{id}` (`pg_restore --no-owner --no-acl --role=latansajogja_owner --use-list`, then the grants of §2). The list is made from the table of contents of the very file being restored and checked again as in §8 step 5; grant entries are left out, because the grants come from §2 and never from a package and the files into `latansajogja-files/restore/{id}/`. A restore never creates a role: the owner role comes from `DB_RECOVERY_OWNER_ROLE`. A package is made under the operations lock, so its dump always holds the `running` `ops_requests` row of the backup that made it; that row, and any `queued` one, belongs to no process in the copy and is closed there as `failed`, with the reason, before the switch (LJ-024). Left open, it would read *Proses lain sedang berjalan* after the switch.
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
    1. Move the restored files into place additively, with a crash-safe journal (hard links; nothing on the volume is deleted or overwritten). Files are immutable and uniquely named, so extra files are harmless if the switch of the database does not happen; `app:prune` removes the unreferenced ones after 24 hours.
    2. End the remaining sessions on the live database and close it to connections (writes were drained and fenced at step 6).
    3. Rename the live database to `latansajogja_pre_restore_{id}`, then the restored one to `latansajogja`.
    4. Verify the generation: the restored database must answer under the live name with the marker of this recovery, and the numbering guard is raised again (§10.1).

    If anything fails, rename back; the undo is retried, and if it cannot be done the recovery says so honestly (*Perlu tindakan operator*), keeps the previous database untouched and keeps the application in maintenance until the operator has repaired the names by hand (§12) and run `php artisan recovery:close {id} --acknowledge`. S20 runs the file step before the database step (the order above), not after it as an earlier draft had it: it is the only order in which a failed database switch leaves nothing to undo on the volume.
12. **Preserve.** Keep the previous database and the pre-restore package until the owner closes the recovery. `app:prune` stays suspended until then. Closing (A-BAK-15, *Tutup pemulihan*) only lifts the suspension and the maintenance record: the application never drops `latansajogja_pre_restore_{id}`, so the operator removes it deliberately when the owner has accepted the result.
13. **Verify.** Health and `/up` checks, then *Pemulihan selesai* with a summary. The owner checks Beranda and the latest documents, then closes the recovery.

**Latihan pemulihan** (rehearsal, [07 §6](07-DEPLOYMENT.md#6-backups-and-restore)) runs steps 1 to 10 in the isolated copy only: it does not turn on maintenance, makes no safety backup, never cuts over, records the result and removes the copy. It needs the same upload, key and confirmation of the password, but not the word `PULIHKAN`.

**While a recovery runs** the application answers 503 `MAINTENANCE` to everything except sign-in, `/up` and the owner, who keeps S-76 and sees the steps; the scheduler of the ops container does not start another job (T-BAK-05). The database is briefly unreachable at the switch: the page keeps its last state and asks again until it answers. **One operation at a time** (§10): a second backup, recovery or migration is refused with *Proses lain sedang berjalan* (T-BAK-06).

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
  - and, when the operator holds it from the ops container's terminal, deployments (`ops:lock`).

  The path is chosen with Kasir Latansa and kept private; the app reads it from `OPS_LOCK_FILE` and never writes a host path into code (tests use a temporary file).
- **How a job takes it** (`App\Ops\OperationsLock`, refused without waiting): the exclusive `flock` first, then the PostgreSQL advisory lock, then a `running` row in `ops_requests`, which a partial unique index keeps to one. Because the advisory lock is held, a `running` row found at the start belongs to a process that died and is closed as `failed`. The same rows are closed without starting a job by `ops:lock --clear-stale` and by `ops:work`, at its start and once a minute while such a row exists: each takes the `flock` and the advisory lock, refused without waiting, closes the `running` rows and gives both back, so the row of a job that really runs, in this app or the sibling, is never touched (LJ-024). A process holds at most one lock, so a nested request is refused like any other. While `ops_requests` does not exist yet (the migration that creates it), the first two carry the exclusion.
- **`ops:lock`** (ops container only) lets the operator check it before merging a release pull request (`--status`) and, when wanted, hold it around a deployment from the ops container's terminal in Coolify: it takes the same three layers as kind `deploy`, prints `LOCK_ACQUIRED`, holds them until `--ttl` seconds pass (default 30 minutes), SIGTERM or `ops:lock --release`, and prints `LOCK_BUSY` with exit code 75 when another job holds the lock. `--status` prints `FREE`; `HELD …` while a process holds the advisory lock (read from `pg_locks`, without taking it); or `STALE …` when a `running` row is left that no process holds, which `ops:lock --clear-stale` closes (it prints `CLEARED {n}`, or `LOCK_BUSY` with exit code 75 while any job holds the lock). `--release` ends only a `deploy` lock, never a backup, migration or recovery. A crashed holder frees everything with its process.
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

It also moves `product_code_seq` forward, and raises every other sequence of the schema (the row ids) to the live value, so an id the live system handed out is never handed out again (LJ-017): a link, a log line or a draft kept in a browser for a record lost with the older package can never land on a different record. If the marks disagree in a way it cannot resolve, finalizing stays locked and the owner is asked. A number range is never guessed (T-BAK-04). The step fails closed: while it cannot be completed the live database is not switched. So a package older than the numbers already issued can never cause a document number or a product code to be issued twice (T-BAK-05).

## 11. Delivery pipeline and data safety

**Path:** Claude Code → GitHub → GitHub Actions → GHCR → Coolify → VPS.

**Build:**
1. Images are built and verified only in GitHub Actions (`release.yml`, image smoke including T-DP-04) and pushed by digest.
2. Coolify pulls that digest; it never builds the application on the VPS.

**Deploy** (COMMON-STANDARD §12.4): merging the release pull request is the deployment. Coolify's GitHub App source watches `deploy/**` on `main` and deploys `latansajogja`, then `latansajogja-ops`, one at a time (Concurrent builds = 1). GitHub holds no Coolify token and no deployment secret; no workflow calls Coolify. Coolify's automatic deployment of that path is turned on by the owner at go-live; until then the owner starts each deployment of a merged release in Coolify. No other path exists: no digest edits in Coolify, no manual image change.

Because the merge deploys, every check runs before it, on the release pull request's required `gate` status ([07 §2](07-DEPLOYMENT.md#2-release-pipeline)):
1. `release.yml` posts it only after the released commit's `ci` gate, the image smoke with T-DP-04, the push by digest and a release commit that changes only the two `FROM` lines;
2. a release that adds migrations keeps it **pending** until the owner's label `migration-approved-<sha12>` names that release (so a later release needs its own); `release-approval.yml` re-checks the pins, the image's revision, the `ci` gate and the migration count whenever a label changes, without any secret;
3. before merging, the operator confirms that no operation holds the operations lock (`ops:lock --status` prints `FREE`, §10), because the deployment replaces the ops container and would stop a running backup, migration, drill or recovery;
4. `/version` and the read-only smoke are left to `smoke.yml`, which runs on the merged commit and waits until `/version` returns the SHA.

An approved migration runs before the merge with `app:migrate` in the ops container (§4); an image deployed before its migration answers 503 `SCHEMA_BEHIND` and never becomes healthy, so the old container keeps serving.


Docs-only changes, `docs/**` including `STATUS.md`, build no image and deploy nothing.

**One GitHub account limit:** the owner and the agents use the same GitHub account, so GitHub cannot technically tell the owner's approval from an agent's. Until Q-24 is answered:
- agents never add a `migration-approved-*` label and never merge the release pull request unless the owner says so for that release in the session;
- agents never edit rulesets, the Coolify source or the release workflows outside a pull request that names the change;
- the owner's label and merge in the GitHub UI, or the owner's instruction in a session, are the authorization.

**Before deploying:**
- `gate` is green;
- the image digest matches;
- the schema is compatible (no unapproved migration);
- the resource headroom check passes (COMMON-STANDARD §12.8);
- the volumes have the expected identity;
- a backup newer than 26 hours exists;
- the operations lock is free (`ops:lock --status`).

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

The classification reads every changed path as itself: paths are read NUL-separated and unquoted, and a renamed file counts with its old and its new path, so moving a migration out of `database/` or naming a file with quotes or spaces never makes a release routine. A migration file name is only lower-case letters, digits and `_`; any other name stops the classification. `release.yml` reads the four keys `classify.sh` prints as data, never through `eval`, and stops on any other key or an invalid value. The Coolify token reaches `curl` through a header file readable only by the job's user (`-H @file`, removed when the script ends), never as a command-line argument, which every process on the runner could read.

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
3. **Isolated restore.** Works without the application, with the tools `age`, `tar`, `sha256sum`, `jq` and `pg_restore` 18 (all free). The key file the app gave (`latansajogja-kunci-pemulihan-{tanggal}.txt`, comments included) is a valid `age` identity file.
   1. Decrypt: `age --decrypt -i kunci.txt -o cadangan.tar latansajogja-{tanggal}-{jam}-{jenis}.backup.age`. An error here means the wrong key, a cut file or a file that is not a package of this app; try the previous package.
   2. Look before unpacking: `tar -tf cadangan.tar | head`. It must show `manifest.json`, `db.dump` and `files/…`; an entry with an absolute path, `..` or a link is not from this app: stop. Then `mkdir pulih && tar -xf cadangan.tar -C pulih`.
   3. Check every hash: `cd pulih && jq -r '(.db, .files[]) | "\(.sha256)  \(.path)"' manifest.json | sha256sum -c -`. Every line must say `OK`. Read the facts of the package: `jq '{application, format, release, image_digest, last_migration, created_at, numbering, row_counts}' manifest.json`; the application must be `latansajogja`.
   4. Look at the dump before restoring it: `pg_restore --list db.dump | grep -v '^;'`. Every entry must name the schema `public`, or `-` for the `pg_trgm` extension and the `public` schema, and be of a kind listed in §8 step 5; a RULE, POLICY, EVENT TRIGGER, PUBLICATION, SUBSCRIPTION, SERVER, USER MAPPING, BLOB, PROCEDURE, TYPE, another schema or another extension is not from this app: stop. The seal (`mac`) needs the application to check; the app checks it when the package is read on S-76.
   5. As the database superuser create an empty database (`createdb latansajogja_restore`), restore as the owner (`pg_restore --no-owner --role=latansajogja_owner -d latansajogja_restore db.dump`) and run `database/sql/roles.sql` connected to it, which gives every object to the owner and applies the grants of [§2](#2-database-identities). The roles must exist first (step 2).
   6. Copy `pulih/files/.` into the files volume without deleting or overwriting anything (`cp -an`); `files/numbering/last-issued` is the numbering guard (§10.1) and is only ever raised.
4. **Validate.** In the ops container run `DB_DATABASE=latansajogja_restore php artisan app:integrity --files=<folder of the files>` (read-only). Every line must pass; a problem is a reason to use the previous package, not to continue.
5. **Configuration.** Re-enter the variables of [02 §15](02-ARCHITECTURE.md#15-configuration) from the owner's offline copy.
6. **Numbering.** Run `app:numbering-reconcile` with the floor from paper or sent documents (§10.1).
7. **Cutover and acceptance:**
   - rename the restored database to `latansajogja` (`ALTER DATABASE latansajogja_restore RENAME TO latansajogja`, as the superuser, with no one connected);
   - deploy;
   - `/up` and `/version`;
   - the owner signs in, checks Beranda, the latest documents and stock;
   - only then point DNS.
8. **Rollback.** Keep the restored database and package untouched until the owner accepts. If acceptance fails, fix and repeat from step 3.

**Repairing an interrupted recovery** (S-76 says *Perlu tindakan operator*; the application stays in maintenance until this is done). The recovery switched or tried to switch the names `latansajogja` and `latansajogja_pre_restore_{id}` and could not tell, or could not undo, what happened:
1. In the ops container list the databases and their comments as the superuser: `select datname, shobj_description(oid, 'pg_database') from pg_database where datname like 'latansajogja%';`. The restored database carries the marker `latansajogja-restore:{id}` in its comment; the previous one does not.
2. Decide which data is to be live. To keep the restored data, the restored database must be named `latansajogja` and the previous one `latansajogja_pre_restore_{id}`; to go back, the other way round. Fix the names with `ALTER DATABASE … RENAME TO …` (no one connected, `allow_connections` true on the live one) and check with `DB_DATABASE=latansajogja php artisan app:integrity --files`.
3. Close the recovery: `php artisan recovery:close {id} --acknowledge`. It only lifts the maintenance and the suspension of `app:prune`; it deletes nothing. The previous database and every package stay until the owner decides.
Never restore over the live database, never drop `latansajogja_pre_restore_{id}` before the owner accepted the result, and never run a recovery as a reaction to a failed deployment.

## 13. Changes to COMMON-STANDARD (proposed to Kasir Latansa)

These are recorded here instead of being applied silently:
- **§12.3 Start-up:**
  - no `migrate` at start;
  - a separate ops container;
  - role separation.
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
- **§12.4 Deployment:** follows the standard (Coolify's GitHub App source, no Coolify token in GitHub; the earlier `deploy.yml` with a deploy-scoped token was withdrawn on 2026-12-13). Additions, not deviations: the release classification and the migration approval label of §11 hold the release pull request's `gate` status pending before the merge, and the operator confirms the operations lock is free (`ops:lock --status`).
- **§12.5 Backups:** app-made encrypted packages (above); `rclone` serves only the optional off-site copy of finished packages, not a `files/current` sync, so there is no `app:backup-files`.
- **§12.10 Backup key:** an X25519 `age` recipient whose private key the owner's browser generates and the server never sees (docs/10 §8.1), replacing the libsodium key derived from a recovery code.
- **§12.2 Image:** the `age` binary is built from its tagged source in a digest-pinned Go image and verified by the SHA-256 of the (reproducible) binary, because no release asset can be fetched during a build; the `rclone` and PostgreSQL 18 client binaries come from digest-pinned images.

[cs12]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#12-delivery-and-operations
