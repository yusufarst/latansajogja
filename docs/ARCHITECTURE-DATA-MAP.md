# Architecture and data map

This document owns the **map** for a new agent: how a request travels from a page to the database, which module owns which table, the state machines and the main journeys, as Mermaid diagrams with a source index. It owns no requirement. The design decisions live in [02-ARCHITECTURE](02-ARCHITECTURE.md), the documents and numbering in [09-DOCUMENTS](09-DOCUMENTS.md), data protection, backup and recovery in [10-DATA-PROTECTION](10-DATA-PROTECTION.md), the actions in [`contracts/actions.json`](../contracts/actions.json) and their audit in [BACKEND-CAPABILITY-MATRIX](BACKEND-CAPABILITY-MATRIX.md). Where this map and those differ, they win and this map is the bug.

The diagrams are drawn from the code and the database as of the commit that adds this file: the table relations come from the foreign keys of a migrated database, the states from the `check` constraints of the migrations.

## 1. Request pipeline

```mermaid
flowchart LR
    B["Browser<br/>React 19 page<br/>resources/js/pages/*"] -- "Inertia visit / form<br/>Wayfinder helpers" --> R["routes/*.php"]
    R --> M1["RequestId → SecurityHeaders →<br/>RecoveryMaintenance"]
    M1 --> M2["session · CSRF · auth"]
    M2 --> M3["EnsureActiveUser → EnsurePasswordChanged →<br/>EnsureOwnerTwoFactor → CompanyScope"]
    M3 --> M4["route middleware<br/>can:capability · password.confirm ·<br/>password.recent:300 · throttle"]
    M4 --> C["Controller<br/>app/Http/Controllers<br/>FormRequest validation<br/>scoped route binding (404)"]
    C --> D["Domain service<br/>app/Domain/*"]
    D --> T["Tx::run<br/>lock_timeout 5 s · statement 15 s ·<br/>retry on deadlock (3)"]
    T --> P[("PostgreSQL 18")]
    D --> F[("File volume<br/>attachments · PDFs · photos")]
    C -- "Inertia props / redirect /<br/>JSON / file" --> B
```

