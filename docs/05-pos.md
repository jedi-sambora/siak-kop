# 05 — POS (Penjualan Toko)

## 1. Tujuan & Alur Bisnis Singkat

Modul POS mencatat penjualan barang toko kepada customer, menghitung DPP/PPN/HPP, membuat jurnal
otomatis, mengurangi stok unit usaha, dan mengelola tagihan turunannya:

- **Penjualan langsung** (`action=sale`): memilih customer, jenis penjualan (`UMUM`, `NON_OMI`,
  `OMI`), metode bayar (`TUNAI`, `BANK`, `QRIS`, `KREDIT`), unit usaha, tanggal, keterangan, dan
  baris barang. Stok berkurang, jurnal `POS` dibuat otomatis.
- **Tagihan awal**:
  - `TUNAI`/`BANK` → status `PAID` (tidak ada piutang/antrean QRIS);
  - `KREDIT` → membuat `pos_receivables` (`OPEN`) dan memvalidasi limit/izin kredit customer;
  - `QRIS` → membuat `pos_qris_queue` (`PENDING`).
- **Penerimaan piutang & settlement QRIS** (`receive_ar`/`settle_qris`): mencatat pelunasan
  piutang kredit atau pencairan QRIS (bruto, fee, neto), membuat jurnal `POS_AR`/`POS_QRIS`,
  lalu mengubah tagihan menjadi lunas/`SETTLED`. Hanya satu dokumen pembayaran per penjualan.
- **Pemeliharaan penjualan (Accounting)**:
  - edit penjualan (`edit_sale`) dengan revision hash, termasuk ubah customer/metode/tanggal/baris,
    reset COA, atau membatalkan pembayaran terkait (`remove_payment=1`);
  - hapus penjualan (`delete_sale`) beserta jurnal, stok, tagihan, dan pembayarannya;
  - edit COA jurnal penjualan (`edit_coa`) dengan keseimbangan debit-kredit;
  - pembulatan PPN ke rupiah (`round_ppn`) dan sinkronisasi HPP/PPN massal (`sync_sale_amounts`);
  - saldo awal & closing stok per unit (`stock_opening`/`stock_closing`).
- **HPP master**: perubahan HPP barang di Master Barang (user Accounting) memicu pembaruan HPP
  penjualan tahun aktif untuk SKU tersebut (`pos_apply_master_hpp`).

## 2. Struktur File & Endpoint

### File

| File | Isi |
|------|-----|
| `config/pos.php` | Konstanta jenis/metode/status, validasi, simpan penjualan, jurnal default, mutasi stok |
| `config/pos-maintenance.php` | Revision hash, edit/hapus penjualan, edit COA, hapus pembayaran |
| `config/pos-bills.php` | Penerimaan piutang & settlement QRIS (`pos_close_bill`, `pos_bill_payment`) |
| `config/pos-hpp.php` | Update HPP master ke penjualan, update jurnal HPP |
| `config/pos-ppn.php` | Pembulatan PPN ke rupiah dan sinkronisasi jurnal/tagihan |
| `config/pos-amounts.php` | Analisis & sinkronisasi HPP/PPN massal |
| `config/pos-export.php` | Ekspor XLSX riwayat POS (3 sheet) |
| `public/pos.php` | Endpoint utama POS (GET/POST) |
| `public/pos-coa-grid.php`, `public/pos-coa-grid.js` | Halaman iframe editor COA jurnal penjualan (Kendo grid) |
| `public/pos.js` | UI POS |

### Endpoint `public/pos.php`

Auth: sesi + modul `pos`; POST wajib CSRF. Method selain GET/POST → 405.
`$canSettle` = akses modul `settlement`; `$isAccounting` = `role_code === 'ACCOUNTING'`.

#### GET

| Parameter | Auth tambahan | Hasil |
|-----------|---------------|-------|
| `?id=<id>` | modul `pos` | Detail penjualan + `lines`, `journal` (termasuk `is_manual_addition`), `bill_payment`, `revision` hash; `journal_id` di-unset |
| `?sales_only=1` | modul `pos` | Riwayat penjualan saja (paginasi + filter tanggal) |
| `?date=`, `date_from`, `date_to`, `page`, `page_size` (10/20/50/100) | modul `pos` | Riwayat penjualan + data UI (`today`, `rate`, `customers`, `units`, `bill_statuses`, `can_settle`, `can_manage_stock`, `can_edit_sales`, `coa_accounts`, `bill_accounts`, `items`, `qris_intermediary_accounts`) |
| `?export=xlsx&date_from&date_to` | modul `pos` | File XLSX `Riwayat-POS-<start>-sampai-<end>.xlsx` berisi sheet `Riwayat Penjualan POS`, `Rincian Barang`, `Jurnal Akuntansi` |
| `?items_only=1` | modul `pos` | `items` aktif dengan `sale_price` (termasuk `revision`, `unit_cost`) |
| `?stock=1&unit=&date=&posting=&exclude_sale=` | modul `pos` | Saldo stok unit per tanggal (`inventory_stock_view`); bila `manage=1` dan Accounting ditambah `items` |
| `?round_ppn=1` | Accounting | Ringkasan dampak pembulatan PPN (`sales`, `payments`) |
| `?sync_sale_amounts=1` | Accounting | Ringkasan dampak sinkronisasi HPP/PPN (`sales`, `hpp`, `ppn`, `payments`) |

