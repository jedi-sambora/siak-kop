<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/members.php';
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
    if (!master_allows($user, $modules, 'Anggota')) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Master Anggota.'));
    }
    if ($method === 'POST') {
        if (!csrf_valid()) {
            json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        }
        $resource = isset($_POST['resource']) ? $_POST['resource'] : '';
        if ($resource !== 'member' && $resource !== 'status') {
            json_reply(422, array('error' => 'Jenis data anggota tidak valid.'));
        }
        $row = member_validate($_POST, $resource);
        $revision = isset($_POST['revision']) && is_string($_POST['revision']) ? $_POST['revision'] : '';
        db_transaction(function () use ($row, $resource, $revision, $user) {
            list($table, $key) = member_definition($resource);
            $existing = query('SELECT revision FROM ' . $table . ' WHERE ' . $key . ' = ? FOR UPDATE', array($row[$key]))->fields;
            if ($revision === '' && $existing) {
                throw new DomainException('Kode sudah digunakan.');
            }
            if ($revision !== '' && (!$existing || (string) $existing['revision'] !== $revision)) {
                throw new DomainException('Data telah berubah. Muat ulang sebelum menyimpan.');
            }
            if ($resource === 'member' && !query('SELECT kd_sts FROM member_statuses WHERE kd_sts = ?', array($row['kd_sts']))->fields) {
                throw new InvalidArgumentException('Pilih status yang terdaftar di Master Status Keanggotaan.');
            }
            member_save($row, $resource, (bool) $existing);
            $action = $resource === 'status' ? 'MEMBER_STATUS' : 'MEMBER';
            audit($user['id'], $action . ($existing ? '_UPDATE' : '_CREATE'), $row[$key]);
        });
        json_reply($revision === '' ? 201 : 200, array('message' => $resource === 'status' ? 'Status keanggotaan tersimpan.' : 'Data anggota tersimpan.'));
    }

    session_write_close();
    $members = array();
    foreach (query('SELECT code, name, department, kd_sts, loan_limit, revision FROM members ORDER BY code') as $row) {
        $members[] = $row;
    }
    $statuses = array();
    foreach (query('SELECT kd_sts, nm_sts, revision FROM member_statuses ORDER BY nm_sts') as $row) {
        $statuses[] = $row;
    }
    json_reply(200, array('members' => $members, 'statuses' => $statuses));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    if ((int) $error->getCode() === 1062) {
        json_reply(409, array('error' => 'Kode atau nama status sudah digunakan.'));
    }
    error_log('SIAK-KOP Anggota: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data anggota sementara tidak tersedia.'));
}
