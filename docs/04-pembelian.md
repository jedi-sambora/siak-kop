# 04 — Pembelian

## 1. Tujuan & Alur Bisnis Singkat

Modul pembelian mengelola siklus pengadaan barang ke supplier sampai lunas:

1. **Purchase Order (PO)** dibuat untuk supplier dan unit usaha tertentu (`DRAFT_PO`), berisi
   1–100 baris barang aktif dengan qty dan harga. PO dapat dibatalkan hanya saat masih `DRAFT_PO`.
2. **Penerimaan Barang (BAPB)** dapat dilakukan dengan dua jalur:
   - **BAPB via PO**: PO berstatus `DRAFT_PO` diterima (boleh sebagian qty per baris) → status PO
     `RECEIVED_GR`; stok bertambah dan jurnal persediaan/GR-IR dibuat.
   - **BAPB tanpa PO** (`direct-goods-receipts.php`): penerimaan langsung atas barang aktif dan
     supplier tanpa PO; tetap menambah stok dan membuat jurnal `BAPB`.
3. **Retur pembelian**:
   - **Retur sebelum invoice**: dari PO berstatus `RECEIVED_GR`, mengurangi stok dan membuat jurnal
     `BAPB_RETURN`; dicatat di header `purchase_returns`.
   - **Retur tambahan saat invoice**: baris qty retur pada form invoice dicatat ke
     `inventory_movements` dengan sumber `PO_RETURN` memakai nomor invoice.
4. **Invoice supplier**: PO `RECEIVED_GR` dicocokkan dengan BAPB, retur, PPN, dan optional
   penyesuaian (adjustment) selisih nilai invoice. Status PO menjadi `INVOICED`; jurnal
   `PO_INVOICE` dibuat.
5. **Pelunasan supplier**: PO `INVOICED` dicatat pelunasan penuh sesuai nilai invoice supplier
   (`supplier_total` bila ada, else `total`). Status PO menjadi `PAID`; bila nilai nol, dokumen
   tetap diterbitkan sebagai penutupan tanpa akun/jurnal.

Tidak ada jalur edit/hapus untuk BAPB, retur, invoice, atau pelunasan; koreksi dilakukan dengan
dokumen baru (retur/adjustment) atau pembatalan PO sebelum diproses.

## 2. Struktur File & Endpoint

### File

| File | Isi |
|------|-----|
| `config/purchase-orders.php` | `po_can_cancel`, `po_cancel`, `po_ppn_rate`, `po_valid_date`, `po_returns_ready`, `po_journal_ids`, `po_list`, `po_validate`, `purchase_validate_lines`, `po_save` |
| `config/goods-receipts.php` | `po_can_receive`, `receipt_quantity_milli`, `receipt_validate_header`, `receipt_check_accounts`, `receipt_post_journal`, `po_receive`, `po_receipt`, `po_journal_lines` |
| `config/direct-goods-receipts.php` | `direct_receipt_save`, `direct_receipt_by_key`, `direct_receipt_list`, `direct_receipt_detail` |
| `config/purchase-returns.php` | `po_return_lines`, `po_return_summary`, `po_return_history`, `po_validate_return_rows`, `po_post_return_movements`, `po_post_return` |
| `config/supplier-invoices.php` | `po_can_invoice`, `po_post_invoice`, `po_invoice` |
| `config/supplier-payments.php` | `po_can_pay`, `po_payment_accounts`, `po_post_payment`, `po_payment` |
| `public/purchase-orders.php` | Endpoint tunggal PO + turunannya (list/detail/save/cancel/receive/return/invoice/pay) |
| `public/direct-goods-receipts.php` | Endpoint BAPB tanpa PO (list/detail/save) |
| `public/purchase-orders.js`, `public/direct-goods-receipts.js` | UI modul pembelian dan penerimaan tanpa PO |

### Endpoint `public/purchase-orders.php`

Auth: sesi + modul `pembelian`. POST wajib CSRF. Method selain GET/POST → 405.

| Metode | Parameter / Aksi | Auth tambahan | Hasil |
|--------|------------------|---------------|-------|
| GET | `?list_only=1` | modul `pembelian` | `orders, page, page_size, pages, total, date_from, date_to, can_cancel, can_receive, can_return, can_invoice, can_pay` |
| GET | tanpa `list_only` | modul `pembelian` | Data list + `suppliers`, `items` (aktif dengan satuan), `units`, `can_receive_without_po`, `invoice_accounts`, `payment_accounts`, `ppn_rate`, `today` |
| GET | `?id=<id>` | modul `pembelian` | Detail PO: header + `lines` (dengan qty diterima/retur/sisa), `receipt`, `return_summary`, `return_history`, `invoice`, `payment` sesuai status |
| POST | `action=save` (default) | modul `pembelian` | `po_validate` → `po_save`; 201 create / 200 update |
| POST | `action=cancel` | `po_can_cancel`: role mentah `ADMIN` | 200 |
| POST | `action=receive` | `po_can_receive`: role_code `ACCOUNTING`/`GUDANG_TOKO` | 201 |
| POST | `action=return` | `po_can_receive` + migrasi 031 tersedia | 201 |
| POST | `action=invoice` | `po_can_invoice`: role_code `ACCOUNTING`/`PAJAK` | 201 |
| POST | `action=pay` | `po_can_pay`: role_code `ACCOUNTING` | 201 |

