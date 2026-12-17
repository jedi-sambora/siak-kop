<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/supplier.php';
web_session();

$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    json_reply(405, array('error' => 'Metode tidak didukung.'));
}

try {
    $user = current_user();
    if (!$user) {
        json_reply(401, array('error' => 'Sesi berakhir. Silakan masuk kembali.'));
    }
    $modules = require dirname(__DIR__) . '/config/modules.php';
    if (!master_allows($user, $modules, 'Supplier')) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Master Supplier.'));
    }
    if ($method === 'POST') {
        if (!csrf_valid()) {
            json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        }
        $row = supplier_validate($_POST);
        $revision = isset($_POST['revision']) && is_string($_POST['revision']) ? $_POST['revision'] : '';
        db_transaction(function () use ($row, $revision, $user) {
            $existing = query('SELECT revision FROM suppliers WHERE code = ? FOR UPDATE', array($row['code']))->fields;
            if ($revision === '' && $existing) {
                throw new DomainException('Kode supplier sudah digunakan.');
            }
            if ($revision !== '' && (!$existing || (string) $existing['revision'] !== $revision)) {
                throw new DomainException('Data supplier telah berubah. Muat ulang data sebelum menyimpan.');
            }
            supplier_save($row, (bool) $existing);
            audit($user['id'], $existing ? 'SUPPLIER_UPDATE' : 'SUPPLIER_CREATE', $row['code']);
        });
        json_reply($revision === '' ? 201 : 200, array('message' => 'Data supplier tersimpan.'));
    }

    session_write_close();
    $rate = query("SELECT setting_value FROM app_settings WHERE setting_key = 'ppn_percent'")->fields;
    if (!$rate || !is_numeric($rate['setting_value']) || (float) $rate['setting_value'] < 0 || (float) $rate['setting_value'] > 100) {
        throw new RuntimeException('Tarif PPN belum diatur.');
    }
    $rows = array();
    foreach (query("SELECT s.code, s.name, s.npwp, s.pkp_status, s.payment_days, s.address, s.contact, s.revision,
        COALESCE(ap.total, 0.00) AS payable_open
        FROM suppliers s LEFT JOIN (
            SELECT i.supplier_code, SUM(COALESCE(i.supplier_total, i.total)) AS total FROM supplier_invoices i
            JOIN purchase_orders p ON p.id = i.order_id WHERE p.status = 'INVOICED' GROUP BY i.supplier_code
        ) ap ON ap.supplier_code = s.code ORDER BY s.code") as $row) {
        $row['ppn_percent'] = $row['pkp_status'] === 'PKP' ? $rate['setting_value'] : '0';
        $rows[] = $row;
    }
    json_reply(200, array('rows' => $rows, 'ppn_percent' => $rate['setting_value']));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    if ((int) $error->getCode() === 1062) {
        json_reply(409, array('error' => 'Kode supplier sudah digunakan.'));
    }
    error_log('SIAK-KOP Supplier: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data supplier sementara tidak tersedia.'));
}
