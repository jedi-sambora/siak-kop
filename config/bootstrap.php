<?php

date_default_timezone_set('Asia/Jakarta');

function setting_env($key, $default = '')
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

function db()
{
    static $connection;
    if ($connection) {
        return $connection;
    }
    if (!extension_loaded('mysqli')) {
        throw new RuntimeException('Ekstensi mysqli belum aktif.');
    }
    require_once dirname(__DIR__, 2) . '/library/adodb5/adodb.inc.php';
    $db = ADONewConnection('mysqli');
    $db->port = (int) setting_env('SIAK_DB_PORT', '3306');
    $socket = setting_env('SIAK_DB_SOCKET');
    if ($socket !== '') {
        $db->socket = $socket;
    }
    $db->setFetchMode(ADODB_FETCH_ASSOC);
    if (!$db->Connect(setting_env('SIAK_DB_HOST', 'localhost'), setting_env('SIAK_DB_USER', 'root'),
        setting_env('SIAK_DB_PASSWORD'), setting_env('SIAK_DB_NAME', 'db_siak'))) {
        throw new RuntimeException('Koneksi database gagal.');
    }
    if (!$db->Execute('SET NAMES utf8mb4')) {
        throw new RuntimeException('Pengaturan karakter database gagal.');
    }
    $connection = $db;
    return $connection;
}

function query($sql, $params = false)
{
    $db = db();
    $result = $db->Execute($sql, $params);
    if ($result === false) {
        throw new RuntimeException('Operasi database gagal.');
    }
    return $result;
}

function audit($userId, $action, $reference)
{
    query('INSERT INTO audit_log (user_id, action_code, reference_id) VALUES (?, ?, ?)', array($userId, $action, $reference));
}

function db_transaction($operation)
{
    $db = db();
    $db->StartTrans();
    try {
        $operation();
    } catch (Exception $error) {
        $db->FailTrans();
        $db->CompleteTrans();
        throw $error;
    }
    if (!$db->CompleteTrans()) {
        throw new RuntimeException('Transaksi database gagal.');
    }
}

function next_document_number($series, $year, $month = null)
{
    if (!preg_match('/\A[A-Z][A-Z0-9-]{0,15}\z/', $series) || !preg_match('/\A[0-9]{4}\z/', (string) $year)) {
        throw new InvalidArgumentException('Seri atau tahun dokumen tidak valid.');
    }
    if ($month !== null && (strlen($series) > 13 || !preg_match('/\A(?:0[1-9]|1[0-2])\z/', $month))) {
        throw new InvalidArgumentException('Seri atau bulan dokumen tidak valid.');
    }
    $sequence = $month === null ? $series : $series . ':' . $month;
    query('INSERT INTO document_sequences (series, book_year, current_value)
        VALUES (?, ?, LAST_INSERT_ID(1))
        ON DUPLICATE KEY UPDATE current_value = LAST_INSERT_ID(current_value + 1)', array($sequence, $year));
    $number = query('SELECT LAST_INSERT_ID() AS number')->fields['number'];
    if ($month !== null) {
        if ((int) $number > 9999) {
            throw new DomainException('Nomor dokumen untuk bulan ini sudah mencapai 9999.');
        }
        return sprintf('%s-%04d%s-%04d', $series, $year, $month, $number);
    }
    return sprintf('%s-%04d-%05d', $series, $year, $number);
}

function web_session()
{
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $https = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
    session_name('SIAKKOP');
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params(array('path' => $path, 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax'));
    } else {
        session_set_cookie_params(0, $path, '', $https, true);
    }
    session_start();
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(function_exists('random_bytes') ? random_bytes(32) : openssl_random_pseudo_bytes(32));
    }
}

function csrf_valid()
{
    return isset($_POST['csrf']) && is_string($_POST['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

function current_user()
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $row = user_identity($_SESSION['user_id']);
    if (!$row || !$row['active']) {
        unset($_SESSION['user_id']);
        return null;
    }
    return $row;
}

function access_schema_ready()
{
    static $ready;
    if ($ready === null) {
        $ready = (int) query("SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = DATABASE()
            AND table_name IN ('access_features', 'role_feature_access', 'user_access_profiles', 'user_feature_access')")->fields['total'] === 4
            && (bool) query("SELECT setting_key FROM app_settings WHERE setting_key = 'user_access_ready' AND setting_value = '1'")->fields;
    }
    return $ready;
}

function user_identity($id)
{
    $ready = access_schema_ready();
    $profile = $ready ? 'COALESCE(p.active, 1)' : '1';
    $join = $ready ? ' LEFT JOIN user_access_profiles p ON p.user_id = u.id_user' : '';
    $row = query('SELECT u.id_user AS id, u.username, u.nama_user AS display_name, u.role, ' . $profile . ' AS active
        FROM `user` u' . $join . ' WHERE u.id_user = ?', array($id))->fields;
    if (!$row) return null;
    $role = strtoupper(trim($row['role']));
    $role = $role === 'ADMIN' ? 'ACCOUNTING' : $role;
    $roles = role_labels();
    $row['role_code'] = isset($roles[$role]) ? $role : 'OPERATOR';
    $row['role_label'] = $roles[$row['role_code']];
    $row['access'] = $ready ? feature_access($id, $row['role_code']) : null;
    return $row;
}

function feature_access($id, $role)
{
    $access = array();
    foreach (query('SELECT f.code, COALESCE(u.allowed, r.feature_code IS NOT NULL) AS allowed
        FROM access_features f
        LEFT JOIN role_feature_access r ON r.feature_code = f.code AND r.role_code = ?
        LEFT JOIN user_feature_access u ON u.feature_code = f.code AND u.user_id = ?', array($role, $id)) as $row) {
        $access[$row['code']] = (bool) $row['allowed'];
    }
    return $access;
}

function feature_allows($user, $code, $legacyRoles = null)
{
    if ($user['access'] !== null) return !empty($user['access'][$code]);
    return $legacyRoles !== null && role_allows($user['role_code'], $legacyRoles);
}

function master_allows($user, $modules, $section)
{
    return isset($modules['master'][4][$section])
        && feature_allows($user, 'master.' . str_replace(' ', '_', strtolower($section)), $modules['master'][4][$section]);
}

function module_allows($user, $id, $modules)
{
    if ($id === 'dashboard') return true;
    if ($id === 'master') {
        foreach ($modules[$id][4] as $section => $roles) {
            if (master_allows($user, $modules, $section)) return true;
        }
        return false;
    }
    if ($id === 'users') return feature_allows($user, 'users.manage');
    return feature_allows($user, $id, $modules[$id][3]);
}

function role_labels()
{
    return array(
        'ACCOUNTING' => 'Super Admin / Accounting',
        'PAJAK' => 'Admin Pajak',
        'GUDANG_TOKO' => 'Admin / Gudang Toko',
        'KASIR_TOKO' => 'Kasir Toko',
        'TELLER_USP' => 'Admin / Teller USP',
        'PENGAWAS' => 'Ketua / Pengawas',
        'OPERATOR' => 'Operator'
    );
}

function role_allows($role, $allowed)
{
    return !$allowed || in_array($role, $allowed, true);
}

function e($value)
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function json_reply($status, $data)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
