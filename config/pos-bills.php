<?php
require_once __DIR__ . '/supplier-payments.php';

function pos_close_bill($input, $userId, $canSettle)
{
    $field = function ($key) use ($input) {
        return isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : '';
    };
    $id = $field('id');
    $action = $field('action');
    $date = $field('payment_date');
    $account = $field('account_code');
    $reference = $field('payment_reference');
    $fee = $field('fee');
    if (!in_array($action, array('receive_ar', 'settle_qris'), true) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $id)) {
        throw new InvalidArgumentException('Aksi atau dokumen POS tidak valid.');
    }
    $settlement = $action === 'settle_qris';
    if ($settlement && !$canSettle) {
        throw new UnexpectedValueException('Anda tidak memiliki akses untuk mencatat settlement QRIS.');
    }
    if (!po_valid_date($date) || $date > date('Y-m-d') || (int) substr($date, 0, 4) !== coa_book_year()) {
        throw new InvalidArgumentException('Tanggal pencatatan harus valid, tidak melewati hari ini, dan berada pada tahun buku aktif.');
    }
    if (!preg_match('/\A[^\p{C}]{0,80}\z/u', $reference)) {
        throw new InvalidArgumentException('Referensi pembayaran maksimal 80 karakter.');
    }
    if ($settlement && !preg_match('/\A[0-9]{1,18}(?:\.[0-9]{1,2})?\z/', $fee)) {
        throw new InvalidArgumentException('Isi potongan MDR yang valid, gunakan nol jika tanpa potongan.');
    }
    if (!$settlement) $fee = '0';
    $number = '';
    db_transaction(function () use ($id, $settlement, $date, $account, $reference, $fee, $userId, &$number) {
        $sale = query('SELECT document_number, sale_date, payment_method, customer_code FROM pos_sales WHERE id = ? FOR UPDATE',
            array($id))->fields;
        if (!$sale || $sale['payment_method'] !== ($settlement ? 'QRIS' : 'KREDIT')) {
            throw new DomainException('Metode bayar transaksi tidak sesuai dengan aksi.');
        }
        if ($date < $sale['sale_date']) throw new InvalidArgumentException('Tanggal pencatatan tidak boleh sebelum tanggal penjualan.');
        if ($settlement) {
            $bill = query("SELECT amount AS gross FROM pos_qris_queue WHERE sale_id = ? AND status = 'PENDING' FOR UPDATE",
                array($id))->fields;
        } else {
            query('SELECT code FROM customers WHERE code = ? FOR UPDATE', array($sale['customer_code']));
            $bill = query('SELECT open_amount AS gross FROM pos_receivables WHERE sale_id = ? AND open_amount > 0 FOR UPDATE',
                array($id))->fields;
        }
        if (!$bill) throw new DomainException('Status tagihan sudah berubah. Muat ulang riwayat POS.');
        if (($settlement && $account === '110009') || !po_payment_accounts($account)) {
            throw new InvalidArgumentException($settlement ? 'Pilih akun bank tujuan.' : 'Pilih akun kas atau bank penerima.');
        }
        $totals = query('SELECT CAST(? AS DECIMAL(20,2)) AS fee,
            CAST(? AS DECIMAL(20,2)) - CAST(? AS DECIMAL(20,2)) AS net',
            array($fee, $bill['gross'], $fee))->fields;
        if ((float) $totals['net'] <= 0) throw new InvalidArgumentException('Potongan MDR harus lebih kecil dari nilai transaksi QRIS.');

        $kind = $settlement ? 'SETTLE_QRIS' : 'RECEIVE_AR';
        $source = $settlement ? 'POS_QRIS' : 'POS_AR';
        $number = next_document_number($settlement ? 'QRIS' : 'AR', substr($date, 0, 4), substr($date, 5, 2));
        $entries = array(array($account, $totals['net'], '0'));
        if ((float) $totals['fee'] > 0) $entries[] = array('510102', $totals['fee'], '0');
        $entries[] = array($settlement ? '110011' : '110013', '0', $bill['gross']);
        foreach ($entries as $entry) {
            if (!query('SELECT code FROM coa_accounts WHERE code = ?', array($entry[0]))->fields) {
                throw new DomainException('Akun jurnal ' . $entry[0] . ' belum tersedia di Master COA.');
            }
        }
        query('INSERT INTO journal_entries (source_type, source_number, journal_date, description) VALUES (?, ?, ?, ?)',
            array($source, $number, $date, ($settlement ? 'Settlement QRIS ' : 'Penerimaan piutang ') . $sale['document_number']));
        $journalId = (string) db()->Insert_ID();
        foreach ($entries as $index => $entry) {
            query('INSERT INTO journal_lines (journal_id, line_number, account_code, debit, credit) VALUES (?, ?, ?, ?, ?)',
                array_merge(array($journalId, $index + 1), $entry));
        }
        query('INSERT INTO pos_bill_payments (sale_id, document_number, action_type, payment_date, account_code, gross,
            fee, net, payment_reference, journal_id, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array($id, $number, $kind, $date, $account, $bill['gross'], $totals['fee'], $totals['net'], $reference, $journalId, $userId));
        if ($settlement) {
            query("UPDATE pos_qris_queue SET status = 'SETTLED' WHERE sale_id = ?", array($id));
        } else {
            query('UPDATE pos_receivables SET open_amount = 0 WHERE sale_id = ?', array($id));
        }
        audit($userId, $source, $number);
    });
    return $number;
}

function pos_bill_payment($id)
{
    $payment = query('SELECT p.document_number, p.action_type, p.payment_date, p.account_code, a.name AS account_name, p.gross,
        p.fee, p.net, p.payment_reference, p.journal_id FROM pos_bill_payments p
        JOIN coa_accounts a ON a.code = p.account_code WHERE p.sale_id = ?', array($id))->fields;
    if (!$payment) return null;
    $payment['journal'] = po_journal_lines($payment['journal_id']);
    unset($payment['journal_id']);
    return $payment;
}
