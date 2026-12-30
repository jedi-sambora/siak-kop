# 08 — Settlement QRIS & Ayat Silang (RAK)

## 1. Tujuan & Alur Bisnis Singkat

Modul settlement mengelola dua aliran dana:

1. **Antrean & pencairan QRIS**:
   - **POS**: penjualan POS metode `QRIS` membuat baris `pos_qris_queue` berstatus `PENDING`.
     Pencairan dicatat lewat `action=settle_qris&source=POS` (memanggil `pos_close_bill`), membuat
     jurnal `POS_QRIS`: bank tujuan (neto) + beban MDR `510102` (bila ada) ↔ kas/bank perantara
     QRIS `110011` (bruto), lalu status antrean `SETTLED`.
   - **USP**: transaksi USP metode `QRIS` dengan aturan `DEPOSIT`/`REPAYMENT` otomatis muncul di
     antrean `PENDING` (belum ada baris settlement). Pencairan lewat
     `action=settle_qris&source=USP` membuat jurnal `USP_QRIS` dengan pola yang sama dan mencatat
     `usp_qris_settlements`.
2. **Ayat Silang (RAK / Pemindahan Dana)**:
   - Memindahkan dana antar unit usaha dan antar akun kas/bank melalui akun perantara
     (`110012` atau `110011`). Jurnal 4 baris: perantara D/K, akun asal K, akun tujuan D.
   - Dicatat pada `fund_transfers` dengan nomor `RAK-YYYYMM-NNNN`; idempoten berdasarkan
     `request_key` + kesamaan parameter transfer.
3. **Riwayat & ekspor**:
   - Daftar `PENDING`/`SETTLED` adalah gabungan antrean QRIS POS dan USP.
   - Daftar `RAK` berasal dari `fund_transfers`.
   - Paginasi 50 baris dengan `has_more`; ekspor XLSX untuk ketiga tampilan.

## 2. Struktur File & Endpoint

### File

| File | Isi |
|------|-----|
| `config/fund-posting.php` | `QRIS_INTERMEDIARY_ACCOUNT`, `qris_intermediary_accounts`, `post_fund_journal`, `fund_qris_totals`, `fund_qris_entries` |
| `config/settlement.php` | `SETTLEMENT_INTERMEDIARY_ACCOUNT`, daftar akun transfer, riwayat `PENDING`/`SETTLED`/`RAK`, `settlement_usp_qris`, `settlement_transfer` |
| `config/settlement-export.php` | Generator sheet XLSX untuk ketiga view |
| `config/pos-bills.php` | `pos_close_bill` (pencairan QRIS POS & penerimaan AR) |
| `public/settlement.php` | Endpoint settlement (GET/POST) |
| `public/settlement.js` | UI settlement (tab, dialog pencairan/transfer, ekspor, preview jurnal) |

### Endpoint `public/settlement.php`

Auth: sesi + modul `settlement`; POST wajib CSRF. Method selain GET/POST → 405.
`session_write_close()` dipanggil sebelum operasi bisnis (setelah validasi CSRF).

#### GET

| Parameter | Hasil |
|-----------|-------|
| `?view=PENDING` (default) | `{rows, has_more, today, book_year, csrf, units, accounts, transfer_intermediary_accounts, qris_intermediary_accounts, banks}` |
| `?view=SETTLED` | Sama seperti di atas; baris = QRIS yang sudah dicairkan |
| `?view=RAK` | Sama seperti di atas; baris = riwayat `fund_transfers` |
| `?view=<...>&export=xlsx` | File XLSX: `Antrean QRIS.xlsx` (`PENDING`), `Riwayat Pencairan QRIS.xlsx` (`SETTLED`), `Riwayat Ayat Silang.xlsx` (`RAK`); butuh `ZipArchive` |

- `page` query (string digit 1–7 digit, default 1) → offset `(page-1)*50`.
- `view` tidak valid → 422.
- `banks` = `po_payment_accounts()` tanpa `110009`.
- `accounts` = akun ASET `110001`–`110010` (10 akun).
- `transfer_intermediary_accounts` = akun `110012` dan `110011`.
- `qris_intermediary_accounts` = akun `110011`.
- `units` = `business_unit_options()`.

