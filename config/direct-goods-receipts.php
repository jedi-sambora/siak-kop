<?php

function direct_receipt_save($input, $userId)
{
    $key = $input['request_key'] ?? '';
    if (!is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/', $key)) {
        throw new InvalidArgumentException('Percobaan simpan tidak valid.');
    }
    $prior = direct_receipt_by_key($userId, $key);
    if ($prior) return $prior['document_number'];

    list($date, $deliveryNote) = receipt_validate_header($input);
    if ((int) substr($date, 0, 4) !== coa_book_year()) {
        throw new InvalidArgumentException('Tanggal penerimaan harus berada pada tahun buku aktif.');
    }
    $code = $input['supplier_code'] ?? '';
    if (!is_string($code) || !preg_match('/\A[A-Z0-9][A-Z0-9-]{0,23}\z/', $code)) {
        throw new InvalidArgumentException('Pilih supplier yang terdaftar.');
    }
    $unit = $input['unit'] ?? '';
    if (!in_array($unit, business_units(), true)) {
        throw new InvalidArgumentException('Pilih unit usaha yang valid.');
    }
    $raw = $input['lines'] ?? '';
    $lines = purchase_validate_lines(is_string($raw) ? json_decode($raw, true) : null);
    $number = '';
    try {
        db_transaction(function () use ($key, $date, $deliveryNote, $code, $unit, $lines, $userId, &$number) {
            inventory_posting_period($unit, $date);
            $supplier = query('SELECT code, name FROM suppliers WHERE code = ? FOR SHARE', array($code))->fields;
            if (!$supplier) throw new InvalidArgumentException('Supplier tidak ditemukan.');
            $items = array();
            foreach ($lines as $line) {
                $item = query('SELECT sku, name, unit FROM items WHERE sku = ? AND active = 1 FOR SHARE',
                    array($line['sku']))->fields;
                if (!$item) throw new InvalidArgumentException('Barang ' . $line['sku'] . ' tidak ditemukan atau nonaktif.');
                $items[] = $item;
            }

            receipt_check_accounts();
            $number = next_document_number('BAPB', substr($date, 0, 4), substr($date, 5, 2));
            foreach ($lines as $index => $line) {
                $item = $items[$index];
                query("INSERT INTO inventory_movements (source_type, source_number, source_line, movement_date, sku, unit_code, business_unit_code, quantity, dpp)
                    VALUES ('BAPB', ?, ?, ?, ?, ?, ?, ?, ROUND(CAST(? AS DECIMAL(9,3)) * CAST(? AS DECIMAL(11,2)), 2))",
                    array($number, $index + 1, $date, $item['sku'], $item['unit'], $unit, $line['quantity'], $line['quantity'], $line['unit_price']));
            }
            $dpp = query("SELECT SUM(dpp) AS total FROM inventory_movements WHERE source_type = 'BAPB' AND source_number = ?",
                array($number))->fields['total'];
            $journalId = receipt_post_journal($number, $date, $dpp, 'Penerimaan barang tanpa PO – ' . $supplier['name'], $unit);
            query('INSERT INTO direct_goods_receipts
                (document_number, request_key, receipt_date, supplier_code, supplier_name, delivery_note, dpp, journal_id, received_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array($number, $key, $date, $supplier['code'], $supplier['name'], $deliveryNote, $dpp, $journalId, $userId));
            foreach ($lines as $index => $line) {
                query('INSERT INTO direct_goods_receipt_lines (document_number, line_number, item_name, unit_price)
                    VALUES (?, ?, ?, ?)', array($number, $index + 1, $items[$index]['name'], $line['unit_price']));
            }
            audit($userId, 'DIRECT_RECEIVE', $number);
        });
    } catch (Exception $error) {
        // A concurrent retry may have committed the same request.
        $prior = direct_receipt_by_key($userId, $key);
        if ($prior) return $prior['document_number'];
        throw $error;
    }
    return $number;
}

function direct_receipt_by_key($userId, $key)
{
    return query('SELECT document_number FROM direct_goods_receipts WHERE received_by = ? AND request_key = ?',
        array($userId, $key))->fields;
}

function direct_receipt_list($input)
{
    $page = filter_var($input['page'] ?? '1', FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
    if ($page === false) throw new InvalidArgumentException('Nomor halaman tidak valid.');
    $result = array();
    db_transaction(function () use ($page, &$result) {
        $total = (int) query('SELECT COUNT(*) AS total FROM direct_goods_receipts')->fields['total'];
        $pages = max(1, (int) ceil($total / 20));
        $page = min($page, $pages);
        $rows = array();
        foreach (query('SELECT r.document_number, r.receipt_date, r.supplier_name, r.delivery_note, r.dpp, u.name AS unit_name,
            CAST(r.journal_id AS CHAR) AS journal_id
            FROM direct_goods_receipts r JOIN journal_entries j ON j.id = r.journal_id
            LEFT JOIN business_units u ON u.code = j.business_unit_code
            ORDER BY r.receipt_date DESC, r.document_number DESC LIMIT 20 OFFSET ?',
            array(($page - 1) * 20)) as $row) {
            $rows[] = $row;
        }
        $result = array('receipts' => $rows, 'page' => $page, 'pages' => $pages, 'total' => $total);
    });
    return $result;
}

function direct_receipt_detail($number)
{
    if (!is_string($number) || !preg_match('/\ABAPB-[0-9]{6}-[0-9]{4}\z/', $number)) {
        throw new InvalidArgumentException('Nomor BAPB tidak valid.');
    }
    $receipt = null;
    db_transaction(function () use ($number, &$receipt) {
        $receipt = query('SELECT r.document_number, r.receipt_date, r.supplier_name, r.delivery_note, r.dpp, r.journal_id, u.name AS unit_name
            FROM direct_goods_receipts r JOIN journal_entries j ON j.id = r.journal_id
            LEFT JOIN business_units u ON u.code = j.business_unit_code WHERE r.document_number = ?', array($number))->fields;
        if (!$receipt) return;
        $receipt['lines'] = array();
        foreach (query("SELECT m.sku, l.item_name, m.unit_code, m.quantity, l.unit_price, m.dpp
            FROM direct_goods_receipt_lines l JOIN inventory_movements m
                ON m.source_type = 'BAPB' AND m.source_number = l.document_number AND m.source_line = l.line_number
            WHERE l.document_number = ? ORDER BY l.line_number", array($number)) as $line) {
            $receipt['lines'][] = $line;
        }
        $receipt['journal'] = po_journal_lines($receipt['journal_id']);
        unset($receipt['journal_id']);
    });
    return $receipt;
}
