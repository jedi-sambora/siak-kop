<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/config/go-live-reset.php';

web_session();
$resetEnabled = setting_env('SIAK_GO_LIVE_RESET_DB') !== '';
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, array('GET', 'HEAD', 'POST'), true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

$target = $counts = array();
$message = '';
$success = false;
try {
    $user = current_user();
    if (!$user) {
        header('Location: login.php', true, 303);
        exit;
    }
    if (!go_live_reset_allowed($user)) {
        http_response_code(403);
        exit('Anda tidak memiliki hak akses reset transaksi.');
    }
    if ($method === 'POST' && (!$resetEnabled || !csrf_valid())) {
        http_response_code(403);
        exit($resetEnabled ? 'Sesi formulir tidak valid. Buka ulang halaman reset transaksi.'
            : 'Penghapusan transaksi sedang nonaktif.');
    }
    if ($resetEnabled) {
        $target = go_live_reset_target();
        $filters = go_live_reset_filters();
        go_live_reset_check_schema($filters);
        $counts = go_live_reset_counts($filters);
    }

    if ($method === 'POST') {
        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['confirmation'] ?? '';
        if ($confirmation !== 'HAPUS_TRANSAKSI' || ($_POST['backup_ready'] ?? '') !== '1') {
            throw new DomainException('Konfirmasi backup dan ketik HAPUS_TRANSAKSI untuk melanjutkan.');
        }
        $row = query('SELECT password_hash FROM `user` WHERE id_user = ?', array($user['id']))->fields;
        if (!$row || !is_string($password) || strlen($password) > 72 || strpos($password, "\0") !== false
            || !password_verify($password, $row['password_hash'])) {
            throw new DomainException('Kata sandi akun salah.');
        }
        go_live_reset_apply($user, $target, $filters);
        $_SESSION['go_live_reset_done'] = true;
        header('Location: reset_tr.php', true, 303);
        exit;
    }
    $success = !empty($_SESSION['go_live_reset_done']);
    unset($_SESSION['go_live_reset_done']);
} catch (DomainException $error) {
    http_response_code(422);
    $message = $error->getMessage();
} catch (Exception $error) {
    http_response_code(503);
    error_log('SIAK-KOP reset transaksi: ' . $error->getMessage());
    $counts = array();
    $message = 'Reset transaksi tidak dapat diproses. Periksa konfigurasi dan log server.';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Reset Transaksi · SIAK-KOP</title>
    <link rel="icon" type="image/png" sizes="64x64" href="favicon.png">
    <link rel="stylesheet" href="app.css">
</head>
<body class="workspace menu-hidden">
    <main class="content reset-content">
        <p><a href="index.php">Kembali ke aplikasi</a></p>
        <h1>Reset Transaksi</h1>
        <?php if ($message !== ''): ?>
            <p class="error" role="alert"><?= e($message) ?></p>
        <?php elseif (!$resetEnabled): ?>
            <p>Penghapusan transaksi sedang nonaktif. Untuk mengaktifkannya saat persiapan go-live, buat backup,
                hentikan penulisan transaksi, lalu atur <code>SIAK_GO_LIVE_RESET_DB</code> pada konfigurasi PHP web.</p>
        <?php endif; ?>
        <?php if ($counts): ?>
            <p>Database <strong><?= e($target['db_name']) ?></strong> pada <?= e($target['db_host']) ?>:<?= e($target['db_port']) ?>.</p>
            <?php if ($success): ?>
                <p class="book-year" role="status">Reset selesai. Nonaktifkan akses reset sebelum membuka aplikasi.</p>
            <?php endif; ?>
            <details>
                <summary>Rincian <?= number_format(array_sum($counts), 0, ',', '.') ?> baris yang tercakup</summary>
                <table>
                    <thead><tr><th scope="col">Tabel</th><th scope="col">Baris</th></tr></thead>
                    <tbody>
                        <?php foreach ($counts as $table => $count): ?>
                            <tr><th scope="row"><?= e($table === 'audit_log' ? 'audit_log (transaksi)' : $table) ?></th>
                                <td><?= number_format($count, 0, ',', '.') ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
            <?php if (array_sum($counts) > 0): ?>
                <form method="post" class="module-panel login-form">
                    <p class="error">Tindakan ini menghapus transaksi semua tahun buku, termasuk saldo awal dan closing stok. Data master, pengguna, serta saldo awal COA dan pinjaman USP dipertahankan.</p>
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <label class="reset-checkbox"><input type="checkbox" name="backup_ready" value="1" required>
                        Backup sudah tersedia dan seluruh penulisan transaksi sudah dihentikan.</label>
                    <label for="confirmation">Ketik <code>HAPUS_TRANSAKSI</code></label>
                    <input id="confirmation" name="confirmation" autocomplete="off" spellcheck="false" required>
                    <label for="password">Kata sandi akun Anda</label>
                    <input id="password" type="password" name="password" autocomplete="current-password" required>
                    <button class="primary reset-danger" type="submit">Hapus Seluruh Transaksi</button>
                </form>
            <?php elseif (!$success): ?>
                <p>Seluruh tabel transaksi sudah kosong.</p>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
