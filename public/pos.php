<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/goods-receipts.php';
require dirname(__DIR__) . '/config/pos.php';
require dirname(__DIR__) . '/config/pos-bills.php';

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
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Kasir POS.'));
    }
    $canSettle = isset($modules['settlement']) && module_allows($user, 'settlement', $modules);
    if ($method === 'POST') {
        if (!csrf_valid()) json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        $action = $_POST['action'] ?? 'sale';
        if ($action === 'receive_ar' || $action === 'settle_qris') {
            $number = pos_close_bill($_POST, $user['id'], $canSettle);
            json_reply(201, array('message' => 'Dokumen ' . $number . ' tersimpan. Status tagihan diperbarui.'));
        }
        if ($action !== 'sale') throw new InvalidArgumentException('Aksi POS tidak valid.');
        $number = pos_save(pos_validate($_POST), $user['id']);
        json_reply(201, array('message' => 'Penjualan ' . $number . ' tersimpan.', 'document_number' => $number));
    }
    session_write_close();
    if (isset($_GET['id'])) {
        $id = $_GET['id'];
        if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $id)) {
            throw new InvalidArgumentException('Nomor internal penjualan tidak valid.');
        }
        $sale = query('SELECT s.document_number, s.sale_date, s.customer_name, s.sale_type, s.payment_method, s.transaction_description,
            s.dpp, s.ppn, s.hpp, s.journal_id, r.due_date, r.open_amount, q.status AS qris_status, q.amount AS qris_amount
            FROM pos_sales s LEFT JOIN pos_receivables r ON r.sale_id = s.id LEFT JOIN pos_qris_queue q ON q.sale_id = s.id
            WHERE s.id = ?', array($id))->fields;
        if (!$sale) json_reply(404, array('error' => 'Penjualan tidak ditemukan.'));
        $sale['lines'] = array();
        foreach (query('SELECT sku, item_name, unit_code, quantity, unit_price, line_total FROM pos_sale_lines
            WHERE sale_id = ? ORDER BY line_number', array($id)) as $line) {
            $sale['lines'][] = $line;
        }
        $sale['journal'] = po_journal_lines($sale['journal_id']);
        $stock = query("SELECT COUNT(*) AS total, COUNT(l.sale_id) AS matched,
            -SUM(m.dpp) = (SELECT COALESCE(SUM(credit - debit), 0) FROM journal_lines
                WHERE journal_id = ? AND account_code = '110017') AS balanced
            FROM inventory_movements m LEFT JOIN pos_sale_lines l
                ON l.sale_id = ? AND l.line_number = m.source_line AND l.sku = m.sku
                AND l.unit_code = m.unit_code AND l.quantity = -m.quantity AND m.movement_date = ?
            WHERE m.source_type = 'POS' AND m.source_number = ?",
            array($sale['journal_id'], $id, $sale['sale_date'], $sale['document_number']))->fields;
        $sale['inventory_reconciled'] = count($sale['lines']) === (int) $stock['total']
            && (int) $stock['total'] === (int) $stock['matched'] && (bool) $stock['balanced'];
        $sale['bill_payment'] = pos_bill_payment($id);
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
        $path = xlsx_export_workbook('Riwayat Penjualan POS', pos_export_sheet($start, $end));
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
    $items = array();
    foreach (query('SELECT sku, name, unit FROM items WHERE active = 1 ORDER BY sku') as $row) {
        $items[] = $row;
    }
    json_reply(200, $result + array('today' => $today, 'rate' => po_ppn_rate(), 'hpp_percent' => POS_HPP_PERCENT,
        'customers' => $customers, 'items' => $items,
        'bill_statuses' => pos_initial_bill_statuses(), 'can_settle' => $canSettle, 'bill_accounts' => po_payment_accounts()));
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
