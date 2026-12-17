<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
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
    if (!master_allows($user, $modules, 'COA')) {
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke COA.'));
    }
    $year = coa_book_year();
    if ($method === 'POST') {
        if (!csrf_valid()) {
            json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
        }
        if (!isset($_POST['year']) || $_POST['year'] !== (string) $year) {
            json_reply(409, array('error' => 'Tahun buku berubah. Muat ulang data COA.'));
        }
        $row = coa_validate($_POST);
        $version = isset($_POST['version']) && is_string($_POST['version']) ? $_POST['version'] : '';
        db_transaction(function () use ($row, $year, $version, $user) {
            $existing = coa_row($row['code'], $year, true);
            if ($version === '' && $existing) {
                throw new DomainException('Kode COA sudah digunakan.');
            }
            if ($version !== '' && (!$existing || !hash_equals(coa_version($existing), $version))) {
                throw new DomainException('Akun telah berubah. Muat ulang data sebelum menyimpan.');
            }
            coa_write($row, $year, (bool) $existing);
            audit($user['id'], $existing ? 'COA_UPDATE' : 'COA_CREATE', $year . ':' . $row['code']);
        });
        json_reply($version === '' ? 201 : 200, array('message' => 'COA dan saldo draf tersimpan.'));
    }
    session_write_close();
    $rows = array();
    $export = isset($_GET['export']) && $_GET['export'] === 'xlsx';
    foreach (query('SELECT a.code, a.name, a.category, a.subcategory, a.default_unit, a.normal_side,
        COALESCE(b.debit, 0.00) AS debit, COALESCE(b.credit, 0.00) AS credit
        FROM coa_accounts a LEFT JOIN coa_opening_balances b ON b.account_code = a.code AND b.book_year = ?
        ORDER BY a.code', array($year)) as $row) {
        if (!$export) {
            $row['version'] = coa_version($row);
        }
        $rows[] = $row;
    }
    if ($export) {
        require dirname(__DIR__) . '/config/coa-export.php';
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi ZIP belum aktif.');
        }
        $path = coa_export_workbook($rows, $year);
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="COA-Saldo-Awal-Draf-' . $year . '.xlsx"');
            readfile($path);
        } finally {
            unlink($path);
        }
        exit;
    }
    json_reply(200, array('year' => $year, 'rows' => $rows, 'totals' => coa_totals($year), 'units' => business_unit_options()));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    if ((int) $error->getCode() === 1062) {
        json_reply(409, array('error' => 'Kode COA sudah digunakan.'));
    }
    error_log('SIAK-KOP COA: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data COA sementara tidak tersedia.'));
}