#### POST (`action` default `sale`)

| Action | Field utama | Auth tambahan | Hasil |
|--------|-------------|---------------|-------|
| `sale` | `request_key`, `unit`, `customer_code`, `sale_type`, `payment_method`, `bill_status`, `sale_date`, `transaction_description`, `lines` | modul `pos` | 201 `{message, document_number}` |
| `receive_ar` | `id`, `payment_date`, `account_code`, `payment_reference` | modul `pos` | 201; jurnal `POS_AR`, pelunasan piutang |
| `settle_qris` | `id`, `payment_date`, `account_code`, `intermediary_account` (default 110011), `fee`, `payment_reference` | modul `pos` + modul `settlement` | 201; jurnal `POS_QRIS`, QRIS `SETTLED` |
| `stock_opening` / `stock_closing` | lihat 06 (`inventory_save_period`) | Accounting | 201 |
| `edit_sale` | `id`, `revision`, field penjualan + `lines`, opsional `remove_payment=1`, `reset_coa=1` | Accounting | 200 |
| `delete_sale` | `id`, `revision` | Accounting | 200 |
| `edit_coa` | `id`, `revision`, `journal` (JSON array baris jurnal) | Accounting | 200 |
| `round_ppn` | `sales`, `payments`, `confirm=1` | Accounting | 200 |
| `sync_sale_amounts` | `sales`, `hpp`, `ppn`, `payments`, `confirm=1` | Accounting | 200 |

## 3. Tabel Database & Relasi

### Header / Master transaksi

#### `pos_sales`
- **PK**: `id BIGINT UNSIGNED AUTO_INCREMENT`.
- **Kolom**: `document_number VARCHAR(32) UNIQUE`, `request_key CHAR(32) UNIQUE`,
  `sale_date DATE`, `customer_code VARCHAR(32)`, `customer_name VARCHAR(160)`,
  `customer_category VARCHAR(12) NULL` (017), `customer_pkp_status VARCHAR(7) NULL` (017),
  `sale_type VARCHAR(12)`, `payment_method VARCHAR(8)`, `transaction_description VARCHAR(240)
  NOT NULL DEFAULT ''` (016), `dpp DECIMAL(20,2)`, `ppn DECIMAL(20,2)`, `hpp DECIMAL(20,2)`,
  `journal_id BIGINT UNSIGNED NULL UNIQUE`, `recorded_by INT UNSIGNED`, indeks `(sale_date, id)`.
- **FK**: `customer_code` → `customers(code)`, `journal_id` → `journal_entries(id)`,
  `recorded_by` → `user(id_user)`.
- **Operasi**: `SELECT` list/detail/lock; `INSERT`; `UPDATE` (tanggal, customer, jenis, metode,
  keterangan, `dpp`, `ppn`, `hpp`, snapshot customer, `journal_id` saat simpan); `DELETE` saat
  hapus penjualan.

#### `pos_sale_lines`
- **PK**: `(sale_id, line_number)`; **UNIQUE** sejak 032: `(sale_id, sku, unit_price)` (mengganti
  unique `(sale_id, sku)`).
- **Kolom**: `sku VARCHAR(40)`, `item_name VARCHAR(160)` (snapshot), `unit_code VARCHAR(32)`
  (snapshot), `quantity DECIMAL(9,3)`, `unit_price DECIMAL(11,2)`,
  `line_total DECIMAL(20,2) GENERATED ALWAYS AS (ROUND(quantity * unit_price, 2)) STORED`,
  `unit_cost DECIMAL(11,2) NULL` (032), `cost_total DECIMAL(20,2) GENERATED ALWAYS AS
  (ROUND(quantity * unit_cost, 2)) STORED` (032).
- **FK**: `sale_id` → `pos_sales(id)`, `sku` → `items(sku)`, `unit_code` → `item_units(code)`.
  **CHECK**: `quantity > 0 AND unit_price > 0`, `unit_cost >= 0`.
- **Operasi**: `SELECT`; `INSERT`; `UPDATE unit_cost`; `DELETE` seluruh baris saat edit/hapus.

#### `pos_receivables`
- **PK**: `sale_id` (satu piutang per penjualan).
- **Kolom**: `customer_code VARCHAR(32)`, `due_date DATE`, `open_amount DECIMAL(20,2)`
  (indeks `customer_code`).
- **FK**: `sale_id` → `pos_sales(id)`, `customer_code` → `customers(code)`.
  **CHECK** `open_amount >= 0`.
- **Operasi**: `SELECT` (termasuk `FOR UPDATE` untuk limit); `INSERT`; `UPDATE open_amount`
  (`= 0` saat pelunasan/penyesuaian); `DELETE` saat edit/hapus.

#### `pos_qris_queue`
- **PK**: `sale_id` (satu antrean QRIS per penjualan).
- **Kolom**: `amount DECIMAL(20,2)`, `status VARCHAR(12) DEFAULT 'PENDING'`.
- **FK**: `sale_id` → `pos_sales(id)`. **CHECK** `amount > 0`.
- **Operasi**: `SELECT`; `INSERT`; `UPDATE status='SETTLED'` / `amount`; `DELETE`.

