<?php

function supplier_validate($input)
{
    $row = array();
    foreach (array('code', 'name', 'npwp', 'pkp_status', 'payment_days', 'address', 'contact') as $field) {
        $row[$field] = isset($input[$field]) && is_string($input[$field]) ? trim($input[$field]) : '';
    }
    $row['code'] = strtoupper($row['code']);
    if (!preg_match('/\A[A-Z0-9][A-Z0-9-]{0,23}\z/', $row['code'])) {
        throw new InvalidArgumentException('Kode supplier harus berisi huruf, angka, atau tanda hubung (maksimal 24 karakter).');
    }
    foreach (array('name' => 160, 'address' => 240, 'contact' => 160) as $field => $limit) {
        $minimum = $field === 'name' ? 1 : 0;
        if (!preg_match('/\A[^\p{C}]{' . $minimum . ',' . $limit . '}\z/u', $row[$field])) {
            throw new InvalidArgumentException('Nama supplier wajib diisi. Periksa panjang nama, alamat, dan PIC.');
        }
    }
    if (!in_array($row['pkp_status'], array('PKP', 'NON-PKP'), true)) {
        throw new InvalidArgumentException('Status PKP tidak valid.');
    }
    if (!preg_match('/\A[0-9]{1,32}(?:[.-][0-9]+)*\z/', $row['npwp']) && $row['npwp'] !== '') {
        throw new InvalidArgumentException('NPWP hanya boleh berisi angka, titik, dan tanda hubung.');
    }
    if (strlen($row['npwp']) > 32 || ($row['pkp_status'] === 'PKP' && $row['npwp'] === '')) {
        throw new InvalidArgumentException('NPWP wajib untuk supplier PKP dan maksimal 32 karakter.');
    }
    if (!preg_match('/\A[0-9]{1,4}\z/', $row['payment_days']) || (int) $row['payment_days'] > 3650) {
        throw new InvalidArgumentException('Termin harus berupa 0–3650 hari.');
    }
    $row['payment_days'] = (int) $row['payment_days'];
    return $row;
}

function supplier_save($row, $update)
{
    $values = array($row['name'], $row['npwp'], $row['pkp_status'], $row['payment_days'], $row['address'], $row['contact'], $row['code']);
    if ($update) {
        query('UPDATE suppliers SET name = ?, npwp = ?, pkp_status = ?, payment_days = ?, address = ?, contact = ?,
            revision = revision + 1 WHERE code = ?', $values);
    } else {
        query('INSERT INTO suppliers (name, npwp, pkp_status, payment_days, address, contact, code) VALUES (?, ?, ?, ?, ?, ?, ?)', $values);
    }
}
