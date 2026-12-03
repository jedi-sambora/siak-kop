<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/settlement.php';

$ADODB_OUTP = static function ($message) {
    error_log('SIAK-KOP Settlement database: ' . $message);
};
web_session();
$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    json_reply(405, array('error' => 'Metode tidak didukung.'));
}
try {
    $user = current_user();
    if (!$user) json_reply(401, array('error' => 'Sesi berakhir. Silakan masuk kembali.'));
    $modules = require dirname(__DIR__) . '/config/modules.php';
    if (!isset($modules['settlement']) || !module_allows($user, 'settlement', $modules)) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Settlement QRIS & Ayat Silang.'));
    }
    $csrf = $_SESSION['csrf'];
    if ($method === 'POST' && !csrf_valid()) json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
    session_write_close();
    if ($method === 'POST') {
        $input = array_filter($_POST, 'is_string');
        $action = $input['action'] ?? '';
        $source = $input['source'] ?? '';
        if ($action === 'transfer') {
            $number = settlement_transfer($input, $user['id']);
        } elseif ($action === 'settle_qris' && $source === 'POS') {
            $number = pos_close_bill($input, $user['id'], true);
        } elseif ($action === 'settle_qris' && $source === 'USP') {
            $number = settlement_usp_qris($input, $user['id']);
        } else {
            throw new InvalidArgumentException('Aksi pencatatan tidak valid.');
        }
        json_reply(201, array('message' => 'Dokumen ' . $number . ' tersimpan.', 'document_number' => $number));
    }
    $view = $_GET['view'] ?? 'PENDING';
    if (($_GET['export'] ?? '') === 'xlsx') {
        $titles = array('PENDING' => 'Antrean QRIS', 'SETTLED' => 'Riwayat Pencairan QRIS', 'RAK' => 'Riwayat Ayat Silang');
        if (!is_string($view) || !isset($titles[$view])) {
            throw new InvalidArgumentException('Pilih daftar settlement atau ayat silang.');
        }
        require dirname(__DIR__) . '/config/settlement-export.php';
        $title = $titles[$view];
        $path = xlsx_export_workbook($title, settlement_export_sheet($view));
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . str_replace(' ', '-', $title) . '.xlsx"');
            readfile($path);
        } finally {
            unlink($path);
        }
        exit;
    }
    $result = settlement_history($view, $_GET['page'] ?? '1');
    $intermediary = query('SELECT code, name FROM coa_accounts WHERE code = ?', array(SETTLEMENT_INTERMEDIARY_ACCOUNT))->fields;
    json_reply(200, $result + array(
        'today' => date('Y-m-d'), 'book_year' => coa_book_year(), 'csrf' => $csrf,
        'units' => settlement_units(), 'accounts' => settlement_transfer_accounts(),
        'intermediary_account' => $intermediary ?: array('code' => SETTLEMENT_INTERMEDIARY_ACCOUNT, 'name' => ''),
        'banks' => array_values(array_filter(po_payment_accounts(), function ($account) {
            return $account['code'] !== '110009';
        }))
    ));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    error_log('SIAK-KOP Settlement: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data Settlement QRIS & Ayat Silang sementara tidak tersedia.'));
}
