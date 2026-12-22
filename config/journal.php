<?php

require_once __DIR__ . '/settlement.php';

function journal_preview_sources()
{
    return array(
        'pembelian' => array('BAPB', 'BAPB_RETURN', 'PO_INVOICE', 'PO_PAYMENT'),
        'pos' => array('POS', 'POS_AR'),
        'usp' => array('USP'),
        'settlement' => array('POS_QRIS', 'USP_QRIS', 'RAK')
    );
}

function journal_source_options($allowed = array())
{
    $labels = array(
        'JU' => 'Jurnal Umum', 'ADJ' => 'Penyesuaian', 'BAPB' => 'Penerimaan Barang', 'PO_INVOICE' => 'Invoice Pembelian',
        'BAPB_RETURN' => 'Retur Pembelian', 'PO_PAYMENT' => 'Pelunasan Supplier', 'POS' => 'Penjualan POS', 'POS_AR' => 'Penerimaan Piutang POS',
        'POS_QRIS' => 'Pencairan QRIS POS', 'USP' => 'Simpan Pinjam', 'USP_QRIS' => 'Pencairan QRIS USP', 'RAK' => 'Ayat Silang'
    );
    if ($allowed) return array_intersect_key($labels, array_flip($allowed));
    foreach (query('SELECT DISTINCT source_type FROM journal_entries ORDER BY source_type') as $row) {
        $code = $row['source_type'];
        if (!isset($labels[$code])) $labels[$code] = $code;
    }
    return $labels;
}

function journal_text($input, $name, $default = '')
{
    if (!isset($input[$name])) return $default;
    if (!is_string($input[$name])) throw new InvalidArgumentException('Periksa isian jurnal.');
    return trim($input[$name]);
}

function journal_filters($input, $year, $today)
{
    $first = sprintf('%04d-01-01', $year);
    $last = sprintf('%04d-12-31', $year);
    $end = max($first, min($today, $last));
    $start = journal_text($input, 'date_from', $first);
    $end = journal_text($input, 'date_to', $end);
    if (!po_valid_date($start) || !po_valid_date($end) || $start > $end) {
        throw new InvalidArgumentException('Masukkan rentang tanggal yang valid.');
    }
    $view = journal_text($input, 'view', 'journal');
    if (!in_array($view, array('journal', 'ledger'), true)) throw new InvalidArgumentException('Pilih Jurnal Umum atau Buku Besar.');
    if ($view === 'ledger' && substr($start, 0, 4) !== substr($end, 0, 4)) {
        throw new InvalidArgumentException('Rentang Buku Besar harus berada dalam satu tahun buku.');
    }
    $unit = journal_text($input, 'unit');
    if ($unit !== '' && !in_array($unit, settlement_units(), true)) throw new InvalidArgumentException('Unit usaha tidak valid.');
    $account = journal_text($input, 'account');
    if (($account !== '' || $view === 'ledger') && !preg_match('/\A[0-9]{6}\z/', $account)) {
        throw new InvalidArgumentException('Pilih kode akun COA.');
    }
    $source = $view === 'journal' ? journal_text($input, 'source') : '';
    if ($source !== '' && strlen($source) > 24) throw new InvalidArgumentException('Tipe jurnal tidak valid.');
    $document = $view === 'journal' ? journal_text($input, 'document') : '';
    if (strlen($document) > 32) throw new InvalidArgumentException('Nomor bukti maksimal 32 karakter.');
    return array('view' => $view, 'date_from' => $start, 'date_to' => $end, 'unit' => $unit, 'account' => $account,
        'source' => $source, 'document' => $document);
}

function journal_offset($page)
{
    if (!is_string($page) || !preg_match('/\A[1-9][0-9]{0,6}\z/', $page)) throw new InvalidArgumentException('Halaman tidak valid.');
    return ((int) $page - 1) * 50;
}

function journal_source_scope($sources)
{
    return $sources ? ' AND p.source_type IN (' . implode(', ', array_fill(0, count($sources), '?')) . ')' : '';
}

function journal_row_scope($filters)
{
    $sql = ' FROM journal_postings p WHERE p.journal_date BETWEEN ? AND ?';
    $parameters = array($filters['date_from'], $filters['date_to']);
    foreach (array('unit' => 'unit_code', 'account' => 'account_code', 'source' => 'source_type', 'document' => 'source_number') as $key => $column) {
        if (($filters[$key] ?? '') === '') continue;
        $sql .= ' AND p.' . $column . ' = ?';
        $parameters[] = $filters[$key];
    }
    $sources = $filters['allowed_sources'] ?? array();
    $ids = $filters['journal_ids'] ?? array();
    return array($sql . journal_source_scope($sources) . journal_id_scope($ids), array_merge($parameters, $sources, $ids));
}