#### POST

`$_POST` difilter hanya field string (`array_filter($_POST, 'is_string')`). `action` tidak valid →
422.

| Action | Field | Keterangan | Hasil |
|--------|-------|------------|-------|
| `transfer` | `request_key` (32 hex), `transfer_date`, `from_unit`, `to_unit`, `from_account`, `to_account`, `intermediary_account` (default `110012`), `amount`, `description` | `settlement_transfer()` | 201 `{message, document_number}` |
| `settle_qris` + `source=POS` | `id` (id `pos_sales`), `payment_date`, `account_code`, `intermediary_account` (default `110011`), `fee`, `payment_reference` | `pos_close_bill($input, $userId, true)` | 201 (nomor `QRIS-...`) |
| `settle_qris` + `source=USP` | `id` (id `usp_transactions`), `payment_date`, `account_code`, `intermediary_account` (default `110011`), `fee`, `payment_reference` | `settlement_usp_qris()` | 201 (nomor `QRIS-...`) |

`source` selain `POS`/`USP` atau action lain → 422.

## 3. Tabel Database & Relasi

### `usp_qris_settlements` (pencairan QRIS USP)
- **PK**: `transaction_id BIGINT UNSIGNED` (satu settlement per transaksi USP).
- **Kolom**: `document_number VARCHAR(32) UNIQUE`, `payment_date DATE`,
  `account_code VARCHAR(6)`, `gross DECIMAL(20,2)`, `fee DECIMAL(20,2)`, `net DECIMAL(20,2)`,
  `payment_reference VARCHAR(80)`, `journal_id BIGINT UNSIGNED NOT NULL UNIQUE`,
  `recorded_by INT UNSIGNED`.
- **FK**: `transaction_id` → `usp_transactions(id)`, `account_code` → `coa_accounts(code)`,
  `journal_id` → `journal_entries(id)`, `recorded_by` → `user(id_user)`.
- **CHECK**: `gross = net + fee AND net > 0 AND fee >= 0`.
- **Operasi**: `SELECT` (riwayat/cek sudah dicairkan); `INSERT`; tidak ada `UPDATE`/`DELETE`.
- **Catatan**: tidak ada kolom unit usaha/periode; unit tampil dari
  `journal_entries.business_unit_code` transaksi USP.

### `fund_transfers` (RAK)
- **PK**: `document_number VARCHAR(32)`.
- **Kolom**: `request_key CHAR(32) NOT NULL UNIQUE`, `transfer_date DATE`,
  `from_unit`/`to_unit` (ENUM `PUSAT`,`UNIT TOKO`,`UNIT USP` di 020; diubah menjadi
  `VARCHAR(24)` dengan FK ke `business_units(code)` oleh 025), `from_account VARCHAR(6)`,
  `to_account VARCHAR(6)`, `amount DECIMAL(20,2)`, `description VARCHAR(200)`,
  `journal_id BIGINT UNSIGNED NOT NULL UNIQUE`, `recorded_by INT UNSIGNED`.
- **Indeks**: `(transfer_date, document_number)`.
- **FK**: `from_account`/`to_account` → `coa_accounts(code)`; `journal_id` →
  `journal_entries(id)`; `recorded_by` → `user(id_user)`; `from_unit`/`to_unit` →
  `business_units(code)` (025).
- **CHECK**: `amount > 0 AND from_account <> to_account`.
- **Operasi**: `SELECT` (riwayat & idempotensi); `INSERT`; tidak ada `UPDATE`/`DELETE`.

### Tabel terkait yang dibaca/ditulis

- **`pos_qris_queue`** + **`pos_sales`** + **`pos_bill_payments`**: sumber antrean QRIS POS;
  status `pos_qris_queue.status` (`PENDING`/`SETTLED`); pembayaran `action_type='SETTLE_QRIS'`.
  Lihat 05.
- **`usp_transactions`** + **`journal_entries`**: sumber antrean QRIS USP (`payment_method='QRIS'`
  dan `posting_rule IN ('DEPOSIT','REPAYMENT')`); status `PENDING`/`SETTLED` diturunkan dari
  ada/tidaknya baris `usp_qris_settlements`. Lihat 07.