Field POST mengikuti `action`:

- **save**: `id` (kosong = create), `revision` (wajib saat edit), `document_date`, `supplier_code`,
  `unit`, `notes`, `lines` (JSON array `{sku, quantity, unit_price}`).
- **cancel**: `id`, `revision`.
- **receive**: `id`, `revision`, `receipt_date`, `delivery_note`, `quantities` (JSON objek
  `{sku: qty}` untuk **semua** baris PO).
- **return**: `id`, `revision`, `return_date`, `notes`, `quantities` (JSON objek `{sku: qty}`).
- **invoice**: `id`, `revision`, `invoice_date`, `supplier_invoice_number`, `tax_invoice_number`,
  `invoice_total`, `returns` (JSON objek `{sku: qty}`, wajib minimal satu key), `adjustments`
  (opsional, JSON array `{account_code, amount}`).
- **pay**: `id`, `revision`, `payment_date`, `account_code`, `payment_reference`.

### Endpoint `public/direct-goods-receipts.php`

Auth: sesi + modul `pembelian` + `po_can_receive` (role_code `ACCOUNTING`/`GUDANG_TOKO`).
POST wajib CSRF.

| Metode | Parameter | Hasil |
|--------|-----------|-------|
| GET | `?list_only=1` | `receipts, page, pages, total` (20/halaman) |
| GET | tanpa `list_only` | Data list + `suppliers`, `items` (aktif), `units`, `today` |
| GET | `?number=BAPB-YYYYMM-NNNN` | Detail BAPB tanpa PO + `lines` + `journal` |
| POST | `request_key`, `receipt_date`, `delivery_note`, `supplier_code`, `unit`, `lines` (JSON `{sku, quantity, unit_price}`) | 201 `{document_number, message}`; idempoten berdasarkan `(received_by, request_key)` |

## 3. Tabel Database & Relasi

### Header / Dokumen

#### `purchase_orders` (PO)
- **PK**: `id BIGINT UNSIGNED AUTO_INCREMENT`.
- **Kolom**: `document_number VARCHAR(32) UNIQUE`, `document_date DATE`, `supplier_code VARCHAR(24)`,
  `supplier_name VARCHAR(160)` (snapshot), `pkp_status VARCHAR(7)`, `ppn_percent DECIMAL(9,6)`,
  `notes VARCHAR(500)`, `status VARCHAR(20) DEFAULT 'DRAFT_PO'`, `dpp DECIMAL(20,2)`,
  `ppn DECIMAL(20,2)`, `revision INT UNSIGNED DEFAULT 1`,
  `unit_code VARCHAR(24) NOT NULL DEFAULT 'UNIT TOKO'` (024/025).
- **FK**: `supplier_code` → `suppliers(code)` (011); `unit_code` → `business_units(code)` (025).
- **Operasi**: `SELECT` list/detail/lock `FOR UPDATE`; `INSERT` create; `UPDATE` edit (semua field
  header, revision+1), status (`RECEIVED_GR`, `INVOICED`, `PAID`, `CANCELLED`), dan `revision+1` pada
  retur; `DELETE` tidak dipakai.

#### `goods_receipts` (BAPB via PO)
- **PK**: `order_id BIGINT UNSIGNED` (satu PO hanya bisa punya satu BAPB).
- **Kolom**: `document_number VARCHAR(32) UNIQUE`, `receipt_date DATE`, `delivery_note VARCHAR(80)`,
  `dpp DECIMAL(20,2)`, `journal_id BIGINT UNSIGNED NOT NULL UNIQUE`, `received_by INT UNSIGNED`.
- **FK**: `order_id` → `purchase_orders(id)`, `journal_id` → `journal_entries(id)`,
  `received_by` → `user(id_user)`. **CHECK** `dpp > 0`.
- **Operasi**: `SELECT`; `INSERT`; tidak ada `UPDATE`/`DELETE` dari aplikasi.

#### `direct_goods_receipts` (BAPB tanpa PO)
- **PK**: `document_number VARCHAR(32)`.
- **Kolom**: `request_key CHAR(32)`, `receipt_date DATE`, `supplier_code VARCHAR(24)`,
  `supplier_name VARCHAR(160)`, `delivery_note VARCHAR(80)`, `dpp DECIMAL(20,2)`,
  `journal_id BIGINT UNSIGNED NOT NULL UNIQUE`, `received_by INT UNSIGNED`.
- **Unik**: `(received_by, request_key)`; indeks `(receipt_date, document_number)`.
- **FK**: `supplier_code` → `suppliers(code)`, `journal_id` → `journal_entries(id)`,
  `received_by` → `user(id_user)`. **CHECK** `dpp > 0`.
