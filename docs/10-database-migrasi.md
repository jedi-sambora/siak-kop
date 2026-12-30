# 10 — Database & Migrasi

## 1. Tujuan & Alur Bisnis Singkat

Dokumen ini adalah katalog skema database SIAK-KOP berdasarkan file migrasi
`database/001_foundation.sql` s.d. `database/033_pos_manual_coa_lines.sql`:

- **Tidak ada runner migrasi otomatis** di aplikasi. Skema diterapkan manual (mis. CLI
  `mysql`/phpMyAdmin) dengan menjalankan file berurutan 001 → 033 pada database yang sudah
  memiliki tabel dasar `user` dan `m_menu` (keduanya **tidak** dibuat oleh migrasi 001–033).
- Semua tabel memakai engine **InnoDB** dan kolasi `utf8mb4_unicode_ci`.
- File `database/complete_db.sql` adalah dump lama (pra-migrasi 023) dan **tidak sinkron**
  dengan skema final; jangan dipakai untuk instalasi baru.
- Reset data transaksi go-live tersedia di `bin/clear-transactions-for-go-live.sql` (SQL) dan
  `config/go-live-reset.php` (aplikasi) — lihat 02.

Urutan ketergantungan migrasi: tabel dasar/master → transaksi → view/laporan → kolom/constraint
tambahan. Migrasi `025_business_units.sql` menjadi titik perubahan besar karena menambah tabel
`business_units`, memigrasikan `unit_code`/`from_unit`/`to_unit` ke FK, menambah
`journal_entries.business_unit_code`, dan mengganti view `journal_postings`.

## 2. Struktur File & Endpoint

### File migrasi

| File | Isi utama |
|------|-----------|
| `001_foundation.sql` | `app_settings`, `audit_log`, `document_sequences` |
| `002_seed.sql` | Seed `app_settings`: `cooperative_name`, `book_year=2026`, `ppn_percent=11`, `hpp_percent=80` |
| `003_coa.sql` | `coa_accounts`, `coa_opening_balances` |
| `004_suppliers.sql` | `suppliers` |
| `005_members.sql` | `member_statuses`, `members`; seed status `TETAP`, `NON-TETAP` |
| `006_customers.sql` | `customers`; seed `CUST-000` (Pelanggan Umum) |
| `007_user_access.sql` | `access_features`, `role_feature_access`, `user_access_profiles`, `user_feature_access`; seed fitur, akses role default, `users.manage` untuk ADMIN lama, `app_settings.user_access_ready=1` |
| `008_deleted_users.sql` | `ALTER TABLE user_access_profiles ADD deleted_at` |
| `009_items.sql` | `items` (sku, name, unit, active, revision) |
| `010_item_units.sql` | `item_units`; seed unit `PCS,DUS,KG,L,PAK` + unit dari `items`; FK `items.unit` |
| `011_purchase_orders.sql` | `purchase_orders`, `purchase_order_lines` |
| `012_goods_receipts.sql` | `journal_entries`, `journal_lines`, `goods_receipts`, `inventory_movements` |
| `013_supplier_invoices.sql` | `supplier_invoices` |
| `014_supplier_payments.sql` | `supplier_payments` |
| `015_pos.sql` | `pos_sales`, `pos_sale_lines`, `pos_receivables`, `pos_qris_queue` |
| `016_pos_transaction_description.sql` | `pos_sales.transaction_description` |
| `017_pos_customer_snapshot.sql` | `pos_sales.customer_category`, `customer_pkp_status` |
| `018_pos_bill_payments.sql` | `pos_bill_payments` |
| `019_usp.sql` | `usp_transaction_types` (seed 6 jenis), `usp_loan_openings`, `usp_transactions` |
| `020_settlement.sql` | `usp_qris_settlements`, `fund_transfers` |
| `021_general_ledger.sql` | `manual_journals`; view `journal_postings` versi 1 |
| `022_financial_statements_menu.sql` | Insert menu `09` (SHU & Neraca), update label fitur `laporan` |
| `023_direct_goods_receipts.sql` | `direct_goods_receipts`, `direct_goods_receipt_lines` |
| `024_purchase_order_unit.sql` | `purchase_orders.unit_code` ENUM |
| `025_business_units.sql` | `business_units` (seed 3 unit + `default_unit` COA); ubah `purchase_orders.unit_code`, `manual_journals.unit_code`, `fund_transfers.from_unit/to_unit` ke VARCHAR + FK; tambah `journal_entries.business_unit_code` + backfill; tambah fitur `master.unit_usaha`; ganti view `journal_postings` versi 2 |
| `026_store_transactions_menu.sql` | Update label menu `04` → `Transaksi Toko`, label fitur `pos` |
| `027_usp_electro_disbursement.sql` | Tambah `DISBURSE_ELECTRO` pada ENUM `posting_rule`; seed `PENCAIRAN-ELEKTRO` (`110015`) |
| `028_pos_item_prices.sql` | `items.sale_price`, `items.unit_cost`; `pos_sale_lines.unit_cost`, `cost_total` generated; CHECK harga |
| `029_supplier_invoice_adjustments.sql` | `supplier_invoices.supplier_total` + CHECK ≥ 0 |
| `030_inventory_stock_periods.sql` | `inventory_movements.business_unit_code` + index + FK + backfill; tabel `inventory_stock_periods`, `inventory_stock_balances` |
| `031_purchase_returns.sql` | Tabel `purchase_returns` |
| `032_pos_sale_line_prices.sql` | Ganti unique `pos_sale_lines(sale_id, sku)` → unique `(sale_id, sku, unit_price)` |
| `033_pos_manual_coa_lines.sql` | `journal_lines.is_manual_addition` + backfill dari audit `POS_COA_EDIT` |
| `bin/clear-transactions-for-go-live.sql` | Prosedur reset transaksi (preview/apply) |
| `complete_db.sql` | Dump SQLyog lama (tidak lengkap, berisi data & hash password) |

