<?php

require_once __DIR__ . '/goods-receipts.php';
require_once __DIR__ . '/fund-posting.php';

function po_return_lines($id)
{
    $priorQuantity = '0.000';
    $priorDpp = '0.00';
    $priorReturnsJoin = '';
    $params = array($id);
    if (po_returns_ready()) {
        $priorQuantity = 'COALESCE(ret.quantity, 0.000)';
        $priorDpp = 'COALESCE(ret.dpp, 0.00)';
        $priorReturnsJoin = "LEFT JOIN (
            SELECT v.source_line, -SUM(v.quantity) AS quantity, -SUM(v.dpp) AS dpp
            FROM purchase_returns pr JOIN inventory_movements v
                ON v.source_type = 'BAPB_RETURN' AND v.source_number = pr.document_number
            WHERE pr.order_id = ? GROUP BY v.source_line
        ) ret ON ret.source_line = l.line_number";
        $params[] = $id;
    }
    return query("SELECT l.line_number, l.sku, l.item_name, l.unit_code, l.quantity, l.unit_price,
        COALESCE(m.quantity, 0.000) AS received_quantity, COALESCE(m.dpp, 0.00) AS received_dpp,
        $priorQuantity AS prior_return_quantity, $priorDpp AS prior_return_dpp,
        COALESCE(m.quantity, 0.000) - $priorQuantity AS returnable_quantity,
        $priorQuantity - COALESCE(rt.quantity, 0.000) AS returned_quantity
        FROM purchase_order_lines l
        LEFT JOIN goods_receipts r ON r.order_id = l.order_id
        LEFT JOIN inventory_movements m ON m.source_type = 'BAPB' AND m.source_number = r.document_number
            AND m.source_line = l.line_number
        LEFT JOIN supplier_invoices i ON i.order_id = l.order_id
        LEFT JOIN inventory_movements rt ON rt.source_type = 'PO_RETURN' AND rt.source_number = i.document_number
            AND rt.source_line = l.line_number
        $priorReturnsJoin
        WHERE l.order_id = ? ORDER BY l.line_number", $params)->GetArray();
}

function po_return_summary($id)
{
    if (!po_returns_ready()) return array('dpp' => '0.00', 'last_date' => null);
    return query('SELECT COALESCE(SUM(dpp), 0.00) AS dpp, MAX(return_date) AS last_date
        FROM purchase_returns WHERE order_id = ?', array($id))->fields;
}

function po_return_history($id)
{
    if (!po_returns_ready()) return array();
    return query("SELECT r.document_number, r.return_date, r.notes, r.dpp, CAST(r.journal_id AS CHAR) AS journal_id,
        l.sku, l.item_name, l.unit_code, -m.quantity AS quantity, -m.dpp AS line_dpp
        FROM purchase_returns r JOIN inventory_movements m
            ON m.source_type = 'BAPB_RETURN' AND m.source_number = r.document_number
        JOIN purchase_order_lines l ON l.order_id = r.order_id AND l.line_number = m.source_line
        WHERE r.order_id = ? ORDER BY r.return_date DESC, r.document_number DESC, l.line_number", array($id))->GetArray();
}

function po_validate_return_rows($id, $unit, $date, $quantities)
{
    $lines = po_return_lines($id);
    if (!$lines || count($lines) !== count($quantities)) {
        throw new InvalidArgumentException('Rincian retur tidak sesuai dengan PO.');
    }
    $rows = array();
    foreach ($lines as $line) {
        $qty = $quantities[$line['sku']] ?? null;
        if (!is_string($qty) || !preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,3})?\z/', $qty)
            || receipt_quantity_milli($qty) > receipt_quantity_milli($line['returnable_quantity'])) {
            throw new InvalidArgumentException('Qty Retur ' . $line['sku'] . ' harus antara nol dan sisa Qty Terima.');
        }
        if (receipt_quantity_milli($qty) === 0) continue;
        if (!$rows) $period = inventory_posting_period($unit, $date);
        inventory_require_quantity($unit, $period, $date, $line['sku'], $line['unit_code'], $qty);
        $rows[] = $line + array('return_qty' => $qty);
    }
    return $rows;
}

