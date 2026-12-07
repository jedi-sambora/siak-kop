# Tinjauan Keamanan & Kualitas Kode SIAK-KOP

Tanggal tinjauan: 6 Desember 2026
Cakupan: autentikasi/sesi, query DB & integritas transaksi, output/file/konfigurasi.
Status: hanya baca — tidak ada file aplikasi yang diubah.

---

## Kritis

### 1. Tidak ada `.htaccess` — seluruh tree bisa terbuka lewat web
Nol file `.htaccess` di proyek. `INSTALL.txt:34` menyuruh DocumentRoot ke `public/`,
tapi `reset_tr.php` di root justru dibuat untuk kasus XAMPP di mana root ikut
tersaji. Bila docroot = root proyek, ini bisa diunduh publik: `.git/`,
`db_saik.sql`, `note/*.sql`, `config/*.php`, `database/*.sql`,
`lib/adodb5/t*.php`, `carareset*.txt`.

- Risiko: **Tinggi**
- Perbaikan: paksa DocumentRoot/Alias ke `public/`, atau `.htaccess` deny-all
  untuk `.git`, `note/`, `lib/`, `bin/`, `config/`, `database/`.

### 2. Dump database berisi hash password user ada di repo & ter-commit
`db_saik.sql:615,623`, `note/db_siak.sql:616,624`,
`note/dump-db_siak-202612031525.sql:1000` — INSERT tabel `user` dengan bcrypt
admin/operator. Remote `github.com/jedi-sambora/siak-kop`. Kalau repo pernah
publik, hash sudah ada di history.

- Risiko: **Tinggi**
- Perbaikan: hapus dump dari tree & history (`git filter-repo`), rotasi semua
  password yang pernah ter-ekspor, pindahkan backup ke luar repo/docroot,
  tambahkan pola `*.sql` (kecuali `database/`) ke `.gitignore`.

### 3. Kredensial hardcoded di skrip uji ADOdb
`lib/adodb5/t.php:8-9` (`root`/`C0yote71`), `t6.php`, `t-pgsql.php` (ada `eval`).
File uji ini ikut terbundel dan bisa dieksekusi via web kalau `lib/` tersaji.

- Risiko: **Tinggi** bila `lib/` terekspos
- Perbaikan: hapus `t*.php`/`test*.php` dari distribusi; pindahkan ADOdb ke
  `vendor/` di luar docroot; jangan pernah hardcode password.

### 4. Penjualan POS tidak pernah menulis rincian & mutasi stok
`config/pos.php:135` hanya `INSERT INTO pos_sales` — grep seluruh kode: **tidak
ada satu pun `INSERT INTO pos_sale_lines`**. Tapi jurnal POS mengkredit
Persediaan `110017` (`config/pos.php:157`), sementara `inventory_movements`
hanya ditulis BAPB/retur (`config/goods-receipts.php:75-78`,
`config/supplier-invoices.php:81-85`).

Dampak: saldo buku besar stok selisih permanen dari rekap stok, tidak
terdeteksi Neraca Saldo (jurnalnya tetap seimbang), struk/rincian penjualan
selalu kosong (`public/pos.php:51`), HPP tidak bisa direkonsiliasi per SKU.

- Risiko: **Tinggi**
- Perbaikan: dalam transaksi `pos_save`, tulis `pos_sale_lines` +
  `inventory_movements` (`source_type='POS'`, quantity negatif) bersamaan
  dengan jurnal. Jika POS di luar cakupan stok, jangan kredit 110017 dan
  dokumentasikan keputusannya.

### 5. Tidak ada anti-brute-force di login
`public/login.php:10-33` — tanpa rate limit/lockout/delay; kegagalan login juga
tidak dicatat ke `audit_log` (hanya LOGIN sukses di `login.php:25`). Dummy hash
(`login.php:23`) hanya menyamakan waktu verifikasi.

- Risiko: **Tinggi**
- Perbaikan: throttle per IP/username (mis. ≥5 gagal dalam 15 menit → lock),
  catat `LOGIN_FAIL` + IP/UA ke audit atau log terpisah.

---

## Sedang

### 6. Password minimal 6 karakter di web, 12 di CLI
`public/users.php:60` (`{6,}` + huruf+angka) vs `bin/create-user.php:20`
(12–72 byte). Admin bisa set `abc123` untuk akun Accounting. Tidak ada cek
password umum.