- **`journal_entries`/`journal_lines`**: INSERT jurnal `POS_QRIS`, `USP_QRIS`, `RAK`.
- **`coa_accounts`**: validasi akun perantara, akun transfer, akun bank tujuan, akun beban MDR
  `510102`.
- **`business_units`**: daftar unit (`settlement_units`).
- **`document_sequences`**: seri `QRIS` (POS/ USP settlement) dan `RAK`.
- **`audit_log`**: `USP_QRIS`, `RAK`, `POS_QRIS` (dari `pos_close_bill`).

## 4. Aturan Validasi & Logika Khusus

### Konstanta & akun
- `QRIS_INTERMEDIARY_ACCOUNT = '110011'` (Kas/Bank In Transit QRIS).
- `SETTLEMENT_INTERMEDIARY_ACCOUNT = '110012'` (akun perantara default RAK).
- Akun transfer RAK (`settlement_transfer_accounts`): COA kategori `ASET` dengan kode
  `110001`–`110010` (sepuluh akun: 110001–110010).
- Akun perantara RAK yang diizinkan: `110012` atau `110011`.
- Akun bank tujuan QRIS: `po_payment_accounts()` (ASET 110001–110007/110009) **tanpa 110009**
  (kas tidak boleh jadi tujuan settlement QRIS).
- Akun beban MDR: `510102`.

### Jurnal dana (`config/fund-posting.php`)
- `post_fund_journal($source, $number, $date, $description, $entries, $unit = null)`:
  - Untuk setiap baris `[$account, $debit, $credit]`, cek akun ada di COA dengan
    `LOCK IN SHARE MODE`; tidak ada → 409.
  - Insert `journal_entries` (`source_type`, `source_number`, `journal_date`, `description`,
    `business_unit_code` = `$unit`, boleh null).
  - Insert `journal_lines` berurutan `line_number` mulai 1; tidak ada validasi keseimbangan di
    fungsi ini (diserahkan ke pemanggil/DB CHECK per baris).
- `fund_qris_totals($gross, $fee)`:
  - `fee` wajib string `0–18 digit` maks 2 desimal (regex; negatif ditolak); nilai decimal.
  - `net = gross - fee` (dihitung di SQL `CAST ... DECIMAL(20,2)`); bila `net <= 0` → 422
    "Potongan MDR harus lebih kecil dari nilai transaksi QRIS." (fee = gross atau lebih ditolak;
    fee = 0 boleh).
  - Mengembalikan `fee` dan `net` (string desimal dari DB).
- `fund_qris_entries($account, $gross, $totals, $intermediary)`:
  - `$intermediary` wajib persis `110011`; selain itu 422.
  - Baris:
    1. `D $account` sebesar `net`;
    2. bila `fee > 0`: `D 510102` sebesar `fee`;
    3. `K $intermediary` sebesar `gross`.
  - Seimbang karena `net + fee = gross`; bila fee 0 hanya 2 baris.

