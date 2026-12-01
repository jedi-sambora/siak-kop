CREATE TABLE IF NOT EXISTS customers (
    code VARCHAR(32) PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    category ENUM('UMUM', 'KARYAWAN', 'KORPORASI') NOT NULL,
    pkp_status ENUM('PKP', 'NON-PKP') NOT NULL,
    npwp VARCHAR(32) NOT NULL,
    credit_limit DECIMAL(14,2) UNSIGNED NOT NULL,
    payment_days SMALLINT UNSIGNED NOT NULL,
    credit_allowed TINYINT UNSIGNED NOT NULL,
    member_code VARCHAR(32) NULL UNIQUE,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (member_code) REFERENCES members(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO customers (code, name, category, pkp_status, npwp, credit_limit, payment_days, credit_allowed)
VALUES ('CUST-000', 'Pelanggan Umum', 'UMUM', 'NON-PKP', '', 0, 0, 0)
ON DUPLICATE KEY UPDATE code = customers.code;
