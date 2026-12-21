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
    return query('SELECT sku, name, unit, sale_price, unit_cost, revision FROM items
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
        s.dpp, s.ppn, s.dpp + s.ppn AS gross, s.hpp, debit.account_code AS debit_account_code, a.name AS debit_account_name,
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

function pos_validate($input)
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
    $rawLines = $input['lines'] ?? '';
    $lines = is_string($rawLines) ? json_decode($rawLines, true) : null;
    return array('key' => $key, 'customer' => $code, 'type' => $type, 'payment' => $payment,
        'date' => $date, 'description' => $description, 'lines' => pos_validate_lines($lines), 'unit' => $unit);
}

function pos_validate_lines($lines)
{
    if (!is_array($lines) || !$lines || count($lines) > 100 || array_keys($lines) !== range(0, count($lines) - 1)) {
        throw new InvalidArgumentException('Penjualan harus berisi 1–100 baris barang.');
    }
    $seen = array();
    foreach ($lines as $index => $line) {
        $sku = $line['sku'] ?? null;
        $qty = $line['quantity'] ?? null;
        $revision = $line['revision'] ?? null;
        if (!is_string($sku) || !preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,39}\z/', $sku)
            || isset($seen[$sku]) || !is_string($qty) || !preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,3})?\z/', $qty)
            || (float) $qty <= 0 || !is_string($revision) || !ctype_digit($revision)) {
            throw new InvalidArgumentException('Periksa baris ' . ($index + 1) . '. Pilih barang yang unik dan isi jumlah lebih dari nol.');
        }
        $seen[$sku] = true;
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
        $period = inventory_posting_period($sale['unit'], $date, true);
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
            $item = query('SELECT sku, name, unit, sale_price, unit_cost, revision FROM items WHERE sku = ? AND active = 1 FOR SHARE',
                array($line['sku']))->fields;
            if (!$item || (string) $item['revision'] !== $line['revision'] || $item['sale_price'] === null) {
                throw new DomainException('Data barang ' . $line['sku'] . ' telah berubah atau harga belum lengkap. Muat ulang daftar barang.');
            }
            inventory_require_quantity($sale['unit'], $period, $date, $item['sku'], $item['unit'], $line['quantity']);
            query('INSERT INTO pos_sale_lines (sale_id, line_number, sku, item_name, unit_code, quantity, unit_price, unit_cost)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)', array($id, $index + 1, $item['sku'], $item['name'], $item['unit'],
                $line['quantity'], $item['sale_price'], $item['unit_cost']));
        }
        $totals = query('SELECT dpp, hpp, CAST(ROUND(dpp * CAST(? AS DECIMAL(9,6)) / 100, 0) AS DECIMAL(20,2)) AS ppn
            FROM (SELECT SUM(line_total) AS dpp, COALESCE(SUM(cost_total), 0) AS hpp FROM pos_sale_lines WHERE sale_id = ?) totals',
            array(po_ppn_rate(), $id))->fields;
        if ((float) $totals['dpp'] <= 0) throw new InvalidArgumentException('Total DPP penjualan harus lebih dari nol.');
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
        if ((float) $totals['ppn'] > 0) $entries[] = array(pos_ppn_account($customer), '0', $totals['ppn']);
        if ((float) $totals['hpp'] > 0) {
            $entries[] = array('410070', $totals['hpp'], '0');
            $entries[] = array('110017', '0', $totals['hpp']);
        }
        foreach ($entries as $entry) {
            if (!query('SELECT code FROM coa_accounts WHERE code = ?', array($entry[0]))->fields) {
                throw new DomainException('Akun jurnal ' . $entry[0] . ' belum tersedia di Master COA.');
            }
        }
        query('INSERT INTO journal_entries (source_type, source_number, journal_date, description, business_unit_code) VALUES (?, ?, ?, ?, ?)',
            array('POS', $number, $date, 'Penjualan toko ' . $number, $sale['unit']));
        $journal = (string) db()->Insert_ID();
        foreach ($entries as $index => $entry) {
            query('INSERT INTO journal_lines (journal_id, line_number, account_code, debit, credit) VALUES (?, ?, ?, ?, ?)',
                array_merge(array($journal, $index + 1), $entry));
        }
        query('UPDATE pos_sales SET journal_id = ?, dpp = ?, ppn = ?, hpp = ? WHERE id = ?',
            array($journal, $totals['dpp'], $totals['ppn'], $totals['hpp'], $id));
        query("INSERT INTO inventory_movements (source_type, source_number, source_line, movement_date, sku, unit_code, business_unit_code, quantity, dpp)
            SELECT 'POS', ?, line_number, ?, sku, unit_code, ?, -quantity, -COALESCE(cost_total, 0) FROM pos_sale_lines WHERE sale_id = ?",
            array($number, $date, $sale['unit'], $id));
        audit($userId, 'POS_SALE', $number);
    });
    return $number;
}

