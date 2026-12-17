<?php

function business_unit_options()
{
    return query('SELECT code, name, revision FROM business_units ORDER BY code')->GetArray();
}

function business_units()
{
    return array_column(business_unit_options(), 'code');
}

function business_unit_save($input, $userId)
{
    $code = is_string($input['code'] ?? null) ? strtoupper(trim($input['code'])) : '';
    $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
    $revision = $input['revision'] ?? '';
    if (!preg_match('/\A[A-Z0-9][A-Z0-9 _-]{0,23}\z/', $code)
        || !preg_match('/\A[^\p{C}]{1,80}\z/u', $name)
        || !is_string($revision) || ($revision !== '' && !ctype_digit($revision))) {
        throw new InvalidArgumentException('Isi kode unit yang valid dan nama unit maksimal 80 karakter.');
    }
    db_transaction(function () use ($code, $name, $revision, $userId) {
        $existing = query('SELECT revision FROM business_units WHERE code = ? FOR UPDATE', array($code))->fields;
        if ($revision === '' && $existing) throw new DomainException('Kode unit usaha sudah digunakan.');
        if ($revision !== '' && (!$existing || (string) $existing['revision'] !== $revision)) {
            throw new DomainException('Unit usaha sudah berubah. Muat ulang sebelum menyimpan.');
        }
        if ($existing) {
            query('UPDATE business_units SET name = ?, revision = revision + 1 WHERE code = ?', array($name, $code));
        } else {
            query('INSERT INTO business_units (code, name) VALUES (?, ?)', array($code, $name));
        }
        audit($userId, $existing ? 'BUSINESS_UNIT_UPDATE' : 'BUSINESS_UNIT_CREATE', $code);
    });
}