- Risiko: **Sedang**
- Perbaikan: samakan minimal 12 karakter di `users.php` dan `users.js`.

### 7. Kebocoran SQL mentah saat error
`$ADODB_OUTP` hanya di **7 dari 20** endpoint `public/` (ada: aging,
financial-statements, usp, trial-balance, settlement, pos, journal; tidak ada:
coa, members, items, customers, suppliers, users, purchase-orders, api, login,
index, reset_tr, asset). `config/bootstrap.php:20` tidak memuat
`adodb-exceptions.inc.php`, jadi prepare gagal → SQL lengkap di-echo ke
response (HTTP 200 + JSON rusak, struktur tabel terbaca klien).
Plus `display_errors` tidak pernah dimatikan di bootstrap.

- Risiko: **Sedang**
- Perbaikan: setel `$ADODB_OUTP` global sekali di `config/bootstrap.php`;
  `ini_set('display_errors','0'); ini_set('log_errors','1');`.

### 8. Tidak ada guard keseimbangan debit=kredit di level DB
`journal_lines` hanya punya CHECK per baris. Cek `SUM(debit)=SUM(credit)` hanya
di jurnal manual (`config/journal.php:196-198`); semua posting otomatis
(`config/fund-posting.php:3-18`, `config/pos.php:152-170`,
`config/supplier-invoices.php:98-113`, `config/goods-receipts.php:88-90`,
`config/supplier-payments.php:73-75`, `config/usp.php:229-244`) tanpa
pemeriksaan. Saat ini seluruh alur seimbang struktural — ini **risiko
regresi**, bukan bug aktif.

Saldo awal COA juga boleh disimpan selisih ≠ 0: `config/coa.php:39-41,54-64`
hanya menolak debit+kredit pada satu akun yang sama; `public/coa.php:31-42`
tidak menolak saat `difference` ≠ 0.

- Risiko: **Sedang**
- Perbaikan: trigger `BEFORE INSERT` pada `journal_lines` (atau assert di
  semua jalur posting); tolak simpan saldo awal saat `difference !== '0.00'`.

### 9. Race condition: limit kredit POS & tahun buku
- Limit kredit: `config/pos.php:143-144` `FOR UPDATE` pada `pos_receivables`
  yang belum punya baris → gap lock saling kompatibel, dua kasir bisa lolos
  bersamaan dan total piutang melebihi `credit_limit`. Kunci baris `customers`
  sudah ada di `config/pos.php:123-124` — pindahkan pemeriksaan limit setelah
  lock itu.
- Tahun buku: dikunci hanya di jurnal/settlement/usp
  (`config/journal.php:185`, `settlement.php:127`, `usp.php:108`); jalur
  POS/PO/BAPB/invoice/pelunasan hanya membaca (`config/pos.php:121`,
  `pos-bills.php:23`, `goods-receipts.php:49`, `supplier-invoices.php:27`,
  `supplier-payments.php:39`) → jurnal bisa masuk tahun yang sudah ditutup.

- Risiko: **Sedang**
- Perbaikan: `SELECT ... FROM app_settings WHERE setting_key='book_year' FOR
  UPDATE` sebagai langkah pertama setiap `db_transaction` yang memposting.

### 10. Sesi & koneksi database
- Tidak ada idle/absolute timeout sesi (`config/bootstrap.php:92-112`) —
  terminal yang ditinggal tetap login (relevan untuk kasir/teller).
- Cookie `Secure` hanya saat HTTPS (`bootstrap.php:96-102`); deploy HTTP LAN
  mengirim cookie sesi tanpa perlindungan transit.
- Default DB `root` tanpa password (`bootstrap.php:28-29`) bila env lupa di-set.

- Risiko: **Sedang**
- Perbaikan: timestamp aktivitas → logout idle 15–30 menit; wajibkan HTTPS di
  produksi (redirect + HSTS); user DB khusus dengan hak minimum, gagal start
  bila `SIAK_DB_PASSWORD` tidak diset di produksi.

### 11. `catch (Exception)` bukan `Throwable`
`db_transaction` (`config/bootstrap.php:58-64`) dan semua endpoint (`coa.php:76`,
`customers.php:78`, `users.php:107`, `api.php:48`, `login.php:35`, dst.) hanya
`catch (Exception)` → `Error`/`TypeError` PHP 8 membuat transaksi menggantung
(FailTrans tidak dipanggil) dan fatal 500 tanpa pesan terkontrol.
`public/api.php:48` juga menelan seluruh error tanpa `error_log`.