function pos_update_coa($input, $userId)
{
    require_once __DIR__ . '/journal.php';

    $id = $input['id'] ?? '';
    $changes = json_decode(journal_text($input, 'changes', '[]'), true);
    $newLines = json_decode(journal_text($input, 'additions', '[]'), true);
    $removedLines = json_decode(journal_text($input, 'deletions', '[]'), true);
    if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $id)
        || !is_array($changes) || !is_array($newLines) || !is_array($removedLines)
        || (!$changes && !$newLines && !$removedLines)
        || count($changes) + count($newLines) + count($removedLines) > 100) {
        throw new InvalidArgumentException('Pilih penjualan dan isi hingga 100 perubahan baris jurnal.');
    }

    $edited = array();
    foreach ($changes as $change) {
        $number = $change['line_number'] ?? null;
        $from = $change['from'] ?? null;
        $to = $change['to'] ?? null;
        if (!is_int($number) || $number < 1 || $number > 65535 || isset($edited[$number])
            || !is_string($from) || !preg_match('/\A[0-9]{6}\z/', $from)
            || !is_string($to) || !preg_match('/\A[0-9]{6}\z/', $to)) {
            throw new InvalidArgumentException('Baris jurnal atau kode COA tidak valid.');
        }
        $edited[$number] = array($from, $to);
    }

    $lastLine = filter_var($input['last_line'] ?? null, FILTER_VALIDATE_INT,
        array('options' => array('min_range' => 1, 'max_range' => 65535 - count($newLines))));
    if ($newLines && $lastLine === false) {
        throw new InvalidArgumentException('Nomor baris jurnal tidak valid. Buka ulang Edit COA.');
    }
    $added = array();
    foreach ($newLines as $line) {
        if (!is_array($line)) throw new InvalidArgumentException('Baris tambahan jurnal tidak valid.');
        $account = journal_text($line, 'account');
        $debit = journal_amount($line, 'debit');
        $credit = journal_amount($line, 'credit');
        if (!preg_match('/\A[0-9]{6}\z/', $account) || ($debit === '0.00') === ($credit === '0.00')) {
            throw new InvalidArgumentException('Pilih akun dan isi salah satu nominal debit atau kredit pada setiap baris baru.');
        }
        $added[] = array('account_code' => $account, 'debit' => $debit, 'credit' => $credit);
    }

    $removed = array();
    foreach ($removedLines as $line) {
        $number = $line['line_number'] ?? null;
        if (!is_int($number) || $number < 1 || $number > 65535 || isset($removed[$number]) || isset($edited[$number])) {
            throw new InvalidArgumentException('Baris jurnal yang akan dihapus tidak valid.');
        }
        $account = journal_text($line, 'account');
        $debit = journal_amount($line, 'debit');
        $credit = journal_amount($line, 'credit');
        if (!preg_match('/\A[0-9]{6}\z/', $account) || ($debit === '0.00') === ($credit === '0.00')) {
            throw new InvalidArgumentException('Akun atau nominal baris yang akan dihapus tidak valid.');
        }
        $removed[$number] = array('account_code' => $account, 'debit' => $debit, 'credit' => $credit);
    }
    if ($added && ($edited || $removed) && max(array_keys($edited + $removed)) > $lastLine) {
        throw new InvalidArgumentException('Perubahan akun harus merujuk ke baris jurnal yang sudah ada.');
    }

    $document = '';
    db_transaction(function () use ($id, $edited, $added, $removed, $lastLine, $userId, &$document) {
        $sale = query("SELECT s.document_number, s.journal_id
            FROM pos_sales s JOIN journal_entries j ON j.id = s.journal_id
            WHERE s.id = ? AND j.source_type = 'POS' AND j.source_number = s.document_number FOR UPDATE",
            array($id))->fields;
        if (!$sale) {
            throw new InvalidArgumentException('Jurnal penjualan tidak ditemukan.');
        }
        $document = $sale['document_number'];
        $lines = query('SELECT line_number, account_code, debit, credit, is_manual_addition FROM journal_lines
            WHERE journal_id = ? ORDER BY line_number FOR UPDATE',
            array($sale['journal_id']))->GetArray();
        $byNumber = array_column($lines, null, 'line_number');
        $targets = array_unique(array_merge(array_column($edited, 1), array_column($added, 'account_code')));
        foreach ($targets as $code) {
            if (!query('SELECT code FROM coa_accounts WHERE code = ? FOR SHARE', array($code))->fields) {
                throw new InvalidArgumentException('Kode COA ' . $code . ' tidak ditemukan.');
            }
        }
        foreach ($edited as $number => list($from, $to)) {
            $current = $byNumber[$number]['account_code'] ?? null;
            if ($current === $to) continue;
            if ($current !== $from) {
                throw new DomainException('Akun jurnal sudah berubah. Buka ulang Edit COA lalu coba kembali.');
            }
            query('UPDATE journal_lines SET account_code = ? WHERE journal_id = ? AND line_number = ?',
                array($to, $sale['journal_id'], $number));
            audit($userId, 'POS_COA_EDIT', sprintf('%s #%d %s>%s', $document, $number, $from, $to));
        }
        foreach ($added as $offset => $line) {
            $number = $lastLine + $offset + 1;
            if ((int) array_key_last($byNumber) !== $lastLine) {
                $saved = $byNumber[$number] ?? array();
                if (!empty($saved['is_manual_addition']) && array_intersect_key($saved, $line) === $line) continue;
                throw new DomainException('Baris jurnal sudah berubah. Buka ulang Edit COA lalu coba kembali.');
            }
            query('INSERT INTO journal_lines (journal_id, line_number, account_code, debit, credit, is_manual_addition)
                VALUES (?, ?, ?, ?, ?, 1)',
                array($sale['journal_id'], $number, $line['account_code'], $line['debit'], $line['credit']));
            audit($userId, 'POS_COA_EDIT', sprintf('%s #%d +%s', $document, $number, $line['account_code']));
        }
        foreach ($removed as $number => $line) {
            if (!isset($byNumber[$number])) continue;
            if (!(int) $byNumber[$number]['is_manual_addition']) {
                throw new InvalidArgumentException('Hanya baris COA yang ditambahkan manual yang dapat dihapus.');
            }
            if (array_intersect_key($byNumber[$number], $line) !== $line) {
                throw new DomainException('Baris jurnal sudah berubah. Buka ulang Edit COA lalu coba kembali.');
            }
            query('DELETE FROM journal_lines WHERE journal_id = ? AND line_number = ?', array($sale['journal_id'], $number));
            audit($userId, 'POS_COA_EDIT', sprintf('%s #%d -%s %s/%s',
                $document, $number, $line['account_code'], $line['debit'], $line['credit']));
        }
        if ($added || $removed) {
            $totals = query('SELECT COUNT(*) AS total, SUM(debit) = SUM(credit) AS balanced
                FROM journal_lines WHERE journal_id = ?', array($sale['journal_id']))->fields;
            if ((int) $totals['total'] < 2) {
                throw new InvalidArgumentException('Jurnal penjualan harus memiliki minimal dua baris.');
            }
            if (!(int) $totals['balanced']) {
                throw new InvalidArgumentException('Total debit jurnal harus sama dengan total kredit.');
            }
        }
    });
    return $document;
}
