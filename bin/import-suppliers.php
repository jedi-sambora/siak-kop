<?php

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/supplier.php';
require dirname(__DIR__) . '/config/coa-excel.php';

if ($argc !== 2) {
    fwrite(STDERR, "Penggunaan: php bin/import-suppliers.php file.xlsx\n");
    exit(1);
}
try {
    $fields = array('A' => 'code', 'B' => 'name', 'C' => 'npwp', 'D' => 'pkp_status',
        'F' => 'payment_days', 'G' => 'address', 'H' => 'contact');
    $rows = array();
    foreach (xlsx_mapped_rows($argv[1], '3_Master_Entitas', $fields, 6, 12) as $number => $values) {
        try {
            $row = supplier_validate($values);
        } catch (InvalidArgumentException $error) {
            throw new RuntimeException('Baris ' . $number . ': ' . $error->getMessage());
        }
        if (isset($rows[$row['code']])) {
            throw new RuntimeException('Kode supplier duplikat pada baris ' . $number . '.');
        }
        $rows[$row['code']] = $row;
    }
    $inserted = 0;
    db_transaction(function () use ($rows, &$inserted) {
        foreach ($rows as $row) {
            $existing = query('SELECT code, name, npwp, pkp_status, payment_days, address, contact FROM suppliers WHERE code = ? FOR UPDATE',
                array($row['code']))->fields;
            if ($existing) {
                $existing['payment_days'] = (int) $existing['payment_days'];
                if ($existing !== $row) {
                    throw new RuntimeException('Data supplier ' . $row['code'] . ' berbeda dari database. Impor dibatalkan.');
                }
            } else {
                supplier_save($row, false);
                $inserted++;
            }
        }
    });
    printf("%d supplier dibaca, %d supplier baru.\n", count($rows), $inserted);
} catch (Exception $error) {
    $message = $error instanceof mysqli_sql_exception ? 'Operasi database gagal.' : $error->getMessage();
    fwrite(STDERR, "Impor gagal. " . $message . "\n");
    exit(1);
}
