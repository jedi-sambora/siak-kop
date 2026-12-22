<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/goods-receipts.php';
require dirname(__DIR__) . '/config/pos.php';
require_once dirname(__DIR__) . '/config/pos-bills.php';
require dirname(__DIR__) . '/config/pos-maintenance.php';
require dirname(__DIR__) . '/config/pos-amounts.php';

// ADOdb can print diagnostics for failed statement preparation.
$ADODB_OUTP = static function ($message) {
    error_log('SIAK-KOP POS database: ' . $message);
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
    if (!isset($modules['pos']) || !module_allows($user, 'pos', $modules)) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Transaksi Toko.'));
    }
    $canSettle = isset($modules['settlement']) && module_allows($user, 'settlement', $modules);
    $isAccounting = $user['role_code'] === 'ACCOUNTING';
    if ($method === 'POST') {
        if (!csrf_valid()) json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        $action = $_POST['action'] ?? 'sale';
        if ($action === 'stock_opening' || $action === 'stock_closing') {
            if (!$isAccounting) json_reply(403, array('error' => 'Saldo dan closing stok hanya tersedia untuk Accounting.'));
            $opening = $action === 'stock_opening';
            inventory_save_period($_POST, $user['id'], $opening);
            json_reply(201, array('message' => $opening ? 'Saldo awal stok tersimpan.' : 'Closing stok tersimpan sebagai saldo awal berikutnya.'));
        }
        if ($action === 'receive_ar' || $action === 'settle_qris') {
            $number = pos_close_bill($_POST, $user['id'], $canSettle);
            json_reply(201, array('message' => 'Dokumen ' . $number . ' tersimpan. Status tagihan diperbarui.'));
        }
        if ($action === 'edit_coa') {
            if (!$isAccounting) json_reply(403, array('error' => 'Hanya Accounting yang dapat mengubah akun jurnal penjualan.'));
            $number = pos_update_coa($_POST, $user['id']);
            json_reply(200, array('message' => 'COA penjualan ' . $number . ' diperbarui.'));
        }
        if ($action === 'round_ppn') {
            if (!$isAccounting) json_reply(403, array('error' => 'Hanya Accounting yang dapat memperbarui PPN penjualan.'));
            $affected = pos_round_posted_ppn($_POST, $user['id']);
            $message = $affected ? 'PPN dan bruto diperbarui pada ' . $affected . ' penjualan.' : 'Semua PPN penjualan sudah bulat.';
            json_reply(200, array('message' => $message));
        }
        if ($action === 'sync_sale_amounts') {
            if (!$isAccounting) json_reply(403, array('error' => 'Hanya Accounting yang dapat menyinkronkan HPP dan PPN penjualan.'));
            $impact = pos_sync_sales_amounts($_POST, $user['id']);
            $message = $impact['sales'] ? 'HPP dan PPN disinkronkan pada ' . $impact['sales'] . ' penjualan.'
                : 'Seluruh penjualan sudah memakai HPP dan PPN yang sesuai.';
            json_reply(200, array('message' => $message));
        }
        if ($action === 'edit_sale' || $action === 'delete_sale') {
            if (!$isAccounting) json_reply(403, array('error' => 'Hanya Accounting yang dapat mengubah atau menghapus penjualan.'));
            $deleting = $action === 'delete_sale';
            $number = $deleting ? pos_delete_sale($_POST, $user['id']) : pos_update_sale($_POST, $user['id']);
            json_reply(200, array('message' => 'Penjualan ' . $number . ($deleting ? ' dihapus.' : ' diperbarui.')));
        }
        if ($action !== 'sale') throw new InvalidArgumentException('Aksi POS tidak valid.');
        $number = pos_save(pos_validate($_POST), $user['id']);
        json_reply(201, array('message' => 'Penjualan ' . $number . ' tersimpan.', 'document_number' => $number));
    }
    session_write_close();
    if (($_GET['sync_sale_amounts'] ?? '') === '1') {
        if (!$isAccounting) json_reply(403, array('error' => 'Hanya Accounting yang dapat menyinkronkan HPP dan PPN penjualan.'));
        json_reply(200, pos_sales_amount_impact(pos_sales_amount_changes()));
    }
    if (($_GET['round_ppn'] ?? '') === '1') {
        if (!$isAccounting) json_reply(403, array('error' => 'Hanya Accounting yang dapat memperbarui PPN penjualan.'));
        json_reply(200, pos_ppn_rounding_impact());
    }
    if (($_GET['stock'] ?? '') === '1') {
        $excludedSale = null;
        if ($isAccounting && isset($_GET['exclude_sale'])) {
            $excludedSale = query('SELECT document_number FROM pos_sales WHERE id = ?',
                array(pos_sale_id(array('id' => $_GET['exclude_sale']))))->fields['document_number'] ?? null;
        }
        $stock = inventory_stock_view($_GET['unit'] ?? '', $_GET['date'] ?? date('Y-m-d'), $excludedSale,
            ($_GET['posting'] ?? '') === '1');
        if ($isAccounting && ($_GET['manage'] ?? '') === '1') {
            $stock['items'] = query('SELECT sku, name, unit FROM items ORDER BY name, sku')->GetArray();
        }
        json_reply(200, $stock);
    }
    if (($_GET['items_only'] ?? '') === '1') json_reply(200, array('items' => pos_sale_items()));
    if (isset($_GET['id'])) {
        $id = pos_sale_id($_GET);
        $sale = null;
        db_transaction(function () use ($id, &$sale) {
            $sale = pos_sale_record($id);
        });
        if (!$sale) json_reply(404, array('error' => 'Penjualan tidak ditemukan.'));
        unset($sale['journal_id']);
        json_reply(200, $sale);
    }
    $today = date('Y-m-d');
    $date = $_GET['date'] ?? $today;
    $start = $_GET['date_from'] ?? $date;
    $end = $_GET['date_to'] ?? $date;
    if (($_GET['export'] ?? '') === 'xlsx') {
        pos_validate_history_range($start, $end);
        require dirname(__DIR__) . '/config/pos-export.php';
        $path = pos_export_workbook($start, $end);
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="Riwayat-POS-' . $start . '-sampai-' . $end . '.xlsx"');
            readfile($path);
        } finally {
            unlink($path);
        }
        exit;
    }
    $result = pos_history($start, $end, $_GET['page'] ?? '1', $_GET['page_size'] ?? '100');
    if (($_GET['sales_only'] ?? '') === '1') json_reply(200, $result);
    $customers = array();
    foreach (query('SELECT c.code, c.name, c.category, c.pkp_status, c.credit_allowed,
        GREATEST(c.credit_limit - COALESCE(r.open_amount, 0.00), 0) AS available_credit
        FROM customers c LEFT JOIN (SELECT customer_code, SUM(open_amount) AS open_amount
            FROM pos_receivables GROUP BY customer_code) r ON r.customer_code = c.code ORDER BY c.code') as $row) {
        $customers[] = $row;
    }
    json_reply(200, $result + array('today' => $today, 'rate' => po_ppn_rate(), 'customers' => $customers, 'units' => business_unit_options(),
        'bill_statuses' => pos_initial_bill_statuses(), 'can_settle' => $canSettle, 'can_manage_stock' => $isAccounting,
        'can_edit_sales' => $isAccounting, 'can_open_journal' => module_allows($user, 'jurnal', $modules),
        'coa_accounts' => $isAccounting ? query('SELECT code, name FROM coa_accounts ORDER BY code')->GetArray() : array(),
        'bill_accounts' => po_payment_accounts(), 'items' => pos_sale_items(),
        'qris_intermediary_accounts' => $canSettle ? qris_intermediary_accounts() : array()));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (UnexpectedValueException $error) {
    json_reply(403, array('error' => $error->getMessage()));
} catch (Exception $error) {
    error_log('SIAK-KOP POS: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data POS sementara tidak tersedia.'));
}
