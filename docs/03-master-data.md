# 03 — Master Data

## 1. Tujuan & Alur Bisnis Singkat

Master data menyediakan referensi yang dipakai transaksi:

- **COA & saldo awal**: bagan akun (6 digit) beserta saldo awal per tahun buku (`app_settings.book_year`).
  COA dipakai jurnal, laporan, dan validasi akun transaksi. Saldo awal disimpan per tahun (draf;
  tidak ada penolakan selisih debit-kredit).
- **Supplier**: data pemasok, status PKP, NPWP, termin pembayaran; dipakai PO/invoice/pelunasan.
- **Anggota & status keanggotaan**: anggota koperasi dengan plafon pinjaman dan status; dipakai USP
  serta tautan customer Karyawan.
- **Customer**: data pelanggan POS dengan kategori, PKP, limit/termin kredit, dan opsional tautan
  ke anggota (hanya kategori KARYAWAN).
- **Barang & satuan**: SKU, nama, satuan (dari master `item_units`), status aktif, harga jual, HPP;
  HPP dapat memicu pembaruan HPP penjualan POS berjalan (khusus Accounting).
- **Unit usaha**: daftar unit (`PUSAT`, `UNIT TOKO`, `UNIT USP`, dan unit dari COA saat migrasi)
  yang dipakai sebagai dimensi stok, jurnal, PO, POS, USP, dan RAK.

Tidak ada endpoint hapus untuk COA, supplier, anggota/status, customer, satuan, dan unit usaha.
Satu-satunya hapus di modul master adalah hapus barang (`items`) dengan syarat belum dipakai.

## 2. Struktur File & Endpoint

### File
| File | Isi |
|------|-----|
| `config/coa.php` | Validasi/simpan COA + saldo awal, versi hash, total |
| `config/business-units.php` | Daftar & simpan unit usaha |
| `config/supplier.php` | Validasi/simpan supplier |
| `config/members.php` | Validasi/simpan anggota & status keanggotaan |
| `config/customers.php` | Validasi/simpan customer |
| `config/items.php` | Validasi/simpan/hapus barang, simpan satuan, syarat hapus barang, pemicu update HPP POS |
| `config/coa-excel.php`, `config/coa-export.php`, `config/xlsx-export.php` | Impor XLSX COA (CLI) dan ekspor XLSX COA |
| `config/modules.php` | Daftar section master & hak aksesnya |
| `public/coa.php`, `public/suppliers.php`, `public/members.php`, `public/customers.php`, `public/items.php`, `public/business-units.php` | Endpoint JSON |
| `public/coa.js`, `suppliers.js`, `members.js`, `customers.js`, `items.js`, `business-units.js`, `master-pagination.js` | UI master (dirender lewat `renderMasterData` di `coa.js`) |
| `bin/import-coa.php`, `bin/import-suppliers.php`, `bin/import-members.php` | Impor CLI dari workbook `KertasKerja.xlsx` |

### Endpoint
| Modul | Metode | Endpoint | Aksi / Parameter |
|-------|--------|----------|------------------|
| COA | GET | `coa.php` | Daftar akun + saldo awal tahun aktif + `totals` + `units`; `?export=xlsx` menghasilkan file XLSX (butuh `ZipArchive`) |
| COA | POST | `coa.php` | Field `year` harus sama dengan tahun buku aktif; `code,name,category,subcategory,default_unit,normal_side,debit,credit,version`; `version` kosong = create, terisi = update dengan optimistic lock; respons 201/200/409/422 |
| Supplier | GET | `suppliers.php` | `rows` (termasuk `payable_open`) + `ppn_percent` |
| Supplier | POST | `suppliers.php` | `code,name,npwp,pkp_status,payment_days,address,contact,revision`; create/update |
| Anggota | GET | `members.php` | `members` + `statuses` |
| Anggota | POST | `members.php` | `resource=member|status`; field sesuai resource; `revision` untuk update |
| Customer | GET | `customers.php` | `rows` (termasuk `receivable_open`) + `members` (anggota belum tertaut; hanya bila boleh akses Master Anggota) |
| Customer | POST | `customers.php` | `code,name,category,pkp_status,npwp,credit_limit,payment_days,credit_allowed,member_code,revision` |
| Barang | GET | `items.php` | `rows` (termasuk `can_delete`), `units`, `can_update_sales_hpp` (true untuk Accounting) |
| Barang | POST | `items.php` | `resource=item` (default) `action=save|delete`; `resource=unit` `action=save`; `revision`; item: `sku,name,unit,active,sale_price,unit_cost`; `update_sales_hpp=1` khusus Accounting; delete butuh `sku` |
| Unit Usaha | GET | `business-units.php` | `units` (`code,name,revision`) |
| Unit Usaha | POST | `business-units.php` | `code,name,revision`; 200 `message` |

