<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/goods-receipts.php';
require dirname(__DIR__) . '/config/supplier-invoices.php';
require dirname(__DIR__) . '/config/supplier-payments.php';

// Keep ADOdb preparation diagnostics out of JSON responses.
$ADODB_OUTP = static function () {
    error_log('SIAK-KOP Pembelian: ADOdb melaporkan kesalahan database.');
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
    if (!isset($modules['pembelian']) || !module_allows($user, 'pembelian', $modules)) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Pembelian Toko.'));
    }
    if ($method === 'POST') {
        if (!csrf_valid()) json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        $action = $_POST['action'] ?? 'save';
        if ($action === 'cancel') {
            $number = po_cancel($_POST, $user);
            json_reply(200, array('message' => 'PO ' . $number . ' dibatalkan.'));
        }
        if ($action === 'receive') {
            $number = po_receive($_POST, $user);
            json_reply(201, array('message' => 'BAPB ' . $number . ' tersimpan. Stok dan jurnal penerimaan tercatat.'));
        }
        if ($action === 'invoice') {
            $number = po_post_invoice($_POST, $user);
            json_reply(201, array('message' => 'Invoice ' . $number . ' tersimpan dan jurnal tercatat.'));
        }
        if ($action === 'pay') {
            $number = po_post_payment($_POST, $user);
            json_reply(201, array('message' => 'Dokumen pelunasan ' . $number . ' tersimpan.'));
        }
        if ($action !== 'save') throw new InvalidArgumentException('Aksi PO tidak valid.');
        $po = po_validate($_POST);
        $number = po_save($po, $user['id']);
        json_reply($po['id'] === '' ? 201 : 200, array('message' => 'PO ' . $number . ' tersimpan.'));
    }
    session_write_close();
    if (isset($_GET['id'])) {
        $id = $_GET['id'];
        if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $id)) {
            throw new InvalidArgumentException('Nomor internal PO tidak valid.');
        }
        $order = null;
        db_transaction(function () use ($id, &$order) {
            $order = query('SELECT CAST(p.id AS CHAR) AS id, p.document_number, p.document_date, p.supplier_code, p.supplier_name,
                p.unit_code, p.notes, p.status, p.revision, p.dpp, p.pkp_status, p.ppn_percent, s.payment_days
                FROM purchase_orders p JOIN suppliers s ON s.code = p.supplier_code WHERE p.id = ?', array($id))->fields;
            if (!$order) return;
            $order['lines'] = array();
            foreach (query("SELECT l.sku, l.item_name, l.unit_code, l.quantity, l.unit_price,
                COALESCE(m.quantity, 0.000) AS received_quantity, COALESCE(m.dpp, 0.00) AS received_dpp,
                COALESCE(-rt.quantity, 0.000) AS returned_quantity
                FROM purchase_order_lines l LEFT JOIN goods_receipts r ON r.order_id = l.order_id
                LEFT JOIN inventory_movements m ON m.source_type = 'BAPB' AND m.source_number = r.document_number
                    AND m.source_line = l.line_number
                LEFT JOIN supplier_invoices i ON i.order_id = l.order_id
                LEFT JOIN inventory_movements rt ON rt.source_type = 'PO_RETURN' AND rt.source_number = i.document_number
                    AND rt.source_line = l.line_number
                WHERE l.order_id = ? ORDER BY l.line_number", array($id)) as $row) {
                $order['lines'][] = $row;
            }
            $order['receipt'] = $order['status'] === 'DRAFT_PO' || $order['status'] === 'CANCELLED' ? null : po_receipt($id);
            $order['invoice'] = in_array($order['status'], array('INVOICED', 'PAID'), true) ? po_invoice($id) : null;
            $order['payment'] = $order['status'] === 'PAID' ? po_payment($id) : null;
        });
        if (!$order) json_reply(404, array('error' => 'PO tidak ditemukan.'));
        json_reply(200, $order);
    }
    $result = po_list($_GET);
    $result['can_cancel'] = po_can_cancel($user);
    $result['can_receive'] = po_can_receive($user);
    $result['can_invoice'] = po_can_invoice($user);
    $result['can_pay'] = po_can_pay($user);
    if (($_GET['list_only'] ?? '') === '1') json_reply(200, $result);
    $suppliers = $items = array();
    foreach (query('SELECT code, name, pkp_status FROM suppliers ORDER BY name, code') as $row) {
        $suppliers[] = $row;
    }
    foreach (query('SELECT i.sku, i.name AS item_name, u.code AS unit_code
        FROM items i JOIN item_units u ON u.code = i.unit WHERE i.active = 1 ORDER BY i.sku') as $row) {
        $items[] = $row;
    }
    $directReceiptsReady = $result['can_receive'] && (int) query("SELECT COUNT(*) AS total FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('direct_goods_receipts', 'direct_goods_receipt_lines')")->fields['total'] === 2;
    json_reply(200, $result + array('suppliers' => $suppliers, 'items' => $items, 'units' => business_unit_options(),
        'can_receive_without_po' => $directReceiptsReady,
        'invoice_accounts' => $result['can_invoice'] ? query('SELECT code, name FROM coa_accounts ORDER BY code')->GetArray() : array(),
        'payment_accounts' => $result['can_pay'] ? po_payment_accounts() : array(),
        'ppn_rate' => po_ppn_rate(), 'today' => date('Y-m-d')));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (UnexpectedValueException $error) {
    json_reply(403, array('error' => $error->getMessage()));
} catch (Exception $error) {
    if ((int) $error->getCode() === 1062) json_reply(409, array('error' => 'Nomor dokumen atau invoice sudah digunakan.'));
    error_log('SIAK-KOP Pembelian: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data PO sementara tidak tersedia.'));
}
