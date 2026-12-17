<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/usp.php';
require dirname(__DIR__) . '/config/usp-types.php';

$ADODB_OUTP = static function ($message) {
    error_log('SIAK-KOP USP database: ' . $message);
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
    if (!isset($modules['usp']) || !module_allows($user, 'usp', $modules)) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Simpan Pinjam.'));
    }
    $canManage = $user['role_code'] === 'ACCOUNTING';
    if ($method === 'POST') {
        if (!csrf_valid()) json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        $action = $_POST['action'] ?? 'transaction';
        if ($action === 'transaction') {
            $number = usp_save_transaction(usp_validate_transaction($_POST), $user['id']);
            json_reply(201, array('document_number' => $number));
        }
        if (!$canManage) json_reply(403, array('error' => 'Pengaturan USP hanya tersedia untuk Accounting.'));
        if ($action === 'type') {
            usp_save_type($_POST, $user['id']);
            json_reply(200, array('message' => 'Jenis transaksi tersimpan.', 'types' => iterator_to_array(usp_transaction_types(), false)));
        }
        if ($action === 'opening') {
            usp_save_opening($_POST, $user['id']);
            json_reply(200, array('message' => 'Saldo awal anggota tersimpan.'));
        }
        throw new InvalidArgumentException('Aksi USP tidak valid.');
    }
    session_write_close();
    $today = date('Y-m-d');
    if (($_GET['opening'] ?? '') === '1') {
        if (!$canManage) json_reply(403, array('error' => 'Saldo awal USP hanya tersedia untuk Accounting.'));
        $year = coa_book_year();
        $rows = query('SELECT m.code, m.name, COALESCE(o.principal, 0.00) AS principal FROM members m
            LEFT JOIN usp_loan_openings o ON o.member_code = m.code AND o.book_year = ? ORDER BY m.code', array($year));
        json_reply(200, usp_opening_summary($year) + array('book_year' => $year, 'members' => iterator_to_array($rows, false)));
    }
    $start = $_GET['date_from'] ?? substr($today, 0, 8) . '01';
    $end = $_GET['date_to'] ?? $today;
    usp_date_range($start, $end);
    if (($_GET['export'] ?? '') === 'xlsx') {
        require dirname(__DIR__) . '/config/usp-export.php';
        $path = xlsx_export_workbook('Riwayat USP', usp_export_sheet($start, $end));
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="Riwayat-USP-' . $start . '-sampai-' . $end . '.xlsx"');
            readfile($path);
        } finally {
            unlink($path);
        }
        exit;
    }
    $history = usp_history($start, $end, $_GET['page'] ?? '1', $_GET['page_size'] ?? '10');
    if (($_GET['history_only'] ?? '') === '1') json_reply(200, $history);
    $types = iterator_to_array(usp_transaction_types(), false);
    if (!$canManage) $types = array_values(array_filter($types, static function ($type) { return (int) $type['active'] === 1; }));
    $members = query('SELECT code, name FROM members ORDER BY code');
    json_reply(200, $history + array('today' => $today, 'book_year' => coa_book_year(), 'can_manage' => $canManage,
        'types' => $types, 'members' => iterator_to_array($members, false), 'payment_methods' => array_keys(usp_payment_methods()),
        'units' => business_unit_options(), 'electro_cash_units' => array_keys(usp_electro_cash_accounts()),
        'deposit_accounts' => $canManage ? iterator_to_array(usp_deposit_accounts(), false) : array()));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    error_log('SIAK-KOP USP: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data USP sementara tidak tersedia.'));
}