### Riwayat & antrean (`settlement_history`)
- `settlement_history_rows($view, $offset = null)`:
  - **`RAK`**: query `fund_transfers` join akun asal/tujuan; `LEFT JOIN journal_lines l ON
    l.journal_id = t.journal_id AND l.line_number = 1` untuk mengambil akun perantara (nama via
    `coa_accounts`); urut `transfer_date DESC, document_number DESC`. Parameter `false`.
  - **`PENDING`/`SETTLED`**: UNION:
    - POS:
      ```
      pos_qris_queue q JOIN pos_sales s ON s.id=q.sale_id
      JOIN journal_entries e ON e.id=s.journal_id
      LEFT JOIN pos_bill_payments p ON p.sale_id=s.id AND p.action_type='SETTLE_QRIS'
      ```
      kolom: `source='POS'`, `id=s.id`, `document_number=s.document_number`,
      `source_date=s.sale_date`, `party=s.customer_name`, `unit_code=e.business_unit_code`,
      `gross=q.amount`, `status=q.status`, `settlement_number=p.document_number`,
      `payment_date=p.payment_date`, `fee=p.fee`, `net=p.net`, `account_code=p.account_code`,
      `payment_reference=p.payment_reference`, `journal_id=p.journal_id`.
    - USP:
      ```
      usp_transactions t JOIN journal_entries e ON e.id=t.journal_id
      LEFT JOIN usp_qris_settlements p ON p.transaction_id=t.id
      WHERE t.payment_method='QRIS' AND t.posting_rule IN ('DEPOSIT','REPAYMENT')
      ```
      kolom: `source='USP'`, `id=t.id`, `document_number=t.document_number`,
      `source_date=t.transaction_date`, `party=t.member_name`, `unit_code=e.business_unit_code`,
      `gross=t.net_cash`, `status=IF(p.transaction_id IS NULL,'PENDING','SETTLED')`,
      `settlement_number=p.document_number`, `payment_date=p.payment_date`, `fee=p.fee`,
      `net=p.net`, `account_code=p.account_code`, `payment_reference=p.payment_reference`,
      `journal_id=p.journal_id`.
    - Query luar: `LEFT JOIN business_units u ON u.code=q.unit_code`,
      `WHERE q.status = ?`, urut `COALESCE(q.payment_date, q.source_date) DESC, q.source DESC,
      q.id DESC`; parameter view.
  - Bila `$offset !== null`: tambah `LIMIT 51 OFFSET <int>`.
  - Catatan: `gross` USP memakai `usp_transactions.net_cash` (jumlah yang masuk ke akun
    `110011` saat transaksi QRIS), bukan `principal` atau `service_amount` terpisah.
- `settlement_history($view, $page)`:
  - `page` harus string `[1-9][0-9]{0,6}` (1–7 digit); offset `(page-1)*50`.
  - Ambil maks 51 baris; bila > 50, baris ke-51 dibuang dan `has_more=true`.
  - Hasil: `rows`, `has_more` (tanpa total/halaman).
- `view` tidak dikenal → 422.

### Pencairan QRIS USP (`settlement_usp_qris`)
- Validasi luar transaksi:
  - `id` positif maks 19 digit; `payment_date` divalidasi `settlement_posting_date` (format valid,
    ≤ hari ini, tahun buku aktif); `payment_reference` maks 80 karakter non-kontrol (string).
  - `$account`/`$intermediary`/`$fee` diambil dari input (fee di-trim).
- Di dalam transaksi:
  - Lock transaksi USP `FOR UPDATE OF t` dengan join journal entry; syarat
    `payment_method='QRIS' AND posting_rule IN ('DEPOSIT','REPAYMENT')`; tidak ditemukan → 409.
  - `payment_date >= transaction_date`; selain itu 422.
  - Cek `usp_qris_settlements` untuk `transaction_id`; sudah ada → 409.
  - Akun tujuan tidak boleh `110009` dan wajib `po_payment_accounts($account)`; jika tidak → 422.
    (Catatan: `$account` tidak di-trim di sini.)
  - `gross = t.net_cash`; `fund_qris_totals($gross, $fee)` validasi fee/net.
  - `next_document_number('QRIS', tahun, bulan)`; `post_fund_journal('USP_QRIS', number, date,
    'Settlement QRIS '.document_number, fund_qris_entries($account, $gross, $totals,
    $intermediary), $transaction['business_unit_code'])`.
  - Insert `usp_qris_settlements`; audit `USP_QRIS`.

### Pencairan QRIS POS melalui endpoint settlement
- `action=settle_qris&source=POS` memanggil `pos_close_bill($input, $userId, true)` dengan
  `canSettle=true`.
- Detail lengkap ada di 05: `pos_close_bill` memeriksa penjualan `QRIS`, antrean `PENDING`,
  `payment_date >= sale_date`, akun bank bukan `110009` & terdaftar, fee via `fund_qris_totals`,
  jurnal `POS_QRIS` via `post_fund_journal`, insert `pos_bill_payments`, update
  `pos_qris_queue.status='SETTLED'`, audit `POS_QRIS`. Nomor `QRIS-YYYYMM-NNNN`.
- `input['action']='settle_qris'` dari endpoint memenuhi validasi `pos_close_bill`.