- **Operasi**: `SELECT` list/detail/idempotensi; `INSERT`; tidak ada `UPDATE`/`DELETE`.

#### `supplier_invoices` (invoice)
- **PK**: `order_id BIGINT UNSIGNED` (satu PO satu invoice).
- **Kolom**: `document_number VARCHAR(32) UNIQUE`, `supplier_code VARCHAR(24)`,
  `supplier_invoice_number VARCHAR(80)`, `invoice_date DATE`, `tax_invoice_number VARCHAR(80) NULL`,
  `payment_days SMALLINT UNSIGNED`, `due_date DATE`, `receipt_dpp DECIMAL(20,2)`,
  `return_dpp DECIMAL(20,2)`, `net_dpp DECIMAL(20,2)`, `ppn DECIMAL(20,2)`,
  `total DECIMAL(20,2)` (total hasil pencocokan), `supplier_total DECIMAL(20,2) NULL` (029, nilai
  invoice supplier), `journal_id BIGINT UNSIGNED NOT NULL UNIQUE`, `recorded_by INT UNSIGNED`.
- **Unik**: `(supplier_code, supplier_invoice_number)`.
- **FK**: `order_id` → `goods_receipts(order_id)` (sekaligus ke PO), `supplier_code` →
  `suppliers(code)`, `journal_id` → `journal_entries(id)`, `recorded_by` → `user(id_user)`.
- **CHECK**: `return_dpp >= 0 AND net_dpp >= 0 AND ppn >= 0 AND total = net_dpp + ppn`;
  `chk_supplier_invoice_supplier_total`: `supplier_total >= 0`.
- **Operasi**: `SELECT`; `INSERT`; tidak ada `UPDATE`/`DELETE` dari aplikasi.

#### `supplier_payments` (pelunasan)
- **PK**: `order_id BIGINT UNSIGNED` (satu invoice satu pelunasan).
- **Kolom**: `document_number VARCHAR(32) UNIQUE`, `payment_date DATE`, `account_code VARCHAR(6) NULL`,
  `amount DECIMAL(20,2)`, `payment_reference VARCHAR(80)`, `journal_id BIGINT UNSIGNED NULL UNIQUE`,
  `recorded_by INT UNSIGNED`.
- **FK**: `order_id` → `supplier_invoices(order_id)`, `account_code` → `coa_accounts(code)`,
  `journal_id` → `journal_entries(id)`, `recorded_by` → `user(id_user)`.
- **CHECK**: `(amount > 0 AND account_code IS NOT NULL AND journal_id IS NOT NULL) OR
  (amount = 0 AND account_code IS NULL AND journal_id IS NULL)`.
- **Operasi**: `SELECT`; `INSERT`; tidak ada `UPDATE`/`DELETE`.

#### `purchase_returns` (header retur sebelum invoice)
- **PK**: `document_number VARCHAR(32)`.
- **Kolom**: `order_id BIGINT UNSIGNED`, `return_date DATE`, `notes VARCHAR(200)`,
  `dpp DECIMAL(20,2)`, `journal_id BIGINT UNSIGNED NULL UNIQUE`, `recorded_by INT UNSIGNED`.
- **FK**: `order_id` → `goods_receipts(order_id)`, `journal_id` → `journal_entries(id)`,
  `recorded_by` → `user(id_user)`. **CHECK** `dpp >= 0`.
- **Operasi**: `SELECT` list/history/summary; `INSERT`; tidak ada `UPDATE`/`DELETE`.
- **Catatan**: detail baris retur tidak disimpan di tabel ini; dibaca dari `inventory_movements`
  dengan `source_type='BAPB_RETURN'` dan `source_number=document_number`.

### Detail & Mutasi

#### `purchase_order_lines`
- **PK**: `(order_id, line_number)`; **UNIQUE** `(order_id, sku)`.
- **Kolom**: `sku VARCHAR(40)`, `item_name VARCHAR(160)` (snapshot), `unit_code VARCHAR(32)`
  (snapshot), `quantity DECIMAL(9,3)`, `unit_price DECIMAL(11,2)`,
  `line_total DECIMAL(20,2) GENERATED ALWAYS AS (ROUND(quantity * unit_price, 2)) STORED`.
- **FK**: `order_id` → `purchase_orders(id)`, `sku` → `items(sku)`, `unit_code` →
  `item_units(code)`. **CHECK** `quantity > 0`, `unit_price > 0`.
- **Operasi**: `SELECT`; `DELETE` seluruh baris lama saat update PO lalu `INSERT` ulang.

#### `direct_goods_receipt_lines`
- **PK**: `(document_number, line_number)`.
- **Kolom**: `item_name VARCHAR(160)`, `unit_price DECIMAL(11,2)`.
- **FK**: `document_number` → `direct_goods_receipts(document_number)`. **CHECK** `unit_price > 0`.
- **Operasi**: `SELECT` join `inventory_movements` untuk merekonstruksi SKU/satuan/qty/dpp;
  `INSERT`; tidak ada `UPDATE`/`DELETE`.
