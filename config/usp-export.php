<?php

require_once __DIR__ . '/xlsx-export.php';

function usp_export_sheet($start, $end)
{
    yield '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols><col min="1" max="3" width="19" customWidth="1"/><col min="4" max="6" width="27" customWidth="1"/>'
        . '<col min="7" max="12" width="19" customWidth="1"/><col min="13" max="15" width="38" customWidth="1"/></cols><sheetData>'
        . xlsx_export_row(1, array('No. Bukti USP', 'Tanggal', 'Kode Anggota', 'Nama Anggota', 'Status Anggota', 'Jenis Transaksi',
            'Metode Bayar', 'Nominal Pokok', 'Jasa/Bunga/Provisi', 'PPh 4(2)', 'Netto Kas/Bank', 'Kd COA Lawan', 'Nama COA Lawan', 'Keterangan', 'Unit Usaha'));
    $number = 2;
    foreach (usp_history_rows($start, $end) as $row) {
        if ($number > 1048576) throw new InvalidArgumentException('Data melebihi kapasitas Excel. Persempit rentang tanggal.');
        yield xlsx_export_row($number++, array_values($row), array(7, 8, 9, 10));
    }
    yield '</sheetData><autoFilter ref="A1:O' . ($number - 1) . '"/></worksheet>';
}
