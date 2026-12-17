<?php

function po_can_pay($user)
{
    return $user['role_code'] === 'ACCOUNTING';
}

function po_payment_accounts($code = null)
{
    $codes = array('110001', '110002', '110003', '110004', '110005', '110006', '110007', '110009');
    $sql = "SELECT code, name FROM coa_accounts WHERE category = 'ASET' AND code IN (?, ?, ?, ?, ?, ?, ?, ?)";
    if ($code !== null) {
        $codes[] = $code;
        return query($sql . ' AND code = ? LOCK IN SHARE MODE', $codes)->fields;
    }
    $accounts = array();
    foreach (query($sql . ' ORDER BY code', $codes) as $account) {
        $accounts[] = $account;
    }
    return $accounts;
}

function po_post_payment($input, $user)
{
    if (!po_can_pay($user)) {
        throw new UnexpectedValueException('Hanya Accounting yang dapat mencatat pelunasan.');
    }
    $field = function ($key) use ($input) {
        return isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : '';
    };
    $id = $field('id');
    $revision = $field('revision');
    $date = $field('payment_date');
    $account = $field('account_code');
    $reference = $field('payment_reference');
    if (!preg_match('/\A[1-9][0-9]{0,18}\z/', $id) || !ctype_digit($revision)) {
        throw new InvalidArgumentException('Versi dokumen tidak valid.');
    }
    if (!po_valid_date($date) || $date > date('Y-m-d') || (int) substr($date, 0, 4) !== coa_book_year()) {
        throw new InvalidArgumentException('Tanggal pelunasan harus valid, tidak melewati hari ini, dan berada pada tahun buku aktif.');
    }
    if (!preg_match('/\A[^\p{C}]{0,80}\z/u', $reference)) {
        throw new InvalidArgumentException('Referensi pembayaran maksimal 80 karakter.');
    }

    $number = '';
    db_transaction(function () use ($id, $revision, $date, $account, $reference, $user, &$number) {
        $order = query('SELECT status, revision, unit_code FROM purchase_orders WHERE id = ? FOR UPDATE', array($id))->fields;
        if (!$order || $order['status'] !== 'INVOICED' || (string) $order['revision'] !== $revision) {
            throw new DomainException('PO sudah berubah atau belum siap dilunasi. Muat ulang daftar PO.');
        }
        $invoice = query('SELECT document_number, invoice_date, COALESCE(supplier_total, total) AS total
            FROM supplier_invoices WHERE order_id = ?', array($id))->fields;
        if (!$invoice || $date < $invoice['invoice_date']) {
            throw new InvalidArgumentException('Tanggal pelunasan tidak boleh sebelum tanggal invoice.');
        }
        $amount = $invoice['total'];
        $hasAmount = $amount !== '0.00';
        if ($hasAmount && !po_payment_accounts($account)) {
            throw new InvalidArgumentException('Pilih akun Kas Toko atau Bank pembayar yang terdaftar.');
        }
        if (!$hasAmount && $account !== '') {
            throw new InvalidArgumentException('Tagihan nihil ditutup tanpa akun pembayar.');
        }
        $number = next_document_number('PAY', substr($date, 0, 4), substr($date, 5, 2));
        $journal = null;
        if ($hasAmount) {
            if (!query('SELECT code FROM coa_accounts WHERE code = ? FOR SHARE', array('210039'))->fields) {
                throw new DomainException('Akun Utang Usaha 210039 belum tersedia di Master COA.');
            }
            query('INSERT INTO journal_entries (source_type, source_number, journal_date, description, business_unit_code) VALUES (?, ?, ?, ?, ?)',
                array('PO_PAYMENT', $number, $date, 'Pelunasan invoice ' . $invoice['document_number'], $order['unit_code']));
            $journal = (string) db()->Insert_ID();
            query('INSERT INTO journal_lines (journal_id, line_number, account_code, debit, credit)
                VALUES (?, 1, ?, ?, 0), (?, 2, ?, 0, ?)',
                array($journal, '210039', $amount, $journal, $account, $amount));
        }
        query('INSERT INTO supplier_payments (order_id, document_number, payment_date, account_code, amount,
            payment_reference, journal_id, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            array($id, $number, $date, $hasAmount ? $account : null, $amount, $reference, $journal, $user['id']));
        query("UPDATE purchase_orders SET status = 'PAID', revision = revision + 1 WHERE id = ?", array($id));
        audit($user['id'], $hasAmount ? 'PO_PAYMENT' : 'PO_CLOSE_ZERO', $number);
    });
    return $number;
}

function po_payment($id)
{
    $payment = query('SELECT p.document_number, p.payment_date, p.account_code, c.name AS account_name,
        p.amount, p.payment_reference, p.journal_id FROM supplier_payments p
        LEFT JOIN coa_accounts c ON c.code = p.account_code WHERE p.order_id = ?', array($id))->fields;
    if (!$payment) return null;
    $payment['journal'] = $payment['journal_id'] === null ? array() : po_journal_lines($payment['journal_id']);
    unset($payment['journal_id']);
    return $payment;
}
