# 02 — Autentikasi, Pengguna & Reset Transaksi

## 1. Tujuan & Alur Bisnis Singkat

- **Autentikasi**: pengguna masuk dengan username/password, sesi PHP menyimpan `user_id`.
  Akun nonaktif/terhapus Tidak bisa login dan sesi yang sudah ada dibatalkan.
- **Manajemen pengguna**: admin dengan fitur `users.manage` membuat/mengubah/menghapus (soft delete)
  akun serta mengatur hak akses per fitur secara eksplisit. Role tidak diubah lewat UI web.
- **Reset transaksi go-live**: hanya tersedia untuk persiapan go-live, dijaga env
  `SIAK_GO_LIVE_RESET_DB`, role Accounting + hak pengelolaan pengguna, CSRF, frasa konfirmasi,
  checkbox backup, dan verifikasi ulang password. Menghapus seluruh transaksi semua tahun buku tetapi
  mempertahankan master, COA/saldo awal, saldo awal pinjaman USP, pengguna, dan audit non-transaksi.

## 2. Struktur File & Endpoint

### File
| File | Isi |
|------|-----|
| `public/login.php` | Form login + proses POST; halaman HTML |
| `public/login.js` | Toggle visibilitas password |
| `public/logout.php` | POST logout |
| `public/index.php` | Cek sesi, shell aplikasi |
| `config/bootstrap.php` | `web_session`, `csrf_valid`, `current_user`, `user_identity`, `feature_access`, `feature_allows`, `access_schema_ready`, `role_labels` |
| `public/users.php` | Endpoint JSON manajemen pengguna |
| `config/user-management.php` | `lock_user_administration`, `lock_user_revision`, `delete_user_account` |
| `public/users.js` | UI daftar/form pengguna + matriks fitur |
| `public/reset_tr.php` | UI + aksi reset transaksi |
| `config/go-live-reset.php` | Scope tabel, validasi target/skema, hitung baris, eksekusi reset |
| `bin/create-user.php` | CLI pembuatan user (password dari stdin, 12–72 byte) |
| `bin/clear-transactions-for-go-live.sql` | Prosedur SQL alternatif reset (dengan scope berbeda di filter audit) |

### Endpoint
| Metode | URL | Auth | Keterangan |
|--------|-----|------|-----------|
| GET | `login.php` | publik | Bila sudah login → 303 `index.php`; selain itu form |
| POST | `login.php` | publik + CSRF | Validasi username/password; sukses → audit `LOGIN`, regenerasi sesi, 303 `index.php`; gagal → pesan generik; error → 503 |
| POST | `logout.php` | sesi + CSRF | Audit `LOGOUT` (gagal diabaikan), hapus sesi + cookie, 303 `login.php` |
| GET | `users.php` | `users.manage` | `{users, features, actor}`; `users` hanya yang `deleted_at IS NULL`; `access` per fitur; `revision` dari profil |
| POST | `users.php` | `users.manage` + CSRF | `action=delete` + `id`,`revision` → soft delete; selain itu simpan (tambah bila `id` kosong, update bila `id` ada) |
| GET | `reset_tr.php` | sesi + `go_live_reset_allowed` | Pratinjau jumlah baris per tabel (bila env reset diset); 403 bila tidak berhak |
| POST | `reset_tr.php` | sesi + hak reset + CSRF + env | Field `backup_ready=1`, `confirmation=HAPUS_TRANSAKSI`, `password`, `csrf`; sukses → 303 kembali + pesan sukses; 422 domain; 503 error |

## 3. Tabel Database & Relasi

### `user` (tabel existing, tidak dibuat migrasi 001–033)
- Kolom: `id_user INT UNSIGNED AUTO_INCREMENT` **PK**, `username VARCHAR(64)` UNIQUE,
  `nama_user VARCHAR(120)`, `password_hash VARCHAR(255)` (bcrypt), `role VARCHAR(20)` default
  `'operator'`.
- Relasi: direferensikan `audit_log.user_id`, `goods_receipts.received_by`,
  `supplier_invoices.recorded_by`, `supplier_payments.recorded_by`, `pos_sales.recorded_by`,
  `pos_bill_payments.recorded_by`, `usp_transactions.recorded_by`, `usp_qris_settlements.recorded_by`,
  `fund_transfers.recorded_by`, `manual_journals.recorded_by`, `inventory_stock_periods.recorded_by`.
- Operasi: `SELECT` login/user_identity/users list; `INSERT` akun baru (role selalu `'OPERATOR'`);
  `UPDATE` username/nama/password (COALESCE agar kosong = tidak ganti); tidak ada `DELETE` fisik
  (soft delete lewat profil).