Catatan: `coa.php` POST memakai `action` tidak eksplisit (selalu simpan); method selain GET/POST → 405.
Semua endpoint POST memerlukan CSRF (`csrf_valid`).

## 3. Tabel Database & Relasi

### `coa_accounts` (master)
- Kolom: `code VARCHAR(6)` **PK**, `name VARCHAR(160)`, `category VARCHAR(24)`,
  `subcategory VARCHAR(120)`, `default_unit VARCHAR(24)`, `normal_side CHAR(1)`.
- **FK** (migrasi 025): `default_unit` → `business_units.code`.
- Operasi: `SELECT` daftar/lookup; `INSERT` if not exists; `UPDATE` saat edit (semua kolom kecuali code);
  tidak ada `DELETE`.
- Dipakai oleh: `journal_lines.account_code`, `coa_opening_balances.account_code`,
  `supplier_payments.account_code`, `usp_transaction_types.account_code`,
  `pos_bill_payments.account_code`, `usp_transactions.account_code`,
  `usp_qris_settlements.account_code`, `fund_transfers.from_account/to_account`.

### `coa_opening_balances` (saldo awal per tahun)
- Kolom: `book_year SMALLINT UNSIGNED`, `account_code VARCHAR(6)` **PK komposit**;
  `debit DECIMAL(14,2)`, `credit DECIMAL(14,2)`.
- **FK** `account_code` → `coa_accounts.code`.
- Operasi: `SELECT` (termasuk lock `FOR UPDATE` di `coa_row`), `INSERT ... ON DUPLICATE KEY UPDATE`
  (`debit`,`credit`); `DELETE` tidak ada.
- Dipakai laporan: neraca saldo, SHU & neraca, aging, saldo awal USP (`110014`), jurnal buku besar.

### `suppliers` (master)
- Kolom: `code VARCHAR(24)` **PK**, `name VARCHAR(160)`, `npwp VARCHAR(32)`,
  `pkp_status VARCHAR(7)`, `payment_days SMALLINT UNSIGNED`, `address VARCHAR(240)`,
  `contact VARCHAR(160)`, `revision INT UNSIGNED DEFAULT 1`.
- Relasi referensi: `purchase_orders.supplier_code`, `supplier_invoices.supplier_code`,
  `direct_goods_receipts.supplier_code`.
- Operasi: `SELECT`, `INSERT`, `UPDATE` (+1 revision); tidak ada `DELETE`.

### `member_statuses` (master)
- Kolom: `kd_sts VARCHAR(20)` **PK**, `nm_sts VARCHAR(80)` UNIQUE, `revision INT UNSIGNED`.
- Seed 005: `TETAP` (Anggota Tetap), `NON-TETAP` (Anggota Non-Tetap).
- Operasi: `SELECT`, `INSERT`, `UPDATE` (+1 revision); tidak ada `DELETE`.
- Direferensi `members.kd_sts`.

### `members` (master)
- Kolom: `code VARCHAR(32)` **PK**, `name VARCHAR(160)`, `department VARCHAR(120)`,
  `kd_sts VARCHAR(20)`, `loan_limit DECIMAL(14,2)`, `revision INT UNSIGNED`.
