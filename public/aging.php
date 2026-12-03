<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/aging.php';

$ADODB_OUTP = static function ($message) {
    error_log('SIAK-KOP Aging AR & AP database: ' . $message);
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
    if (!isset($modules['aging']) || !module_allows($user, 'aging', $modules)) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Aging AR & AP.'));
    }
    session_write_close();

    $cutoff = aging_cutoff($_GET, coa_book_year(), date('Y-m-d'));
    $report = aging_report($cutoff);
    if (($_GET['export'] ?? '') === 'xlsx') {
        require dirname(__DIR__) . '/config/aging-export.php';
        $path = xlsx_export_workbook('Aging AR & AP', aging_export_sheet($report));
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="Aging-AR-AP-' . $cutoff . '.xlsx"');
            readfile($path);
        } finally {
            unlink($path);
        }
        exit;
    }
    json_reply(200, $report);
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (Exception $error) {
    error_log('SIAK-KOP Aging AR & AP: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data Aging AR & AP sementara tidak tersedia.'));
}
