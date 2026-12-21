<?php

header("Content-Security-Policy: default-src 'none'; script-src 'self' 'unsafe-eval'; "
    . "style-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data:; sandbox allow-scripts; "
    . "frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Edit COA penjualan</title>
    <link rel="stylesheet" href="asset.php/kendo/styles/kendo.common.min.css">
    <link rel="stylesheet" href="asset.php/kendo/styles/kendo.default.min.css">
    <link rel="stylesheet" href="app.css?v=<?= (int) filemtime(__DIR__ . '/app.css') ?>">
    <script src="asset.php/kendo/js/jquery.min.js" defer></script>
    <script src="asset.php/kendo/js/kendo.web.min.js" defer></script>
    <script src="idr-input.js?v=<?= (int) filemtime(__DIR__ . '/idr-input.js') ?>" defer></script>
    <script src="pos-coa-grid.js?v=<?= (int) filemtime(__DIR__ . '/pos-coa-grid.js') ?>" defer></script>
</head>
<body class="pos-coa-grid-page">
    <section aria-label="Akun jurnal penjualan" data-coa-editor>
        <div data-coa-grid></div>
        <p role="alert"></p>
        <div class="coa-actions">
            <button type="button" class="secondary" data-coa-add>Tambah baris COA</button>
            <button type="button" class="secondary" data-coa-close>Batal</button>
            <button type="button" class="primary" data-coa-save disabled>Simpan COA</button>
        </div>
    </section>
</body>
</html>
