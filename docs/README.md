# Panduan Teknis SIAK-KOP — Indeks & Arsitektur Global

Dokumen ini adalah panduan teknis untuk programmer berdasarkan **kode aktual** di repositori
`/var/www/html/siak-kop` (bukan asumsi atau desain ideal). Setiap modul dibahas dengan format
tetap:

1. **Tujuan & Alur Bisnis Singkat**
2. **Struktur File & Endpoint**
3. **Tabel Database & Relasi** (header/detail/master/log, PK/FK, SELECT/INSERT/UPDATE/DELETE)
4. **Aturan Validasi & Logika Khusus** (transaksi DB, status, stok)
5. **Ketergantungan**
6. **Catatan Penting** (bug, inkonsistensi, risiko, hal yang tidak jelas)

## Daftar Panduan

| File | Cakupan |
|------|---------|
| [01-fondasi-arsitektur.md](01-fondasi-arsitektur.md) | Bootstrap, koneksi DB, transaksi, audit, penomoran, sesi, CSRF, RBAC, router SPA, format respons, ekspor |
| [02-autentikasi-pengguna-reset.md](02-autentikasi-pengguna-reset.md) | Login/logout, manajemen pengguna & hak akses, reset transaksi go-live |
| [03-master-data.md](03-master-data.md) | COA, Supplier, Anggota/Status, Customer, Barang/Satuan, Unit Usaha |
| [04-pembelian.md](04-pembelian.md) | PO, BAPB via PO, BAPB tanpa PO, Retur, Invoice, Pelunasan |
| [05-pos.md](05-pos.md) | Penjualan toko, edit/hapus, COA manual, pelunasan AR/QRIS, HPP, PPN, sinkronisasi nominal, saldo/closing stok |
| [06-inventori-stok.md](06-inventori-stok.md) | Mutasi stok, periode/saldo awal/closing, pengecekan ketersediaan, refresh closing POS |
| [07-usp.md](07-usp.md) | Simpan pinjam anggota, saldo awal pinjaman, jenis transaksi, aturan jurnal |
| [08-settlement-rak.md](08-settlement-rak.md) | Antrean & pencairan QRIS (POS dan USP), Ayat Silang (RAK) |
| [09-jurnal-laporan.md](09-jurnal-laporan.md) | Jurnal umum/buku besar, jurnal manual, neraca saldo, SHU & neraca, aging AR/AP |
| [10-database-migrasi.md](10-database-migrasi.md) | Katalog migrasi 001–033, tabel/view, PK/FK, catatan `complete_db.sql` usang |
| [11-catatan-penting.md](11-catatan-penting.md) | Konsolidasi bug, inkonsistensi, risiko keamanan, dan ketidakjelasan lintas modul |

## Arsitektur Global

### Teknologi & Struktur Direktori

- **PHP prosedural tanpa framework** (tanpa Composer/autoloader aplikasi). Logika domain berada di
  `config/*.php` (di-`require`, bukan class/controller), endpoint HTTP di `public/*.php`, antarmuka
  SPA vanilla JavaScript di `public/*.js`.
- **Database MySQL/MariaDB** diakses lewat ADOdb5 (`/var/www/html/library/adodb5/adodb.inc.php`,
  satu level di atas folder proyek). Semua query memakai prepared statement parameter `?` melalui
  helper `query()`.
- **Library eksternal** ada di `/var/www/html/library/` (sejajar dengan `siak-kop/`): `adodb5`,
  `fontawesome`, `jquery` (`jqe1115`), `kendoui`. Diakses lewat `public/asset.php/<path>` dengan
  whitelist path.
- **Timezone** `Asia/Jakarta` di-set di `config/bootstrap.php`.
- **Tanpa `.htaccess`** di repo; keamanan bergantung pada konfigurasi DocumentRoot/Alias ke `public/`.
  `reset_tr.php` di root hanya redirect kompatibilitas XAMPP ke `public/reset_tr.php`.

