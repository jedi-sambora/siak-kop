# 11 — Catatan Penting (Konsolidasi Temuan)

Dokumen ini mengonsolidasikan bug, inkonsistensi, risiko keamanan, dan hal yang perlu
diklarifikasi dari seluruh modul. Semua temuan diverifikasi dari kode dan migrasi aktual
(`database/001`–`033`, `config/*.php`, `public/*.php`), kecuali disebut lain. Dokumen ini
**tidak mengubah** kode aplikasi maupun `note/temuan_user.txt`.

Klasifikasi:

- **Kritis** — berdampak pada keamanan data/keuangan atau integritas pembukuan.
- **Bug** — perilaku kode menyimpang dari tujuan yang jelas.
- **Inkonsistensi** — aturan berbeda antar modul/alur untuk hal yang sama.
- **Perlu klarifikasi** — perilaku sengaja/tidak jelas yang berisiko membingungkan.
- **Usang** — temuan lama yang sudah tidak sesuai kode/skema terkini.

---

## A. Keamanan & Operasional (Kritis)

### A1. Tidak ada `.htaccess` / proteksi docroot
- **Status**: masih relevan (temuan #1 `note/tinjauan-keamanan.md`).
- `public/` adalah docroot yang disarankan, tetapi tidak ada `.htaccess` yang menolak akses ke
  `.git/`, `config/`, `database/`, `note/`, `bin/`, `library/`, atau dump SQL. Bila web server
  diarahkan ke root proyek (mis. XAMPP), file sensitif bisa diunduh langsung. `reset_tr.php`
  berada di root justru untuk kasus docroot = root proyek.
- **Dampak**: kebocoran kredensial/hash password, struktur database, dan potensi eksekusi file
  uji ADOdb.
- **Saran**: paksa DocumentRoot/Alias ke `public/`, tambahkan aturan deny untuk folder sensitif,
  atau pindahkan file non-publik ke luar docroot.

### A2. Dump SQL berisi hash password di repo
- **Status**: masih relevan (temuan #2).
- `database/complete_db.sql`, `note/db_siak.sql`, `note/dump-db_siak-202612031525.sql`,
  `note/dump-db_siak-202612141131.sql`, `note/dump-db_siak-202612141137.sql` berisi INSERT tabel
  `user` dengan hash bcrypt (admin/operator/user lain).
- **Saran**: hapus dump dari working tree & riwayat Git (`git filter-repo`), rotasi password
  yang pernah terekspos, pindahkan backup ke luar repo, tambahkan pola `*.sql` (kecuali
  `database/00*.sql`) ke `.gitignore`.

### A3. Kredensial hardcoded & file uji ADOdb
- **Status**: masih relevan (temuan #3).
- `library/adodb5/t.php`, `t6.php`, `t-pgsql.php` (ada `eval`) memuat kredensial hardcoded dan
  ikut terbundel. Bila `library/` tersaji lewat web, file ini dapat dieksekusi.
- **Saran**: hapus file uji dari distribusi; pindahkan ADOdb ke `vendor/` di luar docroot.

### A4. Tidak ada anti-brute-force login
- **Status**: masih relevan (temuan #5).
- `public/login.php` tidak membatasi percobaan gagal, tidak lockout/rate-limit, dan tidak
  mencatat `LOGIN_FAIL` ke audit/log. Dummy hash hanya menyamakan waktu verifikasi.
- **Saran**: throttle per IP/username, catat kegagalan login, pertimbangkan delay/lockout.

### A5. Default database `root` tanpa password
- **Status**: masih relevan (temuan #10).
- `config/bootstrap.php` memakai `SIAK_DB_USER` default `root` dan password default kosong.
  Bila env lupa diset di server, aplikasi tersambung sebagai root tanpa password.
- **Saran**: wajibkan env DB di produksi, user DB dengan hak minimum, gagal start bila password
  kosong.

### A6. Sesi tanpa timeout & cookie tanpa `Secure` di HTTP
- **Status**: masih relevan (temuan #10).
- Tidak ada idle/absolute timeout sesi (`web_session()` di `bootstrap.php`); terminal kasir/teller
  yang ditinggal tetap login. Cookie `Secure` hanya aktif saat HTTPS; deployment HTTP LAN
  mengirim cookie sesi tanpa perlindungan transit.
- **Saran**: idle timeout 15–30 menit, wajibkan HTTPS di produksi.

### A7. `catch (Exception)` bukan `Throwable`
- **Status**: masih relevan (temuan #11).
- `db_transaction()` dan semua endpoint hanya menangkap `Exception`. `Error`/`TypeError` PHP 8
  tidak memanggil `FailTrans()`, transaksi bisa menggantung dan keluar fatal 500 tanpa respons
  JSON terkontrol. `public/api.php` juga tidak menulis `error_log`.
- **Saran**: `catch (Throwable)` di `db_transaction()` dan catch terakhir tiap endpoint.

### A8. Kebocoran SQL mentah & `display_errors`
- **Status**: sebagian masih relevan (temuan #7).
- `$ADODB_OUTP` baru diset di 10 endpoint (`aging`, `business-units`, `direct-goods-receipts`,
  `financial-statements`, `journal`, `pos`, `purchase-orders`, `settlement`, `trial-balance`,
  `usp`); endpoint lain (`api`, `asset`, `coa`, `customers`, `index`, `items`, `login`, `logout`,
  `members`, `pos-coa-grid`, `reset_tr`, `suppliers`, `users`) tidak menekan output ADOdb.
  `display_errors` juga tidak dimatikan di bootstrap. Kegagalan prepare/query dapat mencetak
  SQL/struktur tabel ke respons.
- **Saran**: set `$ADODB_OUTP` global di bootstrap, `display_errors=0`, `log_errors=1`.

### A9. Tidak ada `ZipArchive` guard terpusat
- Semua ekspor XLSX (`coa`, `pos`, `usp`, `settlement`, `journal`, `trial-balance`,
  `financial-statements`, `aging`) membutuhkan ekstensi PHP `ZipArchive`. Bila ekstensi tidak
  aktif, error muncul sebagai 503 (ditangkap sebagai exception) atau fatal bila terjadi setelah
  header. Tidak ada pemeriksaan extension saat startup.

### A10. Header keamanan & kebersihan repo
- **Status**: masih relevan (temuan #14–#16).
- Tidak ada `X-Frame-Options`/HSTS/Permissions-Policy (CSP `frame-ancestors 'none'` sudah ada).
- ADOdb v5.22.7 dan dev-dependency/PHPUnit ikut terbundel di `library/adodb5/`.
- File sampah ikut ter-commit: `.DS_Store`, `.~lock.KertasKerja.xlsx#`,
  `note/.~lock.*.xlsx#`, `note/~$KertasKerja.xlsx`.
- `note/` berisi file kerja Excel besar (`PENJUALAN2026.xlsx`, `Working_Paper_Toko_2026.xlsx`,
  `schema_db.htm`, `KertasKerja.xlsx`) yang ikut repo.

---

## B. Integritas Pembukuan & Database

### B1. Tidak ada penjaga keseimbangan debit = kredit di level DB
- **Status**: masih relevan (temuan #8).
- `journal_lines` hanya punya CHECK per baris
  (`(debit > 0 AND credit = 0) OR (debit = 0 AND credit > 0)`); tidak ada CHECK/trigger yang
  memastikan total debit = total kredit per `journal_id`.
- Pemeriksaan keseimbangan hanya ada di `journal_manual_save()` (`config/journal.php`). Semua
  posting otomatis (`post_fund_journal`, `pos.php`, `goods-receipts.php`,
  `direct-goods-receipts.php`, `supplier-invoices.php`, `supplier-payments.php`,
  `purchase-returns.php`, `usp.php`, `pos-bills.php`) mengandalkan konstruksi baris.
- `post_fund_journal()` sendiri tidak memeriksa keseimbangan.
- **Dampak**: regresi pada salah satu jalur posting dapat menghasilkan jurnal tidak seimbang
  yang hanya terlihat di Neraca Saldo (`balanced=false`) atau selisih SHU/Neraca.

### B2. Saldo awal COA tidak wajib seimbang
- `public/coa.php`/`config/coa.php` hanya menolak bila satu akun diisi debit dan kredit
  sekaligus; tidak menolak simpan saldo awal saat total selisih ≠ 0. Akibatnya Neraca Saldo
  dapat langsung tidak seimbang dan SHU/Neraca menampilkan `difference` ≠ 0.
- `coa_opening_balances` tidak memiliki kolom unit; laporan yang memfilter unit (Neraca Saldo,
  Jurnal Buku Besar) memakai `coa_accounts.default_unit` sebagai pengganti.

### B3. Race condition tahun buku & limit kredit
- **Status**: sebagian masih relevan (temuan #9).
- Tahun buku hanya dikunci (`SELECT ... app_settings WHERE setting_key='book_year' FOR UPDATE`)
  di jurnal manual, RAK (`settlement_transfer`), USP (`usp_lock_book_year`), dan reset. Jalur
  lain (`pos.php`, `pos-bills.php`, `goods-receipts.php`, `direct-goods-receipts.php`,
  `supplier-invoices.php`, `supplier-payments.php`, `purchase-returns.php`) hanya **membaca**
  `coa_book_year()` tanpa lock, sehingga perubahan tahun buku bersamaan bisa membuat jurnal masuk
  tahun yang baru ditutup.
- Limit kredit POS: `config/pos.php` memeriksa `SUM(open_amount)` piutang customer dengan
  `FOR UPDATE` pada baris `pos_receivables`; untuk customer yang belum punya baris piutang,
  lock tidak mengunci baris nyata (gap lock), sehingga dua transaksi kredit bersamaan berpotensi
  lolos dan total piutang melebihi `credit_limit`. Lock baris `customers` ada, tetapi pemeriksaan
  limit dilakukan setelahnya; jika lock customer benar-benar dipegang sampai akhir transaksi,
  transaksi untuk customer yang sama akan terserialkan — perlu verifikasi ulang urutan lock di
  `pos_save`.

### B4. `business_unit_code` nullable di `journal_entries` dan `inventory_movements`
- Kedua kolom ditambahkan migrasi 025/030 tanpa `NOT NULL` dan backfill hanya mengisi baris yang
  bisa dicocokkan. Mutasi/jurnal lama yang tidak cocok tetap `NULL`.
- Semua perhitungan stok per unit memfilter `business_unit_code = ?`, dan laporan dengan filter
  unit memfilter `unit_code = ?`; baris `NULL` tidak terhitung untuk unit mana pun (tetap masuk
  total konsolidasi). Ini membuat saldo stok unit vs mutasi dan laporan per unit bisa selisih.

### B5. `complete_db.sql` usang dan berbahaya
- Hanya 36 tabel (final 42 tabel), tanpa `business_units`, `direct_goods_receipts`(+lines),
  `inventory_stock_periods`, `inventory_stock_balances`, `purchase_returns`.
- Tanpa kolom/constraint pasca-022: unit PO, `business_unit_code`, `DISBURSE_ELECTRO`,
  `sale_price`/`unit_cost`, `supplier_total`, unique harga POS, `is_manual_addition`; view
  `journal_postings` masih versi 021 (hardcode unit).
- Memuat `CREATE DATABASE db_siak`/`USE db_siak`/`DROP TABLE` dan data/hash password.
- **Saran**: jangan dipakai untuk instalasi baru; dokumentasikan sebagai dump historis atau
  hapus dari repo.

### B6. Migrasi tidak idempoten & tidak membuat tabel dasar
- Banyak `ALTER TABLE` (`008`, `016`, `017`, `024`, `027`, `028`, `029`, `030`, `032`, `033`)
  tidak memiliki pengecekan `IF NOT EXISTS`; menjalankan ulang akan error.
- Migrasi 001–033 tidak membuat `user` dan `m_menu`, padahal `audit_log` ber-FK ke `user` dan
  `modules.php` membaca `m_menu`. Database baru tanpa tabel dasar akan gagal/ tidak berfungsi.
- `025` mengubah ENUM unit menjadi VARCHAR + FK; bila data lama di luar `PUSAT/UNIT TOKO/UNIT
  USP` (dan tidak ada di `coa_accounts.default_unit`) ada di PO/transfer, backfill/ FK bisa
  gagal.
- `030` tidak memakai `IF NOT EXISTS` untuk `inventory_stock_periods`/`inventory_stock_balances`.

### B7. Constraint DB tidak menjaga konsistensi nominal POS
- `pos_sales.dpp/ppn/hpp` tidak dihubungkan DB dengan total `pos_sale_lines`, baris jurnal,
  `pos_receivables.open_amount`, `pos_qris_queue.amount`, atau `pos_bill_payments`.
- `pos_update_coa` dan edit jurnal lain hanya menyeimbangkan jurnal; tidak memperbarui tabel
  nominal POS (lihat C5).
- `supplier_invoices.supplier_total` dipisah dari `total` tanpa CHECK relasi.

---

## C. Bug & Inkonsistensi per Modul

### C1. Pembelian (PO, BAPB, Retur, Invoice, Pelunasan)

1. **`po_can_cancel` memeriksa role mentah `ADMIN`** (`config/purchase-orders.php:7`:
   `strtoupper(trim($user['role'])) === 'ADMIN'`). Setelah RBAC berbasis fitur, user UI baru
   umumnya role `ACCOUNTING`/`OPERATOR` dan tidak ada role mentah `ADMIN`; akibatnya pembatalan
   PO tidak dapat dilakukan oleh user yang seharusnya berwenang, kecuali akun lama ber-role
   mentah `ADMIN`. Inkonsisten dengan pengecekan role_code `ACCOUNTING` di modul lain.
2. **`po_save` tidak memvalidasi tanggal PO ≤ hari ini maupun tahun buku aktif.** Tanggal PO bisa
   di masa depan/lewat tahun; dampak ke jurnal/validasi tanggal baru terasa di BAPB/invoice atau
   tidak sama sekali.
3. **Satu BAPB per PO** (`goods_receipts.order_id` PK). Penerimaan sebagian (parsial qty)
   mengunci sisa PO: setelah BAPB dibuat, PO berstatus `RECEIVED_GR` dan tidak bisa menerima
   sisa qty lagi. Tidak ada jalur BAPB kedua.
4. **`direct_goods_receipt_lines` tidak menyimpan SKU/qty/satuan** (hanya `item_name` dan
   `unit_price`). Detail kuantitas/SKU direkonstruksi dari `inventory_movements`; retur/audit
   detail tidak punya acuan SKU eksplisit dan harga per baris tidak otomatis terkait master
   barang.
5. **Rumus `returned_quantity` retur ganda salah tanda** (`config/purchase-returns.php:27`):
   `returned_quantity = priorQuantity - COALESCE(rt.quantity,0)`. Karena mutasi retur disimpan
   negatif (`rt.quantity` negatif), pengurangan terhadap nilai negatif **menambah** nilai
   (seharusnya `priorQuantity + ABS/negative` atau `priorQuantity - ABS(...)`). Ini bisa
   menyesatkan perhitungan sisa retur/riwayat.
6. **Retur tambahan saat invoice (`PO_RETURN`) tidak masuk ringkasan/riwayat retur PO**:
   `po_return_summary`/`po_return_history` hanya membaca `BAPB_RETURN`/`purchase_returns`;
   mutasi `PO_RETURN` dicatat di `inventory_movements` dan mengurangi DPP invoice, tetapi tidak
   tampil di riwayat retur PO. Juga `purchase_returns` hanya mencatat retur sebelum invoice.
7. **`supplier_invoices.adjustments` di-decode tanpa `true`** (`config/supplier-invoices.php:24`:
   `json_decode($field('adjustments'))`) sehingga elemen menjadi `stdClass`; kode mengakses
   `->account_code` (kebetulan cocok), tetapi tipe campuran dengan bagian lain yang memakai array
   berisiko dan tidak konsisten. **Akun adjustment tidak dicek keberadaannya** sebelum dipakai di
   jurnal (hanya akun jurnal utama yang dicek di `post_fund_journal`/kode).
8. **`supplier_total` vs `total`**: `total` = nilai hasil cocok BAPB-retur-PPN-adjustment;
   `supplier_total` = total invoice supplier (029). Pelunasan memakai `supplier_total` bila ada,
   selain itu `total`; aging juga memakai `supplier_total` bila ada. Bila `supplier_total` diisi
   berbeda dari `total` (mis. karena pembulatan/adj), jurnal invoice mencatat `total` sedangkan
   pelunasan/aging memakai `supplier_total` → selisih utang di buku besar vs aging.
9. **`item_save` unit_cost kosong mengosongkan HPP existing**: field `unit_cost` yang tidak
   dikirim/kosong dapat men-null-kan `items.unit_cost` sebelumnya; perlu dipastikan niat
   pengguna. Selain itu `item_delete` hanya mengecek referensi di PO lines, POS lines,
   inventory movements, dan stock balances — belum tentu semua referensi (mis.
   `direct_goods_receipt_lines` tidak punya FK SKU; `items` tidak dirujuk di sana, jadi aman,
   tetapi jalur lain perlu diperiksa).
10. **Customer update tidak memperbarui `member_code`** (bila relasi anggota berubah, kolom
    `member_code` tetap nilai lama) — lihat 03; pastikan apakah memang disengaja.
11. **`item_save`/COA**: COA edit tidak mengecek apakah akun sudah dipakai di jurnal; tidak ada
    endpoint hapus COA. Perubahan nama/kategori akun dapat mengubah mapping laporan
    (`financial-statements.php` hardcode `410070`, `420069`, subkategori).
12. **`purchase-orders.php` `action=pay`** memakai `po_payment_accounts()` yang membatasi akun
    ASET kode 110001–110007/110009; tidak ada validasi saldo/kecukupan kas, hanya pencatatan.

### C2. POS

1. **Validasi baris kosong saat edit tidak konsisten**: `pos_validate_lines($lines, true)`
   mengizinkan `lines` kosong saat edit, tetapi `pos_update_sale` → `pos_edit_lines` menolak bila
   penjualan asli punya baris ("Penjualan harus memiliki minimal satu barang."). Pesan error
   muncul di tahap berbeda.
2. **`pos_update_coa` hanya menyeimbangkan jurnal**: tidak memperbarui `pos_sales.dpp/ppn/hpp`,
   `pos_receivables`, `pos_qris_queue`, `pos_bill_payments`, atau `inventory_movements.dpp`.
   Setelah edit COA, laporan yang membaca tabel penjualan (aging piutang, detail POS) dan jurnal
   dapat berbeda nominal; `is_manual_addition` hanya menandai baris tambahan (baris existing yang
   diubah tidak ditandai).
3. **`pos_update_coa` penomoran baris**: baris baru memakai `line_number=0` lalu diberi nomor
   `last+1` dari nilai maksimum sebelumnya; menghapus baris lalu menambah bisa menghasilkan nomor
   berlubang (tidak fatal, tetapi berbeda dari urutan rapat). Tidak ada pengecekan bentuk jurnal
   asli (mis. apakah baris 1 debit/baris 3 PPN masih ada) selain keseimbangan total.
4. **`pos_apply_master_hpp` tidak mengecek kesamaan satuan** (`config/pos-hpp.php`): semua baris
   `pos_sale_lines` dengan SKU tsb di penjualan tahun aktif di-update `unit_cost` tanpa
   membandingkan `items.unit` dengan `pos_sale_lines.unit_code`. Sebaliknya
   `pos_effective_hpp_sql()` pada `pos_sync_sales_amounts` **mengecek kesamaan satuan**; jadi
   hasil update HPP langsung dan sinkronisasi massal bisa berbeda.
5. **`pos_update_hpp_journal` rapuh**: mensyaratkan tepat satu baris debit `410070` dan satu baris
   kredit `110017` dengan nominal = HPP lama. Bila jurnal HPP sudah diedit manual (atau baris
   diubah), seluruh `pos_apply_master_hpp`/edit item gagal 409 dan transaksi edit item
   di-rollback. `pos_apply_master_hpp` juga tidak mengecek apakah jurnal sudah default sebelum
   memulai update massal.
6. **Perbandingan HPP null**: `pos_sale_lines.unit_cost` nullable (028); SQL memakai
   `ROUND(quantity*unit_cost,0)` (NULL → 0), sedangkan perbandingan baris PHP di
   `pos_update_sale` membedakan `null` vs string; data lama tanpa `unit_cost` dapat memicu
   deteksi perubahan yang tidak perlu atau HPP 0.
7. **Edit penjualan dapat memindahkan unit**: `pos_update_sale` mengizinkan perubahan unit,
   memindahkan mutasi stok dan `business_unit_code` jurnal penjualan (serta jurnal pembayaran
   bila tahun masih aktif), tanpa validasi bahwa unit baru punya saldo awal — kecuali
   `inventory_pos_posting_period` menolak bila unit belum punya periode sama sekali. Pemindahan
   unit juga dapat membuat saldo closing unit lama/baru perlu dihitung ulang (sudah dilakukan
   lewat `inventory_refresh_pos_closings` untuk unit terkait, tetapi perlu diuji).
8. **`pos_remove_bill_payment` menghapus jurnal pembayaran dengan `DELETE` langsung** tanpa
   mengecek apakah jurnal sudah diedit manual (tidak ada fitur edit COA pembayaran) dan tanpa
   mengecek audit; nomor `AR`/`QRIS` yang sudah diterbitkan tidak dapat dipakai ulang karena
   sequence tidak mundur.
9. **`pos_delete_sale` tidak mengecek apakah jurnal penjualan sudah diedit manual**; seluruh
   jurnal dihapus. Audit `POS_COA_EDIT` tetap tersimpan meski jurnalnya hilang.
10. **Satu pembayaran per penjualan** (`pos_bill_payments.sale_id` PK): tidak ada pelunasan
    sebagian untuk piutang kredit maupun settlement QRIS sebagian. `pos_close_bill` melunasi
    seluruh `open_amount`/gross. Bila pelunasan sebagian dibutuhkan secara bisnis, skema dan
    kode harus diubah.
11. **Request key global**: `pos_sales.request_key` unik global; request dengan key milik user
    lain mendapat 409 "Percobaan simpan tidak valid." (bukan idempotent untuk user tsb). Hal sama
    berlaku `usp_transactions.request_key` dan `fund_transfers.request_key`.
12. **`pos_save` tidak mengecek stok untuk penjualan sebelum periode stok pertama**: bila
    `inventory_pos_posting_period` mengembalikan `null` (unit sudah punya periode tetapi tanggal
    penjualan sebelum periode pertama), penjualan dianggap riwayat pra-saldo-awal dan tidak
    mengurangi/mengecek saldo; juga tetap menulis mutasi `POS` yang tidak akan masuk saldo unit
    manapun bila tanggalnya ≤ `closed_through`? (mutasi dengan tanggal ≤ closing tidak dihitung
    di `inventory_balance_rows` karena filter `movement_date > closed_through`).
13. **`pos_history_rows` / tampilan jurnal bergantung posisi baris**: menampilkan akun
    debit/pendapatan/PPN dengan join `journal_lines.line_number = 1/2/3`; setelah `edit_coa`
    struktur baris bisa berubah, sehingga kolom tampilan/riwayat bisa tidak akurat.
14. **`pos_sale_items` memfilter `sale_price IS NOT NULL`**, tetapi `pos_current_item` tidak
    mensyaratkan `unit_cost` ada; barang tanpa HPP (null) bisa terjual dengan HPP 0.
15. **`pos_update_sale` setelah pembayaran**: aturan `remove_payment=1` wajib bila mengubah
    customer/metode/gross/tanggal setelah pembayaran; perubahan unit diizinkan dan memindahkan
    jurnal pembayaran bila tahun pembayaran masih tahun aktif. Perlu dipahami operator; pesan
    error 409 bisa muncul dari beberapa lapisan (revision, tahun buku, COA manual, pembayaran).
16. **`pos_show`/revision**: hash `revision` dihitung sebelum `journal_id` di-unset di respons
    GET; klien harus mengirim string revision dari respons GET apa adanya. Klien yang
    merekonstruksi hash dari JSON tanpa `journal_id` akan selalu gagal 409.
17. **`settle_qris` memerlukan akses modul `settlement`**, sedangkan `receive_ar` tidak; tombol
    UI mengikuti `can_settle`. User modul `pos` tanpa `settlement` tidak bisa menyelesaikan QRIS
    dari POS (harus lewat modul settlement).
18. **`pos_round_posted_ppn`/`pos_sync_sales_amounts` sangat struktural**: mengasumsikan posisi
    baris jurnal (PPN di baris 3; pembayaran AR/QRIS di baris tertentu), bisa gagal 409 bila
    jurnal pernah diedit manual; `pos_sync_sales_amounts` mengunci semua `business_units` dan
    semua `items` (potensi blocking) dan membandingkan dampak dengan `===` pada array (perubahan
    tipe/urutan string dapat memicu 409).

### C3. Inventori & Stok

1. **Hanya satu saldo awal per unit seumur hidup**: `inventory_save_period` menolak opening bila
   `inventory_latest_period($unit)` sudah ada (bahkan bila yang ada hanya closing). Tidak ada UI
   untuk mengubah/menghapus saldo awal; koreksi hanya lewat reset transaksi atau SQL langsung.
2. **Tanggal opening harus setelah semua penjualan unit** (`sale_date >= stock_date` ditolak,
   dengan fallback jurnal tanpa `business_unit_code` dianggap `UNIT TOKO`). Penjualan bertanggal
   di masa depan (tidak bisa lewat validasi POS) akan memblokir opening.
3. **Opening boleh bertanggal besok** (`today + 1 day`; `closed_through = hari ini`), sehingga
   penjualan hari ini menjadi riwayat sebelum saldo awal (tidak dicek stok dan tidak mengurangi
   saldo opening). Ini disengaja untuk go-live, tetapi membingungkan bila tidak didokumentasikan
   ke operator.
4. **Opening memproses semua `items` tanpa filter aktif**; barang nonaktif masih bisa diberi
   saldo awal. **Qty 0 dilewati** (`inventory_write_period_balances`), sehingga saldo 0 tidak
   tersimpan dan tidak bisa dibedakan dari "belum ada data".
5. **Opening tidak menghitung mutasi sebelumnya**: saldo awal adalah qty opname absolut; mutasi
   BAPB/retur yang terjadi sebelum tanggal opening (diizinkan karena `inventory_posting_period`
   tidak mewajibkan opening) tidak dijumlahkan ke saldo opening. Urutan go-live harus dijaga:
   tetapkan opening sebelum transaksi pasca-opening.
6. **`inventory_require_quantity` dengan `$period = null`** (mis. retur saat unit belum punya
   periode) memakai `period_id='0'` dan `closed_through='1000-01-01'`, sehingga mengecek terhadap
   **seluruh mutasi** tanpa saldo awal. Perilaku ini berbeda dari POS yang melewati pengecekan
   stok bila belum ada periode.
7. **`inventory_stock_view` mode `posting=true`** mengembalikan `period` = periode **terbaru**
   (`latest`), bukan periode basis yang dipakai untuk `rows`/`available`; klien yang membaca
   `period` untuk logika lanjutan perlu memperhatikan. Mode `posting` juga `exclude_sale` hanya
   mencari satu mutasi POS paling awal untuk menyesuaikan basis; bila penjualan punya beberapa
   mutasi lintas tanggal/periode, fallback bisa kurang akurat.
8. **`inventory_refresh_pos_closings`** menghitung ulang semua closing ≥ tanggal mutasi dengan
   `inventory_balance_rows` dan menolak (409) bila saldo negatif di suatu closing; transaksi
   penulisan mutasi di-rollback. Fungsi tidak mengunci baris periode/closing sendiri (hanya
   mengandalkan lock unit dari pemanggil). Tidak ada audit untuk refresh.
9. **Closing tidak bisa menyesuaikan selisih fisik**: `inventory_save_period` closing mengambil
   saldo sistem tanpa input qty; tidak ada endpoint daftar/riwayat periode (hanya periode
   terbaru lewat `stock=1`).
10. **`inventory_quantity_milli()` mengandalkan format string valid** (`$value[0]`,
    `explode('.')`); input non-string/null dapat memicu error PHP. Pemanggil saat ini memvalidasi
    regex lebih dulu, tetapi fungsi publik ini rapuh untuk pemanggil baru.
11. **Mutasi `business_unit_code` nullable** (lihat B4) dan `inventory_movements` tidak punya FK
    ke dokumen sumber; kunci generik `(source_type, source_number, source_line)` bisa bertabrakan
    antar modul bila nomor dokumen sama untuk sumber berbeda (source_type membedakan).

### C4. USP (Simpan Pinjam)

1. **`DISBURSE_ELECTRO` tidak dicek plafon/saldo awal** (`usp_save_transaction` hanya memanggil
   `usp_check_loan()` untuk `DISBURSE` dan `REPAYMENT`). Pencairan elektronik tidak dicek
   `loan_limit`, tidak dicek kesiapan saldo awal COA `110014`, dan tidak memengaruhi saldo
   pinjaman anggota yang dilacak `usp_check_loan`; selain itu aging USP mengabaikan
   `DISBURSE_ELECTRO`/akun `110015`.
2. **`usp_opening_summary.locked` hanya melihat transaksi `DISBURSE`/`REPAYMENT`**, sehingga
   saldo awal masih bisa diubah setelah ada `DISBURSE_ELECTRO`, `DEPOSIT`, atau `INTEREST`.
3. **Kecocokan saldo awal hanya total**: `allocated = SUM(usp_loan_openings.principal)` harus
   sama dengan `SUM(debit-credit)` saldo awal COA `110014` untuk tahun buku; tidak ada verifikasi
   per anggota/silang. Alokasi bisa salah antar anggota tetapi total cocok. Bila keduanya sama-sama
   0, transaksi pinjaman diizinkan.
4. **`usp_transaction_types.account_code` tanpa FK ke `coa_accounts`** (migrasi 019). Kode
   memvalidasi akun saat `usp_save_type`, tetapi perubahan COA di luar aplikasi dapat membuat
   master tidak valid. Untuk rule selain `DEPOSIT`, input `account_code` diabaikan dan dipaksa
   `usp_posting_rules()` (`DEPOSIT` → null, fallback input).
5. **Tidak ada kolom unit usaha di `usp_transactions`**: unit hanya disimpan di
   `journal_entries.business_unit_code`; riwayat menampilkan via LEFT JOIN, sehingga bila
   `journal_entries` tidak punya unit (NULL) tampilan unit kosong. `usp_qris_settlements` juga
   tidak menyimpan unit.
6. **Ambang PPh bunga simpanan**: `INTEREST` memakai `tax = service > 24,000,000 ?
   intdiv(service + 5, 10) : 0` dengan `service` dalam **sen**, sehingga ambang > Rp240.000,00 dan
   tarif 10% dibulatkan ke sen terdekat (`intdiv(service + 5, 10)`). Pastikan angka ini sesuai
   aturan pajak yang dimaksud; mudah terbaca keliru sebagai rupiah.
7. **Validasi tanggal ≤ hari ini di luar transaksi**, sedangkan cek tahun buku di dalam transaksi
   setelah lock `app_settings`; perubahan tahun buku di antara keduanya dapat menghasilkan 409
   dari dalam transaksi.
8. **`usp_check_loan` menghitung ulang saldo dari seluruh transaksi `DISBURSE`/`REPAYMENT` setiap
   kali** (tidak ada tabel saldo pinjaman). Untuk data besar, biaya query meningkat. Urutan
   backdated pada tanggal yang sama: loop menerapkan `delta` saat bertemu transaksi pertama yang
   `transaction_date > $date`; transaksi bertanggal sama diproses sebelum `delta`, sehingga
   validasi transaksi baru di tanggal yang sama memperlakukan transaksi baru setelah transaksi
   lama di tanggal itu. Perlu diuji untuk kasus plafon/saldo di tanggal yang sama.
9. **Tidak ada edit/hapus/reversal transaksi USP**; koreksi harus transaksi baru yang memenuhi
   aturan saldo. Master jenis transaksi juga tidak bisa dihapus (hanya `active=0`); perubahan
   master tidak mengubah snapshot transaksi lama.
10. **User non-Accounting dengan akses modul `usp` dapat memposting semua jenis transaksi aktif**
    (termasuk `DEPOSIT`, `INTEREST`, `DISBURSE`, `REPAYMENT`, `DISBURSE_ELECTRO`); tidak ada
    pembatasan per rule. `can_manage` hanya membatasi master jenis & saldo awal. Pastikan sesuai
    desain peran teller.
11. **Idempotensi `request_key` tanpa cek luar transaksi**: dua request bersamaan dengan key sama
    akan diserialkan oleh unique constraint/transaksi; yang kalah bisa mendapat 503/409 alih-alih
    mengembalikan nomor lama (tidak ada retry seperti direct receipt).

### C5. Settlement QRIS & Ayat Silang (RAK)

1. **`settlement_usp_qris` tidak punya `request_key` idempotensi**; duplikat dicegah lewat PK
   `usp_qris_settlements.transaction_id` + lock `FOR UPDATE OF t`. Permintaan ulang setelah sukses
   → 409 (bukan idempotent sukses), dan permintaan bersamaan diserialkan lock baris transaksi
   (tidak mengunci unit usaha).
2. **`settlement_transfer` memvalidasi tanggal di dalam transaksi setelah cek idempotensi**:
   replay `request_key` sama dengan parameter sama mengembalikan nomor lama meskipun
   `transfer_date` kini di tahun yang sudah ditutup/lewat. Validasi format tanggal tetap di luar
   transaksi; validasi `settlement_posting_date` (≤ hari ini, tahun aktif) hanya untuk permintaan
   baru.
3. **RAK tidak mengecek kecukupan saldo akun asal** dan tidak melarang `from_unit = to_unit`.
   Tidak ada validasi bahwa akun asal milik unit asal atau akun tujuan milik unit tujuan; unit
   hanya dimensi laporan. `from_account`/`to_account` dibatasi akun ASET kode 110001–110010,
   perantara hanya 110012/110011.
4. **Jurnal RAK disimpan dengan `business_unit_code = NULL`**; view `journal_postings` memetakan
   unit per baris (baris 1–2 = `from_unit`, baris 3–4 = `to_unit`). Akibatnya saldo akun perantara
   (`110012`/`110011`) terbagi debit di unit asal dan kredit di unit tujuan; laporan per unit
   menunjukkan posisi perantara tidak seimbang per unit (neto global nol).
5. **`post_fund_journal` tidak mengecek keseimbangan total** (hanya validasi keberadaan akun),
   dan memakai `LOCK IN SHARE MODE` untuk akun.
6. **Tidak ada edit/hapus/reversal** untuk `fund_transfers` maupun settlement QRIS. Koreksi RAK
   harus transfer balik; koreksi settlement QRIS tidak tersedia lewat UI.
7. **`settlement_history` tidak mengembalikan total halaman** (hanya `has_more` via `LIMIT 51`).
   `settlement.php` memvalidasi `view` di GET? Lihat 08: `view` default `PENDING`; nilai tidak
   dikenal → 422 dari `settlement_history`, sedangkan export memvalidasi lebih awal.
8. **`array_filter($_POST, 'is_string')` di `settlement.php`** membuang field array diam-diam
   (mis. `lines[]`), sehingga input bisa tampak kosong dan menghasilkan 422 yang membingungkan.
9. **`$account` untuk `settlement_usp_qris` tidak di-trim** (berbeda dengan beberapa input lain);
   akun dengan spasi di awal/akhir dianggap tidak valid.
10. **Akun perantara QRIS dikunci `110011`** oleh `fund_qris_entries`; input
    `intermediary_account` lain ditolak 422 meski UI menampilkan daftar akun. Untuk RAK default
    `110012`; bila akun `110012` tidak ada di COA, default backend tetap `110012` saat field tidak
    dikirim.

### C6. Jurnal, Laporan & Ekspor

1. **`journal_postings` sudah benar (ELSE `business_unit_code`)** di migrasi 025; temuan lama
   (#20 tinjauan keamanan) sudah **usang**.
2. **Filter unit Neraca Saldo/Buku Besar memakai `default_unit` akun untuk saldo awal**, bukan
   saldo awal per unit (tabel tidak punya kolom unit); lihat B2.
3. **Filter unit diabaikan pada SHU & Neraca**: `financial_statement_filters` menghapus `unit`
   setelah validasi; laporan selalu konsolidasi.
4. **Jurnal Umum (`view=journal`) tidak dibatasi satu tahun buku**; `journal_filters` hanya
   mensyaratkan satu tahun untuk `ledger`. Jurnal dapat menampilkan lintas tahun/tahun non-aktif
   selama tanggal valid. Neraca Saldo dan SHU/Neraca selalu satu tahun.
5. **Laporan SHU memetakan kode `410070` hardcode ke `cost`** meskipun COA kategori
   `PENDAPATAN`; perubahan kode/nama akun HPP tidak diikuti laporan. Mapping section lain
   bergantung `category`/`subcategory` string; kategori/subkategori tidak dikenal menghasilkan
   `section = NULL` dan akun tidak masuk section/total.
6. **Akun hasil tidak ditutup ke ekuitas**: Neraca menambahkan `opening_result + year_result` ke
   total ekuitas di samping saldo akun ekuitas; bila ada jurnal penutup manual ke ekuitas, terjadi
   hitung ganda. `equity` = `posted_equity + opening_result + year_result`.
7. **Aging Toko memakai `s.dpp + s.ppn - COALESCE(p.gross,0)`**, bukan
   `pos_receivables.open_amount`; setelah edit COA/pembulatan PPN/sinkronisasi nominal, aging bisa
   berbeda dari tabel piutang/tagihan. Hanya mengurangi `RECEIVE_AR`; QRIS tidak masuk piutang
   (memang bukan piutang). Satu pelunasan penuh diasumsikan (tidak ada pembayaran sebagian).
8. **Aging USP hanya `DISBURSE`/`REPAYMENT` dan akun `110014`**; `DISBURSE_ELECTRO`/`110015`
   tidak masuk aging maupun rekonsiliasi. Piutang USP selalu bucket `undated_amount` (tanpa jatuh
   tempo).
9. **Aging AP**: `COALESCE(supplier_total, total) - supplier_payments.amount`; satu pembayaran
   per order; `supplier_payments` amount 0 (tutup tanpa akun/jurnal) tidak mengurangi. Selisih
   `supplier_total` vs `total` dapat membuat rekonsiliasi 210039 berbeda.
10. **Aging `cutoff` tidak dibatasi ke tahun buku aktif**; laporan memakai tahun `cutoff` untuk
    saldo awal COA/activity USP/rekonsiliasi, sehingga cutoff tahun lampau bisa memakai data yang
    tidak lengkap dan tidak ada validasi tahun.
11. **Aging tanpa filter unit**; semua unit digabung dan rekonsiliasi membandingkan buku besar
    global.
12. **`journal_manual_save` menyimpan `business_unit_code=NULL`** di `journal_entries`; unit
    hanya di `manual_journals`, dibaca view. Query langsung ke `journal_entries` tanpa view
    melihat unit NULL.
13. **`journal_source_options` + filter `source`**: untuk non-preview, `source` hanya divalidasi
    panjang ≤ 24 (tidak terhadap daftar label); nilai sembarang menghasilkan hasil kosong, bukan
    422. Filter `account` di mode journal juga tidak dicek keberadaan akun (hanya 6 digit); mode
    ledger memvalidasi akun.
14. **`journal_history` membaca dalam `db_transaction`** (hanya SELECT) untuk snapshot
    konsisten; tidak ada lock eksplisit.
15. **Ekspor**: `financial-statements.php` memakai parameter `export=shu|neraca` (bukan
    `export=xlsx`); ekspor SHU/Neraca tidak mengecek batas baris Excel; ekspor lain memeriksa
    batas. Semua butuh `ZipArchive`.
16. **Jurnal manual `JU`/`ADJ` tidak bisa diedit/dihapus**; reset go-live menghapus jurnal dan
    audit `MANUAL_JOURNAL` (kode itu ada di daftar audit transaksi yang dihapus).
17. **`journal_source_options` menampilkan sumber yang belum ada** (label statis) dan menambah
    `DISTINCT source_type` asing; preview modul membatasi sumber sesuai `journal_preview_sources`
    (`pembelian`: BAPB/BAPB_RETURN/PO_INVOICE/PO_PAYMENT; `pos`: POS/POS_AR; `usp`: USP;
    `settlement`: POS_QRIS/USP_QRIS/RAK). `POS_QRIS` tidak masuk preview `pos`, dan `USP_QRIS`
    tidak masuk preview `usp` (keduanya di `settlement`).

### C7. Reset Go-Live & Audit

1. **Daftar kode audit yang dihapus tidak sinkron antara reset PHP dan SQL**:
   - `config/go-live-reset.php`: `... POS_SALE, POS_UPDATE, POS_DELETE, POS_PAYMENT_DELETE,
     POS_COA_EDIT, POS_COA_RESET, POS_HPP_UPDATE, POS_PPN_ROUND, POS_AR, POS_QRIS,
     USP_TRANSACTION, USP_QRIS, RAK, MANUAL_JOURNAL, STOCK_OPENING, STOCK_CLOSING`.
   - `bin/clear-transactions-for-go-live.sql`: tidak mencantumkan `POS_UPDATE`, `POS_DELETE`,
     `POS_PAYMENT_DELETE`, `POS_COA_RESET`, `POS_HPP_UPDATE`, `POS_PPN_ROUND`.
   - Reset lewat SQL menyisakan audit kode POS tersebut; reset lewat aplikasi menghapusnya.
2. **`USP_OPENING` dan `USP_TYPE_*` tidak dihapus** oleh keduanya (memang bukan audit transaksi
   harian, tetapi `USP_OPENING` terkait tahun buku yang saldo awalnya dipertahankan; bisa jadi
   disengaja).
3. **Reset tidak menghapus `coa_opening_balances`, `usp_loan_openings`, master, user, RBAC,
   `app_settings`**; skrip SQL mempertahankan saldo awal; setelah reset penomoran mulai ulang
   tetapi AUTO_INCREMENT tabel tidak di-reset. `inventory_stock_periods`/balances dihapus sehingga
   stok opname harus diisi ulang sebelum penjualan.
4. **Reset menghapus `purchase_returns` dan `direct_goods_*`** (keduanya masuk daftar 24 tabel);
   di skema lama (sebelum 023/031) prosedur SQL gagal karena tabel tidak lengkap.
5. **`go_live_reset_allowed`** mensyaratkan role_code `ACCOUNTING` dan (`access === null` dengan
   role mentah ADMIN atau `feature_allows(...,'users.manage')`); user Accounting tanpa
   `users.manage` tidak boleh reset.

---

## D. Status Temuan `note/tinjauan-keamanan.md` (per tanggal dokumen ini)

| # | Temuan lama | Status terkini |
|---|-------------|----------------|
| 1 | Tidak ada `.htaccess` | **Masih berlaku** (A1) |
| 2 | Dump SQL berisi hash password | **Masih berlaku** (A2) |
| 3 | Kredensial hardcoded di ADOdb `t*.php` | **Masih berlaku** (A3) |
| 4 | Penjualan POS tidak menulis `pos_sale_lines` & mutasi stok | **Usang / sudah diperbaiki**: `pos_save` kini menulis `pos_sale_lines` (`config/pos.php`) dan `inventory_movements` `source_type='POS'`, plus validasi stok (06) |
| 5 | Tidak ada anti-brute-force login | **Masih berlaku** (A4) |
| 6 | Password minimal 6 vs 12 | **Masih berlaku** (lihat 02; web 6 karakter, CLI 12) |
| 7 | Kebocoran SQL mentah (hanya sebagian endpoint memasang `$ADODB_OUTP`) | **Masih berlaku sebagian** (A8; kini 10 endpoint memasang, 13 lainnya belum) |
| 8 | Tidak ada guard debit=kredit di DB; saldo awal boleh selisih | **Masih berlaku** (B1, B2) |
| 9 | Race condition limit kredit & tahun buku | **Masih berlaku sebagian** (B3; tahun buku belum dikunci di POS/PO/BAPB/invoice/payment, limit kredit perlu verifikasi ulang) |
| 10 | Sesi tanpa timeout, cookie Secure hanya HTTPS, default DB root | **Masih berlaku** (A5, A6) |
| 11 | `catch (Exception)` bukan `Throwable` | **Masih berlaku** (A7) |
| 12 | Duplikasi boilerplate endpoint | **Masih berlaku** (kualitas) |
| 13 | Fungsi raksasa (`financial_statement_report`, `po_post_invoice`, `aging_report`, `purchase-orders.js`) | **Masih berlaku** (kualitas) |
| 14 | Header keamanan kurang | **Masih berlaku** (A10) |
| 15 | ADOdb usang & dev deps terbundel | **Masih berlaku** (A10) |
| 16 | File sampah ter-commit | **Masih berlaku** (A10) |
| 17 | Semua JS dimuat untuk semua role | **Masih berlaku** (index.php) |
| 18 | `e()` tidak type-safe | **Masih berlaku** |
| 19 | Logging error tidak konsisten; `api.php` tanpa log | **Masih berlaku** |
| 20 | `journal_postings` CASE tanpa `ELSE` → unit NULL | **Usang / sudah diperbaiki** migrasi 025 (`ELSE e.business_unit_code`) |

---

## E. Hal yang Perlu Klarifikasi / Keputusan Bisnis

1. **One BAPB per PO** (C1.3): apakah memang tidak boleh menerima sisa PO bertahap? Jika perlu
   bertahap, PK `goods_receipts.order_id` harus diubah.
2. **Satu pembayaran per penjualan POS** (C2.10): apakah pelunasan sebagian diperlukan? Saat ini
   tidak didukung oleh skema (`pos_bill_payments.sale_id` PK).
3. **`DISBURSE_ELECTRO` tanpa cek plafon** (C4.1): apakah pencairan elektronik memang di luar
   mekanisme plafon/saldo pinjaman, atau seharusnya ikut dicek dan masuk aging `110015`?
4. **Ambang PPh bunga simpanan** (C4.6): `24,000,000` sen = Rp240.000; pastikan sesuai ketentuan.
5. **`supplier_total` vs `total`** (C1.8): pastikan mana nilai utang yang benar untuk aging,
   pelunasan, dan jurnal; saat ini bisa berbeda.
6. **Aging USP tanpa jatuh tempo** (C6.8): semua piutang USP masuk bucket "Tanpa Jatuh Tempo";
   apakah perlu jatuh tempo per pinjaman? Tidak ada kolom tanggal jatuh tempo di USP.
7. **Aging cutoff tahun lampau** (C6.10): apakah boleh? Saat ini tidak divalidasi terhadap tahun
   buku aktif.
8. **Filter unit laporan**: Neraca Saldo/Buku Besar memakai `default_unit` untuk saldo awal;
   SHU/Neraca dan Aging tidak memfilter unit. Perlu keputusan desain bila laporan per unit
   diinginkan akurat (perlu tabel saldo awal per unit).
9. **Hitung ganda ekuitas hasil tahun berjalan** (C6.6): pastikan tidak ada jurnal penutup manual
   ke akun ekuitas yang membuat `equity` dobel.
10. **`USP_OPENING`/`USP_TYPE_*` pada reset** (C7.2): apakah audit saldo awal/master USP perlu
    dipertahankan setelah reset? Saat ini keduanya dipertahankan.
11. **`item_save` mengosongkan `unit_cost`** (C1.9) & **customer `member_code` tidak ikut update**
    (C1.10): pastikan perilaku ini memang diinginkan atau perlu validasi/penanganan khusus.
12. **`po_can_cancel` role mentah ADMIN** (C1.1): setelah migrasi RBAC, apakah pembatalan PO
    seharusnya mengikuti role_code `ACCOUNTING` atau fitur khusus?

---

## F. Prioritas Perbaikan yang Disarankan

1. **Keamanan**: paksa docroot `public/`/deny folder sensitif (A1), hapus dump & hash password
   dari repo/riwayat (A2), hapus file uji ADOdb (A3), anti-brute-force + audit gagal login (A4),
   user DB non-root (A5), timeout sesi/HTTPS (A6), `Throwable` + `display_errors=Off` +
   `$ADODB_OUTP` global (A7, A8).
2. **Integritas pembukuan**: guard keseimbangan jurnal di DB/assert (B1), tolak saldo awal COA
   tidak seimbang (B2), lock tahun buku di semua jalur posting + perbaiki race limit kredit
   (B3), backfill/isi wajib `business_unit_code` (B4).
3. **Bug fungsional langsung**: `po_can_cancel` (C1.1), `po_save` validasi tanggal (C1.2),
   rumus `returned_quantity` (C1.5), `adjustments` decode/validasi akun (C1.7), konsistensi
   `supplier_total` (C1.8), `pos_update_coa` vs nominal POS (C2.2), `pos_apply_master_hpp` unit
   (C2.4), `pos_update_coa`/`pos_delete_sale` cek jurnal manual (C2.8–C2.9), `DISBURSE_ELECTRO`
   (C4.1), sinkronisasi audit reset PHP/SQL (C7.1), urutan `post_fund_journal` (B1).
4. **Database**: jangan gunakan `complete_db.sql`; siapkan panduan migrate bertahap + guard
   idempotensi; perbaiki ketergantungan tabel dasar `user`/`m_menu` (B5, B6).
5. **Dokumentasi/operasional**: dokumentasikan urutan go-live (saldo awal stok COA/barang sebelum
   transaksi), arti `closed_through`, dan perilaku laporan per unit (C3.3, C3.5, B2, C6.2).