- Tidak menyimpan sku/qty/satuan; data tersebut hanya ada di `inventory_movements` dengan
  `source_type='BAPB'`, `source_number=document_number`, `source_line=line_number`.

### Tabel terkait yang ditulis

- **`journal_entries`** (`source_type`, `source_number`, `journal_date`, `description`,
  `business_unit_code`): INSERT untuk `BAPB`, `BAPB_RETURN`, `PO_INVOICE`, `PO_PAYMENT`; nomor seri
  dokumen menjadi `source_number`.
- **`journal_lines`** (`journal_id`, `line_number`, `account_code`, `debit`, `credit`): INSERT
  baris jurnal; lihat aturan jurnal di bagian 4.
- **`inventory_movements`** (`source_type`, `source_number`, `source_line`, `movement_date`, `sku`,
  `unit_code`, `business_unit_code`, `quantity`, `dpp`): INSERT mutasi stok `BAPB` (+),
  `BAPB_RETURN` (−), `PO_RETURN` (−).
- **`document_sequences`**: sequence `PO`, `BAPB`, `RET`, `INV`, `PAY`.
- **`audit_log`**: kode `PO_CREATE`, `PO_UPDATE`, `PO_CANCEL`, `PO_RECEIVE`, `DIRECT_RECEIVE`,
  `PO_RETURN`, `PO_INVOICE`, `PO_PAYMENT`, `PO_CLOSE_ZERO`.

## 4. Aturan Validasi & Logika Khusus

### Umum & penomoran
- Format nomor:
  - PO `PO-YYYYMM-NNNN` (bulan tanggal PO),
  - BAPB `BAPB-YYYYMM-NNNN` (bulan tanggal terima),
  - Retur `RET-YYYYMM-NNNN`,
  - Invoice `INV-YYYYMM-NNNN`,
  - Pelunasan `PAY-YYYYMM-NNNN`.
- Semua tanggal divalidasi `po_valid_date()` (format `YYYY-MM-DD` + `checkdate`).
- Semua aksi tulis memakai `db_transaction()`.
- `po_returns_ready()` mengecek keberadaan tabel `purchase_returns` di `information_schema`.

### PO (`purchase-orders.php`)
- `po_ppn_rate()` membaca `app_settings.ppn_percent`; wajib angka 0–100 dengan maks 6 desimal.
- Validasi input:
  - `id` harus angka positif maks 19 digit; `revision` digit wajib bila `id` ada.
  - `document_date` valid.
  - `unit` harus ada di `business_units()`.
  - `supplier_code` uppercase regex `[A-Z0-9][A-Z0-9-]{0,23}`; `notes` maks 500 karakter
    (boleh newline).
  - `lines` JSON array **wajib 1–100 baris**, index berurutan, SKU unik per PO, SKU uppercase
    `[A-Z0-9][A-Z0-9._-]{0,39}`, `quantity` string `0–999999` maks 3 desimal dan `> 0`,
    `unit_price` string maks 9 digit maks 2 desimal dan `> 0`.
- Simpan PO:
  - **Create**: tidak mengecek apakah supplier ada sebelum transaksi? (dicek di dalam transaksi
    `SELECT ... FOR SHARE`; gagal → 422). Snapshot `supplier_name`, `pkp_status`, `ppn_percent`
    (0 untuk NON-PKP), `unit_code`. Untuk tiap baris SKU baru diambil snapshot `name` dan `unit`
    dari `items` aktif (`FOR SHARE`). Baris existing (saat edit) mempertahankan snapshot
    `item_name`/`unit_code` meskipun master berubah.
  - **Edit**: hanya PO `DRAFT_PO` dan `revision` cocok; tahun `document_date` harus sama dengan
    tahun pada nomor dokumen; bila nomor berpola `PO-YYYYMM-NNNN`, bulan tanggal harus sama dengan
    bulan nomor dokumen; semua baris dihapus lalu di-insert ulang.
  - `dpp = SUM(line_total)`, `ppn = ROUND(dpp * ppn_percent / 100, 2)`.
  - Audit `PO_CREATE`/`PO_UPDATE`. Update menaikkan `revision + 1` (create revision default 1).
- **Batalkan PO**:
  - Hanya `po_can_cancel` = `strtoupper(trim($user['role'])) === 'ADMIN'` (role mentah, bukan
    `role_code`).
  - Hanya status `DRAFT_PO` + `revision` cocok → `CANCELLED`, `revision + 1`, audit `PO_CANCEL`.
- **List**: default rentang tanggal = awal–akhir bulan berjalan bila `date_from`/`date_to` tidak
  dikirim. Filter `q` (cari nomor PO/BAPB/nama supplier, LOCATE), `status` salah satu
  `DRAFT_PO|RECEIVED_GR|INVOICED|PAID|CANCELLED`, paginasi 10/20/50. `has_returns` dihitung hanya
  bila tabel `purchase_returns` ada.