- **FK** `kd_sts` → `member_statuses.kd_sts`.
- Referensi: `customers.member_code`, `usp_loan_openings.member_code`, `usp_transactions.member_code`.
- Operasi: `SELECT`, `INSERT`, `UPDATE` (+1 revision); tidak ada `DELETE`.

### `customers` (master)
- Kolom: `code VARCHAR(32)` **PK**, `name VARCHAR(160)`,
  `category ENUM('UMUM','KARYAWAN','KORPORASI')`, `pkp_status ENUM('PKP','NON-PKP')`,
  `npwp VARCHAR(32)`, `credit_limit DECIMAL(14,2) UNSIGNED`, `payment_days SMALLINT UNSIGNED`,
  `credit_allowed TINYINT UNSIGNED`, `member_code VARCHAR(32) NULL UNIQUE`,
  `revision INT UNSIGNED`.
- **FK** `member_code` → `members.code`.
- Seed 006: `CUST-000` (Pelanggan Umum, UMUM, NON-PKP, limit 0, termin 0, kredit 0).
- Referensi: `pos_sales.customer_code`, `pos_receivables.customer_code`.
- Operasi: `SELECT`, `INSERT` (termasuk `member_code`), `UPDATE` (tanpa `member_code`, +1 revision);
  tidak ada `DELETE`.

### `item_units` (master)
- Kolom: `code VARCHAR(32)` **PK**, `name VARCHAR(80)`, `revision INT UNSIGNED`.
- Seed 010: `PCS`, `DUS`, `KG`, `L`, `PAK` + unit dari `items` yang sudah ada.
- Direferensi `items.unit`, `purchase_order_lines.unit_code`, `pos_sale_lines.unit_code`,
  `inventory_movements.unit_code`, `inventory_stock_balances.unit_code`.
- Operasi: `SELECT`, `INSERT`, `UPDATE` (+1 revision); tidak ada `DELETE`.
  Catatan: edit `item_unit_save` memakai `$code` sebagai kunci; kode tidak bisa diubah (input `code`
  harus sama dengan kode existing; update hanya mengubah `name`).

### `items` (master)
- Kolom (009 + 028): `sku VARCHAR(40)` **PK**, `name VARCHAR(160)`, `unit VARCHAR(32)`,
  `active TINYINT UNSIGNED DEFAULT 1`, `revision INT UNSIGNED`, `sale_price DECIMAL(11,2) NULL`,
  `unit_cost DECIMAL(11,2) NULL`.
- **FK** `unit` → `item_units.code` (ditambah 010).
- **CHECK**: `active IN (0,1)`, `sale_price > 0`, `unit_cost >= 0`.
- Referensi: `purchase_order_lines.sku`, `pos_sale_lines.sku`, `inventory_movements.sku`,
  `inventory_stock_balances.sku`.
- Operasi: `SELECT`, `INSERT`, `UPDATE` (+1 revision), `DELETE` hanya bila lolos
  `item_unused_condition`:
  `NOT EXISTS purchase_order_lines`, `pos_sale_lines`, `inventory_movements`,
  `inventory_stock_balances` untuk SKU tersebut.

### `business_units` (master)
- Kolom: `code VARCHAR(24)` **PK**, `name VARCHAR(80)`, `revision INT UNSIGNED`.
- Seed 025: `PUSAT`, `UNIT TOKO`, `UNIT USP` + `default_unit` COA yang ada.
- Direferensi: `coa_accounts.default_unit`, `purchase_orders.unit_code`,
  `manual_journals.unit_code`, `fund_transfers.from_unit/to_unit`,
  `journal_entries.business_unit_code`, `inventory_movements.business_unit_code`,
  `inventory_stock_periods.business_unit_code`.
- Operasi: `SELECT`, `INSERT`, `UPDATE` (+1 revision, hanya nama); tidak ada `DELETE`.

## 4. Aturan Validasi & Logika Khusus

