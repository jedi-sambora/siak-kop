<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/financial-statements.php';

$ADODB_OUTP = static function ($message) {
    error_log('SIAK-KOP SHU & Neraca database: ' . $message);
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
    if (!isset($modules['laporan']) || !module_allows($user, 'laporan', $modules)) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke SHU & Neraca.'));
    }
    session_write_close();

    $filters = financial_statement_filters($_GET, coa_book_year(), date('Y-m-d'));
    $export = journal_text($_GET, 'export');
    if ($export !== '' && !in_array($export, array('shu', 'neraca'), true)) {
        throw new InvalidArgumentException('Pilih laporan SHU atau Neraca untuk ekspor.');
    }
    $report = financial_statement_report($filters);
    if ($export !== '') {
        require dirname(__DIR__) . '/config/financial-statements-export.php';
        $title = $export === 'shu' ? 'Perhitungan Hasil Usaha' : 'Neraca Konsolidasi';
        $path = xlsx_export_workbook($title, financial_statement_export_sheet($report, $export, $title));
        try {
            $filename = $export === 'shu' ? 'SHU-' . $filters['date_from'] . '-' . $filters['date_to']
                : 'Neraca-' . $filters['date_to'];
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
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
    error_log('SIAK-KOP SHU & Neraca: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data SHU & Neraca sementara tidak tersedia.'));
}
