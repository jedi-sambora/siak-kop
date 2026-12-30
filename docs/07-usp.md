# 07 — USP (Unit Simpan Pinjam)

## 1. Tujuan & Alur Bisnis Singkat

Modul USP mencatat transaksi simpan pinjam anggota koperasi berdasarkan **jenis transaksi**
(`usp_transaction_types`) yang menentukan aturan penjurnalan (`posting_rule`):

- **DEPOSIT** (setoran simpanan): hanya pokok, tanpa jasa; lawan akun kewajiban/ekuitas simpanan
  yang dipilih pada master jenis transaksi.
- **DISBURSE** (pencairan pinjaman): pokok pinjaman dicairkan; potongan provisi/jasa (`410066`)
  mengurangi kas yang diberikan; lawan akun `110014` (Piutang Simpan Pinjam).
- **DISBURSE_ELECTRO** (pencairan pinjaman elektronik): khusus metode `TUNAI` di unit
  `UNIT TOKO`/`UNIT USP`; lawan akun `110015`; pendapatan elektronik `410065`; kas elektro
  mengurangi akun kas toko (`110009` untuk `UNIT TOKO`) atau kas USP (`110010` untuk `UNIT USP`).
- **REPAYMENT** (angsuran pinjaman): kas masuk sebesar pokok + jasa; pokok mengurangi `110014`;
  jasa diakui sebagai pendapatan `410061`.
- **INTEREST** (bunga simpanan): dibayarkan ke anggota; jasa/bunga diakui sebagai beban
  `510074`, dipotong PPh 4(2) `210032` bila memenuhi ambang, sisanya kas keluar.

Fitur pendukung:
- **Master jenis transaksi** (CRUD lewat UI, khusus Accounting) beserta aturan jurnal dan akun
  lawan.
- **Saldo awal pinjaman per anggota per tahun buku** (`usp_loan_openings`); harus sama totalnya
  dengan saldo awal COA `110014` agar transaksi pinjaman (`DISBURSE`/`REPAYMENT`) dapat diposting.
- **Riwayat transaksi** dengan filter tanggal, ringkasan total, dan ekspor XLSX.
- **Pencairan QRIS USP** (settlement) ada di modul 08 (`usp_qris_settlements`).

## 2. Struktur File & Endpoint

### File

| File | Isi |
|------|-----|
| `config/usp.php` | Konstanta metode/aturan, validasi, riwayat, saldo awal, pengecekan pinjaman, posting jurnal, simpan transaksi |
| `config/usp-types.php` | Daftar jenis transaksi, daftar akun simpanan, simpan jenis transaksi |
| `config/usp-export.php` | Generator sheet XLSX riwayat USP |
| `config/settlement.php` | Settlement QRIS USP (modul 08) |
| `public/usp.php` | Endpoint tunggal USP (GET/POST) |
| `public/usp.js` | UI USP (transaksi, master jenis, saldo awal, riwayat) |

### Endpoint `public/usp.php`

Auth: sesi + modul `usp`; POST wajib CSRF. `$canManage = ($user['role_code'] === 'ACCOUNTING')`.
Method selain GET/POST → 405.

#### GET

| Parameter | Auth tambahan | Hasil |
|-----------|---------------|-------|
| `?opening=1` | Accounting | `{allocated, target, ready, locked, book_year, members:[{code,name,principal}]}` untuk tahun buku aktif |
| `?export=xlsx&date_from=&date_to=` | modul `usp` | File XLSX `Riwayat-USP-<start>-sampai-<end>.xlsx` sheet `Riwayat USP` |
| `?history_only=1&date_from=&date_to=&page=&page_size=` | modul `usp` | `{rows, page, pages, page_size, total, total_principal, total_service, total_tax, total_net, date_from, date_to}` |
| default (dengan/tanpa filter tanggal) | modul `usp` | Data riwayat + metadata: `today`, `book_year`, `can_manage`, `types` (non-Accounting hanya `active=1`), `members`, `payment_methods` (key), `units`, `electro_cash_units` (key), `deposit_accounts` (hanya Accounting) |

Tanggal default `date_from` = tanggal 1 bulan berjalan, `date_to` = hari ini. `page_size`
10/20/50/100.

#### POST (`action` default `transaction`)