### `access_features`
- `code VARCHAR(40)` **PK**, `label VARCHAR(120)`, `sort_order SMALLINT UNSIGNED`.
- Seed 007: 14 fitur; 025 menambah `master.unit_usaha`; 022 mengubah label `laporan` menjadi
  `Neraca Laba Rugi`; 026 mengubah label `pos` menjadi `Transaksi Toko`.
- Operasi: `SELECT` daftar fitur; lock baris `users.manage` (`SELECT code ... FOR UPDATE`) saat
  transaksi manajemen pengguna.

### `role_feature_access`
- `role_code VARCHAR(20)`, `feature_code VARCHAR(40)` **PK komposit**;
  **FK `feature_code` → `access_features.code`**.
- Operasi: dibaca `feature_access` untuk default role; diisi migrasi 007 + 025.

### `user_access_profiles`
- `user_id INT UNSIGNED` **PK**, **FK → `user.id_user` ON DELETE CASCADE**;
  `active TINYINT UNSIGNED DEFAULT 1`; `revision INT UNSIGNED DEFAULT 1`;
  `deleted_at DATETIME NULL` (migrasi 008).
- Operasi: `SELECT` status/revision; `INSERT ... ON DUPLICATE KEY UPDATE` saat simpan pengguna
  (`active`, `revision + 1`) dan saat soft delete (`active=0`, `deleted_at=NOW`, `revision+1`).
- User tanpa baris profil dianggap aktif (`COALESCE(p.active, 1)`) dan revision 0.

### `user_feature_access`
- `user_id INT UNSIGNED`, `feature_code VARCHAR(40)` **PK komposit**;
  **FK `user_id` → `user.id_user` ON DELETE CASCADE**, **FK `feature_code` → `access_features.code`**.
- Operasi: dibaca `feature_access` (override); disimpan penuh (semua kode fitur) saat admin
  menyimpan pengguna lain; tidak diubah saat pengguna menyimpan dirinya sendiri; tidak dibersihkan
  saat soft delete (namun akun nonaktif tidak bisa login).

### `audit_log`
- Dipakai untuk `LOGIN`, `LOGOUT`, `USER_CREATE`, `USER_UPDATE`, `USER_DELETE`, `GO_LIVE_RESET`.
- Lihat juga 01 untuk skema.

### Tabel transaksi yang dihapus reset go-live (scope `go_live_reset_filters()`)
Urutan aman terhadap FK:
`supplier_payments`, `supplier_invoices`, `purchase_returns`, `goods_receipts`,
`purchase_order_lines`, `purchase_orders`, `direct_goods_receipt_lines`, `direct_goods_receipts`,
`pos_bill_payments`, `pos_receivables`, `pos_qris_queue`, `pos_sale_lines`, `pos_sales`,
`usp_qris_settlements`, `usp_transactions`, `fund_transfers`, `manual_journals`,
`inventory_movements`, `inventory_stock_balances`, `inventory_stock_periods`,
`journal_lines`, `journal_entries`, `document_sequences`, `audit_log` (hanya kode aksi transaksi).

Tidak dihapus: `user`, `m_menu`, `app_settings`, `business_units`, `coa_accounts`,
`coa_opening_balances`, `usp_loan_openings`, `access_features`, `role_feature_access`,
`user_access_profiles`, `user_feature_access`, semua master, `audit_log` non-transaksi.

## 4. Aturan Validasi & Logika Khusus

### Login
- Username regex `[a-zA-Z0-9._-]{3,64}`; password panjang ≤ 72 byte, tidak mengandung NUL.
- Query: `SELECT u.id_user, u.password_hash FROM user u LEFT JOIN user_access_profiles p ...`
  dengan filter `COALESCE(p.active,1)=1` bila skema RBAC siap. User soft-deleted tidak dapat login.
- Verifikasi `password_verify`; bila username tidak ada, verifikasi terhadap dummy hash bcrypt
  (`$2y$10$KC4UG7l...`) untuk menyamakan waktu. Pesan gagal selalu sama:
  `Nama pengguna atau kata sandi salah.`
- Tidak ada rate limit/lockout dan tidak ada audit untuk login gagal.
- Sukses: `audit(id,'LOGIN',id)`, `session_regenerate_id(true)`, `unset($_SESSION['csrf'])`,
  simpan `user_id`; CSRF baru dibuat pada request berikutnya.

### Logout
- Hanya POST + CSRF; hapus `$_SESSION`, cookie sesi dengan masa lalu, `session_destroy()`.

### Identitas & hak akses
- `user_identity($id)`: ambil `username`, `nama_user`, `role`, `active`; role di-uppercase,
  `ADMIN` → `ACCOUNTING`; label dari `role_labels()`; `role_code` fallback `OPERATOR`;
  `access` = map fitur bila skema siap.
