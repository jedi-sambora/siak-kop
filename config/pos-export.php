<?php

require_once __DIR__ . '/xlsx-export.php';

function pos_export_sheet($start, $end)
{
    yield '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols><col min="1" max="3" width="19" customWidth="1"/><col min="4" max="4" width="32" customWidth="1"/>'
        . '<col min="5" max="8" width="19" customWidth="1"/><col min="9" max="9" width="42" customWidth="1"/>'
        . '<col min="10" max="13" width="20" customWidth="1"/><col min="14" max="14" width="36" customWidth="1"/>'
        . '<col min="15" max="18" width="22" customWidth="1"/></cols><sheetData>'
        . xlsx_export_row(1, array('No. POS', 'Tanggal', 'Jenis Penjualan', 'Nama Customer', 'Kategori', 'Status PKP Lawan',
            'Kd COA Penjualan', 'Metode Bayar', 'Ket. Transaksi', 'Nilai DPP Penjualan', 'Unsur PPN', 'Total Bruto', 'HPP',
            'Akun COA Debit', 'Status Tagihan', 'Jatuh Tempo AR', 'No. Dokumen Tagihan', 'Unit Usaha'));
    $number = 2;
    $types = array('UMUM' => 'Penjualan Umum', 'NON_OMI' => 'Penjualan Non OMI', 'OMI' => 'Penjualan OMI');
    $categories = array('UMUM' => 'Umum', 'KARYAWAN' => 'Karyawan', 'KORPORASI' => 'Korporasi');
    foreach (pos_history_rows($start, $end) as $row) {
        if ($number > 1048576) throw new InvalidArgumentException('Data melebihi kapasitas lembar Excel. Persempit rentang tanggal.');
        $debitAccount = implode(' — ', array_filter(array($row['debit_account_code'], $row['debit_account_name'])));
        yield xlsx_export_row($number++, array(
            $row['document_number'], $row['sale_date'], $types[$row['sale_type']] ?? $row['sale_type'], $row['customer_name'],
            $categories[$row['customer_category']] ?? $row['customer_category'], $row['customer_pkp_status'], $row['sales_account_code'],
            $row['payment_method'], $row['transaction_description'], $row['dpp'], $row['ppn'], $row['gross'], $row['hpp'],
            $debitAccount, $row['bill_status'], $row['due_date'], $row['bill_document_number'], $row['unit_name']
        ), array(9, 10, 11, 12));
    }
    yield '</sheetData><autoFilter ref="A1:R' . ($number - 1) . '"/></worksheet>';
}
