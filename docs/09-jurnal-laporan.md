# 09 — Jurnal Umum, Buku Besar, Laporan & Ekspor

## 1. Tujuan & Alur Bisnis Singkat

Modul ini adalah lapisan pelaporan dan pembukuan:

- **Jurnal Umum & Buku Besar** (`public/journal.php`): menelusuri seluruh posting
  (`journal_postings` view) dengan filter periode, unit usaha, akun COA, tipe jurnal, dan nomor
  bukti. Mode `ledger` (Buku Besar) mewajibkan akun dan satu tahun buku, menampilkan saldo awal,
  mutasi, dan saldo berjalan per baris. Tersedia **jurnal manual** (`JU` / `ADJ`) khusus
  Accounting.
- **Preview jurnal modul**: endpoint yang sama melayani dialog preview jurnal dari modul
  Pembelian, POS, USP, dan Settlement dengan parameter `?module=pembelian|pos|usp|settlement`
  dan daftar `?ids=` atau `?order_id=` (khusus pembelian).
- **Neraca Saldo** (`public/trial-balance.php`): saldo awal, mutasi, dan saldo akhir seluruh akun
  COA untuk rentang tanggal dalam satu tahun buku, opsional difilter unit usaha, dengan indikator
  seimbang dan selisih.
- **SHU & Neraca** (`public/financial-statements.php`): laporan laba rugi (Perhitungan Hasil
  Usaha) per periode dan Neraca konsolidasi per tanggal (tanpa filter unit), diturunkan dari
  saldo awal COA + mutasi jurnal.
- **Aging AR & AP** (`public/aging.php`): analisis umur piutang Toko (`110013`), piutang USP
  (`110014`), total AR, dan utang pemasok (`210039`) per tanggal cut-off, lengkap dengan
  rekonsiliasi terhadap saldo buku besar.
- Semua laporan dapat diekspor ke XLSX.

## 2. Struktur File & Endpoint

### File

| File | Isi |
|------|-----|
| `config/journal.php` | `journal_preview_sources`, `journal_source_options`, `journal_text`, `journal_filters`, `journal_offset`, `journal_source_scope`, `journal_row_scope`, `journal_rows`, `ledger_summary`, `journal_history`, `journal_detail`, `journal_id_scope`, `journal_details`, `journal_amount`, `journal_manual_save` |
| `config/trial-balance.php` | `trial_balance_filters`, `trial_balance_report` |
| `config/financial-statements.php` | `financial_statement_filters`, `financial_statement_report` |
| `config/aging.php` | `aging_cutoff`, `aging_columns`, `aging_report` |
| `config/journal-export.php` | `journal_export_sheet($filters)` (generator sheet) |
| `config/trial-balance-export.php` | `trial_balance_export_sheet($report)` |
| `config/financial-statements-export.php` | `financial_statement_export_sheet($report, $type, $title)` |
| `config/aging-export.php` | `aging_export_sheet($report)` |
| `public/journal.php` | Endpoint jurnal, buku besar, preview modul, jurnal manual |
| `public/trial-balance.php` | Endpoint Neraca Saldo |
| `public/financial-statements.php` | Endpoint SHU & Neraca |
| `public/aging.php` | Endpoint Aging AR & AP |
| `public/journal.js`, `public/trial-balance.js`, `public/financial-statements.js`, `public/aging.js` | UI modul |

### Endpoint `public/journal.php`

Auth: sesi + modul `jurnal` (atau modul preview). GET/POST; method lain → 405.
`?module=<preview>` hanya boleh GET dan dicek terhadap fitur modul tersebut.

#### GET

| Parameter | Auth | Hasil |
|-----------|------|-------|
| `?module=pembelian\|pos\|usp\|settlement` | fitur modul tsb | Membatasi sumber jurnal sesuai `journal_preview_sources()`; mode `ledger` dan jurnal manual ditolak |
| `?metadata=1` | jurnal / modul preview | `defaults` (filter default), `year`, `today`, `units`, `sources`, `can_post`, `csrf`, `accounts` |
| `?id=<journal_id>` | jurnal / modul preview | `{rows}` baris jurnal (404 bila tidak ada / sumber di luar preview) |
| `?order_id=<po_id>` | preview `pembelian` | Baris jurnal seluruh dokumen PO (`po_journal_ids`), 404 bila kosong |
| `?ids=<id>[,<id>[,<id>]]` | preview modul | 1–3 id jurnal, harus semua ditemukan (404 bila ada yang hilang); dipakai preview modul |
| `?export=xlsx` (+ filter) | jurnal / preview | File XLSX `Jurnal-Umum-<from>-<to>.xlsx` atau `Buku-Besar-...`; bila `ids`/`order_id` dipilih, sheet memuat jurnal terpilih |
| filter `date_from`, `date_to`, `view=journal\|ledger`, `unit`, `account`, `source`, `document`, `page` | jurnal / preview | `{rows, has_more, summary, totals, filters}` |

#### POST

Auth: sesi + modul `jurnal` + role `ACCOUNTING` + CSRF. Hanya untuk jurnal manual (tanpa
`?module=`). Body:

| Field | Aturan |
|-------|--------|
| `request_key` | 32 hex lowercase |
| `source` | `JU` atau `ADJ` |
| `journal_date` | tanggal valid, ≤ hari ini, tahun buku aktif dicek di dalam transaksi |
| `unit` | salah satu `settlement_units()` (dari tabel `business_units`) |
| `description` | 1–200 karakter non-kontrol |
| `lines` | JSON array 2–100 baris; tiap baris `account` 6 digit, `debit`/`credit` nominal 18 digit maks 2 desimal, tepat satu sisi > 0 |

Hasil: 201 `{message, document_number}`.

#### Aturan filter (`journal_filters`)

- Default `date_from` = `YYYY-01-01` tahun buku aktif; `date_to` = `min(hari ini, YYYY-12-31)`
  tahun buku (`max($first, min(today, $last))`).
- Tanggal harus valid (`po_valid_date`) dan `date_from <= date_to`.
- `view` wajib `journal` atau `ledger`.
- Mode `ledger`: rentang tanggal **wajib satu tahun yang sama** (`substr(start,0,4) ===
  substr(end,0,4)`), dan `account` wajib 6 digit.
- `unit` bila diisi harus salah satu unit di `business_units`.
- `account` bila diisi (atau mode ledger) harus 6 digit; keberadaan akun dicek di
  `ledger_summary` untuk ledger.
- `source` maks 24 karakter; `document` maks 32 karakter; keduanya diabaikan untuk mode ledger.
- `page`: string `[1-9][0-9]{0,6}` (1–7 digit); offset `(page-1)*50`; 50 baris/halaman
  (`LIMIT 51` untuk `has_more`).
- Untuk preview modul: `view` harus `journal`; `source` harus salah satu sumber modul bila diisi;
  `allowed_sources` mengikat query.

#### Perhitungan

- `journal_row_scope` memfilter `journal_postings` pada `journal_date BETWEEN ? AND ?` + filter
  `unit_code`, `account_code`, `source_type`, `source_number`, opsional `source_type IN (...)`
  dan `journal_id IN (...)`.
- `journal_history` dalam transaksi:
  - **Journal**: baris urut `journal_date DESC, journal_id DESC, line_number`; `totals` =
    `SUM(debit)`, `SUM(credit)` seluruh baris scope (bukan hanya halaman).
  - **Ledger**: `ledger_summary` menghitung:
    - `balance` = `SUM(debit-credit)` `coa_opening_balances` tahun `substr(date_from,0,4)` untuk
      akun (dan `default_unit = unit` bila filter unit diisi);
    - `prior_balance` = mutasi akun tahun tsb s.d. sebelum `date_from`; `debit/credit` = mutasi
      periode `date_from..date_to`; `opening = balance + prior_balance`; `closing = opening +
      debit - credit`.
    - `journal_rows` menambah kolom `balance` via window `SUM(debit-credit) OVER (ORDER BY
      journal_date, journal_id, line_number ROWS UNBOUNDED PRECEDING)` dihitung dari `opening`;
      urutan naik; `summary` berisi `opening, debit, credit, closing`; `totals` = debit/credit
      summary.
  - `has_more` = ada baris ke-51; baris ke-51 dibuang.
  - `filters` dikembalikan tanpa `allowed_sources`/`journal_ids`.
- `journal_details($ids, $sources)`: query baris `journal_postings` dengan `id` dipilih (dan
  sumber dibatasi bila preview), urut `journal_date, journal_id, line_number`, menambah kolom
  `preview_id` (`CAST(journal_id AS CHAR)`).
- `journal_source_options($allowed)`: label statis `JU`, `ADJ`, `BAPB`, `PO_INVOICE`,
  `BAPB_RETURN`, `PO_PAYMENT`, `POS`, `POS_AR`, `POS_QRIS`, `USP`, `USP_QRIS`, `RAK`; bila tanpa
  `allowed`, ditambah `DISTINCT source_type` dari `journal_entries` yang belum berlabel. Untuk
  preview, hanya label milik `allowed`.

#### Jurnal manual (`journal_manual_save`)

- Validasi luar transaksi (lihat tabel POST); nominal dinormalisasi `journal_amount()`.
- `hash = sha256(json_encode([$type, $date, $unit, $description, $entries]))` dengan `entries`
  berisi `[account, debit, credit]` ternormalisasi (`0.00` dsb).
- Di dalam transaksi:
  1. `SELECT setting_key FROM app_settings WHERE setting_key='book_year' FOR UPDATE`.
  2. Cek idempotensi `manual_journals` by `request_key`; bila ada:
     - `recorded_by` atau `payload_hash` berbeda → 409;
     - sama → kembalikan `source_number` lama tanpa membuat jurnal.
  3. Cek `substr($date,0,4) === coa_book_year()` → 409 bila beda.
  4. Cek keseimbangan via SQL (`SUM(debit) = SUM(credit)`) → 422 bila tidak seimbang.
  5. Nomor `JU-YYYYMM-NNNN` / `ADJ-YYYYMM-NNNN` via `next_document_number($type, tahun, bulan)`.
  6. `post_fund_journal($type, $number, $date, $description, $entries)` (tanpa unit; unit NULL di
     `journal_entries`).
  7. Insert `manual_journals(journal_id, request_key, payload_hash, unit_code, recorded_by)`.
  8. Audit `MANUAL_JOURNAL` reference nomor jurnal.
