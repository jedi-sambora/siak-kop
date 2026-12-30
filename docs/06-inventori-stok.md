# 06 — Inventori & Stok

## 1. Tujuan & Alur Bisnis Singkat

Modul inventori menyediakan satu sumber logika stok untuk seluruh transaksi:

- **Mutasi stok** (`inventory_movements`): setiap dokumen yang mengubah stok menulis baris mutasi
  dengan kunci generik `(source_type, source_number, source_line)`.
  - `BAPB` (penerimaan PO / tanpa PO) → qty positif, dpp positif.
  - `BAPB_RETURN` dan `PO_RETURN` (retur pembelian) → qty negatif, dpp negatif.
  - `POS` (penjualan) → qty negatif, dpp negatif (= HPP).
- **Periode & saldo stok** per unit usaha (`inventory_stock_periods`, `inventory_stock_balances`):
  - **Saldo awal (OPENING)** menetapkan tanggal mulai (`closed_through = tanggal mulai - 1 hari`)
    dan qty opname per barang; hanya boleh satu kali per unit dan harus setelah semua penjualan
    lama unit tersebut.
  - **Closing (CLOSING)** membekukan saldo sistem pada tanggal tertentu (`closed_through = tanggal
    closing`); closing baru harus setelah periode terakhir.
  - **Refresh closing POS**: penjualan bertanggal mundur (backdated) yang masih setelah periode
    terakhir akan menghitung ulang saldo seluruh closing yang terdampak.
- **Pengecekan ketersediaan stok** (`inventory_require_quantity`) dipakai sebelum mengurangi stok
  (POS, retur) dengan memperhitungkan saldo awal periode dan seluruh mutasi setelahnya, termasuk
  memastikan mutasi mundur tidak membuat saldo tanggal sesudahnya negatif.
- **Tampilan stok** (`inventory_stock_view`) dipakai UI POS untuk menampilkan saldo per unit dan
  tanggal, mendukung eksklusi penjualan yang sedang diedit.

Tidak ada endpoint CRUD inventori tersendiri; fungsi stok dipanggil oleh modul POS, pembelian, dan
maintenance POS.

## 2. Struktur File & Endpoint

### File

| File | Isi |
|------|-----|
| `config/inventory.php` | `inventory_lock_unit`, `inventory_latest_period`, `inventory_posting_period`, `inventory_pos_base`, `inventory_pos_posting_period`, `inventory_refresh_pos_closings`, `inventory_write_period_balances`, `inventory_quantity_milli`, `inventory_balance_rows`, `inventory_require_quantity`, `inventory_stock_view`, `inventory_save_period` |
| `public/pos.php` | Endpoint yang mengekspos tampilan stok & simpan periode (lihat di bawah) |
| `config/pos.php`, `config/pos-maintenance.php` | Penulisan mutasi POS & refresh closing |
| `config/goods-receipts.php`, `config/direct-goods-receipts.php`, `config/purchase-returns.php` | Penulisan mutasi penerimaan/retur & validasi periode/stok |

### Endpoint terkait

Tidak ada `public/inventory.php`. Akses inventori melalui endpoint berikut:

| Endpoint | Parameter / Action | Auth | Kegunaan |
|----------|-------------------|------|----------|
| `public/pos.php` GET | `stock=1&unit=&date=&posting=&exclude_sale=&manage=1` | modul `pos`; `manage=1` hanya menambah data `items` untuk Accounting | `inventory_stock_view()`; mengembalikan `period`, `available`, `rows`; `manage=1` (Accounting) menambah `items` |
| `public/pos.php` POST | `action=stock_opening` atau `action=stock_closing` | Accounting (`role_code`) + modul `pos` + CSRF | `inventory_save_period()`; 201 |
| `public/purchase-orders.php` POST | `action=receive` (via PO), `action=return` | lihat 04 | Mutasi `BAPB` / `BAPB_RETURN` |
| `public/purchase-orders.php` POST | `action=invoice` dengan `returns` | lihat 04 | Mutasi `PO_RETURN` |
| `public/direct-goods-receipts.php` POST | simpan BAPB tanpa PO | lihat 04 | Mutasi `BAPB` |
| `public/pos.php` POST | `action=sale`, `edit_sale`, `delete_sale`, `edit_coa`, `round_ppn`, `sync_sale_amounts` | modul `pos` / Accounting | Mutasi `POS`, refresh closing, update dpp HPP |