| Action | Field | Auth tambahan | Hasil |
|--------|-------|---------------|-------|
| `transaction` | `request_key`, `member_code`, `type_code`, `payment_method`, `transaction_date`, `description`, `principal`, `service_amount`, `unit` | modul `usp` | 201 `{document_number}` |
| `type` | `code`, `name`, `posting_rule`, `account_code` (wajib untuk DEPOSIT), `active`, `revision` | Accounting | 200 `{message, types}` |
| `opening` | `member_code`, `book_year`, `principal` | Accounting | 200 `{message}` |

## 3. Tabel Database & Relasi

### `usp_transaction_types` (master)
- **PK**: `code VARCHAR(24)`.
- **Kolom**: `name VARCHAR(80) UNIQUE`, `posting_rule ENUM('DEPOSIT','DISBURSE','REPAYMENT',
  'INTEREST')` + `'DISBURSE_ELECTRO'` (027), `account_code VARCHAR(6) NOT NULL`,
  `active TINYINT UNSIGNED DEFAULT 1`, `revision INT UNSIGNED DEFAULT 1`.
- **CHECK**: `active IN (0,1)`.
- **FK**: tidak ada FK eksplisit untuk `account_code` pada migrasi 019 (validasi keberadaan akun
  dilakukan di kode `usp_save_type`).
- **Seed 019 + 027**:
  - `SIMPANAN-POKOK` / Simpanan Pokok / `DEPOSIT` / `310054`
  - `SIMPANAN-WAJIB` / Simpanan Wajib / `DEPOSIT` / `310055`
  - `SIMPANAN-MANASUKA` / Simpanan Manasuka / `DEPOSIT` / `210041`
  - `PENCAIRAN` / Pencairan Pinjaman / `DISBURSE` / `110014`
  - `ANGSURAN` / Angsuran Pinjaman / `REPAYMENT` / `110014`
  - `BUNGA-SIMPANAN` / Bunga Simpanan / `INTEREST` / `510074`
  - `PENCAIRAN-ELEKTRO` / Pencairan-Pinjaman Elektro / `DISBURSE_ELECTRO` / `110015`
- **Operasi**: `SELECT` (daftar, lookup aktif `LOCK IN SHARE MODE`, cek revision `FOR UPDATE`);
  `INSERT`; `UPDATE` (name, posting_rule, account_code, active, revision+1); tidak ada `DELETE`.

### `usp_loan_openings` (saldo awal pinjaman per anggota)
- **PK**: `(book_year, member_code)`.
- **Kolom**: `principal DECIMAL(14,2) NOT NULL`.
- **FK**: `member_code` → `members(code)`.
- **CHECK**: `principal >= 0`.
- **Operasi**: `SELECT` (per anggota, total per tahun); `INSERT ... ON DUPLICATE KEY UPDATE
  principal = VALUES(principal)`; tidak ada `DELETE`.

### `usp_transactions` (header transaksi)
- **PK**: `id BIGINT UNSIGNED AUTO_INCREMENT`.
- **Kolom**: `document_number VARCHAR(32) UNIQUE`, `request_key CHAR(32) UNIQUE`,
  `transaction_date DATE`, `member_code VARCHAR(32)`, `member_name VARCHAR(160)` (snapshot),
  `member_status VARCHAR(80)` (snapshot nama status), `type_code VARCHAR(24)`,
  `type_name VARCHAR(80)` (snapshot), `posting_rule ENUM(...)` (snapshot aturan),
  `payment_method ENUM('TUNAI','BANK','QRIS')`, `account_code VARCHAR(6)` (snapshot akun lawan),
  `principal DECIMAL(14,2)`, `service_amount DECIMAL(14,2)`,
  `withholding_tax DECIMAL(14,2)`, `net_cash DECIMAL(15,2)`, `description VARCHAR(200)`,
  `journal_id BIGINT UNSIGNED NOT NULL UNIQUE`, `recorded_by INT UNSIGNED`.
- **Indeks**: `(transaction_date, id)`, `(member_code, transaction_date, id)`.
- **FK**: `member_code` → `members(code)`, `type_code` → `usp_transaction_types(code)`,
  `account_code` → `coa_accounts(code)`, `journal_id` → `journal_entries(id)`,
  `recorded_by` → `user(id_user)`.
