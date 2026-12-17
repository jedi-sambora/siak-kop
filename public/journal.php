<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/coa.php';
require dirname(__DIR__) . '/config/purchase-orders.php';
require dirname(__DIR__) . '/config/journal.php';

$ADODB_OUTP = static function ($message) {
    error_log('SIAK-KOP Jurnal database: ' . $message);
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
    $preview = journal_text($_GET, 'module');
    $previewSources = journal_preview_sources();
    if ($preview !== '' && !isset($previewSources[$preview])) {
        throw new InvalidArgumentException('Modul preview jurnal tidak valid.');
    }
    if ($preview !== '' && $method !== 'GET') {
        header('Allow: GET');
        json_reply(405, array('error' => 'Preview jurnal hanya untuk melihat data.'));
    }
    $module = $preview === '' ? 'jurnal' : $preview;
    if (!isset($modules[$module]) || !module_allows($user, $module, $modules)) {
        if ($preview !== '') json_reply(403, array('error' => 'Anda tidak memiliki akses ke preview jurnal modul ini.'));
        json_reply(403, array('error' => 'Anda tidak memiliki akses ke Jurnal Umum & Buku Besar.'));
    }
    $allowedSources = $previewSources[$preview] ?? array();
    $canPost = $preview === '' && $user['role_code'] === 'ACCOUNTING';
    $csrf = $_SESSION['csrf'];
    if ($method === 'POST') {
        if (!$canPost) json_reply(403, array('error' => 'Hanya Accounting yang dapat membukukan jurnal manual.'));
        if (!csrf_valid()) json_reply(403, array('error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.'));
    }
    session_write_close();
    if ($method === 'POST') {
        $number = journal_manual_save($_POST, $user['id']);
        json_reply(201, array('message' => 'Jurnal ' . $number . ' dibukukan.', 'document_number' => $number));
    }
    if (isset($_GET['id'])) {
        $rows = journal_detail($_GET['id'], $allowedSources);
        if (!$rows) json_reply(404, array('error' => 'Jurnal tidak ditemukan.'));
        json_reply(200, array('rows' => $rows));
    }
    $year = coa_book_year();
    $today = date('Y-m-d');
    $selectedFilters = null;
    if (isset($_GET['ids'])) {
        $ids = journal_text($_GET, 'ids');
        if (!$allowedSources || !preg_match('/\A[1-9][0-9]{0,19}(?:,[1-9][0-9]{0,19}){0,2}\z/', $ids)) {
            throw new InvalidArgumentException('Pilih bukti jurnal yang valid untuk preview.');
        }
        $ids = array_unique(explode(',', $ids));
        $rows = journal_details($ids, $allowedSources);
        if (count(array_unique(array_column($rows, 'preview_id'))) !== count($ids)) {
            json_reply(404, array('error' => 'Jurnal transaksi tidak ditemukan.'));
        }
        if (($_GET['export'] ?? '') !== 'xlsx') json_reply(200, array('rows' => $rows));
        $selectedFilters = journal_filters(array('date_from' => $rows[0]['journal_date'],
            'date_to' => $rows[count($rows) - 1]['journal_date']), $year, $today);
        $selectedFilters['journal_ids'] = $ids;
    }
    if (($_GET['metadata'] ?? '') === '1') {
        json_reply(200, array(
            'defaults' => journal_filters(array(), $year, $today), 'year' => $year, 'today' => $today,
            'units' => business_unit_options(), 'sources' => journal_source_options($allowedSources), 'can_post' => $canPost, 'csrf' => $csrf,
            'accounts' => query('SELECT code, name FROM coa_accounts ORDER BY code')->GetArray()
        ));
    }
    $filters = $selectedFilters ?? journal_filters($_GET, $year, $today);
    if ($allowedSources) {
        if ($filters['view'] !== 'journal' || ($filters['source'] !== '' && !in_array($filters['source'], $allowedSources, true))) {
            throw new InvalidArgumentException('Pilih tipe jurnal yang tersedia pada modul ini.');
        }
        $filters['allowed_sources'] = $allowedSources;
    }
    if (($_GET['export'] ?? '') === 'xlsx') {
        require dirname(__DIR__) . '/config/journal-export.php';
        $title = $filters['view'] === 'ledger' ? 'Buku Besar' : 'Jurnal Umum';
        $path = null;
        try {
            db_transaction(function () use ($title, $filters, &$path) {
                $path = xlsx_export_workbook($title, journal_export_sheet($filters));
            });
            $filename = str_replace(' ', '-', $title) . '-' . $filters['date_from'] . '-' . $filters['date_to'] . '.xlsx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            readfile($path);
        } finally {
            if ($path !== null) unlink($path);
        }
        exit;
    }
    json_reply(200, journal_history($filters, $_GET['page'] ?? '1'));
} catch (InvalidArgumentException $error) {
    json_reply(422, array('error' => $error->getMessage()));
} catch (DomainException $error) {
    json_reply(409, array('error' => $error->getMessage()));
} catch (Exception $error) {
    error_log('SIAK-KOP Jurnal: ' . get_class($error) . ' (' . (int) $error->getCode() . ')');
    json_reply(503, array('error' => 'Data Jurnal Umum & Buku Besar sementara tidak tersedia.'));
}