- Karena unit disimpan di `manual_journals`, view `journal_postings` memakai `m.unit_code`
  sebagai `unit_code` baris jurnal manual.

### Endpoint `public/trial-balance.php`

Auth: sesi + modul `neraca-saldo`; hanya GET (405 untuk lainnya).

| Parameter | Aturan |
|-----------|--------|
| `date_from`, `date_to` | default `YYYY-01-01` s.d. `min(hari ini, YYYY-12-31)` tahun buku; valid; `date_from <= date_to`; **harus satu tahun** (tahun dari `date_from`); error 422 |
| `unit` | opsional; harus ada di `business_units` |
| `export=xlsx` | mengembalikan file `Neraca-Saldo-<from>-<to>.xlsx` |

Respons GET JSON: `{filters, rows, totals, differences, balanced, units}`.

Perhitungan `trial_balance_report`:

- CTE `movement` menjumlahkan `journal_postings`:
  - `prior_balance` = `SUM(debit-credit)` untuk `journal_date < date_from` dalam rentang
    `YYYY-01-01..date_to` yang lolos filter unit;
  - `movement_debit`/`movement_credit` = mutasi `journal_date >= date_from` s.d. `date_to`.
- `balances` mengambil semua akun `coa_accounts` dengan:
  - `opening = COALESCE(saldo awal COA tahun berjalan,0) + COALESCE(prior_balance,0)`. Bila unit
    difilter, saldo awal hanya diambil untuk akun yang `default_unit = unit`.
- `amounts` memecah saldo debit/kredit (`GREATEST(opening,0)` vs `GREATEST(-opening,0)`, idem
  closing) dan menjumlahkan total serta selisih (`SUM(opening_debit-opening_credit)`,
  `movement`, `closing`) memakai window `OVER ()`.
- `rows` memuat semua akun (termasuk bersaldo nol), urut `code`, kolom: `code`, `name`,
  `default_unit`, `opening_debit`, `opening_credit`, `movement_debit`, `movement_credit`,
  `closing_debit`, `closing_credit`.
- `totals`: semua field di atas berawalan `total_`; `differences`: `opening`, `movement`,
  `closing` (string desimal).
- `balanced` = ada baris COA **dan** ketiga selisih persis `'0.00'`.

### Endpoint `public/financial-statements.php`

Auth: sesi + modul `laporan`; hanya GET (405). Parameter:

| Parameter | Aturan |
|-----------|--------|
| `date_from`, `date_to` | memakai `trial_balance_filters()` lalu `unit` dibuang; default tahun buku s.d. hari ini; valid; `date_from <= date_to`; satu tahun |
| `export=shu\|neraca` | `shu` → `SHU-<from>-<to>.xlsx`; `neraca` → `Neraca-<to>.xlsx`; nilai lain 422 |

Respons GET JSON: `{filters, has_accounts, balanced, shu, neraca}`.

Perhitungan `financial_statement_report` (konsolidasi, tanpa filter unit):

- `movement` dari `journal_postings` antara `YYYY-01-01` (tahun `date_from`) dan `date_to`:
  - `year_net = SUM(debit-credit)` seluruh rentang tahun s.d. `date_to`;
  - `period_net = SUM(debit-credit)` hanya `journal_date >= date_from`.
- `accounts`: semua `coa_accounts` + `coa_opening_balances` tahun tsb; `section`:
  - `410070` → `cost` (Harga Pokok Penjualan, meskipun di COA berkategori PENDAPATAN);
  - `PENDAPATAN` dengan kode `420069` atau subkategori `Pengurang Pendapatan` → `returns`;
  - `PENDAPATAN` lainnya → `revenue`;
  - `BEBAN` → `expenses`;
  - `ASET` subkategori `Aset Lancar` → `current_assets`; `Aset Tetap` → `fixed_assets`; lainnya →
    `other_assets`;
  - `KEWAJIBAN` subkategori `Kewajiban Lancar` → `current_liabilities`; lainnya →
    `other_liabilities`;
  - `EKUITAS` → `equity`.
- `amount`:
  - `revenue` → `-period_net` (pendapatan kredit menjadi positif);
  - `returns`, `cost`, `expenses` → `period_net`;
  - `ASET` → `opening + year_net`;
  - `KEWAJIBAN`/`EKUITAS` → `-opening - year_net`.
- Total:
  - `net_revenue` = `-(revenue + returns)` periode;
  - `gross_result` = `-(revenue + returns + cost)` periode;
  - `period_result` = `-(revenue + returns + cost + expenses)` periode;
  - `year_result` = total year-to-date akun hasil (revenue, returns, cost, expenses);
  - `opening_result` = `-SUM(opening)` akun hasil;
  - `assets`, `liabilities`, `posted_equity` per section;
  - `equity = posted_equity + opening_result + year_result`;
  - `financing = liabilities + equity`; `difference = assets - financing`.
- Susunan `shu`: section revenue, returns, baris `Pendapatan Bersih`, section cost, baris `Hasil
  Usaha Bruto`, section expenses, baris `Sisa Hasil Usaha Periode`.