### Endpoint / titik pakai

Tidak ada endpoint migrasi. Pemeriksaan skema dilakukan ad-hoc di kode:

- `access_schema_ready()` (`bootstrap.php`) mengecek keberadaan 4 tabel RBAC + setting
  `user_access_ready=1`.
- `modules.php` membaca `m_menu` aktif dan `access_features`.
- `go_live_reset_check_schema()` (`go-live-reset.php`) mengecek 24 tabel transaksi InnoDB,
  tidak ada referensi FK eksternal/trigger DELETE.
- Fitur yang membutuhkan kolom/tabel baru akan gagal (503) bila migrasi belum diterapkan
  (mis. 031 dicek `po_returns_ready()`, 030 untuk stok).

## 3. Tabel Database & Relasi

Katalog berikut adalah kondisi final (setelah semua migrasi 001–033).

### Tabel dasar existing (di luar migrasi)

| Tabel | PK / Unik | Kolom & relasi |
|-------|-----------|----------------|
| `user` | PK `id_user`; UNIQUE `username` | `nama_user`, `password_hash`, `role` (divalidasi kode) |
| `m_menu` | PK `id_menu`; UNIQUE `kode` | `parent_kode`, `nm_menu`, `file`, `icon`, `urutan`, `is_active` |

### Master

| Tabel | PK / Unik | Kolom & relasi / CHECK |
|-------|-----------|------------------------|
| `app_settings` | PK `setting_key` | `setting_value` |
| `business_units` (025) | PK `code` | `name`, `revision` |
| `coa_accounts` | PK `code` | `name`, `category`, `subcategory`, `default_unit` FK → `business_units(code)` (025), `normal_side` |
| `coa_opening_balances` | PK `(book_year, account_code)` | `debit`, `credit`; FK `account_code` → `coa_accounts(code)` |
| `suppliers` | PK `code` | `name`, `npwp`, `pkp_status`, `payment_days`, `address`, `contact`, `revision` |
| `member_statuses` | PK `kd_sts`; UNIQUE `nm_sts` | `revision` |
| `members` | PK `code` | `name`, `department`, `kd_sts` FK → `member_statuses(kd_sts)`, `loan_limit`, `revision` |
| `customers` | PK `code`; UNIQUE `member_code` | `name`, `category ENUM(UMUM,KARYAWAN,KORPORASI)`, `pkp_status ENUM(PKP,NON-PKP)`, `npwp`, `credit_limit`, `payment_days`, `credit_allowed`, `member_code` NULL FK → `members(code)`, `revision` |
| `item_units` | PK `code` | `name`, `revision` |
| `items` | PK `sku` | `name`, `unit` FK → `item_units(code)`, `active` CHECK 0/1, `revision`; 028: `sale_price` (CHECK > 0), `unit_cost` (CHECK ≥ 0) |
| `usp_transaction_types` (019/027) | PK `code`; UNIQUE `name` | `posting_rule ENUM(DEPOSIT,DISBURSE,REPAYMENT,INTEREST,DISBURSE_ELECTRO)`, `account_code`, `active` CHECK 0/1, `revision`. **Tidak ada FK `account_code`** |
| `access_features` (007) | PK `code` | `label`, `sort_order` |
| `role_feature_access` (007) | PK `(role_code, feature_code)` | FK `feature_code` → `access_features(code)` |
| `user_access_profiles` (007/008) | PK `user_id` | `active`, `revision`, `deleted_at` NULL; FK `user_id` → `user(id_user)` ON DELETE CASCADE |
| `user_feature_access` (007) | PK `(user_id, feature_code)` | `allowed`; FK `user_id` → `user(id_user)` ON DELETE CASCADE; FK `feature_code` → `access_features(code)` |

