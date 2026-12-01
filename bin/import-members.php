<?php

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/members.php';
require dirname(__DIR__) . '/config/coa-excel.php';

if ($argc !== 2) {
    fwrite(STDERR, "Penggunaan: php bin/import-members.php file.xlsx\n");
    exit(1);
}
try {
    $fields = array('A' => 'code', 'B' => 'name', 'C' => 'department', 'D' => 'status_label', 'E' => 'loan_limit');
    $statuses = array('Anggota Tetap' => 'TETAP', 'Anggota Non-Tetap' => 'NON-TETAP');
    $rows = array();
    foreach (xlsx_mapped_rows($argv[1], '3_Master_Entitas', $fields, 15, 21) as $number => $values) {
        if (!isset($values['status_label'], $statuses[$values['status_label']])) {
            throw new RuntimeException('Status keanggotaan tidak dikenal pada baris ' . $number . '.');
        }
        $values['kd_sts'] = $statuses[$values['status_label']];
        try {
            $row = member_validate($values, 'member');
        } catch (InvalidArgumentException $error) {
            throw new RuntimeException('Baris ' . $number . ': ' . $error->getMessage());
        }
        if (isset($rows[$row['code']])) {
            throw new RuntimeException('Kode anggota duplikat pada baris ' . $number . '.');
        }
        $rows[$row['code']] = $row;
    }
    $inserted = 0;
    db_transaction(function () use ($rows, &$inserted) {
        foreach ($rows as $row) {
            $existing = query('SELECT code, name, department, kd_sts, loan_limit FROM members WHERE code = ? FOR UPDATE', array($row['code']))->fields;
            if ($existing) {
                if ($existing !== $row) {
                    throw new RuntimeException('Data anggota ' . $row['code'] . ' berbeda dari database. Impor dibatalkan.');
                }
            } else {
                member_save($row, 'member', false);
                $inserted++;
            }
        }
    });
    printf("%d anggota dibaca, %d anggota baru.\n", count($rows), $inserted);
} catch (Exception $error) {
    $message = $error instanceof mysqli_sql_exception ? 'Operasi database gagal.' : $error->getMessage();
    fwrite(STDERR, "Impor gagal. " . $message . "\n");
    exit(1);
}
