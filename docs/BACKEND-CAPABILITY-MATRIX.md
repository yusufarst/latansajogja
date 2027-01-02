# Backend capability matrix

This document owns the **audit of what the backend offers**: every page and action of the contracts, joined with what the code really registers and the tests that prove it, per role, plus the findings of the capability audit of the owner reset (2026-12-11). It does not own requirements: labels, permissions, confirmations and validation are owned by [`contracts/actions.json`](../contracts/actions.json) and [`contracts/permissions.json`](../contracts/permissions.json); flows by [05-FLOWS](05-FLOWS.md); the dashboard data by [DASHBOARD-DATA-CONTRACTS](DASHBOARD-DATA-CONTRACTS.md).

The machine-readable registry is [`contracts/capability-matrix.json`](../contracts/capability-matrix.json). It and the generated section below are written by one test, **T-CAP-01** (`tests/Feature/Security/CapabilityMatrixTest.php`), and CI fails when either is stale. To regenerate after changing a contract, a route, a handler, the navigation or a test:

```bash
CAPABILITY_MATRIX_WRITE=1 php artisan test --filter=T-CAP-01
```

## 1. How to read it

One row per page (40) and per action (146) of `contracts/actions.json`. Each action is expanded into its concrete endpoints (149): `POST|PATCH /suppliers[/{supplier}]` is `POST /suppliers` and `PATCH /suppliers/{supplier}`.

| Field (JSON) | Source | Meaning |
| --- | --- | --- |
| `id`, `screen`, `label`, `kind`, `permission`, `confirmation`, `precondition`, `enabled_when`, `disabled_reason`, `validation`, `handler` | contracts | What the UI shows and what the server enforces |
| `access.owner`, `access.admin`, `access.guest` | permissions.json | `yes`, `no` (owner only), `when toggle.x is on` (Admin Operasional toggle), `signed out only` |
| `endpoints[].registered`, `name`, `controller`, `middleware` | router at test time | The route really exists, with its route name for Wayfinder (`@/routes/...`), handler and middleware (`can:...`, `password.confirm`, `password.recent:300`, `throttle:...`) |
| `endpoints[].form_request`, `record_parameters` | reflection | The FormRequest that validates the body; the bound records (company-scoped ones answer 404 outside scope) |
| `endpoints[].inertia`, `response` | static scan of the handler | The Inertia page component (`resources/js/pages/<name>.tsx`) and the response kind: `inertia page`, `redirect`, `json`, `file` |
| `idempotency` | static scan of handler and FormRequest | `client_uuid` (a repeat returns the first result; another payload with the same key is 409), `version` (stale write is 409), `row lock` |
| `tables` | static scan, one level deep | Tables the handler and the application classes it names touch. **Indicative**, not a data-flow proof |
| `tests`, `guard_tests` | scenario IDs found under `tests/` | The contract's own scenarios with the files that test them; `T-SEC-01` (authorization of every registered route) and `T-SEC-02` (company scope of every route with a record parameter) |
| `effect`, `success`, `failure`, `recovery` | contracts | What the action changes, the success feedback, the action-specific errors (the shared ones are in §3) and how the user recovers |
| `frontend` | `resources/js` (generated files excluded) | Pages: the Inertia component file (`MISSING` when absent). Actions: files that name the action ID (`actions['A-…']`) or import its Wayfinder controller (`@/actions/App/Http/Controllers/…`) or route function (`@/routes/…`) |
| `menu` (pages) | `resources/js/lib/navigation.ts` | Where the page is reachable from the navigation: *Sidebar*, *Account menu* or *Quick actions*, and the phone bottom bar |
| `status` | derived | `implemented`; `browser-only` (no server route by design); `later slice` (S16, S17 or S18, listed in `tests/contract-pending.json`); `partly later slice`; `dialog (no route)`. `missing` fails T-CAP-01 |

## 2. Roles

| Role | Capabilities | Company scope | Notes |
| --- | --- | --- | --- |
| **Owner** | all (`*`) | all companies | 2FA mandatory. Owner-only: `users.manage`, `companies.manage`, `backups.manage`, `audit.view`, `projects.override`, `receivables.writeoff` |
| **Admin Operasional** | `projects.manage`, `documents.finalize`, `documents.correct`, `billing.manage`, `inventory.manage`, `masterdata.manage`, plus five toggles set by the owner per user | granted companies only | Toggles: `toggle.purchases` → `purchases.manage` (default on), `toggle.reports` → `reports.view`, `toggle.profit` → `reports.profit`, `toggle.import` → `data.import`, `toggle.stock_adjust` → `inventory.adjust` (default off). With no granted company only *Profil & keamanan* remains |

The server enforces every permission and the company scope; the UI only hides what the server would refuse (a missing capability hides the control, an unmet state disables it with its reason).

## 3. Cross-cutting rules every screen inherits