### Pembelian

| Tabel | PK / Unik | Kolom & relasi / CHECK |
|-------|-----------|------------------------|
| `purchase_orders` | PK `id`; UNIQUE `document_number` | `document_date`, `supplier_code` FK → `suppliers(code)`, `supplier_name`, `pkp_status`, `ppn_percent`, `notes`, `status`, `dpp`, `ppn`, `revision`, `unit_code` (024 ENUM → 025 VARCHAR(24) NOT NULL FK → `business_units(code)`) |
| `purchase_order_lines` | PK `(order_id, line_number)`; UNIQUE `(order_id, sku)` | `sku` FK → `items(sku)`, `item_name`, `unit_code` FK → `item_units(code)`, `quantity`, `unit_price`, `line_total` generated `ROUND(quantity*unit_price,2)`; CHECK `quantity>0`, `unit_price>0`; FK `order_id` → `purchase_orders(id)` |
| `goods_receipts` | PK `order_id` (satu BAPB per PO); UNIQUE `document_number`; UNIQUE `journal_id` | `receipt_date`, `delivery_note`, `dpp` CHECK > 0, `journal_id` FK → `journal_entries(id)`, `received_by` FK → `user(id_user)`; FK `order_id` → `purchase_orders(id)` |
| `direct_goods_receipts` (023) | PK `document_number`; UNIQUE `(received_by, request_key)`; UNIQUE `journal_id` | `request_key`, `receipt_date`, `supplier_code` FK → `suppliers(code)`, `supplier_name`, `delivery_note`, `dpp` CHECK > 0, `received_by` FK → `user(id_user)`, index `(receipt_date, document_number)` |
| `direct_goods_receipt_lines` (023) | PK `(document_number, line_number)` | `item_name`, `unit_price` CHECK > 0; FK `document_number` → `direct_goods_receipts(document_number)`; **tidak ada SKU/qty/satuan** |
| `purchase_returns` (031) | PK `document_number`; UNIQUE `journal_id` | `order_id` FK → `goods_receipts(order_id)`, `return_date`, `notes`, `dpp` CHECK ≥ 0, `journal_id` NULL FK → `journal_entries(id)`, `recorded_by` FK → `user(id_user)` |
| `supplier_invoices` | PK `order_id`; UNIQUE `document_number`; UNIQUE `(supplier_code, supplier_invoice_number)`; UNIQUE `journal_id` | `supplier_code` FK → `suppliers(code)`, `supplier_invoice_number`, `invoice_date`, `tax_invoice_number` NULL, `payment_days`, `due_date`, `receipt_dpp`, `return_dpp`, `net_dpp`, `ppn`, `total`, `supplier_total` NULL (029, CHECK ≥ 0), `recorded_by` FK → `user(id_user)`; FK `order_id` → `goods_receipts(order_id)`; CHECK `return_dpp>=0`, `net_dpp>=0`, `ppn>=0`, `total=net_dpp+ppn` |
| `supplier_payments` | PK `order_id`; UNIQUE `document_number`; UNIQUE `journal_id` | `payment_date`, `account_code` NULL FK → `coa_accounts(code)`, `amount`, `payment_reference`, `journal_id` NULL FK → `journal_entries(id)`, `recorded_by` FK → `user(id_user)`; FK `order_id` → `supplier_invoices(order_id)`; CHECK `(amount>0 AND account_code IS NOT NULL AND journal_id IS NOT NULL) OR (amount=0 AND account_code IS NULL AND journal_id IS NULL)` |

### POS

