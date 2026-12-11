# Owner visual rejection (11 December 2026)

This document owns the record of the owner's visual rejection of R1 and the decisions and requirements that follow from it. Status lives in [STATUS](STATUS.md); the frontend handoff in [ANTIGRAVITY-FRONTEND-HANDOFF](ANTIGRAVITY-FRONTEND-HANDOFF.md). It is a sanitized summary: the owner's screenshots and private material are not published.

## 1. Verdict

- **Visual: REJECTED** for both Latansa apps (Kasir Latansa and Latansa Jogja). Earlier automated visual passes and the earlier preview approval are no longer owner acceptance.
- **Production: NO-GO.** No release, migration or deployment of Latansa Jogja until the owner accepts the overhauled frontend on the real app and separately authorizes the release (Kasir Latansa first). Release pull request #22 stays open and unmerged.
- **Backend:** kept. The existing backend, data model, contracts and CI are not discarded; this repository finishes backend fixes, data contracts and the handoff, then the frontend is overhauled (light mode) by the frontend agent (Antigravity).

## 2. The owner's seven decisions

1. The frontend agent chooses a premium palette per app; the old palettes are history, not mandatory, and reference colours are never copied.
2. **Light mode only.** No dark mode and no theme switcher.
3. A compact **icon rail** that expands to icon + text; icon-only only where the icon is genuinely familiar, always with an accessible name, tooltip, focus and a clear active state; on phones, discoverable labels or a drawer. Menus grouped by real task, never confusing to a novice.
4. The frontend agent may innovate across frontend, backend and business flows, while preserving data integrity, authorization, the approved essential capabilities and exact calculations, with changes and regression evidence documented. No destructive production change and no permission bypass.
5. **Comprehensive, realistic synthetic demo data** with product images, charts, realistic scenarios, every role, and empty, error and edge states. Demo data never enters production; images are safe, original and documented; no real people or companies.
6. The owner reviews the **real interactive app** at every major milestone (concept, shell and dashboard, complete workflows, final role and device acceptance). No test pass, screenshot or prototype substitutes for that review. No deployment before final owner acceptance.
7. After visual approval, deployment is automated as far as authorized tools allow, with a final explicit owner approval of each release and migration; Kasir first, one release at a time, no paid extra service.

## 3. Requirements register (REV-01 … REV-14)

**Source:** every item was reported by the owner in the review of 2026-12-11 (12 screenshots of the preview, kept private with the owner). The column *Verified here* says what this backend session checked itself; a visual verdict is the owner's and is not re-assessed.

**Severity:** *Blocking* items stop the owner's acceptance. *High* items are functional defects. *Medium* items are missing backend data.

