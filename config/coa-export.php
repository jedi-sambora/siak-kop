<?php

function coa_export_workbook($rows, $year)
{
    $path = tempnam(sys_get_temp_dir(), 'siak-coa-');
    if ($path === false) {
        throw new RuntimeException('File ekspor tidak dapat dibuat.');
    }
    try {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Arsip Excel tidak dapat dibuat.');
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>';
        $sheet = $xml . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<cols><col min="1" max="1" width="14" customWidth="1"/><col min="2" max="2" width="46" customWidth="1"/>'
            . '<col min="3" max="8" width="22" customWidth="1"/></cols><sheetData>'
            . coa_export_row(1, array('COA dan Saldo Awal Draf ' . $year))
            . coa_export_row(4, array('Kode COA', 'Nama Akun', 'Kategori', 'Sub-Kategori', 'Unit Default', 'Saldo Normal', 'Saldo Awal (D)', 'Saldo Awal (K)'));
        $number = 5;
        foreach ($rows as $row) {
            $sheet .= coa_export_row($number++, array(
                $row['code'], $row['name'], $row['category'], $row['subcategory'],
                $row['default_unit'], $row['normal_side'], $row['debit'], $row['credit']
            ), true);
        }
        if ($number > 5) {
            $last = $number - 1;
            $sheet .= '<row r="' . $number . '"><c r="A' . $number . '" t="inlineStr"><is><t>TOTAL</t></is></c>'
                . '<c r="G' . $number . '"><f>SUM(G5:G' . $last . ')</f></c>'
                . '<c r="H' . $number . '"><f>SUM(H5:H' . $last . ')</f></c></row>';
        }
        $sheet .= '</sheetData></worksheet>';
        $entries = array(
            '[Content_Types].xml' => $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
            '_rels/.rels' => $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $xml . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
                . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="2_Master_COA" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => $sheet
        );
        foreach ($entries as $entry => $contents) {
            if (!$zip->addFromString($entry, $contents)) {
                throw new RuntimeException('Bagian file Excel tidak dapat ditulis.');
            }
        }
        if (!$zip->close()) {
            throw new RuntimeException('File Excel tidak dapat disimpan.');
        }
        return $path;
    } catch (Exception $error) {
        unset($zip);
        unlink($path);
        throw $error;
    }
}

function coa_export_row($number, $values, $monetary = false)
{
    $xml = '<row r="' . $number . '">';
    foreach ($values as $index => $value) {
        $ref = chr(ord('A') + $index) . $number;
        if ($monetary && $index >= 6) {
            $xml .= '<c r="' . $ref . '"><v>' . coa_amount($value) . '</v></c>';
        } else {
            $text = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $text . '</t></is></c>';
        }
    }
    return $xml . '</row>';
}