- **CHECK**: `principal >= 0 AND service_amount >= 0 AND withholding_tax >= 0 AND net_cash > 0`.
- **Operasi**: `SELECT` riwayat/total/cek pinjaman/cek idempotensi; `INSERT`; tidak ada
  `UPDATE`/`DELETE`.
- **Catatan**: tidak ada kolom unit usaha di tabel ini; unit usaha transaksi hanya tersimpan di
  `journal_entries.business_unit_code` dan ditampilkan lewat join pada riwayat.

### Tabel terkait yang dibaca/ditulis

- **`members`** + **`member_statuses`**: nama, status, `loan_limit` (plafon pinjaman) diambil saat
  transaksi; status/nama di-snapshot.
- **`coa_accounts`**: validasi akun master jenis dan keberadaan akun jurnal; saldo awal `110014`
  dicocokkan dengan total `usp_loan_openings`.
- **`coa_opening_balances`**: `SUM(debit - credit)` akun `110014` untuk tahun buku (dasar
  kesiapan saldo awal).
- **`journal_entries`/`journal_lines`**: INSERT jurnal `source_type='USP'`; `business_unit_code`
  = unit transaksi.
- **`usp_qris_settlements`**: dibuat modul settlement saat mencairkan transaksi QRIS; FK
  `transaction_id` → `usp_transactions(id)`.
- **`document_sequences`**: seri `USP`.
- **`audit_log`**: `USP_TRANSACTION`, `USP_OPENING`, `USP_TYPE_CREATE`, `USP_TYPE_UPDATE`;
  settlement USP `USP_QRIS` (lihat 08).

## 4. Aturan Validasi & Logika Khusus

### Konstanta
- Metode bayar (`usp_payment_methods`, akun kas/bank):
  - `TUNAI` → `110010`
  - `BANK` → `110003`
  - `QRIS` → `110011`
- Aturan jurnal (`usp_posting_rules`):
  - `DEPOSIT` → `null` (akun lawan dari input `account_code` master jenis)
  - `DISBURSE` → `110014`
  - `REPAYMENT` → `110014`
  - `INTEREST` → `510074`
  - `DISBURSE_ELECTRO` → `110015`
- Akun kas elektro (`usp_electro_cash_accounts`): `UNIT TOKO` → `110009`, `UNIT USP` → `110010`.
- Akun tetap jurnal: pendapatan provisi `410066`, pendapatan elektronik `410065`, pendapatan
  jasa angsuran `410061`, beban bunga simpanan `510074`, PPh 4(2) `210032`, piutang pokok
  `110014`/`110015`.

### Validasi nominal
- `usp_amount($value, $label)`: string `0–12 digit` opsional `.` + `1–2 desimal`; mengembalikan
  nilai dalam **sen** (integer). Null/non-string/tidak valid → 422. Negative ditolak (regex hanya
  angka).
- `usp_decimal($cents)`: format `%d.%02d` (dua desimal) untuk query SQL.
- `principal` dan `service_amount` default `'0'` bila field tidak dikirim.

### Validasi transaksi (`usp_validate_transaction`)
- `request_key`: regex `[a-f0-9]{32}`.
- `member_code`: uppercase `[A-Z0-9][A-Z0-9-]{0,31}`.
- `type_code`: uppercase `[A-Z0-9][A-Z0-9-]{0,23}`.
- `payment_method`: harus key `TUNAI`/`BANK`/`QRIS`.
- `transaction_date`: valid `po_valid_date`, **≤ hari ini**; tahun buku aktif dicek di dalam
  transaksi.
- `description`: 0–200 karakter non-kontrol.
- `unit`: default `'UNIT USP'`; harus ada di `business_units()`.
- `principal`/`service_amount`: diparse `usp_amount()` (maks 12 digit + 2 desimal).

### Aturan posting per `posting_rule` (`usp_posting`)
Pengecekan umum:
- `INTEREST`: `principal` harus 0 dan `service_amount` harus > 0.
- Selain `INTEREST`: `principal` harus > 0.
- Metode `QRIS` ditolak untuk `DISBURSE` dan `INTEREST`.