### BAPB via PO (`goods-receipts.php`)
- Role: `role_code` ∈ {`ACCOUNTING`, `GUDANG_TOKO`}.
- Header: `receipt_date` valid dan **≤ hari ini**; `delivery_note` maks 80 karakter non-kontrol.
- Input `quantities`: JSON objek `{sku: qty}`, jumlah key harus sama dengan jumlah baris PO.
  Setiap qty string `0–999999` maks 3 desimal, `0 ≤ qty ≤ qty PO`, minimal satu qty > 0.
- Di dalam transaksi:
  - Lock PO `FOR UPDATE`; wajib `DRAFT_PO` + revision cocok.
  - `inventory_posting_period(unit, date)` (validasi periode stok; lihat 06).
  - `receipt_date ≥ document_date` PO; tahun `receipt_date` harus sama dengan `coa_book_year()`.
  - `receipt_check_accounts()`: COA `110017` (Persediaan) dan `210040` (GR/IR) wajib ada.
  - Mutasi `inventory_movements` `source_type='BAPB'`: hanya baris qty > 0; `quantity=+qty`,
    `dpp=ROUND(qty * unit_price, 2)`, `business_unit_code=unit_code PO`, `source_line=line_number PO`.
  - Total `dpp = SUM(dpp)` mutasi BAPB tersebut; harus > 0.
  - Jurnal `BAPB`: `D 110017` sebesar `dpp`, `K 210040` sebesar `dpp`, unit = unit PO.
  - Insert `goods_receipts` (PK `order_id`), update PO menjadi `RECEIVED_GR` + `revision+1`.
  - Audit `PO_RECEIVE`.
- **Penting**: karena `goods_receipts.order_id` adalah PK, hanya bisa ada satu BAPB per PO. Qty
  parsial tetap mengubah status PO menjadi `RECEIVED_GR` dan mengunci sisa qty (tidak ada BAPB
  kedua untuk PO yang sama).

### BAPB tanpa PO (`direct-goods-receipts.php`)
- Idempotensi: `request_key` wajib 32 hex lowercase. Bila `(received_by, request_key)` sudah ada,
  langsung mengembalikan `document_number` lama (tanpa membuat dokumen/mutasi/jurnal baru).
  Bila terjadi exception saat transaksi (mis. balapan request), dicek ulang `direct_receipt_by_key`
  dan bila ada mengembalikan nomor lama.
- Validasi header sama seperti BAPB via PO (`receipt_date ≤ hari ini`, `delivery_note ≤ 80`), plus
  tahun harus tahun buku aktif.
- `supplier_code` wajib terdaftar; `unit` harus ada di `business_units()`.
- `lines` memakai `purchase_validate_lines()` (1–100 baris, SKU unik, qty/harga > 0). Qty boleh
  desimal 3 digit; harga maks 2 desimal. SKU harus aktif.
- Transaksi:
  - `inventory_posting_period($unit, $date)`.
  - Supplier `FOR SHARE`; semua item aktif dicek `FOR SHARE`.
  - Akun `110017`/`210040` wajib ada.
  - Mutasi `inventory_movements` `BAPB` per baris (`unit_code` = satuan item, `quantity=+qty`,
    `dpp=ROUND(qty*unit_price,2)`, `business_unit_code=unit`).
  - Jurnal `BAPB` D 110017 / K 210040 sebesar total dpp, unit = unit input.
  - Insert header + detail `direct_goods_receipt_lines` (`item_name`, `unit_price`).
  - Audit `DIRECT_RECEIVE`.
- Detail GET merekonstruksi baris dari `direct_goods_receipt_lines` + `inventory_movements`; list
  menampilkan unit usaha dari `journal_entries.business_unit_code`.

### Retur sebelum invoice (`purchase-returns.php`)
- Role: `po_can_receive` (`ACCOUNTING`/`GUDANG_TOKO`); wajib tabel `purchase_returns` ada.
- Header: `return_date` valid, ≤ hari ini, tahun buku aktif; `notes` wajib 1–200 karakter;
  `quantities` JSON objek `{sku: qty}` maks 100 key.
- Lock PO `FOR UPDATE`; wajib status `RECEIVED_GR` + revision cocok; `inventory_lock_unit`.
- Tanggal retur harus ≥ tanggal BAPB dan ≥ tanggal retur terakhir PO.
- Per baris PO:
  - `received_quantity` = qty BAPB (`inventory_movements` BAPB baris tsb; qty hanya yang diterima).
  - `prior_return_quantity` = jumlah retur sebelumnya (`BAPB_RETURN`) untuk baris tsb.
  - `returnable_quantity = received - prior_return_quantity`.
  - Qty retur `0 ≤ qty ≤ returnable_quantity`, maks 3 desimal; minimal satu > 0.
  - `inventory_require_quantity(unit, period, date, sku, unit_code, qty)` cek stok cukup
    (termasuk backdated).
