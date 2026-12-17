<?php

function usp_payment_methods()
{
    return array('TUNAI' => '110010', 'BANK' => '110003', 'QRIS' => '110011');
}

function usp_posting_rules()
{
    return array('DEPOSIT' => null, 'DISBURSE' => '110014', 'REPAYMENT' => '110014', 'INTEREST' => '510074',
        'DISBURSE_ELECTRO' => '110015');
}

function usp_electro_cash_accounts()
{
    return array('UNIT TOKO' => '110009', 'UNIT USP' => '110010');
}

function usp_date_range($start, $end)
{
    if (!is_string($start) || !is_string($end) || !po_valid_date($start) || !po_valid_date($end) || $start > $end) {
        throw new InvalidArgumentException('Periksa tanggal awal dan tanggal akhir (YYYY-MM-DD).');
    }
}

function usp_history_rows($start, $end, $size = null, $offset = 0)
{
    $sql = 'SELECT t.document_number, t.transaction_date, t.member_code, t.member_name, t.member_status, t.type_name,
        t.payment_method, t.principal, t.service_amount, t.withholding_tax, t.net_cash, t.account_code, a.name AS account_name,
        t.description, u.name AS unit_name, CAST(t.journal_id AS CHAR) AS journal_id
        FROM usp_transactions t JOIN coa_accounts a ON a.code = t.account_code
        LEFT JOIN journal_entries e ON e.id = t.journal_id LEFT JOIN business_units u ON u.code = e.business_unit_code
        WHERE t.transaction_date BETWEEN ? AND ? ORDER BY t.transaction_date DESC, t.id DESC';
    if ($size !== null) return query($sql . ' LIMIT ? OFFSET ?', array($start, $end, $size, $offset));
    return query($sql, array($start, $end));
}

