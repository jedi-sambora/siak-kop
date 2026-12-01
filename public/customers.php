<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/customers.php';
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
    if (!master_allows($user, $modules, 'Customer')) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Master Customer.'));
    }
    $canLinkMember = master_allows($user, $modules, 'Anggota');

    if ($method === 'POST') {
        if (!csrf_valid()) {
            json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        }
        $row = customer_validate($_POST);
        $revision = isset($_POST['revision']) && is_string($_POST['revision']) ? $_POST['revision'] : '';
        if ($row['member_code'] !== null && !$canLinkMember) {
            json_reply(403, array('error' => 'Anda tidak memiliki akses untuk mendaftarkan anggota.'));
        }
        db_transaction(function () use ($row, $revision, $user) {
            $existing = query('SELECT revision, member_code FROM customers WHERE code = ? FOR UPDATE', array($row['code']))->fields;
            if ($revision === '' && $existing) {
                throw new DomainException('Kode customer sudah digunakan.');
            }
            if ($revision !== '' && (!$existing || (string) $existing['revision'] !== $revision)) {
                throw new DomainException('Data customer telah berubah. Muat ulang sebelum menyimpan.');
            }
            if ($existing && ($row['member_code'] !== null || ($existing['member_code'] !== null && $row['category'] !== 'KARYAWAN'))) {
                throw new InvalidArgumentException('Tautan anggota dibuat saat penambahan dan customer tertaut harus berkategori Karyawan.');
            }
            if ($row['member_code'] !== null) {
                $member = query('SELECT code FROM members WHERE code = ? FOR UPDATE', array($row['member_code']))->fields;
                if (!$member) {
                    throw new InvalidArgumentException('Anggota tidak ditemukan.');
                }
                if (query('SELECT code FROM customers WHERE member_code = ? FOR UPDATE', array($row['member_code']))->fields) {
                    throw new DomainException('Anggota sudah terdaftar sebagai customer.');
                }
            }
            customer_save($row, (bool) $existing);
            audit($user['id'], $existing ? 'CUSTOMER_UPDATE' : 'CUSTOMER_CREATE', $row['code']);
        });
        json_reply($revision === '' ? 201 : 200, array('message' => 'Data customer tersimpan.'));
    }

    session_write_close();
    $rows = array();
    foreach (query('SELECT c.code, c.name, c.category, c.pkp_status, c.npwp, c.credit_limit, c.payment_days, c.credit_allowed,
        c.member_code IS NOT NULL AS linked_member, c.revision, COALESCE(r.total, 0.00) AS receivable_open
        FROM customers c LEFT JOIN (SELECT customer_code, SUM(open_amount) AS total
        FROM pos_receivables GROUP BY customer_code) r ON r.customer_code = c.code ORDER BY c.code') as $row) {
        $rows[] = $row;
    }
    $members = array();
    if ($canLinkMember) {
        foreach (query('SELECT m.code, m.name FROM members m LEFT JOIN customers c ON c.member_code = m.code
            WHERE c.code IS NULL ORDER BY m.name, m.code') as $member) {
            $members[] = $member;
        }
    }
    json_reply(200, array('rows' => $rows, 'members' => $members));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    if ((int) $error->getCode() === 1062) {
        json_reply(409, array('error' => 'Kode customer atau tautan anggota sudah digunakan.'));
    }
    error_log('SIAK-KOP Customer: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data customer sementara tidak tersedia.'));
}