- Mutasi `BAPB_RETURN`: `quantity=-qty`; `dpp` dihitung **kumulatif** agar retur penuh persis
  membalik DPP BAPB: `dpp = prior_return_dpp - ROUND((prior_return_qty + qty) * unit_price, 2)`
  (disimpan sebagai nilai negatif karena `prior_return_dpp` adalah DPP kumulatif positif).
  Total `dpp` retur = `-SUM(dpp mutasi)` (positif).
- Bila `dpp > 0`: jurnal `BAPB_RETURN` via `post_fund_journal`: `D 210040`, `K 110017`, unit PO.
  Bila `dpp = 0`, `journal_id = NULL`.
- Insert `purchase_returns` + update `purchase_orders.revision + 1` + audit `PO_RETURN`.
- Ringkasan retur: `SUM(dpp)` dan `MAX(return_date)` pada `purchase_returns`.
- Riwayat retur: join `purchase_returns` → `inventory_movements` (`BAPB_RETURN`) →
  `purchase_order_lines`.

### Invoice supplier (`supplier-invoices.php`)
- Role: `role_code` ∈ {`ACCOUNTING`, `PAJAK`}.
- Validasi input:
  - `id` angka positif, `revision` digit.
  - `invoice_date` valid, ≤ hari ini, tahun buku aktif.
  - `supplier_invoice_number` 1–80 non-kontrol; `tax_invoice_number` 0–80 non-kontrol.
  - `invoice_total` angka 0–18 digit maks 2 desimal (boleh 0).
  - `returns` JSON objek, **wajib minimal satu key**, maks 100; tiap qty akan divalidasi terhadap
    sisa retur.
  - `adjustments` opsional: bila key ada, `json_decode` **tanpa `true`** → objek `stdClass`
    (array of objek); maks 100 baris; tiap baris wajib `account_code` string 1–6 karakter
    non-kontrol dan `amount` string angka positif (mengandung 1–9) maks 2 desimal.
- Di dalam transaksi:
  - Lock PO `FOR UPDATE`; wajib `RECEIVED_GR` + revision cocok; `inventory_lock_unit`.
  - Ambil BAPB (`receipt_date`, `dpp`) dan validasi `invoice_date ≥ receipt_date`.
  - Supplier PKP wajib mengisi `tax_invoice_number`; NON-PKP wajib kosong.
  - Cek duplikat `(supplier_code, supplier_invoice_number)` `FOR UPDATE` → 409.
  - `payment_days` supplier; `due_date = invoice_date + payment_days`.
  - `invoice_date ≥ last retur date` (bila ada retur).
  - Qty retur pada `returns` divalidasi dengan `po_validate_return_rows()` (sisa `returnable`
    BAPB retur; cek stok). Retur tambahan dicatat sebagai mutasi `PO_RETURN` dengan
    `source_number = document_number invoice` dan `source_line = line_number PO`; DPP dihitung
    kumulatif seperti retur biasa dan totalnya `additionalReturn = -SUM(dpp)`.
  - Perhitungan:
    - `remaining = receipt_dpp - priorReturns.dpp`
    - `returned = priorReturns.dpp + additionalReturn`
    - `net = remaining - additionalReturn` = `receipt_dpp - returned`
    - `ppn = ROUND(net * ppn_percent/100, 2)` untuk PKP, 0 untuk NON-PKP
    - `total = net + ppn` (total hasil pencocokan)
    - `supplier_total = invoice_total` (nilai invoice supplier)
    - Validasi `ABS(supplier_total - total) == SUM(adjustment amounts)`. Bila tidak cocok → 422.
  - Jurnal `PO_INVOICE` via `post_fund_journal`:
    - Bila `remaining > 0`: `D 210040` sebesar `remaining`.
    - Bila `additionalReturn > 0`: `K 110017` sebesar `additionalReturn`.
    - Bila `ppn > 0`: `D 110025` sebesar `ppn`.
    - Bila `supplier_total > 0`: `K 210039` sebesar `supplier_total`.
    - Untuk tiap adjustment: bila `submitted > total` (invoice supplier lebih besar), adjustment
      di-**debit**; bila lebih kecil, di-**kredit** sebesar `amount`, akun = `account_code`.
  - Insert `supplier_invoices`; update PO `INVOICED` + revision+1; audit `PO_INVOICE`.
  - Nomor `INV` juga dipakai sebagai `source_number` mutasi `PO_RETURN` (tidak menghasilkan jurnal
    terpisah).
- Detail PO hanya memuat invoice untuk status `INVOICED`/`PAID`; menampilkan `matched_total`
  (`total`) dan `total` (`COALESCE(supplier_total,total)`).

### Pelunasan supplier (`supplier-payments.php`)
- Role: `role_code === 'ACCOUNTING'`.
- Validasi: `id` angka positif, `revision` digit, `payment_date` valid ≤ hari ini dan tahun buku
  aktif, `payment_reference` 0–80 karakter non-kontrol.