function usp_history($start, $end, $page, $size)
{
    $page = filter_var($page, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
    if ($page === false || !in_array($size, array('10', '20', '50', '100'), true)) {
        throw new InvalidArgumentException('Halaman atau jumlah baris tidak valid.');
    }
    $size = (int) $size;
    $result = array();
    db_transaction(function () use ($start, $end, $page, $size, &$result) {
        $summary = query('SELECT COUNT(*) AS total, COALESCE(SUM(principal), 0.00) AS total_principal,
            COALESCE(SUM(service_amount), 0.00) AS total_service, COALESCE(SUM(withholding_tax), 0.00) AS total_tax,
            COALESCE(SUM(net_cash), 0.00) AS total_net
            FROM usp_transactions WHERE transaction_date BETWEEN ? AND ?', array($start, $end))->fields;
        $total = (int) $summary['total'];
        $pages = max(1, (int) ceil($total / $size));
        $page = min($page, $pages);
        $rows = array();
        foreach (usp_history_rows($start, $end, $size, ($page - 1) * $size) as $row) $rows[] = $row;
        $result = array('rows' => $rows, 'page' => $page, 'pages' => $pages, 'page_size' => $size,
            'total' => $total) + $summary;
    });
    return $result + array('date_from' => $start, 'date_to' => $end);
}

function usp_amount($value, $label)
{
    if (!is_string($value) || !preg_match('/\A([0-9]{1,12})(?:\.([0-9]{1,2}))?\z/', $value, $parts)) {
        throw new InvalidArgumentException($label . ' harus berupa nominal dengan maksimal 12 digit dan dua desimal.');
    }
    return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
}

function usp_decimal($cents)
{
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

function usp_text_input($input, $name)
{
    return isset($input[$name]) && is_string($input[$name]) ? trim($input[$name]) : '';
}

function usp_validate_transaction($input)
{
    $row = array();
    foreach (array('request_key', 'member_code', 'type_code', 'payment_method', 'transaction_date', 'description') as $field) {
        $row[$field] = usp_text_input($input, $field);
    }
    if (!preg_match('/\A[a-f0-9]{32}\z/', $row['request_key'])
        || !preg_match('/\A[A-Z0-9][A-Z0-9-]{0,31}\z/', $row['member_code'])
        || !preg_match('/\A[A-Z0-9][A-Z0-9-]{0,23}\z/', $row['type_code'])
        || !isset(usp_payment_methods()[$row['payment_method']])) {
        throw new InvalidArgumentException('Periksa anggota, jenis transaksi, dan metode bayar.');
    }
    if (!po_valid_date($row['transaction_date']) || $row['transaction_date'] > date('Y-m-d')) {
        throw new InvalidArgumentException('Tanggal transaksi harus valid dan tidak melewati hari ini.');
    }
    if (!preg_match('/\A[^\p{C}]{0,200}\z/u', $row['description'])) {
        throw new InvalidArgumentException('Keterangan maksimal 200 karakter.');
    }
    $row['principal'] = usp_amount($input['principal'] ?? '0', 'Nominal pokok');
    $row['service_amount'] = usp_amount($input['service_amount'] ?? '0', 'Jasa, bunga, atau provisi');
    $row['unit'] = $input['unit'] ?? 'UNIT USP';
    if (!in_array($row['unit'], business_units(), true)) throw new InvalidArgumentException('Pilih unit usaha yang valid.');
    return $row;
}

function usp_opening_summary($year)
{
    return query("SELECT allocated.total AS allocated, coa.total AS target, allocated.total = coa.total AS ready,
        EXISTS (SELECT 1 FROM usp_transactions WHERE transaction_date BETWEEN ? AND ?
            AND posting_rule IN ('DISBURSE', 'REPAYMENT')) AS locked
        FROM (SELECT COALESCE(SUM(principal), 0.00) AS total FROM usp_loan_openings WHERE book_year = ?) allocated
        CROSS JOIN (SELECT COALESCE(SUM(debit - credit), 0.00) AS total FROM coa_opening_balances
            WHERE book_year = ? AND account_code = '110014') coa",
        array($year . '-01-01', $year . '-12-31', $year, $year))->fields;
}

function usp_lock_book_year()
{
    query("SELECT setting_key FROM app_settings WHERE setting_key = 'book_year' FOR UPDATE");
    return coa_book_year();
}

function usp_save_opening($input, $userId)
{
    $member = usp_text_input($input, 'member_code');
    $year = usp_text_input($input, 'book_year');
    $amount = usp_decimal(usp_amount($input['principal'] ?? '', 'Saldo awal pokok'));
    db_transaction(function () use ($year, $member, $amount, $userId) {
        if ($year !== (string) usp_lock_book_year()) throw new DomainException('Tahun buku berubah. Muat ulang saldo awal.');
        if (!query('SELECT code FROM members WHERE code = ? FOR UPDATE', array($member))->fields) {
            throw new InvalidArgumentException('Anggota tidak ditemukan.');
        }
        if ((int) usp_opening_summary($year)['locked']) {
            throw new DomainException('Saldo awal dikunci karena transaksi pinjaman sudah diposting pada tahun buku ini.');
        }
        query('INSERT INTO usp_loan_openings (book_year, member_code, principal) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE principal = VALUES(principal)', array($year, $member, $amount));
        audit($userId, 'USP_OPENING', $year . ':' . $member);
    });
}

function usp_check_loan($transaction, $rule, $limit, $year)
{
    if (!(int) usp_opening_summary($year)['ready']) {
        throw new DomainException('Saldo awal per anggota belum cocok dengan saldo Piutang SP di COA.');
    }
    $code = $transaction['member_code'];
    $opening = query('SELECT principal FROM usp_loan_openings WHERE book_year = ? AND member_code = ?', array($year, $code))->fields;
    $balance = $opening ? usp_amount($opening['principal'], 'Saldo awal pokok') : 0;
    $ceiling = usp_amount($limit, 'Plafon pinjaman');
    $disburse = $rule === 'DISBURSE';
    $delta = $disburse ? $transaction['principal'] : -$transaction['principal'];
    $date = $transaction['transaction_date'];
    $applied = false;
    $check = static function ($balance) use ($disburse, $ceiling) {
        if ($disburse && $balance > $ceiling) throw new DomainException('Pencairan melebihi sisa plafon pinjaman anggota.');
        if (!$disburse && $balance < 0) throw new DomainException('Pokok angsuran melebihi saldo pinjaman anggota.');
    };
    foreach (query("SELECT transaction_date, posting_rule, principal FROM usp_transactions WHERE member_code = ?
        AND transaction_date BETWEEN ? AND ? AND posting_rule IN ('DISBURSE', 'REPAYMENT') ORDER BY transaction_date, id",
        array($code, $year . '-01-01', $year . '-12-31')) as $movement) {
        if (!$applied && $movement['transaction_date'] > $date) {
            $balance += $delta;
            $applied = true;
            $check($balance);
        }
        $principal = usp_amount($movement['principal'], 'Nominal pokok');
        $balance += $movement['posting_rule'] === 'DISBURSE' ? $principal : -$principal;
        if ($applied) $check($balance);
    }
    if (!$applied) $check($balance + $delta);
}

function usp_posting($transaction, $rule, $counterpart)
{
    $principal = $transaction['principal'];
    $service = $transaction['service_amount'];
    $method = $transaction['payment_method'];
    $cash = usp_payment_methods()[$method];
    $tax = 0;
    if ($rule === 'INTEREST') {
        if ($principal !== 0 || $service === 0) throw new InvalidArgumentException('Isi nominal bunga simpanan lebih dari nol.');
    } elseif ($principal === 0) {
        throw new InvalidArgumentException('Isi nominal pokok lebih dari nol.');
    }
    if ($method === 'QRIS' && in_array($rule, array('DISBURSE', 'INTEREST'), true)) {
        throw new InvalidArgumentException('Pencairan dan pembayaran bunga menggunakan Tunai atau Bank.');
    }
    switch ($rule) {
        case 'DEPOSIT':
            if ($service !== 0) throw new InvalidArgumentException('Setoran simpanan hanya memakai nominal pokok.');
            $net = $principal;
            $entries = array(array($cash, $net, 0), array($counterpart, 0, $principal));
            break;
        case 'DISBURSE':
            if ($service >= $principal) throw new InvalidArgumentException('Provisi harus lebih kecil dari nominal pokok.');
            $net = $principal - $service;
            $entries = array(array($counterpart, $principal, 0), array('410066', 0, $service), array($cash, 0, $net));
            break;
        case 'DISBURSE_ELECTRO':
            $electroCash = usp_electro_cash_accounts()[$transaction['unit']] ?? null;
            if ($method !== 'TUNAI' || !$electroCash) {
                throw new InvalidArgumentException('Pencairan Elektro menggunakan Tunai dari Unit Toko atau Unit USP.');
            }
            if ($service <= 0 || $service >= $principal) {
                throw new InvalidArgumentException('Pendapatan elektronik harus lebih dari nol dan lebih kecil dari nominal pokok.');
            }
            $net = $principal - $service;
            $entries = array(array($counterpart, $principal, 0), array($electroCash, 0, $net), array('410065', 0, $service));
            break;
        case 'REPAYMENT':
            $net = $principal + $service;
            $entries = array(array($cash, $net, 0), array($counterpart, 0, $principal), array('410061', 0, $service));
            break;
        case 'INTEREST':
            $tax = $service > 24000000 ? intdiv($service + 5, 10) : 0;
            $net = $service - $tax;
            $entries = array(array($counterpart, $service, 0), array('210032', 0, $tax), array($cash, 0, $net));
            break;
        default:
            throw new DomainException('Aturan jurnal jenis transaksi tidak tersedia.');
    }
    return array($net, $tax, $entries);
}

function usp_save_transaction($transaction, $userId)
{
    $number = '';
    db_transaction(function () use ($transaction, $userId, &$number) {
        $year = usp_lock_book_year();
        $existing = query('SELECT document_number, recorded_by FROM usp_transactions WHERE request_key = ?',
            array($transaction['request_key']))->fields;
        if ($existing) {
            if ((string) $existing['recorded_by'] !== (string) $userId) throw new DomainException('Percobaan simpan tidak valid.');
            $number = $existing['document_number'];
            return;
        }
        $type = query('SELECT code, name, posting_rule, account_code FROM usp_transaction_types WHERE code = ? AND active = 1 LOCK IN SHARE MODE',
            array($transaction['type_code']))->fields;
        if (!$type) throw new InvalidArgumentException('Jenis transaksi tidak ditemukan atau tidak aktif.');
        $rule = $type['posting_rule'];
        $loan = in_array($rule, array('DISBURSE', 'REPAYMENT'), true);
        $date = $transaction['transaction_date'];
        if ((int) substr($date, 0, 4) !== $year) throw new DomainException('Tanggal transaksi harus berada pada tahun buku aktif.');

        $member = query('SELECT m.name, m.loan_limit, s.nm_sts FROM members m JOIN member_statuses s ON s.kd_sts = m.kd_sts
            WHERE m.code = ? FOR UPDATE', array($transaction['member_code']))->fields;
        if (!$member) throw new InvalidArgumentException('Anggota tidak ditemukan.');
        list($net, $tax, $entries) = usp_posting($transaction, $rule, $type['account_code']);
        if ($loan) usp_check_loan($transaction, $rule, $member['loan_limit'], $year);
        $lines = array();
        foreach ($entries as $entry) {
            if ($entry[1] === 0 && $entry[2] === 0) continue;
            if (!query('SELECT code FROM coa_accounts WHERE code = ?', array($entry[0]))->fields) {
                throw new DomainException('Akun jurnal ' . $entry[0] . ' belum tersedia di Master COA.');
            }
            $lines[] = $entry;
        }
        $number = next_document_number('USP', substr($date, 0, 4), substr($date, 5, 2));
        query('INSERT INTO journal_entries (source_type, source_number, journal_date, description, business_unit_code) VALUES (?, ?, ?, ?, ?)',
            array('USP', $number, $date, $type['name'] . ' ' . $number, $transaction['unit']));
        $journal = (string) db()->Insert_ID();
        foreach ($lines as $index => $entry) {
            query('INSERT INTO journal_lines (journal_id, line_number, account_code, debit, credit) VALUES (?, ?, ?, ?, ?)',
                array($journal, $index + 1, $entry[0], usp_decimal($entry[1]), usp_decimal($entry[2])));
        }
        query('INSERT INTO usp_transactions (document_number, request_key, transaction_date, member_code, member_name, member_status,
            type_code, type_name, posting_rule, payment_method, account_code, principal, service_amount, withholding_tax,
            net_cash, description, journal_id, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array($number, $transaction['request_key'], $date, $transaction['member_code'], $member['name'], $member['nm_sts'],
                $type['code'], $type['name'], $rule, $transaction['payment_method'], $type['account_code'],
                usp_decimal($transaction['principal']), usp_decimal($transaction['service_amount']), usp_decimal($tax),
                usp_decimal($net), $transaction['description'], $journal, $userId));
        audit($userId, 'USP_TRANSACTION', $number);
    });
    return $number;
}