### Pemindahan dana RAK (`settlement_transfer`)
- Validasi luar transaksi:
  - `request_key` 32 hex lowercase.
  - `transfer_date` valid `po_valid_date` (format/checkdate); **belum** dicek ≤ hari ini/tahun
    aktif di tahap ini.
  - `from_unit`, `to_unit` harus ada di `business_units()`.
  - `from_account !== to_account`.
  - `intermediary_account` default `110012`; harus salah satu `110012`/`110011`.
  - `amount` string `0–18 digit` maks 2 desimal dan `> 0`.
  - `description` wajib 1–200 karakter non-kontrol.
- Di dalam transaksi:
  1. Lock `app_settings` baris `book_year` `FOR UPDATE`.
  2. Cek idempotensi `fund_transfers` berdasarkan `request_key`:
     - query join `journal_lines` baris 1 untuk `l.account_code` perantara;
     - `same_transfer` = `recorded_by = userId AND transfer_date = date AND from_unit = ...
       AND to_unit = ... AND from_account = ... AND to_account = ... AND amount =
       CAST(? AS DECIMAL(20,2)) AND BINARY description = ? AND l.account_code = intermediary`.
     - Bila ada `previous`:
       - `same_transfer` false → 409 `Permintaan simpan sudah digunakan untuk transfer lain.`;
       - true → kembalikan `document_number` lama (tidak membuat jurnal/transfer baru).
  3. `settlement_posting_date($date)` (valid, ≤ hari ini, tahun buku aktif) — dijalankan setelah
     idempotensi; replay idempoten dengan parameter sama mengembalikan nomor lama meskipun
     tanggal/jam/tahun sudah berubah.
  4. Lock/validasi akun transfer via `settlement_transfer_accounts(true)` `LOCK IN SHARE MODE`;
     `from` dan `to` harus termasuk daftar akun `110001`–`110010`; selain itu 422.
  5. Nomor `RAK-YYYYMM-NNNN`.
  6. Jurnal `RAK` via `post_fund_journal` (tanpa argumen unit → `business_unit_code = NULL`):
     - baris 1: `D intermediary` amount
     - baris 2: `K from` amount
     - baris 3: `D to` amount
     - baris 4: `K intermediary` amount
  7. Insert `fund_transfers`; audit `RAK`.
- **Tidak ada pengecekan saldo/kecukupan dana** akun asal; RAK hanya posting jurnal.
- `from_unit`/`to_unit` tidak harus berbeda dan tidak ada validasi bahwa akun asal milik unit asal
  atau akun tujuan milik unit tujuan; unit hanya label dimensi laporan.
- `description` disimpan setelah trim; perbandingan idempotensi memakai `BINARY` sehingga beda
  huruf besar/kecil atau spasi dianggap transfer berbeda.

### Pemetaan unit di laporan/view jurnal
- View `journal_postings` (021/025):
  - `manual_journals` override unit untuk jurnal manual.
  - `RAK`: baris jurnal 1–2 memakai `fund_transfers.from_unit`; baris 3–4 memakai
    `fund_transfers.to_unit`.
  - Sumber lain: `journal_entries.business_unit_code` (bila NULL → NULL).
- Karena `post_fund_journal` RAK dipanggil tanpa unit, `journal_entries.business_unit_code` untuk
  RAK NULL, tetapi view memberi unit per baris dari `fund_transfers`. Akibatnya baris perantara
  debit (baris 1) dianggap milik unit asal dan baris perantara kredit (baris 4) milik unit tujuan.
- `POS_QRIS` dan `USP_QRIS` memakai unit pada `journal_entries.business_unit_code` dari
  transaksi sumbernya.

### Ekspor XLSX
- `settlement_export_sheet($view)` memuat semua baris (tanpa limit) untuk view tsb.
- Kolom:
  - `PENDING`: Bukti Sumber, Tanggal Transaksi, Unit, Customer/Anggota, Bruto (Rp).
  - `SETTLED`: kolom di atas + Bukti Pencairan, Tanggal Cair, Bank Tujuan, MDR (Rp),
    Netto (Rp), Referensi.
  - `RAK`: Bukti RAK, Tanggal, Unit Pengirim, Akun Keluar, Unit Penerima, Akun Masuk,
    Nominal (Rp), Keterangan, Akun Perantara.