| Rule | Syarat tambahan | `net` | Baris jurnal (`debit`, `credit` dalam sen) |
|------|-----------------|-------|--------------------------------------------|
| `DEPOSIT` | `service_amount` = 0 | `principal` | `D cash` (akun metode) `net`; `K counterpart` (akun jenis) `principal` |
| `DISBURSE` | `service_amount < principal` (boleh 0) | `principal - service` | `D counterpart` (110014) `principal`; `K 410066` `service`; `K cash` `net` |
| `DISBURSE_ELECTRO` | metode wajib `TUNAI`; unit harus `UNIT TOKO`/`UNIT USP`; `0 < service < principal` | `principal - service` | `D counterpart` (110015) `principal`; `K electroCash` (`110009`/`110010`) `net`; `K 410065` `service` |
| `REPAYMENT` | `service_amount` boleh 0; `net = principal + service` | `principal + service` | `D cash` `net`; `K counterpart` (110014) `principal`; `K 410061` `service` |
| `INTEREST` | `principal = 0`, `service > 0`; PPh `tax = service > 24,000,000 ? intdiv(service + 5, 10) : 0` (nilai dalam sen; threshold > Rp240.000,00) | `service - tax` | `D counterpart` (510074) `service`; `K 210032` `tax`; `K cash` `net` |

- Baris jurnal dengan debit = 0 dan kredit = 0 dilewati sebelum pengecekan akun (mis. service 0
  pada DISBURSE/REPAYMENT, tax 0 pada INTEREST).
- Setiap akun yang dipakai baris non-zero wajib ada di `coa_accounts`; jika tidak → 409.
- Perhitungan `tax` INTEREST memakai pembulatan `intdiv(service + 5, 10)` (10% dengan pembulatan
  terdekat ke satuan sen).

### Simpan transaksi (`usp_save_transaction`)
1. Transaksi DB; `usp_lock_book_year()` mengunci baris `app_settings.book_year` `FOR UPDATE` dan
   membaca tahun buku aktif.
2. Cek idempotensi `request_key` global di `usp_transactions`:
   - ada & `recorded_by` sama → kembalikan `document_number` lama tanpa membuat apa pun;
   - ada & user berbeda → 409 `Percobaan simpan tidak valid.`.
3. Ambil jenis transaksi aktif (`active = 1`) `LOCK IN SHARE MODE`; jenis tidak ada/nonaktif →
   422.
4. Tahun `transaction_date` harus sama dengan tahun buku aktif → 409.
5. Lock anggota `FOR UPDATE` (join `member_statuses`); tidak ada → 422.
6. Hitung `usp_posting(...)` → `(net, tax, entries)`.
7. Bila rule `DISBURSE` atau `REPAYMENT` → `usp_check_loan()` (lihat di bawah).
8. Cek akun COA untuk baris non-zero; bila tidak ada → 409.
9. Nomor `USP-YYYYMM-NNNN`; insert `journal_entries` (`source_type='USP'`,
   `source_number=nomor`, `journal_date=transaction_date`, `description="<type_name> <nomor>"`,
   `business_unit_code=unit`); insert `journal_lines` berurutan (nominal `usp_decimal`).
10. Insert `usp_transactions` dengan snapshot `member_name`, `member_status` (nama status),
    `type_name`, `posting_rule`, `account_code` (= akun lawan jenis), `principal`,
    `service_amount`, `withholding_tax`, `net_cash`, `description`, `journal_id`, `recorded_by`.
11. Audit `USP_TRANSACTION`.

### Pengecekan pinjaman (`usp_check_loan`)
- Hanya dijalankan untuk `DISBURSE` dan `REPAYMENT`.
- Pertama: `usp_opening_summary($year)['ready']` harus benar. `usp_opening_summary` menghitung:
  - `allocated = SUM(usp_loan_openings.principal)` untuk tahun buku;
  - `target = SUM(coa_opening_balances.debit - credit)` untuk tahun buku akun `110014`;
  - `ready = allocated = target` (perbandingan SQL).
  Bila belum cocok → 409 `Saldo awal per anggota belum cocok dengan saldo Piutang SP di COA.`.
  Artinya transaksi pinjaman tidak dapat diposting sampai total saldo awal anggota sama persis
  dengan saldo awal COA 110014 (boleh sama-sama 0).