- Susunan `neraca`: section aset lancar/tetap/lainnya, `Total Aset`, kewajiban lancar/lainnya,
  `Total Kewajiban`, section ekuitas, `Saldo Awal Akun Hasil Usaha` (hanya bila ≠ 0), `SHU Tahun
  Berjalan`, `Total Ekuitas`, `Total Kewajiban dan Ekuitas`, `Selisih Aset dan Kewajiban + Ekuitas`.
- `has_accounts` = ada minimal satu section; `balanced` = `has_accounts` dan `difference ===
  '0.00'`.

### Endpoint `public/aging.php`

Auth: sesi + modul `aging`; hanya GET (405).

| Parameter | Aturan |
|-----------|--------|
| `cutoff` | default `min(hari ini, YYYY-12-31)` tahun buku aktif; harus tanggal valid dan ≤ hari ini (tidak wajib di tahun buku aktif; tahun laporan mengikuti `substr(cutoff,0,4)`) |
| `export=xlsx` | `Aging-AR-AP-<cutoff>.xlsx` |

Respons JSON: `{cutoff, columns, summary, items}`.

Perhitungan `aging_report`:

- `report_dates`: `cutoff` dan `year_start = cutoff-01-01`.
- **Open items**:
  - **store**: `pos_receivables r JOIN pos_sales s` dengan `sale_date <= cutoff`;
    `open_amount = s.dpp + s.ppn - COALESCE(p.gross,0)` dari `pos_bill_payments p` untuk
    `action_type='RECEIVE_AR' AND payment_date <= cutoff`; field `due_date = r.due_date`;
    `reference = s.document_number`; `entity = customers` (kode/nama di `pos_sales`).
  - **usp**: `loan_activity` = `usp_loan_openings` tahun `cutoff` (principal) + transaksi
    `DISBURSE` (+) / `REPAYMENT` (-) pada tahun berjalan s.d. cutoff, dikelompokkan per member;
    `document_date`/`due_date` NULL (`undated_amount`). `DISBURSE_ELECTRO` tidak dihitung.
  - **ap**: `supplier_invoices i JOIN purchase_orders o` dengan `invoice_date <= cutoff`;
    `open_amount = COALESCE(i.supplier_total, i.total) - COALESCE(supplier_payments.amount,0)`
    untuk pembayaran `payment_date <= cutoff` pada `order_id` yang sama; jatuh tempo
    `i.due_date`.
- `dated_items`: ambil item dengan `open_amount > 0`; `overdue_days = DATEDIFF(cutoff,
  due_date)` (NULL bila tanpa jatuh tempo); bucket:
  - `due_date` NULL → `undated_amount`;
  - `overdue_days <= 0` → `current_amount`;
  - 1–30 → `days_1_30`; 31–60 → `days_31_60`; 61–90 → `days_61_90`; > 90 → `days_over_90`.
- `summary_items` = item store/usp/ap + gabungan `ar` (store + usp); total per `kind`
  dijumlahkan per bucket.
- **Rekonsiliasi buku besar** (`ledger_activity`): saldo awal COA tahun cutoff + mutasi
  `journal_postings` tahun berjalan s.d. cutoff untuk akun `110013` (Piutang Toko), `110014`
  (Piutang SP), `210039` (Hutang Usaha; dihitung `-SUM` karena saldo kredit). `reconciliation`
  menghasilkan 4 baris `kind`: `ar` (`store+usp`), `store`, `usp`, `ap`; kolom `book_amount`,
  `difference = book_amount - total open items`, plus kolom bucket.
- Output `summary` (array 4 baris) berisi `kind`, `label` (Piutang Toko / Piutang USP / Total
  Piutang (AR) / Utang Pemasok (AP)), semua bucket, `book_amount`, `difference`.
- Output `items` berisi rincian item store/usp/ap (yang punya `reference`): `kind`, `reference`,
  `entity_code`, `entity_name`, `document_date`, `due_date`, `overdue_days`, `bucket`,
  `item_amount`, `label`.
- `columns` = peta label bucket (`current_amount`, `days_1_30`, `days_31_60`, `days_61_90`,
  `days_over_90`, `undated_amount`, `open_amount`).

### Ekspor XLSX

- Semua endpoint memakai `xlsx_export_workbook()` (`config/xlsx-export.php`) yang memerlukan
  ekstensi `ZipArchive`; temp file di-`unlink` di blok `finally`.
- `journal.php` membungkus pembuatan sheet dalam `db_transaction`.
- Batas baris Excel: error 422 bila melebihi kapasitas (journal ≤ 1.048.575; trial balance
  1.048.574; aging 1.048.576). SHU & Neraca tidak memeriksa batas baris eksplisit.
- Format sheet:
  - Jurnal Umum: judul, kriteria periode/unit/tipe/bukti/akun, header 9 kolom, baris jurnal.
  - Buku Besar: sama + baris saldo sebelum periode, kolom `Saldo (Rp)` berjalan, baris total
    mutasi & saldo akhir.
  - Neraca Saldo: judul, periode, unit, status keseimbangan, header 9 kolom, baris akun, total,
    baris selisih D−K.
  - SHU: judul, periode, header `Kode COA`, `Pos Laporan`, `Jumlah (Rp)`, baris section,
    rincian akun, total per section.
  - Neraca: judul, tanggal, status keseimbangan, susunan sama dengan SHU.
  - Aging: judul, tanggal cut-off, tabel ringkasan (jenis + bucket + buku besar + selisih),
    catatan selisih, tabel rincian item 9 kolom.