function po_post_return_movements($source, $number, $date, $unit, $rows)
{
    foreach ($rows as $line) {
        // Round the cumulative value so a full return exactly reverses the BAPB line.
        query('INSERT INTO inventory_movements (source_type, source_number, source_line, movement_date, sku, unit_code, business_unit_code, quantity, dpp)
            VALUES (?, ?, ?, ?, ?, ?, ?, -CAST(? AS DECIMAL(9,3)),
                CAST(? AS DECIMAL(20,2)) - ROUND((CAST(? AS DECIMAL(9,3)) + CAST(? AS DECIMAL(9,3))) * CAST(? AS DECIMAL(20,2)), 2))',
            array($source, $number, $line['line_number'], $date, $line['sku'], $line['unit_code'], $unit,
                $line['return_qty'], $line['prior_return_dpp'], $line['prior_return_quantity'], $line['return_qty'], $line['unit_price']));
    }
    return query('SELECT COALESCE(-SUM(dpp), 0.00) AS amount FROM inventory_movements
        WHERE source_type = ? AND source_number = ?', array($source, $number))->fields['amount'];
}

function po_post_return($input, $user)
{
    if (!po_can_receive($user)) {
        throw new UnexpectedValueException('Hanya Accounting atau Gudang Toko yang dapat mencatat retur barang.');
    }
    if (!po_returns_ready()) {
        throw new DomainException('Retur barang memerlukan migrasi database 031_purchase_returns.sql.');
    }
    $id = $input['id'] ?? '';
    $revision = $input['revision'] ?? '';
    $date = $input['return_date'] ?? '';
    $notes = $input['notes'] ?? '';
    $raw = $input['quantities'] ?? '';
    $quantities = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $id)
        || !is_string($revision) || !ctype_digit($revision)) {
        throw new InvalidArgumentException('Versi dokumen tidak valid.');
    }
    if (!is_string($date) || !po_valid_date($date) || $date > date('Y-m-d') || (int) substr($date, 0, 4) !== coa_book_year()) {
        throw new InvalidArgumentException('Tanggal retur harus valid, tidak melewati hari ini, dan berada pada tahun buku aktif.');
    }
    if (!is_string($notes) || !preg_match('/\A[^\p{C}]{1,200}\z/u', trim($notes))
        || !is_array($quantities) || !$quantities || count($quantities) > 100) {
        throw new InvalidArgumentException('Isi alasan dan jumlah barang yang diretur.');
    }

    $number = '';
    db_transaction(function () use ($id, $revision, $date, $notes, $quantities, $user, &$number) {
        $order = query('SELECT document_number, status, revision, unit_code FROM purchase_orders WHERE id = ? FOR UPDATE',
            array($id))->fields;
        if (!$order || $order['status'] !== 'RECEIVED_GR' || (string) $order['revision'] !== $revision) {
            throw new DomainException('PO sudah berubah. Retur hanya dapat dicatat setelah penerimaan dan sebelum invoice.');
        }
        $unit = $order['unit_code'];
        inventory_lock_unit($unit);
        $receipt = query('SELECT receipt_date FROM goods_receipts WHERE order_id = ?', array($id))->fields;
        $summary = po_return_summary($id);
        if (!$receipt || $date < $receipt['receipt_date'] || ($summary['last_date'] && $date < $summary['last_date'])) {
            throw new InvalidArgumentException('Tanggal retur tidak boleh sebelum tanggal BAPB atau retur terakhir.');
        }
        $rows = po_validate_return_rows($id, $unit, $date, $quantities);
        if (!$rows) throw new InvalidArgumentException('Masukkan Qty Retur lebih dari nol untuk minimal satu barang.');

        $number = next_document_number('RET', substr($date, 0, 4), substr($date, 5, 2));
        $dpp = po_post_return_movements('BAPB_RETURN', $number, $date, $unit, $rows);
        $journal = (float) $dpp > 0 ? post_fund_journal('BAPB_RETURN', $number, $date,
            'Retur pembelian ' . $order['document_number'], array(array('210040', $dpp, '0'), array('110017', '0', $dpp)), $unit) : null;
        query('INSERT INTO purchase_returns (document_number, order_id, return_date, notes, dpp, journal_id, recorded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?)', array($number, $id, $date, trim($notes), $dpp, $journal, $user['id']));
        query('UPDATE purchase_orders SET revision = revision + 1 WHERE id = ?', array($id));
        audit($user['id'], 'PO_RETURN', $number);
    });
    return $number;
}
