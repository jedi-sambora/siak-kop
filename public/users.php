<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/user-management.php';
web_session();

$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    json_reply(405, array('error' => 'Metode tidak didukung.'));
}

try {
    $actor = current_user();
    if (!$actor) json_reply(401, array('error' => 'Sesi berakhir. Silakan masuk kembali.'));
    if (!feature_allows($actor, 'users.manage')) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses untuk mengelola pengguna.'));
    }
    if ($method === 'GET') {
        session_write_close();
        $features = array();
        foreach (query('SELECT code, label FROM access_features ORDER BY sort_order, code') as $feature) {
            $features[] = $feature;
        }
        $rows = array();
        foreach (query('SELECT u.id_user AS id, u.username, u.nama_user AS name, u.role,
            COALESCE(p.active, 1) AS active, COALESCE(p.revision, 0) AS revision
            FROM `user` u LEFT JOIN user_access_profiles p ON p.user_id = u.id_user
            WHERE p.deleted_at IS NULL ORDER BY u.username') as $row) {
            $role = strtoupper(trim($row['role']));
            unset($row['role']);
            $row['access'] = feature_access($row['id'], $role === 'ADMIN' ? 'ACCOUNTING' : $role);
            $rows[] = $row;
        }
        json_reply(200, array('users' => $rows, 'features' => $features, 'actor' => $actor['id']));
    }

    if (!csrf_valid()) json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
    $field = function ($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : ''; };
    $id = $field('id');
    $revision = $field('revision');
    if ($id !== '' && (!preg_match('/\A[1-9][0-9]{0,9}\z/', $id) || !ctype_digit($revision))) {
        throw new InvalidArgumentException('Data pengguna tidak valid.');
    }
    if ($field('action') === 'delete') {
        if ($id === '') throw new InvalidArgumentException('Pilih akun yang akan dihapus.');
        delete_user_account($actor['id'], $id, $revision);
        json_reply(200, array('message' => 'Akun pengguna dihapus.'));
    }
    $username = trim($field('username'));
    $name = trim($field('name'));
    $password = $field('password');
    $active = $field('active');
    $features = isset($_POST['features']) ? $_POST['features'] : array();
    if (!preg_match('/\A[a-zA-Z0-9._-]{3,64}\z/', $username)
        || !preg_match('/\A[^\p{C}]{1,120}\z/u', $name)
        || !in_array($active, array('0', '1'), true) || !is_array($features)) {
        throw new InvalidArgumentException('Periksa nama pengguna, nama lengkap, dan status akun.');
    }
    if (($id === '' || $password !== '') && (strlen($password) > 72 || strpos($password, "\0") !== false
        || !preg_match('/\A(?=.*[A-Za-z])(?=.*[0-9]).{6,}\z/u', $password))) {
        throw new InvalidArgumentException('Kata sandi harus berisi minimal 6 karakter dengan huruf dan angka (maksimal 72 byte).');
    }
    $hash = $password === '' ? null : password_hash($password, PASSWORD_DEFAULT);

    db_transaction(function () use ($actor, $id, $revision, $username, $name, $hash, $active, $features) {
        $current = lock_user_administration($actor['id']);
        $catalog = $current['access'];
        foreach ($features as $feature) {
            if (!is_string($feature) || !array_key_exists($feature, $catalog)) {
                throw new InvalidArgumentException('Hak akses tidak dikenal.');
            }
        }
        $self = $id === (string) $actor['id'];
        $account = $id;
        if ($id !== '') lock_user_revision($id, $revision);
        $duplicate = query('SELECT id_user FROM `user` WHERE username = ? FOR UPDATE', array($username))->fields;
        if ($duplicate && (string) $duplicate['id_user'] !== $id) {
            throw new DomainException('Nama pengguna sudah digunakan.');
        }
        if ($id === '') {
            query("INSERT INTO `user` (username, nama_user, password_hash, role) VALUES (?, ?, ?, 'OPERATOR')",
                array($username, $name, $hash));
            $account = db()->Insert_ID();
        } else {
            query('UPDATE `user` SET username = ?, nama_user = ?, password_hash = COALESCE(?, password_hash)
                WHERE id_user = ?', array($username, $name, $hash, $id));
        }
        $accountActive = $self ? 1 : (int) $active;
        query('INSERT INTO user_access_profiles (user_id, active) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE active = ?, revision = revision + 1', array($account, $accountActive, $accountActive));
        if (!$self) {
            foreach (array_keys($catalog) as $code) {
                $allowed = (int) in_array($code, $features, true);
                query('INSERT INTO user_feature_access (user_id, feature_code, allowed) VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE allowed = ?', array($account, $code, $allowed, $allowed));
            }
        }
        audit($actor['id'], $id === '' ? 'USER_CREATE' : 'USER_UPDATE', (string) $account);
    });
    json_reply($id === '' ? 201 : 200, array('message' => 'Data pengguna tersimpan.'));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (UnexpectedValueException $error) {
    json_reply(403, array('error' => $error->getMessage()));
} catch (Exception $error) {
    if ((int) $error->getCode() === 1062) json_reply(409, array('error' => 'Nama pengguna sudah digunakan.'));
    error_log('SIAK-KOP Pengguna: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data pengguna sementara tidak tersedia.'));
}