## 3. Tabel Database & Relasi

### `journal_entries` (header jurnal)
- **PK**: `id BIGINT UNSIGNED AUTO_INCREMENT`.
- **Kolom**: `source_type VARCHAR(24)`, `source_number VARCHAR(32)`, `journal_date DATE`,
  `description VARCHAR(200)`, `business_unit_code VARCHAR(24) NULL` (025).
- **Unik**: `(source_type, source_number)`; indeks `journal_date`.
- **FK**: `business_unit_code` → `business_units(code)` (025).
- **Operasi**: `INSERT` oleh semua jalur posting (`pos.php`, `pos-bills.php`, `fund-posting.php`,
  `goods-receipts.php`, `direct-goods-receipts.php`, `supplier-invoices.php`,
  `supplier-payments.php`, `purchase-returns.php`, `journal.php`); `UPDATE` `business_unit_code`
  (pos maintenance); `DELETE` (pos hapus/edit); `SELECT` untuk cek unit/preview.
- **Nilai `source_type` aktif**: `JU`, `ADJ`, `BAPB`, `BAPB_RETURN`, `PO_INVOICE`, `PO_PAYMENT`,
  `POS`, `POS_AR`, `POS_QRIS`, `USP`, `USP_QRIS`, `RAK`.

### `journal_lines` (detail jurnal)
- **PK**: `(journal_id, line_number)`.
- **Kolom**: `account_code VARCHAR(6)`, `debit DECIMAL(20,2) DEFAULT 0`, `credit DECIMAL(20,2)
  DEFAULT 0`, `is_manual_addition TINYINT UNSIGNED DEFAULT 0` (033).
- **FK**: `journal_id` → `journal_entries(id)`, `account_code` → `coa_accounts(code)`.
- **CHECK**: `(debit > 0 AND credit = 0) OR (debit = 0 AND credit > 0)` (satu sisi per baris;
  **tidak ada** CHECK keseimbangan total per jurnal).
- **Operasi**: `INSERT` semua jalur posting; `UPDATE` nominal (edit COA POS, update HPP, PPN
  rounding, sinkronisasi massal); `DELETE` (edit COA/hapus/edit jurnal POS). Tidak ada endpoint
  hapus jurnal manual/transaksi.

### `manual_journals` (metadata jurnal manual)
- **PK**: `journal_id BIGINT UNSIGNED`.
- **Kolom**: `request_key CHAR(32) UNIQUE`, `payload_hash CHAR(64)`, `unit_code VARCHAR(24)`
  (ENUM di 021 lalu diubah 025), `recorded_by INT UNSIGNED`.
- **FK**: `journal_id` → `journal_entries(id)`, `recorded_by` → `user(id_user)`,
  `unit_code` → `business_units(code)` (025).
- **Operasi**: `SELECT` idempotensi; `INSERT`; tidak ada `UPDATE`/`DELETE` (dihapus reset).

### `journal_postings` (VIEW, 021 → diperbarui 025)
- **Kolom**: `journal_id, journal_date, source_type, source_number, description, line_number,
  account_code, account_name, debit, credit, unit_code`.
- **Join**: `journal_entries` → `journal_lines` → `coa_accounts`; `LEFT JOIN manual_journals`
  (override unit jurnal manual); `LEFT JOIN fund_transfers` (unit RAK per baris: baris 1–2 =
  `from_unit`, baris 3–4 = `to_unit`).
- **Aturan `unit_code` (versi 025)**:
  1. jurnal manual → `manual_journals.unit_code`;
  2. `source_type = 'RAK'` dan `line_number IN (1,2)` → `from_unit`;
  3. `source_type = 'RAK'` dan `line_number IN (3,4)` → `to_unit`;
  4. selain itu → `journal_entries.business_unit_code` (dapat NULL).
- **Dipakai oleh**: `journal.php`, `trial-balance.php`, `financial-statements.php`, `aging.php`.

### Tabel dibaca untuk laporan
- **`coa_accounts`**: daftar akun untuk neraca saldo/SHU/Neraca (kategori, subkategori,
  `default_unit`).
- **`coa_opening_balances`**: saldo awal per `(book_year, account_code)`; dipakai neraca saldo
  (difilter `default_unit` saat filter unit), SHU/Neraca (`book_year` tahun `date_from`), aging
  (tahun `cutoff`), ledger summary.
- **`pos_receivables`, `pos_sales`, `pos_bill_payments`**: aging piutang Toko.
- **`usp_loan_openings`, `usp_transactions`, `members`**: aging piutang USP.
- **`supplier_invoices`, `purchase_orders`, `supplier_payments`**: aging utang pemasok.
- **`document_sequences`**: seri `JU`/`ADJ` (bulanan).
- **`audit_log`**: `MANUAL_JOURNAL` (jurnal manual).

## 4. Aturan Validasi & Logika Khusus