| Tabel | PK / Unik | Kolom & relasi / CHECK |
|-------|-----------|------------------------|
| `pos_sales` | PK `id`; UNIQUE `document_number`; UNIQUE `request_key`; UNIQUE `journal_id` | `sale_date`, `customer_code` FK → `customers(code)`, `customer_name`, `sale_type`, `payment_method`, `dpp`, `ppn`, `hpp`, `journal_id` NULL FK → `journal_entries(id)`, `recorded_by` FK → `user(id_user)`, `transaction_description` (016), `customer_category` NULL, `customer_pkp_status` NULL (017); index `(sale_date, id)` |
| `pos_sale_lines` | PK `(sale_id, line_number)`; UNIQUE `(sale_id, sku, unit_price)` (032) | `sku` FK → `items(sku)`, `item_name`, `unit_code` FK → `item_units(code)`, `quantity`, `unit_price`, `line_total` generated `ROUND(quantity*unit_price,2)`, `unit_cost` NULL (028, CHECK ≥ 0), `cost_total` generated `ROUND(quantity*unit_cost,2)` (028); FK `sale_id` → `pos_sales(id)`; CHECK `quantity>0 AND unit_price>0` |
| `pos_receivables` | PK `sale_id` | `customer_code` FK → `customers(code)`, `due_date`, `open_amount` CHECK ≥ 0; FK `sale_id` → `pos_sales(id)`; index `customer_code` |
| `pos_qris_queue` | PK `sale_id` | `amount` CHECK > 0, `status` default `PENDING`; FK `sale_id` → `pos_sales(id)` |
| `pos_bill_payments` | PK `sale_id`; UNIQUE `document_number`; UNIQUE `journal_id` | `action_type ENUM(RECEIVE_AR,SETTLE_QRIS)`, `payment_date`, `account_code` FK → `coa_accounts(code)`, `gross`, `fee`, `net`, `payment_reference`, `recorded_by` FK → `user(id_user)`; FK `sale_id` → `pos_sales(id)`; CHECK `gross=net+fee AND net>0 AND fee>=0` |

### USP & Settlement

| Tabel | PK / Unik | Kolom & relasi / CHECK |
|-------|-----------|------------------------|
| `usp_loan_openings` | PK `(book_year, member_code)` | `principal` CHECK ≥ 0; FK `member_code` → `members(code)` |
| `usp_transactions` | PK `id`; UNIQUE `document_number`; UNIQUE `request_key`; UNIQUE `journal_id` | `transaction_date`, `member_code` FK → `members(code)`, `member_name`, `member_status`, `type_code` FK → `usp_transaction_types(code)`, `type_name`, `posting_rule` ENUM (termasuk `DISBURSE_ELECTRO`), `payment_method ENUM(TUNAI,BANK,QRIS)`, `account_code` FK → `coa_accounts(code)`, `principal`, `service_amount`, `withholding_tax`, `net_cash`, `description`, `recorded_by` FK → `user(id_user)`; index `(transaction_date,id)`, `(member_code,transaction_date,id)`; CHECK `principal>=0`, `service_amount>=0`, `withholding_tax>=0`, `net_cash>0` |
| `usp_qris_settlements` | PK `transaction_id`; UNIQUE `document_number`; UNIQUE `journal_id` | `payment_date`, `account_code` FK → `coa_accounts(code)`, `gross`, `fee`, `net`, `payment_reference`, `recorded_by` FK → `user(id_user)`; FK `transaction_id` → `usp_transactions(id)`; CHECK `gross=net+fee AND net>0 AND fee>=0` |
| `fund_transfers` | PK `document_number`; UNIQUE `request_key`; UNIQUE `journal_id` | `transfer_date`, `from_unit`/`to_unit` VARCHAR(24) (025) FK → `business_units(code)`, `from_account`/`to_account` FK → `coa_accounts(code)`, `amount`, `description`, `recorded_by` FK → `user(id_user)`; index `(transfer_date, document_number)`; CHECK `amount>0 AND from_account<>to_account` |

### Jurnal, Inventori, Log

