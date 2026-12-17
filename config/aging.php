<?php

function aging_cutoff($input, $year, $today)
{
    $cutoff = $input['cutoff'] ?? min($today, sprintf('%04d-12-31', $year));
    if (!is_string($cutoff) || !po_valid_date($cutoff) || $cutoff > $today) {
        throw new InvalidArgumentException('Tanggal cut-off harus valid dan tidak boleh melewati hari ini.');
    }
    return $cutoff;
}

function aging_columns()
{
    return array(
        'current_amount' => 'Belum Jatuh Tempo (≤0)',
        'days_1_30' => '1–30 Hari',
        'days_31_60' => '31–60 Hari',
        'days_61_90' => '61–90 Hari',
        'days_over_90' => '>90 Hari',
        'undated_amount' => 'Tanpa Jatuh Tempo',
        'open_amount' => 'Total Terbuka'
    );
}

function aging_report($cutoff)
{
    $year = substr($cutoff, 0, 4);
    $data = query("WITH report_dates AS (
        SELECT CAST(? AS DATE) AS cutoff, CAST(? AS DATE) AS year_start
    ), loan_activity AS (
        SELECT member_code, principal AS movement FROM usp_loan_openings WHERE book_year = ?
        UNION ALL
        SELECT t.member_code, CASE WHEN t.posting_rule = 'DISBURSE' THEN t.principal ELSE -t.principal END
        FROM usp_transactions t CROSS JOIN report_dates d
        WHERE t.posting_rule IN ('DISBURSE', 'REPAYMENT')
            AND t.transaction_date BETWEEN d.year_start AND d.cutoff
    ), open_items AS (
        SELECT 'store' AS kind, s.document_number AS reference, r.customer_code AS entity_code,
            s.customer_name AS entity_name, s.sale_date AS document_date, r.due_date,
            s.dpp + s.ppn - COALESCE(p.gross, 0.00) AS open_amount
        FROM pos_receivables r
        JOIN pos_sales s ON s.id = r.sale_id
        CROSS JOIN report_dates d
        LEFT JOIN pos_bill_payments p ON p.sale_id = s.id AND p.action_type = 'RECEIVE_AR' AND p.payment_date <= d.cutoff
        WHERE s.sale_date <= d.cutoff
        UNION ALL
        SELECT 'usp', m.code, m.code, m.name, NULL, NULL, SUM(a.movement)
        FROM loan_activity a JOIN members m ON m.code = a.member_code
        GROUP BY m.code, m.name
        UNION ALL
        SELECT 'ap', i.document_number, i.supplier_code, o.supplier_name, i.invoice_date, i.due_date,
            COALESCE(i.supplier_total, i.total) - COALESCE(p.amount, 0.00)
        FROM supplier_invoices i
        JOIN purchase_orders o ON o.id = i.order_id
        CROSS JOIN report_dates d
        LEFT JOIN supplier_payments p ON p.order_id = i.order_id AND p.payment_date <= d.cutoff
        WHERE i.invoice_date <= d.cutoff
    ), dated_items AS (
        SELECT o.*, DATEDIFF(d.cutoff, o.due_date) AS overdue_days
        FROM open_items o CROSS JOIN report_dates d
        WHERE o.open_amount > 0
    ), aged_items AS (
        SELECT dated_items.*, CASE
            WHEN overdue_days IS NULL THEN 'undated_amount'
            WHEN overdue_days <= 0 THEN 'current_amount'
            WHEN overdue_days <= 30 THEN 'days_1_30'
            WHEN overdue_days <= 60 THEN 'days_31_60'
            WHEN overdue_days <= 90 THEN 'days_61_90'
            ELSE 'days_over_90'
        END AS bucket
        FROM dated_items
    ), summary_items AS (
        SELECT kind, open_amount, bucket FROM aged_items
        UNION ALL
        SELECT 'ar', open_amount, bucket FROM aged_items WHERE kind IN ('store', 'usp')
    ), totals AS (
        SELECT kind,
            SUM(CASE WHEN bucket = 'current_amount' THEN open_amount ELSE 0.00 END) AS current_amount,
            SUM(CASE WHEN bucket = 'days_1_30' THEN open_amount ELSE 0.00 END) AS days_1_30,
            SUM(CASE WHEN bucket = 'days_31_60' THEN open_amount ELSE 0.00 END) AS days_31_60,
            SUM(CASE WHEN bucket = 'days_61_90' THEN open_amount ELSE 0.00 END) AS days_61_90,
            SUM(CASE WHEN bucket = 'days_over_90' THEN open_amount ELSE 0.00 END) AS days_over_90,
            SUM(CASE WHEN bucket = 'undated_amount' THEN open_amount ELSE 0.00 END) AS undated_amount,
            SUM(open_amount) AS open_amount
        FROM summary_items GROUP BY kind
    ), ledger_activity AS (
        SELECT account_code, debit - credit AS movement FROM coa_opening_balances
        WHERE book_year = ? AND account_code IN ('110013', '110014', '210039')
        UNION ALL
        SELECT j.account_code, j.debit - j.credit FROM journal_postings j CROSS JOIN report_dates d
        WHERE j.account_code IN ('110013', '110014', '210039') AND j.journal_date BETWEEN d.year_start AND d.cutoff
    ), ledger AS (
        SELECT
            COALESCE(SUM(CASE WHEN account_code = '110013' THEN movement END), 0.00) AS store,
            COALESCE(SUM(CASE WHEN account_code = '110014' THEN movement END), 0.00) AS usp,
            COALESCE(-SUM(CASE WHEN account_code = '210039' THEN movement END), 0.00) AS ap
        FROM ledger_activity
    ), reconciliation AS (
        SELECT 'ar' AS kind, store + usp AS book_amount FROM ledger
        UNION ALL SELECT 'store', store FROM ledger
        UNION ALL SELECT 'usp', usp FROM ledger
        UNION ALL SELECT 'ap', ap FROM ledger
    )
    SELECT r.kind, r.book_amount, r.book_amount - COALESCE(t.open_amount, 0.00) AS difference,
        COALESCE(t.current_amount, 0.00) AS current_amount, COALESCE(t.days_1_30, 0.00) AS days_1_30,
        COALESCE(t.days_31_60, 0.00) AS days_31_60, COALESCE(t.days_61_90, 0.00) AS days_61_90,
        COALESCE(t.days_over_90, 0.00) AS days_over_90, COALESCE(t.undated_amount, 0.00) AS undated_amount,
        COALESCE(t.open_amount, 0.00) AS open_amount, i.reference, i.entity_code, i.entity_name,
        i.document_date, i.due_date, i.overdue_days, i.bucket, i.open_amount AS item_amount
    FROM reconciliation r
    LEFT JOIN totals t ON t.kind = r.kind
    LEFT JOIN aged_items i ON i.kind = r.kind
    ORDER BY FIELD(r.kind, 'store', 'usp', 'ar', 'ap'), i.due_date, i.document_date, i.reference",
        array($cutoff, $year . '-01-01', $year, $year));

    $labels = array('store' => 'Piutang Toko', 'usp' => 'Piutang USP', 'ar' => 'Total Piutang (AR)', 'ap' => 'Utang Pemasok (AP)');
    $summaryFields = aging_columns() + array('book_amount' => true, 'difference' => true);
    $itemFields = array_fill_keys(array('kind', 'reference', 'entity_code', 'entity_name',
        'document_date', 'due_date', 'overdue_days', 'bucket', 'item_amount'), true);
    $summary = $items = array();
    foreach ($data as $row) {
        $kind = $row['kind'];
        if (!isset($summary[$kind])) {
            $summary[$kind] = array('kind' => $kind, 'label' => $labels[$kind]) + array_intersect_key($row, $summaryFields);
        }
        if ($row['reference'] !== null) {
            $items[] = array_intersect_key($row, $itemFields) + array('label' => $labels[$kind]);
        }
    }
    return array('cutoff' => $cutoff, 'columns' => aging_columns(), 'summary' => array_values($summary), 'items' => $items);
}
