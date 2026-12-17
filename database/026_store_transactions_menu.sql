START TRANSACTION;

UPDATE m_menu SET nm_menu = 'Transaksi Toko' WHERE kode = '04';
UPDATE access_features SET label = 'Transaksi Toko' WHERE code = 'pos';

COMMIT;