```
siak-kop/
├── config/                 # logika domain (require, fungsi global)
│   ├── bootstrap.php       # DB, transaksi, audit, penomoran, sesi, CSRF, RBAC helper, JSON
│   ├── modules.php         # definisi modul/menu/akses berdasarkan m_menu + access_features
│   ├── coa.php, business-units.php, supplier.php, members.php, customers.php, items.php
│   ├── purchase-orders.php, goods-receipts.php, direct-goods-receipts.php,
│   │   purchase-returns.php, supplier-invoices.php, supplier-payments.php
│   ├── pos.php, pos-maintenance.php, pos-bills.php, pos-hpp.php, pos-ppn.php, pos-amounts.php
│   ├── inventory.php
│   ├── usp.php, usp-types.php
│   ├── settlement.php, fund-posting.php
│   ├── journal.php, trial-balance.php, financial-statements.php, aging.php
│   ├── go-live-reset.php, user-management.php
│   ├── *-export.php, xlsx-export.php, coa-excel.php, pos-export.php
├── public/                 # document root; endpoint PHP + SPA JS/CSS + index.php
├── database/               # migrasi SQL 001–033 + complete_db.sql (usang)
├── bin/                    # skrip CLI (create-user, import-*, clear-transactions-for-go-live.sql)
├── note/                   # catatan, dump, tinjauan keamanan (bukan bagian runtime)
└── reset_tr.php            # redirect kompatibilitas ke public/reset_tr.php
```

### Alur Request

1. Browser membuka `public/index.php`. File ini memanggil `web_session()`, memeriksa
   `current_user()`; bila belum login redirect 303 ke `login.php`.
2. `index.php` memuat `config/modules.php` untuk membangun menu sidebar dari tabel `m_menu`
   (`is_active = 1`, kode 01–10 dipetakan ke key SPA) dan memeriksa `module_allows()` per menu.
3. `public/app.js` membaca `location.hash` (mis. `#pos`, `#pembelian/penerimaan-tanpa-po`,
   `#jurnal?view=ledger`), lalu memanggil `GET api.php?module=<key>` untuk metadata modul
   (judul, deskripsi, ikon, `sections` master, atau `bookYear` + `links` untuk dashboard).
4. Setelah metadata diterima, `app.js` memanggil renderer JS modul (`renderMasterData`, `renderPos`,
   `renderUsp`, dst.) yang melakukan `fetch()` ke endpoint modul (`coa.php`, `pos.php`, dst.).
5. Endpoint PHP melakukan: `require bootstrap` → `web_session()` → cek metode HTTP → `current_user()`
   → cek hak akses modul/fitur → (untuk POST) `csrf_valid()` → panggil fungsi domain (sering di
   dalam `db_transaction`) → balas JSON atau file XLSX.

Sebagian besar endpoint **bukan REST murni**: aksi ditentukan oleh field `action` pada POST
(mis. `pos.php` dengan `action=edit_coa`, `purchase-orders.php` dengan `action=invoice`) dan
sumber data GET ditentukan parameter query (`list_only=1`, `id=`, `export=xlsx`, `metadata=1`, dst.).

### Koneksi Database, Transaksi, dan Audit

- Env yang dibaca `db()`: `SIAK_DB_HOST` (default `localhost`), `SIAK_DB_PORT` (3306),
  `SIAK_DB_SOCKET` (opsional), `SIAK_DB_NAME` (default `db_siak`), `SIAK_DB_USER` (default `root`),
  `SIAK_DB_PASSWORD` (default kosong). Wajib ekstensi `mysqli`; ADOdb memakai `ADONewConnection('mysqli')`
  dan `SET NAMES utf8mb4`.
- `query($sql, $params = false)` mengeksekusi ADOdb `Execute`; bila hasil `false` melempar
  `RuntimeException('Operasi database gagal.')` (tanpa detail SQL).
- `db_transaction($operation)` memanggil `StartTrans()`, menjalankan closure, `FailTrans()` +
  `CompleteTrans()` + rethrow bila ada `Exception`; setelah closure memanggil `CompleteTrans()` dan
  melempar `RuntimeException('Transaksi database gagal.')` bila gagal. Hanya menangkap `Exception`
  (bukan `Throwable`).
- `audit($userId, $action, $reference)` menulis ke `audit_log(user_id, action_code, reference_id)`.
  Endpoint yang sukses berkunci idempotensi akan memakai audit di dalam transaksi.
