START TRANSACTION;

INSERT INTO m_menu (kode, nm_menu, file, icon, urutan, is_active)
VALUES ('09', 'Neraca Laba Rugi', './modul/laporan_keuangan/laporan_keuangan.php', 'fa-file-text-o', 9, 1)
ON DUPLICATE KEY UPDATE
    nm_menu = VALUES(nm_menu),
    urutan = VALUES(urutan),
    is_active = VALUES(is_active);

UPDATE access_features
SET label = 'Neraca Laba Rugi'
WHERE code = 'laporan';

COMMIT;
