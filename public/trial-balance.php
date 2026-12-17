<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/trial-balance.php';

$ADODB_OUTP = static function ($message) {
    error_log('SIAK-KOP Neraca Saldo database: ' . $message);
};
web_session();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    json_reply(405, array('error' => 'Metode tidak didukung.'));
}
try {
    $user = current_user();
    if (!$user) json_reply(401, array('error' => 'Sesi berakhir. Silakan masuk kembali.'));
    $modules = require dirname(__DIR__) . '/config/modules.php';
    if (!isset($modules['neraca-saldo']) || !module_allows($user, 'neraca-saldo', $modules)) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Neraca Saldo.'));
    }
    session_write_close();
    $filters = trial_balance_filters($_GET, coa_book_year(), date('Y-m-d'));
    $report = trial_balance_report($filters);
    if (($_GET['export'] ?? '') === 'xlsx') {
        require dirname(__DIR__) . '/config/trial-balance-export.php';
        $path = xlsx_export_workbook('Neraca Saldo (TB)', trial_balance_export_sheet($report));
        try {
            $filename = 'Neraca-Saldo-' . $filters['date_from'] . '-' . $filters['date_to'] . '.xlsx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            readfile($path);
        } finally {
            unlink($path);
        }
        exit;
    }
    json_reply(200, $report + array('units' => business_unit_options()));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (Exception $error) {
    error_log('SIAK-KOP Neraca Saldo: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data Neraca Saldo sementara tidak tersedia.'));
}