- Pola konkurensi yang dipakai:
  - **Optimistic lock** pada master (`revision` dinaikkan saat update, klien mengirim `revision`/`version`).
  - **Pessimistic lock** `FOR UPDATE` / `FOR UPDATE OF <alias>` / `LOCK IN SHARE MODE` pada baris
    transaksi, dokumen, pengguna, dan baris `business_units` (urutan `ORDER BY code FOR UPDATE`)
    untuk menserialkan penulisan stok per unit.
  - **Idempotency key** `request_key` 32 karakter hex (`[a-f0-9]{32}`) pada POS, USP, BAPB tanpa PO,
    jurnal manual, dan RAK; umumnya unik per pengguna atau global sesuai skema.
  - **Revision hash** untuk detail POS: `sha256(serialize($sale))` dikirim balik oleh klien saat
    edit/hapus/edit COA.

### Penomoran Dokumen

`next_document_number($series, $year, $month)` di `config/bootstrap.php`:

- Validasi `$series` regex `[A-Z][A-Z0-9-]{0,15}` dan `$year` 4 digit; bila `$month` diberikan harus
  2 digit 01–12 dan panjang seri ≤ 13.
- Kunci sequence: `series:month` bila bulan diberikan, atau `series` bila tidak; INSERT ... ON DUPLICATE KEY
  `LAST_INSERT_ID` pada `document_sequences(series, book_year, current_value)` (atomik).
- Format hasil selalu **bulanan**: `SERIES-YYYYMM-NNNN` (4 digit urut, maksimal 9999 per bulan; error
  `DomainException` bila lewat). Tidak ada pemanggil di kode yang memakai mode tahunan tanpa bulan.
- Seri yang dipakai: `PO`, `BAPB`, `INV`, `PAY`, `RET`, `POS`, `AR`, `QRIS`, `RAK`, `USP`, `JU`, `ADJ`.
  `JU`/`ADJ` juga memakai format bulanan.

### RBAC (Hak Akses)

Sumber kebenaran ada di tabel `access_features`, `role_feature_access`, `user_access_profiles`,
`user_feature_access`; `app_settings.user_access_ready = '1'` menandakan skema RBAC siap.

- `access_schema_ready()` mengecek empat tabel + setting tersebut (di-cache static).
- `current_user()` memuat `user` + `user_access_profiles.active` (COALESCE 1). Role di-uppercase;
  role mentah `ADMIN` dipetakan ke `ACCOUNTING`; role tak dikenal menjadi `OPERATOR`.
- `feature_access($id, $role)` menghitung map fitur: default dari `role_feature_access`, override
  eksplisit dari `user_feature_access` (nilai `allowed` 0/1 mengalahkan default role).
- `feature_allows($user, $code, $legacyRoles)` memakai map bila skema siap; jika belum, fallback
  daftar role legacy di `config/modules.php`.
- Fitur (`access_features.code`):
  `master.coa`, `master.supplier`, `master.anggota`, `master.customer`, `master.barang`,
  `master.unit_usaha`, `pembelian`, `pos`, `usp`, `settlement`, `jurnal`, `neraca-saldo`,
  `laporan`, `aging`, `users.manage`.
- Role labels (`role_labels()`): `ACCOUNTING` (Super Admin / Accounting), `PAJAK` (Admin Pajak),
  `GUDANG_TOKO` (Admin / Gudang Toko), `KASIR_TOKO` (Kasir Toko), `TELLER_USP` (Admin / Teller USP),
  `PENGAWAS` (Ketua / Pengawas), `OPERATOR`.
- Seeding default role (007 + 025): `ACCOUNTING` mendapat semua fitur kecuali `users.manage`
  (fitur itu diberikan ke user lama ber-role ADMIN lewat `user_feature_access` pada migrasi 007);
  `GUDANG_TOKO`: master.supplier/customer/barang + pembelian; `TELLER_USP`: master.anggota + usp;
  `KASIR_TOKO`: pembelian + pos; `PAJAK`: pembelian + jurnal; `PENGAWAS`: neraca-saldo, laporan,
  aging; `OPERATOR` tidak mendapat fitur apa pun.
- Modul SPA: `modules.php` membangun daftar modul dari `m_menu` aktif (`kode` 01–10 → key
  `dashboard`, `master`, `pembelian`, `pos`, `usp`, `settlement`, `jurnal`, `neraca-saldo`,
  `laporan`, `aging`), judul/ikon diambil dari `m_menu` (ikon `fa-*` di-normalisasi), lalu menambah
  modul `users` bila skema RBAC siap. `module_allows()`: dashboard selalu boleh; `master` boleh bila
  minimal satu section master boleh; `users` butuh `users.manage`; lainnya `feature_allows($user, $id, ...)`.
