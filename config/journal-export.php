<?php
require_once __DIR__ . '/xlsx-export.php';

function journal_export_sheet($filters)
{
    $ledger = $filters['view'] === 'ledger';
    $summary = $ledger ? ledger_summary($filters) : null;
    $headers = array('Tanggal', 'No. Bukti', 'Unit Usaha', 'Tipe Jurnal', 'Kode COA', 'Nama Akun', 'Debit (Rp)', 'Kredit (Rp)', 'Uraian');
    if ($ledger) $headers[] = 'Saldo (Rp)';
    $labels = journal_source_options($filters['allowed_sources'] ?? array());
    $lastColumn = $ledger ? 'J' : 'I';
    $account = $filters['account'];
    if ($account !== '') {
        $row = query('SELECT name FROM coa_accounts WHERE code = ?', array($account))->fields;
        if ($row) $account .= ' · ' . $row['name'];
    }
    $criteria = array(
        array('Periode', $filters['date_from'] . ' s.d. ' . $filters['date_to']),
        array('Unit usaha', $filters['unit'] !== '' ? $filters['unit'] : 'Semua unit')
    );
    if (!$ledger) {
        $source = $filters['source'];
        $criteria[] = array('Tipe jurnal', $source === '' ? 'Semua tipe' : ($labels[$source] ?? $source));
        if (!empty($filters['document'])) $criteria[] = array('No. Bukti', $filters['document']);
    }
    $criteria[] = array('Akun COA', $account !== '' ? $account : 'Semua akun');
    $headerRow = count($criteria) + 3;
    $number = $headerRow + 1;
    yield '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headerRow . '" topLeftCell="A' . $number
        . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols><col min="1" max="5" width="22" customWidth="1"/><col min="6" max="6" width="34" customWidth="1"/>'
        . '<col min="7" max="8" width="22" customWidth="1"/><col min="9" max="9" width="44" customWidth="1"/>'
        . ($ledger ? '<col min="10" max="10" width="22" customWidth="1"/>' : '') . '</cols><sheetData>'
        . xlsx_export_row(1, array($ledger ? 'Buku Besar' : 'jurnal Umum'));

    $merged = array('A1:' . $lastColumn . '1');
    foreach ($criteria as $index => $values) {
        $rowNumber = $index + 2;
        yield xlsx_export_row($rowNumber, $values);
        $merged[] = 'B' . $rowNumber . ':' . $lastColumn . $rowNumber;
    }
    yield xlsx_export_row($headerRow, $headers);

    if ($ledger) {
        yield xlsx_export_row($number++, array($filters['date_from'], '', $filters['unit'], '', $filters['account'], '',
            '', '', 'Saldo sebelum periode', $summary['opening']), array(9));
    }
    foreach (journal_rows($filters, null, $summary === null ? null : $summary['opening']) as $row) {
        if ($number >= 1048576) throw new InvalidArgumentException('Data melebihi kapasitas Excel. Persempit rentang tanggal.');
        $values = array($row['journal_date'], $row['source_number'], $row['unit_code'] ?? 'Belum ditentukan',
            $labels[$row['source_type']] ?? $row['source_type'], $row['account_code'], $row['account_name'],
            $row['debit'], $row['credit'], $row['description']);
        if ($ledger) $values[] = $row['balance'];
        yield xlsx_export_row($number++, $values, $ledger ? array(6, 7, 9) : array(6, 7));
    }
    $lastDataRow = $number - 1;
    if ($ledger) {
        yield xlsx_export_row($number, array($filters['date_to'], '', $filters['unit'], '', $filters['account'], '',
            $summary['debit'], $summary['credit'], 'Total mutasi dan saldo akhir', $summary['closing']), array(6, 7, 9));
    }
    yield '</sheetData><autoFilter ref="A' . $headerRow . ':' . $lastColumn . $lastDataRow . '"/>'
        . '<mergeCells count="' . count($merged) . '">';
    foreach ($merged as $range) yield '<mergeCell ref="' . $range . '"/>';
    yield '</mergeCells></worksheet>';
}
