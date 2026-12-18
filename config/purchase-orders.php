<?php

require_once __DIR__ . '/business-units.php';

function po_can_cancel($user)
{
    return strtoupper(trim($user['role'])) === 'ADMIN';
}

function po_cancel($input, $user)
{
    if (!po_can_cancel($user)) {
        throw new UnexpectedValueException('Hanya admin yang dapat membatalkan PO.');
    }
    $id = $input['id'] ?? '';
    $revision = $input['revision'] ?? '';
    if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $id)
        || !is_string($revision) || !ctype_digit($revision)) {
        throw new InvalidArgumentException('Versi dokumen tidak valid.');
    }
    $number = '';
    db_transaction(function () use ($id, $revision, $user, &$number) {
        $order = query('SELECT document_number, status, revision FROM purchase_orders WHERE id = ? FOR UPDATE',
            array($id))->fields;
        if (!$order || $order['status'] !== 'DRAFT_PO' || (string) $order['revision'] !== $revision) {
            throw new DomainException('PO sudah berubah atau bukan draf. Muat ulang daftar PO.');
        }
        $number = $order['document_number'];
        query("UPDATE purchase_orders SET status = 'CANCELLED', revision = revision + 1 WHERE id = ?", array($id));
        audit($user['id'], 'PO_CANCEL', $number);
    });
    return $number;
}

function po_ppn_rate()
{
    $setting = query("SELECT setting_value FROM app_settings WHERE setting_key = 'ppn_percent'")->fields;
    $rate = $setting ? $setting['setting_value'] : '';
    if (!preg_match('/\A[0-9]{1,3}(?:\.[0-9]{1,6})?\z/', $rate) || (float) $rate > 100) {
        throw new RuntimeException('Tarif PPN belum diatur.');
    }
    return $rate;
}