#### `pos_bill_payments`
- **PK**: `sale_id` (satu pembayaran tagihan per penjualan).
- **Kolom**: `document_number VARCHAR(32) UNIQUE`,
  `action_type ENUM('RECEIVE_AR','SETTLE_QRIS')`, `payment_date DATE`, `account_code VARCHAR(6)`,
  `gross DECIMAL(20,2)`, `fee DECIMAL(20,2)`, `net DECIMAL(20,2)`, `payment_reference VARCHAR(80)`,
  `journal_id BIGINT UNSIGNED NOT NULL UNIQUE`, `recorded_by INT UNSIGNED`.
- **FK**: `sale_id` → `pos_sales(id)`, `account_code` → `coa_accounts(code)`,
  `journal_id` → `journal_entries(id)`, `recorded_by` → `user(id_user)`.
- **CHECK**: `gross = net + fee AND net > 0 AND fee >= 0`.
- **Operasi**: `SELECT`; `INSERT`; `UPDATE gross/net` (pembulatan PPN); `DELETE` saat batal
  pembayaran/hapus penjualan.

### Tabel terkait yang ditulis/dibaca

- **`items`**: dibaca untuk harga jual/HPP/satuan/revisi; HPP master diubah lewat modul Master
  Barang (`pos_apply_master_hpp` hanya memperbarui `pos_sale_lines`/jurnal/mutasi, bukan `items`).
- **`customers`**: validasi customer, kredit, snapshot `name/category/pkp_status`, NPWP untuk
  penentuan akun PPN.
- **`journal_entries`** + **`journal_lines`**: INSERT/UPDATE/DELETE jurnal `POS`, `POS_AR`,
  `POS_QRIS`; `is_manual_addition` (033) menandai baris tambahan hasil edit COA manual.
- **`inventory_movements`**: INSERT/DELETE mutasi `source_type='POS'` (quantity negatif, dpp
  negatif = HPP); lihat 06.
- **`inventory_stock_periods`/`inventory_stock_balances`**: dibaca/ditulis via `inventory.php`
  untuk cek stok dan closing.
- **`document_sequences`**: seri `POS`, `AR`, `QRIS`.
- **`audit_log`**: `POS_SALE`, `POS_UPDATE`, `POS_DELETE`, `POS_PAYMENT_DELETE`, `POS_COA_EDIT`,
  `POS_COA_RESET`, `POS_HPP_UPDATE`, `POS_PPN_ROUND`, `POS_AR`, `POS_QRIS`, `STOCK_OPENING`,
  `STOCK_CLOSING`.

## 4. Aturan Validasi & Logika Khusus

### Konstanta & pemetaan akun
- Jenis penjualan (`pos_sale_types`, akun pendapatan):
  `UMUM` → `410056`, `NON_OMI` → `410057`, `OMI` → `410058`.
- Metode bayar (`pos_payment_methods`, akun debit default):
  `TUNAI` → `110009`, `BANK` → `110001`, `QRIS` → `110011`, `KREDIT` → `110013`.
- Status tagihan awal (`pos_initial_bill_statuses`):
  `TUNAI`/`BANK` → `PAID`, `QRIS` → `PENDING`, `KREDIT` → `OPEN`.
- Akun PPN (`pos_ppn_account`): customer `pkp_status === 'PKP'` **atau** `npwp` berisi angka
  (pola `[0-9]+(?:[.-][0-9]+)*` dan mengandung 1–9) → `210037` (PPN Keluaran); selain itu `210038`.
- Akun HPP: `410070` (Beban Pokok Penjualan) / `110017` (Persediaan). Wajib ada di COA saat
  membuat baris jurnal.

### Simpan penjualan (`pos_save`)
- Validasi `pos_validate`:
  - `unit` default `UNIT TOKO`; harus ada di `business_units()`.
  - `request_key` wajib 32 hex lowercase untuk create (opsional saat edit).
  - `customer_code` uppercase regex `[A-Z0-9][A-Z0-9-]{0,31}`.
  - `sale_type` dan `payment_method` harus key yang dikenal.
  - `bill_status` harus sama persis dengan status awal metode bayar.
  - `sale_date` valid dan ≤ hari ini; pada simpan dicek juga tahun buku aktif.
  - `transaction_description` wajib diisi 1–240 karakter non-kontrol (setelah trim).
  - `lines` JSON array 1–100 baris (`array_is_list`). Tiap baris `sku` valid, `quantity` string
    angka > 0 maks 3 desimal, `revision` string digit (wajib untuk baris baru), `line_number`
    opsional saat edit. Baris duplicate dicegah berdasarkan `line_number` (edit) atau `sku` (baru).
    Saat edit, `unit_price` dan `unit_cost` opsional string angka (maks 2 desimal; harga jual > 0
    bila diisi; kosong = null untuk `unit_cost`).
