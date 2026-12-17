<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/goods-receipts.php';
require dirname(__DIR__) . '/config/direct-goods-receipts.php';

$ADODB_OUTP = static function () {
    error_log('SIAK-KOP Penerimaan Tanpa PO: ADOdb melaporkan kesalahan database.');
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
    if (!isset($modules['pembelian']) || !module_allows($user, 'pembelian', $modules) || !po_can_receive($user)) {
        json_reply(403, array('error' => 'Penerimaan tanpa PO hanya tersedia untuk Accounting atau Gudang Toko dengan akses Pembelian Toko.'));
    }
    if ($method === 'POST') {
        if (!csrf_valid()) json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        session_write_close();
        $number = direct_receipt_save($_POST, $user['id']);
        json_reply(201, array('document_number' => $number,
            'message' => 'BAPB ' . $number . ' tersimpan. Stok dan jurnal penerimaan tercatat.'));
    }
    session_write_close();
    if (isset($_GET['number'])) {
        $receipt = direct_receipt_detail($_GET['number']);
        if (!$receipt) json_reply(404, array('error' => 'BAPB tanpa PO tidak ditemukan.'));
        json_reply(200, $receipt);
    }
    $result = direct_receipt_list($_GET);
    if (($_GET['list_only'] ?? '') === '1') json_reply(200, $result);
    $suppliers = $items = array();
    foreach (query('SELECT code, name FROM suppliers ORDER BY name, code') as $row) {
        $suppliers[] = $row;
    }
    foreach (query('SELECT sku, name AS item_name, unit AS unit_code FROM items WHERE active = 1 ORDER BY sku') as $row) {
        $items[] = $row;
    }
    json_reply(200, $result + array('suppliers' => $suppliers, 'items' => $items, 'units' => business_unit_options(), 'today' => date('Y-m-d')));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    error_log('SIAK-KOP Penerimaan Tanpa PO: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Penerimaan tanpa PO sementara tidak tersedia.'));
}
