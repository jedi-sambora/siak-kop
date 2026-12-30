# 01 — Fondasi & Arsitektur

## 1. Tujuan & Alur Bisnis Singkat

Modul fondasi bukan modul bisnis, melainkan lapisan bersama yang dipakai seluruh aplikasi:

- Menyediakan koneksi database ADOdb (mysqli), helper query, transaksi, audit, dan penomoran dokumen.
- Menyediakan sesi PHP yang aman dasar (cookie httponly/samesite, regenerasi sesi saat login, CSRF token).
- Menyediakan RBAC berbasis fitur + override per pengguna.
- Menyediakan konfigurasi modul/menu SPA (`config/modules.php`) dan shell HTML (`public/index.php`).
- Menyediakan API metadata modul (`public/api.php`) dan penyaji aset statis (`public/asset.php`).

Alur: setiap request PHP memuat `config/bootstrap.php` → `web_session()` → cek `current_user()`
→ cek izin modul/fitur → operasi domain → balas JSON (`json_reply`) atau redirect (login/reset).

## 2. Struktur File & Endpoint

### File inti

| File | Peran |
|------|-------|
| `config/bootstrap.php` | `e()`, `db()`, `query()`, `audit()`, `db_transaction()`, `next_document_number()`, `web_session()`, `csrf_valid()`, `current_user()`, `user_identity()`, `feature_access()`, `feature_allows()`, `master_allows()`, `module_allows()`, `role_labels()`, `role_allows()`, `json_reply()`, `access_schema_ready()` |
| `config/modules.php` | Array `$modules` (definisi modul, deskripsi, ikon, daftar role legacy, section master); memuat `m_menu` aktif, mapping kode menu → key modul, normalisasi ikon, menambah modul `users` bila RBAC siap |
| `public/index.php` | Shell SPA: cek sesi, muat modul, render sidebar dari menu yang diizinkan, muat CSS/JS (FontAwesome, Kendo untuk modul tertentu), dialog preview jurnal |
| `public/app.js` | Router hash SPA: memuat metadata modul dari `api.php`, memanggil renderer modul, menangani menu mobile dan status aksesibilitas |
| `public/api.php` | `GET ?module=<key>` → metadata modul (judul, deskripsi, ikon, `sections` untuk master; dashboard menambahkan `bookYear` dan `links` modul yang boleh diakses). Tanpa `module`, memilih modul pertama yang diizinkan |
| `public/asset.php` | Menyajikan aset whitelist dari `/var/www/html/library/` lewat `PATH_INFO`: FontAwesome, jQuery, Kendo UI |
| `public/login.php`, `public/login.js` | Halaman/form login + toggle tampil password |
| `public/logout.php` | POST logout + audit + hapus sesi/kuki |
| `public/reset_tr.php` | Halaman reset transaksi go-live (lihat 02) |
| `public/*-export.php`, `config/xlsx-export.php` | Helper pembuatan XLSX berbasis `ZipArchive` dan file temp |

### Endpoint fondasi

| Metode | URL | Auth | Fungsi |
|--------|-----|------|--------|
| GET | `index.php` | sesi | Shell SPA; redirect 303 ke `login.php` bila belum login |
| GET | `api.php?module=<key>` | sesi | Metadata modul; 401/403/404/503 |
| GET | `asset.php/<path>` | publik | Aset statis whitelist (`/fa/...`, `/kendo/...`); 404 bila tidak dikenal |
| GET/POST | `login.php` | publik | Form login (POST + CSRF) |
| POST | `logout.php` | sesi + CSRF | Logout, audit `LOGOUT`, hancurkan sesi |
| GET/POST | `reset_tr.php` | sesi + role khusus | Reset transaksi go-live (lihat 02) |

Tidak ada endpoint health check / migrasi otomatis. Skema database diterapkan manual lewat file SQL.

## 3. Tabel Database & Relasi

