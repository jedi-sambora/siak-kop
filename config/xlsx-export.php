<?php

function xlsx_export_workbook($sheetName, $sheetChunks)
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('Ekstensi ZIP belum aktif.');
    $sheetPath = tempnam(sys_get_temp_dir(), 'siak-sheet-');
    if ($sheetPath === false) throw new RuntimeException('File lembar Excel tidak dapat dibuat.');
    $path = false;
    $ready = false;
    try {
        $sheet = fopen($sheetPath, 'wb');
        if ($sheet === false) throw new RuntimeException('File lembar Excel tidak dapat dibuka.');
        try {
            foreach ($sheetChunks as $chunk) {
                if (fwrite($sheet, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Lembar Excel tidak dapat ditulis.');
                }
            }
        } finally {
            fclose($sheet);
        }

        $path = tempnam(sys_get_temp_dir(), 'siak-xlsx-');
        if ($path === false) throw new RuntimeException('File ekspor tidak dapat dibuat.');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Arsip Excel tidak dapat dibuat.');
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>';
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
                . '<bookViews><workbookView/></bookViews><sheets><sheet name="' . xlsx_export_text($sheetName)
                . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>'
        );
        foreach ($entries as $entry => $contents) {
            if (!$zip->addFromString($entry, $contents)) {
                throw new RuntimeException('Bagian file Excel tidak dapat ditulis.');
            }
        }
        if (!$zip->addFile($sheetPath, 'xl/worksheets/sheet1.xml') || !$zip->close()) {
            throw new RuntimeException('File Excel tidak dapat disimpan.');
        }
        $ready = true;
        return $path;
    } finally {
        unset($zip);
        unlink($sheetPath);
        if (!$ready && $path !== false) unlink($path);
    }
}

function xlsx_export_text($value)
{
    return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
}

function xlsx_export_row($number, $values, $decimalColumns = array())
{
    $xml = '<row r="' . $number . '">';
    foreach ($values as $index => $value) {
        $ref = chr(ord('A') + $index) . $number;
        if (in_array($index, $decimalColumns, true)) {
            if (!preg_match('/\A-?[0-9]+(?:\.[0-9]+)?\z/', $value)) {
                throw new RuntimeException('Nilai angka ekspor Excel tidak valid.');
            }
            // Excel rounds numbers to 15 significant digits. Keep larger values exact as text.
            if (strlen(trim(str_replace(array('.', '-'), '', $value), '0')) <= 15) {
                $xml .= '<c r="' . $ref . '"><v>' . $value . '</v></c>';
                continue;
            }
        }
        $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . xlsx_export_text($value) . '</t></is></c>';
    }
    return $xml . '</row>';
}