- Saldo anggota dihitung:
  - `balance = saldo awal anggota (usp_loan_openings) atau 0`;
  - `ceiling = loan_limit` anggota;
  - `delta = DISBURSE ? +principal : -principal`;
  - iterasi semua transaksi `DISBURSE`/`REPAYMENT` anggota pada tahun buku, urut
    `transaction_date, id`:
    - sebelum mutasi yang tanggalnya > tanggal transaksi baru (`!$applied &&
      movement_date > date`), terapkan `balance += delta`, tandai `applied`, lalu cek batas;
    - terapkan mutasi: `balance += principal` untuk DISBURSE, `-= principal` untuk REPAYMENT;
    - bila `applied` sudah true, cek batas setelah tiap mutasi;
  - bila belum `applied` sampai akhir, cek `balance + delta`.
- Pengecekan batas: `DISBURSE` gagal bila `balance > ceiling` (melebihi plafon); `REPAYMENT`
  gagal bila `balance < 0` (angsuran melebihi saldo pinjaman).
- Ini memungkinkan validasi transaksi backdated (posisi delta disisipkan pada urutan tanggal).

### Saldo awal (`usp_save_opening`)
- Hanya Accounting (via `public/usp.php`).
- Input `member_code`, `book_year`, `principal`; nilai `principal` diparse `usp_amount` (maks 12
  digit) lalu diformat `usp_decimal`; default kosong → 422.
- Di dalam transaksi:
  - `usp_lock_book_year()`; `book_year` input harus sama dengan tahun buku aktif → 409.
  - Anggota harus ada `FOR UPDATE`; tidak ada → 422.
  - `usp_opening_summary($year)['locked']` harus false; `locked` = ada transaksi tahun tsb dengan
    `posting_rule IN ('DISBURSE','REPAYMENT')`. Bila terkunci → 409.
  - Upsert `usp_loan_openings` (`book_year`, `member_code`) = principal; audit `USP_OPENING`
    reference `"$year:$member_code"`.
- GET `?opening=1` (Accounting): menampilkan semua anggota (urut kode) dengan `COALESCE(principal,
  0.00)` plus ringkasan `allocated`, `target`, `ready`, `locked`, `book_year`.
- `principal` negatif ditolak regex; 0 diperbolehkan (artinya tidak ada saldo awal).

### Master jenis transaksi (`usp_save_type`)
- Hanya Accounting.
- Validasi input:
  - `code`: di-uppercase, regex `[A-Z0-9][A-Z0-9-]{0,23}`.
  - `name`: 1–80 karakter non-kontrol.
  - `posting_rule`: harus key `usp_posting_rules()`.
  - `active`: `'0'` atau `'1'`.
  - `account_code`: untuk rule dengan akun tetap (`DISBURSE`/`REPAYMENT`/`INTEREST`/
    `DISBURSE_ELECTRO`) **diabaikan** dan dipaksa sesuai `usp_posting_rules`; untuk `DEPOSIT`
    diambil dari input (`usp_posting_rules()['DEPOSIT']` adalah `null` sehingga fallback ke input).
- Di dalam transaksi:
  - Lock baris existing `FOR UPDATE`:
    - tidak ada tapi `revision` dikirim → 409 `Jenis transaksi tidak ditemukan.`;
    - ada tapi `revision` tidak sama (string) → 409 `Kode sudah digunakan atau jenis transaksi
      telah berubah. Muat ulang master.`.
  - Cek nama unik di luar kode yang sama → 409.
  - Akun COA harus ada; untuk `DEPOSIT` kategorinya harus `KEWAJIBAN` atau `EKUITAS`; selain itu
    cukup akun ada.
  - Insert baru atau update (`name`, `posting_rule`, `account_code`, `active`, `revision+1`).
  - Audit `USP_TYPE_CREATE` / `USP_TYPE_UPDATE` reference `code`.

### Riwayat & ekspor
- `usp_history_rows` join `coa_accounts` (nama akun lawan) dan `journal_entries` +
  `business_units` (unit_name), filter `transaction_date BETWEEN ? AND ?`, urut tanggal desc,
  id desc.
- `usp_history` menghitung total agregat (`total`, `total_principal`, `total_service`,
  `total_tax`, `total_net`) dan paginasi; `usp_date_range` memvalidasi format dan `start <= end`.
