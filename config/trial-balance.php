<?php
require_once __DIR__ . '/journal.php';

function trial_balance_filters($input, $year, $today)
{
    $first = sprintf('%04d-01-01', $year);
    $last = sprintf('%04d-12-31', $year);
    $start = journal_text($input, 'date_from', $first);
    $end = journal_text($input, 'date_to', max($first, min($today, $last)));
    if (!po_valid_date($start) || !po_valid_date($end) || $start > $end
        || substr($start, 0, 4) !== substr($end, 0, 4)) {
        throw new InvalidArgumentException('Pilih rentang tanggal yang valid dalam satu tahun buku.');
    }
    $unit = journal_text($input, 'unit');
    if ($unit !== '' && !in_array($unit, settlement_units(), true)) {
        throw new InvalidArgumentException('Unit usaha tidak valid.');
    }
    return array('date_from' => $start, 'date_to' => $end, 'unit' => $unit);
}

function trial_balance_report($filters)
{
    $start = $filters['date_from'];
    $year = substr($start, 0, 4);
    $unit = $filters['unit'];
    $data = query("WITH movement AS (
        SELECT account_code,
            SUM(CASE WHEN journal_date < ? THEN debit - credit ELSE 0 END) AS prior_balance,
            SUM(CASE WHEN journal_date >= ? THEN debit ELSE 0 END) AS movement_debit,
            SUM(CASE WHEN journal_date >= ? THEN credit ELSE 0 END) AS movement_credit
        FROM journal_postings
        WHERE journal_date BETWEEN ? AND ? AND (? = '' OR unit_code = ?)
        GROUP BY account_code
    ), balances AS (
        SELECT a.code, a.name, a.default_unit,
            COALESCE(b.debit - b.credit, 0.00) + COALESCE(m.prior_balance, 0.00) AS opening,
            COALESCE(m.movement_debit, 0.00) AS movement_debit,
            COALESCE(m.movement_credit, 0.00) AS movement_credit
        FROM coa_accounts a
        LEFT JOIN coa_opening_balances b ON b.account_code = a.code AND b.book_year = ?
            AND (? = '' OR a.default_unit = ?)
        LEFT JOIN movement m ON m.account_code = a.code
    ), amounts AS (
        SELECT code, name, default_unit,
            GREATEST(opening, 0.00) AS opening_debit, GREATEST(-opening, 0.00) AS opening_credit,
            movement_debit, movement_credit,
            GREATEST(opening + movement_debit - movement_credit, 0.00) AS closing_debit,
            GREATEST(-opening - movement_debit + movement_credit, 0.00) AS closing_credit
        FROM balances
    )
    SELECT amounts.*,
        SUM(opening_debit) OVER () AS total_opening_debit, SUM(opening_credit) OVER () AS total_opening_credit,
        SUM(movement_debit) OVER () AS total_movement_debit, SUM(movement_credit) OVER () AS total_movement_credit,
        SUM(closing_debit) OVER () AS total_closing_debit, SUM(closing_credit) OVER () AS total_closing_credit,
        SUM(opening_debit - opening_credit) OVER () AS opening_difference,
        SUM(movement_debit - movement_credit) OVER () AS movement_difference,
        SUM(closing_debit - closing_credit) OVER () AS closing_difference
    FROM amounts ORDER BY code",
        array($start, $start, $start, $year . '-01-01', $filters['date_to'], $unit, $unit, $year, $unit, $unit));

    $amountFields = array('opening_debit', 'opening_credit', 'movement_debit', 'movement_credit', 'closing_debit', 'closing_credit');
    $totals = array_fill_keys($amountFields, '0.00');
    $differences = array('opening' => '0.00', 'movement' => '0.00', 'closing' => '0.00');
    $rows = array();
    if (!$data->EOF) {
        foreach ($amountFields as $field) $totals[$field] = $data->fields['total_' . $field];
        foreach (array_keys($differences) as $field) $differences[$field] = $data->fields[$field . '_difference'];
        $fields = array_fill_keys(array_merge(array('code', 'name', 'default_unit'), $amountFields), true);
        foreach ($data as $row) $rows[] = array_intersect_key($row, $fields);
    }
    $balanced = $rows && $differences['opening'] === '0.00' && $differences['movement'] === '0.00' && $differences['closing'] === '0.00';
    return array('filters' => $filters, 'rows' => $rows, 'totals' => $totals, 'differences' => $differences, 'balanced' => $balanced);
}