- Transaksi `pos_save`:
  1. `inventory_lock_unit($unit)`; lock baris `user`; cek idempotensi `request_key` (`LOCK IN
     SHARE MODE`). Bila sudah ada: hanya boleh user yang sama (`recorded_by`), mengembalikan nomor
     lama tanpa membuat apa pun; user lain → 409.
  2. `inventory_pos_posting_period($unit, $date)` (lihat 06): menolak jika unit belum punya
     periode stok sama sekali; mengembalikan basis periode terakhir yang `closed_through < date`
     atau `null` bila penjualan bertanggal sebelum periode pertama (dianggap riwayat sebelum
     saldo awal).
  3. Tahun tanggal harus `coa_book_year()` (409).
  4. Lock customer `FOR UPDATE`; customer harus ada. Untuk `KREDIT`: customer bukan `UMUM` dan
     `credit_allowed = 1`.
  5. Nomor `POS-YYYYMM-NNNN`; insert `pos_sales` dengan snapshot `customer_name`,
     `customer_category`, `customer_pkp_status`.
  6. Tiap baris: `pos_current_item()` mengambil item aktif `FOR SHARE`, memastikan `revision`
     cocok dan `sale_price` tidak null; harga jual & HPP diambil dari master (HPP dibulatkan ke
     rupiah penuh). Bila ada periode basis, `inventory_require_quantity()` dicek; insert
     `pos_sale_lines` (snapshot nama, satuan, harga, HPP).
  7. `pos_sale_totals`: `dpp = SUM(line_total)`, `hpp = SUM(ROUND(quantity*unit_cost,0))`,
     `ppn = ROUND(dpp * ppn_percent / 100, 0)` (dibulatkan ke rupiah penuh!).
  8. Bila `KREDIT`: cek total open piutang customer + gross ≤ `credit_limit` (`FOR UPDATE` pada
     piutang customer), lalu insert `pos_receivables` dengan `due_date = sale_date + payment_days`.
     Bila `QRIS`: insert `pos_qris_queue` dengan `amount = gross`.
  9. Jurnal default `pos_default_journal`:
     - `D` akun metode bayar sebesar gross (`dpp + ppn`);
     - `K` akun jenis penjualan sebesar `dpp`;
     - bila `ppn > 0`: `K` akun PPN (`210037`/`210038`) sebesar `ppn`;
     - bila `hpp > 0`: `D 410070` sebesar `hpp`, `K 110017` sebesar `hpp`.
     Setiap akun dicek ada (`FOR SHARE`) sebelum insert baris.
     Insert `journal_entries` `source_type='POS'`, `source_number=nomor POS`, unit = unit input.
  10. Update `pos_sales` dengan `journal_id`, `dpp`, `ppn`, `hpp`.
  11. `pos_insert_stock_movements`: insert `inventory_movements` `source_type='POS'` dari baris
      penjualan (`quantity=-qty`, `dpp=-ROUND(qty*unit_cost,0)`, `source_line=line_number`,
      `business_unit_code=unit`), lalu `inventory_refresh_pos_closings($unit, $date)` menghitung
      ulang semua closing ≥ tanggal tersebut.
  12. Audit `POS_SALE`.
- **Tidak ada pengecekan stok** bila penjualan bertanggal sebelum periode stok pertama (`period`
  null). Penjualan setelah saldo awal dicek terhadap saldo berjalan (termasuk backdated).

### Riwayat penjualan (`pos_history`)
- Validasi rentang tanggal; default tanggal = hari ini.
- Filter `sale_date BETWEEN start AND end`, urut `sale_date DESC, id DESC`; paginasi 10/20/50/100.
- Kolom hitung: `bill_status` diturunkan:
  - `QRIS` → `pos_qris_queue.status` (default `PENDING` bila belum ada baris);
  - `KREDIT` → `PAID` bila `open_amount = 0`, else `OPEN`;
  - lainnya → `PAID`.
- `ppn` ditampilkan `ROUND(ppn,0)`, `hpp` `ROUND(hpp,0)`, `gross = dpp + ppn`.
- `unit_name` diambil dari `journal_entries.business_unit_code` (fallback tidak ada unit → NULL).

### Penerimaan piutang & settlement QRIS (`pos_close_bill`)
- Validasi luar transaksi:
  - `action` harus `receive_ar`/`settle_qris`; `id` valid.
  - `settle_qris` butuh akses modul `settlement`; `receive_ar` tidak.
  - `payment_date` valid, ≤ hari ini, tahun buku aktif.
  - `payment_reference` 0–80 karakter.
- Unit penjualan diambil via `pos_sale_unit_hint` (dari journal entry, fallback `UNIT TOKO`).
- Di dalam transaksi:
  - `inventory_lock_unit($unit)`; lock penjualan `FOR UPDATE OF s`.
  - Metode bayar penjualan harus cocok: `receive_ar` hanya untuk `KREDIT`, `settle_qris` hanya
    untuk `QRIS`.
  - `payment_date ≥ sale_date`.
  - Untuk QRIS: baris `pos_qris_queue` harus ada dan berstatus `PENDING` (`FOR UPDATE`).
    Untuk AR: lock customer; `pos_receivables.open_amount > 0` (`FOR UPDATE`).
  - Akun pembayaran:
    - AR: `po_payment_accounts($account)` (akun ASET kode 110001–110007/110009); tidak boleh
      kosong/tidak valid.
    - QRIS: akun bank tujuan tidak boleh `110009` (kas) dan harus termasuk `po_payment_accounts`;
      `fee` divalidasi `fund_qris_totals` (fee ≤ gross, net > 0); `intermediary_account` default
      `110011` dan dibatasi `fund_qris_entries` (hanya 110011).
  - Nomor: `receive_ar` → seri `AR`; `settle_qris` → seri `QRIS`.
  - Jurnal via `post_fund_journal`:
    - AR (`source_type='POS_AR'`): `D account_code` sebesar gross, `K 110013` (Piutang Usaha)
      sebesar gross.
    - QRIS (`source_type='POS_QRIS'`): `D account_code` sebesar net, `D 510102` (beban fee) bila
      fee > 0, `K 110011` sebesar gross.
  - Insert `pos_bill_payments` (`action_type` `RECEIVE_AR`/`SETTLE_QRIS`, gross/fee/net).
  - AR: `pos_receivables.open_amount = 0`; QRIS: `pos_qris_queue.status = 'SETTLED'`.
  - Audit `POS_AR`/`POS_QRIS`.