### `app_settings`
- **Peran**: master pengaturan key-value.
- **Kolom**: `setting_key VARCHAR(48)` **PK**, `setting_value VARCHAR(255) NOT NULL`.
- **Data awal (002)**: `cooperative_name` = `Kopkar Domusindo Perdana`, `book_year` = `2026`,
  `ppn_percent` = `11`, `hpp_percent` = `80`. Migrasi 007 menambah `user_access_ready` = `1`.
- **Operasi kode**: `SELECT setting_value` untuk `book_year`, `ppn_percent`; `FOR UPDATE` pada
  `book_year` di transaksi jurnal manual, RAK, USP, reset; `INSERT ... ON DUPLICATE KEY UPDATE`
  hanya di migrasi/impor.

### `audit_log`
- **Peran**: log aktivitas pengguna.
- **Kolom**: `id BIGINT UNSIGNED AUTO_INCREMENT` **PK**, `user_id INT UNSIGNED NOT NULL` **FK → `user.id_user`**,
  `action_code VARCHAR(40) NOT NULL`, `reference_id VARCHAR(80) NOT NULL`,
  `created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP`.
- **Operasi kode**: `INSERT` via `audit()` di hampir semua aksi tulis; `SELECT` untuk filter reset
  go-live (`action_code` transaksi); `DELETE` khusus reset transaksi (hanya kode transaksi tertentu).
- **Kode aksi yang dipakai kode** (contoh): `LOGIN`, `LOGOUT`, `COA_CREATE/UPDATE`,
  `SUPPLIER_CREATE/UPDATE`, `MEMBER_CREATE/UPDATE`, `MEMBER_STATUS_CREATE/UPDATE`,
  `CUSTOMER_CREATE/UPDATE`, `ITEM_CREATE/UPDATE/DELETE`, `ITEM_UNIT_CREATE/UPDATE`,
  `BUSINESS_UNIT_CREATE/UPDATE`, `USER_CREATE/UPDATE/DELETE`, `PO_CREATE/UPDATE/CANCEL/RECEIVE`,
  `DIRECT_RECEIVE`, `PO_RETURN`, `PO_INVOICE`, `PO_PAYMENT`, `PO_CLOSE_ZERO`,
  `POS_SALE/UPDATE/DELETE/PAYMENT_DELETE/COA_EDIT/COA_RESET/HPP_UPDATE/PPN_ROUND/AR/QRIS`,
  `USP_OPENING`, `USP_TRANSACTION`, `USP_TYPE_CREATE/UPDATE`, `USP_QRIS`, `RAK`,
  `MANUAL_JOURNAL`, `STOCK_OPENING`, `STOCK_CLOSING`, `GO_LIVE_RESET`.

### `document_sequences`
- **Peran**: counter nomor dokumen.
- **Kolom**: `series VARCHAR(16) NOT NULL`, `book_year SMALLINT UNSIGNED NOT NULL`,
  `current_value BIGINT UNSIGNED NOT NULL`, **PK komposit (`series`, `book_year`)**.
- **Operasi kode**: `next_document_number()` melakukan
  `INSERT ... VALUES (?, ?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE current_value = LAST_INSERT_ID(current_value + 1)`
  lalu `SELECT LAST_INSERT_ID()`. `DELETE` seluruh baris saat reset transaksi.

### Tabel RBAC (ringkas, detail di 02)
- `access_features(code PK, label, sort_order)`
- `role_feature_access(role_code, feature_code)` PK komposit, FK `feature_code` → `access_features.code`
- `user_access_profiles(user_id PK FK → user ON DELETE CASCADE, active, revision, deleted_at)` (008)
- `user_feature_access(user_id, feature_code)` PK komposit, FK ke `user` dan `access_features`

### Tabel lain yang disentuh bootstrap secara tidak langsung
`user` (tabel existing di luar migrasi; tidak dibuat oleh migrasi 001–033), `m_menu` (existing,
dibaca `modules.php`), dan semua tabel transaksi lewat modul masing-masing.

## 4. Aturan Validasi & Logika Khusus

### Koneksi & query
- `db()` static singleton; gagal koneksi → `RuntimeException('Koneksi database gagal.')`;
  `SET NAMES utf8mb4` gagal → `RuntimeException`.