Field `stock_opening`/`stock_closing`: `unit`, `stock_date`, dan untuk opening `quantities` (JSON
objek `{sku: qty}`; qty string `0–15 digit` maks 3 desimal). Untuk closing `quantities` diabaikan.

## 3. Tabel Database & Relasi

### `inventory_movements` (mutasi stok)
- **PK**: `(source_type, source_number, source_line)`.
- **Kolom** (012 + 030): `source_type VARCHAR(24)`, `source_number VARCHAR(32)`,
  `source_line SMALLINT UNSIGNED`, `movement_date DATE`, `sku VARCHAR(40)`,
  `unit_code VARCHAR(32)` (satuan item), `business_unit_code VARCHAR(24) NULL` (030),
  `quantity DECIMAL(12,3)`, `dpp DECIMAL(20,2)`.
- **Indeks**: `(sku, unit_code, movement_date)` (012), `(business_unit_code, movement_date, sku,
  unit_code)` dan `(business_unit_code, sku, unit_code, movement_date)` (030).
- **FK**: `sku` → `items(sku)`, `unit_code` → `item_units(code)`,
  `business_unit_code` → `business_units(code)` (nullable).
- **CHECK**: `quantity <> 0`.
- **Operasi kode**: `INSERT` dari `goods-receipts.php`, `direct-goods-receipts.php`,
  `purchase-returns.php`, `pos.php`; `UPDATE dpp` dari `pos-hpp.php` (sinkronisasi HPP);
  `DELETE` dari `pos-maintenance.php` (hapus/ubah penjualan).
- **Kunci generik**: tidak ada FK ke dokumen sumber; `source_type` yang dipakai saat ini:
  `BAPB`, `BAPB_RETURN`, `PO_RETURN`, `POS`. `business_unit_code` diisi unit usaha transaksi
  (untuk POS/PO dari unit; direct receipt dari input unit; retur dari unit PO). Baris lama yang
  belum terisi di-backfill migrasi 030 berdasarkan `journal_entries`.

### `inventory_stock_periods` (periode stok)
- **PK**: `id BIGINT UNSIGNED AUTO_INCREMENT`.
- **Kolom**: `business_unit_code VARCHAR(24)`, `closed_through DATE`,
  `kind ENUM('OPENING','CLOSING')`, `recorded_by INT UNSIGNED`,
  `recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP`.
- **Unik**: `(business_unit_code, closed_through)`.
- **FK**: `business_unit_code` → `business_units(code)`, `recorded_by` → `user(id_user)`.
- **Operasi**: `SELECT` (latest, base, closing terdampak; tanpa `FOR UPDATE`, mengandalkan lock
  unit); `INSERT`; **tidak ada** `UPDATE`/`DELETE`.
- **Arti `closed_through`**:
  - `OPENING`: tanggal mulai saldo awal − 1 hari. Saldo berlaku untuk transaksi tanggal
    `> closed_through`.
  - `CLOSING`: tanggal closing. Saldo adalah saldo akhir sampai tanggal tersebut (inklusif).

### `inventory_stock_balances` (saldo per periode)
- **PK**: `(period_id, sku, unit_code)`.
- **Kolom**: `quantity DECIMAL(18,3)`.
- **FK**: `period_id` → `inventory_stock_periods(id)`, `sku` → `items(sku)`,
  `unit_code` → `item_units(code)`.
- **CHECK**: `quantity >= 0`.
- **Operasi**: `SELECT` saldo; `INSERT` saat periode dibuat; `DELETE` seluruh baris periode saat
  `inventory_refresh_pos_closings` lalu di-insert ulang. Qty 0 tidak disimpan.

### Tabel yang dibaca
- `business_units`: validasi unit & lock baris `FOR UPDATE` (`inventory_lock_unit`).
- `items`, `item_units`: daftar barang/satuan (opening mengambil semua `items` beserta `unit`).
- `journal_entries`: dipakai menghitung unit penjualan lama (fallback `business_unit_code` dengan
  `COALESCE(..., 'UNIT TOKO')`) dan backfill migrasi.
- `pos_sales`/`pos_sale_lines`/`journal_entries`: dipakai pos maintenance & refresh.

## 4. Aturan Validasi & Logika Khusus

### Locking
- Setiap penulis stok **wajib** lock baris `business_units` unit terkait lebih dulu melalui
  `inventory_lock_unit($unit)` (`SELECT ... FOR UPDATE`). Bila unit tidak ada → 422.
- `pos_update_sale` mengunci dua unit (lama & baru) setelah diurutkan secara string untuk mencegah
  deadlock.
