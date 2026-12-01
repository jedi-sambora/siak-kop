<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/goods-receipts.php';
require dirname(__DIR__) . '/config/pos.php';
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
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Kasir POS.'));
    }
    if ($method === 'POST') {
        if (!csrf_valid()) json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        $number = pos_save(pos_validate($_POST), $user['id']);
        json_reply(201, array('message' => 'Penjualan ' . $number . ' tersimpan.'));
    }
    session_write_close();
    if (isset($_GET['id'])) {
        $id = $_GET['id'];
        if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $id)) {
            throw new InvalidArgumentException('Nomor internal penjualan tidak valid.');
        }
        $sale = query('SELECT s.document_number, s.sale_date, s.customer_name, s.sale_type, s.payment_method,
            s.dpp, s.ppn, s.hpp, s.journal_id, r.due_date, r.open_amount, q.status AS qris_status
            FROM pos_sales s LEFT JOIN pos_receivables r ON r.sale_id = s.id LEFT JOIN pos_qris_queue q ON q.sale_id = s.id
            WHERE s.id = ?', array($id))->fields;
        if (!$sale) json_reply(404, array('error' => 'Penjualan tidak ditemukan.'));
        $sale['lines'] = array();
        foreach (query('SELECT sku, item_name, unit_code, quantity, unit_price, line_total FROM pos_sale_lines
            WHERE sale_id = ? ORDER BY line_number', array($id)) as $line) {
            $sale['lines'][] = $line;
        }
        $sale['journal'] = po_journal_lines($sale['journal_id']);
        unset($sale['journal_id']);
        json_reply(200, $sale);
    }
    $date = date('Y-m-d');
    $items = $customers = $sales = array();
    foreach (query('SELECT i.sku, i.name, i.unit, SUM(m.quantity) AS stock
        FROM items i JOIN inventory_movements m ON m.sku = i.sku AND m.unit_code = i.unit
        WHERE i.active = 1 GROUP BY i.sku, i.name, i.unit HAVING SUM(m.quantity) > 0 ORDER BY i.sku') as $row) {
        $items[] = $row;
    }
    foreach (query('SELECT c.code, c.name, c.category, c.pkp_status, c.credit_allowed,
        GREATEST(c.credit_limit - COALESCE(r.open_amount, 0.00), 0) AS available_credit
        FROM customers c LEFT JOIN (SELECT customer_code, SUM(open_amount) AS open_amount
            FROM pos_receivables GROUP BY customer_code) r ON r.customer_code = c.code ORDER BY c.code') as $row) {
        $customers[] = $row;
    }
    foreach (query('SELECT CAST(s.id AS CHAR) AS id, s.document_number, s.customer_name, s.sale_type, s.payment_method,
        s.dpp, s.ppn, q.status AS qris_status FROM pos_sales s LEFT JOIN pos_qris_queue q ON q.sale_id = s.id
        WHERE s.sale_date = ? ORDER BY s.id DESC LIMIT 100', array($date)) as $row) {
        $sales[] = $row;
    }
    json_reply(200, array('date' => $date, 'rate' => po_ppn_rate(), 'items' => $items, 'customers' => $customers, 'sales' => $sales));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    error_log('SIAK-KOP POS: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data POS sementara tidak tersedia.'));
}
