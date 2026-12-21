<?php
require_once __DIR__ . '/inventory.php';

function po_can_receive($user)
{
    return in_array($user['role_code'], array('ACCOUNTING', 'GUDANG_TOKO'), true);
}

function receipt_quantity_milli($quantity)
{
    $parts = explode('.', $quantity, 2);
    return (int) $parts[0] * 1000 + (int) str_pad($parts[1] ?? '', 3, '0');
}

function receipt_validate_header($input)
{
    $date = $input['receipt_date'] ?? '';
    $deliveryNote = $input['delivery_note'] ?? '';
    if (!is_string($date) || !po_valid_date($date) || $date > date('Y-m-d')) {
        throw new InvalidArgumentException('Tanggal penerimaan tidak valid atau melewati hari ini.');
    }
    if (!is_string($deliveryNote) || !preg_match('/\A[^\p{C}]{0,80}\z/u', trim($deliveryNote))) {
        throw new InvalidArgumentException('Nomor surat jalan maksimal 80 karakter.');
    }
    return array($date, trim($deliveryNote));
}

function receipt_check_accounts()
{
    $accounts = query('SELECT COUNT(*) AS total FROM coa_accounts WHERE code IN (?, ?)', array('110017', '210040'))->fields;
    if ((int) $accounts['total'] !== 2) {
        throw new DomainException('Impor akun Persediaan 110017 dan GR/IR 210040 sebelum memproses BAPB.');
    }
}

function receipt_post_journal($number, $date, $dpp, $description, $unit)
{
    if ((float) $dpp <= 0) {
        throw new InvalidArgumentException('DPP penerimaan harus lebih dari nol.');
    }
    query('INSERT INTO journal_entries (source_type, source_number, journal_date, description, business_unit_code) VALUES (?, ?, ?, ?, ?)',
        array('BAPB', $number, $date, $description, $unit));
    $journalId = (string) db()->Insert_ID();
    query('INSERT INTO journal_lines (journal_id, line_number, account_code, debit, credit)
        VALUES (?, 1, ?, ?, 0), (?, 2, ?, 0, ?)',
        array($journalId, '110017', $dpp, $journalId, '210040', $dpp));
    return $journalId;
}

function po_receive($input, $user)
{
    if (!po_can_receive($user)) {
        throw new UnexpectedValueException('Hanya Accounting atau Gudang Toko yang dapat menerima barang.');
    }
    $id = $input['id'] ?? '';
    $revision = $input['revision'] ?? '';
    if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $id)
        || !is_string($revision) || !ctype_digit($revision)) {
        throw new InvalidArgumentException('Versi dokumen tidak valid.');
    }
    list($date, $deliveryNote) = receipt_validate_header($input);
    $raw = $input['quantities'] ?? '';
    $quantities = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($quantities) || !$quantities || count($quantities) > 100) {
        throw new InvalidArgumentException('Isi Qty Terima untuk setiap barang pada PO.');
    }

    $number = '';
    db_transaction(function () use ($id, $revision, $date, $deliveryNote, $quantities, $user, &$number) {
        $order = query('SELECT document_number, document_date, status, revision, unit_code
            FROM purchase_orders WHERE id = ? FOR UPDATE', array($id))->fields;
        if (!$order || $order['status'] !== 'DRAFT_PO' || (string) $order['revision'] !== $revision) {
            throw new DomainException('PO sudah berubah atau bukan draf. Muat ulang daftar PO.');
        }
        inventory_posting_period($order['unit_code'], $date);
        if ($date < $order['document_date']) {
            throw new InvalidArgumentException('Tanggal penerimaan tidak boleh sebelum tanggal PO.');
        }
        if ((int) substr($date, 0, 4) !== coa_book_year()) {
            throw new InvalidArgumentException('Tanggal penerimaan harus berada pada tahun buku aktif.');
        }
        $received = array();
        $lineCount = 0;
        foreach (query('SELECT line_number, sku, quantity FROM purchase_order_lines WHERE order_id = ?', array($id)) as $line) {
            $lineCount++;
            $qty = $quantities[$line['sku']] ?? null;
            if (!is_string($qty) || !preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,3})?\z/', $qty)
                || receipt_quantity_milli($qty) > receipt_quantity_milli($line['quantity'])) {
                throw new InvalidArgumentException('Qty Terima untuk ' . $line['sku'] . ' harus antara nol dan Qty PO, maksimal tiga desimal.');
            }
            if (receipt_quantity_milli($qty) > 0) {
                $received[(int) $line['line_number']] = $qty;
            }
        }
        if ($lineCount !== count($quantities) || !$received) {
            throw new InvalidArgumentException('Periksa rincian penerimaan. Minimal satu barang harus diterima.');
        }
        receipt_check_accounts();

        $number = next_document_number('BAPB', substr($date, 0, 4), substr($date, 5, 2));
        foreach ($received as $lineNumber => $qty) {
            query('INSERT INTO inventory_movements (source_type, source_number, source_line, movement_date, sku, unit_code, business_unit_code, quantity, dpp)
                SELECT ?, ?, line_number, ?, sku, unit_code, ?, ?, ROUND(CAST(? AS DECIMAL(9,3)) * unit_price, 2)
                FROM purchase_order_lines WHERE order_id = ? AND line_number = ?',
                array('BAPB', $number, $date, $order['unit_code'], $qty, $qty, $id, $lineNumber));
        }
        $dpp = query('SELECT SUM(dpp) AS total FROM inventory_movements WHERE source_type = ? AND source_number = ?',
            array('BAPB', $number))->fields['total'];
        $journalId = receipt_post_journal($number, $date, $dpp, 'Penerimaan barang ' . $order['document_number'], $order['unit_code']);
        query('INSERT INTO goods_receipts (order_id, document_number, receipt_date, delivery_note, dpp, journal_id, received_by)
            VALUES (?, ?, ?, ?, ?, ?, ?)', array($id, $number, $date, $deliveryNote, $dpp, $journalId, $user['id']));
        query("UPDATE purchase_orders SET status = 'RECEIVED_GR', revision = revision + 1 WHERE id = ?", array($id));
        audit($user['id'], 'PO_RECEIVE', $number);
    });
    return $number;
}

function po_receipt($id)
{
    $receipt = query('SELECT document_number, receipt_date, delivery_note, dpp, journal_id
        FROM goods_receipts WHERE order_id = ?', array($id))->fields;
    if (!$receipt) return null;
    $receipt['journal'] = po_journal_lines($receipt['journal_id']);
    unset($receipt['journal_id']);
    return $receipt;
}

function po_journal_lines($journalId, $includeManualAddition = false)
{
    $lines = array();
    $manualField = $includeManualAddition ? ', l.is_manual_addition' : '';
    foreach (query('SELECT l.line_number, l.account_code, c.name AS account_name, l.debit, l.credit' . $manualField . '
        FROM journal_lines l JOIN coa_accounts c ON c.code = l.account_code
        WHERE l.journal_id = ? ORDER BY l.line_number', array($journalId)) as $line) {
        $lines[] = $line;
    }
    return $lines;
}