- Ekspor `?export=xlsx` menghasilkan sheet `Riwayat USP` dengan kolom: No. Bukti USP, Tanggal,
  Kode Anggota, Nama Anggota, Status Anggota, Jenis Transaksi, Metode Bayar, Nominal Pokok,
  Jasa/Bunga/Provisi, PPh 4(2), Netto Kas/Bank, Kd COA Lawan, Nama COA Lawan, Keterangan, Unit
  Usaha. Butuh ekstensi `ZipArchive`.

## 5. Ketergantungan

- **Master**: `members`, `member_statuses`, `coa_accounts`, `coa_opening_balances`,
  `business_units`, `app_settings.book_year` (via `coa_book_year`), `user`.
- **Jurnal**: insert `journal_entries`/`journal_lines` langsung; sumber `USP` dibaca
  `journal.php` (`journal_preview_sources` → `usp` → `USP`), laporan neraca saldo/SHU/neraca,
  dan aging piutang? (lihat 09).
- **Settlement**: `usp_qris_settlements` (020) untuk pencairan transaksi QRIS USP; dikelola
  `config/settlement.php`, endpoint `public/settlement.php`; bukan bagian dari `usp.php`.
- **Dokumen & audit**: `document_sequences` seri `USP`; `audit_log`.
- **UI**: `public/usp.js`; pilihan unit & akun simpanan diambil dari metadata GET.
- **Laporan/ekspor**: `config/usp-export.php`, `xlsx-export.php`; riwayat USP dibaca
  `settlement.php` (untuk antrean QRIS `posting_rule IN ('DEPOSIT','REPAYMENT')`), aging, dan
  financial statements.

## Catatan Penting

- **`DISBURSE_ELECTRO` tidak dicek plafon/kelayakan pinjaman**: `usp_save_transaction` hanya
  memanggil `usp_check_loan()` untuk rule `DISBURSE` dan `REPAYMENT`; `DISBURSE_ELECTRO` tidak
  dicek terhadap `loan_limit`, saldo awal, atau kesiapan saldo awal COA `110014`, dan tidak
  mengurangi/menambah saldo pinjaman anggota yang dilacak `usp_check_loan`. Ini inkonsistensi
  aturan bisnis yang perlu diperhatikan.
- **`usp_opening_summary.locked` hanya melihat `DISBURSE`/`REPAYMENT`**, jadi saldo awal masih bisa
  diubah setelah ada transaksi `DISBURSE_ELECTRO` (dan juga setelah `DEPOSIT`/`INTEREST`).
- **Saldo awal harus cocok total dengan COA 110014**, bukan per anggota/cross-check; hanya total
  `usp_loan_openings` dibandingkan dengan `SUM(debit-credit)` saldo awal COA 110014. Bisa ada
  anggota fiktif/negatif? (principal >= 0, tetapi total bisa cocok dengan alokasi salah antar
  anggota).
- **Master jenis transaksi tidak memiliki FK `account_code`** di database (migrasi 019);
  `usp_save_type` memvalidasi keberadaan akun, tetapi perubahan/penghapusan COA di luar aplikasi
  dapat membuat akun master tidak valid. Jenis transaksi juga tidak bisa dihapus; menonaktifkan
  lewat `active=0`.
- **Akun lawan untuk rule non-DEPOSIT dipaksa** oleh `usp_posting_rules()`; input `account_code`
  diabaikan untuk `DISBURSE`/`REPAYMENT`/`INTEREST`/`DISBURSE_ELECTRO`. Untuk `DEPOSIT`, akun
  dipilih manual dan wajib kategori `KEWAJIBAN`/`EKUITAS`.
- **`usp_posting_rules()['DEPOSIT']` bernilai `null`**, dan `usp_save_type` memakai `??` untuk
  fallback ke `account_code` input; ini perilaku yang benar untuk DEPOSIT tetapi membuat peta
  `usp_posting_rules()` tidak bisa dipakai langsung sebagai daftar akun default.
- **`usp_transaction_types.account_code` disimpan tetapi untuk aturan tetap nilainya ditimpa
  ulang saat save**; data seed awal sudah sesuai. Bila ada data lama tidak sesuai, save akan
  memperbaikinya. Snapshot `usp_transactions.account_code` tetap merekam akun yang dipakai saat
  transaksi.
