<?php
require_once __DIR__ . '/xlsx-export.php';

function aging_export_sheet($report)
{
    $columns = $report['columns'] + array('book_amount' => 'Buku Besar', 'difference' => 'Selisih');
    yield '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols><col min="1" max="1" width="24" customWidth="1"/><col min="2" max="3" width="22" customWidth="1"/>'
        . '<col min="4" max="4" width="36" customWidth="1"/><col min="5" max="10" width="21" customWidth="1"/></cols><sheetData>'
        . xlsx_export_row(1, array('Aging AR & AP'))
        . xlsx_export_row(2, array('Tanggal Cut-off', $report['cutoff']))
        . xlsx_export_row(4, array_merge(array('Jenis (Rp)'), array_values($columns)));
    $row = 5;
    foreach ($report['summary'] as $summary) {
        $amounts = array();
        foreach ($columns as $key => $label) $amounts[] = $summary[$key];
        yield xlsx_export_row($row++, array_merge(array($summary['label']), $amounts), range(1, count($columns)));
    }
    yield xlsx_export_row(++$row, array('Selisih = Buku Besar dikurangi total rincian terbuka.'));
    yield xlsx_export_row(++$row, array('Piutang USP ditampilkan per anggota di kelompok Tanpa Jatuh Tempo.'));
    $row += 2;
    yield xlsx_export_row($row++, array('Jenis', 'Dokumen / Ref.', 'Kode', 'Debitur / Kreditur',
        'Tanggal Dokumen', 'Jatuh Tempo', 'Selisih Hari', 'Kelompok Umur', 'Saldo Terbuka (Rp)'));
    foreach ($report['items'] as $item) {
        if ($row > 1048576) throw new InvalidArgumentException('Data melebihi kapasitas Excel.');
        $numeric = $item['overdue_days'] === null ? array(8) : array(6, 8);
        yield xlsx_export_row($row++, array($item['label'], $item['reference'], $item['entity_code'], $item['entity_name'],
            $item['document_date'] ?? '', $item['due_date'] ?? '', $item['overdue_days'] ?? '',
            $columns[$item['bucket']], $item['item_amount']), $numeric);
    }
    yield '</sheetData></worksheet>';
}
