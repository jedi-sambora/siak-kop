<?php
require_once __DIR__ . '/business-units.php';
require_once __DIR__ . '/pos-bills.php';

const SETTLEMENT_INTERMEDIARY_ACCOUNT = '110012';

function settlement_units()
{
    return business_units();
}

function settlement_transfer_accounts($lock = false)
{
    $sql = "SELECT code, name FROM coa_accounts
        WHERE category = 'ASET' AND code IN ('110001', '110002', '110003', '110004', '110005',
            '110006', '110007', '110008', '110009', '110010') ORDER BY code";
    return query($sql . ($lock ? ' LOCK IN SHARE MODE' : ''))->GetArray();
}

function settlement_transfer_intermediary_accounts()
{
    return query('SELECT code, name FROM coa_accounts WHERE code IN (?, ?) ORDER BY code DESC',
        array(SETTLEMENT_INTERMEDIARY_ACCOUNT, QRIS_INTERMEDIARY_ACCOUNT))->GetArray();
}

function settlement_history_rows($view, $offset = null)
{
    if ($view === 'RAK') {
        $sql = 'SELECT t.document_number, t.transfer_date, t.from_unit, t.from_account, a.name AS from_name,
            t.to_unit, t.to_account, b.name AS to_name, t.amount, t.description,
            l.account_code AS intermediary_code, c.name AS intermediary_name, CAST(t.journal_id AS CHAR) AS journal_id
            FROM fund_transfers t JOIN coa_accounts a ON a.code = t.from_account
            JOIN coa_accounts b ON b.code = t.to_account
            LEFT JOIN journal_lines l ON l.journal_id = t.journal_id AND l.line_number = 1
            LEFT JOIN coa_accounts c ON c.code = l.account_code
            ORDER BY t.transfer_date DESC, t.document_number DESC';
        $parameters = false;
    } elseif (in_array($view, array('PENDING', 'SETTLED'), true)) {
        $sql = "SELECT q.*, u.name AS unit_name FROM (
            SELECT 'POS' AS source, s.id, s.document_number, s.sale_date AS source_date, s.customer_name AS party,
                e.business_unit_code AS unit_code, q.amount AS gross, q.status, p.document_number AS settlement_number, p.payment_date, p.fee,
                p.net, p.account_code, p.payment_reference, CAST(p.journal_id AS CHAR) AS journal_id
            FROM pos_qris_queue q JOIN pos_sales s ON s.id = q.sale_id
            JOIN journal_entries e ON e.id = s.journal_id
            LEFT JOIN pos_bill_payments p ON p.sale_id = s.id AND p.action_type = 'SETTLE_QRIS'
            UNION ALL
            SELECT 'USP', t.id, t.document_number, t.transaction_date, t.member_name, e.business_unit_code, t.net_cash,
                IF(p.transaction_id IS NULL, 'PENDING', 'SETTLED'), p.document_number, p.payment_date, p.fee,
                p.net, p.account_code, p.payment_reference, CAST(p.journal_id AS CHAR)
            FROM usp_transactions t JOIN journal_entries e ON e.id = t.journal_id
            LEFT JOIN usp_qris_settlements p ON p.transaction_id = t.id
            WHERE t.payment_method = 'QRIS' AND t.posting_rule IN ('DEPOSIT', 'REPAYMENT')
        ) q LEFT JOIN business_units u ON u.code = q.unit_code
        WHERE q.status = ? ORDER BY COALESCE(q.payment_date, q.source_date) DESC, q.source, q.id DESC";
        $parameters = array($view);
    } else {
        throw new InvalidArgumentException('Pilih daftar settlement atau ayat silang.');
    }
    if ($offset !== null) $sql .= ' LIMIT 51 OFFSET ' . (int) $offset;
    return query($sql, $parameters);
}

function settlement_history($view, $page)
{
    if (!is_string($page) || !preg_match('/\A[1-9][0-9]{0,6}\z/', $page)) {
        throw new InvalidArgumentException('Halaman riwayat tidak valid.');
    }
    $offset = ((int) $page - 1) * 50;
    $rows = settlement_history_rows($view, $offset)->GetArray();
    $hasMore = count($rows) > 50;
    if ($hasMore) array_pop($rows);
    return array('rows' => $rows, 'has_more' => $hasMore);
}

function settlement_posting_date($date)
{
    if (!po_valid_date($date) || $date > date('Y-m-d') || (int) substr($date, 0, 4) !== coa_book_year()) {
        throw new InvalidArgumentException('Tanggal pencatatan harus valid, tidak melewati hari ini, dan berada pada tahun buku aktif.');
    }
}