- `query()` tidak mengembalikan error detail; semua kegagalan menjadi `RuntimeException`.
- Nilai bind dikirim sebagai array; tidak ada interpolasi input pengguna ke SQL (identitas tabel/kolom
  selalu string literal kode).

### Transaksi
- `db_transaction()` tidak mendukung nested transaction eksplisit; pemanggilan di dalam transaksi
  lain akan memakai transaksi ADOdb yang sama/dapat saling memengaruhi. Sebagian besar fungsi domain
  memanggil `db_transaction` sekali di level atas.
- Exception non-`Exception` (`Error`, `TypeError`) tidak tertangkap; transaksi dapat menggantung.

### Penomoran
- Validasi seri/tahun/bulan sebelum menyentuh DB.
- Hasil bulanan `SERIES-YYYYMM-NNNN`; bila nomor > 9999 → `DomainException` sebelum `INSERT`?
  Catatan: pengecekan `> 9999` dilakukan **setelah** sequence dinaikkan (di dalam `next_document_number`
  setelah query `LAST_INSERT_ID`), jadi bila gagal transaksi perlu di-rollback oleh pemanggil
  (biasanya berada di `db_transaction`).
- Semua pemanggil saat ini menyertakan bulan.

### Sesi & keamanan
- `web_session()`:
  - `session.use_strict_mode=1`, `use_only_cookies=1`, nama sesi `SIAKKOP`.
  - Cookie `path` = direktori skrip aktif (mis. `/siak-kop/public/`), `secure` hanya bila HTTPS,
    `httponly=true`, `samesite=Lax`.
  - Header: `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`,
    `Referrer-Policy: same-origin`, CSP `default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'`.
  - CSRF token 32 byte hex acak di `$_SESSION['csrf']`, divalidasi `hash_equals` pada semua POST.
- Login sukses: `session_regenerate_id(true)`, hapus `$_SESSION['csrf']` (token baru dibuat pada
  request berikutnya oleh `web_session()`).
- Tidak ada idle timeout / absolute timeout sesi.
- `current_user()` memverifikasi user masih ada dan `active`; bila nonaktif/terhapus, sesi dihapus
  dan dianggap belum login.

### RBAC
- Bila `access_schema_ready()` false, `user_identity()['access'] = null`; semua `feature_allows`
  fallback ke `role_allows($role_code, $legacyRoles)` dari `config/modules.php`.
- Bila siap, `access` selalu array map semua fitur (true/false).
- `master_allows($user, $modules, $section)` membutuhkan section terdaftar di `$modules['master'][4]`.
- `modules.php` hanya memuat modul yang kodenya ada di `m_menu` aktif dan terdaftar di `$menuRoutes`;
  menu dengan kode lain diabaikan. Modul `users` tidak membaca `m_menu`.

### Router SPA
- `public/app.js`:
  - route default/hash: `#<key>`; query string setelah `?` diteruskan ke `renderJournal(body, params)`
    (dipakai untuk `view=ledger` dari tautan).
  - route khusus `#pembelian/penerimaan-tanpa-po` memakai metadata modul `pembelian` dan merender
    `renderDirectGoodsReceipts(body)`.
  - `#users` → `renderUsers`; `#master` → `renderMasterData(body, data.sections)`;
    modul lain sesuai key.
  - 401 dari `api.php` → redirect `login.php`.
  - Semua `fetch` endpoint lain juga menangani 401 dengan redirect `login.php` (pola berulang di tiap JS).
- `public/index.php` hanya memuat CSS Kendo bila user punya akses ke modul yang memerlukannya
  (`users.manage`, pembelian, pos, usp, jurnal, neraca-saldo, laporan, aging). Semua file JS modul
  tetap dimuat untuk semua user; akses sebenarnya dicek endpoint.

### Ekspor XLSX
- `xlsx_export_sheets($sheets)` membuat file temp per sheet, menulis XML worksheet, menambahkan ke
  `ZipArchive`, lalu merakit workbook minimal (tanpa sharedStrings; string inline).