function po_valid_date($date)
{
    return preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
        && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

function po_returns_ready()
{
    static $ready;
    if ($ready === null) {
        $ready = (bool) query("SELECT 1 AS ready FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_returns' AND TABLE_TYPE = 'BASE TABLE'")->fields;
    }
    return $ready;
}

function po_journal_ids($id)
{
    $sql = 'SELECT CAST(journal_id AS CHAR) AS journal_id FROM goods_receipts WHERE order_id = ?
        UNION ALL SELECT CAST(journal_id AS CHAR) FROM supplier_invoices WHERE order_id = ?
        UNION ALL SELECT CAST(journal_id AS CHAR) FROM supplier_payments WHERE order_id = ? AND journal_id IS NOT NULL';
    $params = array($id, $id, $id);
    if (po_returns_ready()) {
        $sql .= ' UNION ALL SELECT CAST(journal_id AS CHAR) FROM purchase_returns WHERE order_id = ? AND journal_id IS NOT NULL';
        $params[] = $id;
    }
    return array_column(query($sql, $params)->GetArray(), 'journal_id');
}

function po_list($input)
{
    $term = $input['q'] ?? '';
    $status = $input['status'] ?? '';
    $start = $input['date_from'] ?? '';
    $end = $input['date_to'] ?? '';
    if (!isset($input['date_from']) && !isset($input['date_to'])) {
        $today = new DateTimeImmutable('today');
        $start = $today->format('Y-m-01');
        $end = $today->format('Y-m-t');
    }
    $size = $input['page_size'] ?? '10';
    $page = filter_var($input['page'] ?? '1', FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
    if (!is_string($term) || !preg_match('/\A[^\p{C}]{0,160}\z/u', $term)
        || !in_array($size, array('10', '20', '50'), true) || $page === false) {
        throw new InvalidArgumentException('Parameter pencarian PO tidak valid.');
    }
    if (!in_array($status, array('', 'DRAFT_PO', 'RECEIVED_GR', 'INVOICED', 'PAID', 'CANCELLED'), true)) {
        throw new InvalidArgumentException('Status PO tidak valid.');
    }
    if (!is_string($start) || !is_string($end) || ($start !== '' && !po_valid_date($start)) || ($end !== '' && !po_valid_date($end))) {
        throw new InvalidArgumentException('Tanggal awal atau akhir tidak valid.');
    }
    if ($start !== '' && $end !== '' && $start > $end) {
        throw new InvalidArgumentException('Tanggal awal tidak boleh melewati tanggal akhir.');
    }
    $size = (int) $size;
    $conditions = $params = array();
    if (trim($term) !== '') {
        $conditions[] = '(LOCATE(?, p.document_number) > 0 OR LOCATE(?, r.document_number) > 0 OR LOCATE(?, p.supplier_name) > 0)';
        $params = array_fill(0, 3, trim($term));
    }
    if ($start !== '') {
        $conditions[] = 'p.document_date >= ?';
        $params[] = $start;
    }
    if ($end !== '') {
        $conditions[] = 'p.document_date <= ?';
        $params[] = $end;
    }
    if ($status !== '') {
        $conditions[] = 'p.status = ?';
        $params[] = $status;
    }
    $from = ' FROM purchase_orders p LEFT JOIN goods_receipts r ON r.order_id = p.id
        LEFT JOIN supplier_invoices i ON i.order_id = p.id LEFT JOIN supplier_payments pay ON pay.order_id = p.id';
    if ($conditions) $from .= ' WHERE ' . implode(' AND ', $conditions);
    $hasReturns = po_returns_ready() ? 'EXISTS (SELECT 1 FROM purchase_returns pr WHERE pr.order_id = p.id)' : '0';
    $result = array();
    db_transaction(function () use ($from, $params, $size, $page, $hasReturns, &$result) {
        $total = (int) query('SELECT COUNT(*) AS total' . $from, $params)->fields['total'];
        $pages = max(1, (int) ceil($total / $size));
        $page = min($page, $pages);
        $offset = ($page - 1) * $size;
        $orders = array();
        foreach (query('SELECT CAST(p.id AS CHAR) AS id, p.document_number, p.document_date, p.supplier_name,
            p.status, p.dpp, p.ppn, p.revision, r.document_number AS receipt_number, p.unit_code,
            CAST(r.journal_id AS CHAR) AS receipt_journal_id, CAST(i.journal_id AS CHAR) AS invoice_journal_id,
            CAST(pay.journal_id AS CHAR) AS payment_journal_id, ' . $hasReturns . ' AS has_returns'
            . $from . ' ORDER BY p.id DESC LIMIT ? OFFSET ?',
            array_merge($params, array($size, $offset))) as $row) {
            $orders[] = $row;
        }
        $result = array('orders' => $orders, 'page' => $page, 'page_size' => $size, 'pages' => $pages, 'total' => $total);
    });
    return $result + array('date_from' => $start, 'date_to' => $end);
}

function po_validate($input)
{
    $field = function ($key) use ($input) {
        return isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : '';
    };
    $id = $field('id');
    $revision = $field('revision');
    $date = $field('document_date');
    $supplier = strtoupper($field('supplier_code'));
    $unit = $field('unit');
    $notes = $field('notes');
    if ($id !== '' && (!preg_match('/\A[1-9][0-9]{0,18}\z/', $id) || !ctype_digit($revision))) {
        throw new InvalidArgumentException('Versi dokumen tidak valid.');
    }
    if (!po_valid_date($date)) {
        throw new InvalidArgumentException('Tanggal PO tidak valid.');
    }
    if (!in_array($unit, business_units(), true)) {
        throw new InvalidArgumentException('Pilih unit usaha yang valid.');
    }
    if (!preg_match('/\A[A-Z0-9][A-Z0-9-]{0,23}\z/', $supplier)
        || !preg_match('/\A(?:[^\p{C}]|\r|\n){0,500}\z/u', $notes)) {
        throw new InvalidArgumentException('Pilih supplier dan periksa catatan (maksimal 500 karakter).');
    }
    $lines = json_decode($field('lines'), true);
    return array('id' => $id, 'revision' => $revision, 'date' => $date, 'supplier' => $supplier, 'unit' => $unit,
        'notes' => $notes, 'lines' => purchase_validate_lines($lines));
}

function purchase_validate_lines($lines)
{
    if (!is_array($lines) || !$lines || count($lines) > 100 || array_keys($lines) !== range(0, count($lines) - 1)) {
        throw new InvalidArgumentException('Transaksi harus berisi 1–100 baris barang.');
    }
    $seen = array();
    foreach ($lines as $number => $line) {
        $valid = is_array($line) && isset($line['sku'], $line['quantity'], $line['unit_price'])
            && is_string($line['sku']) && is_string($line['quantity']) && is_string($line['unit_price'])
            && preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,39}\z/', $line['sku'])
            && preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,3})?\z/', $line['quantity']) && (float) $line['quantity'] > 0
            && preg_match('/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/', $line['unit_price']) && (float) $line['unit_price'] > 0;
        if (!$valid || isset($seen[$line['sku']])) {
            throw new InvalidArgumentException('Periksa baris ' . ($number + 1) . ': barang harus unik, jumlah dan harga harus lebih dari nol.');
        }
        $seen[$line['sku']] = true;
    }
    return $lines;
}