- `feature_access`: default role `r.feature_code IS NOT NULL`; override `u.allowed` bila baris
  ada. Map berisi semua fitur.
- `master_allows` / `module_allows` dijelaskan di 01.

### Simpan pengguna (`users.php`)
- Field: `id`, `revision`, `username`, `name`, `password`, `active` (`'0'|'1'`), `features[]`.
- Validasi:
  - `id` (bila ada) regex `[1-9][0-9]{0,9}`, `revision` digit.
  - `username` regex `[a-zA-Z0-9._-]{3,64}`; `name` 1–120 karakter non-kontrol.
  - `password`: untuk akun baru wajib; untuk update opsional (kosong = tidak ganti). Aturan web:
    panjang 6–72 byte, tanpa NUL, minimal satu huruf dan satu angka
    (`(?=.*[A-Za-z])(?=.*[0-9]).{6,}`), di-hash `password_hash(..., PASSWORD_DEFAULT)`.
  - `features` harus array dan setiap elemen string yang ada di katalog fitur aktor.
- Transaksi:
  1. `lock_user_administration($actorId)`: lock baris `access_features` `users.manage` `FOR UPDATE`,
     muat ulang identitas aktor, tolak bila aktor nonaktif atau kehilangan `users.manage`.
  2. Validasi fitur terhadap katalog aktor (`$current['access']`).
  3. Bila update: `lock_user_revision($id,$revision)` — lock user + profil; tolak bila tidak ada,
     `deleted_at` terisi, atau revision beda (`DomainException`).
  4. Cek duplikat username (`FOR UPDATE`), tolak bila milik user lain.
  5. Insert user baru (role literal `'OPERATOR'`, hash password) atau update username/name/hash.
     Untuk akun baru, `password_hash` harus ada (divalidasi di atas).
  6. Upsert profil: `active` = 1 untuk diri sendiri (tidak bisa menonaktifkan diri), selain itu
     nilai input; revision + 1 saat sudah ada.
  7. Bila bukan diri sendiri: tulis `user_feature_access` untuk **semua** fitur katalog
     (`allowed = 1` bila ada di daftar, `0` bila tidak) dengan upsert.
  8. Audit `USER_CREATE` (id kosong) atau `USER_UPDATE` (`id`).
- Catatan: role kolom `user.role` selalu `'OPERATOR'` untuk akun baru; efektivitas hak sepenuhnya
  dari `user_feature_access`. Akun lama ber-role non-OPERATOR tetap dibaca role-nya untuk default
  `feature_access` tetapi overwrite per fitur dari penyimpanan admin.

### Hapus pengguna
- `delete_user_account`: tolak bila `id == actorId`; transaksi lock administrasi + lock revisi;
  upsert profil `active=0`, `deleted_at=NOW`, `revision+1`; audit `USER_DELETE`.
- Tidak menghapus baris `user` atau `user_feature_access`; username tetap terpakai (unique).

### Reset transaksi go-live
- Aktivasi: env `SIAK_GO_LIVE_RESET_DB` harus berisi nama database target (sama dengan
  `SELECT DATABASE()`); pemeriksaan target juga memastikan `@@SESSION.foreign_key_checks = 1`.
- Otorisasi `go_live_reset_allowed`: `role_code === 'ACCOUNTING'` dan (tanpa map fitur → role mentah
  `ADMIN`; dengan map → `feature_allows('users.manage')`).
- Halaman GET selalu tersedia untuk user berhak; bila env kosong, tampil pesan nonaktif dan tidak
  menjalankan query target.
- POST memerlukan:
  - env aktif, CSRF valid;
  - `backup_ready === '1'`;
  - `confirmation === 'HAPUS_TRANSAKSI'`;
  - `password` diverifikasi ulang terhadap hash akun aktor (≤72 byte, tanpa NUL).
- Sebelum eksekusi:
  - `go_live_reset_check_schema`: semua tabel scope harus ada, bertipe `BASE TABLE`, engine
    `InnoDB`; tidak boleh ada FK dari luar scope yang mereferensi tabel scope, atau trigger
    `DELETE` pada tabel scope.
- Eksekusi `go_live_reset_apply`:
  - transaksi; lock `app_settings.book_year FOR UPDATE`;
  - bila total baris scope = 0 → `DomainException('Seluruh tabel transaksi sudah kosong.')`;
  - `DELETE FROM <tabel>` sesuai urutan scope (audit dibatasi `BINARY action_code IN (...)`);
  - hitung ulang, harus 0 semua; catat `GO_LIVE_RESET` reference nama database.