- Di dalam transaksi:
  - Lock PO `FOR UPDATE`; wajib `INVOICED` + revision cocok.
  - Ambil invoice (`document_number`, `invoice_date`, `COALESCE(supplier_total,total) AS total`);
    `payment_date ≥ invoice_date`.
  - `amount` = total invoice (pelunasan selalu penuh; tidak ada pembayaran sebagian).
  - Bila `amount != '0.00'`: `account_code` wajib salah satu akun COA kategori `ASET` dengan kode
    `110001`–`110007` atau `110009` (dicek `po_payment_accounts($code)` dengan `LOCK IN SHARE MODE`);
    akun `210039` (Utang Usaha) wajib ada.
  - Bila `amount === '0.00'`: `account_code` wajib kosong; tidak membuat akun/jurnal; audit
    `PO_CLOSE_ZERO`.
  - Nomor `PAY`; bila ada nilai: jurnal `PO_PAYMENT` `D 210039` / `K account_code`, unit PO;
    `journal_id` diisi. Insert `supplier_payments`; update PO `PAID` + revision+1; audit
    `PO_PAYMENT` atau `PO_CLOSE_ZERO`.

### Daftar akun pembayaran & akun tetap pembelian
- Akun pembayaran pelunasan: `110001`–`110007`, `110009` (kategori ASET).
- Akun jurnal pembelian: `110017` Persediaan, `210040` GR/IR, `110025` PPN Masukan, `210039` Utang
  Usaha. Semua harus ada di COA sebelum transaksi terkait (kecuali 110017/210040 dicek saat BAPB,
  210039 dicek saat pelunasan/insert FK jurnal; 110025 dibutuhkan saat ada PPN di invoice).

### Status PO
`DRAFT_PO` → (`CANCELLED` | `RECEIVED_GR`) → `INVOICED` → `PAID`. Retur hanya saat `RECEIVED_GR`;
tidak ada transisi mundur.

## 5. Ketergantungan

- **Master**: `suppliers` (PKP, payment_days, nama snapshot), `items` + `item_units` (harga,
  satuan, nama), `business_units` (unit PO dan validasi), `coa_accounts` (akun jurnal/payment),
  `app_settings.ppn_percent` dan `book_year` (via `coa_book_year()`).
- **Inventori**: `goods-receipts.php`, `direct-goods-receipts.php`, `purchase-returns.php` memakai
  `inventory.php` (`inventory_posting_period`, `inventory_lock_unit`,
  `inventory_require_quantity`).
- **Jurnal**: `receipt_post_journal` (BAPB) insert `journal_entries`/`journal_lines` langsung;
  retur dan invoice memakai `post_fund_journal()` dari `config/fund-posting.php`; pelunasan insert
  jurnal langsung. `public/purchase-orders.php` juga memuat `config/coa.php` untuk `coa_book_year`
  / opsi COA.
- **Dokumen**: `document_sequences` melalui `next_document_number`; `audit_log` untuk seluruh
  aksi.
- **UI**: `public/purchase-orders.js` dan `public/direct-goods-receipts.js`; route khusus
  `#pembelian/penerimaan-tanpa-po` di `public/app.js`.
- **Laporan/aging**: data PO/invoice/payment/retur dibaca `aging.php`, `financial-statements.php`,
  `journal.php` (sumber `BAPB`, `BAPB_RETURN`, `PO_INVOICE`, `PO_PAYMENT`).
- **Reset go-live**: seluruh tabel modul ini dihapus oleh `go-live-reset.php`; lihat 02.

## Catatan Penting

- **Hak batalkan PO hanya `role` mentah `ADMIN`** (`po_can_cancel`), sementara aksi lain memakai
  `role_code`. Role `ADMIN` dipetakan menjadi `ACCOUNTING` di `current_user()`, sehingga user
  ber-role `admin` di database tetap `role='admin'` dan bisa lolos `strtoupper(role)==='ADMIN'`,
  tetapi user yang dibuat lewat UI selalu ber-role `'OPERATOR'` dan tidak bisa membatalkan PO.
  Ini inkonsisten dengan RBAC berbasis fitur.
- **Pembuatan PO tidak memvalidasi tanggal terhadap hari ini maupun tahun buku aktif**
  (`po_save` create hanya memeriksa format tanggal; edit hanya memeriksa tahun/bulan nomor
  dokumen). PO bertanggal masa depan atau tahun lain bisa dibuat; tahun aktif baru dicek saat BAPB.
- **Hanya satu BAPB per PO** karena `goods_receipts.order_id` adalah PK. Penerimaan parsial
  mengubah status PO menjadi `RECEIVED_GR` dan sisa qty tidak bisa diterima lagi lewat PO
  (tidak ada BAPB kedua). Ini membatasi bisnis penerimaan bertahap.
- **`po_receive` tidak mengecek `receipt_date` tahun aktif sebelum transaksi**, tetapi di dalam
  transaksi mengecek tahun aktif dan periode stok; validasi header hanya ≤ hari ini.