- **Hanya satu pembayaran per penjualan** (`pos_bill_payments.sale_id` PK). Tidak ada pelunasan
  sebagian.

### Pemeliharaan penjualan (Accounting)
- **Revision hash**: `pos_sale_record($id)` memuat header + baris + jurnal (termasuk flag manual) +
  bill payment + calculated `revision = sha256(serialize($sale))`; klien wajib mengirim `revision`
  untuk edit/hapus/edit COA. Bila berubah → 409.
- **Batas tahun buku**: edit/hapus/edit COA hanya bila `sale_date` tahun = `coa_book_year()`.
- **Edit penjualan (`pos_update_sale`)**:
  - Validasi `pos_validate($input, true)`: `lines` boleh kosong secara validasi, tetapi
    `pos_edit_lines` menolak bila penjualan asli punya baris dan input kosong (minimal satu barang).
  - Baris edit:
    - Bila baris dikirim dengan `line_number`, SKU harus sama dengan baris asli; baris existing
      mempertahankan snapshot `item_name`/`unit_code`/`unit_cost` kecuali `unit_cost` dikirim;
      baris baru memakai `pos_current_item()` (SKU aktif, revisi cocok).
    - Duplikat kombinasi `sku:unit_price` dalam satu penjualan ditolak (sejak unique 032).
    - `unit_cost` yang dikirim kosong menjadi `null`; yang berisi dibulatkan ke rupiah penuh.
  - Lock dua unit (lama + baru, diurutkan) untuk mencegah deadlock.
  - `pos_require_current_sale` lock penjualan + cek revision + tahun aktif; unit asli harus sama
    dengan `pos_sale_unit_hint`.
  - Bila baris berubah (nilai SKU/satuan/qty/HPP/harga beda): hapus semua baris lalu insert ulang;
    hitung ulang total DPP/PPN/HPP.
  - Bila tanggal atau unit berubah, atau nilai stok baris berubah: hapus mutasi stok lama
    (`pos_remove_stock_movements` menghitung ulang closing), hitung periode POS baru, cek stok
    untuk total per SKU/satuan (jika ada periode), insert mutasi baru (jika ada garis).
  - Pajak:
    - Bila DPP tidak berubah, PPN dihitung ulang sebagai `ROUND(current.ppn, 0)` (pembulatan
      rupiah); bila `taxRoundingOnly` (DPP tetap, HPP/customer/metode/jenis sama) jurnal & tagihan
      disesuaikan lewat `pos_round_ppn_journal`/`pos_round_ppn_bill`.
    - Bila ada pembayaran terkait dan tidak `remove_payment=1`: hanya boleh edit yang tidak
      mengubah customer, metode, gross, dan tanggal setelah pembayaran; perubahan unit diizinkan
      dan memindahkan `business_unit_code` jurnal pembayaran (bila tahun pembayaran masih tahun
      aktif). Selain itu harus `remove_payment=1` (menghapus pembayaran + jurnalnya, audit
      `POS_PAYMENT_DELETE`).
    - Bila tidak ada pembayaran tersisa/relevan: `pos_update_open_bill` menghapus & membuat ulang
      piutang/QRIS queue sesuai metode baru, mengecek izin/limit kredit dan menghitung ulang
      `due_date`.
  - Jurnal:
    - Jurnal default lama & baru dibandingkan. Bila berubah dan jurnal sudah pernah diedit manual
      (tidak sama dengan default), harus `reset_coa=1`; bila tidak → 409.
    - Bila `taxRoundingOnly` dan bukan `reset_coa=1`, hanya baris 1 & 3 yang disesuaikan.
    - Selain itu jurnal bisa dihapus-lalu-insert ulang dengan entri default baru; `reset_coa=1`
      mencatat audit `POS_COA_RESET`.
    - Update tanggal & unit di `journal_entries`.
  - Update `pos_sales` (tanggal, customer, jenis, metode, keterangan, dpp/ppn/hpp; snapshot
    customer hanya bila customer berubah); audit `POS_UPDATE`.
- **Hapus penjualan (`pos_delete_sale`)**:
  - Lock unit; cek revision & tahun aktif; unit harus cocok dengan hint.
  - Hapus mutasi stok + refresh closing, hapus pembayaran + jurnal pembayaran (boleh hanya jika
    tahun pembayaran = tahun buku aktif), hapus piutang/QRIS queue/baris/penjualan, hapus jurnal
    penjualan & baris; audit `POS_DELETE`.
