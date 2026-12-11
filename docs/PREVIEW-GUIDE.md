# Preview guide (Codespace)

Owns: how the preview Codespace works at runtime, what its scripts do, how to sign in and what to do when it misbehaves. The preview policy (synthetic data only, no secrets, never production) is in [07-DEPLOYMENT §12](07-DEPLOYMENT.md#12-preview-environment) and [COMMON-STANDARD §12.6](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#126-preview-environment); data protection is [10-DATA-PROTECTION](10-DATA-PROTECTION.md). Scenario: T-PRV-01 in [06-TEST-SECURITY §3.8](06-TEST-SECURITY.md).

## 1. Use

1. GitHub → **Code** → **Codespaces** → **Create codespace** on the branch named in the checkpoint. The first creation takes several minutes: PHP extensions, `composer install`, `npm ci`, the build, the migration and the synthetic data.
2. When the terminal prints the box *Pratinjau Latansa Jogja siap*, open the **Ports** tab and the address of port 8000 (the box prints it too).
3. Sign in with the details in the box:
   - Admin: `admin1@example.test` and the printed password.
   - Owner: `owner1@example.test`, the same password, then the 2FA challenge. Get the code with `php artisan demo:totp` (the current six digits and how many seconds they last; the base32 secret is printed too, to add the owner to an authenticator app). A code can be used once: wait for the next 30-second step after a failed or repeated sign-in.
4. The password is generated once per Codespace and kept in `.env` (gitignored), so it is the same after every restart. The box is printed again at every start; run `bash .devcontainer/start.sh` to see it again.

## 2. What the scripts do

| Script | When | What |
| --- | --- | --- |
| `.devcontainer/setup.sh` | Once, on creation or rebuild | Installs the missing PHP extensions (`php -m` first; the unused Yarn APT source of the base image is removed because its key has expired, signature checks stay on; `PHP_INI_DIR` and `PATH` are passed through `sudo env`), `composer install`, `npm ci`, prepares `.env`, generates the route helpers and builds the front end. |
| `.devcontainer/start.sh` | At every start | Refreshes `.env` (below), deletes `public/hot`, builds the front end only when `public/build/manifest.json` is missing, waits for the database, runs `php artisan migrate --force` (additive only), seeds `DemoSeeder` when the database has no users or when the demo password or application key changed, runs `ShowcaseSeeder` (rich synthetic data; about a minute the first time, a no-op afterwards, a failure only warns; `PREVIEW_SHOWCASE=0` skips it), restarts the server and waits until `/up` answers (60 s; the log tail is printed otherwise). |
| `.devcontainer/preview-env.sh` | Sourced by both | `.env` helpers. Idempotent. |
| `.devcontainer/preview-smoke.sh` | CI only (and by hand) | The checks of T-PRV-01. |

Nothing here is destructive: no `migrate:fresh`, `db:wipe` or reset. The seeder and the guards refuse a database that is not disposable ([10 §3](10-DATA-PROTECTION.md#3-prohibited-operations-and-guards)).

### `.env` of the preview

`php artisan serve` does not hand the container's environment to the server it starts, so `.env` is what the application reads. `start.sh` forces these values at every start:

| Key | Value |
| --- | --- |
| `APP_ENV`, `DB_DISPOSABLE`, `APP_DEBUG`, `LOG_CHANNEL` | `local`, `true`, `true`, `single` (a synthetic, disposable database) |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Copied from the container (the `db` service of `compose.yaml`) |
| `APP_URL` | `https://<CODESPACE_NAME>-8000.<GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN>`, or `http://localhost:8000` outside a Codespace |
| `ASSET_URL` | Removed, so no asset URL can point at another address |
| `SESSION_SECURE_COOKIE` | `true` for an `https` address, `false` for plain `http` |
| `TRUSTED_PROXIES` | `*` for an `https` Codespace address, empty otherwise |
| `DEMO_PASSWORD` | Generated once, then kept |

**Trusted-proxy boundary.** `TRUSTED_PROXIES=*` exists only in this preview `.env`. Port 8000 of the Codespace is reachable only through the GitHub port forwarder, which terminates HTTPS and sets `X-Forwarded-*`; every request therefore comes from that proxy, and trusting it is what makes redirects and asset URLs use `https` and the public host. Never copy it elsewhere: `.env.example` and `bootstrap/app.php` keep the production default (empty, no proxy trusted).

### The server

`php artisan serve --host=0.0.0.0 --port=8000 --no-reload` with `PHP_CLI_SERVER_WORKERS=4`, started detached (`setsid nohup`), logging to `storage/logs/serve.log`, pid in `storage/logs/serve.pid`. Binding `0.0.0.0` is what the forwarder needs (`127.0.0.1` gives a 502). A restart stops the previous server first, so running `start.sh` again is always safe.

## 3. Troubleshooting

| Symptom | Do |
| --- | --- |
| Port tab shows 502 or an empty page | `bash .devcontainer/start.sh`; read `storage/logs/serve.log` |
| Assets or redirects point at `localhost` | Run `start.sh` again (it rewrites `APP_URL`); the smoke test (T-PRV-01) guards this |
| *Database tidak menjawab* | `docker ps` must show the `db` service healthy; rebuild the container if not |
| A page reloaded by itself or shows *Sesi berakhir* | See §4 |
| Wrong password or 2FA code after a rebuild | `start.sh` reseeds the two demo accounts when the password or key changed; use the password it prints and `php artisan demo:totp` |
| After `git pull` the screen looks old or reloads once | `npm run build`, then reload the tab once (§4) |

## 4. Unexpected page reload (REV-10): what it can be

Findings from reading the code; the app itself never calls a full reload (`location.reload`) outside explicit downloads.

1. **Inertia asset-version mismatch (plausible).** The version is the hash of `public/build/manifest.json`. After any front-end rebuild, the next Inertia visit of an already open tab gets a 409 and the browser does a full reload by design. In the preview this happens when `npm run build` runs while a tab is open (after `git pull`, or a manual rebuild). `start.sh` builds only when the manifest is missing and `setup.sh` builds before the server runs, so a normal creation or restart does not trigger it. Tell the owner: reload the tab once after any rebuild.
2. **Wrong public address (was plausible, fixed here).** With `localhost` in `APP_URL`, no trusted proxy and an `http` redirect behind the `https` forwarder, Inertia visits and redirects left the page's origin and ended in a full navigation or a blocked request. `start.sh` and T-PRV-01 now guarantee the public `https` address.
3. **Single server worker (plausible).** The built-in server handled one request at a time; a slow request (document PDF, search while typing, scan lookup) stalled the rest until the forwarder timed out. Four workers are used now. A heavy request can still take seconds on 2 vCPUs.
4. **419 (CSRF or session expiry; plausible but not a reload).** The session lasts 120 minutes and database sessions survive restarts, but changing `APP_KEY` (recreating `.env`) makes every old cookie unreadable. An Inertia form post then returns to the form with a toast (`ErrorPages`), a plain navigation shows the 419 page. A Secure cookie on a plain-`http` address is not stored either, which the `SESSION_SECURE_COOKIE` rule above prevents.
5. **Forwarder authentication on a private port (plausible, outside the app).** A private port needs the owner's GitHub session; when it expires, an XHR is redirected to GitHub's sign-in, the browser blocks it and Inertia shows an error or reloads. Open the port address in the same browser where GitHub is signed in, or reload the tab to sign in again. For a staff phone, make the port Public only for that session ([07 §12](07-DEPLOYMENT.md#12-preview-environment)).

Not verified from this repository (needs a real Codespace): items 3 and 5 as the cause of any particular report.

## 5. CI check (T-PRV-01)

`.github/workflows/preview-smoke.yml` (pull requests touching `.devcontainer/**`, the workflow, `bootstrap/app.php`, `DemoTotp`, `DemoSeeder` or the showcase seeders; also by hand) builds the devcontainer with the pinned `@devcontainers/cli`, runs `setup.sh` and `start.sh` with a fake Codespace address, restarts once, then runs `preview-smoke.sh`: `/login` is 200 and names no `localhost`, `127.0.0.1` or `[::1]`; assets are `https://ci-preview-8000.app.github.dev/build/...` and one answers 200; an unauthenticated `/` redirects to the public host; the admin signs in and reaches the dashboard; the owner passes the 2FA challenge with the `demo:totp` code. It is not part of the required `gate` check.