function journal_rows($filters, $offset = null, $opening = null)
{
    list($scope, $parameters) = journal_row_scope($filters);
    $sql = 'SELECT p.*';
    if ($opening !== null) {
        $sql .= ', CAST(? AS DECIMAL(40,2)) + SUM(p.debit - p.credit) OVER (
            ORDER BY p.journal_date, p.journal_id, p.line_number ROWS UNBOUNDED PRECEDING) AS balance';
        array_unshift($parameters, $opening);
    }
    $sql .= $scope;
    $sql .= $opening === null
        ? ' ORDER BY p.journal_date DESC, p.journal_id DESC, p.line_number'
        : ' ORDER BY p.journal_date, p.journal_id, p.line_number';
    if ($offset !== null) $sql .= ' LIMIT 51 OFFSET ' . (int) $offset;
    return query($sql, $parameters);
}

function ledger_summary($filters)
{
    $date = $filters['date_from'];
    $year = substr($date, 0, 4);
    $account = $filters['account'];
    if (!query('SELECT code FROM coa_accounts WHERE code = ?', array($account))->fields) {
        throw new InvalidArgumentException('Akun COA tidak ditemukan.');
    }
    $unit = $filters['unit'];
    return query('SELECT opening.balance + movement.prior_balance AS opening, movement.debit, movement.credit,
        opening.balance + movement.prior_balance + movement.debit - movement.credit AS closing
        FROM (
            SELECT COALESCE(SUM(b.debit - b.credit), 0.00) AS balance
            FROM coa_opening_balances b JOIN coa_accounts a ON a.code = b.account_code
            WHERE b.book_year = ? AND b.account_code = ? AND (? = \'\' OR a.default_unit = ?)
        ) opening CROSS JOIN (
            SELECT COALESCE(SUM(CASE WHEN journal_date < ? THEN debit - credit ELSE 0 END), 0.00) AS prior_balance,
                COALESCE(SUM(CASE WHEN journal_date >= ? THEN debit ELSE 0 END), 0.00) AS debit,
                COALESCE(SUM(CASE WHEN journal_date >= ? THEN credit ELSE 0 END), 0.00) AS credit
            FROM journal_postings WHERE account_code = ? AND journal_date BETWEEN ? AND ?
                AND (? = \'\' OR unit_code = ?)
        ) movement', array($year, $account, $unit, $unit,
        $date, $date, $date, $account, $year . '-01-01', $filters['date_to'], $unit, $unit))->fields;
}

function journal_history($filters, $page)
{
    $offset = journal_offset($page);
    $result = null;
    db_transaction(function () use ($filters, $offset, &$result) {
        $summary = $filters['view'] === 'ledger' ? ledger_summary($filters) : null;
        $rows = journal_rows($filters, $offset, $summary === null ? null : $summary['opening'])->GetArray();
        if ($summary === null) {
            list($scope, $parameters) = journal_row_scope($filters);
            $totals = query('SELECT COALESCE(SUM(p.debit), 0.00) AS debit, COALESCE(SUM(p.credit), 0.00) AS credit'
                . $scope, $parameters)->fields;
        } else {
            $totals = array('debit' => $summary['debit'], 'credit' => $summary['credit']);
        }
        $more = count($rows) > 50;
        if ($more) array_pop($rows);
        $publicFilters = $filters;
        unset($publicFilters['allowed_sources']);
        $result = array('rows' => $rows, 'has_more' => $more, 'summary' => $summary, 'totals' => $totals, 'filters' => $publicFilters);
    });
    return $result;
}

function journal_detail($id, $sources = array())
{
    if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,19}\z/', $id)) {
        throw new InvalidArgumentException('Nomor internal jurnal tidak valid.');
    }
    return journal_details(array($id), $sources);
}

function journal_id_scope($ids)
{
    return $ids ? ' AND p.journal_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')' : '';
}

function journal_details($ids, $sources)
{
    return query('SELECT p.*, CAST(p.journal_id AS CHAR) AS preview_id FROM journal_postings p WHERE 1 = 1'
        . journal_source_scope($sources) . journal_id_scope($ids) . ' ORDER BY p.journal_date, p.journal_id, p.line_number',
        array_merge($sources, $ids))->GetArray();
}

