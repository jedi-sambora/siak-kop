<?php

function item_validate($input)
{
    $row = array();
    foreach (array('sku', 'name', 'unit', 'active') as $field) {
        $row[$field] = isset($input[$field]) && is_string($input[$field]) ? trim($input[$field]) : '';
    }
    $row['sku'] = strtoupper($row['sku']);
    if (!preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,39}\z/', $row['sku'])) {
        throw new InvalidArgumentException('SKU maksimal 40 karakter. Gunakan huruf, angka, titik, garis bawah, atau tanda hubung.');
    }
    if (!preg_match('/\A[^\p{C}]{1,160}\z/u', $row['name']) || !preg_match('/\A[^\p{C}]{1,32}\z/u', $row['unit'])) {
        throw new InvalidArgumentException('Nama dan satuan barang wajib diisi. Nama maksimal 160 karakter dan satuan maksimal 32 karakter.');
    }
    if (!in_array($row['active'], array('0', '1'), true)) {
        throw new InvalidArgumentException('Status barang tidak valid.');
    }
    foreach (array('sale_price' => 'Harga jual', 'unit_cost' => 'HPP') as $field => $label) {
        if (!array_key_exists($field, $input)) continue;
        $value = $input[$field];
        if (!is_string($value) || ($value !== '' && (!preg_match('/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/', $value)
            || ($field === 'sale_price' && (float) $value <= 0)))) {
            throw new InvalidArgumentException($label . ' tidak valid. Gunakan maksimal sembilan digit dan dua desimal. Harga jual harus lebih dari nol.');
        }
        $row[$field] = $value === '' ? null : $value;
    }
    $row['active'] = (int) $row['active'];
    return $row;
}

function item_save($row, $revision, $userId)
{
    db_transaction(function () use ($row, $revision, $userId) {
        $unit = query('SELECT code FROM item_units WHERE code = ?', array($row['unit']))->fields;
        if (!$unit) {
            throw new InvalidArgumentException('Pilih kode satuan yang terdaftar di Master Satuan.');
        }
        $existing = query('SELECT revision, sale_price, unit_cost FROM items WHERE sku = ? FOR UPDATE', array($row['sku']))->fields;
        if ($revision === '' && $existing) {
            throw new DomainException('SKU sudah digunakan.');
        }
        if ($revision !== '' && (!$existing || (string) $existing['revision'] !== $revision)) {
            throw new DomainException('Data barang telah berubah. Muat ulang sebelum menyimpan.');
        }
        $prices = $row + ($existing ?: array()) + array('sale_price' => null, 'unit_cost' => null);
        $values = array($row['name'], $unit['code'], $row['active'], $prices['sale_price'], $prices['unit_cost'], $row['sku']);
        if ($existing) {
            query('UPDATE items SET name = ?, unit = ?, active = ?, sale_price = ?, unit_cost = ?, revision = revision + 1 WHERE sku = ?', $values);
        } else {
            query('INSERT INTO items (name, unit, active, sale_price, unit_cost, sku) VALUES (?, ?, ?, ?, ?, ?)', $values);
        }
        audit($userId, $existing ? 'ITEM_UPDATE' : 'ITEM_CREATE', $row['sku']);
    });
}

function item_unit_save($input, $revision, $userId)
{
    $code = isset($input['code']) && is_string($input['code']) ? trim($input['code']) : '';
    $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
    if ($revision === '') {
        $code = strtoupper($code);
        if (!preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,31}\z/', $code)) {
            throw new InvalidArgumentException('Kode satuan maksimal 32 karakter. Gunakan huruf, angka, titik, garis bawah, atau tanda hubung.');
        }
    } elseif (!preg_match('/\A[^\p{C}]{1,32}\z/u', $code)) {
        throw new InvalidArgumentException('Kode satuan tidak valid.');
    }
    if (!preg_match('/\A[^\p{C}]{1,80}\z/u', $name)) {
        throw new InvalidArgumentException('Nama satuan wajib diisi dan maksimal 80 karakter.');
    }

    db_transaction(function () use ($code, $name, $revision, $userId) {
        $unit = query('SELECT code, revision FROM item_units WHERE code = ? FOR UPDATE', array($code))->fields;
        if ($revision === '' && $unit) {
            throw new DomainException('Kode satuan sudah digunakan.');
        }
        if ($revision !== '' && (!$unit || (string) $unit['revision'] !== $revision)) {
            throw new DomainException('Data satuan telah berubah. Muat ulang sebelum menyimpan.');
        }
        if ($unit) {
            query('UPDATE item_units SET name = ?, revision = revision + 1 WHERE code = ?', array($name, $unit['code']));
        } else {
            query('INSERT INTO item_units (name, code) VALUES (?, ?)', array($name, $code));
        }
        audit($userId, $unit ? 'ITEM_UNIT_UPDATE' : 'ITEM_UNIT_CREATE', $code);
    });
}
