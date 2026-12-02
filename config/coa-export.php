<?php

require_once __DIR__ . '/xlsx-export.php';

function coa_export_workbook($rows, $year)
{
    return xlsx_export_workbook('2_Master_COA', coa_export_sheet($rows, $year));
}

function coa_export_sheet($rows, $year)
{
    yield '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<cols><col min="1" max="1" width="14" customWidth="1"/><col min="2" max="2" width="46" customWidth="1"/>'
        . '<col min="3" max="8" width="22" customWidth="1"/></cols><sheetData>'
        . xlsx_export_row(1, array('COA dan Saldo Awal Draf ' . $year))
        . xlsx_export_row(4, array('Kode COA', 'Nama Akun', 'Kategori', 'Sub-Kategori', 'Unit Default', 'Saldo Normal', 'Saldo Awal (D)', 'Saldo Awal (K)'));
    $number = 5;
    foreach ($rows as $row) {
        yield xlsx_export_row($number++, array(
            $row['code'], $row['name'], $row['category'], $row['subcategory'],
            $row['default_unit'], $row['normal_side'], coa_amount($row['debit']), coa_amount($row['credit'])
        ), array(6, 7));
    }
    if ($number > 5) {
        $last = $number - 1;
        yield '<row r="' . $number . '"><c r="A' . $number . '" t="inlineStr"><is><t>TOTAL</t></is></c>'
            . '<c r="G' . $number . '"><f>SUM(G5:G' . $last . ')</f></c>'
            . '<c r="H' . $number . '"><f>SUM(H5:H' . $last . ')</f></c></row>';
    }
    yield '</sheetData></worksheet>';
}
