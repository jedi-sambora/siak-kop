<?php
require_once __DIR__ . '/purchase-returns.php';

function po_can_invoice($user)
{
    return in_array($user['role_code'], array('ACCOUNTING', 'PAJAK'), true);
}

function po_post_invoice($input, $user)
{
    if (!po_can_invoice($user)) {
        throw new UnexpectedValueException('Hanya Accounting atau Admin Pajak yang dapat mencatat tagihan.');
    }
    $field = function ($key) use ($input) {
        return isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : '';
    };
    $id = $field('id');
    $revision = $field('revision');
    $date = $field('invoice_date');
    $supplierNumber = $field('supplier_invoice_number');
    $taxNumber = $field('tax_invoice_number');
    $amount = $field('invoice_total');
    $returns = json_decode($field('returns'), true);
    $adjustments = array_key_exists('adjustments', $input) ? json_decode($field('adjustments')) : array();
    if (!preg_match('/\A[1-9][0-9]{0,18}\z/', $id) || !ctype_digit($revision)) {
        throw new InvalidArgumentException('Versi dokumen tidak valid.');
    }
    if (!po_valid_date($date) || $date > date('Y-m-d') || (int) substr($date, 0, 4) !== coa_book_year()) {
        throw new InvalidArgumentException('Tanggal invoice harus valid, tidak melewati hari ini, dan berada pada tahun buku aktif.');
    }
    if (!preg_match('/\A[^\p{C}]{1,80}\z/u', $supplierNumber) || !preg_match('/\A[^\p{C}]{0,80}\z/u', $taxNumber)
        || !preg_match('/\A[0-9]{1,18}(?:\.[0-9]{1,2})?\z/', $amount)
        || !is_array($returns) || !$returns || count($returns) > 100) {
        throw new InvalidArgumentException('Periksa nomor invoice, e-Faktur, nilai tagihan, dan rincian retur.');
    }

    if (!is_array($adjustments) || count($adjustments) > 100) {
        throw new InvalidArgumentException('Rincian selisih invoice tidak valid.');
    }
    $adjustmentAmounts = array();
    foreach ($adjustments as $line) {
        $account = $line->account_code ?? null;
        $value = $line->amount ?? null;
        if (!is_string($account) || !preg_match('/\A[^\p{C}]{1,6}\z/u', $account)
            || !is_string($value) || !preg_match('/\A[0-9]{1,18}(?:\.[0-9]{1,2})?\z/', $value)
            || !preg_match('/[1-9]/', $value)) {
            throw new InvalidArgumentException('Pilih akun dan isi nominal positif pada setiap baris selisih.');
        }
        $adjustmentAmounts[] = $value;
    }

    $number = '';
    db_transaction(function () use ($id, $revision, $date, $supplierNumber, $taxNumber, $amount, $returns,
        $adjustments, $adjustmentAmounts, $user, &$number) {
        $order = query('SELECT document_number, supplier_code, pkp_status, ppn_percent, status, revision, unit_code
            FROM purchase_orders WHERE id = ? FOR UPDATE', array($id))->fields;
        if (!$order || $order['status'] !== 'RECEIVED_GR' || (string) $order['revision'] !== $revision) {
            throw new DomainException('PO sudah berubah atau belum diterima. Muat ulang daftar PO.');
        }
        inventory_lock_unit($order['unit_code']);
        $receipt = query('SELECT receipt_date, dpp FROM goods_receipts WHERE order_id = ?', array($id))->fields;
        if (!$receipt || $date < $receipt['receipt_date']) {
            throw new InvalidArgumentException('Tanggal invoice tidak boleh sebelum tanggal BAPB.');
        }
        if (($order['pkp_status'] === 'PKP') !== ($taxNumber !== '')) {
            throw new InvalidArgumentException('Nomor e-Faktur wajib untuk supplier PKP dan kosong untuk NON-PKP.');
        }
        if (query('SELECT order_id FROM supplier_invoices WHERE supplier_code = ? AND supplier_invoice_number = ? FOR UPDATE',
            array($order['supplier_code'], $supplierNumber))->fields) {
            throw new DomainException('Nomor invoice sudah digunakan untuk supplier ini.');
        }
        $supplier = query('SELECT payment_days FROM suppliers WHERE code = ? FOR SHARE', array($order['supplier_code']))->fields;
        $days = (int) $supplier['payment_days'];
        $dueDate = (new DateTimeImmutable($date))->modify('+' . $days . ' days')->format('Y-m-d');
        $priorReturns = po_return_summary($id);
        if ($priorReturns['last_date'] && $date < $priorReturns['last_date']) {
            throw new InvalidArgumentException('Tanggal invoice tidak boleh sebelum tanggal retur terakhir.');
        }
        $returnRows = po_validate_return_rows($id, $order['unit_code'], $date, $returns);
        $number = next_document_number('INV', substr($date, 0, 4), substr($date, 5, 2));
        $additionalReturn = po_post_return_movements('PO_RETURN', $number, $date, $order['unit_code'], $returnRows);
        $values = query('SELECT remaining, returned, remaining - CAST(? AS DECIMAL(20,2)) AS net
            FROM (SELECT CAST(? AS DECIMAL(20,2)) - CAST(? AS DECIMAL(20,2)) AS remaining,
                CAST(? AS DECIMAL(20,2)) + CAST(? AS DECIMAL(20,2)) AS returned) AS return_totals',
            array($additionalReturn, $receipt['dpp'], $priorReturns['dpp'], $priorReturns['dpp'], $additionalReturn))->fields;
        $net = $values['net'];
        $ppn = query('SELECT ROUND(CAST(? AS DECIMAL(20,2)) * CAST(? AS DECIMAL(9,6)) / 100, 2) AS amount',
            array($net, $order['pkp_status'] === 'PKP' ? $order['ppn_percent'] : '0'))->fields['amount'];
        $allocated = $adjustmentAmounts ? implode(' + ', array_fill(0, count($adjustmentAmounts), 'CAST(? AS DECIMAL(20,2))')) : '0.00';
        $totals = query('SELECT total, submitted, submitted > total AS debit_adjustment,
            ABS(submitted - total) = (' . $allocated . ') AS balanced
            FROM (SELECT CAST(? AS DECIMAL(20,2)) + CAST(? AS DECIMAL(20,2)) AS total,
                CAST(? AS DECIMAL(20,2)) AS submitted) AS invoice_totals',
            array_merge($adjustmentAmounts, array($net, $ppn, $amount)))->fields;
        if (!(int) $totals['balanced']) {
            throw new InvalidArgumentException('Jumlah alokasi harus sama dengan selisih total invoice supplier dan hasil pencocokan PO/BAPB.');
        }
        $entries = array();
        if ((float) $values['remaining'] > 0) $entries[] = array('210040', $values['remaining'], '0');
        if ((float) $additionalReturn > 0) $entries[] = array('110017', '0', $additionalReturn);
        if ((float) $ppn > 0) $entries[] = array('110025', $ppn, '0');
        if ((float) $totals['submitted'] > 0) $entries[] = array('210039', '0', $totals['submitted']);
        foreach ($adjustments as $line) {
            $entries[] = (int) $totals['debit_adjustment']
                ? array($line->account_code, $line->amount, '0')
                : array($line->account_code, '0', $line->amount);
        }
        $journal = post_fund_journal('PO_INVOICE', $number, $date, 'Invoice pembelian ' . $order['document_number'], $entries, $order['unit_code']);
        query('INSERT INTO supplier_invoices (order_id, document_number, supplier_code, supplier_invoice_number, invoice_date,
            tax_invoice_number, payment_days, due_date, receipt_dpp, return_dpp, net_dpp, ppn, total, supplier_total, journal_id, recorded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array($id, $number, $order['supplier_code'], $supplierNumber, $date, $taxNumber === '' ? null : $taxNumber,
                $days, $dueDate, $receipt['dpp'], $values['returned'], $net, $ppn, $totals['total'], $totals['submitted'], $journal, $user['id']));
        query("UPDATE purchase_orders SET status = 'INVOICED', revision = revision + 1 WHERE id = ?", array($id));
        audit($user['id'], 'PO_INVOICE', $number);
    });
    return $number;
}

function po_invoice($id)
{
    $invoice = query('SELECT document_number, supplier_invoice_number, invoice_date, tax_invoice_number, due_date,
        receipt_dpp, return_dpp, net_dpp, ppn, total AS matched_total, COALESCE(supplier_total, total) AS total, journal_id
        FROM supplier_invoices WHERE order_id = ?', array($id))->fields;
    if (!$invoice) return null;
    $invoice['journal'] = po_journal_lines($invoice['journal_id']);
    unset($invoice['journal_id']);
    return $invoice;
}
