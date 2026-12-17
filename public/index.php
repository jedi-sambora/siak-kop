<?php
require dirname(__DIR__) . '/config/bootstrap.php';
web_session();
try {
    $user = current_user();
    if ($user) {
        $modules = require dirname(__DIR__) . '/config/modules.php';
    }
} catch (Exception $error) {
    http_response_code(503);
    exit('Layanan SIAK-KOP sedang tidak tersedia.');
}
if (!$user) {
    header('Location: login.php', true, 303);
    exit;
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>SIAK-KOP</title>
    <link rel="icon" type="image/png" sizes="64x64" href="favicon.png">
    <link rel="stylesheet" href="asset.php/fa/css/all.min.css">
    <?php if (feature_allows($user, 'users.manage')
        || (isset($modules['pembelian']) && module_allows($user, 'pembelian', $modules))
        || (isset($modules['pos']) && module_allows($user, 'pos', $modules))
        || (isset($modules['usp']) && module_allows($user, 'usp', $modules))
        || (isset($modules['jurnal']) && module_allows($user, 'jurnal', $modules))
        || (isset($modules['neraca-saldo']) && module_allows($user, 'neraca-saldo', $modules))
        || (isset($modules['laporan']) && module_allows($user, 'laporan', $modules))
        || (isset($modules['aging']) && module_allows($user, 'aging', $modules))): ?>
        <link rel="stylesheet" href="asset.php/kendo/styles/kendo.common.min.css">
        <link rel="stylesheet" href="asset.php/kendo/styles/kendo.default.min.css">
    <?php endif; ?>
    <link rel="stylesheet" href="app.css?v=<?= (int) filemtime(__DIR__ . '/app.css') ?>">
    <script src="master-pagination.js?v=<?= (int) filemtime(__DIR__ . '/master-pagination.js') ?>" defer></script>
    <script src="coa.js?v=<?= (int) filemtime(__DIR__ . '/coa.js') ?>" defer></script>
    <script src="suppliers.js?v=<?= (int) filemtime(__DIR__ . '/suppliers.js') ?>" defer></script>
    <script src="members.js?v=<?= (int) filemtime(__DIR__ . '/members.js') ?>" defer></script>
    <script src="customers.js?v=<?= (int) filemtime(__DIR__ . '/customers.js') ?>" defer></script>
    <script src="items.js?v=<?= (int) filemtime(__DIR__ . '/items.js') ?>" defer></script>
    <script src="business-units.js?v=<?= (int) filemtime(__DIR__ . '/business-units.js') ?>" defer></script>
    <script src="purchase-orders.js?v=<?= (int) filemtime(__DIR__ . '/purchase-orders.js') ?>" defer></script>
    <script src="direct-goods-receipts.js?v=<?= (int) filemtime(__DIR__ . '/direct-goods-receipts.js') ?>" defer></script>
    <script src="date-picker.js?v=<?= (int) filemtime(__DIR__ . '/date-picker.js') ?>" defer></script>
    <script src="idr-input.js?v=<?= (int) filemtime(__DIR__ . '/idr-input.js') ?>" defer></script>
    <script src="pos.js?v=<?= (int) filemtime(__DIR__ . '/pos.js') ?>" defer></script>
    <script src="usp.js?v=<?= (int) filemtime(__DIR__ . '/usp.js') ?>" defer></script>
    <script src="settlement.js?v=<?= (int) filemtime(__DIR__ . '/settlement.js') ?>" defer></script>
    <script src="journal.js?v=<?= (int) filemtime(__DIR__ . '/journal.js') ?>" defer></script>
    <script src="trial-balance.js?v=<?= (int) filemtime(__DIR__ . '/trial-balance.js') ?>" defer></script>
    <script src="financial-statements.js?v=<?= (int) filemtime(__DIR__ . '/financial-statements.js') ?>" defer></script>
    <script src="aging.js?v=<?= (int) filemtime(__DIR__ . '/aging.js') ?>" defer></script>
    <script src="users.js" defer></script>
    <script src="app.js?v=<?= (int) filemtime(__DIR__ . '/app.js') ?>" defer></script>
</head>
<body class="workspace">
    <header class="topbar">
        <div class="topbar-heading">
            <button class="secondary menu-toggle" type="button" id="menu-toggle" aria-controls="module-sidebar" aria-expanded="true" hidden>
                <i class="fa-solid fa-bars" aria-hidden="true"></i> <span>Sembunyikan menu</span>
            </button>
            <div class="organization">Kopkar Domusindo Perdana</div>
        </div>
        <div class="account">
            <div><strong><?= e($user['display_name']) ?></strong><span><?= e($user['role_label']) ?></span></div>
            <form action="logout.php" method="post">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <button class="secondary" type="submit">Keluar</button>
            </form>
        </div>
    </header>
    <aside class="sidebar" id="module-sidebar">
        <a class="brand" href="index.php"><span class="brand-icon"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></span><span>SIAK-KOP</span></a>
        <nav aria-label="Modul koperasi">
            <?php foreach ($modules as $key => $module): ?>
                <?php if (module_allows($user, $key, $modules)): ?>
                    <a href="#<?= e($key) ?>" data-module="<?= e($key) ?>"><i class="fa-solid fa-<?= e($module[1]) ?>" aria-hidden="true"></i><?= e($module[0]) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer"><i class="fa-solid fa-network-wired" aria-hidden="true"></i> Intranet koperasi</div>
    </aside>
    <main class="content" id="content" aria-busy="true">
        <header id="module-heading">
            <h1 id="module-title">Beranda</h1>
            <p class="muted" id="module-description">Memuat halaman…</p>
        </header>
        <div id="module-body"></div>
        <dialog id="journal-preview" class="coa-dialog journal-preview-dialog" aria-labelledby="journal-preview-title">
            <h2 id="journal-preview-title">Preview Jurnal</h2>
            <p class="coa-feedback" data-preview-status role="status"></p>
            <div id="journal-preview-content"></div>
            <form method="dialog" class="coa-actions">
                <a class="secondary coa-download" data-preview-export download hidden>Simpan ke Excel</a>
                <button class="secondary">Tutup</button>
            </form>
        </dialog>
        <p id="route-status" class="sr-only" role="status"></p>
        <noscript>Aktifkan JavaScript untuk membuka modul.</noscript>
    </main>
</body>
</html>