- `master_allows()` memetakan label section master menjadi kode fitur: spasi → `_`, lowercase,
  prefix `master.` (mis. `Barang` → `master.barang`, `Unit Usaha` → `master.unit_usaha`).
- Pembatasan tambahan per aksi (bukan fitur RBAC, dicek di kode domain/endpoint):
  - `item.php`: `update_sales_hpp` hanya `role_code === 'ACCOUNTING'`.
  - `pos.php`: stock opening/closing, edit COA, round PPN, sync amounts, edit/delete sale hanya
    `ACCOUNTING`; settle QRIS butuh akses modul `settlement`; POS sendiri butuh akses modul `pos`.
  - `purchase-orders.php`: batalkan PO hanya role mentah `ADMIN` (`po_can_cancel`); terima/retur
    `ACCOUNTING`/`GUDANG_TOKO`; invoice `ACCOUNTING`/`PAJAK`; pelunasan `ACCOUNTING`.
  - `usp.php`: master jenis transaksi & saldo awal hanya `ACCOUNTING`.
  - `jurnal.php`: jurnal manual hanya `ACCOUNTING`; preview modul mengikuti akses modul sumbernya.
  - `reset_tr.php`: role `ACCOUNTING` + (legacy ADMIN atau `users.manage`).

### Format Respons & Penanganan Error

- Semua endpoint JSON memakai `json_reply($status, $data)`: `Content-Type: application/json; charset=utf-8`,
  `json_encode(..., JSON_UNESCAPED_UNICODE)`.
- Sukses umum:
  - GET: `{ "rows": ... }` / objek data sesuai modul, kadang dibungkus `{ "data": ... }` untuk `api.php`.
  - POST simpan: 200 atau 201 dengan `message`, kadang `document_number`; GET/POST aksi tertentu 200.
- Konvensi error yang konsisten di endpoint:
  - `401` sesi berakhir (`Sesi berakhir. Silakan masuk kembali.`)
  - `403` tidak punya hak akses / CSRF kedaluwarsa / aksi terlarang
  - `405` metode tidak didukung (dengan header `Allow`)
  - `409` konflik domain (`DomainException`) / duplikat data (kode MySQL 1062)
  - `422` validasi input (`InvalidArgumentException`)
  - `503` error tak terduga / layanan tidak tersedia (detail hanya di `error_log`)
- `api.php` hanya menerima GET; 404 modul tidak ditemukan; 403 tanpa akses; error lain 503.
- Ekspor XLSX: file sementara dibuat `xlsx_export_workbook()`/`xlsx_export_sheets()` di
  `config/xlsx-export.php` (butuh ekstensi `ZipArchive`), dikirim dengan header MIME XLSX dan
  `Content-Disposition: attachment`, lalu di-`unlink` di blok `finally`.
  Ekspor tersedia di `coa.php` (`?export=xlsx`), `pos.php`, `usp.php`, `settlement.php`,
  `journal.php`, `trial-balance.php`, `financial-statements.php` (`?export=shu|neraca`),
  `aging.php`. `purchase-orders.php` tidak memiliki ekspor.

### Status Dokumen Utama (ringkas)

- **PO**: `DRAFT_PO` → `RECEIVED_GR` (BAPB) → `INVOICED` (invoice) → `PAID` (pelunasan);
  `DRAFT_PO` → `CANCELLED`. Tidak ada jalur kembali.
- **POS**: status tagihan tidak disimpan sebagai kolom `pos_sales`; diturunkan:
  - metode `TUNAI`/`BANK`: `PAID`; `KREDIT`: `pos_receivables.open_amount > 0` → `OPEN`, `= 0` → `PAID`;
  - `QRIS`: `pos_qris_queue.status` `PENDING`/`SETTLED`.
- **USP**: berdasarkan `posting_rule` jenis transaksi (`DEPOSIT`, `DISBURSE`, `REPAYMENT`,
  `INTEREST`, `DISBURSE_ELECTRO`); tidak ada kolom status transaksi.
