# Latansa Jogja

*Aplikasi internal untuk mengelola pekerjaan beberapa perusahaan, stok barang dan dokumen usaha dari data yang diisi sekali.*

Latansa Jogja is an internal web app for one owner and a few administrative and warehouse staff who run several legal companies (CV/PT). Each job is a **project**: company, client, items, prices and shared facts are entered once, and every related document — quotation, delivery note, handover and inspection reports, invoice, receipt, payment request, purchase order — is generated from that data, frozen with a permanent number when finalized and downloadable as one package. Deliveries, invoices, payments and deductions are recorded as facts, so receivables are always clear, and goods are received, delivered and counted with an ordinary USB or Bluetooth barcode scanner, so each company's stock follows from the same records. Every journey works on a phone first.

**Status:** planning approved by the owner on 2026-12-05, together with the visual direction of the private interactive preview ([08 PRE-0, PRE-2](docs/08-EXECUTION.md#2-before-day-1)). The DesainPakeAI prototype is reference only ([04 §14](docs/04-UI-UX.md#14-desainpakeai-briefs)). The build follows [docs/08-EXECUTION.md](docs/08-EXECUTION.md), slice by slice.

**Conforms to COMMON-STANDARD 1.9.0** — the shared baseline of the Latansa apps, kept in the [Kasir Latansa repository](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md). Latansa Jogja's registered extensions are summarized in [02-ARCHITECTURE §10](docs/02-ARCHITECTURE.md#10-shared-platform-with-kasir-latansa).

## Documentation

Each requirement lives in exactly one document; the first lines of every document say what it owns.

| Document | Owns |
| --- | --- |
| [01 Product](docs/01-PRODUCT.md) | Scope, legacy feature decisions, business rules, financial figures, decisions, open owner questions |
| [02 Architecture](docs/02-ARCHITECTURE.md) | Use of the shared stack, alternatives, code structure, document engine, stock ledger, concurrency, configuration, resource budget |
| [03 Database](docs/03-DATABASE.md) | Schema, constraints, triggers, migration audit, retention |
| [04 UI/UX](docs/04-UI-UX.md) | Users, journeys, screens, phone-first wireframes, scanner rules, copy, accessibility |
| [05 Flows](docs/05-FLOWS.md) | Sitemap, flows, state machines, next-step rules, page → action map |
| [06 Tests and security](docs/06-TEST-SECURITY.md) | Test scenarios, device checks, UX validation, privacy, security verification, release gate, UAT |
| [07 Deployment](docs/07-DEPLOYMENT.md) | Boundaries, release pipeline, one-time setup, backups, rollback, go-live, Hostinger Agent prompt |
| [08 Execution](docs/08-EXECUTION.md) | Build slices, checkpoints, scope-cut ladder, acceptance criteria, progress log, bootstrap prompt |
| [09 Documents](docs/09-DOCUMENTS.md) | Document catalog, fields, dependencies, snapshots, templates |
| [`contracts/actions.json`](contracts/actions.json) | Every user-visible action, the page and route registry, shortcuts and error codes |
| [`contracts/permissions.json`](contracts/permissions.json) | Roles, capabilities, toggles, company scope |

## Stack in brief

The shared stack of COMMON-STANDARD §2: Laravel 13 on PHP 8.4 with the React starter kit (Inertia, React, TypeScript, Tailwind CSS, shadcn/ui, Fortify), Inter, PostgreSQL 18; plus dompdf for PDF documents and pdf.js for in-app previews. Images are built by GitHub Actions and deployed by digest through a release pull request on the existing Coolify. Details: [02-ARCHITECTURE](docs/02-ARCHITECTURE.md).

## Working in this repository

- Rules for people and coding agents: [AGENTS.md](AGENTS.md).
- Never commit secrets, real client or staff data, real documents, financial records, logs, backups or host details. Tests and examples use synthetic data only.
- Security problems: report privately to the owner through GitHub's private vulnerability reporting, never in a public issue.

## Licence

No licence is granted: all rights reserved (pending owner decision Q-14).
