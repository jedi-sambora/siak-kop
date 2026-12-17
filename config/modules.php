<?php

$modules = array(
    'dashboard' => array('Beranda', 'gauge-high', 'Ringkasan aplikasi dan akses ke modul koperasi.', array(), array()),
    'master' => array('Master Data', 'database', 'Kelola data referensi yang dipakai oleh transaksi koperasi.', array('ACCOUNTING', 'GUDANG_TOKO', 'TELLER_USP'), array(
        'COA' => array('ACCOUNTING'),
        'Supplier' => array('ACCOUNTING', 'GUDANG_TOKO'),
        'Anggota' => array('ACCOUNTING', 'TELLER_USP'),
        'Customer' => array('ACCOUNTING', 'GUDANG_TOKO'),
        'Barang' => array('ACCOUNTING', 'GUDANG_TOKO'),
        'Unit Usaha' => array('ACCOUNTING')
    )),
    'pembelian' => array('Pembelian Toko', 'cart-shopping', 'Pesanan, penerimaan, faktur, retur, dan pelunasan pemasok.', array('ACCOUNTING', 'PAJAK', 'GUDANG_TOKO', 'KASIR_TOKO'), array()),
    'pos' => array('Transaksi Toko', 'cash-register', 'Penjualan dan penerimaan piutang toko.', array('ACCOUNTING', 'KASIR_TOKO'), array()),
    'usp' => array('Simpan Pinjam', 'piggy-bank', 'Simpanan, pencairan, dan angsuran anggota.', array('ACCOUNTING', 'TELLER_USP'), array()),
    'settlement' => array('QRIS & Ayat Silang', 'money-bill-transfer', 'Pencairan QRIS dan pemindahan dana antarunit.', array('ACCOUNTING'), array()),
    'jurnal' => array('Jurnal & Buku Besar', 'book', 'Jurnal transaksi, penyesuaian, dan mutasi akun.', array('ACCOUNTING', 'PAJAK'), array()),
    'neraca-saldo' => array('Neraca Saldo', 'scale-balanced', 'Saldo awal, mutasi, dan saldo akhir tiap akun.', array('ACCOUNTING', 'PENGAWAS'), array()),
    'laporan' => array('Neraca Laba Rugi', 'chart-column', 'Laporan hasil usaha dan neraca konsolidasi.', array('ACCOUNTING', 'PENGAWAS'), array()),
    'aging' => array('Aging AR & AP', 'clock', 'Umur piutang dan utang yang masih terbuka.', array('ACCOUNTING', 'PENGAWAS'), array())
);

$menuRoutes = array(
    '01' => 'dashboard', '02' => 'master', '03' => 'pembelian', '04' => 'pos',
    '05' => 'usp', '06' => 'settlement', '07' => 'jurnal', '08' => 'neraca-saldo',
    '09' => 'laporan', '10' => 'aging'
);
$legacyIcons = array(
    'fa-bank' => 'building-columns', 'fa-exchange' => 'right-left',
    'fa-file-text-o' => 'file-lines', 'fa-clock-o' => 'clock'
);

// Menu codes select known SPA routes. The legacy file column is never executed.
$activeModules = array();
foreach (query('SELECT kode, nm_menu, icon FROM m_menu WHERE is_active = 1 ORDER BY urutan, id_menu') as $row) {
    if (!isset($menuRoutes[$row['kode']])) {
        continue;
    }
    $key = $menuRoutes[$row['kode']];
    $module = $modules[$key];
    $module[0] = $row['nm_menu'];
    $icon = trim($row['icon']);
    if (isset($legacyIcons[$icon])) {
        $module[1] = $legacyIcons[$icon];
    } elseif (preg_match('/\Afa-([a-z0-9-]+)\z/', $icon, $match)) {
        $module[1] = $match[1];
    }
    $activeModules[$key] = $module;
}
if (access_schema_ready()) {
    $activeModules['users'] = array('Kelola Pengguna', 'users-gear', 'Kelola akun dan hak akses pengguna per fitur.', array(), array());
}
return $activeModules;