| Tabel / View | PK / Unik | Kolom & relasi / CHECK |
|--------------|-----------|------------------------|
| `journal_entries` | PK `id`; UNIQUE `(source_type, source_number)` | `journal_date`, `description`, `business_unit_code` NULL (025) FK → `business_units(code)`; index `journal_date` |
| `journal_lines` | PK `(journal_id, line_number)` | `account_code` FK → `coa_accounts(code)`, `debit`, `credit`, `is_manual_addition` (033, default 0); FK `journal_id` → `journal_entries(id)`; CHECK `(debit>0 AND credit=0) OR (debit=0 AND credit>0)` |
| `manual_journals` (021/025) | PK `journal_id`; UNIQUE `request_key` | `payload_hash`, `unit_code` VARCHAR(24) FK → `business_units(code)`, `recorded_by` FK → `user(id_user)`; FK `journal_id` → `journal_entries(id)` |
| `journal_postings` (VIEW, 021→025) | — | `journal_id, journal_date, source_type, source_number, description, line_number, account_code, account_name, debit, credit, unit_code`; unit: manual → `manual_journals.unit_code`; `RAK` baris 1–2 → `from_unit`, baris 3–4 → `to_unit`; lainnya → `journal_entries.business_unit_code` |
| `inventory_movements` | PK `(source_type, source_number, source_line)` | `movement_date`, `sku` FK → `items(sku)`, `unit_code` FK → `item_units(code)`, `business_unit_code` NULL FK → `business_units(code)` (030), `quantity`, `dpp`; CHECK `quantity<>0`; index `(sku,unit_code,movement_date)`, `(business_unit_code,movement_date,sku,unit_code)`, `(business_unit_code,sku,unit_code,movement_date)` (030) |
| `inventory_stock_periods` (030) | PK `id`; UNIQUE `(business_unit_code, closed_through)` | `kind ENUM(OPENING,CLOSING)`, `recorded_by` FK → `user(id_user)`, `recorded_at`; FK `business_unit_code` → `business_units(code)` |
| `inventory_stock_balances` (030) | PK `(period_id, sku, unit_code)` | `quantity` CHECK ≥ 0; FK `period_id` → `inventory_stock_periods(id)`, `sku` → `items(sku)`, `unit_code` → `item_units(code)` |
| `document_sequences` | PK `(series, book_year)` | `current_value` |
| `audit_log` | PK `id` | `user_id` FK → `user(id_user)`, `action_code`, `reference_id`, `created_at` |

### Tabel transaksi yang dihapus saat reset go-live

24 tabel: `supplier_payments`, `supplier_invoices`, `purchase_returns`, `goods_receipts`,
`purchase_order_lines`, `purchase_orders`, `direct_goods_receipt_lines`, `direct_goods_receipts`,
`pos_bill_payments`, `pos_receivables`, `pos_qris_queue`, `pos_sale_lines`, `pos_sales`,
`usp_qris_settlements`, `usp_transactions`, `fund_transfers`, `manual_journals`,
`inventory_movements`, `inventory_stock_balances`, `inventory_stock_periods`, `journal_lines`,
`journal_entries`, `document_sequences`, dan `audit_log` (hanya kode audit transaksi tertentu).
Master, `user`, RBAC, `app_settings`, `coa_opening_balances`, `usp_loan_openings`, dan
`audit_log` non-transaksi dipertahankan.

## 4. Aturan Validasi & Logika Khusus

### Konvensi skema
- Semua tabel InnoDB, `utf8mb4_unicode_ci`; primary key dan foreign key diberi nama eksplisit
  atau memakai nama constraint auto MySQL.
- `CHECK` constraint dipakai untuk validasi domain (satu sisi debit/kredit, nominal > 0,
  `gross = net + fee`, dll). MySQL harus mendukung/enforce `CHECK` (MySQL ≥ 8.0.16 atau MariaDB
  ≥ 10.2). Laporan memakai CTE + window function sehingga butuh MySQL 8+/MariaDB 10.2+.
- Kolom uang umumnya `DECIMAL(20,2)`; kuantitas `DECIMAL(12,3)` (mutasi) / `DECIMAL(9,3)`
  (baris PO/POS); harga `DECIMAL(11,2)`; persentase `DECIMAL(9,6)`.
- Kolom `line_total`/`cost_total` adalah **generated stored** (`ROUND(...)`), tidak diisi manual.
- Status tidak selalu kolom: POS memakai turunan (`pos_receivables.open_amount`,
  `pos_qris_queue.status`), PO memakai `purchase_orders.status`.
- Nomor dokumen `VARCHAR(32)` unik per tabel; `request_key CHAR(32)` untuk idempotensi di
  `pos_sales`, `usp_transactions`, `direct_goods_receipts` (unik per `received_by`),
  `fund_transfers`, `manual_journals`.

### Urutan & idempotensi migrasi
- File 001–020 sebagian besar `CREATE TABLE IF NOT EXISTS`; seed memakai
  `ON DUPLICATE KEY UPDATE`.
- File `008`, `016`, `017`, `024`, `027`, `028`, `029`, `032`, `033` adalah `ALTER TABLE`
  biasa (tanpa pengecekan `IF NOT EXISTS`); menjalankan ulang akan error duplikat kolom/indeks.
