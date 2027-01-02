# 09 — Documents: catalog, fields and dependencies

## Issuance and company configuration · 2027-01-02

The existing six-digit LJ format remains the default. The Owner may version a company-wide rule or a per-type override. Use the closed components for company, type, year, month and ordinal. Annual resets include the year. The shared series includes the type. Every rule includes company and ordinal. Preview values are illustrative. A draft gets no official number. The server draws a technical sequence only after readiness checks, locks the configured counter, checks the printed value and records the issuance. The database index also rejects a duplicate root. Revisions retain the parent number. The Kuitansi and its generated Lampiran Kuitansi keep the same number under the existing KW/LKW rule. The shared-number default does not settle the outstanding Q-18 business confirmation.

Versioned templates support A4 orientation, text, declared fields and a restricted set of totals and percentage calculations. No arbitrary script or purchase-cost variable is accepted. Preview uses a permitted draft of the same company and type. Without a draft the editor shows an outline. A changed template requires the affected draft to be reviewed and saved before issuance. Later changes cannot mutate an issued snapshot or its official PDF.

Signed PDF and image uploads retain edition, uploader, time, file digest and position. Replacement requires a reason and the current previous file. Download checks both document permission and edition. Separate received papers and tax evidence retain their own business references.

Status: PROPOSED for owner review · Updated: 2026-12-04 (permanent number format and codes; pre-payment Kuitansi line; a commercial invoice is never a tax invoice; directive date formats)

