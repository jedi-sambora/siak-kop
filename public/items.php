<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/items.php';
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
    if (!master_allows($user, $modules, 'Barang')) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Master Barang.'));
    }
    if ($method === 'POST') {
        if (!csrf_valid()) {
            json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        }
        $revision = $_POST['revision'] ?? '';
        if (!is_string($revision) || ($revision !== '' && !preg_match('/\A[1-9][0-9]*\z/', $revision))) {
            throw new InvalidArgumentException('Versi data barang tidak valid.');
        }
        $resource = $_POST['resource'] ?? 'item';
        if ($resource === 'unit') {
            item_unit_save($_POST, $revision, $user['id']);
            json_reply($revision === '' ? 201 : 200, array('message' => 'Data satuan tersimpan.'));
        }
        if ($resource !== 'item') {
            throw new InvalidArgumentException('Jenis data tidak valid.');
        }
        item_save(item_validate($_POST), $revision, $user['id']);
        json_reply($revision === '' ? 201 : 200, array('message' => 'Data barang tersimpan.'));
    }
    session_write_close();
    $rows = array();
    foreach (query('SELECT i.sku, i.name, u.code AS unit, u.name AS unit_name, i.active, i.revision, i.sale_price, i.unit_cost
        FROM items i INNER JOIN item_units u ON i.unit = u.code ORDER BY i.sku') as $row) {
        $rows[] = $row;
    }
    $units = array();
    foreach (query('SELECT code, name, revision FROM item_units ORDER BY code') as $unit) {
        $units[] = $unit;
    }
    json_reply(200, array('rows' => $rows, 'units' => $units));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    if ((int) $error->getCode() === 1062) {
        json_reply(409, array('error' => 'SKU atau kode satuan sudah digunakan.'));
    }
    error_log('SIAK-KOP Barang: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data barang sementara tidak tersedia.'));
}