- `025_business_units.sql`:
  - Membuat `business_units` + seed `PUSAT`, `UNIT TOKO`, `UNIT USP` + semua `default_unit` COA;
  - Menambah `unit_code` PO bila belum ada (memakai prepared statement `information_schema`);
    mengubah tipe ke `VARCHAR(24)`; menambah FK ke unit;
  - Mengubah `manual_journals.unit_code` dan `fund_transfers.from_unit/to_unit` dari ENUM ke
    VARCHAR + FK; menambah `journal_entries.business_unit_code` + FK;
  - Backfill `journal_entries.business_unit_code`: default `UNIT TOKO` untuk
    `BAPB,PO_INVOICE,PO_PAYMENT,POS,POS_AR,POS_QRIS`; `UNIT USP` untuk `USP,USP_QRIS`; lalu
    di-override dari `purchase_orders.unit_code` untuk `goods_receipts`, `supplier_invoices`,
    `supplier_payments`;
  - Menambah fitur `master.unit_usaha` dan akses role `ACCOUNTING`;
  - Mengganti view `journal_postings` (unit RAK per baris, override manual, fallback
    `journal_entries.business_unit_code`).
- `027`: mengubah ENUM `posting_rule` (menambah `DISBURSE_ELECTRO`) di `usp_transaction_types`
  dan `usp_transactions`, lalu seed jenis `PENCAIRAN-ELEKTRO`.
- `030`:
  - Menambah `inventory_movements.business_unit_code` (nullable) + dua index + FK;
  - Backfill dari `journal_entries` dicocokkan `source_number` dan `source_type` (dengan
    pemetaan `PO_RETURN` → `PO_INVOICE`) untuk baris yang masih NULL;
  - Membuat `inventory_stock_periods` dan `inventory_stock_balances` **tanpa** `IF NOT EXISTS`.
- `033`: menambah `journal_lines.is_manual_addition`; backfill baris jurnal POS yang punya audit
  `POS_COA_EDIT` dengan pola reference `"<nomor> #<baris> +<akun>"` (6 digit terakhir akun).
- Semua migrasi tidak membuat `user`/`m_menu`; database baru harus menyediakan keduanya lebih
  dulu (definisi kolom seperti di `complete_db.sql` atau skema existing).

### Data seed penting
- `002`: `cooperative_name`, `book_year=2026`, `ppn_percent=11`, `hpp_percent=80`.
- `005`: `TETAP` (Anggota Tetap), `NON-TETAP` (Anggota Non-Tetap).
- `006`: `CUST-000` Pelanggan Umum (UMUM, NON-PKP, limit 0, credit_allowed 0).
- `007`: 14 fitur awal (`master.coa`, `master.supplier`, `master.anggota`, `master.customer`,
  `master.barang`, `pembelian`, `pos`, `usp`, `settlement`, `jurnal`, `neraca-saldo`, `laporan`,
  `aging`, `users.manage`); `ACCOUNTING` dapat semua kecuali `users.manage`; role lain sesuai
  daftar; user lama ber-role `ADMIN` mendapat `users.manage` di `user_feature_access`;
  `user_access_ready='1'`.
- `010`: unit `PCS`, `DUS`, `KG`, `L`, `PAK` + unit unik dari `items` yang belum ada.
- `019`: 6 jenis transaksi USP (`SIMPANAN-POKOK` 310054, `SIMPANAN-WAJIB` 310055,
  `SIMPANAN-MANASUKA` 210041, `PENCAIRAN`/`ANGSURAN` 110014, `BUNGA-SIMPANAN` 510074).
- `022`: menu `09` `Neraca Laba Rugi` (label fitur `laporan` → `Neraca Laba Rugi`).
- `025`: fitur `master.unit_usaha` untuk `ACCOUNTING`.
- `026`: menu `04` → `Transaksi Toko`, label fitur `pos` → `Transaksi Toko`.
- `027`: jenis `PENCAIRAN-ELEKTRO` (`DISBURSE_ELECTRO`, akun 110015).
- **COA dan data master/saldo awal lainnya tidak di-seed di migrasi 001–033**; disediakan lewat
  impor (`bin/import-coa.php`, `bin/import-members.php`, `bin/import-suppliers.php`) atau dump
  existing/`complete_db.sql`.

### Reset transaksi go-live
- `bin/clear-transactions-for-go-live.sql`: prosedur `siak_go_live_clear_transactions`,
  mode pratinjau (default) / apply bila `@siak_go_live_confirmation='HAPUS_TRANSAKSI'` dan
  database cocok `@siak_go_live_database`; menolak bila ada FK eksternal atau trigger DELETE pada
  tabel transaksi; menghapus dalam satu transaksi; menghapus audit hanya untuk daftar
  `v_audit_codes`.
- `config/go-live-reset.php`: versi aplikasi dipanggil `public/reset_tr.php`; daftar tabel sama
  24 tabel; daftar `action_code` audit yang dihapus **lebih lengkap** (menyertakan `POS_UPDATE`,
  `POS_DELETE`, `POS_PAYMENT_DELETE`, `POS_COA_RESET`, `POS_HPP_UPDATE`, `POS_PPN_ROUND`) namun
  **tidak** mencakup `USP_OPENING`, `USP_TYPE_CREATE`, `USP_TYPE_UPDATE`, `ITEM_*`, dan audit
  master lain (memang dipertahankan). Lihat perbandingan di 11.