### COA (`config/coa.php`, `public/coa.php`)
- Tahun buku dibaca dari `app_settings.book_year`; wajib 4 digit bukan nol, jika tidak → error 503/500
  (`Tahun buku belum diatur.`).
- Validasi `coa_validate`:
  - `code`: 6 digit (`[0-9]{6}`).
  - `name`: 1–160 karakter non-kontrol Unicode; `subcategory`: 1–120 karakter non-kontrol.
  - `category`: salah satu `ASET`, `KEWAJIBAN`, `EKUITAS`, `PENDAPATAN`, `BEBAN`.
  - `default_unit`: harus ada di `business_units`.
  - `normal_side`: `D`/`K`.
  - `debit`/`credit`: format `0` atau angka positif maksimal 12 digit dengan ≤2 desimal; disimpan
    dua desimal; **tidak boleh keduanya bukan nol**.
- Versi baris: `coa_version($row)` = `sha256(json_encode($row))`. GET menyertakan `version` per baris
  (kecuali export). POST:
  - `year` harus sama dengan tahun buku aktif, kalau tidak 409 `Tahun buku berubah. Muat ulang data COA.`
  - `version` kosong + kode sudah ada → 409 `Kode COA sudah digunakan.`
  - `version` terisi + akun tidak ada atau hash beda → 409 `Akun telah berubah...`
- Transaksi: `coa_row(code, year, lock=true)` (`FOR UPDATE`), lalu `coa_write`:
  update `coa_accounts` atau insert; upsert `coa_opening_balances` untuk tahun aktif; audit
  `COA_CREATE`/`COA_UPDATE` reference `tahun:kode`.
- `coa_totals` menghitung total debit/kredit/selisih saldo awal tahun aktif; **tidak ada penolakan**
  bila `difference != 0`.
- Tidak ada penjagaan akun dipakai jurnal saat edit/hapus; tidak ada endpoint hapus.
- Export XLSX butuh `ZipArchive`; `bin/import-coa.php`:
  - CLI saja, membaca baris via `coa_xlsx_rows(file)`.
  - Tahun impor harus sama dengan `book_year` aktif.
  - Akun yang sudah ada dibandingkan persis; bila beda → impor dibatalkan (semua dalam transaksi).
  - Akun baru ditulis via `coa_write`; mencetak jumlah akun & total draf.

### Supplier (`config/supplier.php`, `public/suppliers.php`)
- `code`: uppercase; regex `[A-Z0-9][A-Z0-9-]{0,23}`.
- `name`: 1–160 non-kontrol; `address`: 0–240; `contact`: 0–160.
- `pkp_status`: `PKP`/`NON-PKP`.
- `npwp`: boleh kosong untuk NON-PKP; untuk PKP wajib; hanya angka/titik/tanda hubung (pola
  `[0-9]{1,32}(?:[.-][0-9]+)*`), maks 32 karakter.
- `payment_days`: 0–3650 hari (bulat, input digit 1–4).
- Simpan transaksi: lock baris existing `FOR UPDATE`; `revision` kosong + sudah ada → 409;
  `revision` ada + beda → 409; `supplier_save` insert atau update +1 revision; audit
  `SUPPLIER_CREATE`/`SUPPLIER_UPDATE`.
- GET menghitung `payable_open` per supplier = `SUM(COALESCE(supplier_invoices.supplier_total,
  supplier_invoices.total))` untuk PO berstatus `INVOICED`; `ppn_percent` = `ppn_percent` aktif
  untuk supplier PKP, `'0'` untuk NON-PKP.
- `bin/import-suppliers.php`: impor CLI dari sheet `3_Master_Entitas` kolom A–H (A code, B name,
  C npwp, D pkp_status, F payment_days, G address, H contact); duplikat code ditolak; data existing
  harus sama persis atau impor dibatalkan.

