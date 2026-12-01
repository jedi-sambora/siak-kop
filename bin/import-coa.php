<?php

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/coa-excel.php';

if ($argc !== 3 || !preg_match('/\A[1-9][0-9]{3}\z/', $argv[2])) {
    fwrite(STDERR, "Penggunaan: php bin/import-coa.php file.xlsx TAHUN_BUKU\n");
    exit(1);
}

try {
    $rows = coa_xlsx_rows($argv[1]);
    $year = (int) $argv[2];
    if ($year !== coa_book_year()) {
        throw new RuntimeException('Tahun impor berbeda dari tahun buku aktif.');
    }
    $inserted = 0;
    db_transaction(function () use ($rows, $year, &$inserted) {
        foreach ($rows as $row) {
            $existing = coa_row($row['code'], $year, true);
            if ($existing) {
                if ($existing !== $row) {
                    throw new RuntimeException('Akun ' . $row['code'] . ' berbeda dari isi database. Impor dibatalkan.');
                }
                continue;
            }
            coa_write($row, $year, false);
            $inserted++;
        }
    });
    $totals = coa_totals($year);
    printf("%d akun dibaca, %d akun baru. Saldo draf %d. Debit %s, kredit %s, selisih (D-K) %s.\n",
        count($rows), $inserted, $year, $totals['debit'], $totals['credit'], $totals['difference']);
} catch (Exception $error) {
    fwrite(STDERR, "Impor gagal. " . ($error instanceof mysqli_sql_exception ? 'Operasi database gagal.' : $error->getMessage()) . "\n");
    exit(1);
}