- **Edit COA (`pos_update_coa`)**:
  - Input `journal` JSON array minimal 2 baris; tiap baris `line_number` (0 untuk baris baru,
    > 0 untuk existing), `account` 6 digit, `debit`/`credit` format uang dan tepat salah satu > 0.
  - Maksimal 100 perubahan per simpan; tidak boleh mengubah `line_number` yang tidak ada menjadi
    positif; baris baru (`line_number` 0) diberi nomor urut terbesar+1 dan `is_manual_addition=1`.
  - Setiap akun baru dicek ada di COA.
  - Setelah perubahan, total debit harus sama dengan total kredit (`SUM(debit) = SUM(credit)`);
    jika tidak → 422.
  - Audit `POS_COA_EDIT` per perubahan (format `nomor #baris aksi akun/nominal`).
  - **Tidak memperbarui** `pos_sales.dpp/ppn/hpp`, piutang, QRIS, atau `gross` — hanya jurnal.
- **Pembulatan PPN (`pos_round_posted_ppn`)**:
  - Target: semua `pos_sales` dengan `ppn <> ROUND(ppn, 0)`.
  - Input wajib `sales` (≥1), `payments` (≥0), `confirm=1`; dihitung ulang dampaknya di dalam
    transaksi; ketidakcocokan jumlah → 409.
  - Untuk tiap penjualan: jurnal baris 1 (debit) dan 3 (kredit PPN) diubah ke gross/PPN bulat
    (baris 3 dihapus bila PPN baru 0; baris 1 diupdate); piutang jika belum dibayar / QRIS queue
    diupdate; bila sudah ada pembayaran, jurnal pembayaran & `pos_bill_payments.gross/net` ikut
    disesuaikan; `pos_sales.ppn` diupdate; audit `POS_PPN_ROUND`.
  - Gagal bila bentuk jurnal tidak sesuai (nominal lama tidak cocok, tidak seimbang, saldo tagihan
    tidak sesuai) → 409.
- **Sinkronisasi HPP/PPN (`pos_sync_sales_amounts`)**:
  - `pos_sales_amount_changes` mendeteksi penjualan yang:
    - PPN belum bulat → diberi PPN bulat;
    - HPP efektif berbeda: `pos_effective_hpp_sql()` memakai `items.unit_cost` **hanya bila
      `items.unit = pos_sale_lines.unit_code`**, fallback `pos_sale_lines.unit_cost`; atau ada
      baris yang `unit_cost`-nya berbeda dari HPP efektif.
  - Input wajib `sales`, `hpp`, `ppn`, `payments`, `confirm=1`; dampak dihitung ulang dan harus
    sama persis (perbandingan array impact) → 409 bila berubah.
  - Di dalam transaksi lock semua `business_units` (`ORDER BY code FOR UPDATE`) dan `items`
    (`FOR SHARE`), lalu untuk tiap penjualan: bila PPN berubah → `pos_apply_sale_ppn`; bila HPP
    berubah → update `pos_sale_lines.unit_cost` ke HPP efektif, `pos_save_sale_hpp`.
  - Audit `POS_HPP_UPDATE` (dari `pos_save_sale_hpp`) dan `POS_PPN_ROUND`.
- **Update HPP master (`pos_apply_master_hpp`)**:
  - Dipicu `items.php` saat `update_sales_hpp=1` (Accounting) dan `unit_cost` dikirim.
  - Untuk semua penjualan tahun aktif yang punya baris SKU dengan `unit_cost` berbeda:
    `UPDATE pos_sale_lines SET unit_cost = ? WHERE sale_id = ? AND sku = ?` (tanpa cek kesamaan
    satuan), hitung ulang HPP penjualan, `pos_save_sale_hpp` (update jurnal HPP 410070/110017 dan
    mutasi stok `dpp`), audit `POS_HPP_UPDATE`.
  - `pos_update_hpp_journal` mensyaratkan jurnal HPP default lama tunggal (satu baris debit
    410070 dan satu kredit 110017 dengan nominal = HPP lama). Bila sudah diedit manual → 409.
    Bila HPP lama 0 dan baru > 0, dua baris ditambahkan di akhir; bila HPP baru 0, baris HPP
    dihapus.
  - `pos_save_sale_hpp` selalu menyinkronkan `inventory_movements.dpp` untuk mutasi POS penjualan.

### Saldo & closing stok via POS
- Endpoint `stock=1` memakai `inventory_stock_view`; `posting=1` memakai basis periode
  `closed_through < date`, dan bila `exclude_sale` diberikan untuk edit, mundur ke periode sebelum
  mutasi POS yang dikecualikan bila perlu.
- `stock_opening`/`stock_closing` memanggil `inventory_save_period` (lihat 06) dan hanya untuk
  Accounting. `status` dan validasi periode ditegakkan di `inventory.php`.

### Ekspor XLSX
- `pos_export_workbook($start, $end)` membuat workbook 3 sheet dengan `xlsx_export_sheets`
  (butuh ekstensi `ZipArchive`); file temp dikirim lalu di-`unlink` di blok `finally`.
- Rentang tanggal divalidasi `pos_validate_history_range`.

## 5. Ketergantungan

- **`config/inventory.php`**: lock unit, periode/saldo/closing, cek stok, tampilan stok.
- **`config/coa.php`**: `coa_book_year()` dan akun COA (lewat `pos.php`/`pos-hpp.php`).
- **`config/goods-receipts.php` & `purchase-orders.php`**: `public/pos.php` memuatnya untuk
  `po_ppn_rate`, `po_journal_lines`, `po_valid_date`, dan `business_units`.
