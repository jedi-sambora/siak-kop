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

function pos_export_workbook($start, $end)
{
    $path = null;
    try {
        db_transaction(function () use ($start, $end, &$path) {
            $path = xlsx_export_sheets(array(
                'Riwayat Penjualan POS' => pos_export_sheet($start, $end),
                'Rincian Barang' => pos_export_items_sheet($start, $end),
                'Jurnal Akuntansi' => pos_export_journal_sheet($start, $end)
            ));
        });
    } catch (Exception $error) {
        if ($path !== null) unlink($path);
        throw $error;
    }
    return $path;
}

function pos_export_items_sheet($start, $end)
{
    $rows = query('SELECT s.document_number, s.sale_date, l.line_number, l.sku, l.item_name, l.unit_code,
        l.quantity, l.unit_price, l.line_total, ROUND(l.unit_cost, 0) AS unit_cost,
        ROUND(l.quantity * l.unit_cost, 0) AS hpp
        FROM pos_sales s JOIN pos_sale_lines l ON l.sale_id = s.id
        WHERE s.sale_date BETWEEN ? AND ?
        ORDER BY s.sale_date DESC, s.id DESC, l.line_number', array($start, $end));

    $headers = array('No. POS', 'Tanggal Penjualan', 'Baris', 'SKU', 'Nama Barang', 'Satuan',
        'Jumlah', 'Harga Jual (Rp)', 'Subtotal DPP (Rp)', 'HPP Satuan (Rp)', 'Total HPP (Rp)');
    yield from pos_export_detail_table($rows, $headers, array(20, 20, 9, 18, 36, 15, 14, 20, 20, 20, 20),
        function ($row) {
            $numeric = array(2, 6, 7, 8);
            if ($row['unit_cost'] !== null) array_push($numeric, 9, 10);
            return array(array_values($row), $numeric);
        });
}

function pos_export_journal_sheet($start, $end)
{
    $rows = query("SELECT s.document_number, s.sale_date, j.source_number, j.journal_date, j.source_type,
        u.name AS unit_name, l.line_number, l.account_code, a.name AS account_name, l.debit, l.credit, j.description
        FROM pos_sales s LEFT JOIN pos_bill_payments p ON p.sale_id = s.id
        JOIN journal_entries j ON j.id IN (s.journal_id, p.journal_id)
        JOIN journal_lines l ON l.journal_id = j.id JOIN coa_accounts a ON a.code = l.account_code
        LEFT JOIN business_units u ON u.code = j.business_unit_code
        WHERE s.sale_date BETWEEN ? AND ?
        ORDER BY s.sale_date DESC, s.id DESC, (j.id <> s.journal_id), j.id, l.line_number", array($start, $end));

    $headers = array('No. POS', 'Tanggal Penjualan', 'No. Bukti Jurnal', 'Tanggal Jurnal', 'Jenis Jurnal', 'Unit Usaha',
        'Baris', 'Kode COA', 'Nama Akun', 'Debit (Rp)', 'Kredit (Rp)', 'Uraian');
    $labels = journal_source_options(array('POS', 'POS_AR', 'POS_QRIS'));
    yield from pos_export_detail_table($rows, $headers, array(20, 20, 21, 18, 26, 22, 9, 14, 36, 22, 22, 43),
        function ($row) use ($labels) {
            $row['source_type'] = $labels[$row['source_type']] ?? $row['source_type'];
            return array(array_values($row), array(6, 9, 10));
        });
}

function pos_export_detail_table($rows, $headers, $widths, $formatRow)
{
    $columns = '';
    foreach ($widths as $index => $width) {
        $column = $index + 1;
        $columns .= '<col min="' . $column . '" max="' . $column . '" width="' . $width . '" customWidth="1"/>';
    }
    yield '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols>' . $columns . '</cols><sheetData>' . xlsx_export_row(1, $headers);
    $number = 2;
    foreach ($rows as $row) {
        if ($number > 1048576) throw new InvalidArgumentException('Data melebihi kapasitas lembar Excel. Persempit rentang tanggal.');
        list($values, $numeric) = $formatRow($row);
        yield xlsx_export_row($number++, $values, $numeric);
    }
    yield '</sheetData><autoFilter ref="A1:' . chr(ord('A') + count($headers) - 1) . ($number - 1) . '"/></worksheet>';
}