- `inventory_posting_period()` juga memanggil `inventory_lock_unit()`; pemanggil yang sudah lock
  unit akan memakai lock yang sama (MySQL mengizinkan re-lock baris yang sama dalam transaksi).

### Periode transaksi non-POS (`inventory_posting_period`)
- Signature: `inventory_posting_period($unit, $date, $requireOpening = false)`.
- Mengembalikan periode terakhir unit (`inventory_latest_period`, berdasarkan `closed_through`
  terbesar) atau `null` bila belum ada periode.
- Bila `$requireOpening` true dan belum ada periode → `DomainException`.
- Bila ada periode dan `$date <= closed_through` terakhir → `DomainException` ("Tanggal transaksi
  stok harus setelah ... untuk unit ..."). Jadi BAPB/direct receipt/retur harus bertanggal setelah
  penutupan terakhir unit; transaksi pada tanggal `closed_through` ditolak.
- Catatan: `requireOpening` default false; pemanggil saat ini (BAPB, direct receipt, retur) tidak
  memaksa adanya saldo awal sebelum penerimaan.

### Basis periode POS (`inventory_pos_base` & `inventory_pos_posting_period`)
- `inventory_pos_base($unit, $date)` mencari periode dengan `closed_through < $date` terbaru
  (strictly less). POS pada tanggal closing memakai periode sebelumnya sebagai basis, lalu closing
  pada tanggal itu dihitung ulang bila perlu.
- `inventory_pos_posting_period($unit, $date)`:
  - Bila tidak ada basis (`closed_through < date`) **dan** unit belum punya periode sama sekali →
    `DomainException('Saldo awal stok unit ... belum diisi.')`.
  - Bila unit sudah punya periode tetapi `date` sebelum/ pada periode pertama (tidak ada basis) →
    mengembalikan `null`; penjualan dicatat sebagai **riwayat sebelum saldo awal** (pos_save tidak
    mengecek stok).
  - Selain itu mengembalikan periode basis terbaru (boleh OPENING atau CLOSING).

### Saldo berjalan (`inventory_balance_rows`)
- Untuk periode `$period` dan tanggal `$date`, saldo dihitung:
  - saldo `inventory_stock_balances` milik `$period['id']` (bila `$period` null, id `'0'` → tidak ada
    baris), **ditambah**
  - seluruh `inventory_movements` dengan `business_unit_code = $unit` dan
    `movement_date > $period['closed_through']` (atau `> '1000-01-01'` bila periode null) dan
    `movement_date <= $date`.
- Bila `$excludePos` diisi, mutasi dengan `source_type='POS' AND source_number=$excludePos`
  dikeluarkan dari penjumlahan.
- Hasil dikelompokkan per `(sku, unit_code)`, termasuk qty negatif (tidak ada filter).
- **Hanya mutasi dengan `business_unit_code` persis sama dengan unit** yang dihitung; mutasi
  dengan `business_unit_code IS NULL` tidak terhitung.

### Cek ketersediaan (`inventory_require_quantity`)
- Signature: `inventory_require_quantity($unit, $period, $date, $sku, $uom, $quantity)`.
- Saldo awal diambil dari `inventory_stock_balances` untuk `period_id` (`'0'` bila null), `sku`,
  `uom`.
- Mengambil `SUM(quantity)` per `movement_date` dari `inventory_movements` dengan
  `business_unit_code=$unit`, `sku`, `unit_code=$uom`, `movement_date > closed_through`
  dikelompokkan per tanggal, urut naik.
- Algoritma:
  - `balance = opening`; `available = opening`.
  - Untuk tiap tanggal mutasi: `balance += qty_tanggal`;
    - bila tanggal ≤ `$date`: `available = balance` (saldo pada tanggal transaksi);
    - bila tanggal > `$date`: `available = min(available, balance)` (memperhitungkan dampak
      transaksi mundur terhadap saldo masa depan).
  - Bila `available < quantity` yang diminta → `DomainException` berisi SKU, unit, sisa bisa
    keluar (format koma desimal 3 digit, dibulatkan ke bawah ke 0 bila negatif), dan qty diminta.
- Qty dibandingkan dalam satuan milli (3 desimal) via `inventory_quantity_milli()`.
- Catatan: cek ini tidak memeriksa saldo negatif pada tanggal sebelum `$date`? Saldo berjalan
  dihitung dari awal periode; `available` pada tanggal `$date` adalah saldo setelah semua mutasi
  tanggal ≤ `$date`, sehingga cukup untuk transaksi normal. Untuk transaksi mundur, min saldo
  setelah tanggal dicek agar tidak negatif di masa depan.

### Tampilan stok (`inventory_stock_view`)
- Validasi input: `unit` harus ada di `business_units()`, `date` valid (format + `checkdate`) dan
  **≤ hari ini**. Unit/date tidak valid → 422.
- Di dalam transaksi:
  - `latest = inventory_latest_period($unit)`; default periode = `latest`.
  - Bila `posting=true`:
    - `base = inventory_pos_base($unit, $date)`.
    - Bila `base` ada dan `excludePos` diberikan: cari `MIN(movement_date)` mutasi POS dengan
      `source_number = excludePos` pada unit tersebut; bila tanggal mutasi ≤ `base.closed_through`,
      ganti `base` dengan `inventory_pos_base($unit, movement_date)` (fallback `base`).
    - Periode = `base`.
  - `available = period exists AND date >= period.closed_through`.
  - `rows = available ? inventory_balance_rows($unit, period, date, $excludePos) : []`.
  - Hasil: `period` (selalu periode terbaru/`latest`, bukan basis posting), `available`, `rows`.
- Catatan UI: `manage=1` (khusus Accounting) menambahkan daftar semua item (`sku,name,unit`) untuk
  form saldo awal.

### Simpan periode (`inventory_save_period`)
- Validasi luar transaksi:
  - `unit` string; `stock_date` valid; `stock_date <=` batas tanggal:
    - `opening`: maksimal **besok** (`today + 1 day`) — karena `closed_through = stock_date - 1`,
      saldo awal mulai hari ini atau besok; paling lambat besok.
    - `closing`: maksimal **hari ini**.
  - Untuk opening: `quantities` wajib string JSON array/objek yang dapat didecode menjadi array.
- Di dalam transaksi (setelah `inventory_lock_unit`):
  - **Opening**:
    - Bila `inventory_latest_period($unit)` sudah ada (periode apa pun, OPENING/CLOSING) → 409
      "Unit ini sudah memiliki saldo awal stok." (hanya satu opening seumur unit).
    - Cari penjualan POS terbaru pada unit (`COALESCE(j.business_unit_code,'UNIT TOKO') = unit`)
      dengan `sale_date >= stock_date`; bila ada → 409 "Tanggal mulai saldo awal harus setelah
      penjualan lama terakhir pada ...".
    - `closed_through = stock_date - 1 hari`.
    - Loop semua `items ORDER BY sku FOR SHARE`; hanya proses SKU yang ada sebagai key di
      `quantities`; tiap qty wajib string `0–15 digit` maks 3 desimal (nol/positif); kumpulkan.
    - Bila jumlah baris terkumpul ≠ jumlah key `quantities` → 422 (ada SKU tak terdaftar).
      Item nonaktif tetap boleh diisi saldo awal.
  - **Closing**:
    - Harus sudah ada periode dan `stock_date > closed_through` terakhir; selain itu 409.
    - `closed_through = stock_date`; `rows = inventory_balance_rows($unit, latestPeriod, $stock_date)`
      (saldo sistem dihitung, bukan input qty).
  - Insert `inventory_stock_periods` (`kind` OPENING/CLOSING, `recorded_by`), ambil `id`.
  - `inventory_write_period_balances`: untuk tiap baris, konversi milli; bila negatif →
    `DomainException('Stok ... negatif pada tanggal closing.')` (membatalkan transaksi); qty 0
    dilewati; insert `inventory_stock_balances`.
  - Audit `STOCK_OPENING`/`STOCK_CLOSING` dengan reference `"<unit> <closed_through>"`.

### Refresh closing POS (`inventory_refresh_pos_closings`)
- Dipanggil setelah insert mutasi POS (`pos_insert_stock_movements`) dan setelah hapus mutasi
  (`pos_remove_stock_movements`).
- Parameter `($unit, $date)`. `previous = inventory_pos_base($unit, $date)`; bila tidak ada
  (tidak ada periode dengan `closed_through < date`) → tidak melakukan apa pun.
- Mengambil semua periode `kind='CLOSING'` unit dengan `closed_through >= $date` urut naik.
- Untuk tiap closing: hitung ulang `inventory_balance_rows($unit, $previous, closing.closed_through)`;
  hapus semua `inventory_stock_balances` periode tersebut; tulis ulang dengan
  `inventory_write_period_balances` (ditolak bila ada qty negatif); lalu `previous = closing`.
- Tidak memperbarui `inventory_stock_periods` maupun audit; hanya saldo closing.
- Waterfall: bila ada closing yang dihitung ulang, closing berikutnya dihitung dengan saldo
  closing sebelumnya yang baru.

### Mutasi dari modul lain (ringkasan aturan)
- **BAPB via PO** (`goods-receipts.php`): memanggil `inventory_posting_period($unit, $date)` (tanpa
  `requireOpening`) → tanggal harus setelah periode terakhir. Mutasi `BAPB` `source_line` =
  `line_number` PO; hanya baris qty > 0. Tidak memanggil `inventory_require_quantity` (barang
  masuk, qty positif). Jurnal D 110017 / K 210040.
- **BAPB tanpa PO** (`direct-goods-receipts.php`): juga memanggil `inventory_posting_period`,
  mutasi `BAPB` dengan `source_line = urutan baris input + 1` dan `unit_code = unit item`.
- **Retur sebelum invoice** (`purchase-returns.php`): `inventory_lock_unit($unit)`; untuk setiap
  baris retur > 0 memanggil `inventory_posting_period($unit, $date)` (hanya sekali, saat baris
  pertama) dan `inventory_require_quantity($unit, $period, $date, $sku, $unit_code, $qty)`;
  mutasi `BAPB_RETURN` qty negatif.
- **Retur tambahan saat invoice** (`supplier-invoices.php`): memakai `po_validate_return_rows`
  (cek stok yang sama) lalu `po_post_return_movements('PO_RETURN', ...)` qty negatif.
- **POS** (`pos.php`): bila basis periode ada → `inventory_require_quantity` dicek per baris;
  insert mutasi `POS` qty `-quantity`, dpp `-ROUND(quantity*unit_cost,0)`; refresh closing.
  Bila tidak ada periode sama sekali → 409; bila tanggal sebelum periode pertama → tidak dicek
  (riwayat pra-saldo-awal).
- **POS hapus/edit** (`pos-maintenance.php`): hapus mutasi `POS` berdasarkan
  `(source_number, business_unit_code)`; `pos_remove_stock_movements` memastikan semua mutasi
  memakai unit yang sama dengan unit jurnal, menghapusnya, lalu refresh closing dari tanggal
  mutasi paling awal. Edit yang mengubah qty/harga/satuan/tanggal/unit menghapus lalu menulis
  ulang mutasi.
- **POS HPP** (`pos-hpp.php`): `UPDATE inventory_movements.dpp` untuk mutasi POS berdasarkan
  `pos_sale_lines.quantity * unit_cost`.

## 5. Ketergantungan

- **Dipakai oleh modul**:
  - `pos.php`/`pos-maintenance.php`/`pos-bills.php` (stock management, validasi stok, refresh);
  - `goods-receipts.php`, `direct-goods-receipts.php`, `purchase-returns.php`,
    `supplier-invoices.php` (validasi periode & stok retur).
- **Bergantung pada**:
  - `config/bootstrap.php` (`query`, `db_transaction`, `audit`);
  - `config/business-units.php` (`business_units()` untuk daftar unit);
  - `config/purchase-orders.php` (`po_valid_date` untuk validasi tanggal stok);
  - `config/coa.php` (`coa_book_year`? tidak dipanggil langsung di inventory.php, tetapi POS/retur
    memeriksa tahun buku sebelum memanggil stok).
- **Tabel**: `inventory_movements`, `inventory_stock_periods`, `inventory_stock_balances`,
  `business_units`, `items`, `item_units`, `user`, `journal_entries`, `pos_sales`,
  `pos_sale_lines`.
- **UI**: dialog `Saldo & Closing Stok` di `public/pos.js`; endpoint `pos.php?stock=1` dan
  POST `stock_opening`/`stock_closing`.

## Catatan Penting

- **`business_unit_code` di `inventory_movements` nullable**: migrasi 030 menambah kolom tanpa
  `NOT NULL`, dan backfill hanya mengisi mutasi yang bisa dicocokkan dengan `journal_entries`.
  Semua perhitungan saldo (`inventory_balance_rows`, `inventory_require_quantity`) memfilter
  `business_unit_code = ?`, sehingga mutasi lama/baru dengan unit `NULL` tidak akan terhitung
  sebagai stok unit mana pun. Untuk penulisan baru, semua modul mengisi kolom ini.
- **Hanya ada satu saldo awal per unit seumur hidup**: `inventory_save_period` opening menolak
  bila `inventory_latest_period` sudah ada (meskipun yang ada adalah closing). Memperbaiki saldo
  awal setelah tersimpan tidak tersedia lewat UI; harus lewat reset transaksi (yang menghapus
  periode/saldo) atau SQL langsung.
- **Tanggal saldo awal harus setelah semua penjualan lama unit**, dicek dengan `sale_date >=
  stock_date` pada `pos_sales`; penjualan yang jurnalnya tidak punya `business_unit_code` dianggap
  `UNIT TOKO` (fallback `COALESCE`). Bila ada penjualan bertanggal di masa depan (tidak mungkin
  lewat validasi POS) akan memblokir.
- **Saldo awal boleh memakai tanggal besok** (`today + 1 day`) dan `closed_through` = hari ini;
  POS yang bertanggal hari ini menjadi riwayat sebelum saldo awal (tidak dicek stok) dan tidak
  mengurangi saldo awal. Ini fitur yang disengaja untuk go-live, tetapi berpotensi membingungkan.
- **Opening tidak memvalidasi barang aktif**: mengambil semua `items` tanpa filter `active`;
  barang nonaktif masih bisa diberi saldo awal.
- **Opening tidak menyimpan baris qty 0** (`inventory_write_period_balances` melewati qty 0),
  sehingga saldo 0 tidak dapat dibedakan antara "belum ada data" dan "qty nol".
- **Saldo opening tidak dihitung dari mutasi sebelumnya** — opening memakai qty opname input dan
  menolak bila ada penjualan mulai tanggal tersebut; mutasi BAPB/retur sebelum opening secara
  matematis tidak dihitung ke saldo opening (penerimaan bisa terjadi sebelum opening karena
  `inventory_posting_period` tidak mewajibkan opening). Jadi urutan pemakaian perlu dijaga.
- **`inventory_require_quantity` dengan `$period = null`** (mis. retur saat unit belum punya periode
  stok) memakai `period_id='0'` dan `closed_through='1000-01-01'`, sehingga mengecek dari seluruh
  mutasi tanpa saldo awal. Perilaku ini berbeda dari POS yang melewati cek stok bila belum ada
  periode; retur tetap dicek terhadap mutasi yang ada.
- **`inventory_stock_view` mode `posting=true` mengembalikan `period` = periode terbaru, bukan
  periode basis**; `available` dan `rows` memakai basis. Klien yang membaca `period` harus
  memperhatikan hal ini (UI POS memakai `period` untuk menentukan opening/closing di dialog
  saldo; mode tampilan biasa tanpa `posting` memakai periode terbaru).
- **Saldo closing dihitung ulang tanpa verifikasi ulang saldo awal**; bila ada mutasi mundur yang
  membuat saldo negatif di suatu titik, `inventory_write_period_balances` melempar 409 dan
  transaksi penulisan mutasi (mis. simpan POS backdated) di-rollback. Ini menjaga saldo closing
  tidak negatif, tetapi pesan error muncul sebagai "Stok ... negatif pada tanggal closing."
- **`inventory_refresh_pos_closings` tidak mengunci baris periode/closing**, hanya mengandalkan
  lock unit dari pemanggil; pemanggil harus selalu sudah memanggil `inventory_lock_unit`.
- **`inventory_save_period` closing mengambil saldo sistem tanpa input qty**, sehingga bila ada
  selisih fisik tidak bisa dikoreksi lewat closing; koreksi harus melalui transaksi (mis. POS/retur)
  atau saldo awal baru yang tidak diizinkan selama sudah ada periode.
- **Tidak ada endpoint untuk melihat daftar periode/riwayat closing**; hanya `period` terbaru dan
  saldo tanggal tertentu via `stock=1`. Audit `STOCK_OPENING`/`STOCK_CLOSING` mencatat unit dan
  `closed_through`.
- **`inventory_quantity_milli()` mengandalkan format string valid** (`$value[0]`, `explode('.')`);
  input non-string/null di jalur tertentu (mis. `inventory_balance_rows` dari DB selalu string
  desimal) aman, tetapi pemanggil baru harus memvalidasi format lebih dulu.
- **Pembulatan kuantitas desimal 3 digit**: semua perbandingan memakai milli (`*1000`); input lebih
  dari 3 desimal ditolak oleh regex di modul pemanggil, bukan oleh `inventory.php`.
- **`inventory_lock_unit` melempar `InvalidArgumentException` (422)** bila unit tidak ada; di
  dalam transaksi ini akan di-rollback dan endpoint memetakannya ke 422.
- **Tidak ada fitur transfer stok antar unit usaha**; setiap mutasi terikat satu unit.