- **Perubahan master jenis (posting_rule/account) setelah ada transaksi tidak mengubah transaksi
  lama** karena `usp_transactions` menyimpan snapshot `posting_rule`, `type_name`, `account_code`;
  jurnal lama juga sudah permanen. Tidak ada edit/hapus/reversal transaksi USP; koreksi harus
  transaksi baru yang memenuhi aturan saldo.
- **Tidak ada kolom unit usaha di `usp_transactions`**; unit hanya di `journal_entries
  .business_unit_code`. Riwayat menampilkan unit dengan LEFT JOIN ke `journal_entries` dan
  `business_units`; bila `journal_entries.business_unit_code` NULL, unit tampil kosong.
- **Validasi `transaction_date` ≤ hari ini dilakukan di luar transaksi**, sedangkan cek tahun buku
  dilakukan di dalam transaksi setelah lock `app_settings`. Bila tanggal pergantian tahun buku
  terjadi di antara validasi dan eksekusi, error 409 dari dalam transaksi.
- **`INTEREST` memakai ambang `service > 24000000` dalam satuan sen** (setara > Rp240.000,00) dan
  PPh `intdiv(service + 5, 10)` (10% dibulatkan ke sen terdekat). Pastikan interpretasi ini benar
  untuk aturan pajak yang berlaku; angka ambang mudah salah baca sebagai rupiah.
- **`usp_check_loan` menghitung ulang saldo dari transaksi secara iteratif** setiap kali ada
  `DISBURSE`/`REPAYMENT`; tidak ada tabel saldo pinjaman per anggota. Untuk data besar, ini bisa
  menjadi beban query. Selain itu loop membandingkan `movement_date > date` (bukan `>=`) sehingga
  transaksi baru pada tanggal yang sama diletakkan setelah transaksi lain di tanggal itu dalam
  perhitungan (delta diterapkan setelah semua transaksi tanggal sama? Berdasarkan kode, delta
  diterapkan saat bertemu transaksi pertama yang tanggalnya lebih besar; transaksi tanggal sama
  diproses sebelum delta diterapkan). Perlu hati-hati untuk validasi backdated di tanggal yang
  sama.
- **`usp_save_transaction` mengandalkan idempotensi `request_key` global**; request dengan key
  milik user lain mendapat 409, bukan idempotent untuk user tersebut.
- **`request_key` tidak dicek di luar transaksi**, sehingga dua request bersamaan dengan key sama
  akan diserialkan oleh unique constraint/transaksi (yang kalah mendapat exception atau
  mengembalikan nomor lama bila sudah commit? `usp_save_transaction` tidak memiliki catch retry
  seperti direct receipt; kemungkinan 503/409 bila tabrakan).
- **Tidak ada pengecekan `can_manage` di `usp_validate_transaction`**; user non-Accounting dengan
  akses modul USP dapat membuat transaksi. Itu sesuai desain (Teller USP), tetapi semua jenis
  transaksi termasuk `DEPOSIT` dan `INTEREST` dapat diposting oleh non-Accounting selama aktif.
- **`usp_save_type` tidak memeriksa kategori akun untuk rule selain DEPOSIT** (hanya keberadaan
  akun); `DISBURSE`/`REPAYMENT`/`INTEREST`/`DISBURSE_ELECTRO` akunnya dipaksa oleh kode sehingga
  aman selama `coa_accounts` memiliki kode tersebut.
- **`public/usp.php` GET `?opening=1` mengecek Accounting sebelum validasi tanggal**, sedangkan
  GET biasa memvalidasi rentang tanggal lebih dulu; `?export=xlsx` dan `history_only` berbagi
  validasi rentang.
- **`public/usp.php` tidak memiliki catch `UnexpectedValueException`**; tidak ada `throw` jenis
  itu di kode USP, tetapi error domain lain ditangkap sebagai 409/422 dan exception umum menjadi
  503.
- **Rasio/tipe data uang**: semua nominal disimpan `DECIMAL(14,2)`/`DECIMAL(15,2)` rupiah;
  perhitungan internal memakai integer sen (`usp_amount`) dan `usp_decimal` untuk format SQL.
  `net_cash DECIMAL(15,2)` cukup untuk penjumlahan principal + service maksimal 12 digit.
- **Ekspor XLSX** membutuhkan `ZipArchive`; bila tidak ada, error muncul sebagai 503 (dilempar
  sebelum header dikirim).