### Preview jurnal modul (`journal_preview_sources`)

| Modul | Sumber jurnal yang diizinkan |
|-------|------------------------------|
| `pembelian` | `BAPB`, `BAPB_RETURN`, `PO_INVOICE`, `PO_PAYMENT` |
| `pos` | `POS`, `POS_AR` |
| `usp` | `USP` |
| `settlement` | `POS_QRIS`, `USP_QRIS`, `RAK` |
| (tanpa preview / `jurnal`) | semua sumber |

- Modul preview dicek dengan `module_allows($user, $preview, $modules)`, bukan modul `jurnal`.
- Preview hanya GET; POST diarahkan 405.
- Preview `pembelian` dapat memakai `order_id` → `po_journal_ids($orderId)` (fungsi di
  `purchase-orders.php`) atau `ids`.
- Preview modul menolak `view=ledger` dan `source` di luar daftar; filter unit/akun/nomor bukti
  tetap boleh.

### Aturan jurnal manual
- Jenis hanya `JU` (Jurnal Umum) dan `ADJ` (Penyesuaian); keduanya memakai seri nomor sendiri
  (`JU-YYYYMM-NNNN`, `ADJ-YYYYMM-NNNN`).
- Jurnal manual tidak mengubah stok/tagihan/master; hanya `journal_entries`/`journal_lines` +
  `manual_journals`.
- Tidak ada endpoint edit/hapus jurnal manual; koreksi = jurnal balik (`JU`/`ADJ` baru).
- Idempotensi: `request_key` unik global; jika key sama milik user lain atau payload hash beda →
  409; jika sama persis → nomor lama dikembalikan (201).
- Hash payload dihitung dari nominal yang sudah dinormalisasi (`journal_amount`) sehingga
  `100` dan `100.00` menghasilkan hash sama.
- `post_fund_journal()` memvalidasi keberadaan akun dengan `LOCK IN SHARE MODE`; tidak memeriksa
  kesamaan total debit/kredit (sudah dicek sebelum panggil untuk jurnal manual).

### Neraca Saldo
- Rentang satu tahun kalender; tahun diambil dari `date_from`; saldo awal mengambil
  `coa_opening_balances` tahun tsb.
- Bila `unit` diisi: saldo awal hanya akun yang `coa_accounts.default_unit = unit`; mutasi
  memakai `journal_postings.unit_code = unit`. Karena saldo awal COA tidak disimpan per unit,
  pemetaan unit saldo awal bergantung pada `default_unit` akun.
- Semua akun COA ditampilkan termasuk yang bersaldo nol; `balanced` mensyaratkan minimal ada
  akun dan `opening`, `movement`, `closing` selisih 0.
- Ekspor memakai `report['rows']`, `report['totals']`, `report['differences']`.

### SHU & Neraca
- Konsolidasi seluruh unit (parameter `unit` tidak diterima; `financial_statement_filters`
  menghapus `unit`).
- Tahun laporan = `substr(date_from,0,4)`; `date_from`/`date_to` wajib satu tahun.
- Laporan SHU memakai periode `date_from..date_to` untuk pendapatan/beban/HPP; Neraca memakai
  saldo awal + mutasi tahun berjalan s.d. `date_to`.
- `opening_result` (saldo awal akun pendapatan/beban) ditampilkan pada Neraca hanya bila bukan
  nol; `equity` memasukkan `opening_result + year_result` ke total ekuitas.
- Mapping khusus: kode `410070` selalu `cost`; `420069` atau subkategori `Pengurang Pendapatan`
  (dalam kategori PENDAPATAN) selalu `returns`; `410070` yang di COA berkategori PENDAPATAN
  tidak dihitung sebagai pendapatan.
- Akun dengan kategori di luar ASET/KEWAJIBAN/EKUITAS/PENDAPATAN/BEBAN atau subkategori yang
  tidak dikenali dapat memiliki `section = NULL` dan tidak masuk section/total.

### Aging AR & AP
- `cutoff` default `min(hari ini, 31 Des tahun buku)`; hanya divalidasi ≤ hari ini. `cutoff`
  tahun lampau tetap diterima; laporan memakai tahun `cutoff` untuk saldo awal COA, activity
  USP, dan rekonsiliasi.
- Item dengan `open_amount <= 0` diabaikan.
- Piutang USP tidak punya jatuh tempo (selalu bucket `undated_amount`) dan dihitung per anggota
  dari saldo awal pinjaman + mutasi `DISBURSE`/`REPAYMENT` (bukan dari tabel saldo).
- Utang usaha memakai `supplier_total` bila ada, fallback `total`; pengurangnya
  `supplier_payments.amount` (satu pembayaran per order) yang tanggalnya ≤ cutoff.
- Total `ar` = `store + usp`; `summary` selalu memuat 4 jenis (store, usp, ar, ap) walau tanpa
  item, karena baris rekonsiliasi berasal dari `ledger`.
- Ekspor memuat seluruh item tanpa paginasi; ringkasan ditulis di atas rincian.

## 5. Ketergantungan

- **`config/journal.php`** memuat `settlement.php` (karena memakai `settlement_units()` dan
  `journal_filters` butuh `business_units`); `config/settlement.php` bergantung
  `business-units.php`, `fund-posting.php`, `purchase-orders.php` (`po_valid_date`).
