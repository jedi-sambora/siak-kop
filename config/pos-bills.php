<?php
require_once __DIR__ . '/supplier-payments.php';
require_once __DIR__ . '/fund-posting.php';
require_once __DIR__ . '/inventory.php';

function pos_sale_unit_hint($id)
{
    $row = query("SELECT COALESCE(j.business_unit_code, 'UNIT TOKO') AS unit_code FROM pos_sales s
        LEFT JOIN journal_entries j ON j.id = s.journal_id WHERE s.id = ?", array($id))->fields;
    if (!$row) throw new DomainException('Penjualan sudah dihapus. Muat ulang riwayat.');
    return $row['unit_code'];
}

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
    $intermediary = $input['intermediary_account'] ?? QRIS_INTERMEDIARY_ACCOUNT;
    if ($settlement && !$canSettle) {
        throw new UnexpectedValueException('Anda tidak memiliki akses untuk mencatat settlement QRIS.');
    }
    if (!po_valid_date($date) || $date > date('Y-m-d') || (int) substr($date, 0, 4) !== coa_book_year()) {
        throw new InvalidArgumentException('Tanggal pencatatan harus valid, tidak melewati hari ini, dan berada pada tahun buku aktif.');
    }
    if (!preg_match('/\A[^\p{C}]{0,80}\z/u', $reference)) {
        throw new InvalidArgumentException('Referensi pembayaran maksimal 80 karakter.');
    }
    $unit = pos_sale_unit_hint($id);
    $number = '';
    db_transaction(function () use ($id, $unit, $settlement, $date, $account, $intermediary, $reference, $fee, $userId, &$number) {
        inventory_lock_unit($unit);
        $sale = query('SELECT s.document_number, s.sale_date, s.payment_method, s.customer_code, COALESCE(e.business_unit_code, ?) AS business_unit_code
            FROM pos_sales s JOIN journal_entries e ON e.id = s.journal_id WHERE s.id = ? FOR UPDATE OF s',
            array('UNIT TOKO', $id))->fields;
        if (!$sale || $sale['payment_method'] !== ($settlement ? 'QRIS' : 'KREDIT')) {
            throw new DomainException('Metode bayar transaksi tidak sesuai dengan aksi.');
        }
        if ($unit !== $sale['business_unit_code']) throw new DomainException('Unit penjualan sudah berubah. Muat ulang transaksi.');
        if ($date < $sale['sale_date']) throw new InvalidArgumentException('Tanggal pencatatan tidak boleh sebelum tanggal penjualan.');
        if ($settlement) {
            $bill = query("SELECT amount AS gross FROM pos_qris_queue WHERE sale_id = ? AND status = 'PENDING' FOR UPDATE",
                array($id))->fields;
        } else {
            query('SELECT code FROM customers WHERE code = ? FOR UPDATE', array($sale['customer_code']));
            $bill = query('SELECT open_amount AS gross FROM pos_receivables WHERE sale_id = ? AND open_amount > 0 FOR UPDATE',
                array($id))->fields;
        }
        if (!$bill) throw new DomainException('Status tagihan sudah berubah. Muat ulang daftar transaksi.');
        if (($settlement && $account === '110009') || !po_payment_accounts($account)) {
            throw new InvalidArgumentException($settlement ? 'Pilih akun bank tujuan.' : 'Pilih akun kas atau bank penerima.');
        }
        $totals = $settlement ? fund_qris_totals($bill['gross'], $fee) : array('fee' => '0', 'net' => $bill['gross']);
        $kind = $settlement ? 'SETTLE_QRIS' : 'RECEIVE_AR';
        $source = $settlement ? 'POS_QRIS' : 'POS_AR';
        $number = next_document_number($settlement ? 'QRIS' : 'AR', substr($date, 0, 4), substr($date, 5, 2));
        $entries = $settlement ? fund_qris_entries($account, $bill['gross'], $totals, $intermediary)
            : array(array($account, $bill['gross'], '0'), array('110013', '0', $bill['gross']));
        $journalId = post_fund_journal($source, $number, $date,
            ($settlement ? 'Settlement QRIS ' : 'Penerimaan piutang ') . $sale['document_number'], $entries, $sale['business_unit_code']);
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
