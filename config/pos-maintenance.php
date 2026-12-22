<?php
require_once __DIR__ . '/journal.php';
require_once __DIR__ . '/pos-ppn.php';

function pos_sale_id($input)
{
    $id = $input['id'] ?? '';
    if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $id)) {
        throw new InvalidArgumentException('Nomor internal penjualan tidak valid.');
    }
    return $id;
}

function pos_sale_record($id, $lock = false)
{
    $sale = query("SELECT s.document_number, s.sale_date, s.customer_code, s.customer_name, s.sale_type, s.payment_method,
        s.customer_pkp_status, s.transaction_description, s.dpp, s.ppn, s.hpp, e.id AS journal_id,
        COALESCE(e.business_unit_code, 'UNIT TOKO') AS unit_code, u.name AS unit_name,
        r.due_date, r.open_amount, q.status AS qris_status, q.amount AS qris_amount
        FROM pos_sales s LEFT JOIN pos_receivables r ON r.sale_id = s.id LEFT JOIN pos_qris_queue q ON q.sale_id = s.id
        LEFT JOIN journal_entries e ON e.id = s.journal_id AND e.source_type = 'POS' AND e.source_number = s.document_number
        LEFT JOIN business_units u ON u.code = e.business_unit_code
        WHERE s.id = ?" . ($lock ? ' FOR UPDATE OF s' : ''), array($id))->fields;
    if (!$sale) return null;

    $sale['lines'] = query('SELECT line_number, sku, item_name, unit_code, quantity, unit_price, line_total, unit_cost,
        ROUND(quantity * unit_cost, 0) AS cost_total
        FROM pos_sale_lines WHERE sale_id = ? ORDER BY line_number', array($id))->GetArray();
    $sale['journal'] = po_journal_lines($sale['journal_id'], true);
    $sale['bill_payment'] = pos_bill_payment($id);
    $sale['revision'] = hash('sha256', serialize($sale));
    return $sale;
}

function pos_require_current_sale($id, $input)
{
    $sale = pos_sale_record($id, true);
    if (!$sale || ($input['revision'] ?? '') !== $sale['revision']) {
        throw new DomainException('Penjualan sudah berubah atau dihapus. Muat ulang riwayat.');
    }
    if (!$sale['journal_id']) throw new DomainException('Jurnal penjualan tidak ditemukan.');
    if ((int) substr($sale['sale_date'], 0, 4) !== coa_book_year()) {
        throw new DomainException('Perubahan penjualan hanya tersedia untuk tahun buku aktif.');
    }
    return $sale;
}

function pos_remove_bill_payment($id, $userId)
{
    $payment = query('SELECT document_number, journal_id, payment_date FROM pos_bill_payments WHERE sale_id = ? FOR UPDATE',
        array($id))->fields;
    if (!$payment) return;
    pos_validate_payment_year($payment['payment_date']);
    query('DELETE FROM pos_bill_payments WHERE sale_id = ?', array($id));
    query('DELETE FROM journal_lines WHERE journal_id = ?', array($payment['journal_id']));
    query('DELETE FROM journal_entries WHERE id = ?', array($payment['journal_id']));
    audit($userId, 'POS_PAYMENT_DELETE', $payment['document_number']);
}

function pos_validate_payment_year($date)
{
    if ((int) substr($date, 0, 4) !== coa_book_year()) {
        throw new DomainException('Pembayaran terhubung berada di luar tahun buku aktif.');
    }
}

function pos_remove_stock_movements($sale)
{
    $movements = query("SELECT DISTINCT COALESCE(business_unit_code, ?) AS unit_code, movement_date
        FROM inventory_movements WHERE source_type = 'POS' AND source_number = ?",
        array($sale['unit_code'], $sale['document_number']))->GetArray();
    $firstDate = null;
    foreach ($movements as $movement) {
        if ($movement['unit_code'] !== $sale['unit_code']) {
            throw new DomainException('Unit mutasi stok berbeda dari unit jurnal penjualan.');
        }
        $firstDate = $firstDate === null ? $movement['movement_date'] : min($firstDate, $movement['movement_date']);
    }
    query("DELETE FROM inventory_movements WHERE source_type = 'POS' AND source_number = ?", array($sale['document_number']));
    if ($firstDate !== null) inventory_refresh_pos_closings($sale['unit_code'], $firstDate);
}

function pos_delete_sale($input, $userId)
{
    $id = pos_sale_id($input);
    $unit = pos_sale_unit_hint($id);
    $number = '';
    db_transaction(function () use ($id, $unit, $input, $userId, &$number) {
        inventory_lock_unit($unit);
        $current = pos_require_current_sale($id, $input);
        if ($unit !== $current['unit_code']) throw new DomainException('Unit penjualan sudah berubah. Muat ulang riwayat.');
        pos_remove_stock_movements($current);
        pos_remove_bill_payment($id, $userId);
        query('DELETE FROM pos_receivables WHERE sale_id = ?', array($id));
        query('DELETE FROM pos_qris_queue WHERE sale_id = ?', array($id));
        query('DELETE FROM pos_sale_lines WHERE sale_id = ?', array($id));
        query('DELETE FROM pos_sales WHERE id = ?', array($id));
        query('DELETE FROM journal_lines WHERE journal_id = ?', array($current['journal_id']));
        query('DELETE FROM journal_entries WHERE id = ?', array($current['journal_id']));
        $number = $current['document_number'];
        audit($userId, 'POS_DELETE', $number);
    });
    return $number;
}

function pos_edit_lines($submitted, $original)
{
    $byNumber = array_column($original, null, 'line_number');
    $entries = array();
    $seen = array();
    foreach ($submitted as $line) {
        $previous = $byNumber[$line['line_number'] ?? 0] ?? null;
        if (!empty($line['line_number']) && (!$previous || $previous['sku'] !== $line['sku'])) {
            throw new DomainException('Rincian barang telah berubah. Buka ulang penjualan.');
        }
        $item = $previous ?: pos_current_item($line);
        $item['quantity'] = $line['quantity'];
        $item['unit_price'] = journal_amount($line, 'unit_price');
        if (array_key_exists('unit_cost', $line)) {
            $item['unit_cost'] = $line['unit_cost'] === '' ? null : pos_whole_hpp(journal_amount($line, 'unit_cost'));
        }
        $identity = $item['sku'] . ':' . $item['unit_price'];
        if (isset($seen[$identity])) {
            throw new InvalidArgumentException('Gabungkan jumlah barang dengan SKU dan harga jual yang sama.');
        }
        $seen[$identity] = true;
        $entries[] = $item;
    }
    if (!$entries && $original) throw new InvalidArgumentException('Penjualan harus memiliki minimal satu barang.');
    return $entries;
}

function pos_line_stock_totals($lines)
{
    $stock = array();
    foreach ($lines as $line) {
        $sku = $line['sku'];
        $unit = $line['unit_code'];
        $stock[$sku][$unit] = ($stock[$sku][$unit] ?? 0) + inventory_quantity_milli($line['quantity']);
    }
    return $stock;
}

function pos_update_sale($input, $userId)
{
    $id = pos_sale_id($input);
    $sale = pos_validate($input, true);
    $sourceUnit = pos_sale_unit_hint($id);
    $units = array_unique(array($sourceUnit, $sale['unit']));
    sort($units, SORT_STRING);
    $number = '';
    db_transaction(function () use ($id, $sale, $sourceUnit, $units, $input, $userId, &$number) {
        foreach ($units as $unit) inventory_lock_unit($unit);
        $current = pos_require_current_sale($id, $input);
        if ($sourceUnit !== $current['unit_code']) throw new DomainException('Unit penjualan sudah berubah. Buka ulang penjualan.');
        $date = $sale['date'];
        $unit = $sale['unit'];
        $number = $current['document_number'];
        if ((int) substr($date, 0, 4) !== coa_book_year()) throw new DomainException('Tanggal penjualan harus berada pada tahun buku aktif.');

        $customer = query('SELECT code, name, category, pkp_status, npwp, credit_limit, payment_days, credit_allowed
            FROM customers WHERE code = ? FOR UPDATE', array($sale['customer']))->fields;
        if (!$customer) throw new InvalidArgumentException('Customer tidak ditemukan.');

        $sameCustomer = $customer['code'] === $current['customer_code'];
        $sameMethod = $sale['payment'] === $current['payment_method'];
        $sameDate = $date === $current['sale_date'];
        $previousCustomer = $sameCustomer ? $customer : query('SELECT pkp_status, npwp FROM customers WHERE code = ?',
            array($current['customer_code']))->fields;
        $oldTax = pos_ppn_account(array('pkp_status' => $current['customer_pkp_status'] ?? $previousCustomer['pkp_status'],
            'npwp' => $previousCustomer['npwp']));

        $lines = pos_edit_lines($sale['lines'], $current['lines']);
        $original = $current['lines'];
        $stock = pos_line_stock_totals($lines);
        $stockChanged = !$sameDate || $unit !== $sourceUnit;
        $totals = array_intersect_key($current, array_flip(array('dpp', 'ppn', 'hpp')));
        $lineValues = static function ($rows) {
            return array_map(static function ($line) {
                return array($line['sku'], $line['unit_code'], inventory_quantity_milli($line['quantity']), $line['unit_cost'], $line['unit_price']);
            }, $rows);
        };
        $linesChanged = $lineValues($lines) !== $lineValues($original);
        if ($linesChanged) {
            query('DELETE FROM pos_sale_lines WHERE sale_id = ?', array($id));
            foreach ($lines as $index => $line) pos_insert_line($id, $index + 1, $line);
            $totals = pos_sale_totals($id);
            $stockValues = static function ($rows) use ($lineValues) {
                return array_map(static function ($values) { return array_slice($values, 0, 4); }, $lineValues($rows));
            };
            $stockChanged = $stockChanged || $stockValues($lines) !== $stockValues($original);
        }
        if ($stockChanged && ($lines || $original)) {
            pos_remove_stock_movements($current);
            $period = inventory_pos_posting_period($unit, $date);
            if ($period) {
                foreach ($stock as $sku => $byUnit) {
                    foreach ($byUnit as $uom => $quantity) {
                        $amount = intdiv($quantity, 1000) . '.' . str_pad((string) ($quantity % 1000), 3, '0', STR_PAD_LEFT);
                        inventory_require_quantity($unit, $period, $date, (string) $sku, (string) $uom, $amount);
                    }
                }
            }
            pos_insert_stock_movements($id, $number, $date, $unit);
        }

        $sameDpp = $totals['dpp'] === $current['dpp'];
        if ($sameDpp) {
            $totals['ppn'] = query('SELECT CAST(ROUND(CAST(? AS DECIMAL(20,2)), 0) AS DECIMAL(20,2)) AS ppn',
                array($current['ppn']))->fields['ppn'];
        }
        $gross = pos_gross($totals);
        $oldGross = pos_gross($current);
        $sameGross = $gross === $oldGross;
        $taxRoundingOnly = $sameDpp && $totals['ppn'] !== $current['ppn'] && $totals['hpp'] === $current['hpp']
            && $sameCustomer && $sameMethod && $sale['type'] === $current['sale_type'];
        $paymentRemoved = $current['bill_payment'] && ($input['remove_payment'] ?? '') === '1';
        if ($paymentRemoved) pos_remove_bill_payment($id, $userId);
        $roundedBill = $taxRoundingOnly && $sameDate && !$paymentRemoved;
        if ($roundedBill) {
            pos_round_ppn_bill(array('id' => $id, 'document_number' => $number, 'payment_method' => $sale['payment'],
                'old_gross' => $oldGross, 'new_gross' => $gross));
        }
        if ($current['bill_payment'] && !$paymentRemoved) {
            if (!$sameCustomer || !$sameMethod || (!$sameGross && !$roundedBill) || $date > $current['bill_payment']['payment_date']) {
                throw new DomainException('Batalkan pembayaran terkait di formulir untuk mengubah customer, metode, bruto, atau tanggal setelah pembayaran.');
            }
            if ($unit !== $sourceUnit) {
                pos_validate_payment_year($current['bill_payment']['payment_date']);
                query('UPDATE journal_entries j JOIN pos_bill_payments p ON p.journal_id = j.id
                    SET j.business_unit_code = ? WHERE p.sale_id = ?', array($unit, $id));
            }
        } elseif (!$roundedBill && ($paymentRemoved || !$sameMethod || !$sameCustomer || !$sameGross || !$sameDate)) {
            pos_update_open_bill($id, $sale, $current, $customer, $gross,
                !$paymentRemoved && $sameCustomer && $sameMethod && $sameGross);
        }

        $oldEntries = pos_default_journal($current['payment_method'], $current['sale_type'], $oldTax, $current);
        $newEntries = pos_default_journal($sale['payment'], $sale['type'], $sameCustomer ? $oldTax : pos_ppn_account($customer), $totals);
        if ($taxRoundingOnly && ($input['reset_coa'] ?? '') !== '1') {
            pos_round_ppn_journal($current['journal_id'], $number, 1, 3,
                $oldGross, $current['ppn'], $gross, $totals['ppn']);
        } elseif ($oldEntries !== $newEntries || ($input['reset_coa'] ?? '') === '1') {
            $posted = array_map(static function ($line) {
                return array($line['account_code'], $line['debit'], $line['credit']);
            }, $current['journal']);
            if ($posted !== $oldEntries && ($input['reset_coa'] ?? '') !== '1') {
                throw new DomainException('Perubahan ini mengubah jurnal penjualan. Pilih susun ulang jurnal untuk mengganti COA yang sebelumnya diedit.');
            }
            query('DELETE FROM journal_lines WHERE journal_id = ?', array($current['journal_id']));
            pos_insert_journal_lines($current['journal_id'], $newEntries);
            if (($input['reset_coa'] ?? '') === '1') audit($userId, 'POS_COA_RESET', $number);
        }
        query('UPDATE journal_entries SET journal_date = ?, business_unit_code = ? WHERE id = ?',
            array($date, $unit, $current['journal_id']));
        query('UPDATE pos_sales SET sale_date = ?, customer_code = ?, sale_type = ?, payment_method = ?,
            transaction_description = ?, dpp = ?, ppn = ?, hpp = ? WHERE id = ?',
            array($date, $customer['code'], $sale['type'], $sale['payment'], $sale['description'], $totals['dpp'], $totals['ppn'], $totals['hpp'], $id));
        if (!$sameCustomer) {
            query('UPDATE pos_sales SET customer_name = ?, customer_category = ?, customer_pkp_status = ? WHERE id = ?',
                array($customer['name'], $customer['category'], $customer['pkp_status'], $id));
        }
        audit($userId, 'POS_UPDATE', $number);
    });
    return $number;
}

function pos_update_open_bill($id, $sale, $current, $customer, $gross, $sameTerms)
{
    query('DELETE FROM pos_receivables WHERE sale_id = ?', array($id));
    query('DELETE FROM pos_qris_queue WHERE sale_id = ?', array($id));
    if ($sale['payment'] === 'KREDIT') {
        if (!$sameTerms) {
            if ($customer['category'] === 'UMUM' || !(int) $customer['credit_allowed']) {
                throw new InvalidArgumentException('Customer ini tidak diizinkan bertransaksi kredit.');
            }
            $limit = query('SELECT COALESCE(SUM(open_amount), 0) + CAST(? AS DECIMAL(20,2)) <= CAST(? AS DECIMAL(14,2)) AS enough
                FROM pos_receivables WHERE customer_code = ? FOR UPDATE', array($gross, $customer['credit_limit'], $customer['code']))->fields;
            if (!(int) $limit['enough']) throw new InvalidArgumentException('Total penjualan melebihi sisa limit kredit customer.');
        }
        $due = $sameTerms && $current['due_date'] && $sale['date'] === $current['sale_date'] ? $current['due_date']
            : (new DateTimeImmutable($sale['date']))->modify('+' . (int) $customer['payment_days'] . ' days')->format('Y-m-d');
        query('INSERT INTO pos_receivables (sale_id, customer_code, due_date, open_amount) VALUES (?, ?, ?, ?)',
            array($id, $customer['code'], $due, $gross));
    } elseif ($sale['payment'] === 'QRIS') {
        query('INSERT INTO pos_qris_queue (sale_id, amount) VALUES (?, ?)', array($id, $gross));
    }
}

function pos_update_coa($input, $userId)
{
    $id = pos_sale_id($input);
    $lines = json_decode(journal_text($input, 'journal'), true);
    if (!is_array($lines) || !array_is_list($lines) || count($lines) < 2 || count($lines) > 65535) {
        throw new InvalidArgumentException('Jurnal penjualan harus memiliki minimal dua baris.');
    }
    $entries = array();
    foreach ($lines as $line) {
        if (!is_array($line)) throw new InvalidArgumentException('Baris jurnal tidak valid.');
        $number = $line['line_number'] ?? 0;
        $account = journal_text($line, 'account');
        $debit = journal_amount($line, 'debit');
        $credit = journal_amount($line, 'credit');
        if (!is_int($number) || $number < 0 || $number > 65535 || ($number && isset($entries[$number]))
            || !preg_match('/\A[0-9]{6}\z/', $account) || ($debit === '0.00') === ($credit === '0.00')) {
            throw new InvalidArgumentException('Pilih akun dan isi salah satu nominal debit atau kredit pada setiap baris.');
        }
        $entries[$number ?: -count($entries) - 1] = array($account, $debit, $credit);
    }

    $document = '';
    db_transaction(function () use ($id, $input, $entries, $userId, &$document) {
        $sale = pos_require_current_sale($id, $input);
        $document = $sale['document_number'];
        $journal = $sale['journal_id'];
        $previous = array_column($sale['journal'], null, 'line_number');
        $last = $previous ? max(array_keys($previous)) : 0;
        $changes = count(array_diff_key($previous, $entries));
        foreach ($entries as $number => $entry) {
            $old = $previous[$number] ?? null;
            if (!$old || $entry !== array($old['account_code'], $old['debit'], $old['credit'])) $changes++;
        }
        if ($changes > 100) throw new InvalidArgumentException('Maksimal 100 perubahan per penyimpanan.');

        foreach ($previous as $number => $line) {
            if (!isset($entries[$number])) {
                query('DELETE FROM journal_lines WHERE journal_id = ? AND line_number = ?', array($journal, $number));
                audit($userId, 'POS_COA_EDIT', sprintf('%s #%d -%s', $document, $number, $line['account_code']));
            }
        }
        foreach ($entries as $number => $entry) {
            $old = $previous[$number] ?? null;
            if ($old && $entry === array($old['account_code'], $old['debit'], $old['credit'])) continue;
            if (!query('SELECT code FROM coa_accounts WHERE code = ? FOR SHARE', array($entry[0]))->fields) {
                throw new InvalidArgumentException('Kode COA ' . $entry[0] . ' tidak ditemukan.');
            }
            if ($old) {
                query('UPDATE journal_lines SET account_code = ?, debit = ?, credit = ? WHERE journal_id = ? AND line_number = ?',
                    array_merge($entry, array($journal, $number)));
                $change = $old['account_code'] === $entry[0] ? 'nominal ' . $entry[0] : $old['account_code'] . '>' . $entry[0];
                audit($userId, 'POS_COA_EDIT', sprintf('%s #%d %s', $document, $number, $change));
            } elseif ($number < 0 && $last < 65535) {
                $last++;
                query('INSERT INTO journal_lines (account_code, debit, credit, journal_id, line_number, is_manual_addition)
                    VALUES (?, ?, ?, ?, ?, 1)', array_merge($entry, array($journal, $last)));
                audit($userId, 'POS_COA_EDIT', sprintf('%s #%d +%s', $document, $last, $entry[0]));
            } else {
                throw new InvalidArgumentException('Nomor baris jurnal tidak valid.');
            }
        }
        $totals = query('SELECT SUM(debit) = SUM(credit) AS balanced FROM journal_lines WHERE journal_id = ?', array($journal))->fields;
        if (!(int) $totals['balanced']) throw new InvalidArgumentException('Total debit jurnal harus sama dengan total kredit.');
    });
    return $document;
}
