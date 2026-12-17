# Antigravity frontend handoff — start here

This document owns the **handoff of Latansa Jogja from the backend session to the frontend overhaul**: where to start, how to run and test the real app, the entry points, the boundaries that protect data, the open defects and the acceptance checklist. Requirements stay in their owners: [AGENTS.md](../AGENTS.md), [COMMON-STANDARD](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md), `docs/01`–`10`, [`contracts/`](../contracts/). The owner's verdict and register are in [OWNER-VISUAL-REJECTION](OWNER-VISUAL-REJECTION.md).

## Ringkasan (Bahasa Indonesia)

- **Status:** visual **DITOLAK** pemilik (2026-12-11) dan production **NO-GO**. Backend, kontrak dan CI tetap dipakai. Pull request rilis #22 tetap terbuka dan tidak di-merge.
- **Tugas Antigravity:** merombak frontend Latansa Jogja (mode terang saja) dengan kebebasan penuh untuk berinovasi, termasuk alur dan backend bila perlu. Integritas data, otorisasi, cakupan perusahaan, perhitungan uang/stok dan penomoran dokumen tidak boleh dikorbankan; setiap perubahan disertai tes regresi.
- **Mulai dari:** dokumen ini, lalu [BACKEND-CAPABILITY-MATRIX](BACKEND-CAPABILITY-MATRIX.md) (semua halaman/aksi per peran), [DASHBOARD-DATA-CONTRACTS](DASHBOARD-DATA-CONTRACTS.md) (data Beranda), [ARCHITECTURE-DATA-MAP](ARCHITECTURE-DATA-MAP.md) (alur dan tabel) dan [PREVIEW-GUIDE](PREVIEW-GUIDE.md) (menjalankan aplikasi asli di Codespaces).
- **Penulis tunggal:** hanya satu agen yang menulis ke repositori ini pada satu waktu. Serah terima dicatat di issue #18.
- **Pemilik menilai aplikasi asli yang interaktif** di setiap milestone; tes hijau atau screenshot bukan pengganti persetujuan.

## 1. Repository and base