- `public/settlement.php` memvalidasi `view` untuk export dan memakai `xlsx_export_workbook`;
  file temp di-unlink di `finally`.

## 5. Ketergantungan

- **`config/pos-bills.php`**: `pos_close_bill` untuk pencairan QRIS POS; juga memakai
  `po_payment_accounts` dan `fund-posting`.
- **`config/usp.php` / tabel USP**: riwayat & pencairan QRIS USP. `settlement.php` tidak
  meng-include `usp.php`; ia query langsung `usp_transactions`/`journal_entries`.
- **`config/business-units.php`**: daftar unit.
- **`config/supplier-payments.php`**: `po_payment_accounts` untuk akun bank tujuan & daftar
  `banks`.
- **`config/coa.php`**: `coa_book_year()` (public/settlement.php memuat coa.php, settlement.php
  memakai fungsi lewat bootstrap? `settlement_posting_date` memanggil `coa_book_year` saat runtime;
  include tidak langsung di settlement.php, tetapi endpoint memuat coa.php).
- **`config/purchase-orders.php`**: `po_valid_date` (format tanggal).
- **`config/journal.php`**: preview jurnal sumber settlement (`POS_QRIS`, `USP_QRIS`, `RAK`) dan
  tampilan jurnal.
- **`config/xlsx-export.php`**: ekspor XLSX.
- **Laporan**: `journal_postings` dan laporan keuangan membaca jurnal `POS_QRIS`, `USP_QRIS`,
  `RAK`; `aging` membaca `pos_receivables`/`pos_qris_queue` bukan settlement? (lihat 09).
- **UI**: `public/settlement.js`; preview jurnal memakai dialog global `journal.php`/app shell.

## Catatan Penting

- **`settlement_usp_qris` tidak memiliki `request_key` idempotensi**; perlindungan duplikat
  mengandalkan PK `usp_qris_settlements.transaction_id` dan lock `FOR UPDATE OF t`. Permintaan
  ulang setelah sukses → 409; permintaan bersamaan diserialkan lewat lock transaksi.
- **`settlement_usp_qris` mengunci transaksi USP `FOR UPDATE OF t`, tetapi tidak mengunci unit
  usaha**; berbeda dengan `pos_close_bill` yang memanggil `inventory_lock_unit`. Settlement tidak
  mengubah stok, jadi tidak ada risiko stok, tetapi urutan lock berbeda dari transaksi lain.
- **`settlement_transfer` memvalidasi tanggal di dalam transaksi setelah cek idempotensi**;
  replay dengan `request_key` sama dan parameter sama akan mengembalikan nomor lama meskipun
  `transfer_date` sudah bukan tahun buku aktif atau sudah lewat. Untuk permintaan baru, validasi
  `settlement_posting_date` tetap dilakukan. Validasi format `transfer_date` tetap di luar.
- **`settlement_transfer` membandingkan idempotensi dengan `BINARY description` dan cast nominal**;
  `transfer_date`, unit, akun, dan perantara dibandingkan persis. Bila payload sama kecuali spasi
  deskripsi (yang di-trim) atau format nominal (`100` vs `100.00` tetap sama setelah cast), perilaku
  perlu dipahami; deskripsi yang berbeda dianggap transfer berbeda → 409.
- **`settlement_transfer` tidak mengecek kecukupan saldo akun asal** dan tidak mengecek apakah
  `from_unit`/`to_unit` sama; bisa membuat RAK antar unit yang sama atau akun yang saldonya tidak
  cukup. Ini murni pencatatan jurnal.
- **Unit pada `journal_entries` untuk `RAK` adalah NULL**; view `journal_postings` memetakan unit
  per baris berdasarkan nomor baris (1–2 = `from_unit`, 3–4 = `to_unit`). Karena baris 1 adalah
  debit akun perantara dan baris 4 kredit akun perantara, saldo akun perantara akan terlihat
  terbagi ke dua unit (debit di unit asal, kredit di unit tujuan) dan tidak punya unit netral.
  Laporan yang menjumlahkan per unit bisa menampilkan posisi perantara yang tidak seimbang per
  unit (neto global tetap nol).