### Anggota (`config/members.php`, `public/members.php`)
- Resource `status`:
  - `kd_sts` uppercase regex `[A-Z0-9][A-Z0-9-]{0,19}`; `nm_sts` 1–80 non-kontrol; `revision` opsional.
  - Unique nama status di DB (`nm_sts`); duplikat → 409 1062.
- Resource `member`:
  - `code` uppercase regex `[A-Z0-9][A-Z0-9-]{0,31}`; `name` 1–160; `department` 0–120;
    `kd_sts` uppercase regex dan harus ada di `member_statuses`;
    `loan_limit` 0/positif maks 12 digit, ≤2 desimal → disimpan dua desimal.
  - `member_save` update semua field kecuali key +1 revision; insert untuk create.
- Simpan transaksi: lock existing `FOR UPDATE`, cek revision, cek status untuk member, insert/update,
  audit `MEMBER_CREATE/UPDATE` atau `MEMBER_STATUS_CREATE/UPDATE`.
- `bin/import-members.php`: sheet `3_Master_Entitas` kolom A–E (code, name, department,
  status_label, loan_limit); label status harus `Anggota Tetap`/`Anggota Non-Tetap`; existing harus
  sama persis.

### Customer (`config/customers.php`, `public/customers.php`)
- `code` uppercase regex `[A-Z0-9][A-Z0-9-]{0,31}`; `name` 1–160 non-kontrol.
- `category`: `UMUM` / `KARYAWAN` / `KORPORASI`; `CUST-000` wajib `UMUM`.
- `pkp_status`: `PKP`/`NON-PKP`; `npwp` wajib untuk PKP, maks 32, pola angka/titik/tanda hubung;
  NIK juga diterima karena pola yang sama.
- `payment_days`: 0–3650.
- Bila `category = UMUM`: `credit_limit` dipaksa `'0'`, `credit_allowed` dipaksa `'0'`.
- `credit_limit`: 0/positif maks 12 digit ≤2 desimal; `credit_allowed`: `'0'`/`'1'`.
- `member_code`: boleh kosong (diubah menjadi `null`); bila diisi hanya untuk category `KARYAWAN`
  dan format kode anggota valid.
- Aturan endpoint/transaksi:
  - Hanya user dengan akses Master Anggota yang boleh mengisi `member_code` (dicek di endpoint).
  - Saat update: **tidak boleh** mengisi `member_code`; customer yang sudah tertaut tidak boleh
    diubah kategorinya keluar dari `KARYAWAN`.
  - Bila mengisi `member_code` saat create: anggota harus ada; anggota yang sudah tertaut ke
    customer lain ditolak 409.
  - `customer_save` update tidak menulis `member_code` (nilai tidak berubah).
  - Audit `CUSTOMER_CREATE/UPDATE`; GET menampilkan `linked_member` boolean, `receivable_open`
    (`SUM(pos_receivables.open_amount)`).
  - Duplikat `code` atau `member_code` → 409 1062.

### Barang & Satuan (`config/items.php`, `public/items.php`)
- Item:
  - `sku` uppercase regex `[A-Z0-9][A-Z0-9._-]{0,39}`; `name` 1–160 non-kontrol; `unit` 1–32
    non-kontrol **dan harus ada** di `item_units`; `active` `'0'|'1'`.
  - `sale_price`: opsional (hanya diproses bila key ada); kosong → `null`; format maks 9 digit
    ≤2 desimal dan harus `> 0`.
  - `unit_cost`: opsional; kosong → `null`; format maks 9 digit ≤2 desimal; dibulatkan ke rupiah
    utuh (`pos_whole_hpp`: `round(..., 0, PHP_ROUND_HALF_UP)`, disimpan `N.00`, maks 999.999.999).