- Scope kode audit PHP mencakup: `PO_CREATE, PO_UPDATE, PO_CANCEL, PO_RECEIVE, DIRECT_RECEIVE,
  PO_RETURN, PO_INVOICE, PO_PAYMENT, PO_CLOSE_ZERO, POS_SALE, POS_UPDATE, POS_DELETE,
  POS_PAYMENT_DELETE, POS_COA_EDIT, POS_COA_RESET, POS_HPP_UPDATE, POS_PPN_ROUND, POS_AR, POS_QRIS,
  USP_TRANSACTION, USP_QRIS, RAK, MANUAL_JOURNAL, STOCK_OPENING, STOCK_CLOSING`.
- Password salah / konfirmasi salah → 422 pesan domain; error lain → 503 pesan generik + log.

## 5. Ketergantungan

- **Dibutuhkan semua modul**: `current_user`, `feature_allows`, `module_allows`.
- `users.php` membutuhkan tabel RBAC siap (`access_schema_ready`) tidak dicek eksplisit di endpoint
  tetapi menu `users` hanya muncul bila siap; bila tabel tidak ada, endpoint gagal 503.
- `reset_tr.php` bergantung pada seluruh daftar tabel transaksi di atas; juga harus sinkron dengan
  `bin/clear-transactions-for-go-live.sql` (dokumentasi di komentar kode) — saat ini daftar kode audit
  tidak sepenuhnya sinkron.
- `bin/create-user.php` memakai `password_hash` dan role dari `role_labels()`; password minimal 12
  byte (berbeda dari UI web 6 byte).
- `login.php` memakai `access_schema_ready`/`user_access_profiles` secara opsional.

## Catatan Penting

- **Aturan password tidak konsisten**: UI web `public/users.php` menerima minimal 6 karakter
  (huruf + angka), sedangkan `bin/create-user.php` mensyaratkan 12–72 byte. Admin dapat membuat
  password lemah lewat UI.
- **Role tersimpan selalu `'OPERATOR'`** untuk user baru dari UI; role asli tidak bisa diatur lewat
  web. Bila kelak ada kode yang membaca `user.role` mentah (mis. `po_can_cancel` yang mengecek
  `ADMIN`), user baru tidak akan pernah memenuhinya.
- **Tidak ada anti-brute-force login** dan tidak ada audit `LOGIN_FAIL`; pesan gagal generik dan
  dummy hash hanya mengurangi timing leak.
- **Tidak ada timeout sesi** (idle/absolute).
- **Username user soft-deleted tidak dapat digunakan ulang** karena baris `user` dipertahankan dan
  `username` UNIQUE; UI hanya menampilkan yang `deleted_at IS NULL`, sehingga admin bisa mendapat
  pesan "Nama pengguna sudah digunakan" untuk akun yang tidak terlihat.
- **Hapus pengguna tidak menghapus hak akses** `user_feature_access`; bila kelak ada jalur
  reaktivasi, hak lama masih tersimpan.
- **Aktor dapat mengubah username/nama/password sendiri**, tetapi `active` dan `features` diabaikan
  untuk diri sendiri (dipaksa aktif, hak tidak diubah) — meskipun field `features` tetap divalidasi.
- **`users.php` tidak memeriksa `access_schema_ready()`** secara eksplisit; tabel yang belum
  dimigrasi akan menyebabkan 503.
- **Kode audit reset tidak sinkron antara PHP dan SQL**:
  `config/go-live-reset.php` menghapus audit dengan kode `POS_UPDATE`, `POS_DELETE`,
  `POS_PAYMENT_DELETE`, `POS_COA_RESET`, `POS_HPP_UPDATE`, `POS_PPN_ROUND`; sedangkan
  `bin/clear-transactions-for-go-live.sql` tidak mencantumkan kode-kode tersebut, sehingga reset via
  SQL meninggalkan audit transaksi tersebut.
- **`reset_tr.php` menghapus saldo awal & closing stok** (`inventory_stock_periods/balances`,
  `inventory_movements`); setelah reset, saldo awal stok harus diisi ulang sebelum POS/BAPB.
  Saldo awal COA dan `usp_loan_openings` dipertahankan.
- **Reset menghapus `audit_log` hanya untuk kode transaksi**, mempertahankan audit master/login;
  karena `audit_log.user_id` FK ke `user`, user tidak boleh dihapus fisik.
- **`go_live_reset_filters()` dihitung ulang setelah env dicek**; halaman GET tidak mengecek apakah
  pengguna punya `users.manage` bila `access` null hanya ADMIN — sesuai desain.
- **Tidak ada fitur lupa password / reset password mandiri**; reset hanya lewat admin (`users.php`)
  atau CLI.
- Catatan keamanan `note/tinjauan-keamanan.md` juga menyoroti hash password di dump SQL yang
  ter-commit (lihat 11).