function settlement_usp_qris($input, $userId)
{
    $id = $input['id'] ?? '';
    $date = $input['payment_date'] ?? '';
    $account = $input['account_code'] ?? '';
    $intermediary = $input['intermediary_account'] ?? QRIS_INTERMEDIARY_ACCOUNT;
    $reference = trim($input['payment_reference'] ?? '');
    $fee = trim($input['fee'] ?? '');
    if (!preg_match('/\A[1-9][0-9]{0,18}\z/', $id)) throw new InvalidArgumentException('Dokumen USP tidak valid.');
    settlement_posting_date($date);
    if (!preg_match('/\A[^\p{C}]{0,80}\z/u', $reference)) throw new InvalidArgumentException('Referensi pembayaran maksimal 80 karakter.');

    $number = '';
    db_transaction(function () use ($id, $date, $account, $intermediary, $reference, $fee, $userId, &$number) {
        $transaction = query("SELECT t.document_number, t.transaction_date, t.net_cash, e.business_unit_code
            FROM usp_transactions t JOIN journal_entries e ON e.id = t.journal_id
            WHERE t.id = ? AND t.payment_method = 'QRIS' AND t.posting_rule IN ('DEPOSIT', 'REPAYMENT') FOR UPDATE OF t", array($id))->fields;
        if (!$transaction) throw new DomainException('Penerimaan QRIS USP tidak ditemukan.');
        if ($date < $transaction['transaction_date']) throw new InvalidArgumentException('Tanggal settlement tidak boleh sebelum tanggal transaksi.');
        if (query('SELECT transaction_id FROM usp_qris_settlements WHERE transaction_id = ?', array($id))->fields) {
            throw new DomainException('QRIS USP sudah dicairkan. Muat ulang daftar transaksi.');
        }
        if ($account === '110009' || !po_payment_accounts($account)) throw new InvalidArgumentException('Pilih akun bank tujuan.');
        $gross = $transaction['net_cash'];
        $totals = fund_qris_totals($gross, $fee);
        $number = next_document_number('QRIS', substr($date, 0, 4), substr($date, 5, 2));
        $journalId = post_fund_journal('USP_QRIS', $number, $date, 'Settlement QRIS ' . $transaction['document_number'],
            fund_qris_entries($account, $gross, $totals, $intermediary), $transaction['business_unit_code']);
        query('INSERT INTO usp_qris_settlements (transaction_id, document_number, payment_date, account_code, gross, fee,
            net, payment_reference, journal_id, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array($id, $number, $date, $account, $gross, $totals['fee'], $totals['net'], $reference, $journalId, $userId));
        audit($userId, 'USP_QRIS', $number);
    });
    return $number;
}

function settlement_transfer($input, $userId)
{
    $date = $input['transfer_date'] ?? '';
    $key = $input['request_key'] ?? '';
    $fromUnit = $input['from_unit'] ?? '';
    $toUnit = $input['to_unit'] ?? '';
    $from = $input['from_account'] ?? '';
    $to = $input['to_account'] ?? '';
    $intermediary = $input['intermediary_account'] ?? SETTLEMENT_INTERMEDIARY_ACCOUNT;
    $amount = trim($input['amount'] ?? '');
    $description = trim($input['description'] ?? '');

    if (!preg_match('/\A[a-f0-9]{32}\z/', $key)) throw new InvalidArgumentException('Permintaan simpan tidak valid.');
    if (!po_valid_date($date)) throw new InvalidArgumentException('Tanggal pemindahan dana tidak valid.');
    if (!in_array($fromUnit, settlement_units(), true) || !in_array($toUnit, settlement_units(), true)) {
        throw new InvalidArgumentException('Pilih unit pengirim dan unit penerima.');
    }
    if ($from === $to) throw new InvalidArgumentException('Akun pengirim dan akun penerima harus berbeda.');
    if (!in_array($intermediary, array(SETTLEMENT_INTERMEDIARY_ACCOUNT, QRIS_INTERMEDIARY_ACCOUNT), true)) {
        throw new InvalidArgumentException('Pilih akun perantara RAK yang tersedia.');
    }
    if (!preg_match('/\A[0-9]{1,18}(?:\.[0-9]{1,2})?\z/', $amount) || (float) $amount <= 0) {
        throw new InvalidArgumentException('Nominal transfer harus lebih dari nol dan maksimal dua angka desimal.');
    }
    if (!preg_match('/\A[^\p{C}]{1,200}\z/u', $description)) {
        throw new InvalidArgumentException('Isi keterangan transfer, maksimal 200 karakter.');
    }
    $number = '';
    db_transaction(function () use ($date, $key, $fromUnit, $toUnit, $from, $to, $intermediary, $amount, $description, $userId, &$number) {
        query("SELECT setting_key FROM app_settings WHERE setting_key = 'book_year' FOR UPDATE");
        $previous = query('SELECT t.document_number, (recorded_by = ? AND transfer_date = ? AND from_unit = ?
            AND to_unit = ? AND from_account = ? AND to_account = ? AND amount = CAST(? AS DECIMAL(20,2))
            AND BINARY description = ? AND l.account_code = ?) AS same_transfer FROM fund_transfers t
            LEFT JOIN journal_lines l ON l.journal_id = t.journal_id AND l.line_number = 1
            WHERE t.request_key = ?',
            array($userId, $date, $fromUnit, $toUnit, $from, $to, $amount, $description, $intermediary, $key))->fields;
        if ($previous) {
            if (!$previous['same_transfer']) throw new DomainException('Permintaan simpan sudah digunakan untuk transfer lain.');
            $number = $previous['document_number'];
            return;
        }
        settlement_posting_date($date);
        $accounts = array_column(settlement_transfer_accounts(true), 'code');
        if (!in_array($from, $accounts, true) || !in_array($to, $accounts, true)) {
            throw new InvalidArgumentException('Pilih akun kas atau bank untuk kedua sisi transfer.');
        }
        $number = next_document_number('RAK', substr($date, 0, 4), substr($date, 5, 2));
        $journalId = post_fund_journal('RAK', $number, $date, $description, array(
            array($intermediary, $amount, '0'),
            array($from, '0', $amount),
            array($to, $amount, '0'),
            array($intermediary, '0', $amount)
        ));
        query('INSERT INTO fund_transfers (document_number, request_key, transfer_date, from_unit, from_account,
            to_unit, to_account, amount, description, journal_id, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array($number, $key, $date, $fromUnit, $from, $toUnit, $to, $amount, $description, $journalId, $userId));
        audit($userId, 'RAK', $number);
    });
    return $number;
}