- **Retur pembelian**: header `purchase_returns` tanpa status; BAPB retur dicatat dengan
  `inventory_movements.source_type = 'BAPB_RETURN'`; retur tambahan saat invoice memakai
  `source_type = 'PO_RETURN'` dengan nomor invoice.
- **Periode stok**: `inventory_stock_periods.kind` `OPENING`/`CLOSING`, unik per unit + tanggal
  `closed_through`.

### Peta Ketergantungan Modul

```
bootstrap.php
  ├── modules.php ──> m_menu, access_features, role_feature_access, user_feature_access, app_settings
  ├── autentikasi/pengguna ──> user, user_access_profiles, user_feature_access, audit_log
  ├── master (coa, business-units, supplier, members, customers, items)
  │      └── coa.php ──> business-units.php
  │      └── items.php ──> pos.php ──> inventory.php
  ├── pembelian
  │      ├── purchase-orders.php ──> business-units.php
  │      ├── goods-receipts.php ──> inventory.php
  │      ├── direct-goods-receipts.php ──> coa, purchase-orders, goods-receipts
  │      ├── purchase-returns.php ──> goods-receipts, fund-posting.php
  │      ├── supplier-invoices.php ──> purchase-returns.php
  │      └── supplier-payments.php ──> coa, purchase-orders (validasi tanggal via po_valid_date)
  ├── pos
  │      ├── pos.php ──> inventory.php
  │      ├── pos-bills.php ──> supplier-payments (po_payment_accounts), fund-posting, inventory
  │      ├── pos-maintenance.php ──> journal, pos-ppn
  │      ├── pos-hpp.php ──> coa
  │      ├── pos-ppn.php / pos-amounts.php ──> pos-hpp, pos-ppn
  │      └── pos-export.php ──> xlsx-export, journal
  ├── usp ──> usp-types (saling butuh daftar aturan)
  ├── settlement ──> business-units, pos-bills (po_payment_accounts, fund-posting), fund-posting
  ├── jurnal/laporan
  │      ├── journal.php ──> settlement.php (karena butuh fund? dan daftar source/unit)
  │      ├── trial-balance.php ──> journal.php
  │      ├── financial-statements.php ──> trial-balance.php
  │      └── aging.php (mandiri, baca tabel POS/USP/AP/jurnal)
  └── go-live-reset.php ──> bootstrap (daftar tabel & audit)
```

### Klasifikasi Tabel (Master / Header / Detail / Log)

- **Master**: `user`, `m_menu`, `app_settings`, `business_units`, `item_units`, `items`,
  `suppliers`, `member_statuses`, `members`, `customers`, `coa_accounts`, `usp_transaction_types`.
- **Header transaksi**: `purchase_orders`, `goods_receipts`, `direct_goods_receipts`,
  `purchase_returns`, `supplier_invoices`, `supplier_payments`, `pos_sales`, `usp_transactions`,
  `usp_qris_settlements`, `fund_transfers`, `manual_journals` (relasi 1-1 ke `journal_entries`),
  `inventory_stock_periods`.
- **Detail**: `purchase_order_lines`, `direct_goods_receipt_lines`, `pos_sale_lines`,
  `journal_lines` (detail jurnal, juga berperan log posting), `inventory_stock_balances`.
- **Log/mutasi/antrean**: `journal_entries`, `journal_lines`, `inventory_movements`, `audit_log`,
  `document_sequences`, `pos_receivables`, `pos_qris_queue`, `pos_bill_payments`,
  `coa_opening_balances`, `usp_loan_openings`, `user_access_profiles`, `user_feature_access`,
  `role_feature_access`, `access_features`.
- **View**: `journal_postings` (gabungan jurnal + nama akun + unit usaha hasil derivasi).

### Catatan Pembacaan Dokumen

- Semua detail tabel dan aturan divalidasi dari file migrasi `database/001`–`033` dan kode
  `config/*.php` / `public/*.php` per Desember 2026.
- Bila ada perbedaan antara komentar/`note/` dan kode, dokumentasi ini mengikuti kode.
- `docs/11-catatan-penting.md` memuat daftar lengkap temuan; jangan menganggapnya sebagai instruksi
  perbaikan otomatis — beberapa perilaku sengaja dipertahankan oleh developer.