- `document_sequences` ikut dihapus sehingga penomoran mulai dari 1 lagi; `AUTO_INCREMENT`
  internal tidak di-reset.

### `complete_db.sql` (usang)
- Dump SQLyog dengan `CREATE DATABASE db_siak` / `USE db_siak` dan `DROP TABLE IF EXISTS` —
  berbahaya bila diimpor tanpa sengaja ke database yang salah.
- Hanya memiliki **36 tabel**; tidak memiliki 6 tabel final: `business_units`,
  `direct_goods_receipts`, `direct_goods_receipt_lines`, `inventory_stock_periods`,
  `inventory_stock_balances`, `purchase_returns`.
- Tidak memiliki kolom/constraint pasca-022: `purchase_orders.unit_code` & FK unit,
  `business_unit_code` di `journal_entries`/`inventory_movements`, `manual_journals.unit_code`
  masih ENUM, `fund_transfers.from_unit/to_unit` masih ENUM, `usp_transaction_types`/
  `usp_transactions.posting_rule` belum punya `DISBURSE_ELECTRO`,
  `items.sale_price/unit_cost`, `pos_sale_lines.unit_cost/cost_total` dan unique harga,
  `supplier_invoices.supplier_total`, `journal_lines.is_manual_addition`.
- View `journal_postings` di dump masih versi 021 (unit di-hardcode `UNIT TOKO`/`UNIT USP`
  untuk sumber transaksi, tanpa `ELSE business_unit_code`).
- Data seed/role di dump sudah berbeda dari final (mis. belum ada fitur `master.unit_usaha`,
  menu/label belum diperbarui, tidak ada jenis `PENCAIRAN-ELEKTRO`).
- Dump memuat data transaksi contoh dan **hash password** user; jangan dipakai sebagai sumber
  instalasi/commit.

## 5. Ketergantungan

- **Tabel dasar existing**: `user` (dirujuk `audit_log`, `user_access_profiles`,
  `user_feature_access`, semua kolom `recorded_by`/`received_by`/`user_id`) dan `m_menu`
  (dibaca `config/modules.php`). Tidak dibuat oleh migrasi.
- **COA**: semua jurnal/FK akun bergantung `coa_accounts` dan data akun yang dipakai kode
  (`110001`–`110017`, `110009`–`110015`, `210032`, `210037`–`210041`, `310054`, `310055`,
  `410056`–`410070`, `420069`, `510074`, `510102`, dst.). Migrasi hanya membuat tabel, bukan
  mengisi COA (kecuali `complete_db.sql`/impor).
- **Urutan deploy**: terapkan 001–033 berurutan pada DB yang sudah punya `user` dan `m_menu`;
  jangan jalankan `complete_db.sql` di atas DB bersih bila ingin skema final.
- **Aplikasi**: `config/bootstrap.php` (query/transaksi), `config/go-live-reset.php` (daftar
  tabel/audit sinkron dengan 24 tabel transaksi), `bin/clear-transactions-for-go-live.sql`
  (versi SQL), `bin/import-*.php` (impor master), `note/tinjauan-keamanan.md` (temuan lama;
  sebagian sudah tidak akurat untuk skema final, lihat 11).

## Catatan Penting

- **Tidak ada mekanisme migrasi/versioning otomatis**: aplikasi tidak mencatat migrasi mana yang
  sudah dijalankan; urutan penerapan manual dan kesalahan orde dapat menimbulkan error FK.
- **Migrasi 001–033 tidak membuat tabel `user` dan `m_menu`**, padahal `audit_log` langsung
  ber-FK ke `user(id_user)` dan `modules.php` membaca `m_menu`. Database baru tanpa tabel dasar
  akan gagal di migrasi 001 atau tidak menampilkan menu.
- **`complete_db.sql` sangat usang** (berhenti sebelum 023) dan berisi dump data + hash password;
  memakainya sebagai instalasi baru akan menghasilkan aplikasi yang gagal pada fitur
  direct receipt, unit usaha, stok, retur, harga/HPP, dan jurnal manual editan.
- **Banyak `ALTER TABLE` tidak idempoten**: menjalankan ulang `008`, `016`, `017`, `024`, `027`,
  `028`, `029`, `030`, `032`, `033` akan gagal (kolom/indeks/FK/table sudah ada). Hanya sebagian
  file yang memakai `IF NOT EXISTS`/prepared guard.