- Middleware order: `bootstrap/app.php` (COMMON-STANDARD §3.6, [02 §5](02-ARCHITECTURE.md#5-requests-and-authorization)).
- `CompanyScope` resolves the user's companies; route-model binding answers 404 for a record outside them, before any capability check (T-SEC-02).
- `RecoveryMaintenance` reads a file on the backups volume, never the database, so it can answer while a recovery swaps the database.
- Write transactions: `app/Support/Tx.php` ([02 §9](02-ARCHITECTURE.md#9-concurrency-and-idempotency)). Idempotency by `client_uuid`, optimistic versions (409), deterministic lock order.

## 2. Modules and the tables they own

| Module (source) | Owns (writes) | Reads |
| --- | --- | --- |
| Companies and users (`Http/Controllers/Settings`, `Models/Company`, `Models/User`) | `companies`, `company_bank_accounts`, `company_signatories`, `company_tax_settings`, `company_user`, `users`, `sessions` | — |
| Master data (`ClientController`, `SupplierController`, `ProductController`, `Support/ProductPhotos`) | `clients`, `client_units`, `client_contacts`, `suppliers`, `products`, `product_barcodes` | — |
| Projects (`Domain/Projects`) | `projects`, `project_items` | master data |
| Attachments (`Domain/Attachments`) | `attachments` | projects |
| Documents and numbering (`Domain/Documents`, `Domain/Numbering`) | `documents`, `document_issues`, `document_deliveries`, `number_sequences` | projects, deliveries, invoices, purchases |
| Deliveries (`Domain/Deliveries`) | `deliveries`, `delivery_lines`, `delivery_returns`, `delivery_return_lines` | project items; writes stock movements through `Domain/Stock` |
| Billing (`Domain/Billing`) | `invoices`, `invoice_lines`, `invoice_deliveries`, `payments`, `payment_deductions` | projects, deliveries |
| Purchases (`Domain/Purchases`) | `purchases`, `purchase_lines` | suppliers, products, project items |
| Stock (`Domain/Stock`) | `stock_records`, `stock_record_lines`, `stock_movements`, `stock_balances` | products, purchases |
| Dashboard (`Domain/Dashboard`) | — (read only) | all of the above ([DASHBOARD-DATA-CONTRACTS](DASHBOARD-DATA-CONTRACTS.md)) |
| Activity (`Support/Activity`) | `activity_log` | — |
| Backup and recovery (`app/Backup`) | `backup_packages`, `backup_downloads`, `backup_recipients`, `ops_requests`, `system_runs` | the whole database and file volume |

Schema size on a migrated database: 40 application tables (plus Laravel's `migrations`, `cache`, `cache_locks` and `sessions`), 148 indexes, 112 check constraints and 33 triggers (17 migrations in `database/migrations`). Every money column is an integer (rupiah); quantities are `numeric` with up to 3 decimals.

## 3. Core relations

Company-owned child rows carry their project's company: most foreign keys to `projects` are composite `(company_id, project_id)`, so a row can never point to another company's project.

```mermaid
erDiagram
    companies ||--o{ projects : issues
    companies ||--o{ company_bank_accounts : has
    companies ||--o{ company_signatories : has
    companies ||--o{ company_tax_settings : has
    companies ||--o{ number_sequences : numbers
    clients ||--o{ client_units : has
    clients ||--o{ client_contacts : has
    clients ||--o{ projects : orders
    projects ||--o{ project_items : contains
    products ||--o{ project_items : "catalogue item"
    products ||--o{ product_barcodes : has
    projects ||--o{ documents : "facts for"
    documents ||--o{ documents : "revision parent"
    documents ||--o{ document_issues : "number issued"
    projects ||--o{ deliveries : ships
    deliveries ||--o{ delivery_lines : contains
    project_items ||--o{ delivery_lines : delivered
    deliveries ||--o{ delivery_returns : "returned by"
    delivery_returns ||--o{ delivery_return_lines : contains
    deliveries ||--o{ document_deliveries : "covered by"
    documents ||--o{ document_deliveries : covers
    projects ||--o{ invoices : bills
    invoices ||--o{ invoice_lines : contains
    invoices ||--o{ invoice_deliveries : "bills delivery"
    invoices ||--o{ payments : "paid by"
    payments ||--o{ payment_deductions : "deducted by"
    suppliers ||--o{ purchases : supplies
    purchases ||--o{ purchase_lines : contains
    purchases ||--o{ stock_records : "received by"
    stock_records ||--o{ stock_record_lines : contains
    products ||--o{ stock_balances : "balance per company"
    stock_record_lines ||--o{ stock_movements : moves
    delivery_lines ||--o{ stock_movements : moves
    delivery_return_lines ||--o{ stock_movements : moves
    stock_movements ||--o| stock_movements : reverses
    projects ||--o{ attachments : stores
```

## 4. State machines

From the `check` constraints of the migrations; the transitions are enforced by the domain services and, for finals, by triggers.

```mermaid
stateDiagram-v2
    direction LR
    state "Project (projects.status)" as P {
        [*] --> quotation
        quotation --> active : client order recorded
        active --> completed : all completion checks pass
        active --> completed_with_note : owner override with note
        completed --> active : reopen
        completed_with_note --> active : reopen
        quotation --> cancelled : reason, no active payment or final invoice
        active --> cancelled : reason, no active payment or final invoice
    }
```

```mermaid
stateDiagram-v2
    direction LR
    state "Document (documents.status)" as D {
        [*] --> draft
        draft --> final : finalize (number, snapshot, PDF)
        final --> revised : a revision is finalized
        final --> void : void with reason
    }
    state "Invoice (invoices.status)" as I {
        [*] --> i_draft
        i_draft --> i_final : finalize
        i_final --> i_void : void with reason
    }
    state "Payment (payments.status)" as Y {
        [*] --> y_active
        y_active --> y_void : void with reason
    }
```

```mermaid
stateDiagram-v2
    direction LR
    state "Delivery of goods (deliveries.status, kind goods)" as L {
        [*] --> l_draft
        l_draft --> sent : Surat Jalan final, stock out
        sent --> received : receipt recorded
        sent --> l_cancelled : cancel (SJ void, stock back)
    }
    state "Service handover (deliveries.status, kind service)" as H {
        [*] --> h_draft
        h_draft --> h_received : handover recorded
        h_received --> h_cancelled : cancel when no final document uses it
    }
    state "Purchase (purchases.status)" as U {
        [*] --> u_draft
        u_draft --> ordered : PO final
        ordered --> partially_received : receipt
        partially_received --> u_received : receipt
        ordered --> u_received : receipt
        u_draft --> u_cancelled : reason
        ordered --> u_cancelled : reason, PO voided
    }
    state "Stock record (stock_records.status)" as S {
        [*] --> s_draft : count in progress
        s_draft --> posted
        [*] --> posted : receipt / issue
        posted --> s_cancelled : cancel with reason (reversing movements)
    }
```

Prefixes (`i_`, `y_`, `l_`, `h_`, `u_`, `s_`) only keep the state names apart in one diagram; the stored values have no prefix. A final row is never edited: revisions and voids carry a reason, and numbers are never reused ([09](09-DOCUMENTS.md), BR rules in [01](01-PRODUCT.md)).

## 5. Main journey: project to documents, delivery, billing and payment

```mermaid
flowchart TD
    A["Proyek baru (S-21)<br/>company, client, title"] --> B["Barang & Harga (S-23)<br/>project_items"]
    B --> C["Penawaran (PNW draft → final)"]
    C -->|client orders| D["Pesanan: project active"]
    D --> E{"Goods or services?"}
    E -->|goods| F["Pengiriman (S-25): delivery draft"]
    F --> G["Surat Jalan final<br/>delivery sent · stock_movements out"]
    G --> H["Receipt recorded<br/>delivery received · BAPB / BAST"]
    E -->|services| I["Serah terima: BAST"]
    H --> J["Tagihan (S-26): invoice<br/>full · termin · per delivery · nota"]
    I --> J
    J --> K["INV / NOTA final · SPP"]
    K --> L["Payment recorded (A-PAY-*)<br/>deductions · KW + LKW"]
    L --> M{"All completion checks pass?"}
    M -->|yes| N["Selesai: completed"]
    M -->|owner override| O["completed_with_note"]
    G -.->|cancel with reason| P["SJ void · stock back"]
    K -.->|void with reason| Q["number kept, never reused"]
```

## 6. Purchasing and stock

```mermaid
flowchart LR
    S["Catat pembelian (S-42)<br/>purchase draft"] --> PO["PO final<br/>purchase ordered"]
    PO --> R["Terima barang (S-45)<br/>stock_record receipt posted"]
    R --> MV["stock_movements in<br/>stock_balances qty + value<br/>(moving average, BR-102)"]
    MV --> ST["purchase partially_received / received"]
    X["Keluarkan barang (S-46)<br/>manual issue with reason"] --> MO["stock_movements out"]
    CNT["Hitung stok (S-47)<br/>count draft"] --> PC{"Difference?"}
    PC -->|none| POST["count posted"]
    PC -->|yes, inventory.adjust| ADJ["count posted with adjustment movements"]
    R -.->|cancel with reason| REV["reversing movements"]
```

## 7. Sign-in, 2FA and session

```mermaid
flowchart TD
    L["Masuk (S-01)<br/>email + password<br/>5 tries / min"] --> A{"Account active?"}
    A -->|no| X["Akun dinonaktifkan"]
    A -->|yes| T{"2FA enabled?"}
    T -->|yes| C["Verifikasi dua langkah (S-02)<br/>TOTP or recovery code"]
    T -->|no| W{"Temporary password?"}
    C --> W
    W -->|yes| N["Buat kata sandi baru (S-03)"]
    W -->|no| O{"Owner without 2FA?"}
    N --> O
    O -->|yes| E["Mandatory 2FA setup"]
    O -->|no| H["Beranda (S-10)"]
    E --> H
    H --> PC["Pengguna / Perusahaan:<br/>password confirmation (15 min)"]
    H --> BK["Backup key, download, restore:<br/>password in place (5 min)"]
```

## 8. Navigation per role

```mermaid
flowchart LR
    subgraph Sidebar
        BER[Beranda]
        subgraph Proyek
            PB["Proyek baru (dialog)"]
            SP[Semua proyek]
            DOK[Dokumen]
        end
        TAG[Tagihan]
        PEM["Pembelian (purchases.manage)"]
        STK["Stok (inventory.manage)"]
        subgraph Data
            KL[Klien]
            SU[Supplier]
            BJ["Barang & Jasa"]
        end
    end
    subgraph "Account menu"
        PRO["Profil & keamanan"]
        DEV["Perangkat ini"]
        CO["Perusahaan (owner)"]
        US["Pengguna (owner)"]
        BAK["Backup & Pemulihan (owner)"]
        OUT[Keluar]
    end
```

- **Owner** sees everything, for every company.
- **Admin Operasional** sees the sidebar for the companies granted to them. *Pembelian* needs `toggle.purchases`, which is on by default. *Stok* is in the base capabilities. The three owner entries of the account menu are absent.
- An admin with no granted company sees only *Profil & keamanan*.
- Phone bottom bar: Beranda · Proyek · Tagihan · Stok · Menu.
- The source is `resources/js/lib/navigation.ts`; the matrix records every entry ([BACKEND-CAPABILITY-MATRIX §4.2](BACKEND-CAPABILITY-MATRIX.md)).

## 9. Numbering lifecycle

```mermaid
flowchart LR
    DR["Draft (no number)"] -->|finalize| NG["NumberingGuard::check<br/>locked when the file guard is above<br/>the highest number in the database"]
    NG --> NS["document_number_seq<br/>one app-wide sequence, drawn<br/>inside the finalize transaction"]
    NS --> DI["LJ/{company}/{code}/{year}/{sequence}<br/>document_issues + snapshot + hash"]
    DI --> RG["NumberingGuard::raise<br/>(after commit, never lowered)"]
    DI -->|revise| RV["same number + (Revisi n);<br/>previous final → revised"]
    DI -->|void| VD["void with reason;<br/>number kept, never reused"]
```

- After a recovery, every number sequence and every id sequence is raised to at least the value it had before. A number or id that was already issued is therefore never issued again ([10 §10.1](10-DATA-PROTECTION.md#101-numbering-after-a-restore), LJ-017).
- The guard file on the file volume holds the highest sequence ever issued. When a database restored behind it registers a lower number, finalizing stops until reconciliation ([02 §6.6](02-ARCHITECTURE.md#66-numbering-guard-and-reconciliation)).
- Internal record numbers (projects `C001-2026-014`, stock records `TB-C001-2026-0007`) are gapless per company, code and year in `number_sequences` (except the gap a recovery leaves for numbers lost with an older package, JOGJA-GAP-027) (`app/Domain/Numbering/RecordNumber.php`); document numbers never use it.

## 10. Backup and recovery

```mermaid
flowchart LR
    acc[accepted] --> pre[preflight] --> mnt[maintenance] --> drn[drain] --> fen["fence<br/>CONNECT revoked,<br/>other sessions ended"]
    fen --> sb[safety_backup] --> rdb[restore_db] --> rf[restore_files] --> val[validate] --> num["numbering<br/>+ id sequences"]
    num --> fl[files_link] --> cut[cutover_db] --> gd[guard] --> ver[verify] --> fin[finish]
    val -.->|"failure before cutover"| undo["undo: renames back,<br/>CONNECT given back,<br/>maintenance lifted"]
```

- Phases are listed in `app/Backup/Recovery/RecoveryRunner.php`. Each phase has a fault hook (`Faults::check('recovery.<phase>')`) that the T-BAK-05 tests use.
- Packages are encrypted and read back before they are marked *Terverifikasi*. The schedule, retention and roles are in [10 §6–§10](10-DATA-PROTECTION.md).
- Database identities are owner (no login), migrator, app, backup and recovery (`database/sql/roles.sql`).

## 11. Source index

| Topic | Source | Tests |
| --- | --- | --- |
| Routes | `routes/web.php`, `routes/{projects,documents,deliveries,billing,purchases,stock,masterdata,settings}.php` | T-SEC-01, T-CAP-01 |
| Middleware | `bootstrap/app.php`, `app/Http/Middleware/*` | T-SEC-01…03, T-AUTH-* |
| Capabilities | `app/Enums/Capability.php`, `contracts/permissions.json` | T-SEC-01 |
| Company scope | `app/Http/Middleware/CompanyScope.php`, `app/Support/CompanyFilter.php`, scoped bindings | T-SEC-02 |
| Transactions | `app/Support/Tx.php` | `tests/Concurrency/*` |
| Projects | `app/Domain/Projects/*` (`ProjectLifecycle`, `CompletionChecks`, `NextStep`) | T-PRJ-* |
| Documents | `app/Domain/Documents/*` (`FinalizeDocument`, `SnapshotBuilder`, `DocumentPdf`) | T-DOC-* |
| Numbering | `app/Domain/Numbering/*` | T-NUM-*, T-BAK-04 |
| Deliveries | `app/Domain/Deliveries/*` | T-DLV-* |
| Billing | `app/Domain/Billing/*` | T-INV-*, T-PAY-* |
| Purchases | `app/Domain/Purchases/PurchaseWriter.php` | T-PUR-* |
| Stock | `app/Domain/Stock/*` (`StockLedger`, `Valuation`, `Counting`) | T-STK-* |
| Money and tax | `app/Domain/Money/*` | `tests/Unit/Money/*`, T-ITEM-*, T-INV-* |
| Dashboard | `app/Domain/Dashboard/*`, `app/Http/Controllers/DashboardController.php` | T-DASH-01, T-DASH-02 |
| Backup and recovery | `app/Backup/*`, `app/Backup/Recovery/*` | T-BAK-01…07 |
| Data protection | `app/Support/DataProtection.php`, `database/sql/roles.sql` | T-DP-* |
| Frontend entry points | `resources/js/app.tsx`, `resources/js/pages/*`, `resources/js/lib/navigation.ts`, `resources/js/lib/actions.ts` (generated) | Vitest `tests/js`, Playwright `tests/e2e` |