- **`config/supplier-payments.php`**: `po_payment_accounts()` untuk validasi akun pembayaran POS.
- **`config/fund-posting.php`**: `post_fund_journal`, `fund_qris_totals`, `fund_qris_entries`,
  `QRIS_INTERMEDIARY_ACCOUNT` untuk QRIS settlement.
- **`config/journal.php`**: `journal_text`, `journal_amount`, `po_journal_lines` (via
  `goods-receipts`) untuk edit COA dan detail jurnal.
- **Modul `settlement`**: `settle_qris` memerlukan akses modul settlement; daftar antrean
  settlement dibaca di `08-settlement-rak.md`.
- **Master barang** (`config/items.php`): memanggil `pos_apply_master_hpp` dari `pos-hpp.php`;
  ketergantungan melingkar tidak langsung (`items.php` → `pos-hpp.php` → `coa.php`/`journal.php`).
- **Laporan/aging**: `pos_sales`, `pos_sale_lines`, `pos_receivables`, `pos_qris_queue`,
  `pos_bill_payments`, jurnal `POS`/`POS_AR`/`POS_QRIS` dibaca laporan/aging/ekspor.
- **UI**: `public/pos.js`; editor COA memakai iframe `pos-coa-grid.php` dengan `postMessage`.

## Catatan Penting

- **Validasi baris kosong saat edit tidak konsisten**: `pos_validate_lines($editing=true)` mengizinkan
  `lines` kosong, tetapi `pos_update_sale` → `pos_edit_lines` menolak bila penjualan asli punya
  baris ("Penjualan harus memiliki minimal satu barang."), sehingga pesan error baru muncul di
  tahap berbeda (422 vs 422 dari `InvalidArgumentException`; sebenarnya sama-sama 422, tetapi
  lolos validasi awal).
- **`pos_update_coa` hanya menyeimbangkan jurnal**; tidak memperbarui `pos_sales.dpp/ppn/hpp`,
  `pos_receivables`, `pos_qris_queue`, atau `pos_bill_payments`. Setelah edit COA, laporan yang
  membaca jurnal dan tabel penjualan dapat berbeda nominal. Selain itu `is_manual_addition`
  menandai baris tambahan, tetapi baris existing yang diubah tidak diberi flag khusus.
- **`pos_update_coa` memakai `line_number` 0 untuk baris baru**, lalu memberi nomor `last+1`. Bila
  baris existing dihapus dan nomor terbesar dihapus, `last` dihitung dari `$previous` sebelum
  perubahan sehingga nomor bisa dipakai ulang? (insert baru memakai `$last+1` dari nilai maksimum
  sebelumnya, sehingga tidak bertabrakan dengan sisa baris; tetapi penomoran baris bisa berlubang).
- **`pos_apply_master_hpp` tidak mengecek kesamaan satuan**: memperbarui semua baris SKU di
  penjualan tahun aktif tanpa membandingkan `items.unit` dengan `pos_sale_lines.unit_code`.
  Sebaliknya `pos_effective_hpp_sql` pada sinkronisasi massal **mengecek kesamaan satuan**; jadi
  perilaku update master (langsung) dan sinkronisasi massal berbeda.
- **`pos_apply_master_hpp` hanya memperbarui penjualan tahun aktif (`sale_date` antara 1 Jan–31
  Des tahun buku)** tanpa mengecek apakah jurnal masih default; `pos_update_hpp_journal` akan
  melempar 409 bila baris HPP jurnal sudah diubah manual, menyebabkan seluruh transaksi edit item
  gagal dan di-rollback.
- **`pos_update_sale` mengizinkan perubahan `unit`** (dari unit jurnal penjualan) dan memindahkan
  mutasi stok ke unit baru, tetapi memindahkan unit jurnal penjualan dan (bila ada pembayaran)
  jurnal pembayaran; nomor dokumen tetap. Tidak ada validasi bahwa unit baru punya saldo awal
  (kecuali `inventory_pos_posting_period` menolak bila unit belum punya periode sama sekali).
- **`pos_update_sale` membandingkan baris lama dengan nilai `unit_cost`/`unit_price`**; karena
  `pos_sale_lines.unit_cost` bisa `NULL` (mis. data lama) dan perhitungan HPP memakai
  `ROUND(quantity*unit_cost,0)`, nilai `NULL` diperlakukan sebagai 0 di SQL, tetapi perbandingan
  PHP `lineValues` membedakan `null` dan string. Perlu diperhatikan saat migrasi data lama.
- **Pembayaran terkait dan perubahan tanggal**: `pos_update_sale` melarang tanggal penjualan > tanggal
  pembayaran (bila pembayaran tidak dibatalkan). Bila `remove_payment=1`, pembayaran dihapus dan
  nomor dokumen `AR`/`QRIS` tetap tercatat di `audit_log` (`POS_PAYMENT_DELETE`) tetapi nomornya
  tidak dapat dipakai ulang karena sequence tidak mundur.
- **`pos_remove_bill_payment` menghapus jurnal pembayaran dengan `DELETE` biasa**; tidak ada
  pengecekan apakah jurnal pembayaran sudah diedit manual (tidak ada fitur edit COA untuk
  pembayaran), dan tidak ada pengecekan `inventory` karena pembayaran tidak bergerak stok.
- **`pos_close_bill` menentukan unit penjualan lewat `pos_sale_unit_hint` sebelum transaksi**;
  di dalam transaksi dicek ulang terhadap `business_unit_code` jurnal. Bila berubah, 409.