function po_save($po, $userId)
{
    $id = $po['id'];
    $number = '';
    db_transaction(function () use ($po, $userId, &$id, &$number) {
        $prior = array();
        if ($id !== '') {
            $existing = query('SELECT document_number, document_date, status, revision FROM purchase_orders
                WHERE id = ? FOR UPDATE', array($id))->fields;
            if (!$existing || $existing['status'] !== 'DRAFT_PO' || (string) $existing['revision'] !== $po['revision']) {
                throw new DomainException('PO sudah berubah atau bukan draf. Muat ulang daftar PO.');
            }
            if (substr($existing['document_date'], 0, 4) !== substr($po['date'], 0, 4)) {
                throw new InvalidArgumentException('Tahun PO harus sama dengan tahun pada nomor dokumen.');
            }
            $number = $existing['document_number'];
            if (preg_match('/\APO-[0-9]{6}-[0-9]{4}\z/', $number)
                && substr($existing['document_date'], 0, 7) !== substr($po['date'], 0, 7)) {
                throw new InvalidArgumentException('Bulan PO harus sama dengan bulan pada nomor dokumen.');
            }
            foreach (query('SELECT sku, item_name, unit_code FROM purchase_order_lines WHERE order_id = ?', array($id)) as $line) {
                $prior[$line['sku']] = $line;
            }
        }
        $supplier = query('SELECT code, name, pkp_status FROM suppliers WHERE code = ? FOR SHARE', array($po['supplier']))->fields;
        if (!$supplier) throw new InvalidArgumentException('Supplier tidak ditemukan.');
        $rate = $supplier['pkp_status'] === 'PKP' ? po_ppn_rate() : '0';
        $details = array();
        foreach ($po['lines'] as $line) {
            if (isset($prior[$line['sku']])) {
                $item = $prior[$line['sku']];
            } else {
                $item = query('SELECT sku, name AS item_name, unit AS unit_code FROM items
                    WHERE sku = ? AND active = 1 FOR SHARE', array($line['sku']))->fields;
                if (!$item) throw new InvalidArgumentException('Barang ' . $line['sku'] . ' tidak ditemukan atau nonaktif.');
            }
            $details[] = array($item['sku'], $item['item_name'], $item['unit_code'], $line['quantity'], $line['unit_price']);
        }
        $values = array($po['date'], $supplier['code'], $supplier['name'], $supplier['pkp_status'], $rate, $po['notes'], $po['unit']);
        if ($id === '') {
            $number = next_document_number('PO', substr($po['date'], 0, 4), substr($po['date'], 5, 2));
            $values[] = $number;
            query('INSERT INTO purchase_orders
                (document_date, supplier_code, supplier_name, pkp_status, ppn_percent, notes, unit_code, document_number)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $values);
            $id = (string) db()->Insert_ID();
        } else {
            $values[] = $id;
            query('UPDATE purchase_orders SET document_date = ?, supplier_code = ?, supplier_name = ?, pkp_status = ?,
                ppn_percent = ?, notes = ?, unit_code = ?, revision = revision + 1 WHERE id = ?', $values);
            query('DELETE FROM purchase_order_lines WHERE order_id = ?', array($id));
        }
        foreach ($details as $numberInOrder => $line) {
            query('INSERT INTO purchase_order_lines (order_id, line_number, sku, item_name, unit_code, quantity, unit_price)
                VALUES (?, ?, ?, ?, ?, ?, ?)', array_merge(array($id, $numberInOrder + 1), $line));
        }
        $dpp = query('SELECT SUM(line_total) AS dpp FROM purchase_order_lines WHERE order_id = ?', array($id))->fields['dpp'];
        query('UPDATE purchase_orders SET dpp = ?, ppn = ROUND(CAST(? AS DECIMAL(20,2)) * ppn_percent / 100, 2) WHERE id = ?',
            array($dpp, $dpp, $id));
        audit($userId, $po['id'] === '' ? 'PO_CREATE' : 'PO_UPDATE', $number);
    });
    return $number;
}
