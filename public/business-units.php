<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/business-units.php';

$ADODB_OUTP = static function () {
    error_log('SIAK-KOP Master Unit Usaha: ADOdb melaporkan kesalahan database.');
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
    if (!master_allows($user, $modules, 'Unit Usaha')) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Master Unit Usaha.'));
    }
    if ($method === 'POST' && !csrf_valid()) {
        json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
    }
    session_write_close();
    if ($method === 'POST') {
        business_unit_save($_POST, $user['id']);
        json_reply(200, array('message' => 'Unit usaha tersimpan.'));
    }
    json_reply(200, array('units' => business_unit_options()));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    error_log('SIAK-KOP Master Unit Usaha: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data unit usaha sementara tidak tersedia.'));
}
