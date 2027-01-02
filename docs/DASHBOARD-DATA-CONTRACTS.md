# Dashboard data contracts

This document owns the data contract of Beranda (`GET /dashboard`, A-DASH-01): the period and date-range rules, every page prop, its source and its invariants. The page layout is owned by [04-UI-UX §8.2](04-UI-UX.md#82-beranda) and, from R2, by the frontend overhaul; the financial definitions by [01-PRODUCT §6](01-PRODUCT.md#6-financial-figures). The machine-readable shape is [`contracts/dashboard.schema.json`](../contracts/dashboard.schema.json), with examples in [`docs/examples/`](examples/). Test: T-DASH-02 (and T-DASH-01 for the figures themselves).

An HTML visit loads the authenticated project workspace and its scoped report panel. An Inertia request to the same route (`X-Inertia: true`) returns the full dashboard data described below. Both use the same session, company grants and financial sources. Each request has its own limit of 80 queries for the default, yearly and custom two-year ranges. Neither response needs both projections. Personal visual approval remains outstanding.

## 1. Rules every consumer must keep

- **Money is integer rupiah.** Never divide, round or format on the server side of the contract; the UI formats `Rp 1.234.567`.
- **Figures are never mixed** (BR-08): *Nilai ditagih* (invoiced, by first issue date) is not *Uang masuk* (cash received, by payment date), and neither is revenue or profit. No prop adds them together.
- **Business dates** are `YYYY-MM-DD` in Asia/Jakarta (WIB, UTC+7, no DST). The UI shows them as `DD-MM-YYYY`. A period is inclusive at both ends.
- **Timestamps** (`changed_at`, `activity[].at`) are ISO 8601 with offset, stored in UTC. Server queries on timestamps use the half-open interval `[startsAt, endsBefore)` where both instants are the start of a WIB day.
- **Scope:** every number is limited to the companies the user may see, then narrowed by the company filter (A-DASH-02). A company out of scope never appears, not even as zero.
- **Roles:** the Owner receives the `owner` composition; every other role receives `admin` and never any owner key (`period`, `figures`, `series`, `aging`, `orders`, `procurement`, `inventory`, `chart`, `per_company`, `checklist`), whatever the query string.
- **Sums hold by construction:** `per_company` rows add up to the strip; `series` buckets add up to `figures.invoiced` and `figures.collected` for both periods; `aging.buckets` add up to `figures.receivable.amount`, and all but `belum_jatuh_tempo` add up to `figures.receivable.overdue`.

## 2. Period and date range

Query string (owner only): `?periode=<key>`, plus `dari` and `sampai` for `kustom`. The default and every fallback is `bulan`. An unknown key is silently `bulan`, like every list filter.

| Key | Label | Range (today = T) | Comparison |
|---|---|---|---|
| `hari_ini` | Hari ini | T … T | the day before |
| `kemarin` | Kemarin | T−1 … T−1 | the day before that |
| `7_hari` | 7 hari terakhir | T−6 … T | the 7 days before |
| `30_hari` | 30 hari terakhir | T−29 … T | the 30 days before |
| `bulan` | Bulan ini | 1st of month … T | same span one calendar month back (no overflow: 31 Mar → 28/29 Feb) |
| `bulan_lalu` | Bulan lalu | whole previous month | the whole month before it |
| `kuartal` | Kuartal ini | 1st of quarter … T | same span three calendar months back |
| `tahun` | Tahun ini | 1 Jan … T | same span one year back |
| `tahun_lalu` | Tahun lalu | whole previous year | the whole year before it |
| `kustom` | Rentang tanggal | `dari` … `sampai` | the window of the same number of days ending the day before `dari` |

Custom range validation, in order; the first failure wins and the page falls back to `bulan` with `period.error` set and `period.requested = {from, to}` echoing the raw input:

| Condition | `period.error` |
|---|---|
| missing, not `YYYY-MM-DD`, impossible date (2026-02-30), or an array | Isi tanggal awal dan tanggal akhir yang valid. |
| `dari` after `sampai` | Tanggal awal tidak boleh setelah tanggal akhir. |
| `sampai` after today (WIB) | Tanggal akhir tidak boleh setelah hari ini. |
| `dari` before 2000-01-01 | Tanggal awal paling awal 01-01-2000. |
| more than 731 days, both ends counted | Rentang paling panjang 731 hari (2 tahun). |

`period.bounds = {min: "2000-01-01", max: <today>, max_days: 731}` tells a picker the limits so it can prevent the errors instead of showing them. A one-day range is valid. The UI must send ISO dates even though it displays `DD-MM-YYYY` (owner REV-12: the browser's native `mm/dd/yyyy` picker is not acceptable).

Granularity of `series`: `day` up to 31 days, `week` (ISO, Monday first, clipped to the range) up to 92 days, else `month` (clipped). The previous period uses the same granularity; its bucket count may differ (e.g. `bulan` on 31 March vs February), so align by index or by relative day, not by date.

## 3. Owner composition

| Prop | Shape (see schema) | Source and meaning |
|---|---|---|
| `scope` | `{all, count, company|null}` | companies in scope and the active filter |
| `period` | `{options, presets, bounds, key, label, from, to, previous_from, previous_to, days, granularity, error, requested}` | §2. `options` is the three-preset subset the current toolbar shows; `presets` is the full list |
| `figures.running` | `{count, value, baseline_count, baseline_value, href}` | projects *Berjalan* today with live *Nilai proyek* (tax mode applied); baseline = position at the start of `from` |
| `figures.invoiced` | `{amount, previous, href}` | Σ totals of final, non-void invoices whose Invoice/Nota was **first** issued in the range (revisions do not add) |
| `figures.collected` | `{amount, previous, href}` | Σ cash of active payments by `received_date`; deductions excluded |
| `figures.receivable` | `{amount, overdue, overdue_count, baseline, href, overdue_href}` | `invoice_balances` view: billed final invoices' remaining today; overdue = due date before today; baseline = position at the start of `from` |
| `series` | `{granularity, current[], previous[]}`; bucket `{from, to, invoiced, collected, open}` | same sources as `figures.invoiced/collected`; `open` = bucket reaches today or later |
| `aging` | `{buckets[], total}`; bucket `{key, label, count, amount, href}` | keys `belum_jatuh_tempo`, `1_30`, `31_60`, `61_90`, `lebih_90` days past due today; an invoice without a due date is not yet due |
| `orders` | `{count, value, href}` | projects whose client order was recorded in the range (timestamp, half-open WIB), not cancelled, with live *Nilai proyek* |
| `procurement` | `{open_count, open_value, ordered_count, ordered_value, href}` | purchases `ordered`/`partially_received` today (waiting for goods); purchases with `order_date` in the range (not draft or cancelled). Totals include PPN where the PO has it |
| `inventory` | `{value, on_hand, negative, cost_incomplete, href}` | `stock_balances` today: Σ value of products with quantity > 0 (moving average, BR-102), their count, products below zero, products flagged *HPP belum lengkap* |
| `attention` | `[{key, text, count, amount|null, href|null}]` | only lines with something behind them: `overdue`, `ready_to_bill`, `blocked_by_stock`, `counts_waiting`, `cost_incomplete`, backup and scheduled-run failures |
| `follow_up` | `{count, rows[≤5], href}` | running projects needing action, oldest change first |
| `chart` | `{year, months[12]}` | invoiced vs collected per calendar month of the current year (kept for the current page; `series` supersedes it for new designs) |
| `stages` | `[{key, label, count}]` | open projects by the stage of their next step (`items`, `order`, `deliveries`, `billing`, `documents`, `completion`) — the "stages / missing documents" view |
| `activity` | `[{id, at, user_name, label, reason, project_number, href}]` | latest 8 log entries in scope |
| `per_company` | rows with `running, running_value, invoiced, collected, receivable, overdue, ordered, ordered_value, open_purchases, open_purchase_value, stock_value, href` | only when more than one company is in view; empty array otherwise |
| `checklist` | `[{id, code, name, done, steps[5]}]` | setup steps per company until complete |
| `empty` | boolean | no project at all in scope (first-run state) |

**Not provided, by design:** expenses, margins and profit. Project costs and the profit report are later slices (A-RPT-03, `/project-costs` pending in `tests/contract-pending.json`), so any margin figure would be invented. Receivable trend per bucket is not provided either (it needs a position query per bucket); use `figures.receivable.baseline` for the comparison.

## 4. Admin composition

| Prop | Shape | Meaning |
|---|---|---|
| `queue` | `{total, strip[], groups[]}` | *Pekerjaan*: groups `overdue`, `ready_to_bill`, `documents`, `goods_pending`, `unconfirmed`, `counts_waiting`, … by the next-step rules; rows `{key, project_id|null, title, detail, step, button|null, href}`. A row never runs a POST: `button.href` is always a page |
| `running`, `running_count`, `running_href` | rows like `follow_up.rows`, plus `value` only with `reports.view` | projects *Berjalan* by last change |
| `money` | `{receivable, overdue, unbilled, href}` or `null` | only with `reports.view` |
| `can_create` | boolean | `projects.manage` |
| `empty` | boolean | first-run state |

## 5. Performance and errors

- Every figure is one grouped query per source, bounded by company and date; the series is two grouped queries whatever the bucket count. The query count of the owner page is bounded (≤ 80 with the test fixture) and does not grow with the range (T-DASH-02).
- No polling: the page reloads its data only on navigation, the period choice or the company filter. A partial reload (`only: [...]`) is safe for any prop above.
- A failed load uses the standard retry state (*Gagal memuat data. Coba lagi.*). A refused range is not an error response: the page renders with `period.error`.

## 6. Example

```jsonc
// GET /dashboard?periode=kustom&dari=2026-05-05&sampai=2026-05-10 (excerpt)
"period": { "key": "kustom", "label": "Rentang tanggal", "from": "2026-05-05", "to": "2026-05-10",
            "previous_from": "2026-04-29", "previous_to": "2026-05-04", "days": 6, "granularity": "day",
            "error": null, "requested": null, "bounds": { "min": "2000-01-01", "max": "2026-06-10", "max_days": 731 } },
"series": { "granularity": "day", "current": [ { "from": "2026-05-05", "to": "2026-05-05", "invoiced": 5600000, "collected": 0, "open": false }, … ] }
```

Full examples: [`dashboard-owner.example.json`](examples/dashboard-owner.example.json), [`dashboard-admin.example.json`](examples/dashboard-admin.example.json). Both are validated against the schema by T-DASH-02, so they cannot drift.
