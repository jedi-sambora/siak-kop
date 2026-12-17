<?php

require_once __DIR__ . '/xlsx-export.php';

function settlement_export_sheet($view)
{
    $rak = $view === 'RAK';
    $settled = $view === 'SETTLED';
    $headers = $rak
        ? array('Bukti RAK', 'Tanggal', 'Unit Pengirim', 'Akun Keluar', 'Unit Penerima', 'Akun Masuk', 'Nominal (Rp)', 'Keterangan', 'Akun Perantara')
        : array('Bukti Sumber', 'Tanggal Transaksi', 'Unit', 'Customer / Anggota', 'Bruto (Rp)');
    $banks = array();
    if ($settled) {
        $headers = array_merge($headers, array('Bukti Pencairan', 'Tanggal Cair', 'Bank Tujuan', 'MDR (Rp)', 'Netto (Rp)', 'Referensi'));
        $banks = array_column(po_payment_accounts(), 'name', 'code');
    }
    $lastColumn = chr(ord('A') + count($headers) - 1);
    yield '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols><col min="1" max="' . count($headers) . '" width="24" customWidth="1"/></cols><sheetData>'
        . xlsx_export_row(1, $headers);

    $number = 2;
    foreach (settlement_history_rows($view) as $row) {
        if ($number > 1048576) throw new InvalidArgumentException('Daftar melebihi kapasitas lembar Excel.');
        if ($rak) {
            $values = array($row['document_number'], $row['transfer_date'],
                $row['from_unit'], $row['from_account'] . ' · ' . $row['from_name'],
                $row['to_unit'], $row['to_account'] . ' · ' . $row['to_name'], $row['amount'], $row['description'],
                $row['intermediary_code'] ? $row['intermediary_code'] . ' · ' . $row['intermediary_name'] : '');
            $amounts = array(6);
        } else {
            $unit = $row['unit_name'] ?? $row['unit_code'];
            $values = array($row['document_number'], $row['source_date'], $unit, $row['party'], $row['gross']);
            $amounts = array(4);
            if ($settled) {
                $account = $row['account_code'];
                $bank = isset($banks[$account]) ? $account . ' · ' . $banks[$account] : $account;
                array_push($values, $row['settlement_number'], $row['payment_date'], $bank, $row['fee'], $row['net'], $row['payment_reference']);
                if ($row['fee'] !== null) $amounts[] = 8;
                if ($row['net'] !== null) $amounts[] = 9;
            }
        }
        yield xlsx_export_row($number++, $values, $amounts);
    }
    yield '</sheetData><autoFilter ref="A1:' . $lastColumn . ($number - 1) . '"/></worksheet>';
}