- **`settle_qris` memakai `fee` dari input** (dibulatkan/diformat oleh `fund_qris_totals`) dan
  `intermediary_account` default `110011`; `fund_qris_entries` hanya mengizinkan perantara
  `110011`, sehingga input perantara lain ditolak. `receive_ar` tidak memakai `fee`.
- **Pembulatan PPN mengasumsikan PPN ada di baris ke-3 jurnal**; `pos_round_ppn_journal` dan
  `pos_apply_sale_ppn` gagal (409) bila baris 3 tidak ada / nominal tidak cocok, termasuk jurnal
  yang sudah diedit manual atau PPN 0. `pos_round_posted_ppn` memilih penjualan berdasarkan
  `s.ppn <> ROUND(s.ppn,0)`; penjualan yang PPN-nya sudah bulat tidak disentuh.
- **`pos_round_ppn_bill` mengasumsikan jurnal pembayaran memiliki baris kredit gross di baris 2
  (AR) atau 3 (QRIS dengan fee > 0)**; bila jurnal pembayaran pernah diubah strukturnya, proses
  gagal.
- **`pos_sync_sales_amounts` mengunci semua `business_units`** (`ORDER BY code FOR UPDATE`) dan
  semua `items` (`FOR SHARE`) — operasi massal yang bisa memblokir transaksi lain. Dampak
  dihitung dua kali (di luar dan di dalam transaksi) dengan perbandingan `===` pada array;
  perubahan kecil pada urutan/tipe data dapat memicu 409.
- **`pos_sale_items` memfilter `sale_price IS NOT NULL`**; barang aktif tanpa harga jual tidak
  muncul di POS. HPP master `NULL` akan menjadi `0` di `pos_sale_totals` (COALESCE), tetapi
  `pos_current_item` hanya mensyaratkan `sale_price` tidak null (tidak mensyaratkan `unit_cost`
  ada), sehingga barang tanpa HPP bisa terjual dengan HPP 0.
- **`pos_history` membaca `ppn`/`hpp` dengan `ROUND(...,0)` untuk tampilan**, sedangkan
  `pos_sales` bisa menyimpan PPN berdesimal (sebelum dibulatkan oleh fitur massal). `gross`
  dihitung dari nilai tersimpan (`dpp + ppn`), bukan dari `ROUND(ppn,0)`.
- **`pos_history_rows` join ke `journal_lines` mengandalkan posisi baris** (baris 1 = debit,
  baris 2 = pendapatan, baris 3 = PPN) untuk menampilkan `debit_account_code`/`sales_account_code`;
  setelah `edit_coa` struktur baris bisa berubah sehingga kolom tampilan bisa tidak akurat.
- **Revision hash dihitung sebelum `journal_id` di-unset**: `pos_sale_record()` menghitung
  `sha256(serialize($sale))` dengan `journal_id` masih ada; endpoint GET baru melakukan
  `unset($sale['journal_id'])` setelahnya. Klien harus mengirim kembali string `revision` dari
  respons GET apa adanya; `pos_require_current_sale()` menghitung ulang dengan cara yang sama
  sehingga cocok. Jangan menghitung ulang hash dari JSON yang sudah tanpa `journal_id`.
- **`pos_sale_record` memuat `journal_lines` via `po_journal_lines(..., true)`** yang tidak
  menyertakan nomor jurnal? (memuat `line_number`, akun, nama, debit, kredit, `is_manual_addition`).
  `pos_sale_record` juga memanggil `pos_bill_payment` yang join `coa_accounts`; jika akun
  pembayaran dihapus (tidak ada endpoint hapus) query bisa gagal.
- **`pos_sales.request_key` unik global**, bukan per user; saat bentrok dengan user lain
  menghasilkan 409 "Percobaan simpan tidak valid." (bukan idempotensi untuk user tersebut).
- **Tidak ada endpoint hapus/edit untuk `pos_bill_payments` selain lewat edit/hapus penjualan**
  (`remove_payment=1`); tidak ada pembayaran sebagian.
- **`pos_delete_sale` menghapus jurnal penjualan dan pembayaran**; bila ada entri `audit_log`
  `POS_COA_EDIT`, audit tersebut tetap ada (tidak dihapus), tetapi jurnalnya hilang.
- **`pos_delete_sale` tidak mengecek apakah jurnal penjualan sudah diedit manual**; penghapusan
  tetap menghapus seluruh baris jurnal.
- **`pos_close_bill` untuk AR tidak memerlukan akses modul `settlement`** (hanya QRIS
  settlement yang memerlukan `canSettle`), tetapi tombol UI mungkin bergantung `can_settle`.
- **`pos.php` memuat `config/purchase-orders.php` dan `goods-receipts.php`** meskipun POS tidak
  memproses PO/BAPB; ini hanya untuk memakai helper `po_ppn_rate`, `po_valid_date`,
  `po_journal_lines`, `business_units`.
- **`pos_export.php` menghasilkan Excel dengan `ZipArchive`**; bila ekstensi tidak aktif, endpoint
  mengembalikan error (ditangani sebagai 503 oleh catch di `public/pos.php`, atau error 500 bila
  terjadi setelah header? `pos_export_workbook` dipanggil sebelum header dikirim, sehingga
  exception tertangkap dan menjadi 503).
