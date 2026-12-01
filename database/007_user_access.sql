CREATE TABLE IF NOT EXISTS access_features (
    code VARCHAR(40) PRIMARY KEY,
    label VARCHAR(120) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_feature_access (
    role_code VARCHAR(20) NOT NULL,
    feature_code VARCHAR(40) NOT NULL,
    PRIMARY KEY (role_code, feature_code),
    FOREIGN KEY (feature_code) REFERENCES access_features(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_access_profiles (
    user_id INT UNSIGNED PRIMARY KEY,
    active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (user_id) REFERENCES `user`(id_user) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_feature_access (
    user_id INT UNSIGNED NOT NULL,
    feature_code VARCHAR(40) NOT NULL,
    allowed TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, feature_code),
    FOREIGN KEY (user_id) REFERENCES `user`(id_user) ON DELETE CASCADE,
    FOREIGN KEY (feature_code) REFERENCES access_features(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO access_features (code, label, sort_order) VALUES
    ('master.coa', 'Master Data — COA', 10),
    ('master.supplier', 'Master Data — Supplier', 20),
    ('master.anggota', 'Master Data — Anggota', 30),
    ('master.customer', 'Master Data — Customer', 40),
    ('master.barang', 'Master Data — Barang', 50),
    ('pembelian', 'Pembelian Toko', 60), ('pos', 'Kasir POS', 70),
    ('usp', 'Simpan Pinjam', 80), ('settlement', 'QRIS & Ayat Silang', 90),
    ('jurnal', 'Jurnal & Buku Besar', 100), ('neraca-saldo', 'Neraca Saldo', 110),
    ('laporan', 'SHU & Neraca', 120), ('aging', 'Aging AR & AP', 130),
    ('users.manage', 'Kelola Pengguna dan Hak Akses', 140)
ON DUPLICATE KEY UPDATE code = access_features.code;

INSERT INTO role_feature_access (role_code, feature_code)
SELECT 'ACCOUNTING', code FROM access_features
WHERE code IN ('master.coa', 'master.supplier', 'master.anggota', 'master.customer', 'master.barang',
    'pembelian', 'pos', 'usp', 'settlement', 'jurnal', 'neraca-saldo', 'laporan', 'aging')
ON DUPLICATE KEY UPDATE feature_code = role_feature_access.feature_code;

INSERT INTO role_feature_access (role_code, feature_code) VALUES
    ('GUDANG_TOKO', 'master.supplier'), ('GUDANG_TOKO', 'master.customer'),
    ('GUDANG_TOKO', 'master.barang'), ('GUDANG_TOKO', 'pembelian'),
    ('TELLER_USP', 'master.anggota'), ('TELLER_USP', 'usp'),
    ('KASIR_TOKO', 'pembelian'), ('KASIR_TOKO', 'pos'),
    ('PAJAK', 'pembelian'), ('PAJAK', 'jurnal'),
    ('PENGAWAS', 'neraca-saldo'), ('PENGAWAS', 'laporan'), ('PENGAWAS', 'aging')
ON DUPLICATE KEY UPDATE feature_code = role_feature_access.feature_code;

INSERT INTO user_feature_access (user_id, feature_code, allowed)
SELECT u.id_user, 'users.manage', 1 FROM `user` u
WHERE UPPER(TRIM(u.role)) = 'ADMIN'
    AND NOT EXISTS (SELECT 1 FROM app_settings WHERE setting_key = 'user_access_ready' AND setting_value = '1')
ON DUPLICATE KEY UPDATE allowed = user_feature_access.allowed;

INSERT INTO app_settings (setting_key, setting_value) VALUES ('user_access_ready', '1')
ON DUPLICATE KEY UPDATE setting_value = '1';