- Sel teks di-escape `xlsx_export_text()` (`ENT_XML1 | ENT_QUOTES`); sel angka hanya untuk nilai
  numerik tervalidasi. Formula ditulis eksplisit pada beberapa ekspor (mis. TOTAL `SUM`).
- Bila ekstensi `ZipArchive` tidak ada → `RuntimeException('Ekstensi ZIP belum aktif.')` (503 atau
  error 500 bila tidak tertangkap). `coa.php` memeriksa lebih awal.
- File temp dihapus di blok `finally` setelah `readfile`; bila header gagal dikirim, file tetap
  dihapus.

### Header & aset
- `asset.php` mengabaikan query/path di luar whitelist dan membaca dari `../library/` (di luar proyek).
- Cache aset `public, max-age=86400`; `nosniff`.

## 5. Ketergantungan

- **Dibutuhkan oleh seluruh modul**: `bootstrap.php` (semua endpoint dan CLI), `modules.php`
  (semua endpoint yang memeriksa hak akses modul), `web_session()`/`current_user()`.
- **Bergantung pada tabel existing**: `user`, `m_menu` (tidak dibuat migrasi 001–033; harus ada dari
  database awal sesuai `INSTALL.txt`).
- **Bergantung pada library eksternal** di `/var/www/html/library`: ADOdb5, FontAwesome, jQuery,
  Kendo UI (dimuat `asset.php`).
- **Bergantung pada ekstensi PHP**: `mysqli` (wajib), `ZipArchive` (wajib untuk semua ekspor XLSX),
  `openssl`/`random_bytes` (CSRF).
- **Config environment**: `SIAK_DB_*`, `SIAK_GO_LIVE_RESET_DB` (khusus reset).

## Catatan Penting

- **Handler error hanya `Exception`** di `db_transaction()` dan semua endpoint; `Error`/`TypeError`
  PHP 8 tidak memicu rollback/`json_reply`, berpotensi 500 mentah dan transaksi terbuka.
- **`display_errors` tidak dimatikan** di bootstrap; baru 10 endpoint yang memasang `$ADODB_OUTP`
  untuk mengalihkan diagnosa ADOdb ke `error_log` (`aging`, `business-units`,
  `direct-goods-receipts`, `financial-statements`, `journal`, `pos`, `purchase-orders`,
  `settlement`, `trial-balance`, `usp`). Endpoint lain (`api`, `asset`, `coa`, `customers`,
  `index`, `items`, `login`, `logout`, `members`, `pos-coa-grid`, `reset_tr`, `suppliers`,
  `users`) dapat membocorkan SQL/error mentah ke respons HTTP 200 sehingga JSON rusak.
- **Tidak ada idle/absolute timeout sesi**; cookie `Secure` hanya aktif di HTTPS.
- **Default kredensial DB** `root` tanpa password bila env tidak diset — hanya aman untuk lokal.
- **Tidak ada `.htaccess`**; bila DocumentRoot mengarah ke root proyek (bukan `public/`), file
  `config/`, `database/`, `note/`, dump SQL, `.git/`, dan `../library/adodb5/t*.php` bisa terekspos.
  `public/index.php` juga memuat semua JS modul untuk semua role (hanya kosmetik, bukan kontrol akses).
- **`e()` tidak type-safe** untuk `null`/array pada PHP 8.1+ (warning); pemanggil saat ini umumnya
  memberi string.
- **`api.php` menelan exception** tanpa `error_log` (hanya 503 generik).
- **`document_sequences` naik sebelum cek > 9999**; kegagalan setelah increment mengandalkan rollback transaksi.
- **`journal_postings` view** (021/025) memberi `unit_code` NULL untuk `source_type` baru yang tidak
  dipetakan `business_unit_code`-nya; lihat 09.
- Temuan keamanan lengkap ada di `note/tinjauan-keamanan.md`, tetapi beberapa temuan di file itu
  sudah usang (mis. klaim POS tidak menulis `pos_sale_lines` padahal kode sekarang sudah menulis).