This document owns: the document types, what each prints and needs, numbering codes, versions and cascades, the field dictionary, the dependency matrix, pack presets, snapshot contents and template authoring rules. It is the one additional file the master prompt allows "with clear need": documents are the core of the product and its largest domain. General rules (finalize, revise, void, numbering) are in [01-PRODUCT §5.4](01-PRODUCT.md#54-documents-and-numbering); screens in [04-UI-UX §8.6–8.7](04-UI-UX.md#86-dokumen-proyek-document-pack).

> **Fidelity: not verified.** No real Excel or PDF sample of the owner's current documents was available. Layouts below follow common Indonesian business conventions and the structure of the legacy templates. Every template is one file; adjusting it to the owner's samples (Q-03) changes no other part of the system.

## 1. Catalog (R1)

| Code | Document | Issuer → recipient | Source record | How many | Number code | Stage | Tier |
| --- | --- | --- | --- | --- | --- | --- | --- |
| PNW | Surat Penawaran Harga | Company → client | Project | One per project (revisions) | PNW | Penawaran & Pesanan | R1 |
| SJ | Surat Jalan | Company → client's recipient | Delivery (goods) | One per delivery | SJ | Pengiriman | R1 |
| BAST | Berita Acara Serah Terima | Joint: company (Pihak Pertama) and client official (Pihak Kedua) | Project + selected received deliveries | Any number per project | BAST | Pengiriman | R1 |
| BAPB | Berita Acara Pemeriksaan Barang | Joint: client inspection team and company | Project + selected received deliveries | Any number per project | BAPB | Pengiriman | R1 |
| INV | Invoice | Company → client | Invoice (layout *Invoice*) | One per invoice | INV | Tagihan & Pembayaran | R1 |
| NOTA | Nota | Company → client | Invoice (layout *Nota*) | One per invoice | NT | Tagihan & Pembayaran | R1 |
| KW | Kuitansi | Company (payee) → payer | Invoice | One per invoice | KWT | Tagihan & Pembayaran | R1 |
| KWP | Kuitansi Pembayaran | Company (payee) → payer | Payment (cash received) | One per confirmed payment with cash | KWP | Tagihan & Pembayaran | R1 (owner decision 2026-12-13) |
| LKW | Lampiran Kuitansi | Company → payer | Kuitansi | One per kuitansi | Shares the Kuitansi number | Tagihan & Pembayaran | R1 |
| SPP | Surat Permintaan Pembayaran | Company → client | Invoice | One per invoice | SPP | Tagihan & Pembayaran | R1 |
| PO | Purchase Order / Surat Pesanan (title setting) | Company → supplier | Purchase (with or without a project) | One per purchase | PO | *Pembelian*; also *Biaya & Pembelian* of its project | R1 should |

Every final document is numbered `LJ/{company code}/{number code}/{issue year}/{sequence}` (BR-33), for example `LJ/C001/KWT/2026/000004`; a receipt of a payment reads `LJ/C001/KWP/2026/000007`. Number codes are fixed: a code never changes its meaning and is never given to another type.

Uploads (never generated, BR-39): per project *Pesanan klien* (SPK, Surat Pesanan, Pesanan SIPLAH, PO klien, Kontrak), *HPS*, *Faktur pajak*, *Bukti transfer / rekening koran*, *Surat Jalan bertanda tangan*, *Foto serah terima*, *Dokumen lain*; per company, uploaded once in *Pengaturan › Perusahaan* and reused by every pack, *NPWP*, *NIB* and *Dokumen perusahaan lain*. Allowed files: PDF, JPG, PNG, WebP up to 10 MB.

## 2. Legacy document types: decisions

| Legacy | Legacy name | Decision | Notes |
| --- | --- | --- | --- |
| DOC-01 | Penawaran | **PNW** | A changed offer is a revision of the same number, not a new quotation record |
| DOC-02 | Purchase Order | **PO** (R1 should) | Prints tax when the purchase has a tax mode (legacy omitted it) |
| DOC-03 | Surat Jalan / Faktur Pengiriman | **SJ** | Adds the delivery address (legacy omitted it); subtitle dropped |
| DOC-04 | Nota | **NOTA** = layout of the invoice | One number per invoice; the legacy allowed both layouts with two numbers, meaning unconfirmed |
| DOC-05 | Kuitansi (receipt and pre-payment modes) | **KW** from the invoice, single mode | Never records money (BR-75); a pre-payment Kuitansi prints *Untuk proses pembayaran* (§4.6, Q-05) |
| DOC-06 | Invoice | **INV** | Adds client order reference, payment terms and the bank block (legacy printed none) |
| DOC-05a | Kuitansi per partial payment (legacy: R1.1 idea) | **KWP** from the payment | One uniquely numbered receipt per confirmed payment, for the cash that arrived; never for an unpaid amount (owner decision 2026-12-13, BR-84, §4.6a) |
| DOC-07 | Lampiran Kuitansi | **LKW** | Finalized together with its Kuitansi; shares its number (Q-18) |
| DOC-08 | BAST | **BAST** | Project-level with a delivery scope, so one BAST can cover several deliveries |
| DOC-09 | SPK | **Upload only** | The client issues the SPK; the app never issues it in the client's name (Q-06) |
| DOC-10 | Berita Acara Pemeriksaan Barang | **BAPB** | Joint record; the inspection result is entered from the real inspection, never defaulted |
| DOC-11 | HPS | **Upload only** | HPS is prepared by the client's procurement official; the app never prepares it |
| DOC-12 | Nota Terima Barang | **Deferred to R1.1** | Legacy meant the company's receipt of supplier goods; owner's lists suggest otherwise (Q-07) |
| DOC-13 | Surat Permintaan Pembayaran | **SPP** | Amount = unpaid balance when drafted |
| DOC-14 | Surat Pesanan | **Merged into PO** (title option) | A client's Surat Pesanan is an upload |

## 3. Common layout and rendering

| Element | Rule |
| --- | --- |
| Paper | A4 portrait; margins 18 mm top, 16 mm right, 20 mm bottom, 16 mm left |
| Letterhead | Page 1: logo (max 18 mm high) left; legal name, address, phone, e-mail, NPWP right; rule below. Later pages: company name and document number in a small header |
| Footer | *Halaman X dari Y* and the document number on every page |
| Title block | Centered uppercase title; *Nomor:* line; revision suffix *(Revisi n)* |
| Recipient | *Kepada Yth.* block where the type is a letter (PNW, INV, SPP, PO) |
| Items table | No. · Uraian (name + specification) · Qty · Satuan · Harga Satuan · Jumlah; header repeats on every page; rows never split; product photos are never printed (BR-110) |
| Totals | Subtotal · DPP nilai lain (only when the factor is not 1) · PPN r % · Total; *Terbilang* in words |
| Signatures | Place and date, role, signature space, name and position (and NIP for officials); blocks never split across pages |
| Meterai | Kuitansi above Rp 5.000.000 shows an empty box *Meterai Rp 10.000* for the physical stamp (Bea Meterai law, UU 10/2020); no e-meterai integration |
| Draft | Diagonal *DRAF* watermark; *Nomor: (diberikan saat difinalkan)*; no signature or stamp images |
| Formats | Amounts `Rp 31.302.000`, with a non-breaking space after Rp (COMMON-STANDARD §5.5); dates `04 Desember 2026`; place and date above signatures `{company city}, 04 Desember 2026` (for example `Yogyakarta, 04 Desember 2026`); BAST/BAPB opening sentence in words (*Pada hari ini Jumat tanggal empat bulan Desember tahun dua ribu dua puluh enam*); *terbilang* capitalised and ending in *rupiah* |
| Fonts | Liberation Sans (SIL OFL 1.1, Arial-metric) embedded; DejaVu Sans fallback for symbols |

## 4. Per-type specifications

Field IDs refer to the dictionary in §5. *Required* blocks finalization (BR-36); *Warning* never blocks.

### 4.1 PNW — Surat Penawaran Harga

| Aspect | Specification |
| --- | --- |
| Purpose | Offer prices to the client |
| Prints | Letterhead · Nomor, Lampiran, Perihal *Penawaran Harga {P-02}* · Kepada Yth. K-01, K-02, u.p. K-06, K-03, K-04 · optional reference to the client's request (F-12) · items with prices (P-05) · totals (P-06) · terbilang · validity *Penawaran ini berlaku sampai {E-05}* · terms (C-14, F-09) · company signature (E-02) |
| Required | C-01…C-07, K-01, K-03, P-02, at least one line with a price above 0, E-01, E-02 |
| Warnings | Company NPWP empty while PKP; validity date before the document date |
| Versions | Revise any time (reason); void with reason; revising after the client order shows a warning |
| Tests | T-DOC-01, T-DOC-03, T-DOC-05, T-DOC-06 |

### 4.2 SJ — Surat Jalan

| Aspect | Specification |
| --- | --- |
| Purpose | Accompany goods; the signed copy is the delivery evidence |
| Prints | Letterhead · Nomor · reference P-07 and P-02 · Kepada DL-03 at DL-02 · lines without prices (name, qty, unit, optional serial-number note DL-04; the line source is not printed) · notes · signatures *Pengirim* (E-02) and *Penerima* (blank, name DL-03) · clause *Barang telah diterima dalam keadaan baik dan lengkap* above the recipient |
| Required | Project *Berjalan*, DL-01, DL-02, DL-03, at least one line with quantity above 0; enough stock for every *Dari stok* line unless the company allows negative stock (BR-53, BR-103) |
| Document date | = DL-01 (send date) |
| Versions | Revise while the delivery is *Dikirim* (address, notes); quantities change only by cancelling the delivery (voids the SJ) and creating a new one; void through *Batalkan pengiriman* |
| Tests | T-DLV-01, T-DLV-03, T-STK-03, T-DOC-06 |

### 4.3 BAST — Berita Acara Serah Terima

| Aspect | Specification |
| --- | --- |
| Purpose | Joint record that goods or services were handed over |
| Prints | Letterhead · title, Nomor · opening sentence with the date in words · Pihak Pertama: E-02 for company C-01 · Pihak Kedua: F-07 (name, NIP, position) of K-01 · reference P-07 · lines from the selected deliveries (E-04), without prices unless option *Tampilkan nilai* · handover statement · signatures Pihak Pertama and Pihak Kedua |
| Required | At least one *Diterima* delivery or service handover in E-04, F-07, P-07 |
| Warnings | Document date before the latest receipt date in scope; a delivery already covered by another final BAST |
| Versions | Revise/void with reason |
| Tests | T-DOC-01, T-DOC-03, T-DOC-06 |

### 4.4 BAPB — Berita Acara Pemeriksaan Barang

| Aspect | Specification |
| --- | --- |
| Purpose | Joint record of the client's inspection of delivered goods |
| Prints | Letterhead · title, Nomor · opening sentence with the date in words · inspection team F-08 · reference P-07 · lines from E-04 · result E-07 and notes · signatures of each inspector and of the company (*Penyedia*) |
| Required | E-04 with at least one *Diterima* delivery, F-08 with at least one member, E-07 chosen explicitly (no default) |
| Versions | Revise/void with reason |
| Tests | T-DOC-01, T-DOC-06 |

### 4.5 INV / NOTA — Invoice and Nota (two layouts of one invoice)

| Aspect | Specification |
| --- | --- |
| Purpose | Bill the client |
| Prints (INV) | Letterhead · *INVOICE*, Nomor, date · Kepada Yth. K-01, K-02, K-03, K-04, K-05 · references P-07, P-02, SIPLAH F-10 when present · lines I-03 · totals I-04 · terbilang · payment terms (C-14) and *Jatuh tempo {C-15} hari setelah tagihan diterima* · bank block I-08 · company signature |
| Prints (NOTA) | Compact: letterhead, *NOTA*, Nomor, date, client name, lines, total, terbilang, signature; bank block only if I-08 is set |
| Tax | A commercial invoice, never a tax invoice: titles *INVOICE* or *NOTA* only, with no Faktur Pajak serial number or tax-invoice wording; a PKP company makes the Faktur Pajak in the tax authority's system and uploads it (BR-24, BR-39) |
| Required | Invoice record (kind, lines or termin amount), K-01, K-03 (INV), I-08 (INV), E-01, E-02, total above 0 |
| Versions | Revise only if the new total ≥ settled (BR-65); void only without active payments; voiding cascades to KW, LKW, SPP |
| Tests | T-INV-01, T-INV-03, T-DOC-03, T-DOC-05, T-DOC-06 |

### 4.6 KW — Kuitansi

| Aspect | Specification |
| --- | --- |
| Purpose | Receipt form required by clients' payment processes |
| Prints | Letterhead · *KUITANSI*, Nomor · *Sudah terima dari* payer (default K-01; F-06 when the payer is a treasurer) · *Uang sejumlah* in words · *Untuk pembayaran* P-02 and the invoice number · boxed amount = invoice total · place and date · company signature with meterai box when above Rp 5.000.000 · optional columns *Setuju dibayar* (F-05) and *Lunas dibayar* (F-06) |
| Required | Final invoice, payer name, E-02 |
| Money | Finalizing never records a payment (BR-75). A Kuitansi finalized while its invoice is not *Lunas* is a pre-payment receipt for the client's payment process: it prints *Untuk proses pembayaran* under the title (wording Q-05), *Lunas dibayar* stays blank for the treasurer's own signature, and the app labels it *Pra-bayar*. A Kuitansi finalized after the invoice is *Lunas* prints without that line. Only recorded payments show that money arrived (owner directive §12) |
| Versions | Revise/void with reason; LKW follows; voided automatically when its invoice is voided |
| Beside receipts of payments | The Kuitansi is invoice-level paperwork. Once the invoice has a final, non-void KWP (§4.6a) it prints *Untuk proses pembayaran* even when the invoice is *Lunas*, so it is never a second receipt of the full value; the editor warns *Invoice ini sudah punya Kuitansi Pembayaran…*. Creating or finalizing a KWP is refused while the invoice has a final Kuitansi printed as settled (its frozen snapshot has `options.pre_payment` false): revise it (possible when the invoice is not *Lunas*) or void it first. Voiding a KWP later does not change a Kuitansi that is already final |
| Tests | T-DOC-01, T-DOC-03, T-DOC-06, T-KWP-03 |

### 4.6a KWP — Kuitansi Pembayaran

One receipt for one confirmed (active) payment of a final invoice (BR-84, owner decision 2026-12-13, JOGJA-GAP-021). It is made on demand with *Buat kuitansi pembayaran* beside the payment row of *Tagihan & Pembayaran* (A-PAY-04) and is a normal document from then on: preview, finalize, revise and void with a reason, download, print, share, listed in *Dokumen proyek* and *Dokumen*.

| Aspect | Specification |
| --- | --- |
| Purpose | Proof that a given payment arrived, for a client's SPJ or a customer's file; the exact cash of that payment, linked to the invoice and the payment, never the invoice total |
| Prints | Letterhead · *KUITANSI PEMBAYARAN*, Nomor · *Sudah terima dari* payer (default K-01; F-06 when the payer is the treasurer) · *Uang sejumlah* in words (the payment's cash) · *Untuk pembayaran* P-02, the invoice number and date · *Diterima pada* the payment date · *Cara pembayaran* (method, receiving bank account, reference) · the references P-07, F-04, F-10, F-11 as on a Kuitansi · boxed amount = the payment's cash · when the payment carries deductions: each one listed (type, amount, reference) as information with *Jumlah diselesaikan* = cash + deductions, stated as not money received · place and date · company signature with the meterai box above Rp 5.000.000 (the amount is the cash) |
| Required | Final invoice with its Invoice or Nota number, an active payment with cash above 0, payer name, E-01, E-02 |
| Money | Records nothing (BR-75): the payment already did. Cash is the amount, so a payment of deductions only (including the owner's write-off) cannot get a receipt: *Pembayaran ini hanya berisi potongan, tidak ada uang yang diterima, jadi tidak ada yang dikuitansikan.* Whether a receipt of a payment with tax withheld should show the gross settled amount instead of the cash is **open for professional validation** (tax adviser or accountant); the build shows the cash and lists the deductions |
| Numbering | Own number code `KWP` on the app-wide sequence (BR-33): receipts of one invoice get increasing numbers; a voided number is never reused |
| How many | At most one open first draft and one current final per payment (index `documents_one_payment_*`); a second request opens the existing one. A receipt voided on its own may be made again for an active payment, as a new lineage with the next number |
| Versions | Revise/void with reason like any final. **Voiding the payment (A-PAY-02) voids its final receipt in the same transaction** (reason *Pembayaran dibatalkan: {reason}*, *Batal*, number kept, register entry, still listed beside the voided payment) and deletes its draft and open revision; a voided payment gets no new receipt. An invoice revision needs no cascade: the amount is the payment's |
| Pack | Ticking KWP in *Dokumen proyek* (*Tagihan & pembayaran* group) makes the pack ask for one final KWP per active payment with cash of a final invoice (BR-90; S-28, S-27 and rule 11 read it once). A voided payment, a payment of deductions only and an invoice nobody paid yet ask for none. The presets of §7 do not include KWP, so no existing pack changes |
| Not built | An optional consolidated settlement summary after full settlement (no financial transaction, no second receipt value) is deferred by lead decision; the owner specification allows it later |
| Tests | T-KWP-01…T-KWP-05, T-DOC-03, T-DOC-05 |

### 4.7 LKW — Lampiran Kuitansi

| Aspect | Specification |
| --- | --- |
| Prints | *Lampiran Kuitansi Nomor {KW number}* · invoice lines with prices · totals · company signature |
| Required | Its Kuitansi (finalized in the same action) |
| Numbering | Uses the Kuitansi number; no own sequence (Q-18) |
| Versions | Follows the Kuitansi: revised and voided with it |
| Tests | T-DOC-03, T-DOC-05, T-DOC-06 |

### 4.8 SPP — Surat Permintaan Pembayaran

| Aspect | Specification |
| --- | --- |
| Prints | Letterhead · Nomor, Perihal *Permintaan Pembayaran* · Kepada Yth. F-05 or the head of K-01 · references P-07, invoice number and date · amount = invoice unpaid balance when drafted, in figures and words · bank block I-08 · company signature |
| Required | Final invoice with unpaid balance above 0, I-08 |
| Versions | Revise/void with reason; voided with its invoice |
| Tests | T-DOC-01, T-DOC-06 |

### 4.9 PO — Purchase Order / Surat Pesanan (R1 should)

| Aspect | Specification |
| --- | --- |
| Prints | Letterhead · title per PU-06 · Nomor · Kepada supplier PU-01 · project reference PU-05 when the purchase has one · requested delivery PU-04 · lines with prices PU-02 · totals PU-03 (tax by the purchase tax mode) · terms/notes · company signature |
| Required | PU-01 with address, at least one line, total above 0 |
| Versions | Created from the purchase with *Buat PO* (A-PUR-11), with or without a project; finalizing it sets a *Draf* purchase *Dipesan*. Revise/void with reason; voiding only the PO keeps the purchase, which can get a new PO; voided with the purchase's reason when the purchase is cancelled. Once a PO number is issued the purchase's project no longer changes; the purchase's internal notes and status are not printed, so they never cause drift |
| Tests | T-PUR-01, T-PUR-02, T-DOC-06 |

## 5. Field dictionary

Each fact has one owner and one place where it is entered. Documents only read it.

| ID | Field | Owner record | Entered in | Used by |
| --- | --- | --- | --- | --- |
| C-01 | Legal name | Company | Pengaturan › Perusahaan | All |
| C-02 | Company code (BR-34) | Company | Pengaturan › Perusahaan | Document, project and stock-record numbers; company badge |
| C-03 | Legal form (CV, PT, …) | Company | Pengaturan › Perusahaan | Completeness of letters; the letterhead prints the legal name (C-01) as entered, which already carries the form |
| C-04 / C-05 | Address / city | Company | Pengaturan › Perusahaan | Letterhead, place of signature |
| C-06 / C-07 | Phone / e-mail | Company | Pengaturan › Perusahaan | Letterhead |
| C-08 / C-09 | NPWP / NIB | Company | Pengaturan › Perusahaan | Letterhead, INV |
| C-10 | Logo | Company | Pengaturan › Perusahaan | Letterhead |
| C-11 | Bank accounts (bank, number, holder, branch, default) | Company | Tab Rekening bank | INV, SPP, payments |
| C-12 | Signatories (name, position, default per type) | Company | Tab Penanda tangan | All signature blocks |
| C-13 | Tax settings (PKP, rate, factor, rounding, effective date) | Company | Tab Pajak | Totals |
| C-14 | Payment terms text | Company | Tab Teks dokumen | PNW, INV |
| C-15 | Default due period (days) | Company | Tab Teks dokumen | INV, billing |
| C-16 | Quotation validity (days) | Company | Tab Teks dokumen | PNW |
| C-17 | Signature/stamp images (off by default) | Company | Tab Penanda tangan (owner) | Final PDFs only |
| K-01 | Client name | Client | Klien / inline | All client documents |
| K-02 | Unit | Client unit | Klien / project dialog | PNW, INV, BAST, BAPB |
| K-03 / K-04 | Address / city | Client or unit | Klien / *Kelengkapan* | PNW, INV, SPP |
| K-05 | Client NPWP | Client | Klien | INV |
| K-06 | PIC (name, position, phone) | Client contact | Klien / project dialog | PNW (u.p.) |
| P-01 | Project number | Project | Automatic | References |
| P-02 | Project title (*nama pekerjaan*) | Project | Project dialog | All |
| P-03 | Channel | Project | Project dialog | INV (SIPLAH refs) |
| P-04 | Tax mode | Project | Item grid | Totals |
| P-05 | Items (name, specification, qty, unit, unit price) | Project items | Item grid | PNW, SJ, BAST, BAPB, INV, LKW, PO prefill |
| P-06 | Totals (subtotal, DPP, PPN, total) | Computed | — | PNW, INV, LKW |
| P-07 | Client order (kind, number, date) | Project | *Catat pesanan klien* | SJ, BAST, BAPB, INV, SPP |
| F-01 | Work/delivery location | Project facts | Data untuk dokumen | SJ, BAST |
| F-02 / F-03 | Funding source / fiscal year | Project facts | Data untuk dokumen | BAST, SPP |
| F-04 | Account code (kode rekening/MAK) | Project facts | Data untuk dokumen | KW, KWP, SPP |
| F-05 | PPK (name, NIP, position) | Project facts (pick from client contacts) | Data untuk dokumen | KW, SPP, BAST |
| F-06 | Treasurer (name, NIP) | Project facts | Data untuk dokumen | KW, KWP |
| F-07 | Receiving official (name, NIP, position) | Project facts | Data untuk dokumen | BAST |
| F-08 | Inspection team (names, NIP, positions) | Project facts | Data untuk dokumen | BAPB |
| F-09 | Delivery period / deadline | Project facts | Data untuk dokumen | PNW |
| F-10 / F-11 | SIPLAH order code / virtual account | Project facts | Data untuk dokumen | INV, KW, KWP |
| F-12 | Client's request reference (number, date) | Project facts | Data untuk dokumen | PNW |
| DL-01 | Send date | Delivery | Surat Jalan form (S-33) | SJ |
| DL-02 | Delivery address | Delivery (default F-01 or K-03) | Surat Jalan form (S-33) | SJ |
| DL-03 | Recipient name | Delivery | Surat Jalan form (S-33) | SJ |
| DL-04 | Lines (item, qty, source *Dari stok* or *Langsung dari pemasok*, optional serial-number note printed but not tracked) | Delivery | Surat Jalan form (S-33) | SJ, BAST, BAPB, per-delivery invoice, stock issue |
| DL-05 / DL-06 | Received date / received by (+ photo) | Delivery | *Konfirmasi diterima* | BAST, BAPB warnings |
| I-01 | Invoice kind (penuh, termin, per pengiriman) | Invoice | *Buat tagihan* | INV/NOTA |
| I-02 | Layout (Invoice, Nota) | Invoice | *Buat tagihan* | INV/NOTA |
| I-03 / I-04 | Lines / totals | Invoice (frozen at finalization) | Computed | INV, KW, LKW, SPP |
| I-05 | Termin label and percentage | Invoice | *Buat tagihan* | INV |
| I-06 / I-07 | Billed date / due date | Invoice | *Tandai sudah ditagihkan* | Receivables |
| I-08 | Bank account shown | Invoice (default C-11) | *Buat tagihan* | INV, SPP |
| PU-01 | Supplier (name, address, NPWP) | Supplier | Supplier / purchase | PO |
| PU-02 / PU-03 | Purchase lines / totals | Purchase | Purchase form | PO |
| PU-04 | Requested delivery date and address | Purchase | Purchase form | PO |
| PU-05 | Project (optional, same company) | Purchase | Purchase form | PO reference, project cost (BR-83) |
| PU-06 | PO title (*Purchase Order* or *Surat Pesanan*) | Company default, per purchase | Purchase form | PO |
| E-01 | Document date | Document | Editor | All |
| E-02 | Signatory | Document (default C-12) | Editor | All |
| E-03 | Notes | Document | Editor | All |
| E-04 | Delivery scope | Document | Editor | BAST, BAPB |
| E-05 | Validity date | Document (default E-01 + C-16) | Editor | PNW |
| E-06 | Print signature/stamp images | Document (only if C-17 enabled) | Editor | Final PDF |
| E-07 | Inspection result (*baik dan lengkap sesuai pesanan* / *dengan catatan* + text) | Document | Editor | BAPB |

## 6. Dependencies

### 6.1 Matrix

| Document | Items | Client order | Delivery received | Final invoice | Kuitansi | Purchase | Facts required |
| --- | --- | --- | --- | --- | --- | --- | --- |
| PNW | ● | | | | | | — |
| SJ | ● | ● | | | | | — |
| BAST | ● | ● | ● | | | | F-07 |
| BAPB | ● | ● | ● | | | | F-08, E-07 |
| INV/NOTA | ● | ● (penuh/termin) | ● (per pengiriman) | | | | I-08 for INV |
| KW | | | | ● | | | — |
| KWP | | | | ● (final, with an active payment with cash) | | | — |
| LKW | | | | ● | ● | | — |
| SPP | | | | ● (unpaid > 0) | | | I-08 |
| PO | | | | | | ● | — |

### 6.2 Graph

```mermaid
flowchart LR
  ITEMS["Barang & Harga"] --> PNW["Penawaran (PNW)"]
  PNW --> ORDER["Pesanan klien dicatat"]
  UPLOAD["Unggahan SPK / SP / Pesanan SIPLAH"] -.-> ORDER
  ORDER --> DLV["Pengiriman"]
  DLV --> SJ["Surat Jalan (SJ)"]
  SJ --> RCV["Konfirmasi diterima"]
  RCV --> BAST["BAST"]
  RCV --> BAPB["BAPB"]
  ORDER --> INVFULL["Tagihan penuh / termin"]
  RCV --> INVDLV["Tagihan per pengiriman"]
  INVFULL --> INV["Invoice / Nota"]
  INVDLV --> INV
  INV --> KW["Kuitansi (KW)"]
  KW --> LKW["Lampiran Kuitansi"]
  INV --> SPP["Surat Permintaan Pembayaran"]
  INV --> BILLED["Sudah ditagihkan"]
  BILLED --> PAY["Pembayaran + potongan"]
  PAY --> KWP["Kuitansi Pembayaran (KWP), satu per pembayaran dengan uang"]
  ORDER -.-> PUR["Pembelian (dengan atau tanpa proyek)"]
  PUR --> PO["PO / Surat Pesanan"]
  PUR --> TB["Terima barang (TB)"]
  TB --> STOK["Stok perusahaan"]
  STOK -.-> SJ
```

## 7. Pack presets

| Preset | Generated documents | Required uploads |
| --- | --- | --- |
| Umum | PNW, SJ, INV, KW | — |
| Instansi/SPJ lengkap | PNW, SJ, BAST, BAPB, INV, KW, LKW, SPP | Pesanan klien; Faktur pajak when the company is PKP |
| SIPLAH | SJ, BAST, INV, KW | Pesanan SIPLAH |

A project's pack can add or remove any type; *Kuitansi Pembayaran* is ticked by choice (it is in no preset). Saving the pack makes it the client's default (BR-40).

## 8. Snapshot

Finalizing stores one JSON snapshot per document version. Templates render **only** from this shape (drafts receive the same shape built from live data).

| Key | Contents |
| --- | --- |
| `meta` | type, template version, number, sequence, issue year, revision number, document date, finalized by/at |
| `company` | C-01…C-09, chosen bank account, signatory, logo SHA-256 (and stamp/signature hashes when printed) |
| `party` | client or supplier block as printed (name, unit, address, NPWP, PIC or officials) |
| `project` | number, title, channel, client order, facts used |
| `lines` | as printed: name, specification, qty, unit, unit price, amount, serial-number notes |
| `totals` | subtotal, DPP, PPN, total, terbilang |
| `tax` | PKP, rate, factor, rounding, effective date |
| `options` | validity, scope, inspection result, notes, image flags |
| `source` | source type and id, hash of the source data used (drift detection, BR-46); a KWP's `payment` block (date, method, bank, reference, cash, deductions) and `amount` are part of it |
| `render` | PDF SHA-256, page count |

## 9. Template authoring rules

- One Blade view per type in `resources/views/documents/{code}.blade.php`, sharing partials for letterhead, items table, totals, signatures and footer.
- Templates receive the snapshot array only; no models, queries or helpers with side effects inside templates.
- Output always escaped (`{{ }}`); never `{!! !!}` for data.
- CSS limited to what dompdf supports: tables, blocks, inline-blocks, fixed header/footer, `page-break-*`; no flexbox or grid; fonts from local files only; remote resources disabled.
- Page numbers are drawn by the renderer, not by template scripts (PHP in templates disabled).
- A template change bumps its version constant; stored PDFs are never re-rendered.
- Every template has a render test with a synthetic fixture: the PDF opens, has the expected page count, and its extracted text contains the number, parties, totals and terbilang (T-DOC-06).
