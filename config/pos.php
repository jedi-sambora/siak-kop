<?php
require_once __DIR__ . '/inventory.php';

function pos_sale_types()
{
    return array('UMUM' => '410056', 'NON_OMI' => '410057', 'OMI' => '410058');
}

function pos_payment_methods()
{
    return array('TUNAI' => '110009', 'BANK' => '110001', 'QRIS' => '110011', 'KREDIT' => '110013');
}

function pos_validate($input)
{
    $key = $input['request_key'] ?? '';
    $code = $input['customer_code'] ?? '';
    $type = $input['sale_type'] ?? '';
    $payment = $input['payment_method'] ?? '';
    $raw = $input['lines'] ?? '';
    $lines = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/', $key)
        || !is_string($code) || !preg_match('/\A[A-Z0-9][A-Z0-9-]{0,31}\z/', $code)
        || !is_string($type) || !isset(pos_sale_types()[$type])
        || !is_string($payment) || !isset(pos_payment_methods()[$payment])) {
        throw new InvalidArgumentException('Periksa customer, jenis penjualan, dan metode bayar.');
    }
    return array('key' => $key, 'customer' => $code, 'type' => $type, 'payment' => $payment,
        'lines' => purchase_validate_lines($lines));
}

function pos_save($sale, $userId)
{
    $number = '';
    db_transaction(function () use ($sale, $userId, &$number) {
        query('SELECT id_user FROM `user` WHERE id_user = ? FOR UPDATE', array($userId));
        $existing = query('SELECT document_number, recorded_by FROM pos_sales WHERE request_key = ? FOR SHARE', array($sale['key']))->fields;
        if ($existing) {
            if ((string) $existing['recorded_by'] !== (string) $userId) throw new DomainException('Percobaan simpan tidak valid.');
            $number = $existing['document_number'];
            return;
        }
        $date = date('Y-m-d');
        if ((int) substr($date, 0, 4) !== coa_book_year()) throw new DomainException('Tanggal penjualan harus berada pada tahun buku aktif.');

        $customer = query('SELECT code, name, category, pkp_status, credit_limit, payment_days, credit_allowed
            FROM customers WHERE code = ? FOR UPDATE', array($sale['customer']))->fields;
        if (!$customer) throw new InvalidArgumentException('Customer tidak ditemukan.');
        $credit = $sale['payment'] === 'KREDIT';
        if ($credit && ($customer['category'] === 'UMUM' || !(int) $customer['credit_allowed'])) {
            throw new InvalidArgumentException('Customer ini tidak diizinkan bertransaksi kredit.');
        }
        $lines = $sale['lines'];
        usort($lines, function ($a, $b) { return strcmp($a['sku'], $b['sku']); });
        $items = array();
        foreach ($lines as $line) {
            $item = query('SELECT sku, name, unit, active FROM items WHERE sku = ? FOR UPDATE', array($line['sku']))->fields;
            if (!$item || !(int) $item['active']) throw new InvalidArgumentException('Barang ' . $line['sku'] . ' tidak ditemukan atau nonaktif.');
            if (!inventory_has_quantity($item['sku'], $item['unit'], $line['quantity'])) {
                throw new InvalidArgumentException('Stok ' . $line['sku'] . ' tidak mencukupi.');
            }
            $items[$line['sku']] = $item;
        }
        $number = next_document_number('POS', substr($date, 0, 4), substr($date, 5, 2));
        query('INSERT INTO pos_sales (document_number, request_key, sale_date, customer_code, customer_name,
            sale_type, payment_method, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            array($number, $sale['key'], $date, $customer['code'], $customer['name'], $sale['type'], $sale['payment'], $userId));
        $id = (string) db()->Insert_ID();
        foreach ($sale['lines'] as $index => $line) {
            $item = $items[$line['sku']];
            query('INSERT INTO pos_sale_lines (sale_id, line_number, sku, item_name, unit_code, quantity, unit_price)
                VALUES (?, ?, ?, ?, ?, ?, ?)',
                array($id, $index + 1, $item['sku'], $item['name'], $item['unit'], $line['quantity'], $line['unit_price']));
        }
        $totals = query('SELECT SUM(line_total) AS dpp, ROUND(SUM(line_total) * CAST(? AS DECIMAL(9,6)) / 100, 2) AS ppn,
            ROUND(SUM(line_total) * 0.80, 2) AS hpp FROM pos_sale_lines WHERE sale_id = ?', array(po_ppn_rate(), $id))->fields;
        if ((float) $totals['dpp'] <= 0) throw new InvalidArgumentException('DPP penjualan harus lebih dari nol.');
        $gross = query('SELECT CAST(? AS DECIMAL(20,2)) + CAST(? AS DECIMAL(20,2)) AS total', array($totals['dpp'], $totals['ppn']))->fields['total'];
        if ($credit) {
            $limit = query('SELECT COALESCE(SUM(open_amount), 0) + CAST(? AS DECIMAL(20,2)) <= CAST(? AS DECIMAL(14,2)) AS enough
                FROM pos_receivables WHERE customer_code = ? FOR UPDATE', array($gross, $customer['credit_limit'], $customer['code']))->fields;
            if (!(int) $limit['enough']) throw new InvalidArgumentException('Total penjualan melebihi sisa limit kredit customer.');
            $due = (new DateTimeImmutable($date))->modify('+' . (int) $customer['payment_days'] . ' days')->format('Y-m-d');
            query('INSERT INTO pos_receivables (sale_id, customer_code, due_date, open_amount) VALUES (?, ?, ?, ?)',
                array($id, $customer['code'], $due, $gross));
        } elseif ($sale['payment'] === 'QRIS') {
            query('INSERT INTO pos_qris_queue (sale_id, amount) VALUES (?, ?)', array($id, $gross));
        }
        $entries = array(array(pos_payment_methods()[$sale['payment']], $gross, '0'),
            array(pos_sale_types()[$sale['type']], '0', $totals['dpp']));
        if ((float) $totals['ppn'] > 0) $entries[] = array($customer['pkp_status'] === 'PKP' ? '210037' : '210038', '0', $totals['ppn']);
        if ((float) $totals['hpp'] > 0) {
            $entries[] = array('410070', $totals['hpp'], '0');
            $entries[] = array('110017', '0', $totals['hpp']);
        }
        foreach ($entries as $entry) {
            if (!query('SELECT code FROM coa_accounts WHERE code = ?', array($entry[0]))->fields) {
                throw new DomainException('Akun jurnal ' . $entry[0] . ' belum tersedia di Master COA.');
            }
        }
        query('INSERT INTO journal_entries (source_type, source_number, journal_date, description) VALUES (?, ?, ?, ?)',
            array('POS', $number, $date, 'Penjualan toko ' . $number));
        $journal = (string) db()->Insert_ID();
        foreach ($entries as $index => $entry) {
            query('INSERT INTO journal_lines (journal_id, line_number, account_code, debit, credit) VALUES (?, ?, ?, ?, ?)',
                array_merge(array($journal, $index + 1), $entry));
        }
        // Allocate the rounded HPP total across lines using cumulative differences.
        query("INSERT INTO inventory_movements (source_type, source_number, source_line, movement_date, sku, unit_code, quantity, dpp)
            SELECT 'POS', ?, line_number, ?, sku, unit_code, -quantity,
                ROUND((SUM(line_total) OVER (ORDER BY line_number) - line_total) * 0.80, 2)
                    - ROUND(SUM(line_total) OVER (ORDER BY line_number) * 0.80, 2)
            FROM pos_sale_lines WHERE sale_id = ?", array($number, $date, $id));
        query('UPDATE pos_sales SET dpp = ?, ppn = ?, hpp = ?, journal_id = ? WHERE id = ?',
            array($totals['dpp'], $totals['ppn'], $totals['hpp'], $journal, $id));
        audit($userId, 'POS_SALE', $number);
    });
    return $number;
}
