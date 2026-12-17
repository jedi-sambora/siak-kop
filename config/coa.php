<?php

require_once __DIR__ . '/business-units.php';

function coa_book_year()
{
    $row = query("SELECT setting_value FROM app_settings WHERE setting_key = 'book_year'")->fields;
    if (!$row || !preg_match('/\A[1-9][0-9]{3}\z/', $row['setting_value'])) {
        throw new RuntimeException('Tahun buku belum diatur.');
    }
    return (int) $row['setting_value'];
}

function coa_amount($value)
{
    if (!preg_match('/\A(0|[1-9][0-9]{0,11})(?:\.([0-9]{1,2}))?\z/', $value, $parts)) {
        throw new InvalidArgumentException('Nominal harus positif atau nol, dengan maksimal dua desimal.');
    }
    return $parts[1] . '.' . str_pad(isset($parts[2]) ? $parts[2] : '', 2, '0');
}

function coa_validate($input)
{
    $row = array();
    foreach (array('code', 'name', 'category', 'subcategory', 'default_unit', 'normal_side', 'debit', 'credit') as $field) {
        $row[$field] = isset($input[$field]) && is_string($input[$field]) ? trim($input[$field]) : '';
    }
    if (!preg_match('/\A[0-9]{6}\z/', $row['code'])) {
        throw new InvalidArgumentException('Kode COA harus berisi enam digit.');
    }
    if (!preg_match('/\A[^\p{C}]{1,160}\z/u', $row['name']) || !preg_match('/\A[^\p{C}]{1,120}\z/u', $row['subcategory'])) {
        throw new InvalidArgumentException('Nama akun dan subkategori wajib diisi sesuai batas panjang.');
    }
    if (!in_array($row['category'], array('ASET', 'KEWAJIBAN', 'EKUITAS', 'PENDAPATAN', 'BEBAN'), true)
        || !in_array($row['default_unit'], business_units(), true)
        || !in_array($row['normal_side'], array('D', 'K'), true)) {
        throw new InvalidArgumentException('Kategori, unit, atau saldo normal tidak valid.');
    }
    $row['debit'] = coa_amount($row['debit']);
    $row['credit'] = coa_amount($row['credit']);
    if ($row['debit'] !== '0.00' && $row['credit'] !== '0.00') {
        throw new InvalidArgumentException('Isi saldo awal pada sisi debit atau kredit saja.');
    }
    return $row;
}

function coa_row($code, $year, $lock = false)
{
    $sql = 'SELECT a.code, a.name, a.category, a.subcategory, a.default_unit, a.normal_side,
        COALESCE(b.debit, 0.00) AS debit, COALESCE(b.credit, 0.00) AS credit
        FROM coa_accounts a LEFT JOIN coa_opening_balances b ON b.account_code = a.code AND b.book_year = ?
        WHERE a.code = ?';
    return query($sql . ($lock ? ' FOR UPDATE' : ''), array($year, $code))->fields;
}

function coa_write($row, $year, $existing)
{
    $values = array($row['name'], $row['category'], $row['subcategory'], $row['default_unit'], $row['normal_side'], $row['code']);
    if ($existing) {
        query('UPDATE coa_accounts SET name = ?, category = ?, subcategory = ?, default_unit = ?, normal_side = ? WHERE code = ?', $values);
    } else {
        query('INSERT INTO coa_accounts (name, category, subcategory, default_unit, normal_side, code) VALUES (?, ?, ?, ?, ?, ?)', $values);
    }
    query('INSERT INTO coa_opening_balances (book_year, account_code, debit, credit) VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE debit = ?, credit = ?', array($year, $row['code'], $row['debit'], $row['credit'], $row['debit'], $row['credit']));
}

function coa_totals($year)
{
    return query('SELECT COALESCE(SUM(debit), 0.00) AS debit, COALESCE(SUM(credit), 0.00) AS credit,
        COALESCE(SUM(debit - credit), 0.00) AS difference FROM coa_opening_balances WHERE book_year = ?', array($year))->fields;
}

function coa_version($row)
{
    return hash('sha256', json_encode($row));
}
