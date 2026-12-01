<?php

function member_definition($resource)
{
    if ($resource === 'status') {
        return array('member_statuses', 'kd_sts', array('kd_sts', 'nm_sts'));
    }
    return array('members', 'code', array('code', 'name', 'department', 'kd_sts', 'loan_limit'));
}

function member_validate($input, $resource)
{
    list(, , $fields) = member_definition($resource);
    $row = array();
    foreach ($fields as $field) {
        $row[$field] = isset($input[$field]) && is_string($input[$field]) ? trim($input[$field]) : '';
    }
    $row['kd_sts'] = strtoupper($row['kd_sts']);
    if (!preg_match('/\A[A-Z0-9][A-Z0-9-]{0,19}\z/', $row['kd_sts'])) {
        throw new InvalidArgumentException('Kode status harus berisi huruf, angka, atau tanda hubung (maksimal 20 karakter).');
    }
    if ($resource === 'status') {
        if (!preg_match('/\A[^\p{C}]{1,80}\z/u', $row['nm_sts'])) {
            throw new InvalidArgumentException('Nama status wajib diisi dan maksimal 80 karakter.');
        }
        return $row;
    }
    $row['code'] = strtoupper($row['code']);
    if (!preg_match('/\A[A-Z0-9][A-Z0-9-]{0,31}\z/', $row['code'])) {
        throw new InvalidArgumentException('Kode anggota harus berisi huruf, angka, atau tanda hubung (maksimal 32 karakter).');
    }
    if (!preg_match('/\A[^\p{C}]{1,160}\z/u', $row['name']) || !preg_match('/\A[^\p{C}]{0,120}\z/u', $row['department'])) {
        throw new InvalidArgumentException('Nama anggota wajib diisi. Periksa panjang nama dan departemen.');
    }
    if (!preg_match('/\A(0|[1-9][0-9]{0,11})(?:\.([0-9]{1,2}))?\z/', $row['loan_limit'], $parts)) {
        throw new InvalidArgumentException('Plafon pinjaman harus positif atau nol, dengan maksimal dua desimal.');
    }
    $row['loan_limit'] = $parts[1] . '.' . str_pad(isset($parts[2]) ? $parts[2] : '', 2, '0');
    return $row;
}

function member_save($row, $resource, $update)
{
    list($table, $key, $fields) = member_definition($resource);
    if ($update) {
        $assignments = array();
        $values = array();
        foreach ($fields as $field) {
            if ($field !== $key) {
                $assignments[] = $field . ' = ?';
                $values[] = $row[$field];
            }
        }
        $values[] = $row[$key];
        query('UPDATE ' . $table . ' SET ' . implode(', ', $assignments)
            . ', revision = revision + 1 WHERE ' . $key . ' = ?', $values);
    } else {
        query('INSERT INTO ' . $table . ' (' . implode(', ', $fields) . ') VALUES ('
            . implode(', ', array_fill(0, count($fields), '?')) . ')', array_values($row));
    }
}