- Simpan item `item_save`:
  - Transaksi; bila `update_sales_hpp` (hanya boleh Accounting di endpoint): lock semua
    `business_units` dengan `ORDER BY code FOR UPDATE` sebelum lock item.
  - Cek satuan ada; lock item existing `FOR UPDATE`; revision kosong + existing → 409 SKU sudah
    digunakan; revision ada + beda → 409; insert/update +1 revision; audit `ITEM_CREATE/UPDATE`.
  - Bila `updateSales` dan existing dan payload memuat `unit_cost` → panggil
    `pos_apply_master_hpp($sku, $unit_cost, $userId)` (lihat 05; mengembalikan jumlah penjualan
    tahun aktif yang diperbarui dan dicatat `POS_HPP_UPDATE` per penjualan).
  - Respons menyertakan pesan jumlah penjualan yang HPP-nya diperbarui.
- Hapus item `item_delete`: wajib `sku` valid + `revision`; transaksi lock item, cek revision,
  cek `item_unused_condition`; bila dipakai/ada saldo stok → 409; `DELETE`; audit `ITEM_DELETE`.
- Satuan `item_unit_save`:
  - Create (`revision` kosong): `code` uppercase regex `[A-Z0-9][A-Z0-9._-]{0,31}`; sudah ada → 409.
  - Update: `code` harus cocok dengan baris existing (1–32 non-kontrol) dan `revision` cocok;
    hanya `name` yang berubah.
  - `name`: 1–80 non-kontrol.
  - Transaksi lock existing, insert/update +1 revision, audit `ITEM_UNIT_CREATE/UPDATE`.
- Satuan tidak dapat dihapus lewat aplikasi.

### Unit Usaha (`config/business-units.php`, `public/business-units.php`)
- `code` uppercase regex `[A-Z0-9][A-Z0-9 _-]{0,23}`; `name` 1–80 non-kontrol; `revision` string
  digit atau `''`.
- Transaksi lock existing; create duplikat → 409; update revision beda/tidak ada → 409; update hanya
  `name` +1 revision; insert `code,name`; audit `BUSINESS_UNIT_CREATE/UPDATE`.
- Tidak ada pembatasan jumlah/nama unit khusus selain regex; unit dipakai di banyak FK.

## 5. Ketergantungan

- **COA**:
  - `business_units.php` (validasi `default_unit`);
  - `app_settings.book_year`;
  - dipakai `journal.php` (validasi akun header/jurnal manual), `goods-receipts.php` (cek akun
    110017/210040), `pos.php` (akun jurnal default & PPN), `pos-bills.php` (akun pembayaran),
    `supplier-payments.php` (akun pembayaran & 210039), `usp.php` (akun transaksi),
    `settlement.php` (akun transfer & QRIS), laporan (trial balance, SHU/neraca, aging).
- **Supplier**: dipakai `purchase-orders.php`, `supplier-invoices.php`, `direct-goods-receipts.php`,
  `suppliers.php` GET (`supplier_invoices`, `purchase_orders`).
- **Anggota**: dipakai `customers.php` (tautan), `usp.php` (`members`, `usp_loan_openings`,
  `usp_transactions`), `members.php`.
- **Customer**: dipakai `pos.php` (`customers`, snapshot di `pos_sales`), `aging.php`,
  `pos-bills.php` (lock customer).
- **Barang/Satuan**: dipakai `purchase-orders.php`, `goods-receipts.php`,
  `direct-goods-receipts.php`, `purchase-returns.php`, `pos.php`, `pos-maintenance.php`,
  `pos-amounts.php`, `inventory.php`, `pos.php` stock management, `items.php` sendiri memicu
  `pos-hpp.php` → `pos.php` → `inventory.php` (ada ketergantungan melingkar tak langsung).
- **Unit Usaha**: dipakai hampir semua transaksi & laporan; `coa.php`, `purchase-orders.php`,
  `pos.php`, `usp.php`, `settlement.php`, `journal.php` (`journal_filters`/validasi unit),
  `inventory.php`.
- **CLI impor**: butuh tabel master & `app_settings.book_year`; `coa-excel.php` membaca XLSX dengan
  parser internal.

## Catatan Penting

