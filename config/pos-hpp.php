<?php
require_once __DIR__ . '/coa.php';

function pos_apply_master_hpp($sku, $cost, $userId)
{
    $year = coa_book_year();
    $sales = query("SELECT s.id, s.document_number, s.journal_id, s.hpp
        FROM pos_sales s JOIN pos_sale_lines l ON l.sale_id = s.id
        WHERE s.sale_date BETWEEN ? AND ? AND l.sku = ? AND NOT (l.unit_cost <=> ?)
        ORDER BY s.id FOR UPDATE OF s", array($year . '-01-01', $year . '-12-31', $sku, $cost))->GetArray();

    $affected = 0;
    foreach (array_column($sales, null, 'id') as $sale) {
        $id = $sale['id'];
        query('UPDATE pos_sale_lines SET unit_cost = ? WHERE sale_id = ? AND sku = ?', array($cost, $id, $sku));
        $hpp = query('SELECT CAST(COALESCE(SUM(ROUND(quantity * unit_cost, 0)), 0) AS DECIMAL(20,2)) AS hpp
            FROM pos_sale_lines WHERE sale_id = ?', array($id))->fields['hpp'];
        pos_save_sale_hpp($sale, $hpp, $userId);
        $affected++;
    }
    return $affected;
}

function pos_save_sale_hpp($sale, $hpp, $userId = null)
{
    if ($hpp !== $sale['hpp']) {
        pos_update_hpp_journal($sale, $hpp);
        query('UPDATE pos_sales SET hpp = ? WHERE id = ?', array($hpp, $sale['id']));
    }
    query("UPDATE inventory_movements m JOIN pos_sale_lines l
        ON l.sale_id = ? AND l.line_number = m.source_line AND l.sku = m.sku
        SET m.dpp = -COALESCE(ROUND(l.quantity * l.unit_cost, 0), 0)
        WHERE m.source_type = 'POS' AND m.source_number = ?", array($sale['id'], $sale['document_number']));
    if ($userId !== null) audit($userId, 'POS_HPP_UPDATE', $sale['document_number']);
}

function pos_update_hpp_journal($sale, $hpp)
{
    $journal = $sale['journal_id'];
    $number = $sale['document_number'];
    if (!$journal) throw new DomainException('Jurnal penjualan ' . $number . ' belum tersedia.');
    $lines = query('SELECT line_number, account_code, debit, credit FROM journal_lines WHERE journal_id = ?
        ORDER BY line_number FOR UPDATE', array($journal))->GetArray();

    if ((float) $sale['hpp'] === 0.0) {
        $last = (int) ($lines[array_key_last($lines)]['line_number'] ?? 0);
        if ($last < 1 || $last > 65533) throw new DomainException('Baris jurnal penjualan ' . $number . ' perlu diperiksa.');
        foreach (array(array('410070', $hpp, '0.00'), array('110017', '0.00', $hpp)) as $entry) {
            if (!query('SELECT code FROM coa_accounts WHERE code = ? FOR SHARE', array($entry[0]))->fields) {
                throw new DomainException('Akun jurnal ' . $entry[0] . ' belum tersedia di Master COA.');
            }
            query('INSERT INTO journal_lines (journal_id, line_number, account_code, debit, credit)
                VALUES (?, ?, ?, ?, ?)', array_merge(array($journal, ++$last), $entry));
        }
        return;
    }

    $debits = $credits = array();
    foreach ($lines as $line) {
        if ($line['account_code'] === '410070' && $line['debit'] === $sale['hpp'] && $line['credit'] === '0.00') {
            $debits[] = $line['line_number'];
        }
        if ($line['account_code'] === '110017' && $line['credit'] === $sale['hpp'] && $line['debit'] === '0.00') {
            $credits[] = $line['line_number'];
        }
    }
    if (count($debits) !== 1 || count($credits) !== 1) {
        throw new DomainException('Baris HPP pada jurnal ' . $number . ' sudah disesuaikan. Periksa jurnal tersebut sebelum memperbarui HPP penjualan.');
    }
    if ((float) $hpp === 0.0) {
        query('DELETE FROM journal_lines WHERE journal_id = ? AND line_number IN (?, ?)', array($journal, $debits[0], $credits[0]));
        return;
    }
    query('UPDATE journal_lines SET debit = ? WHERE journal_id = ? AND line_number = ?', array($hpp, $journal, $debits[0]));
    query('UPDATE journal_lines SET credit = ? WHERE journal_id = ? AND line_number = ?', array($hpp, $journal, $credits[0]));
}