- **`025` mengubah ENUM menjadi VARCHAR + FK**; bila data lama berisi unit di luar
  `PUSAT/UNIT TOKO/UNIT USP`, backfill `INSERT INTO business_units SELECT DISTINCT default_unit
  FROM coa_accounts` hanya mencakup nilai COA, bukan nilai `unit_code` PO lama atau
  `from_unit`/`to_unit` transfer lama — data unit lama di luar daftar COA bisa melanggar FK.
- **`030` backfill `inventory_movements.business_unit_code` hanya mengisi baris yang bisa
  dicocokkan dengan `journal_entries`** lewat `source_number` + pemetaan `PO_RETURN` →
  `PO_INVOICE`. Mutasi tanpa jurnal yang cocok (atau dengan sumber baru) tetap `NULL` dan tidak
  terhitung dalam saldo per unit (lihat 06).
- **`033` backfill `is_manual_addition` bergantung pada format `audit_log.reference_id`
  historis** (`<nomor> #<baris> +<akun>`); audit yang tidak sesuai pola tidak menandai baris.
- **Tidak ada constraint DB untuk keseimbangan total debit=kredit per jurnal**; CHECK hanya per
  baris. Demikian pula tidak ada trigger yang memelihara `pos_sales.dpp/ppn/hpp` vs jurnal,
  atau `pos_receivables.open_amount` vs `pos_sales`.
- **Kolom `business_unit_code` nullable** di `journal_entries` dan `inventory_movements`;
  `journal_postings` dapat menghasilkan `unit_code = NULL` untuk sumber lama yang tidak
  ter-backfill, sehingga baris tidak muncul saat filter unit.
- **`supplier_invoices.total = net_dpp + ppn`** di CHECK, tetapi `supplier_total` (029) terpisah
  tanpa constraint relasi ke `total`.
- **`direct_goods_receipt_lines` tidak menyimpan `sku`, `quantity`, dan `unit_code`**; skema
  hanya menyimpan `item_name` dan `unit_price`, sehingga detail kuantitas/SKU harus
  direkonstruksi dari `inventory_movements`. Ini keterbatasan skema, bukan sekadar UI.
- **`goods_receipts.order_id` adalah PK** (satu BAPB per PO), sehingga penerimaan parsial
  bertahap tidak dimungkinkan di skema; lihat 04.
- **`pos_sale_lines` unique berubah di 032** menjadi `(sale_id, sku, unit_price)`; baris dengan
  SKU sama tetapi harga beda diizinkan, sedangkan edit yang menghasilkan kombinasi sama ditolak.
- **`journal_lines` CHECK mensyaratkan salah satu sisi > 0**, sehingga baris jurnal bernilai nol
  tidak bisa disimpan; semua kode yang mem-posting melewati baris nol.
- **Semua constraint `CHECK` membutuhkan MySQL 8.0.16+/MariaDB 10.2+**; di versi lebih lama
  CHECK diabaikan (bukan error) sehingga integritas nominal bergantung kode aplikasi.
- **`document_sequences` tidak di-reset oleh delete transaksi biasa**; hanya reset go-live yang
  menghapus seluruh baris `document_sequences`, dan `AUTO_INCREMENT` tabel tidak kembali ke 1.
- **Daftar kode audit yang dihapus pada reset PHP vs SQL tidak identik**: `config/go-live-reset.php`
  memuat kode POS tambahan (`POS_UPDATE`, `POS_DELETE`, `POS_PAYMENT_DELETE`, `POS_COA_RESET`,
  `POS_HPP_UPDATE`, `POS_PPN_ROUND`), sedangkan `bin/clear-transactions-for-go-live.sql` tidak.
  Reset via SQL akan menyisakan audit kode-kode tersebut; reset via aplikasi menghapusnya.
  (Keduanya tidak menghapus `USP_OPENING`/`USP_TYPE_*` dari audit karena tidak tercantum di
  daftar kode transaksi; `USP_OPENING` sebenarnya terkait tahun buku dan bukan transaksi
  anggota.)
- **`bin/clear-transactions-for-go-live.sql` menghapus `purchase_returns` dan `direct_goods_*`**,
  tetapi tidak memiliki pemeriksaan versi skema; bila dijalankan pada DB lama (sebelum 023/031)
  daftar tabel tidak lengkap dan prosedur akan gagal di pengecekan tabel.
- **`note/db_siak.sql`, `note/dump-db_siak-*.sql`, `database/complete_db.sql`** memuat hash
  password/struktur lama dan berada di repo; lihat catatan keamanan di 11.
