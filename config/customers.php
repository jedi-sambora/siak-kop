<?php

function customer_validate($input)
{
    $row = array();
    foreach (array('code', 'name', 'category', 'pkp_status', 'npwp', 'credit_limit', 'payment_days', 'credit_allowed', 'member_code') as $field) {
        $row[$field] = isset($input[$field]) && is_string($input[$field]) ? trim($input[$field]) : '';
    }
    $row['code'] = strtoupper($row['code']);
    if (!preg_match('/\A[A-Z0-9][A-Z0-9-]{0,31}\z/', $row['code'])) {
        throw new InvalidArgumentException('Kode customer harus berisi huruf, angka, atau tanda hubung (maksimal 32 karakter).');
    }
    if (!preg_match('/\A[^\p{C}]{1,160}\z/u', $row['name'])) {
        throw new InvalidArgumentException('Nama customer wajib diisi dan maksimal 160 karakter.');
    }
    if (!in_array($row['category'], array('UMUM', 'KARYAWAN', 'KORPORASI'), true)
        || ($row['code'] === 'CUST-000' && $row['category'] !== 'UMUM')) {
        throw new InvalidArgumentException('Kategori customer tidak valid. CUST-000 harus berkategori Umum.');
    }
    if (!in_array($row['pkp_status'], array('PKP', 'NON-PKP'), true)) {
        throw new InvalidArgumentException('Status PKP tidak valid.');
    }
    if (strlen($row['npwp']) > 32 || ($row['npwp'] !== '' && !preg_match('/\A[0-9]+(?:[.-][0-9]+)*\z/', $row['npwp']))
        || ($row['pkp_status'] === 'PKP' && $row['npwp'] === '')) {
        throw new InvalidArgumentException('NPWP wajib untuk PKP. NPWP/NIK hanya boleh berisi angka, titik, dan tanda hubung (maksimal 32 karakter).');
    }
    if (!preg_match('/\A[0-9]{1,4}\z/', $row['payment_days']) || (int) $row['payment_days'] > 3650) {
        throw new InvalidArgumentException('Termin harus berupa 0–3650 hari.');
    }
    $row['payment_days'] = (int) $row['payment_days'];
    if ($row['category'] === 'UMUM') {
        $row['credit_limit'] = '0';
        $row['credit_allowed'] = '0';
    }
    if (!preg_match('/\A(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?\z/', $row['credit_limit'])
        || !in_array($row['credit_allowed'], array('0', '1'), true)) {
        throw new InvalidArgumentException('Periksa izin kredit dan limit kredit (maksimal 12 digit dan dua desimal).');
    }
    if ($row['member_code'] !== '' && ($row['category'] !== 'KARYAWAN'
        || !preg_match('/\A[A-Z0-9][A-Z0-9-]{0,31}\z/', $row['member_code']))) {
        throw new InvalidArgumentException('Hanya customer kategori Karyawan yang dapat ditautkan ke anggota.');
    }
    $row['member_code'] = $row['member_code'] === '' ? null : $row['member_code'];
    return $row;
}

function customer_save($row, $update)
{
    $values = array($row['name'], $row['category'], $row['pkp_status'], $row['npwp'],
        $row['credit_limit'], $row['payment_days'], $row['credit_allowed']);
    if ($update) {
        $values[] = $row['code'];
        query('UPDATE customers SET name = ?, category = ?, pkp_status = ?, npwp = ?,
            credit_limit = ?, payment_days = ?, credit_allowed = ?, revision = revision + 1 WHERE code = ?', $values);
    } else {
        $values[] = $row['member_code'];
        $values[] = $row['code'];
        query('INSERT INTO customers (name, category, pkp_status, npwp, credit_limit, payment_days,
            credit_allowed, member_code, code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', $values);
    }
}
