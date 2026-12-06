<?php
require_once __DIR__ . '/inventory.php';

const POS_HPP_PERCENT = 80;

function pos_sale_types()
{
    return array('UMUM' => '410056', 'NON_OMI' => '410057', 'OMI' => '410058');
}

function pos_payment_methods()
{
    return array('TUNAI' => '110009', 'BANK' => '110001', 'QRIS' => '110011', 'KREDIT' => '110013');
}

function pos_initial_bill_statuses()
{
    return array('TUNAI' => 'PAID', 'BANK' => 'PAID', 'QRIS' => 'PENDING', 'KREDIT' => 'OPEN');
}

function pos_validate_history_range($start, $end)
{
    if (!is_string($start) || !is_string($end) || !po_valid_date($start) || !po_valid_date($end)) {
        throw new InvalidArgumentException('Tanggal awal dan akhir harus valid dengan format YYYY-MM-DD.');
    }
    if ($start > $end) throw new InvalidArgumentException('Tanggal awal tidak boleh melewati tanggal akhir.');
}

function pos_history($start, $end, $page, $size = '100')
{
    pos_validate_history_range($start, $end);
    $page = filter_var($page, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
    if ($page === false) throw new InvalidArgumentException('Nomor halaman tidak valid.');
    if (!in_array($size, array('10', '20', '50', '100'), true)) {
        throw new InvalidArgumentException('Jumlah baris per halaman tidak valid.');
    }
    $size = (int) $size;

    $result = array();
    db_transaction(function () use ($start, $end, $page, $size, &$result) {
        $total = (int) query('SELECT COUNT(*) AS total FROM pos_sales WHERE sale_date BETWEEN ? AND ?',
            array($start, $end))->fields['total'];
        $pages = max(1, (int) ceil($total / $size));
        $page = min($page, $pages);
        $sales = array();
        foreach (pos_history_rows($start, $end, $size, ($page - 1) * $size) as $row) {
            $sales[] = $row;
        }
        $result = array('sales' => $sales, 'total' => $total, 'page' => $page, 'page_size' => $size, 'pages' => $pages);
    });
    return $result + array('date_from' => $start, 'date_to' => $end);
}

function pos_history_rows($start, $end, $size = null, $offset = 0)
{
    $sql = "SELECT CAST(s.id AS CHAR) AS id, s.document_number, s.sale_date, s.customer_name, s.sale_type,
        COALESCE(s.customer_category, c.category) AS customer_category,
        COALESCE(s.customer_pkp_status, CASE tax.account_code WHEN '210037' THEN 'PKP' WHEN '210038' THEN 'NON-PKP' END,
            c.pkp_status) AS customer_pkp_status,
        revenue.account_code AS sales_account_code, s.payment_method, s.transaction_description,
        s.dpp, s.ppn, s.dpp + s.ppn AS gross, s.hpp, debit.account_code AS debit_account_code, a.name AS debit_account_name,
        CASE s.payment_method WHEN 'QRIS' THEN COALESCE(q.status, 'PENDING')
            WHEN 'KREDIT' THEN CASE WHEN r.open_amount = 0 THEN 'PAID' ELSE 'OPEN' END ELSE 'PAID' END AS bill_status,
        r.due_date, b.document_number AS bill_document_number
        FROM pos_sales s JOIN customers c ON c.code = s.customer_code
        LEFT JOIN pos_qris_queue q ON q.sale_id = s.id
        LEFT JOIN pos_receivables r ON r.sale_id = s.id
        LEFT JOIN pos_bill_payments b ON b.sale_id = s.id
        LEFT JOIN journal_lines debit ON debit.journal_id = s.journal_id AND debit.line_number = 1
        LEFT JOIN journal_lines revenue ON revenue.journal_id = s.journal_id AND revenue.line_number = 2
        LEFT JOIN journal_lines tax ON tax.journal_id = s.journal_id AND tax.account_code IN ('210037', '210038')
        LEFT JOIN coa_accounts a ON a.code = debit.account_code
        WHERE s.sale_date BETWEEN ? AND ? ORDER BY s.sale_date DESC, s.id DESC";
    if ($size !== null) return query($sql . ' LIMIT ? OFFSET ?', array($start, $end, $size, $offset));
    return query($sql, array($start, $end));
}

function pos_validate($input)
{
    $key = $input['request_key'] ?? '';
    $code = $input['customer_code'] ?? '';
    $type = $input['sale_type'] ?? '';
    $payment = $input['payment_method'] ?? '';
    $billStatus = $input['bill_status'] ?? '';
    $date = $input['sale_date'] ?? '';
    $description = isset($input['transaction_description']) && is_string($input['transaction_description'])
        ? trim($input['transaction_description']) : '';
    $lines = $input['lines'] ?? '';
    if (!is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/', $key)
        || !is_string($code) || !preg_match('/\A[A-Z0-9][A-Z0-9-]{0,31}\z/', $code)
        || !is_string($type) || !isset(pos_sale_types()[$type])
        || !is_string($payment) || !isset(pos_payment_methods()[$payment])) {
        throw new InvalidArgumentException('Periksa customer, jenis penjualan, dan metode bayar.');
    }
    if ($billStatus !== pos_initial_bill_statuses()[$payment]) {
        throw new InvalidArgumentException('Status Tagihan awal harus sesuai dengan metode bayar.');
    }
    if (!is_string($date) || !po_valid_date($date) || $date > date('Y-m-d')) {
        throw new InvalidArgumentException('Tanggal penjualan harus valid dan tidak melewati hari ini (YYYY-MM-DD).');
    }
    if (!preg_match('/\A[^\p{C}]{1,240}\z/u', $description)) {
        throw new InvalidArgumentException('Isi keterangan transaksi, maksimal 240 karakter.');
    }
    return array('key' => $key, 'customer' => $code, 'type' => $type, 'payment' => $payment,
        'date' => $date, 'description' => $description,
        'lines' => purchase_validate_lines(is_string($lines) ? json_decode($lines, true) : null));
}

function pos_save_lines($id, $date, $lines)
{
    // Lock items in SKU order, while preserving their original order on the receipt.
    uasort($lines, static function ($left, $right) {
        return strcmp($left['sku'], $right['sku']);
    });
    foreach ($lines as $index => $line) {
        $item = query('SELECT sku, name, unit FROM items WHERE sku = ? AND active = 1 FOR UPDATE',
            array($line['sku']))->fields;
        if (!$item) {
            throw new InvalidArgumentException('Barang ' . $line['sku'] . ' tidak ditemukan atau nonaktif.');
        }
        if (!inventory_has_quantity($item['sku'], $item['unit'], $line['quantity'], $date)) {
            throw new InvalidArgumentException('Stok ' . $item['sku'] . ' tidak mencukupi pada atau setelah tanggal penjualan.');
        }
        query('INSERT INTO pos_sale_lines (sale_id, line_number, sku, item_name, unit_code, quantity, unit_price)
            VALUES (?, ?, ?, ?, ?, ?, ?)',
            array($id, $index + 1, $item['sku'], $item['name'], $item['unit'], $line['quantity'], $line['unit_price']));
    }
}

function pos_save($sale, $userId)
{
    $number = '';
    db_transaction(function () use ($sale, $userId, &$number) {
        query('SELECT id_user FROM `user` WHERE id_user = ? FOR UPDATE', array($userId));
        // The user lock serializes retries. A locking read here can lock the gap for unrelated new request keys.
        $existing = query('SELECT document_number, recorded_by FROM pos_sales WHERE request_key = ?',
            array($sale['key']))->fields;
        if ($existing) {
            if ((string) $existing['recorded_by'] !== (string) $userId) throw new DomainException('Percobaan simpan tidak valid.');
            $number = $existing['document_number'];
            return;
        }
        $date = $sale['date'];
        if ((int) substr($date, 0, 4) !== coa_book_year()) throw new DomainException('Tanggal penjualan harus berada pada tahun buku aktif.');

        $customer = query('SELECT code, name, category, pkp_status, credit_limit, payment_days, credit_allowed
            FROM customers WHERE code = ? FOR UPDATE', array($sale['customer']))->fields;
        if (!$customer) throw new InvalidArgumentException('Customer tidak ditemukan.');
        $credit = $sale['payment'] === 'KREDIT';
        if ($credit && ($customer['category'] === 'UMUM' || !(int) $customer['credit_allowed'])) {
            throw new InvalidArgumentException('Customer ini tidak diizinkan bertransaksi kredit.');
        }
        $number = next_document_number('POS', substr($date, 0, 4), substr($date, 5, 2));
        query('INSERT INTO pos_sales (document_number, request_key, sale_date, customer_code, customer_name,
            customer_category, customer_pkp_status, sale_type, payment_method, transaction_description, recorded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array($number, $sale['key'], $date, $customer['code'], $customer['name'], $customer['category'], $customer['pkp_status'],
                $sale['type'], $sale['payment'], $sale['description'], $userId));
        $id = (string) db()->Insert_ID();
        pos_save_lines($id, $date, $sale['lines']);
        $totals = query('SELECT CAST(SUM(line_total) AS DECIMAL(20,2)) AS dpp,
            CAST(ROUND(SUM(line_total) * CAST(? AS DECIMAL(9,6)) / 100, 0) AS DECIMAL(20,2)) AS ppn
            FROM pos_sale_lines WHERE sale_id = ?', array(po_ppn_rate(), $id))->fields;
        if ($totals['dpp'] === '0.00') {
            throw new InvalidArgumentException('Total DPP rincian harus lebih dari nol setelah pembulatan.');
        }

        // Differences of cumulative rounded costs keep total stock value equal to the journal HPP.
        query("INSERT INTO inventory_movements (source_type, source_number, source_line, movement_date, sku, unit_code, quantity, dpp)
            SELECT 'POS', ?, line_number, ?, sku, unit_code, -quantity,
                ROUND((running_dpp - line_total) * 0.01 * ?, 0) - ROUND(running_dpp * 0.01 * ?, 0)
            FROM (
                SELECT line_number, sku, unit_code, quantity, line_total,
                    SUM(line_total) OVER (ORDER BY line_number ROWS UNBOUNDED PRECEDING) AS running_dpp
                FROM pos_sale_lines WHERE sale_id = ?
            ) AS stock", array($number, $date, POS_HPP_PERCENT, POS_HPP_PERCENT, $id));
        $totals['hpp'] = query("SELECT CAST(-SUM(dpp) AS DECIMAL(20,2)) AS hpp
            FROM inventory_movements WHERE source_type = 'POS' AND source_number = ?", array($number))->fields['hpp'];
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
        query('UPDATE pos_sales SET dpp = ?, ppn = ?, hpp = ?, journal_id = ? WHERE id = ?',
            array($totals['dpp'], $totals['ppn'], $totals['hpp'], $journal, $id));
        audit($userId, 'POS_SALE', $number);
    });
    return $number;
}