- Repository: `yusufarst/latansajogja`, public. Branch per piece of work, squash-merged after the required `gate` check; never push to `main`.
- Base: `main` at or after the commit that adds this file. The exact SHA, the merged pull requests and their CI runs are in [STATUS §1](STATUS.md#1-status-eksekusi) and in the final checkpoint comment of issue #18.
- Release pull request #22 is open and **must not be merged**. No production database, server, DNS, Coolify or deployment access is granted ([10-DATA-PROTECTION](10-DATA-PROTECTION.md), [07 §5](07-DEPLOYMENT.md#5-release-procedure)).
- Kasir Latansa is a separate repository with its own handoff. Shared rules come only from COMMON-STANDARD, which Kasir publishes; this repository links it and never edits it.

## 2. Stack

COMMON-STANDARD §2 plus [02 §2](02-ARCHITECTURE.md#2-stack): Laravel 13 on PHP 8.4, PostgreSQL 18, Inertia 3 with React 19 and TypeScript, Tailwind 4, shadcn/ui (`resources/js/components/ui`), Lucide icons, Wayfinder (typed routes), Fortify (sign-in, 2FA, password confirmation), Pest, Vitest and Playwright. Inter Variable is self-hosted (`@fontsource-variable/inter`, `resources/css/app.css`). Record any new dependency in [02 §2](02-ARCHITECTURE.md#2-stack) first.

## 3. Run the real app

**Cloud preview (recommended for the owner and for review):** follow [PREVIEW-GUIDE](PREVIEW-GUIDE.md). In GitHub, choose **Code → Codespaces → Create codespace on main**. On creation the Codespace installs dependencies, migrates and seeds the synthetic data. The `DemoSeeder` accounts are `owner1@example.test` (2FA) and `admin1@example.test`, and `ShowcaseSeeder` adds companies, clients, products with photos and about fifty projects over twelve months. The terminal then prints the URL and the accounts. `php artisan demo:totp` prints the demo owner's current 2FA code. Keep the port private, and stop the Codespace after use: it stops by itself after 30 idle minutes, within the free allowance. A Codespace link is private to its creator and expires; never publish one as if anyone could open it.

**Cloud session or CI (developers):** the commands of [AGENTS.md](../AGENTS.md#how-to-work), in this order:

```bash
composer install && npm ci
cp .env.example .env   # then APP_ENV=local, DB_DISPOSABLE=true, a disposable PostgreSQL database
php artisan key:generate
php artisan migrate
DEMO_PASSWORD=<choose one> php artisan db:seed --class=DemoSeeder
DEMO_PASSWORD=<same> php artisan db:seed --class=ShowcaseSeeder   # optional rich data, about 40 s
npm run contracts && php artisan wayfinder:generate --with-form
npm run build && php artisan serve
```

Never run seeders, `migrate:fresh` or any destructive command against a database that is not disposable. The guards refuse them, and you must never weaken those guards ([10 §3](10-DATA-PROTECTION.md)).

**Checks before every push** (CI runs the same; `gate` must be green before a merge):

```bash
vendor/bin/pint --test && npm run format:check && npm run lint && npm run types:check
npm run contracts:check && npm run test:js
php artisan test            # Pest; tests/Concurrency must not run in parallel
npm run test:e2e            # Playwright phone + desktop against a DemoSeeder server
gitleaks git --redact .
```

## 4. Frontend entry points

| What | Where |
| --- | --- |
| App bootstrap, Inertia setup, page resolution | `resources/js/app.tsx` |
| Pages (one per Inertia component; the matrix lists each page's component) | `resources/js/pages/**` |
| Layouts: app shell, auth, settings | `resources/js/layouts/*` |
| Navigation (sidebar, account menu, quick actions, phone bottom bar) | `resources/js/lib/navigation.ts` |
| Action labels, confirmations and messages, generated from the contracts | `resources/js/lib/actions.ts` and `lang/id/actions.php` (`npm run contracts`; never edit by hand) |
| Typed routes and controller actions (generated, not in git) | `resources/js/routes/**`, `resources/js/actions/**` (`php artisan wayfinder:generate --with-form`) |
| Shared types (auth, scoped companies) | `resources/js/types/*` |
| Design tokens and brand (COMMON-STANDARD 1.4.1 §6–§7; superseded visually by owner decision 1, see §7) | `resources/css/tokens.css`, `resources/css/brand.css`, `resources/css/app.css` |
| Shared props from the server (user, capabilities, companies, flash) | `app/Http/Middleware/HandleInertiaRequests.php` |
| Indonesian copy for server messages | `lang/id/*.php` |

## 5. How to build a screen from the registry

1. Find the page in `contracts/capability-matrix.json` → `pages[]`. It gives the route, Inertia component, permission, admin access, menu entry and status.
2. Find its actions in `actions[]` (filter by `screen`). Each action gives the method and URI, Wayfinder route name, controller, FormRequest, the props or response kind, confirmation and password confirmation, validation, success, failure and recovery, idempotency (`client_uuid`, `version`), the tables touched and the tests that prove it.
   The fields of each form (type, required, limits such as `max` and the allowed values of `in`, the conditions, the custom messages) are in `contracts/forms.json` → `forms[]`, one entry per POST, PUT, PATCH and DELETE route, generated from the validation by T-CAP-02; build client-side hints from it, never stricter or looser rules of your own.
3. Read the props in `contracts/props/<component>.json` (per role; the props every page shares are in `contracts/props/_shared.json`), generated from real responses by T-CAP-03, and their meaning in the controller method (`endpoints[].controller`). For Beranda, [DASHBOARD-DATA-CONTRACTS](DASHBOARD-DATA-CONTRACTS.md) and `contracts/dashboard.schema.json` also give the meaning and invariants of every prop.
4. Use the generated labels (`actions['A-…'].label`) and Wayfinder helpers. Never hard-code a URL or a label that a contract owns. To change a label or a flow, change the contract in the same pull request and regenerate.
5. Keep the five list states (loading, empty, filtered-empty, error, data; COMMON-STANDARD §5.4) and the shared error handling of [05 §6](05-FLOWS.md) (403, 404, 409, 419, 429, 500, 503 `BUSY`).
6. Run T-CAP-01. A dropped frontend reference shows up in `summary.implemented_actions_without_frontend_reference`.

## 6. Safe modification boundaries

**Free to change:** layout, navigation model (owner decision 3: compact icon rail that expands; mobile drawer), visual design, palette, motion, components, page composition, copy (through the contracts), and flows, including backend changes, when the result keeps every capability below and is proven by tests.

**Must hold** (AGENTS.md *Product rules*, [01](01-PRODUCT.md), [09](09-DOCUMENTS.md), [10](10-DATA-PROTECTION.md)):

- Input once, generate many; finals never change silently; facts, not fake events; the issuing company is the identity on documents.
- Money in integer rupiah; the financial figures of [01 §6](01-PRODUCT.md#6-financial-figures) never mixed; stock at moving average (BR-102); no rounding in the browser that the server does not do.
- A scan never commits; commit actions need explicit activation ([04 §9.3](04-UI-UX.md#93-commit-actions)).
- The server enforces permission and company scope (404 out of scope); the UI only hides. Owner-only screens stay owner-only.
- `client_uuid` on every create or commit, generated when the form opens and reused on retry; `version` on edits (409 when stale): keep both when rebuilding forms.
- Dates shown `DD-MM-YYYY` or long (`08 September 2026`), business day in Asia/Jakarta (WIB); the wire format to the server stays `Y-m-d` (`date_format:Y-m-d`). Timestamps travel as ISO 8601.
- Never weaken a test to pass. Never remove a scenario ID without removing its requirement in docs/06 in the same pull request. Never touch `App\Support\DataProtection`, `database/sql/roles.sql`, the T-DP/T-BAK tests or migrations already merged (new migrations are additive).
- Synthetic data only. No real logos, people, companies or documents in the repository, screenshots or CI artifacts.

## 7. Notes for the redesign

- **Light mode only**, and a new premium palette of Antigravity's choice (owner decisions 1–2). `tokens.css` and `brand.css` hold the current (rejected) values of COMMON-STANDARD 1.4.1. A palette that departs from the standard is a proposed change to the standard (AGENTS.md *Sources of truth*), which Kasir publishes; coordinate it through issue #17 (Kasir) and #18 (Jogja).
- **Branding:** the original Latansa logo files (8 PNG/JPG files) are with the owner in a private package (`private/brand`). They are **not** in this repository and must never be committed, uploaded to CI artifacts, GHCR or public history until the owner authorizes publication. Ask the owner for private provisioning. Per-company letterhead logos, stamps and signatures are **data**: uploaded in *Perusahaan › File* (A-CO-11), stored on the file volume, never in git.
- **Navigation findings** ([matrix §4](BACKEND-CAPABILITY-MATRIX.md#4-audit-findings-owner-reset-2026-12-11)): Pengguna, Perusahaan and Backup & Pemulihan exist only in the account menu, which is why the owner could not find Pengguna. Pengguna and Perusahaan open behind a password confirmation (15 minutes), so design that step as part of the journey.
- **Menu per role** (JOGJA-DEF-008): the groups, their order, the capability of each entry and the phone bottom bar are those of [05 §1](05-FLOWS.md#1-sitemap-and-navigation-by-role), at most seven groups per role (COMMON-STANDARD §5.3). T-UI-02 in `tests/js/navigation.test.ts` pins them per role from `resources/js/lib/navigation.ts`; a new navigation model changes 05 §1 and that test in the same pull request.
- **Dates:** 20 native `<input type="date">` fields show the browser's locale format (`dd/mm/yyyy` in the owner's preview). Replace them with a picker that displays `DD-MM-YYYY` and sends `Y-m-d`. Beranda's presets and custom range are in [DASHBOARD-DATA-CONTRACTS §2](DASHBOARD-DATA-CONTRACTS.md) (`?periode=kustom&dari=YYYY-MM-DD&sampai=YYYY-MM-DD`).
- **Global search / Ctrl+K:** `GET /search` (A-SRCH-01) answers company-scoped JSON groups; scanner input must never trigger it by accident (COMMON-STANDARD §8).
- **Dashboard:** every figure, series, aging bucket and comparison is in the contract; render a definition with each KPI, never a value that the backend does not send (no fake charts). Margins are absent on purpose, because there is no cost data yet.
- **Unexpected reload (REV-10):** the app never calls `location.reload` outside explicit downloads. The known causes and fixes are in [PREVIEW-GUIDE §4](PREVIEW-GUIDE.md):
  - an Inertia 409 full reload after any rebuild changes the asset version;
  - origin redirects, fixed;
  - a single-worker server, fixed;
  - a 419 after `APP_KEY` changed;
  - the forwarder's own sign-in.

  The intended partial reloads are `router.reload({ only: [...] })` on Backup & Pemulihan (polling while a job runs) and after a bulk finalize. Keep `preserveState` and `preserveScroll` on filters and lists, and never remount a form that holds unsaved input.
- **Photos:** products have generated synthetic photos in the showcase data (`database/seeders/showcase/SOURCES.md`); URLs come from props (`photo_url`, `photo_full_url`), content-hashed and immutable.

## 8. Open defects and limits

| ID | What | Owner | State |
| --- | --- | --- | --- |
| REV-01…06, 11 | Visual and UX redesign (layout, palette, branding, motion, search placement) | Antigravity | Open, by design ([OWNER-VISUAL-REJECTION](OWNER-VISUAL-REJECTION.md)) |
| REV-10 | Reload in the owner's preview: the causes in the repository are fixed or explained; a cause outside the app (forwarder sign-in) cannot be fixed here | Antigravity verifies in the real preview | Partly verified (CI preview smoke) |
| Later slices | S16 labels, S17 supplier payments and other costs, S18 reports, imports and activity log: 16 actions and 4 pages listed in `tests/contract-pending.json` | Product backlog (*should*, after R1) | Not built; absent from the UI, never placeholders |
| `posted_at` in showcase data | Stock records show the seed date instead of the story date (a database trigger requires `now()`) | — | Accepted limitation of synthetic data |
| Real devices | Scanner, thermal printer and phones (HW checklist, [06 §4](06-TEST-SECURITY.md#4-hardware-checklist-real-devices-before-go-live)) | Owner, before go-live | Not verified |
| LJ-023 | The *Proyek baru* menu item or button (opens S-21) cannot be clicked on the dashboard after the production restore; reported by the owner on 2026-12-17, not investigated. Owner's instruction: backlog for Antigravity, no frontend fix now | Antigravity | Open |

## 9. One writer at a time

1. The backend session stops after posting **BACKEND COMPLETE — READY FOR ANTIGRAVITY FRONTEND OVERHAUL** on issue #18 with the final SHA.
2. Antigravity confirms on issue #18 that it takes the writer role, reads CI on `main` first and works on its own branches.
3. Any later backend session must wait until Antigravity hands the writer role back on issue #18.

## 10. Acceptance checklist (from the owner's brief)

- [ ] M0 concept: layout, palette, Inter type scale, navigation model and sample motion, reviewed by the owner.
- [ ] M1 running shell: login, role dashboards with real data, charts and date filters, Ctrl+K, rail and drawer, responsive.
- [ ] M2 complete workflows: every page and action of the matrix for every role, with rich, empty and error states.
- [ ] M3 final: phone 320/360/390, tablet 768/820/1024, desktop 1280/1440/1920, zoom, keyboard, reduced motion, no unexpected reload, all regression tests green, owner's explicit acceptance of the design.
- [ ] Each milestone reports: SHA, private preview URL, demo role instructions, what to try, findings and fixes, remaining limits.
- [ ] T-CAP-01, T-SEC-01, T-SEC-02 and the whole `gate` green; no test weakened; no new production change before acceptance.
