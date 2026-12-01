<?php
require dirname(__DIR__) . '/config/bootstrap.php';
web_session();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    json_reply(405, array('error' => 'Metode tidak didukung.'));
}
try {
    $user = current_user();
    if (!$user) {
        json_reply(401, array('error' => 'Sesi berakhir. Silakan masuk kembali.'));
    }
    session_write_close();
    $modules = require dirname(__DIR__) . '/config/modules.php';
    $key = isset($_GET['module']) ? $_GET['module'] : '';
    if ($key === '') {
        foreach ($modules as $id => $item) {
            if (module_allows($user, $id, $modules)) {
                $key = $id;
                break;
            }
        }
    }
    if (!is_string($key) || !isset($modules[$key])) {
        json_reply(404, array('error' => 'Modul tidak ditemukan.'));
    }
    $module = $modules[$key];
    if (!module_allows($user, $key, $modules)) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke modul ini.'));
    }
    $data = array('id' => $key, 'title' => $module[0], 'description' => $module[2], 'icon' => $module[1], 'sections' => array());
    foreach ($module[4] as $label => $allowed) {
        if (master_allows($user, $modules, $label)) {
            $data['sections'][] = $label;
        }
    }
    if ($key === 'dashboard') {
        $year = query("SELECT setting_value FROM app_settings WHERE setting_key = 'book_year'")->fields;
        $data['bookYear'] = $year ? $year['setting_value'] : null;
        $data['links'] = array();
        foreach ($modules as $id => $item) {
            if ($id !== 'dashboard' && module_allows($user, $id, $modules)) {
                $data['links'][] = array('id' => $id, 'title' => $item[0], 'description' => $item[2], 'icon' => $item[1]);
            }
        }
    }
    json_reply(200, array('data' => $data));
} catch (Exception $error) {
    json_reply(503, array('error' => 'Layanan sementara tidak tersedia.'));
}
