<?php

function post_fund_journal($source, $number, $date, $description, $entries)
{
    foreach ($entries as $entry) {
        if (!query('SELECT code FROM coa_accounts WHERE code = ? LOCK IN SHARE MODE', array($entry[0]))->fields) {
            throw new DomainException('Akun jurnal ' . $entry[0] . ' belum tersedia di Master COA.');
        }
    }
    query('INSERT INTO journal_entries (source_type, source_number, journal_date, description) VALUES (?, ?, ?, ?)',
        array($source, $number, $date, $description));
    $journalId = (string) db()->Insert_ID();
    foreach ($entries as $index => $entry) {
        query('INSERT INTO journal_lines (journal_id, line_number, account_code, debit, credit) VALUES (?, ?, ?, ?, ?)',
            array_merge(array($journalId, $index + 1), $entry));
    }
    return $journalId;
}

function fund_qris_totals($gross, $fee)
{
    if (!preg_match('/\A[0-9]{1,18}(?:\.[0-9]{1,2})?\z/', $fee)) {
        throw new InvalidArgumentException('Isi potongan MDR yang valid, gunakan nol jika tanpa potongan.');
    }
    $totals = query('SELECT CAST(? AS DECIMAL(20,2)) AS fee,
        CAST(? AS DECIMAL(20,2)) - CAST(? AS DECIMAL(20,2)) AS net',
        array($fee, $gross, $fee))->fields;
    if ((float) $totals['net'] <= 0) throw new InvalidArgumentException('Potongan MDR harus lebih kecil dari nilai transaksi QRIS.');
    return $totals;
}

function fund_qris_entries($account, $gross, $totals)
{
    $entries = array(array($account, $totals['net'], '0'));
    if ((float) $totals['fee'] > 0) $entries[] = array('510102', $totals['fee'], '0');
    $entries[] = array('110011', '0', $gross);
    return $entries;
}