- **COA**: edit/hapus tidak mengecek apakah akun sudah dipakai `journal_lines`/transaksi; akun
  dengan mutasi bisa diubah nama/kategori/unit/saldonya. Tidak ada endpoint hapus COA, tetapi
  `coa_opening_balances` dan referensi FK mencegah penghapusan langsung di DB. Saldo awal boleh
  tidak seimbang (`difference != 0`) karena tidak divalidasi di server.
- **COA**: `coa_validate` mewajibkan `subcategory` minimal 1 karakter, padahal kolom DB
  `VARCHAR(120) NOT NULL`; seed/COA lama bisa kosong? (validasi hanya untuk input baru).
- **COA**: lock `coa_row` memakai `SELECT ... LEFT JOIN ... FOR UPDATE`; pada MySQL, `FOR UPDATE`
  dengan LEFT JOIN dapat mengunci baris dari tabel yang di-join juga. Tidak ada masalah fungsional
  yang terlihat, tetapi perlu diperhatikan saat deadlock.
- **Supplier**: `contact` boleh kosong; `payable_open` hanya menghitung PO `INVOICED`, bukan
  `PAID`/`RECEIVED_GR`; tidak menghitung sisa yang sudah dibayar sebagian (pelunasan selalu penuh).
- **Anggota**: `loan_limit` tidak dibatasi terhadap saldo awal/pencairan di master; validasi
  plafon terjadi saat transaksi USP. Status anggota tidak dapat dihapus lewat UI meski tidak dipakai.
- **Customer**: `customer_save` update tidak memperbarui `member_code` — meskipun
  `customer_validate` menerimanya, tautan anggota hanya bisa dibuat saat create dan tidak bisa
  dilepas/dipindah lewat update. `member_code` nullable unik; `member_code=''` dari form diubah `null`.
- **Customer**: `member_code` hanya boleh diisi user dengan akses Master Anggota, tetapi
  perubahan `category` dari `KARYAWAN` ke non-KARYAWAN ditolak hanya bila sudah tertaut
  (`existing.member_code !== null`); customer KARYAWAN tanpa tautan bebas diubah.
- **Barang**: `item_save` memakai `$prices = $row + ($existing ?: array()) + array('sale_price' => null, 'unit_cost' => null);`
  — operasi `+` mempertahankan nilai kiri; bila key harga tidak dikirim, nilai existing dipakai;
  bila key dikirim kosong, `$row[field] = null` menimpa existing. Perhatikan bahwa `unit_cost` yang
  dikirim kosong (`''`) akan mengosongkan HPP existing, bukan mempertahankan.
- **Barang**: `pos_apply_master_hpp` dipicu bila `updateSales` dan existing dan key `unit_cost`
  ada — tidak mengecek apakah satuan berubah atau apakah SKU punya baris penjualan dengan satuan
  berbeda; semua baris SKU di tahun aktif ditimpa (lihat 05).
- **Barang**: `item_unused_condition` hanya mengecek `purchase_order_lines`, `pos_sale_lines`,
  `inventory_movements`, `inventory_stock_balances`; barang yang sudah dipakai di
  `direct_goods_receipt_lines` (tidak ada SKU, hanya nama) atau referensi lain secara tidak langsung
  tidak terdeteksi — tetapi karena direct receipt tidak menyimpan SKU, penghapusan item tidak
  memengaruhi detail direct receipt. Barang yang punya `sale_price`/`unit_cost` null tidak muncul
  di `pos_sale_items` dan tidak bisa dijual di POS.
- **Satuan**: tidak ada endpoint hapus satuan; update memakai `code` lama dan `revision`; nama
  satuan tidak unik di DB.
- **Unit Usaha**: kode unit yang diubah tidak mungkin (kode adalah PK), hanya nama; penambahan unit
  baru tidak otomatis membuat akun COA, tetapi unit baru bisa langsung dipakai transaksi yang
  memvalidasi ke `business_units`. Menghapus unit tidak tersedia.
- **Umum**: semua endpoint master tidak menangani duplikat dengan pesan seragam — hanya beberapa
  menangkap kode MySQL 1062; error lain 503 generik.