- **Preview & validasi**: `journal.php` memakai `coa_book_year()` (`coa.php`), `po_valid_date`
  dan `po_journal_ids` (`purchase-orders.php`), `business_unit_options` (`business-units.php`).
- **Jurnal manual**: `post_fund_journal()` (`fund-posting.php`), `next_document_number`,
  `audit`, `db_transaction` (`bootstrap.php`).
- **`trial-balance.php`** memuat `journal.php` (memakai `journal_text`, `journal_postings` data
  via SQL, `settlement_units`, `po_valid_date`).
- **`financial-statements.php`** memuat `trial-balance.php` (memakai
  `trial_balance_filters`).
- **`aging.php`** mandiri (query SQL; tidak memuat `journal.php`), tetapi endpoint memuat
  `coa.php`, `purchase-orders.php`, `aging.php`.
- **Sumber data jurnal**: semua modul posting (`04`, `05`, `07`, `08`) menulis
  `journal_entries`/`journal_lines` dengan `source_type` yang dipetakan di `journal_source_options`.
- **Ekspor**: `config/xlsx-export.php` (`xlsx_export_workbook`, `xlsx_export_row`) dan ekstensi
  PHP `ZipArchive` untuk keempat file ekspor.
- **UI**: `public/journal.js` (dialog preview jurnal dipakai modul lain), `trial-balance.js`,
  `financial-statements.js`, `aging.js`.

## Catatan Penting

- **`journal_postings` versi 025 sudah memiliki `ELSE e.business_unit_code`**, berbeda dengan
  temuan tinjauan keamanan lama yang menyebut `CASE` tanpa `ELSE`; temuan itu sudah usang untuk
  skema terkini.
- **Unit Buku Besar/RAK**: jurnal `RAK` disimpan dengan `journal_entries.business_unit_code =
  NULL`; view memetakan unit per baris (baris 1–2 = `from_unit`, 3–4 = `to_unit`). Akibatnya
  baris debit dan kredit akun perantara (`110012`/`110011`) masuk ke unit berbeda; rekap per unit
  untuk akun perantara tidak seimbang walau total global seimbang.
- **Filter unit pada Neraca Saldo memakai `default_unit` akun untuk saldo awal**, bukan saldo
  awal per unit (tabel `coa_opening_balances` tidak punya kolom unit). Bila satu akun dipakai
  lintas unit atau `default_unit` diubah setelah saldo awal diisi, saldo awal per unit bisa
  salah/berbeda dari `journal_entries.business_unit_code` mutasinya.
- **Filter unit tidak tersedia di SHU & Neraca** (laporan selalu konsolidasi); parameter `unit`
  yang dikirim klien diabaikan oleh `financial_statement_filters`.
- **`journal_filters` untuk mode `journal` tidak membatasi rentang ke satu tahun buku**; hanya
  mode `ledger` yang mensyaratkan satu tahun. Jurnal Umum dapat memfilter lintas tahun (termasuk
  tahun yang tidak aktif) selama tanggal valid. Neraca Saldo dan SHU/Neraca selalu satu tahun.
- **`ledger_summary` memakai `coa_opening_balances` tahun `substr(date_from,0,4)`**, sehingga
  Buku Besar untuk tahun selain tahun buku aktif hanya akan mengambil saldo awal tahun tsb bila
  barisnya ada; tidak ada validasi bahwa tahun yang diminta = tahun buku aktif.
- **`journal_manual_save` menyimpan `business_unit_code = NULL` di `journal_entries`**; unit
  diambil dari `manual_journals` lewat view. Query langsung ke `journal_entries` tanpa view akan
  melihat unit NULL untuk `JU`/`ADJ`.
- **`post_fund_journal` tidak memeriksa keseimbangan debit-kredit total**; jurnal manual
  memeriksa keseimbangan lebih dulu, sedangkan pemanggil otomatis mengandalkan konstruksi baris.
  CHECK DB hanya per baris (`debit > 0 XOR credit > 0`), bukan per jurnal.
- **Tidak ada trigger/constraint DB yang menjaga total debit = kredit**; kesalahan konstruksi
  baris di pemanggil baru bisa menghasilkan jurnal tidak seimbang yang hanya terdeteksi lewat
  Neraca Saldo (`balanced=false`) dan `difference` SHU/Neraca.
- **Laporan SHU memetakan kode `410070` secara hardcode ke `cost`**, walaupun di COA kode ini
  berkategori `PENDAPATAN` dengan subkategori `Pendapatan Usaha & Lainnya`. Perubahan nama/kode
  akun HPP di master COA tidak otomatis diikuti laporan ini.
- **Akun hasil (PENDAPATAN/BEBAN) tidak ditutup ke ekuitas**: Neraca menambahkan `opening_result +
  year_result` ke `equity` secara terpisah, sementara saldo akun hasil tetap muncul di laporan
  SHU. `equity` di laporan = `posted_equity + opening_result + year_result`; bila ada jurnal
  penutup manual ke akun ekuitas, bisa terjadi hitung ganda.
