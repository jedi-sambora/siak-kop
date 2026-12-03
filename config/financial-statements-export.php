<?php
require_once __DIR__ . '/xlsx-export.php';

function financial_statement_export_sheet($report, $type, $title)
{
    $dates = $report['filters'];
    $period = $type === 'shu' ? $dates['date_from'] . ' s.d. ' . $dates['date_to'] : $dates['date_to'];
    yield '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="5" topLeftCell="A6" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols><col min="1" max="1" width="16" customWidth="1"/><col min="2" max="2" width="57" customWidth="1"/>'
        . '<col min="3" max="3" width="24" customWidth="1"/></cols><sheetData>'
        . xlsx_export_row(1, array($title))
        . xlsx_export_row(2, array($type === 'shu' ? 'Periode' : 'Per tanggal', $period));
    if ($type === 'neraca') {
        $status = !$report['has_accounts'] ? 'Belum ada akun COA' : ($report['balanced'] ? 'Seimbang' : 'Tidak seimbang');
        yield xlsx_export_row(3, array('Keseimbangan', $status));
    }
    yield xlsx_export_row(5, array('Kode COA', 'Pos Laporan', 'Jumlah (Rp)'));
    $number = 6;
    foreach ($report[$type] as $line) {
        if (isset($line['accounts'])) {
            yield xlsx_export_row($number++, array('', $line['label']));
            foreach ($line['accounts'] as $account) {
                yield xlsx_export_row($number++, array($account['code'], $account['label'], $account['amount']), array(2));
            }
            yield xlsx_export_row($number++, array('', 'Total ' . $line['label'], $line['total']), array(2));
        } else {
            yield xlsx_export_row($number++, array('', $line['label'], $line['amount']), array(2));
        }
    }
    yield '</sheetData></worksheet>';
}