| ID | Requirement | Severity | Verified here | Disposition and responsible | Evidence | Remaining work |
| --- | --- | --- | --- | --- | --- | --- |
| REV-01 | UX first: a novice completes tasks without technical knowledge, with a clear next action, plain Indonesian, helpful guidance and errors, few steps | Blocking | — (owner verdict) | Frontend redesign: Antigravity. Next-step rules and action contracts exist | [contracts/actions.json](../contracts/actions.json), `app/Domain/Projects/NextStep.php` | Whole redesign, M0–M3 |
| REV-02 | Modern premium enterprise look, one cohesive design system | Blocking | — | Antigravity | — | Whole redesign |
| REV-03 | Symmetric, proportionate layout; consistent widths, gutters and rhythm; no wasted space; one screen, one purpose | Blocking | — | Antigravity | — | Whole redesign |
| REV-04 | Labels, filters, toolbars, tables, cards and forms aligned; wrapping intentional, never clipped | Blocking | — | Antigravity | — | Whole redesign |
| REV-05 | Real Latansa branding from the original logo, supplied privately; no invented or reference logo | Blocking | Yes: the repository holds no logo; the 8 original files are in the owner's private package | Antigravity, with the owner's private provisioning. Never committed until the owner authorizes publication ([handoff §7](ANTIGRAVITY-FRONTEND-HANDOFF.md#7-notes-for-the-redesign)) | `git ls-files` holds no logo | Provision privately; place it in the shell |
| REV-06 | Smooth, purposeful motion; reduced motion respected; no jarring whole-page movement | Blocking | — | Antigravity | — | Whole redesign |
| REV-07 | An informative owner dashboard: next actions, actionable alerts, context, trends, meaningful comparisons | Medium (backend) | Yes: the old dashboard had no trends, comparisons or aging | Backend data delivered (S21): series, comparison windows, aging, procurement, inventory, per-company figures | [#25](https://github.com/yusufarst/latansajogja/pull/25), T-DASH-02, [DASHBOARD-DATA-CONTRACTS](DASHBOARD-DATA-CONTRACTS.md) | Frontend dashboard (Antigravity) |
| REV-08 | Relevant interactive charts, sparklines, progress, status distributions, accurate values, accessible labels, empty states; no invented metrics | Medium (backend) | Yes | Backend data delivered. Margins are absent on purpose, because there is no cost data yet | as REV-07; `contracts/dashboard.schema.json` checked against the live props | Charts (Antigravity) |
| REV-09 | Every menu, button and action works for its authorized role; investigate the reported empty *Pengguna* screen | High | Yes: every contract action is implemented, browser-only or listed for a later slice. *Pengguna* works locally (owner only, account menu, password confirmation). The preview's empty screen was most likely the origin defect of REV-14 | Backend complete; navigation discoverability goes to Antigravity | T-CAP-01, [BACKEND-CAPABILITY-MATRIX §4.1](BACKEND-CAPABILITY-MATRIX.md#41-pengguna-owner-report-menu-missing-or-screen-empty) | Put Pengguna where a novice finds it; design the confirmation step |
| REV-10 | No unexpected refresh, navigation, lost input, scroll, focus or remount | High | Partly: the code was reviewed, and the app never reloads itself outside downloads. Four causes in the preview were found and fixed or explained. Not reproduced on the owner's own Codespace | Preview causes fixed; in-app state preservation goes to Antigravity | [#27](https://github.com/yusufarst/latansajogja/pull/27), [PREVIEW-GUIDE §4](PREVIEW-GUIDE.md) | Verify in the real preview at M1–M3 |
| REV-11 | Global search / Ctrl+K at the top bar, mobile equivalent, scoped results, never capturing scanner input by accident | Blocking | Backend: `GET /search` is company-scoped (T-SRCH-*) | Placement and behaviour: Antigravity | matrix A-SRCH-01 | Redesign |
| REV-12 | Date presets and a custom start/end range with valid inclusive WIB dates, sensible comparison and granularity, no unbounded scans | Medium (backend) | Yes | Backend delivered: ten presets, custom range up to 731 days, half-open UTC windows, comparison of equal length, day/week/month buckets, bounded queries | [#25](https://github.com/yusufarst/latansajogja/pull/25), T-DASH-02 | A picker that shows `DD-MM-YYYY` (the owner's preview showed the browser's `dd/mm/yyyy`) |
| REV-13 | A fresh preview starts reliably in an isolated cloud environment with automatic demo setup and a real URL | High | Yes: the devcontainer is built and started in CI, and the smoke test passes | Fixed: settings synced, detached 4-worker server, seeding when needed, printed URL and accounts, `demo:totp`, rich showcase data | [#27](https://github.com/yusufarst/latansajogja/pull/27) (`preview` job), showcase pull request (T-DEMO-01) | Owner tries a fresh Codespace |
| REV-14 | Login, 2FA, logout, redirects and assets use the preview origin; nothing leaks `localhost` | High | Found in the scripts, not reproduced on the owner's Codespace: the Codespace address and the trusted proxy were written only once, at creation, and only if the setup reached that step; otherwise `APP_URL=https://localhost` from `.env.example` stayed and no proxy was trusted. The CI smoke now checks the sign-in, the 2FA, the redirects and the asset URLs on the public host | Fixed | [#27](https://github.com/yusufarst/latansajogja/pull/27) | Owner tries a fresh Codespace |

**Repro and proof (functional items):**

- **REV-14:** before #27, a Codespace whose setup stopped before writing its address kept `APP_URL=https://localhost` and trusted no proxy, so a sign-in or password-confirmation redirect could leave the public https origin. Now `.devcontainer/preview-smoke.sh` asserts that every redirect stays on `https://<codespace>-8000.app.github.dev` (run by the `preview` job of CI).
- **REV-09:** account menu (owner's name) → *Pengguna* → *Konfirmasi kata sandi* → list of users. As Admin Operasional the entry is absent and the route answers 403.
- **REV-12:** `GET /dashboard?periode=kustom&dari=2026-01-01&sampai=2026-03-31` gives the inclusive range in WIB and the 90-day comparison window before it. An invalid range falls back to *Bulan ini* with `period.error`.

## 3a. What the owner's preview showed (sanitized)

- **Thin demo data:**
  - Observed: three projects, Rp 0 figures, no documents, no invoices, no product photos and empty stock values. That made the dashboard and the lists look unfinished.
  - Disposition: `ShowcaseSeeder` (four companies, about fifty projects over twelve months in every status and aging bucket, generated product photos), run by the preview after `DemoSeeder`.
- **Dates:** the browser rendered native date fields as `dd/mm/yyyy` → the frontend should use a `DD-MM-YYYY` picker.
- **Pengguna:** see REV-09.
- The screenshots stay with the owner. This public document describes them only.

## 4. Invariants that still hold

Unchanged by the rejection: separate repositories, databases, credentials and domains for the two apps; roles Owner and Admin Operasional with multi-company scope; integer-rupiah money and server-authoritative stock with moving-average cost; atomic writes and idempotency; finals never change silently (revise or void with a reason, numbers never reused); per-company letterhead; Indonesian dates `DD-MM-YYYY` in Asia/Jakarta, timestamps stored in UTC; scanner input never commits; synthetic data only outside production; no production access for agents ([10-DATA-PROTECTION](10-DATA-PROTECTION.md)).