- **Pemetaan section**: `financial_statement_report` menghitung `assets`, `liabilities`,
  `equity` dari seluruh akun termasuk yang `section IS NULL` tidak masuk; akun dengan
  subkategori aset di luar `Aset Lancar`/`Aset Tetap` masuk `other_assets`.
- **Ekspor `financial-statements.php` memakai parameter `export=shu|neraca`**, berbeda dari
  endpoint lain yang memakai `export=xlsx`; klien harus menyesuaikan.
- **`financial_statement_filters` membuang `unit`** setelah validasi `trial_balance_filters`;
  jadi parameter `unit` tidak menyebabkan error tetapi juga tidak berefek pada laporan.
- **Ekspor SHU/Neraca tidak memiliki pengecekan batas baris Excel** seperti ekspor lain; data
  ekstrem dapat melebihi batas XLSX.
- **Aging memakai `s.dpp + s.ppn` untuk piutang Toko**, bukan `pos_receivables.open_amount` atau
  `p.gross` terbaru setelah pembulatan PPN/penyesuaian; bila `pos_sales` disesuaikan lewat
  sinkronisasi PPN/HPP atau tagihan diubah lewat jalur lain, aging dan rekonsiliasi dapat
  berbeda dari tabel `pos_receivables`.
- **Aging piutang Toko hanya mengurangi `pos_bill_payments` bertipe `RECEIVE_AR`**; transaksi
  QRIS tidak masuk aging piutang (memang bukan piutang), dan penjualan KREDIT yang sudah lunas
  penuh akan `open_amount = 0` sehingga tidak tampil. Pembayaran sebagian tidak didukung (satu
  pembayaran per penjualan), tetapi rumus `gross - p.gross` mengasumsikan pelunasan penuh.
- **Aging USP mengabaikan `DISBURSE_ELECTRO`** (hanya `posting_rule IN
  ('DISBURSE','REPAYMENT')`) dan memakai akun `110014` untuk rekonsiliasi; saldo piutang
  elektronik `110015` tidak masuk aging maupun rekonsiliasi.
- **Aging utang usaha memakai `supplier_payments.amount`**, bukan `supplier_total`/`total`
  dikurangi pembayaran parsial (sistem memang hanya satu pelunasan penuh per invoice); bila
  `supplier_total` diisi berbeda dari `total`, aging memakai `supplier_total` sebagai nilai utang
  sedangkan pembayaran memakai nilai `supplier_total` juga (lihat 04).
- **Aging `cutoff` tidak dibatasi ke tahun buku aktif**; memilih tahun lampau akan memakai saldo
  awal COA tahun tersebut (jika ada) dan activity USP tahun tersebut, tetapi `usp_loan_openings`
  dan saldo awal mungkin tidak lengkap untuk tahun lampau.
- **Aging tidak memakai filter unit**; semua unit digabung dan rekonsiliasi membandingkan total
  buku besar global.
- **`journal_history` membungkus pembacaan dalam `db_transaction`** untuk konsistensi
  snapshot (meski hanya SELECT); ini bisa menahan koneksi/transaksi lebih lama saat halaman
  besar, tetapi bukan lock eksplisit.
- **Paginasi `journal_history` dan `aging` tanpa total halaman**: jurnal mengembalikan
  `has_more` berdasarkan `LIMIT 51`; aging mengekspor seluruh item tanpa paginasi dan tanpa
  `has_more`.
- **Preview `ids` dibatasi regex maksimal 3 id** dan tiap id 1–20 digit (`[1-9][0-9]{0,19}`);
  `order_id` 1–19 digit (`[1-9][0-9]{0,18}`); `journal_detail` juga menerima id 1–20 digit.
- **`journal_source_options()` untuk filter non-preview** menampilkan semua label statis termasuk
  sumber yang belum pernah dipakai, plus `DISTINCT` sumber asing dari database; sumber asing
  tersebut tetap bisa difilter karena `source` hanya divalidasi panjang maks 24 (tidak terhadap
  daftar label), sehingga nilai `source` sembarang menghasilkan hasil kosong bukan 422.
- **`journal_filters` mode journal menerima `account` 6 digit tanpa cek keberadaan akun**; akun
  yang tidak ada menghasilkan daftar kosong (bukan 422). Mode ledger memvalidasi akun lewat
  `ledger_summary` (422 `Akun COA tidak ditemukan.`).
- **Jurnal `JU`/`ADJ` tidak dapat diedit/dihapus** lewat UI/endpoint. Reset go-live menghapus
  `manual_journals` dan jurnalnya; `go_live_reset_filters()` mencantumkan `MANUAL_JOURNAL` dalam
  daftar kode audit transaksi yang dihapus, jadi audit jurnal manual ikut terhapus pada reset.
- **`journal-export.php` memakai `journal_rows()` tanpa batas offset**; untuk Buku Besar kolom
  saldo berjalan dihitung dari `opening` summary; batas baris Excel dicek per baris iterasi.
- **Kebutuhan PHP**: laporan memakai window function (`SUM(...) OVER`) dan CTE (`WITH`), jadi
  memerlukan MySQL 8+/MariaDB 10.2+ (sesuai skema yang sudah memakai `CHECK`). `xlsx` butuh
  `ZipArchive`.
