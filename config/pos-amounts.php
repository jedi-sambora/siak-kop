<?php
require_once __DIR__ . '/pos-hpp.php';
require_once __DIR__ . '/pos-ppn.php';

function pos_effective_hpp_sql()
{
    // A master cost is comparable only when the saved line uses the same unit.
    return 'ROUND(COALESCE(CASE WHEN i.unit = l.unit_code THEN i.unit_cost END, l.unit_cost), 0)';
}

function pos_sales_amount_changes($lock = false)
{
    $cost = pos_effective_hpp_sql();
    return query("SELECT s.id, s.document_number, s.payment_method, j.id AS journal_id, s.ppn AS old_ppn,
        CAST(ROUND(s.ppn, 0) AS DECIMAL(20,2)) AS new_ppn, s.dpp + s.ppn AS old_gross,
        s.dpp + CAST(ROUND(s.ppn, 0) AS DECIMAL(20,2)) AS new_gross,
        s.hpp, CAST(COALESCE(h.new_hpp, ROUND(s.hpp, 0)) AS DECIMAL(20,2)) AS new_hpp,
        (s.ppn <> ROUND(s.ppn, 0)) AS ppn_changed,
        (s.hpp <> COALESCE(h.new_hpp, ROUND(s.hpp, 0)) OR COALESCE(h.line_changes, 0) > 0) AS hpp_changed,
        p.sale_id IS NOT NULL AS has_payment
        FROM pos_sales s LEFT JOIN journal_entries j ON j.id = s.journal_id
            AND j.source_type = 'POS' AND j.source_number = s.document_number
        LEFT JOIN pos_bill_payments p ON p.sale_id = s.id
        LEFT JOIN (
            SELECT l.sale_id, COALESCE(SUM(ROUND(l.quantity * ($cost), 0)), 0) AS new_hpp,
                SUM(NOT (l.unit_cost <=> ($cost))) AS line_changes
            FROM pos_sale_lines l JOIN items i ON i.sku = l.sku GROUP BY l.sale_id
        ) h ON h.sale_id = s.id
        WHERE s.ppn <> ROUND(s.ppn, 0) OR s.hpp <> COALESCE(h.new_hpp, ROUND(s.hpp, 0)) OR h.line_changes > 0
        ORDER BY s.id" . ($lock ? ' FOR UPDATE OF s' : ''))->GetArray();
}

function pos_sales_amount_impact($sales)
{
    $impact = array('sales' => count($sales), 'hpp' => 0, 'ppn' => 0, 'payments' => 0);
    foreach ($sales as $sale) {
        $impact['hpp'] += (int) $sale['hpp_changed'];
        $impact['ppn'] += (int) $sale['ppn_changed'];
        if ((int) $sale['ppn_changed']) $impact['payments'] += (int) $sale['has_payment'];
    }
    return $impact;
}

function pos_sync_sales_amounts($input, $userId)
{
    $expected = array();
    foreach (array('sales', 'hpp', 'ppn', 'payments') as $key) {
        $expected[$key] = filter_var($input[$key] ?? '', FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));
    }
    if (in_array(false, $expected, true) || ($input['confirm'] ?? '') !== '1') {
        throw new InvalidArgumentException('Periksa ringkasan dan konfirmasi sinkronisasi HPP dan PPN.');
    }

    $impact = array();
    db_transaction(function () use ($expected, $userId, &$impact) {
        query('SELECT code FROM business_units ORDER BY code FOR UPDATE');
        query('SELECT sku FROM items ORDER BY sku FOR SHARE');
        $sales = pos_sales_amount_changes(true);
        $impact = pos_sales_amount_impact($sales);
        if (!$sales) return;
        if ($impact !== $expected) throw new DomainException('Data penjualan telah berubah. Buka kembali ringkasan sinkronisasi.');

        foreach ($sales as $sale) {
            if ((int) $sale['ppn_changed']) pos_apply_sale_ppn($sale, $userId);
            if ((int) $sale['hpp_changed']) {
                $cost = pos_effective_hpp_sql();
                query("UPDATE pos_sale_lines l JOIN items i ON i.sku = l.sku
                    SET l.unit_cost = $cost WHERE l.sale_id = ? AND NOT (l.unit_cost <=> ($cost))", array($sale['id']));
                pos_save_sale_hpp($sale, $sale['new_hpp'], $userId);
            }
        }
    });
    return $impact;
}
