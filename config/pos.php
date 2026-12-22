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

function pos_initial_bill_statuses()
{
    return array('TUNAI' => 'PAID', 'BANK' => 'PAID', 'QRIS' => 'PENDING', 'KREDIT' => 'OPEN');
}

function pos_ppn_account($customer)
{
    $taxId = trim($customer['npwp']);
    $hasTaxId = preg_match('/\A[0-9]+(?:[.-][0-9]+)*\z/', $taxId) && preg_match('/[1-9]/', $taxId);
    return $customer['pkp_status'] === 'PKP' || $hasTaxId ? '210037' : '210038';
}

function pos_sale_items()
{
    return query('SELECT sku, name, unit, sale_price, ROUND(unit_cost, 0) AS unit_cost, revision FROM items
        WHERE active = 1 AND sale_price IS NOT NULL ORDER BY name, sku')->GetArray();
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
        s.dpp, ROUND(s.ppn, 0) AS ppn, s.dpp + s.ppn AS gross, ROUND(s.hpp, 0) AS hpp,
        debit.account_code AS debit_account_code, a.name AS debit_account_name,
        CASE s.payment_method WHEN 'QRIS' THEN COALESCE(q.status, 'PENDING')
            WHEN 'KREDIT' THEN CASE WHEN r.open_amount = 0 THEN 'PAID' ELSE 'OPEN' END ELSE 'PAID' END AS bill_status,
        r.due_date, b.document_number AS bill_document_number, u.name AS unit_name, CAST(s.journal_id AS CHAR) AS journal_id,
        CAST(CASE WHEN b.action_type = 'RECEIVE_AR' THEN b.journal_id END AS CHAR) AS collection_journal_id
        FROM pos_sales s JOIN customers c ON c.code = s.customer_code
        LEFT JOIN pos_qris_queue q ON q.sale_id = s.id
        LEFT JOIN pos_receivables r ON r.sale_id = s.id
        LEFT JOIN pos_bill_payments b ON b.sale_id = s.id
        LEFT JOIN journal_entries e ON e.id = s.journal_id LEFT JOIN business_units u ON u.code = e.business_unit_code
        LEFT JOIN journal_lines debit ON debit.journal_id = s.journal_id AND debit.line_number = 1
        LEFT JOIN journal_lines revenue ON revenue.journal_id = s.journal_id AND revenue.line_number = 2
        LEFT JOIN journal_lines tax ON tax.journal_id = s.journal_id AND s.ppn > 0
            AND tax.line_number = 3 AND tax.account_code IN ('210037', '210038')
        LEFT JOIN coa_accounts a ON a.code = debit.account_code
        WHERE s.sale_date BETWEEN ? AND ? ORDER BY s.sale_date DESC, s.id DESC";
    if ($size !== null) return query($sql . ' LIMIT ? OFFSET ?', array($start, $end, $size, $offset));
    return query($sql, array($start, $end));
}

function pos_validate($input, $editing = false)
{
    $unit = $input['unit'] ?? 'UNIT TOKO';
    if (!in_array($unit, business_units(), true)) throw new InvalidArgumentException('Pilih unit usaha yang valid.');
    $key = $input['request_key'] ?? '';
    $code = $input['customer_code'] ?? '';
    $type = $input['sale_type'] ?? '';
    $payment = $input['payment_method'] ?? '';
    $billStatus = $input['bill_status'] ?? '';
    $date = $input['sale_date'] ?? '';
    $description = isset($input['transaction_description']) && is_string($input['transaction_description'])
        ? trim($input['transaction_description']) : '';
    if ((!$editing && (!is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/', $key)))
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
    $rawLines = $input['lines'] ?? '';
    $lines = is_string($rawLines) ? json_decode($rawLines, true) : null;
    return array('key' => $key, 'customer' => $code, 'type' => $type, 'payment' => $payment,
        'date' => $date, 'description' => $description, 'lines' => pos_validate_lines($lines, $editing), 'unit' => $unit);
}

function pos_validate_lines($lines, $editing = false)
{
    if (!is_array($lines) || (!$editing && !$lines) || count($lines) > 100 || !array_is_list($lines)) {
        throw new InvalidArgumentException('Penjualan harus berisi 1–100 baris barang.');
    }
    $seen = array();
    foreach ($lines as $index => $line) {
        $sku = $line['sku'] ?? null;
        $qty = $line['quantity'] ?? null;
        $revision = $line['revision'] ?? null;
        $original = $editing ? ($line['line_number'] ?? 0) : 0;
        if (!is_int($original) || $original < 0 || $original > 65535) {
            throw new InvalidArgumentException('Nomor baris barang tidak valid.');
        }
        $identity = $original ?: ($editing ? null : $sku);
        if (!is_string($sku) || !preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,39}\z/', $sku)
            || ($identity !== null && isset($seen[$identity])) || !is_string($qty) || !preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,3})?\z/', $qty)
            || (float) $qty <= 0 || (!$original && (!is_string($revision) || !ctype_digit($revision)))) {
            throw new InvalidArgumentException('Periksa barang dan jumlah pada baris ' . ($index + 1) . '.');
        }
        if ($identity !== null) $seen[$identity] = true;
        if ($editing) {
            foreach (array('unit_price', 'unit_cost') as $field) {
                $value = array_key_exists($field, $line) ? $line[$field] : '';
                if (!is_string($value) || ($value !== '' && !preg_match('/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/', $value))
                    || ($field === 'unit_price' && (float) $value <= 0)) {
                    throw new InvalidArgumentException('Periksa harga jual dan HPP pada baris ' . ($index + 1) . '.');
                }
            }
        }
    }
    return $lines;
}

function pos_save($sale, $userId)
{
    $number = '';
    db_transaction(function () use ($sale, $userId, &$number) {
        inventory_lock_unit($sale['unit']);
        query('SELECT id_user FROM `user` WHERE id_user = ? FOR UPDATE', array($userId));
        $existing = query('SELECT document_number, recorded_by FROM pos_sales WHERE request_key = ? LOCK IN SHARE MODE',
            array($sale['key']))->fields;
        if ($existing) {
            if ((string) $existing['recorded_by'] !== (string) $userId) throw new DomainException('Percobaan simpan tidak valid.');
            $number = $existing['document_number'];
            return;
        }
        $date = $sale['date'];
        $period = inventory_pos_posting_period($sale['unit'], $date);
        if ((int) substr($date, 0, 4) !== coa_book_year()) throw new DomainException('Tanggal penjualan harus berada pada tahun buku aktif.');

        $customer = query('SELECT code, name, category, pkp_status, npwp, credit_limit, payment_days, credit_allowed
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
        foreach ($sale['lines'] as $index => $line) {
            $item = pos_current_item($line);
            if ($period) {
                inventory_require_quantity($sale['unit'], $period, $date, $item['sku'], $item['unit_code'], $line['quantity']);
            }
            pos_insert_line($id, $index + 1, $item + array('quantity' => $line['quantity']));
        }
        $totals = pos_sale_totals($id);
        $gross = pos_gross($totals);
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
        $entries = pos_default_journal($sale['payment'], $sale['type'], pos_ppn_account($customer), $totals);
        query('INSERT INTO journal_entries (source_type, source_number, journal_date, description, business_unit_code) VALUES (?, ?, ?, ?, ?)',
            array('POS', $number, $date, 'Penjualan toko ' . $number, $sale['unit']));
        $journal = (string) db()->Insert_ID();
        pos_insert_journal_lines($journal, $entries);
        query('UPDATE pos_sales SET journal_id = ?, dpp = ?, ppn = ?, hpp = ? WHERE id = ?',
            array($journal, $totals['dpp'], $totals['ppn'], $totals['hpp'], $id));
        pos_insert_stock_movements($id, $number, $date, $sale['unit']);
        audit($userId, 'POS_SALE', $number);
    });
    return $number;
}

function pos_current_item($line)
{
    $item = query('SELECT sku, name AS item_name, unit AS unit_code, sale_price AS unit_price, ROUND(unit_cost, 0) AS unit_cost, revision
        FROM items WHERE sku = ? AND active = 1 FOR SHARE', array($line['sku']))->fields;
    if (!$item || (string) $item['revision'] !== $line['revision'] || $item['unit_price'] === null) {
        throw new DomainException('Data barang ' . $line['sku'] . ' telah berubah atau harga belum lengkap. Muat ulang daftar barang.');
    }
    return $item;
}

function pos_insert_line($id, $number, $line)
{
    query('INSERT INTO pos_sale_lines (sale_id, line_number, sku, item_name, unit_code, quantity, unit_price, unit_cost)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)', array($id, $number, $line['sku'], $line['item_name'], $line['unit_code'],
        $line['quantity'], $line['unit_price'], $line['unit_cost']));
}

function pos_whole_hpp($amount)
{
    $rounded = (int) round((float) $amount, 0, PHP_ROUND_HALF_UP);
    if ($rounded > 999999999) throw new InvalidArgumentException('HPP maksimal sembilan digit setelah pembulatan.');
    return $rounded . '.00';
}

function pos_sale_totals($id)
{
    $totals = query('SELECT dpp, hpp, CAST(ROUND(dpp * CAST(? AS DECIMAL(9,6)) / 100, 0) AS DECIMAL(20,2)) AS ppn
        FROM (SELECT SUM(line_total) AS dpp, CAST(COALESCE(SUM(ROUND(quantity * unit_cost, 0)), 0) AS DECIMAL(20,2)) AS hpp FROM pos_sale_lines WHERE sale_id = ?) totals',
        array(po_ppn_rate(), $id))->fields;
    if ((float) $totals['dpp'] <= 0) throw new InvalidArgumentException('Total DPP penjualan harus lebih dari nol.');
    return $totals;
}

function pos_gross($totals)
{
    return query('SELECT CAST(? AS DECIMAL(20,2)) + CAST(? AS DECIMAL(20,2)) AS total',
        array($totals['dpp'], $totals['ppn']))->fields['total'];
}

function pos_default_journal($payment, $type, $taxAccount, $totals)
{
    $entries = array(array(pos_payment_methods()[$payment], pos_gross($totals), '0.00'),
        array(pos_sale_types()[$type], '0.00', $totals['dpp']));
    if ((float) $totals['ppn'] > 0) $entries[] = array($taxAccount, '0.00', $totals['ppn']);
    if ((float) $totals['hpp'] > 0) {
        $entries[] = array('410070', $totals['hpp'], '0.00');
        $entries[] = array('110017', '0.00', $totals['hpp']);
    }
    return $entries;
}

function pos_insert_journal_lines($journal, $entries)
{
    foreach ($entries as $index => $entry) {
        if (!query('SELECT code FROM coa_accounts WHERE code = ? FOR SHARE', array($entry[0]))->fields) {
            throw new DomainException('Akun jurnal ' . $entry[0] . ' belum tersedia di Master COA.');
        }
        query('INSERT INTO journal_lines (journal_id, line_number, account_code, debit, credit) VALUES (?, ?, ?, ?, ?)',
            array_merge(array($journal, $index + 1), $entry));
    }
}

function pos_insert_stock_movements($id, $number, $date, $unit)
{
    query("INSERT INTO inventory_movements (source_type, source_number, source_line, movement_date, sku, unit_code, business_unit_code, quantity, dpp)
        SELECT 'POS', ?, line_number, ?, sku, unit_code, ?, -quantity, -COALESCE(ROUND(quantity * unit_cost, 0), 0) FROM pos_sale_lines WHERE sale_id = ?",
        array($number, $date, $unit, $id));
    inventory_refresh_pos_closings($unit, $date);
}
