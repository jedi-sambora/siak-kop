<?php
require_once __DIR__ . '/xlsx-export.php';

function trial_balance_export_sheet($report)
{
    $filters = $report['filters'];
    $status = $report['rows'] ? ($report['balanced'] ? 'BALANCED' : 'Tidak seimbang') : 'Belum ada akun COA';
    yield '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="6" topLeftCell="A7" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols><col min="1" max="1" width="17" customWidth="1"/><col min="2" max="2" width="48" customWidth="1"/>'
        . '<col min="3" max="9" width="21" customWidth="1"/></cols><sheetData>'
        . xlsx_export_row(1, array('Neraca Saldo (TB)'))
        . xlsx_export_row(2, array('Periode', $filters['date_from'] . ' s.d. ' . $filters['date_to']))
        . xlsx_export_row(3, array('Unit usaha', $filters['unit'] === '' ? 'Semua unit' : $filters['unit']))
        . xlsx_export_row(4, array('Keseimbangan', $status))
        . xlsx_export_row(6, array('Kode COA', 'Nama Akun', 'Unit Default', 'Saldo Awal (D)', 'Saldo Awal (K)',
            'Mutasi (D)', 'Mutasi (K)', 'Saldo Akhir (D)', 'Saldo Akhir (K)'));
    $number = 7;
    $amountColumns = array(3, 4, 5, 6, 7, 8);
    foreach ($report['rows'] as $row) {
        if ($number > 1048574) throw new InvalidArgumentException('Data melebihi kapasitas Excel.');
        yield xlsx_export_row($number++, array_merge(array($row['code'], $row['name'], $row['default_unit']),
            array_values(array_intersect_key($row, $report['totals']))), $amountColumns);
    }
    $lastDataRow = $number - 1;
    yield xlsx_export_row($number++, array_merge(array('Total', '', ''), array_values($report['totals'])), $amountColumns);
    $differences = $report['differences'];
    yield xlsx_export_row($number, array('Selisih (D − K)', '', '',
        $differences['opening'], '', $differences['movement'], '', $differences['closing'], ''), array(3, 5, 7));
    yield '</sheetData><autoFilter ref="A6:I' . $lastDataRow . '"/><mergeCells count="7">'
        . '<mergeCell ref="A1:I1"/><mergeCell ref="B2:I2"/><mergeCell ref="B3:I3"/><mergeCell ref="B4:I4"/>'
        . '<mergeCell ref="D' . $number . ':E' . $number . '"/><mergeCell ref="F' . $number . ':G' . $number . '"/>'
        . '<mergeCell ref="H' . $number . ':I' . $number . '"/></mergeCells></worksheet>';
}
