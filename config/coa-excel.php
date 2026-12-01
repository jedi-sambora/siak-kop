<?php

function xlsx_xml($zip, $entry)
{
    $file = $zip->statName($entry);
    if (!$file || $file['size'] > 8 * 1024 * 1024) {
        throw new RuntimeException('Bagian workbook hilang atau terlalu besar: ' . $entry);
    }
    $contents = $zip->getFromName($entry);
    if ($contents === false || stripos($contents, '<!DOCTYPE') !== false) {
        throw new RuntimeException('Struktur XML workbook tidak didukung.');
    }
    $doc = new DOMDocument();
    if (!$doc->loadXML($contents, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $doc->doctype) {
        throw new RuntimeException('XML workbook tidak valid.');
    }
    return new DOMXPath($doc);
}

function xlsx_mapped_rows($path, $sheetName, $fields, $first, $last = null)
{
    if (!is_readable($path) || !class_exists('ZipArchive') || !class_exists('DOMDocument')) {
        throw new RuntimeException('Periksa file Excel, serta ekstensi PHP zip dan dom.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CHECKCONS) !== true) {
        throw new RuntimeException('File XLSX tidak valid.');
    }
    try {
        $book = xlsx_xml($zip, 'xl/workbook.xml');
        $sheet = null;
        foreach ($book->query('//*[local-name()="sheet"]') as $candidate) {
            if ($candidate->getAttribute('name') === $sheetName) {
                $sheet = $candidate;
                break;
            }
        }
        if (!$sheet) {
            throw new RuntimeException('Sheet ' . $sheetName . ' tidak ditemukan.');
        }
        $id = $sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
        $rels = xlsx_xml($zip, 'xl/_rels/workbook.xml.rels');
        $target = '';
        foreach ($rels->query('//*[local-name()="Relationship"]') as $relation) {
            if ($relation->getAttribute('Id') === $id) {
                $target = $relation->getAttribute('Target');
                break;
            }
        }
        $target = strpos($target, '/') === 0 ? substr($target, 1) : 'xl/' . $target;
        if (!preg_match('~\Axl/worksheets/sheet[0-9]+\.xml\z~', $target)) {
            throw new RuntimeException('Lokasi sheet tidak didukung.');
        }
        $strings = array();
        if ($zip->locateName('xl/sharedStrings.xml') !== false) {
            $shared = xlsx_xml($zip, 'xl/sharedStrings.xml');
            foreach ($shared->query('//*[local-name()="si"]') as $text) {
                $strings[] = $text->textContent;
            }
        }
        $sheet = xlsx_xml($zip, $target);
        $rows = array();
        foreach ($sheet->query('//*[local-name()="sheetData"]/*[local-name()="row"]') as $line) {
            $number = (int) $line->getAttribute('r');
            if ($number < $first || ($last !== null && $number > $last)) {
                continue;
            }
            $values = array();
            $formula = false;
            foreach ($sheet->query('./*[local-name()="c"]', $line) as $cell) {
                if (!preg_match('/\A([A-Z]+)[0-9]+\z/', $cell->getAttribute('r'), $column) || !isset($fields[$column[1]])) {
                    continue;
                }
                $value = $sheet->evaluate('string(./*[local-name()="v"])', $cell);
                $type = $cell->getAttribute('t');
                if ($type === 's') {
                    if (!ctype_digit($value) || !isset($strings[(int) $value])) {
                        throw new RuntimeException('Referensi teks Excel tidak valid pada baris ' . $number . '.');
                    }
                    $value = $strings[(int) $value];
                } elseif ($type === 'inlineStr') {
                    $value = $sheet->evaluate('string(./*[local-name()="is"])', $cell);
                }
                $formula = $formula || $sheet->query('./*[local-name()="f"]', $cell)->length > 0;
                $values[$fields[$column[1]]] = trim($value);
            }
            if ((isset($values['code']) && $values['code'] === 'TOTAL') || (!$formula && !array_filter($values, 'strlen'))) {
                continue;
            }
            if ($formula) {
                throw new RuntimeException('Kolom data sumber berisi rumus pada baris ' . $number . '.');
            }
            $rows[$number] = $values;
        }
        if (!$rows) {
            throw new RuntimeException('Sheet ' . $sheetName . ' tidak berisi data.');
        }
        return $rows;
    } finally {
        $zip->close();
    }
}

function coa_xlsx_rows($path)
{
    $fields = array_combine(str_split('ABCDEFGH'),
        array('code', 'name', 'category', 'subcategory', 'default_unit', 'normal_side', 'debit', 'credit'));
    $rows = array();
    foreach (xlsx_mapped_rows($path, '2_Master_COA', $fields, 5) as $number => $values) {
        foreach (array('debit', 'credit') as $amount) {
            if (empty($values[$amount])) {
                $values[$amount] = '0';
            }
        }
        try {
            $row = coa_validate($values);
        } catch (InvalidArgumentException $error) {
            throw new RuntimeException('Baris ' . $number . ': ' . $error->getMessage());
        }
        if (isset($rows[$row['code']])) {
            throw new RuntimeException('Kode COA duplikat pada baris ' . $number . '.');
        }
        $rows[$row['code']] = $row;
    }
    return $rows;
}