- Risiko: **Sedang**
- Perbaikan: `catch (Throwable $t)` di `db_transaction` + catch terakhir tiap
  endpoint; tambahkan `error_log` di `api.php`.

---

## Rendah (kualitas / higiene)

| # | Temuan | Lokasi |
|---|--------|--------|
| 12 | Duplikasi boilerplate endpoint (auth+CSRF+catch) di ±14 file; blok ekspor identik di 8 file | `public/*.php` |
| 13 | Fungsi raksasa: `financial_statement_report` ~119 baris, `po_post_invoice` 116, `aging_report` 107; `purchase-orders.js` 895 baris | `config/*.php` |
| 14 | Header keamanan kurang: tanpa `X-Frame-Options`, HSTS, `Permissions-Policy` (CSP `frame-ancestors` sudah ada) | `bootstrap.php:105-108` |
| 15 | ADOdb v5.22.7 (2023) usang; dev deps/phpunit ikut terbundel | `lib/adodb5/` |
| 16 | File sampah ter-commit: `.DS_Store`, `.~lock.Kertas_Kerja_...xlsx#` | root & `lib/` |
| 17 | Semua JS modul dimuat untuk semua role tanpa cek hak akses | `public/index.php:38-55` |
| 18 | `e()` tidak type-safe (null/array → warning PHP 8.1+) | `bootstrap.php:215-218` |
| 19 | Logging error tidak konsisten (hanya kelas+kode, `api.php` tanpa log sama sekali) | berbagai endpoint |
| 20 | `journal_postings` CASE tanpa `ELSE` → `unit_code` NULL untuk `source_type` baru, baris hilang dari filter unit | view `journal_postings` |

---

## Yang sudah bagus (verifikasi)

- **Tidak ada SQL injection** — semua query lewat prepared statement `?` via
  `query($sql, $params)` (`config/bootstrap.php:39-47`); tidak ada konkatenasi
  `$_GET`/`$_POST` ke SQL; identifier selalu dari whitelist hardcoded.
- **XSS aman** — semua output PHP memakai `e()`; tabel data JS memakai
  `textContent`/`insertCell`; ekspor XLSX meng-escape (`ENT_XML1|ENT_QUOTES`)
  dan formula hanya untuk angka tervalidasi.
- **CSRF** — `csrf_valid()` + `hash_equals` di semua endpoint POST.
- **Autentikasi** — bcrypt `password_hash` + `password_verify`, dummy hash
  anti-timing, `session_regenerate_id(true)` saat login,
  `session.use_strict_mode`, cookie httponly + samesite=Lax.
- **Otorisasi** — `current_user()` + `feature_allows()` konsisten per endpoint;
  `users.manage` wajib; role tidak bisa diubah via web; soft-delete + revision
  lock + audit pada manajemen user.
- **Asset** — `public/asset.php:3-16` whitelist `PATH_INFO` (aman path traversal).
- **Tidak ada** upload, LFI/RFI, SSRF, `unserialize`/`eval`/`exec` di kode
  aplikasi; `bin/*` dijaga `PHP_SAPI !== 'cli'`; parser XLSX anti-XXE.
- **Transaksi** — idempotency `UNIQUE request_key` + `UNIQUE(source_type,
  source_number)` + `UNIQUE document_number`; `next_document_number` atomik
  (`bootstrap.php:70-90`); optimistic lock `revision` pada master.
- **Reset go-live** — env + role + CSRF + frasa konfirmasi + re-entry password
  (`public/reset_tr.php:23-50`) dengan cek FK/trigger.

---

## Prioritas perbaikan

1. Docroot `public/` + deny `.git`/`note`/`lib`/`config`/`database` (atau `.htaccess`).
2. Hapus dump SQL dari repo & history + rotasi password + `.gitignore`.
3. Tulis `pos_sale_lines` + `inventory_movements` di transaksi POS.
4. Anti-brute-force login + audit `LOGIN_FAIL`; password min. 12 karakter.
5. `$ADODB_OUTP` global di bootstrap + `display_errors=Off` + `catch (Throwable)`.
6. Idle timeout sesi + wajibkan HTTPS; user DB non-root.
7. Trigger/asser keseimbangan debit=kredit + kunci tahun buku di semua jalur posting.