- **`pos_close_bill` dan `settlement_usp_qris` hanya mengizinkan akun perantara QRIS `110011`**
  (lewat `fund_qris_entries` yang memvalidasi persis `QRIS_INTERMEDIARY_ACCOUNT`); input
  `intermediary_account` lain ditolak 422. Untuk RAK, perantara boleh `110012` atau `110011`.
- **Riwayat `PENDING`/`SETTLED` adalah UNION POS + USP**; untuk USP status `SETTLED` hanya
  ditentukan oleh keberadaan baris `usp_qris_settlements` (tidak ada kolom status).
  `usp_transactions.posting_rule` `DISBURSE`/`INTEREST` yang memakai QRIS memang dilarang di
  `usp_posting`, sehingga filter `DEPOSIT`/`REPAYMENT` sesuai.
- **`usp_qris_settlements` tidak menyimpan unit usaha**; unit diambil dari jurnal transaksi USP.
  Bila `journal_entries.business_unit_code` NULL, riwayat menampilkan unit kosong.
- **`settlement_history_rows` untuk POS mengambil `gross = pos_qris_queue.amount`**;
  `pos_qris_queue.amount` dapat berubah saat pembulatan PPN (`pos_round_ppn_bill`), sehingga
  riwayat PENDING/SETTLED membaca nilai terbaru. `pos_bill_payments.gross` juga diperbarui oleh
  pembulatan PPN untuk transaksi yang sudah settlement.
- **`settlement_history` tidak mengembalikan total halaman/jumlah baris**, hanya `has_more`
  berdasarkan `LIMIT 51`. Ekspor XLSX memuat seluruh baris tanpa paginasi, dengan batas kapasitas
  Excel 1.048.576 baris (error 422 bila terlampaui).
- **`settlement.php` GET `view` default `PENDING` tetapi tidak memvalidasi `view` sebelum
  `settlement_history`**; error validasi ditangkap sebagai 422. Untuk `export=xlsx`, `view` divalidasi
  lebih awal.
- **`public/settlement.php` mengembalikan `csrf` di respons GET**; ini token sesi yang diperlukan
  untuk form. Tetap hanya boleh diakses pengguna yang berwenang dan tidak boleh di-cache publik
  (`Cache-Control: no-store` dari `web_session()`).
- **`settlement.php` memanggil `array_filter($_POST, 'is_string')`** sehingga field non-string
  (array) diabaikan diam-diam; aksi dengan field array dapat menghasilkan validasi kosong (422)
  alih-alih error tipe.
- **`settlement_transfer` tidak mengunci `business_units`**; hanya lock `app_settings.book_year`
  dan `LOCK IN SHARE MODE` pada akun COA. Perubahan master unit/akun bersamaan dapat memengaruhi
  validasi.
- **ID perantara default `110012` untuk RAK**; `110012` harus ada di COA untuk transfer default.
  `settlement_transfer_intermediary_accounts()` hanya menampilkan akun yang ada di COA; bila
  `110012` tidak ada, UI mungkin menawarkan `110011` tetapi default backend tetap `110012` bila
  field tidak dikirim.
- **Tidak ada fitur edit/hapus/reversal untuk `fund_transfers` maupun settlement QRIS**; koreksi
  harus lewat transaksi baru (RAK balik) atau tidak tersedia untuk settlement (harus hati-hati).
- **`post_fund_journal` tidak memverifikasi keseimbangan jurnal** sebelum insert; jika pemanggil
  mengirim baris tidak seimbang, DB tidak menolak total (hanya CHECK per baris), sehingga bisa
  menghasilkan jurnal tidak seimbang. Semua pemanggil saat ini mengirim baris seimbang.
- **`post_fund_journal` memakai `LOCK IN SHARE MODE` untuk akun**, bukan `FOR UPDATE`; pembacaan
  akun tidak mengunci penulisan lain pada akun yang sama. Perubahan COA bersamaan masih bisa
  terjadi.
