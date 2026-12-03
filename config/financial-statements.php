<?php
require_once __DIR__ . '/trial-balance.php';

function financial_statement_filters($input, $year, $today)
{
    $dates = array_intersect_key($input, array('date_from' => true, 'date_to' => true));
    $filters = trial_balance_filters($dates, $year, $today);
    unset($filters['unit']);
    return $filters;
}

function financial_statement_report($filters)
{
    $start = $filters['date_from'];
    $year = substr($start, 0, 4);
    $data = query("WITH movement AS (
        SELECT account_code, SUM(debit - credit) AS year_net,
            SUM(CASE WHEN journal_date >= ? THEN debit - credit ELSE 0.00 END) AS period_net
        FROM journal_postings
        WHERE journal_date BETWEEN ? AND ?
        GROUP BY account_code
    ), accounts AS (
        SELECT a.code, a.name, a.category,
            CASE
                WHEN a.code = '410070' THEN 'cost'
                WHEN a.category = 'PENDAPATAN' AND (a.code = '420069' OR a.subcategory = 'Pengurang Pendapatan') THEN 'returns'
                WHEN a.category = 'PENDAPATAN' THEN 'revenue'
                WHEN a.category = 'BEBAN' THEN 'expenses'
                WHEN a.category = 'ASET' AND a.subcategory = 'Aset Lancar' THEN 'current_assets'
                WHEN a.category = 'ASET' AND a.subcategory = 'Aset Tetap' THEN 'fixed_assets'
                WHEN a.category = 'ASET' THEN 'other_assets'
                WHEN a.category = 'KEWAJIBAN' AND a.subcategory = 'Kewajiban Lancar' THEN 'current_liabilities'
                WHEN a.category = 'KEWAJIBAN' THEN 'other_liabilities'
                WHEN a.category = 'EKUITAS' THEN 'equity'
            END AS section,
            COALESCE(b.debit - b.credit, 0.00) AS opening,
            COALESCE(m.year_net, 0.00) AS year_net,
            COALESCE(m.period_net, 0.00) AS period_net
        FROM coa_accounts a
        LEFT JOIN coa_opening_balances b ON b.account_code = a.code AND b.book_year = ?
        LEFT JOIN movement m ON m.account_code = a.code
    ), amounts AS (
        SELECT accounts.*,
            CASE
                WHEN section = 'revenue' THEN -period_net
                WHEN section IN ('returns', 'cost', 'expenses') THEN period_net
                WHEN category = 'ASET' THEN opening + year_net
                ELSE -opening - year_net
            END AS amount
        FROM accounts
    ), totals AS (
        SELECT
            COALESCE(-SUM(CASE WHEN section IN ('revenue', 'returns') THEN period_net END), 0.00) AS net_revenue,
            COALESCE(-SUM(CASE WHEN section IN ('revenue', 'returns', 'cost') THEN period_net END), 0.00) AS gross_result,
            COALESCE(-SUM(CASE WHEN section IN ('revenue', 'returns', 'cost', 'expenses') THEN period_net END), 0.00) AS period_result,
            COALESCE(-SUM(CASE WHEN section IN ('revenue', 'returns', 'cost', 'expenses') THEN year_net END), 0.00) AS year_result,
            COALESCE(-SUM(CASE WHEN section IN ('revenue', 'returns', 'cost', 'expenses') THEN opening END), 0.00) AS opening_result,
            COALESCE(SUM(CASE WHEN section IN ('current_assets', 'fixed_assets', 'other_assets') THEN amount END), 0.00) AS assets,
            COALESCE(SUM(CASE WHEN section IN ('current_liabilities', 'other_liabilities') THEN amount END), 0.00) AS liabilities,
            COALESCE(SUM(CASE WHEN section = 'equity' THEN amount END), 0.00) AS posted_equity
        FROM amounts
    )
    SELECT code, name, section, amount, SUM(amount) OVER (PARTITION BY section) AS section_total,
        totals.*, posted_equity + opening_result + year_result AS equity,
        liabilities + posted_equity + opening_result + year_result AS financing,
        assets - (liabilities + posted_equity + opening_result + year_result) AS difference
    FROM amounts CROSS JOIN totals
    WHERE section IS NOT NULL
    ORDER BY code", array($start, $year . '-01-01', $filters['date_to'], $year));

    $sectionLabels = array(
        'revenue' => 'Pendapatan Usaha dan Lainnya',
        'returns' => 'Retur dan Pengurang Pendapatan',
        'cost' => 'Harga Pokok Penjualan',
        'expenses' => 'Beban Operasional dan Lainnya',
        'current_assets' => 'Aset Lancar',
        'fixed_assets' => 'Aset Tetap (Neto)',
        'other_assets' => 'Aset Lainnya',
        'current_liabilities' => 'Kewajiban Lancar',
        'other_liabilities' => 'Kewajiban Lainnya',
        'equity' => 'Ekuitas Tercatat'
    );
    $totalKeys = array('net_revenue', 'gross_result', 'period_result', 'year_result', 'opening_result',
        'assets', 'liabilities', 'equity', 'financing', 'difference');
    $totals = $data->EOF ? array_fill_keys($totalKeys, '0.00')
        : array_intersect_key($data->fields, array_fill_keys($totalKeys, true));
    $sections = array();
    foreach ($data as $row) {
        $key = $row['section'];
        if (!isset($sections[$key])) {
            $sections[$key] = array('label' => $sectionLabels[$key], 'total' => $row['section_total'], 'accounts' => array());
        }
        $sections[$key]['accounts'][] = array('code' => $row['code'], 'label' => $row['name'], 'amount' => $row['amount']);
    }

    $resultLine = static function ($label, $key) use ($totals) {
        return array('label' => $label, 'amount' => $totals[$key]);
    };
    $shu = array(
        $sections['revenue'] ?? null,
        $sections['returns'] ?? null,
        $resultLine('Pendapatan Bersih', 'net_revenue'),
        $sections['cost'] ?? null,
        $resultLine('Hasil Usaha Bruto', 'gross_result'),
        $sections['expenses'] ?? null,
        $resultLine('Sisa Hasil Usaha Periode', 'period_result')
    );
    $balance = array(
        $sections['current_assets'] ?? null,
        $sections['fixed_assets'] ?? null,
        $sections['other_assets'] ?? null,
        $resultLine('Total Aset', 'assets'),
        $sections['current_liabilities'] ?? null,
        $sections['other_liabilities'] ?? null,
        $resultLine('Total Kewajiban', 'liabilities'),
        $sections['equity'] ?? null,
        $totals['opening_result'] !== '0.00' ? $resultLine('Saldo Awal Akun Hasil Usaha', 'opening_result') : null,
        $resultLine('SHU Tahun Berjalan', 'year_result'),
        $resultLine('Total Ekuitas', 'equity'),
        $resultLine('Total Kewajiban dan Ekuitas', 'financing'),
        $resultLine('Selisih Aset dan Kewajiban + Ekuitas', 'difference')
    );
    return array(
        'filters' => $filters,
        'has_accounts' => (bool) $sections,
        'balanced' => (bool) $sections && $totals['difference'] === '0.00',
        'shu' => array_values(array_filter($shu)),
        'neraca' => array_values(array_filter($balance))
    );
}