function journal_amount($line, $name)
{
    $amount = journal_text($line, $name);
    if ($amount === '') return '0.00';
    if (!preg_match('/\A([0-9]{1,18})(?:\.([0-9]{1,2}))?\z/', $amount, $parts)) {
        throw new InvalidArgumentException('Nominal jurnal maksimal 18 digit dan dua desimal.');
    }
    return (ltrim($parts[1], '0') ?: '0') . '.' . str_pad($parts[2] ?? '', 2, '0');
}

function journal_manual_save($input, $userId)
{
    $key = journal_text($input, 'request_key');
    $type = journal_text($input, 'source');
    $date = journal_text($input, 'journal_date');
    $unit = journal_text($input, 'unit');
    $description = journal_text($input, 'description');
    if (!preg_match('/\A[a-f0-9]{32}\z/', $key) || !in_array($type, array('JU', 'ADJ'), true)
        || !in_array($unit, settlement_units(), true)) {
        throw new InvalidArgumentException('Periksa jenis jurnal dan unit usaha.');
    }
    if (!po_valid_date($date) || $date > date('Y-m-d')) throw new InvalidArgumentException('Tanggal jurnal tidak valid atau melewati hari ini.');
    if (!preg_match('/\A[^\p{C}]{1,200}\z/u', $description)) throw new InvalidArgumentException('Isi uraian jurnal, maksimal 200 karakter.');
    $lines = json_decode(journal_text($input, 'lines'), true);
    if (!is_array($lines) || count($lines) < 2 || count($lines) > 100) {
        throw new InvalidArgumentException('Jurnal harus berisi 2 sampai 100 baris.');
    }
    $entries = array();
    $amounts = array();
    foreach ($lines as $line) {
        if (!is_array($line)) throw new InvalidArgumentException('Baris jurnal tidak valid.');
        $account = journal_text($line, 'account');
        $debit = journal_amount($line, 'debit');
        $credit = journal_amount($line, 'credit');
        if (!preg_match('/\A[0-9]{6}\z/', $account) || ($debit === '0.00') === ($credit === '0.00')) {
            throw new InvalidArgumentException('Pilih akun dan isi tepat satu sisi debit atau kredit pada setiap baris.');
        }
        $entries[] = array($account, $debit, $credit);
        $amounts[] = $debit;
        $amounts[] = $credit;
    }
    $hash = hash('sha256', json_encode(array($type, $date, $unit, $description, $entries)));
    $number = '';
    db_transaction(function () use ($key, $type, $date, $unit, $description, $entries, $amounts, $hash, $userId, &$number) {
        query("SELECT setting_key FROM app_settings WHERE setting_key = 'book_year' FOR UPDATE");
        $previous = query('SELECT m.recorded_by, m.payload_hash, e.source_number FROM manual_journals m
            JOIN journal_entries e ON e.id = m.journal_id WHERE m.request_key = ?', array($key))->fields;
        if ($previous) {
            if ((string) $previous['recorded_by'] !== (string) $userId || $previous['payload_hash'] !== $hash) {
                throw new DomainException('Permintaan simpan sudah digunakan untuk jurnal lain.');
            }
            $number = $previous['source_number'];
            return;
        }
        if ((int) substr($date, 0, 4) !== coa_book_year()) throw new DomainException('Tanggal jurnal harus berada pada tahun buku aktif.');
        $parts = array_fill(0, count($entries), 'SELECT CAST(? AS DECIMAL(20,2)) AS debit, CAST(? AS DECIMAL(20,2)) AS credit');
        $balance = query('SELECT SUM(debit) = SUM(credit) AS balanced FROM (' . implode(' UNION ALL ', $parts) . ') AS amount_lines', $amounts)->fields;
        if (!(int) $balance['balanced']) throw new InvalidArgumentException('Total debit harus sama dengan total kredit.');
        $number = next_document_number($type, substr($date, 0, 4), substr($date, 5, 2));
        $id = post_fund_journal($type, $number, $date, $description, $entries);
        query('INSERT INTO manual_journals (journal_id, request_key, payload_hash, unit_code, recorded_by) VALUES (?, ?, ?, ?, ?)',
            array($id, $key, $hash, $unit, $userId));
        audit($userId, 'MANUAL_JOURNAL', $number);
    });
    return $number;
}