- **`po_receive` tidak memeriksa `received_by`/supplier di backend selain role**; siapa pun dengan
  role `ACCOUNTING`/`GUDANG_TOKO` dan akses modul dapat menerima PO unit mana pun.
- **`receipt_quantity_milli()` tidak memvalidasi input `null`/non-string secara ketat pada jalur
  pemanggil**: qty wajib string pada PO receive/return, tetapi fungsi mengasumsikan format sudah
  valid; input divalidasi regex di pemanggil.
- **`direct_goods_receipt_lines` tidak menyimpan SKU/qty/satuan**; detail BAPB tanpa PO hanya
  direkonstruksi dengan join ke `inventory_movements` (`source_type='BAPB'`, `source_number`,
  `source_line`). Bila suatu saat ada mutasi BAPB lain dengan nomor sama (tidak mungkin karena
  nomor unik), join bisa ambigu.
- **Retur tambahan pada invoice (`PO_RETURN`) tidak tampil di `po_return_summary`/`po_return_history`**,
  karena keduanya hanya membaca `purchase_returns`/`BAPB_RETURN`; hanya `return_dpp` pada invoice
  dan mutasi yang mencatatnya. `po_return_lines` membaca `PO_RETURN` untuk `returned_quantity`,
  tetapi rumusnya salah (lihat berikut).
- **Bug perhitungan `returned_quantity` di `po_return_lines`**:
  `priorQuantity - COALESCE(rt.quantity,0)`. Mutasi `PO_RETURN` disimpan dengan `quantity` negatif,
  sehingga `-COALESCE(rt.quantity,0)` bernilai positif dan `returned_quantity` **bertambah**, bukan
  berkurang. Nilai ini juga dipakai pada `returnable_quantity`? Tidak — `returnable_quantity`
  hanya mengurangi `priorQuantity` (retur `BAPB_RETURN`), `rt.quantity` hanya di `returned_quantity`.
  Jadi tidak memengaruhi validasi, tetapi tampilan/angka `returned_quantity` di detail PO salah.
- **`returnable_quantity` hanya menghitung retur `BAPB_RETURN` (sebelum invoice)**; retur yang
  dicatat lewat invoice (`PO_RETURN`) tidak mengurangi `returnable_quantity`. Ini sesuai alur
  (retur invoice hanya sekali saat invoice) tetapi perlu dipahami saat membaca detail PO.
- **`purchase_returns` hanya menyimpan header**; detail diambil dari `inventory_movements`. Tidak
  ada tabel `purchase_return_lines`.
- **`supplier_invoices`: `adjustments` di-decode tanpa `true`** sehingga menjadi array objek
  `stdClass`, lalu diakses `$line->account_code`. Bila klien mengirim array asosiatif/objek yang
  bukan list, perilaku tetap mengikuti iterasi objek; validasi `is_array($adjustments)` gagal untuk
  `null` (field kosong → `json_decode('')` menghasilkan `null` hanya bila key `adjustments` ada
  dengan string kosong → 422). Bila key tidak dikirim, `array()` dipakai.
- **Adjustment invoice hanya divalidasi akunnya sebagai string 1–6 karakter**, tidak dicek
  keberadaan akun di `coa_accounts` sebelum `post_fund_journal`; akun tak dikenal akan memicu
  kegagalan FK/query (503) atau error domain di `post_fund_journal` (lihat `fund-posting.php`).
  Arah adjustment (debit/kredit) ditentukan dari perbandingan total supplier vs total hasil
  pencocokan; tidak ada validasi per baris bahwa akun sesuai sifat selisih.
- **`supplier_invoices` menyimpan `total = net + ppn` (hasil cocok) dan `supplier_total` = nilai
  invoice supplier**; pelunasan memakai `COALESCE(supplier_total,total)`. Laporan/aging yang
  membaca `supplier_invoices.total` akan melihat nilai hasil cocok, bukan nilai invoice supplier
  bila ada adjustment.
- **Pelunasan hanya penuh** dan hanya satu dokumen per invoice (`supplier_payments.order_id` PK);
  tidak ada pembayaran sebagian/bertahap. Untuk invoice bernilai nol, pelunasan tercatat sebagai
  `PO_CLOSE_ZERO` dengan `account_code`/`journal_id` NULL.
- **`po_payment_accounts()` untuk pengecekan satu akun memakai `LOCK IN SHARE MODE`**; daftar akun
  yang boleh dipakai juga hanya `kategori = 'ASET'` kode tertentu. Bila COA belum lengkap, pelunasan
  gagal.
- **`po_post_invoice` dan `po_post_payment` tidak memeriksa apakah tanggal berada dalam periode
  stok** (tidak ada mutasi stok untuk invoice/payment); hanya tahun buku aktif dan ≤ hari ini.
- **`po_journal_ids()`** menggabungkan journal id BAPB, invoice, payment, dan retur; tidak dipakai
  di endpoint publik saat ini tetapi tersedia untuk kebutuhan laporan/audit.