- **Errors** (every server action): 403 hidden/forbidden, 404 out of scope, 409 stale version or reused `client_uuid`, 419 session expired (input kept), 429 rate limit, 500 with a reference code, 503 `BUSY` (*Sedang diproses pengguna lain. Coba lagi.*). Recovery per code: [05-FLOWS §6](05-FLOWS.md).
- **Idempotency:** every create or commit carries a `client_uuid` generated when its form or dialog opens and reused on retries.
- **Commit safety:** money, stock and numbered or finalized documents change only through an explicit commit action, never Enter inside a field and never a scan ([04-UI-UX §9.3](04-UI-UX.md#93-commit-actions)).
- **Password confirmation:** *Pengguna*, *Perusahaan* and the 2FA settings open behind Fortify's confirmation page (15-minute window, `password.confirm`). The backup key, download, upload and restore actions of *Backup & Pemulihan* ask in place within 5 minutes (`password.recent:300`, refusal code `PASSWORD_CONFIRMATION`).
- **Company scope:** a record of another company is 404, before any capability check (T-SEC-02).

## 4. Audit findings (owner reset 2026-12-11)

### 4.1 Pengguna (owner report: menu missing or screen empty)

- **Backend: works.** `GET /settings/users` (S-72) is owner only (`users.manage`), behind `password.confirm`. A local run with the demo owner: `GET /settings/users` → 302 to `/user/confirm-password` (200) → password → 302 back to `/settings/users` → 200, heading *Pengguna*, the users listed. The actions A-USR-01…06 are implemented and tested (T-USR-01…).
- **Where it is:** only in the **account menu** (the owner's name): *Profil & keamanan, Perangkat ini, Perusahaan, Pengguna, Backup & Pemulihan, Keluar*. It is not in the sidebar, which is why it reads as "missing". This is navigation discoverability: **frontend** (Antigravity).
- **Empty screen in the preview:** classified as a **preview origin defect plus the confirmation step**, not a backend defect. The most likely cause, found in the preview scripts and not reproduced on the owner's own Codespace: the Codespace address and the trusted proxy were written only once, at creation, and only if the setup reached that step. Without them, the redirect to the confirmation page and back (`redirect()->intended()`) could point to `localhost` or `http://` instead of the public https origin, which the browser cannot open. Fixed in the preview pull request ([PREVIEW-GUIDE](PREVIEW-GUIDE.md)): the forwarded https origin is trusted and `APP_URL` is recomputed on every start, and the CI preview smoke checks that every redirect stays on the public host.
- **Admin Operasional** never sees Pengguna (owner only, T-SEC-01).

### 4.2 Navigation coverage

- In the navigation (17 pages): Beranda, Semua proyek, Dokumen, Tagihan, Pembelian, Stok, Klien, Supplier, Barang & Jasa in the sidebar; Catat pembelian, Terima barang, Keluarkan barang as quick actions; Perusahaan, Pengguna, Profil & keamanan, Perangkat ini, Backup & Pemulihan in the account menu.
- Reached by in-page links only (by design): the project workspace and its stages (S-22…S-30, S-32, S-33), *Kartu stok* (S-44), *Hitung stok* (S-47) and *Riwayat stok* (S-48) from the Stok hub, the sign-in steps and the forced password change.
- The *Proyek baru* dialog (S-21) has no route; it opens from the sidebar command, the project list, the admin dashboard and *Pencarian cepat*.

### 4.3 Not built yet (later slices, *should* after R1)

Absent from the UI, never placeholders (VR-01). Their routes and scenario IDs are listed in `tests/contract-pending.json`:

- **S16:** labels: A-LBL-01, A-LBL-02, A-DEV-03.
- **S17:** supplier payments and other project costs: A-PUR-05, A-PUR-06, A-PUR-08, A-PUR-09.
- **S18:** reports, imports and activity log: A-RPT-01…05, A-IMP-01…03, A-AUD-01.
- **Partly:** A-PRJ-13 opens the project and each stage through its own registered route; only the generic `/projects/{project}/{stage}` form is pending.

### 4.4 Frontend coverage

Every page component exists. Every implemented action is referenced by the current frontend except four, whose URLs the server sends in props, so no frontend file names them: A-MD-11 (product photo, `photo_url`/`photo_full_url`), A-PRJ-16 (project activity tab, `stages[].href`), A-DOC-04 (PDF preview, `preview_url`) and A-BAK-05 (backup download, the tokenized `url` answered by A-BAK-04). The list is `summary.implemented_actions_without_frontend_reference`; a redesign that drops a reference makes the action appear there.

### 4.5 Browser-only actions

Eight actions have no server route by design: photo capture, pick and remove before saving (A-MD-12…14), paste from Excel into the item grid (A-PRJ-05), *Langkah berikutnya* (A-PRJ-15), device settings and scanner test (A-DEV-01, A-DEV-02), and the external backup file check (A-BAK-08). Their scenarios are Vitest or Playwright tests.

## 5. Generated matrix

<!-- capability-matrix:start — generated by T-CAP-01 (tests/Feature/Security/CapabilityMatrixTest.php); do not edit by hand -->

Generated from contracts/actions.json 3 and contracts/permissions.json 2. 41 pages, 153 actions, 162 endpoints.

| Action status | Count |
| --- | --- |
| browser-only | 8 |
| implemented | 145 |

### Pages

| Page | Screen | Route | Permission | Admin | Menu entry | Inertia page | Status |
| --- | --- | --- | --- | --- | --- | --- | --- |
| S-01 | Masuk | GET /login | guest | signed out only | in-page link | auth/login | implemented |
| S-02 | Verifikasi dua langkah | GET /two-factor-challenge | guest | signed out only | in-page link | auth/two-factor-challenge | implemented |
| S-03 | Buat kata sandi baru | GET /account/password/new | authenticated | yes | in-page link | auth/new-password | implemented |
| S-10 | Beranda | GET /dashboard<br>GET / | authenticated | yes | Sidebar › Beranda (phone bar) | dashboard | implemented |
| S-20 | Daftar proyek | GET /projects | authenticated | yes | Sidebar › Proyek › Semua proyek (phone bar) | projects/index | implemented |
| S-21 | Proyek baru / Duplikat proyek |  | projects.manage | yes | in-page link | — | dialog (no route) |
| S-22 | Proyek | GET /projects/{project} | authenticated | yes | in-page link | projects/show | implemented |
| S-23 | Barang & Harga | GET /projects/{project}/items | authenticated | yes | in-page link | projects/show | implemented |
| S-24 | Penawaran & Pesanan | GET /projects/{project}/order | authenticated | yes | in-page link | projects/show | implemented |
| S-25 | Pengiriman / Serah terima | GET /projects/{project}/deliveries | authenticated | yes | in-page link | projects/show | implemented |
| S-26 | Tagihan & Pembayaran | GET /projects/{project}/billing | authenticated | yes | in-page link | projects/show | implemented |
| S-27 | Selesai | GET /projects/{project}/completion | authenticated | yes | in-page link | projects/show | implemented |
| S-28 | Dokumen proyek | GET /projects/{project}/documents | authenticated | yes | in-page link | projects/show | implemented |
| S-29 | Biaya & Pembelian | GET /projects/{project}/costs | purchases.manage | when toggle.purchases is on | in-page link | projects/show | implemented |
| S-30 | Editor dokumen | GET /documents/{document} | authenticated | yes | in-page link | documents/show | implemented |
| S-31 | Daftar dokumen | GET /documents | authenticated | yes | Sidebar › Proyek › Dokumen | documents/index | implemented |
| S-32 | Riwayat proyek | GET /projects/{project}/activity | authenticated | yes | in-page link | projects/show | implemented |
| S-33 | Surat Jalan (form) | GET /projects/{project}/deliveries/create<br>GET /deliveries/{delivery}/edit | projects.manage | yes | in-page link | deliveries/form | implemented |
| S-40 | Daftar tagihan | GET /invoices | authenticated | yes | Sidebar › Tagihan › Semua tagihan (phone bar) | invoices/index | implemented |
| S-41 | Daftar pembelian | GET /purchases | purchases.manage | when toggle.purchases is on | Sidebar › Pembelian | purchases/index | implemented |
| S-42 | Pembelian | GET /purchases/create<br>GET /purchases/{purchase} | purchases.manage | when toggle.purchases is on | Quick actions › Catat pembelian | purchases/show | implemented |
| S-43 | Stok | GET /stock | inventory.manage | yes | Sidebar › Stok (phone bar) | stock/index | implemented |
| S-44 | Kartu stok | GET /stock/{product} | inventory.manage | yes | in-page link | stock/show | implemented |
| S-45 | Terima barang | GET /stock/receipts/create | inventory.manage | yes | Quick actions › Terima barang | stock/receipts/create | implemented |
| S-46 | Keluarkan barang | GET /stock/issues/create | inventory.manage | yes | Quick actions › Keluarkan barang | stock/issues/create | implemented |
| S-47 | Hitung stok | GET /stock/counts<br>GET /stock/counts/{record}<br>GET /stock/counts/{record}/review | inventory.manage | yes | in-page link | stock/counts/index, stock/counts/show, stock/counts/review | implemented |
| S-48 | Riwayat stok | GET /stock/records<br>GET /stock/records/{record}<br>GET /stock/records/{record}/print | inventory.manage | yes | in-page link | stock/records/index, stock/records/show | implemented |
| S-50 | Klien | GET /clients<br>GET /clients/{client} | authenticated | yes | Sidebar › Data › Klien | clients/index, clients/show | implemented |
| S-52 | Supplier | GET /suppliers<br>GET /suppliers/{supplier} | authenticated | yes | Sidebar › Data › Supplier | suppliers/index, suppliers/show | implemented |
| S-53 | Barang & Jasa | GET /products<br>GET /products/{product} | authenticated | yes | Sidebar › Data › Barang & Jasa | products/index, products/show | implemented |
| S-54 | Impor data | GET /imports | data.import | when toggle.import is on | Sidebar › Data › Impor data | imports/index | implemented |
| S-55 | Cetak label | GET /labels | inventory.manage | yes | in-page link | labels/create | implemented |
| S-60 | Laporan | GET /reports/{report} | reports.view | when toggle.reports is on | Sidebar › Laporan › Piutang<br>Sidebar › Laporan › Penjualan & uang masuk<br>Sidebar › Laporan › Laba proyek<br>Sidebar › Laporan › Nilai stok | reports/show | implemented |
| S-70 | Perusahaan | GET /settings/companies<br>GET /settings/companies/{company} | companies.manage | no | Account menu › Perusahaan | settings/companies/index, settings/companies/show | implemented |
| S-72 | Pengguna | GET /settings/users | users.manage | no | Account menu › Pengguna | settings/users | implemented |
| S-73 | Profil & keamanan | GET /settings/profile<br>GET /settings/password<br>GET /settings/two-factor | authenticated | yes | Account menu › Profil & keamanan | settings/profile, settings/password, settings/two-factor | implemented |
| S-74 | Riwayat aktivitas | GET /settings/activity | audit.view | no | Account menu › Riwayat aktivitas | settings/activity | implemented |
| S-75 | Perangkat ini | GET /device | authenticated | yes | Account menu › Perangkat ini | device | implemented |
| S-76 | Backup & Pemulihan | GET /settings/backups | backups.manage | no | Account menu › Backup & Pemulihan | settings/backups | implemented |
| S-77 | Piutang awal | GET /opening-receivables<br>GET /opening-receivables/{openingReceivable} | billing.manage | yes | Sidebar › Tagihan › Piutang awal | opening-receivables/index, opening-receivables/show | implemented |
| OPS | Health and version | GET /up<br>GET /version | public | yes | in-page link | — | implemented |

### Actions

| Action | Screen | Label | Endpoint | Permission | Admin | Confirm | Handler | Response | Tables (indicative) | Tests | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| A-AUTH-01 | S-01 Masuk | Masuk | POST /login | guest | signed out only | — | Fortify AuthenticatedSessionController@store | fortify | — | T-AUTH-01, T-SEC-01 | implemented |
| A-AUTH-02 | S-02 Verifikasi dua langkah | Verifikasi | POST /two-factor-challenge | guest | signed out only | — | Fortify TwoFactorAuthenticatedSessionController@store | fortify | — | T-AUTH-02, T-SEC-01 | implemented |
| A-AUTH-03 | User menu | Keluar | POST /logout | authenticated | yes | — | Fortify AuthenticatedSessionController@destroy | fortify | — | T-AUTH-01, T-SEC-01 | implemented |
| A-AUTH-04 | S-03 Buat kata sandi baru | Simpan kata sandi | PUT /account/password/new | authenticated | yes | — | ForcedPasswordChangeController@update | redirect | activity_log, users | T-AUTH-03, T-SEC-01 | implemented |
| A-AUTH-05 | S-73 Profil & keamanan | Ubah kata sandi | PUT /settings/password | authenticated | yes | — | Settings\PasswordController@update | redirect | activity_log, users | T-AUTH-03, T-SEC-01 | implemented |
| A-AUTH-06 | S-73 Profil & keamanan | Aktifkan verifikasi dua langkah | POST /user/two-factor-authentication | authenticated | yes | password (page, 15 min window) | Fortify TwoFactorAuthenticationController@store | fortify | — | T-AUTH-02, T-SEC-01 | implemented |
| A-AUTH-07 | S-73 Profil & keamanan | Nonaktifkan verifikasi dua langkah | DELETE /user/two-factor-authentication | authenticated | yes | dialog, password (page, 15 min window) | Fortify TwoFactorAuthenticationController@destroy | fortify | — | T-AUTH-02, T-SEC-01 | implemented |
| A-AUTH-08 | S-73 Profil & keamanan | Simpan profil | PATCH /settings/profile | authenticated | yes | — | Settings\ProfileController@update | redirect | activity_log, users | T-AUTH-03, T-SEC-01 | implemented |
| A-AUTH-09 | S-73 Profil & keamanan | Lihat kode pemulihan | GET /user/two-factor-recovery-codes | authenticated | yes | password (page, 15 min window) | Fortify RecoveryCodeController@index | fortify | — | T-AUTH-02, T-SEC-01 | implemented |
| A-USR-01 | S-72 Pengguna | Tambah pengguna | POST /settings/users | users.manage | no | password (page, 15 min window) | Settings\UserController@store | redirect | activity_log, users | T-USR-01, T-SEC-01 | implemented |
| A-USR-02 | S-72 Pengguna | Simpan akses | PATCH /settings/users/{user} | users.manage | no | password (page, 15 min window) | Settings\UserController@update | redirect | activity_log, users | T-USR-02, T-SEC-01, T-SEC-02 | implemented |
| A-USR-03 | S-72 Pengguna | Reset kata sandi | POST /settings/users/{user}/password-reset | users.manage | no | dialog, password (page, 15 min window) | Settings\UserPasswordResetController@store | redirect | activity_log, users | T-USR-01, T-SEC-01, T-SEC-02 | implemented |
| A-USR-04 | S-72 Pengguna | Reset verifikasi dua langkah | POST /settings/users/{user}/two-factor-reset | users.manage | no | dialog, password (page, 15 min window) | Settings\UserTwoFactorResetController@store | redirect | activity_log, users | T-USR-01, T-SEC-01, T-SEC-02 | implemented |
| A-USR-05 | S-72 Pengguna | Nonaktifkan pengguna | POST /settings/users/{user}/deactivate | users.manage | no | dialog, password (page, 15 min window) | Settings\UserActivationController@destroy | redirect | activity_log, users | T-USR-01, T-SEC-01, T-SEC-02 | implemented |
| A-USR-06 | S-72 Pengguna | Aktifkan pengguna | POST /settings/users/{user}/activate | users.manage | no | password (page, 15 min window) | Settings\UserActivationController@store | redirect | activity_log, users | T-USR-01, T-SEC-01, T-SEC-02 | implemented |
| A-CO-01 | S-70 Perusahaan | Tambah perusahaan | POST /settings/companies | companies.manage | no | password (page, 15 min window) | Settings\CompanyController@store | redirect | activity_log, companies, company_tax_settings, users | T-CO-01, T-SEC-01 | implemented |
| A-CO-02 | S-70 Perusahaan | Simpan identitas | PATCH /settings/companies/{company} | companies.manage | no | password (page, 15 min window) | Settings\CompanyController@update | redirect | activity_log, companies, users | T-CO-01, T-SEC-01, T-SEC-02 | implemented |
| A-CO-03 | S-70 Perusahaan | Unggah logo | POST /settings/companies/{company}/logo | companies.manage | no | password (page, 15 min window) | Settings\CompanyLogoController@store | redirect | activity_log, companies, users | T-CO-03, T-SEC-01, T-SEC-02 | implemented |
| A-CO-04 | S-70 Perusahaan | Simpan rekening bank | POST /settings/companies/{company}/bank-accounts<br>PATCH /settings/companies/{company}/bank-accounts/{account} | companies.manage | no | password (page, 15 min window) | Settings\CompanyBankAccountController@store<br>Settings\CompanyBankAccountController@update | redirect | activity_log, companies, company_bank_accounts, users | T-CO-01, T-SEC-01, T-SEC-02 | implemented |
| A-CO-05 | S-70 Perusahaan | Simpan penanda tangan | POST /settings/companies/{company}/signatories<br>PATCH /settings/companies/{company}/signatories/{signatory} | companies.manage | no | password (page, 15 min window) | Settings\CompanySignatoryController@store<br>Settings\CompanySignatoryController@update | redirect | activity_log, companies, company_signatories, document_issues, users | T-CO-01, T-SEC-01, T-SEC-02 | implemented |
| A-CO-06 | S-70 Perusahaan | Simpan pengaturan pajak | POST /settings/companies/{company}/tax-settings | companies.manage | no | dialog, password (page, 15 min window) | Settings\CompanyTaxSettingController@store | redirect | activity_log, companies, company_tax_settings, documents, users | T-CO-02, T-SEC-01, T-SEC-02 | implemented |
| A-CO-08 | S-70 Perusahaan | Simpan teks dan aturan dokumen | PUT /settings/companies/{company}/document-texts | companies.manage | no | password (page, 15 min window) | Settings\CompanyDocumentTextController@update | json, redirect | activity_log, companies, document_profiles, documents, users | T-CO-01, T-SEC-01, T-SEC-02 | implemented |
| A-CO-09 | S-70 Perusahaan | Nonaktifkan perusahaan | POST /settings/companies/{company}/deactivate | companies.manage | no | dialog, password (page, 15 min window) | Settings\CompanyActivationController@destroy | redirect | activity_log, companies, users | T-CO-01, T-SEC-01, T-SEC-02 | implemented |
| A-CO-12 | S-70 Perusahaan | Aktifkan perusahaan | POST /settings/companies/{company}/activate | companies.manage | no | password (page, 15 min window) | Settings\CompanyActivationController@store | redirect | activity_log, companies, users | T-CO-01, T-SEC-01, T-SEC-02 | implemented |
| A-CO-10 | S-70 Perusahaan | Atur gambar tanda tangan dan stempel | POST /settings/companies/{company}/signature-images | companies.manage | no | dialog, password (page, 15 min window) | Settings\CompanySignatureImageController@store | redirect | activity_log, companies, company_signatories, document_issues, users | T-CO-03, T-SEC-01, T-SEC-02 | implemented |
| A-CO-11 | S-70 Perusahaan | Unggah dokumen perusahaan | POST /settings/companies/{company}/files<br>DELETE /settings/companies/{company}/files/{attachment} | companies.manage | no | dialog, password (page, 15 min window) | Settings\CompanyFileController@store<br>Settings\CompanyFileController@destroy | redirect | activity_log, attachments, companies, users | T-CO-03, T-SEC-01, T-SEC-02 | implemented |
| A-MD-01 | S-50 Klien; S-21 inline | Tambah klien | POST /clients | masterdata.manage | yes | — | ClientController@store | json, redirect | activity_log, clients, users | T-MD-01, T-SEC-01 | implemented |
| A-MD-02 | S-50 Klien | Simpan klien | PATCH /clients/{client} | masterdata.manage | yes | — | ClientController@update | redirect | activity_log, clients, users | T-MD-01, T-SEC-01, T-SEC-02 | implemented |
| A-MD-03 | S-50 Klien | Simpan unit atau kontak | POST /clients/{client}/contacts<br>PATCH /clients/{client}/contacts/{contact} | masterdata.manage | yes | — | ClientContactController@store<br>ClientContactController@update | redirect | activity_log, client_contacts, client_units, clients, users | T-MD-01, T-SEC-01, T-SEC-02 | implemented |
| A-MD-04 | S-50 Klien | Nonaktifkan klien | POST /clients/{client}/deactivate | masterdata.manage | yes | — | ClientActivationController@destroy | redirect | activity_log, clients, users | T-MD-01, T-SEC-01, T-SEC-02 | implemented |
| A-MD-05 | S-52 Supplier | Simpan supplier | POST /suppliers<br>PATCH /suppliers/{supplier} | masterdata.manage | yes | — | SupplierController@store<br>SupplierController@update | redirect | activity_log, suppliers, users | T-MD-01, T-SEC-01, T-SEC-02 | implemented |
| A-MD-06 | S-52 Supplier | Nonaktifkan supplier | POST /suppliers/{supplier}/deactivate | masterdata.manage | yes | — | SupplierActivationController@destroy | redirect | activity_log, suppliers, users | T-MD-01, T-SEC-01, T-SEC-02 | implemented |
| A-MD-07 | S-53 Barang & Jasa | Simpan barang atau jasa | POST /products<br>PATCH /products/{product} | masterdata.manage | yes | — | ProductController@store<br>ProductController@update | redirect | activity_log, product_barcodes, products, users | T-PRD-01, T-SEC-01, T-SEC-02 | implemented |
| A-MD-08 | S-53 Barang & Jasa | Nonaktifkan barang | POST /products/{product}/deactivate | masterdata.manage | yes | — | ProductActivationController@destroy | redirect | activity_log, products, users | T-MD-01, T-SEC-01, T-SEC-02 | implemented |
| A-MD-09 | Scan fields: S-23, S-33, S-43, S-45, S-46, S-47, S-53, S-55; search sheet | Cari atau pindai barang | GET /products/lookup | authenticated | yes | — | ProductLookupController | json | product_barcodes, products, projects | T-ITEM-02, T-SCAN-02, T-SEC-01 | implemented |
| A-MD-10 | Scan fields (unknown code panel) | Tautkan ke barang | POST /products/{product}/barcodes | masterdata.manage | yes | — | ProductBarcodeController@store | json, redirect | activity_log, product_barcodes, products, users | T-PRD-01, T-SCAN-02, T-SEC-01, T-SEC-02 | implemented |
| A-MD-11 | S-53 Barang & Jasa; S-44 Kartu stok; product thumbnails on every page | Lihat foto barang | GET /products/{product}/photo/{size} | authenticated | yes | — | ProductPhotoController@show | file | products | T-PRD-02, T-SEC-01, T-SEC-02 | implemented |
| A-MD-12 | S-53 Barang & Jasa (photo field) | Ambil foto | browser only | masterdata.manage | yes | — | client:ProductPhoto.camera | — | — | T-PRD-02 | browser-only |
| A-MD-13 | S-53 Barang & Jasa (photo field) | Pilih foto · Ganti foto | browser only | masterdata.manage | yes | — | client:ProductPhoto.pick | — | — | T-PRD-02 | browser-only |
| A-MD-14 | S-53 Barang & Jasa (photo field) | Hapus foto · Batalkan foto baru · Urungkan hapus | browser only | masterdata.manage | yes | — | client:ProductPhoto.remove | — | — | T-PRD-02 | browser-only |
| A-MD-15 | S-50 Klien | Simpan unit | POST /clients/{client}/units<br>PATCH /clients/{client}/units/{unit} | masterdata.manage | yes | — | ClientUnitController@store<br>ClientUnitController@update | redirect | activity_log, client_units, clients, users | T-MD-01, T-SEC-01, T-SEC-02 | implemented |
| A-MD-16 | S-50 Klien | Aktifkan klien | POST /clients/{client}/activate | masterdata.manage | yes | — | ClientActivationController@store | redirect | activity_log, clients, users | T-MD-01, T-SEC-01, T-SEC-02 | implemented |
| A-MD-17 | S-52 Supplier | Aktifkan supplier | POST /suppliers/{supplier}/activate | masterdata.manage | yes | — | SupplierActivationController@store | redirect | activity_log, suppliers, users | T-MD-01, T-SEC-01, T-SEC-02 | implemented |
| A-MD-18 | S-53 Barang & Jasa | Aktifkan barang | POST /products/{product}/activate | masterdata.manage | yes | — | ProductActivationController@store | redirect | activity_log, products, users | T-MD-01, T-SEC-01, T-SEC-02 | implemented |
| A-IMP-01 | S-54 Impor data | Unduh template | GET /imports/templates/{kind} | data.import | when toggle.import is on | — | ImportTemplateController | file | — | T-IMP-01, T-SEC-01 | implemented |
| A-IMP-02 | S-54 Impor data | Unggah dan periksa | POST /imports/preview | data.import | when toggle.import is on | — | ImportController@preview | redirect | import_previews | T-IMP-01, T-SEC-01 | implemented |
| A-IMP-03 | S-54 Impor data | Terapkan impor | POST /imports/{token}/apply | data.import | when toggle.import is on | dialog | ImportController@apply | redirect | activity_log, import_previews, users | T-IMP-01, T-SEC-01 | implemented |
| A-PRJ-01 | S-21 Proyek baru (Proyek › Proyek baru, S-20, Beranda, Pencarian cepat) | Buat proyek | POST /projects | projects.manage | yes | — | ProjectController@store | redirect | activity_log, companies, projects, users | T-PRJ-01, T-SEC-01 | implemented |
| A-PRJ-02 | S-22 Proyek (Lainnya) | Duplikat proyek | POST /projects/{project}/duplicate | projects.manage | yes | — | ProjectDuplicateController | redirect | activity_log, companies, projects, users | T-PRJ-01, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-03 | S-22 Proyek (Lainnya) | Ubah data proyek | PATCH /projects/{project} | projects.manage | yes | — | ProjectController@update | redirect | activity_log, companies, company_bank_accounts, company_signatories, deliveries, documents, invoices, payments, projects, purchases, users | T-PRJ-02, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-04 | S-23 Barang & Harga | Simpan | PUT /projects/{project}/items | projects.manage | yes | — | ProjectItemsController@update | redirect | projects | T-ITEM-01, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-05 | S-23 Barang & Harga | Tempel dari Excel | browser only | projects.manage | yes | — | client:ItemGrid.pasteWithMapping | — | — | T-ITEM-02 | browser-only |
| A-PRJ-06 | S-28 Dokumen proyek | Simpan data untuk dokumen | PUT /projects/{project}/facts | projects.manage | yes | — | ProjectFactsController@update | redirect | client_contacts, clients, documents, projects, users | T-PACK-01, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-07 | S-24 Penawaran & Pesanan | Catat pesanan klien | POST /projects/{project}/client-order | projects.manage | yes | — | ClientOrderController@store | redirect | activity_log, attachments, projects, users | T-PRJ-02, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-08 | S-24 Penawaran & Pesanan | Batalkan pesanan klien | DELETE /projects/{project}/client-order | projects.manage | yes | — | ClientOrderController@destroy | redirect | activity_log, projects, users | T-PRJ-02, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-09 | S-27 Selesai | Selesaikan proyek | POST /projects/{project}/complete | projects.manage | yes | dialog | ProjectCompletionController@store | redirect | deliveries, delivery_lines, documents, invoices, payments, projects, users | T-PRJ-03, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-10 | S-27 Selesai | Selesaikan dengan catatan | POST /projects/{project}/complete-with-note | projects.override | no | dialog | ProjectCompletionController@override | redirect | deliveries, delivery_lines, documents, invoices, payments, projects, users | T-PRJ-03, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-11 | S-27 Selesai | Buka kembali proyek | POST /projects/{project}/reopen | projects.override | no | — | ProjectReopenController | redirect | deliveries, delivery_lines, documents, invoices, payments, projects, users | T-PRJ-03, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-12 | S-22 Proyek (Lainnya) | Batalkan proyek | POST /projects/{project}/cancel | projects.manage | yes | dialog | ProjectCancellationController | redirect | deliveries, delivery_lines, documents, invoices, payments, projects, users | T-PRJ-03, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-13 | S-22 to S-29 | Buka proyek / tahap | GET /projects/{project}<br>GET /projects/{project}/items<br>GET /projects/{project}/order<br>GET /projects/{project}/deliveries<br>GET /projects/{project}/billing<br>GET /projects/{project}/completion<br>GET /projects/{project}/documents<br>GET /projects/{project}/costs | authenticated | yes | — | ProjectWorkspaceController@show | inertia page | activity_log, attachments, client_contacts, companies, company_bank_accounts, deliveries, delivery_lines, delivery_returns, documents, invoice_tax_files, invoices, payment_deductions, payments, project_items, projects, purchases, users | T-UI-02, T-SEC-02, T-SEC-01, T-SEC-02 | implemented |
| A-PRJ-14 | S-20 Daftar proyek | Daftar dan cari proyek | GET /projects | authenticated | yes | — | ProjectController@index | inertia page | clients, companies, deliveries, documents, project_items, projects, purchases, users | T-LIST-01, T-SEC-01 | implemented |
| A-PRJ-15 | S-10 Beranda; S-22 header | Langkah berikutnya | browser only | authenticated | yes | dialog | client:NextStep.run | — | — | T-PRJ-04 | browser-only |
| A-PRJ-16 | S-32 Riwayat proyek | Riwayat | GET /projects/{project}/activity | authenticated | yes | — | ProjectActivityController | inertia page | attachments, invoice_tax_files, invoices, projects, users | T-AUD-01, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-01 | S-28 Dokumen proyek | Simpan pilihan dokumen | PUT /projects/{project}/document-pack | projects.manage | yes | — | DocumentPackController@update | redirect | attachments, clients, projects, users | T-PACK-01, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-02 | S-24, S-25, S-26, S-28 | Buat {jenis dokumen} | POST /projects/{project}/documents | projects.manage | yes | — | DocumentController@store | redirect | companies, company_signatories, deliveries, documents, invoices, payments, projects, purchases, users | T-DOC-01, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-03 | S-30 Editor dokumen | Buka dokumen | GET /documents/{document} | authenticated | yes | — | DocumentController@show | inertia page | companies, company_signatories, deliveries, delivery_lines, document_deliveries, document_issues, document_profiles, documents, invoices, issued_document_files, project_items, projects, purchases, users | T-DOC-02, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-04 | S-30 Editor dokumen | Pratinjau | GET /documents/{document}/preview | authenticated | yes | — | DocumentPreviewController | file | companies, documents | T-DOC-02, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-05 | S-30 Editor dokumen | Simpan | PATCH /documents/{document} | projects.manage | yes | — | DocumentController@update | redirect | activity_log, companies, company_signatories, deliveries, document_deliveries, document_profiles, documents, invoices, issued_document_files, payments, project_items, projects, purchases, users | T-DOC-01, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-06 | S-30 Editor dokumen | Finalkan | POST /documents/{document}/finalize | documents.finalize | yes | dialog | FinalizeDocumentController | json, redirect | deliveries, documents, purchases, users | T-DOC-03, T-NUM-01, T-NUM-02, T-STK-03, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-07 | S-28 Dokumen proyek | Finalkan terpilih | POST /projects/{project}/documents/finalize | documents.finalize | yes | dialog | BulkFinalizeController | json, redirect | attachments, client_contacts, documents, invoices, payments, projects, users | T-DOC-03, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-08 | S-30, S-31, S-28 | Unduh PDF | GET /documents/{document}/download | authenticated | yes | — | DocumentDownloadController | file | activity_log, companies, documents, issued_document_files, users | T-DOC-04, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-09 | S-28 Dokumen proyek | Unduh ZIP | GET /projects/{project}/documents/zip | authenticated | yes | — | DocumentZipController | file, redirect | activity_log, attachments, client_contacts, documents, invoices, payments, projects, users | T-DOC-04, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-10 | S-30 Editor dokumen | Revisi | POST /documents/{document}/revise | documents.correct | yes | dialog | ReviseDocumentController | redirect | companies, company_signatories, deliveries, documents, invoices, payments, projects, purchases, users | T-DOC-05, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-11 | S-30 Editor dokumen | Batalkan dokumen | POST /documents/{document}/void | documents.correct | yes | dialog | VoidDocumentController | redirect | companies, company_signatories, deliveries, documents, invoices, payments, projects, purchases, users | T-DOC-05, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-12 | S-30 Editor dokumen | Hapus draf | DELETE /documents/{document} | projects.manage | yes | dialog | DocumentController@destroy | redirect | companies, company_signatories, deliveries, documents, invoices, payments, projects, purchases, users | T-DOC-01, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-13 | S-31 Daftar dokumen | Daftar dokumen | GET /documents | authenticated | yes | — | DocumentController@index | inertia page | companies, documents, users | T-LIST-01, T-SEC-01 | implemented |
| A-DOC-14 | S-24, S-28 and dialogs with a file field | Unggah dokumen | POST /projects/{project}/attachments | projects.manage | yes | — | AttachmentController@store | json, redirect | attachments, invoice_tax_files, invoices, projects, users | T-ATT-01, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-15 | S-28 and record pages | Lihat unggahan | GET /attachments/{attachment} | authenticated | yes | — | AttachmentController@show | file | attachments | T-ATT-01, T-SEC-01, T-SEC-02 | implemented |
| A-DOC-16 | S-28 Dokumen proyek | Hapus unggahan | DELETE /attachments/{attachment} | projects.manage | yes | dialog | AttachmentController@destroy | redirect | activity_log, attachments, users | T-ATT-01, T-SEC-01, T-SEC-02 | implemented |
| A-DLV-01 | S-25 Pengiriman (opens S-33 Surat Jalan form) | Buat Surat Jalan | POST /projects/{project}/deliveries | projects.manage | yes | — | DeliveryController@store | redirect | deliveries, delivery_lines, documents, project_items, projects, purchases, users | T-DLV-01, T-SCAN-02, T-SEC-01, T-SEC-02 | implemented |
| A-DLV-02 | S-33 Surat Jalan form (draft delivery) | Simpan draf | PATCH /deliveries/{delivery} | projects.manage | yes | — | DeliveryController@update | redirect | deliveries, delivery_lines, documents, project_items, projects, purchases, users | T-DLV-01, T-SEC-01, T-SEC-02 | implemented |
| A-DLV-03 | S-33 Surat Jalan form (⋯); S-25 Pengiriman | Hapus draf pengiriman | DELETE /deliveries/{delivery} | projects.manage | yes | dialog | DeliveryController@destroy | redirect | deliveries, delivery_lines, documents, project_items, projects, users | T-DLV-01, T-SEC-01, T-SEC-02 | implemented |
| A-DLV-04 | S-25 Pengiriman (phone first) | Konfirmasi diterima | POST /deliveries/{delivery}/receipt | projects.manage | yes | — | DeliveryReceiptController@store | redirect | deliveries, users | T-DLV-02, T-SEC-01, T-SEC-02 | implemented |
| A-DLV-05 | S-25 Pengiriman | Batalkan konfirmasi diterima | DELETE /deliveries/{delivery}/receipt | projects.manage | yes | — | DeliveryReceiptController@destroy | redirect | deliveries, users | T-DLV-02, T-SEC-01, T-SEC-02 | implemented |
| A-DLV-06 | S-25 Pengiriman | Batalkan {pengiriman atau serah terima} | POST /deliveries/{delivery}/cancel | documents.correct | yes | dialog | DeliveryCancellationController | redirect | deliveries, documents, users | T-DLV-03, T-STK-03, T-SEC-01, T-SEC-02 | implemented |
| A-DLV-07 | S-25 Serah terima | Catat serah terima | POST /projects/{project}/handovers | projects.manage | yes | — | HandoverController@store | redirect | deliveries, delivery_lines, documents, project_items, projects, users | T-DLV-01, T-SEC-01, T-SEC-02 | implemented |
| A-DLV-08 | S-25 Pengiriman | Catat retur | POST /deliveries/{delivery}/returns | projects.manage | yes | — | DeliveryReturnController@store | redirect | companies, deliveries, delivery_return_lines, delivery_returns, project_items, stock_movements, users | T-DLV-04, T-SEC-01, T-SEC-02 | implemented |
| A-DLV-09 | S-25 Pengiriman (return ⋯) | Batalkan retur | POST /returns/{return}/cancel | documents.correct | yes | dialog | DeliveryReturnCancellationController | redirect | companies, deliveries, delivery_return_lines, delivery_returns, project_items, stock_movements, users | T-DLV-04, T-SEC-01, T-SEC-02 | implemented |
| A-INV-01 | S-26 Tagihan & Pembayaran | Buat tagihan | POST /projects/{project}/invoices | billing.manage | yes | — | InvoiceController@store | redirect | company_bank_accounts, documents, invoice_deliveries, invoice_lines, invoices, projects, users | T-INV-01, T-SEC-01, T-SEC-02 | implemented |
| A-INV-02 | S-26 Tagihan & Pembayaran | Simpan tagihan | PATCH /invoices/{invoice} | billing.manage | yes | — | InvoiceController@update | redirect | company_bank_accounts, documents, invoice_deliveries, invoice_lines, invoices, projects, users | T-INV-01, T-SEC-01, T-SEC-02 | implemented |
| A-INV-03 | S-26 Tagihan & Pembayaran | Hapus draf tagihan | DELETE /invoices/{invoice} | billing.manage | yes | dialog | InvoiceController@destroy | redirect | company_bank_accounts, documents, invoice_deliveries, invoice_lines, invoices, projects, users | T-INV-01, T-SEC-01, T-SEC-02 | implemented |
| A-INV-04 | S-26; S-10 queue | Tandai sudah ditagihkan | POST /invoices/{invoice}/billing | billing.manage | yes | — | InvoiceBillingController@store | redirect | companies, invoices, projects, users | T-INV-02, T-SEC-01, T-SEC-02 | implemented |
| A-INV-05 | S-26 Tagihan & Pembayaran | Batalkan tanda ditagihkan | DELETE /invoices/{invoice}/billing | billing.manage | yes | — | InvoiceBillingController@destroy | redirect | companies, invoices, projects, users | T-INV-02, T-SEC-01, T-SEC-02 | implemented |
| A-INV-06 | S-40 Daftar tagihan | Daftar tagihan | GET /invoices | authenticated | yes | — | InvoiceController@index | inertia page | clients, companies, company_bank_accounts, documents, invoice_balances, invoices, payments, projects, users | T-LIST-01, T-RPT-01, T-SEC-01 | implemented |
| A-INV-07 | S-26; S-40 | Simpan nomor faktur pajak | POST /invoices/{invoice}/tax-invoice | billing.manage | yes | — | InvoiceTaxNumberController | redirect | activity_log, attachments, invoice_tax_files, invoices, projects, users | T-INV-04, T-SEC-01, T-SEC-02 | implemented |
| A-PAY-01 | S-26; S-40; S-10 queue | Catat pembayaran | POST /invoices/{invoice}/payments | billing.manage | yes | dialog | PaymentController@store | redirect | attachments, company_bank_accounts, invoices, payment_deductions, payments, projects, users | T-PAY-01, T-PAY-02, T-SEC-01, T-SEC-02 | implemented |
| A-PAY-02 | S-26 Tagihan & Pembayaran | Batalkan pembayaran | POST /payments/{payment}/void | billing.manage | yes | dialog | PaymentVoidController | redirect | attachments, company_bank_accounts, invoices, payment_deductions, payments, projects, users | T-PAY-02, T-KWP-02, T-SEC-01, T-SEC-02 | implemented |
| A-PAY-03 | S-26 Tagihan & Pembayaran | Hapuskan sisa piutang | POST /invoices/{invoice}/write-off | receivables.writeoff | no | dialog | InvoiceWriteOffController | redirect | attachments, company_bank_accounts, invoices, payment_deductions, payments, projects, users | T-PAY-01, T-SEC-01, T-SEC-02 | implemented |
| A-PAY-04 | S-26 Tagihan & Pembayaran | Buat kuitansi pembayaran | POST /payments/{payment}/receipt | billing.manage | yes | — | PaymentReceiptController | redirect | documents, invoices, payments, projects, users | T-KWP-01, T-KWP-02, T-KWP-03, T-KWP-05, T-SEC-01, T-SEC-02 | implemented |
| A-OAR-01 | S-77 Piutang awal | Catat piutang awal | POST /opening-receivables | billing.manage | yes | — | OpeningReceivableController@store | redirect | clients, companies, opening_receivable_balances, opening_receivable_collections, opening_receivables, projects, users | T-OAR-01, T-SEC-01 | implemented |
| A-OAR-02 | S-77 Piutang awal | Batalkan piutang awal | POST /opening-receivables/{openingReceivable}/void | billing.manage | yes | dialog | OpeningReceivableVoidController | redirect | clients, companies, opening_receivable_balances, opening_receivable_collections, opening_receivables, projects, users | T-OAR-01, T-SEC-01, T-SEC-02 | implemented |
| A-OAR-03 | S-77 Piutang awal | Catat pelunasan piutang awal | POST /opening-receivables/{openingReceivable}/collections | billing.manage | yes | dialog | OpeningReceivableCollectionController@store | redirect | clients, companies, company_bank_accounts, opening_receivable_balances, opening_receivable_collections, opening_receivables, payments, projects, users | T-OAR-02, T-SEC-01, T-SEC-02 | implemented |
| A-OAR-04 | S-77 Piutang awal | Batalkan pelunasan piutang awal | POST /opening-receivable-collections/{openingCollection}/void | billing.manage | yes | dialog | OpeningReceivableCollectionVoidController | redirect | clients, companies, company_bank_accounts, opening_receivable_balances, opening_receivable_collections, opening_receivables, payments, projects, users | T-OAR-02, T-SEC-01, T-SEC-02 | implemented |
| A-OAR-05 | S-77 Piutang awal | Piutang awal | GET /opening-receivables | billing.manage | yes | — | OpeningReceivableController@index | inertia page | clients, opening_receivables, projects, users | T-OAR-01, T-LIST-01, T-SEC-01 | implemented |
| A-PUR-01 | S-41 Daftar pembelian; S-29 Biaya & Pembelian | Catat pembelian | POST /purchases | purchases.manage | when toggle.purchases is on | — | PurchaseController@store | redirect | activity_log, companies, products, project_items, projects, purchase_lines, purchases, suppliers, users | T-PUR-01, T-SEC-01 | implemented |
| A-PUR-02 | S-29; S-42 Pembelian | Simpan pembelian | PATCH /purchases/{purchase} | purchases.manage | when toggle.purchases is on | — | PurchaseController@update | redirect | activity_log, companies, documents, products, project_items, projects, purchase_lines, purchases, suppliers, users | T-PUR-01, T-SEC-01, T-SEC-02 | implemented |
| A-PUR-03 | S-42 Pembelian | Tandai dipesan | POST /purchases/{purchase}/ordered | purchases.manage | when toggle.purchases is on | — | PurchaseStatusController@ordered | redirect | activity_log, purchases, users | T-PUR-01, T-SEC-01, T-SEC-02 | implemented |
| A-PUR-04 | S-42 Pembelian | Terima barang | GET /stock/receipts/create | inventory.manage | yes | — | Stock\ReceiptController@create | inertia page | companies, purchases, stock_records, suppliers | T-STK-02, T-SEC-01 | implemented |
| A-PUR-05 | S-42 Pembelian | Catat pembayaran ke supplier | POST /purchases/{purchase}/payments | purchases.manage | when toggle.purchases is on | dialog | PurchasePaymentController@store | redirect | attachments, projects, purchase_balances, purchase_payments, purchases, users | T-PUR-03, T-SEC-01, T-SEC-02 | implemented |
| A-PUR-06 | S-42 Pembelian | Batalkan pembayaran supplier | POST /purchase-payments/{supplierPayment}/void | purchases.manage | when toggle.purchases is on | dialog | PurchasePaymentVoidController | redirect | attachments, projects, purchase_balances, purchase_payments, purchases, users | T-PUR-03, T-SEC-01, T-SEC-02 | implemented |
| A-PUR-07 | S-42 Pembelian | Batalkan pembelian | POST /purchases/{purchase}/cancel | purchases.manage | when toggle.purchases is on | dialog | PurchaseCancellationController | redirect | activity_log, companies, company_signatories, deliveries, documents, invoices, payments, projects, purchases, users | T-PUR-02, T-SEC-01, T-SEC-02 | implemented |
| A-PUR-08 | S-29 Biaya & Pembelian | Catat biaya lain | POST /projects/{project}/costs | purchases.manage | when toggle.purchases is on | — | ProjectCostController@store | redirect | attachments, project_costs, projects, users | T-PUR-03, T-SEC-01, T-SEC-02 | implemented |
| A-PUR-09 | S-29 Biaya & Pembelian | Hapus biaya | DELETE /project-costs/{cost} | purchases.manage | when toggle.purchases is on | dialog | ProjectCostController@destroy | redirect | attachments, project_costs, projects, users | T-PUR-03, T-SEC-01, T-SEC-02 | implemented |
| A-PUR-10 | S-41 Daftar pembelian | Daftar pembelian | GET /purchases | purchases.manage | when toggle.purchases is on | — | PurchaseController@index | inertia page | projects, purchase_payments, purchases, suppliers, users | T-LIST-01, T-SEC-01 | implemented |
| A-PUR-11 | S-42 Pembelian | Buat PO | POST /purchases/{purchase}/po | purchases.manage | when toggle.purchases is on | — | PurchaseOrderDocumentController | redirect | companies, company_signatories, deliveries, documents, invoices, payments, projects, purchases, users | T-PUR-01, T-SEC-01, T-SEC-02 | implemented |
| A-STK-01 | S-45 Terima barang | Simpan penerimaan | POST /stock/receipts | inventory.manage | yes | — | Stock\ReceiptController@store | redirect | companies, products, purchase_lines, purchases, stock_record_lines, stock_records, users | T-STK-02, T-SCAN-02, T-SEC-01 | implemented |
| A-STK-02 | S-48 Riwayat stok | Batalkan {penerimaan atau pengeluaran} | POST /stock/records/{record}/cancel | inventory.manage | yes | dialog | Stock\RecordCancellationController | redirect | companies, products, projects, purchase_lines, purchases, stock_record_lines, stock_records, users | T-STK-02, T-STK-03, T-STK-04, T-SEC-01, T-SEC-02 | implemented |
| A-STK-03 | S-46 Keluarkan barang | Simpan pengeluaran | POST /stock/issues | inventory.manage | yes | — | Stock\IssueController@store | redirect | companies, products, projects, stock_record_lines, stock_records, users | T-STK-03, T-STK-04, T-SCAN-02, T-SEC-01 | implemented |
| A-STK-04 | S-47 Hitung stok | Mulai hitung | POST /stock/counts | inventory.manage | yes | — | Stock\CountController@store | redirect | companies, products, stock_balances, stock_record_lines, stock_records, users | T-STK-05, T-SEC-01 | implemented |
| A-STK-05 | S-47 Hitung stok | Simpan hitungan | PUT /stock/counts/{record}/lines/{product} | inventory.manage | yes | — | Stock\CountLineController@update | json | companies, products, stock_balances, stock_record_lines, stock_records, users | T-STK-05, T-SCAN-02, T-SEC-01, T-SEC-02 | implemented |
| A-STK-06 | S-47 Hitung stok | Posting penyesuaian | POST /stock/counts/{record}/post | inventory.manage | yes | dialog | Stock\CountPostingController | redirect | companies, products, stock_balances, stock_record_lines, stock_records, users | T-STK-05, T-SEC-01, T-SEC-02 | implemented |
| A-STK-07 | S-47 Hitung stok | Hapus hitungan | DELETE /stock/counts/{record} | inventory.manage | yes | dialog | Stock\CountController@destroy | redirect | companies, products, stock_balances, stock_record_lines, stock_records, users | T-STK-05, T-SEC-01, T-SEC-02 | implemented |
| A-STK-08 | S-43 Stok; S-44 Kartu stok; S-48 Riwayat stok | Lihat stok | GET /stock<br>GET /stock/{product}<br>GET /stock/records<br>GET /stock/records/{record} | inventory.manage | yes | — | Stock\BalanceController@index<br>Stock\BalanceController@show<br>Stock\RecordController@index<br>Stock\RecordController@show | inertia page, redirect | companies, products, stock_balances, stock_movements, stock_records, users | T-LIST-01, T-LIST-02, T-STK-01, T-SEC-01, T-SEC-02 | implemented |
| A-STK-09 | S-47 Hitung stok | Tinjau selisih | GET /stock/counts/{record}/review | inventory.manage | yes | — | Stock\CountController@review | inertia page, redirect | companies, products, stock_balances, stock_record_lines, stock_records, users | T-STK-05, T-SEC-01, T-SEC-02 | implemented |
| A-LBL-01 | S-55 Cetak label | Cetak label | GET /labels/print | inventory.manage | yes | — | LabelPrintController | — | products | T-LBL-01, T-SEC-01 | implemented |
| A-LBL-02 | S-53 Barang & Jasa; S-45 result panel | Cetak label | GET /labels | inventory.manage | yes | — | LabelController@create | inertia page | products, stock_record_lines, stock_records | T-LBL-01, T-SEC-01 | implemented |
| A-DASH-01 | S-10 Beranda | Beranda | GET /dashboard | authenticated | yes | — | DashboardController | inertia page | activity_log, companies, company_bank_accounts, company_signatories, company_tax_settings, documents, invoices, opening_receivable_balances, project_items, projects, purchases, stock_balances, users | T-DASH-01, T-DASH-02, T-SEC-01 | implemented |
| A-DASH-02 | Company switcher (sidebar; phone top bar) | Pilih perusahaan | PUT /preferences/company-filter | authenticated | yes | — | CompanyFilterController@update | redirect | companies, users | T-DASH-01, T-SEC-01 | implemented |
| A-RPT-01 | S-60 Laporan | Laporan piutang | GET /reports/receivables | reports.view | when toggle.reports is on | — | Reports\ReceivablesReportController | inertia page | users | T-RPT-01, T-SEC-01 | implemented |
| A-RPT-02 | S-60 Laporan | Laporan penjualan dan uang masuk | GET /reports/sales | reports.view | when toggle.reports is on | — | Reports\SalesReportController | inertia page | users | T-RPT-01, T-SEC-01 | implemented |
| A-RPT-03 | S-60 Laporan | Laporan laba proyek | GET /reports/project-profit | reports.profit | when toggle.profit is on | — | Reports\ProjectProfitReportController | inertia page | users | T-RPT-01, T-SEC-01 | implemented |
| A-RPT-04 | S-60 Laporan | Unduh Excel | GET /reports/{report}/export | reports.view | when toggle.reports is on | — | Reports\ReportExportController | file | users | T-RPT-02, T-SEC-01 | implemented |
| A-RPT-05 | S-60 Laporan | Laporan nilai stok | GET /reports/stock-value | reports.view | when toggle.reports is on | — | Reports\StockValueReportController | inertia page | users | T-RPT-01, T-SEC-01 | implemented |
| A-SRCH-01 | Pencarian cepat (sidebar Cari…, Ctrl+K, phone search button) | Cari | GET /search | authenticated | yes | — | SearchController | json | clients, documents, invoices, products, projects, stock_records, suppliers, users | T-SRCH-01, T-SEC-01 | implemented |
| A-AUD-01 | S-74 Riwayat aktivitas | Riwayat aktivitas | GET /settings/activity | audit.view | no | — | Settings\ActivityController | inertia page | activity_log, attachments, companies, documents, projects, purchases, users | T-AUD-01, T-SEC-01 | implemented |
| A-DEV-01 | S-75 Perangkat ini | Simpan pengaturan perangkat | browser only | authenticated | yes | — | client:deviceSettings.save | — | — | T-SCAN-02 | browser-only |
| A-DEV-02 | S-75 Perangkat ini | Uji pemindai | browser only | authenticated | yes | — | client:scannerTest.run | — | — | T-SCAN-02 | browser-only |
| A-DEV-03 | S-75 Perangkat ini | Cetak label uji | GET /device/test-label | authenticated | yes | — | DeviceTestLabelController | — | products | T-LBL-01, T-SEC-01 | implemented |
| A-BAK-01 | S-76 Backup & Pemulihan | Buat kunci pemulihan | POST /settings/backups/recipients | backups.manage | no | password (in place, 5 min window) | Settings\BackupRecipientController@store | json | activity_log, backup_recipients, users | T-BAK-01, T-BAK-02, T-SEC-01 | implemented |
| A-BAK-02 | S-76 Backup & Pemulihan | Ganti kunci pemulihan | PUT /settings/backups/recipients | backups.manage | no | dialog, password (in place, 5 min window) | Settings\BackupRecipientController@update | json | activity_log, backup_recipients, users | T-BAK-01, T-SEC-01 | implemented |
| A-BAK-03 | S-76 Backup & Pemulihan | Cadangkan sekarang | POST /settings/backups | backups.manage | no | — | Settings\BackupController@store | json | backup_packages, backup_recipients, ops_requests | T-BAK-01, T-BAK-02, T-BAK-06, T-SEC-01 | implemented |
| A-BAK-04 | S-76 Backup & Pemulihan | Simpan ke penyimpanan eksternal | POST /settings/backups/{backup}/downloads | backups.manage | no | password (in place, 5 min window) | Settings\BackupDownloadController@store | json | activity_log, backup_downloads, backup_packages, users | T-BAK-01, T-BAK-07, T-SEC-01 | implemented |
| A-BAK-05 | S-76 Backup & Pemulihan | Unduh file cadangan | GET /settings/backups/{backup}/download | backups.manage | no | — | Settings\BackupDownloadController@show | file | activity_log, backup_downloads, backup_packages, users | T-BAK-01, T-SEC-01 | implemented |
| A-BAK-06 | S-76 Backup & Pemulihan | Catat salinan eksternal | POST /settings/backups/{backup}/copy | backups.manage | no | — | Settings\BackupCopyController@store | json | activity_log, backup_packages, users | T-BAK-07, T-SEC-01 | implemented |
| A-BAK-07 | S-76 Backup & Pemulihan | File ini tersimpan di flashdisk, SSD atau HDD eksternal | POST /settings/backups/{backup}/copy/confirm | backups.manage | no | — | Settings\BackupCopyController@confirm | json | activity_log, backup_packages, users | T-BAK-07, T-SEC-01 | implemented |
| A-BAK-08 | S-76 Backup & Pemulihan | Periksa file cadangan | browser only | backups.manage | no | — | client:backupFile.check | — | — | T-BAK-07 | browser-only |
| A-BAK-09 | S-76 Backup & Pemulihan | Mulai unggah cadangan | POST /settings/backups/uploads | backups.manage | no | password (in place, 5 min window) | Settings\BackupUploadController@store | json | — | T-BAK-04, T-BAK-05, T-SEC-01 | implemented |
| A-BAK-10 | S-76 Backup & Pemulihan | Kirim potongan cadangan | PUT /settings/backups/uploads/{upload}/chunks/{index} | backups.manage | no | — | Settings\BackupUploadController@chunk | json | — | T-BAK-04, T-SEC-01 | implemented |
| A-BAK-11 | S-76 Backup & Pemulihan | Selesaikan unggahan | POST /settings/backups/uploads/{upload}/complete | backups.manage | no | — | Settings\BackupUploadController@complete | json | — | T-BAK-04, T-SEC-01 | implemented |
| A-BAK-12 | S-76 Backup & Pemulihan | Batalkan unggahan | DELETE /settings/backups/uploads/{upload} | backups.manage | no | — | Settings\BackupUploadController@destroy | json | — | T-BAK-04, T-SEC-01 | implemented |
| A-BAK-13 | S-76 Backup & Pemulihan | Periksa cadangan untuk pemulihan | POST /settings/backups/uploads/{upload}/check | backups.manage | no | password (in place, 5 min window) | Settings\BackupUploadController@check | json | backup_recipients | T-BAK-03, T-BAK-04, T-SEC-01 | implemented |
| A-BAK-14 | S-76 Backup & Pemulihan | Pulihkan dari cadangan | POST /settings/backups/recoveries | backups.manage | no | dialog, password (in place, 5 min window) | Settings\RecoveryController@store | json | activity_log, users | T-BAK-04, T-BAK-05, T-BAK-06, T-SEC-01 | implemented |
| A-BAK-15 | S-76 Backup & Pemulihan | Tutup pemulihan | POST /settings/backups/recoveries/{recovery}/close | backups.manage | no | dialog | Settings\RecoveryController@close | json | ops_requests, users | T-BAK-04, T-SEC-01 | implemented |

<!-- capability-matrix:end -->
