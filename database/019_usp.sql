CREATE TABLE IF NOT EXISTS usp_transaction_types (
    code VARCHAR(24) PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    posting_rule ENUM('DEPOSIT', 'DISBURSE', 'REPAYMENT', 'INTEREST') NOT NULL,
    account_code VARCHAR(6) NOT NULL,
    active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    CHECK (active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO usp_transaction_types (code, name, posting_rule, account_code) VALUES
    ('SIMPANAN-POKOK', 'Simpanan Pokok', 'DEPOSIT', '310054'),
    ('SIMPANAN-WAJIB', 'Simpanan Wajib', 'DEPOSIT', '310055'),
    ('SIMPANAN-MANASUKA', 'Simpanan Manasuka', 'DEPOSIT', '210041'),
    ('PENCAIRAN', 'Pencairan Pinjaman', 'DISBURSE', '110014'),
    ('ANGSURAN', 'Angsuran Pinjaman', 'REPAYMENT', '110014'),
    ('BUNGA-SIMPANAN', 'Bunga Simpanan', 'INTEREST', '510074')
ON DUPLICATE KEY UPDATE code = usp_transaction_types.code;

CREATE TABLE IF NOT EXISTS usp_loan_openings (
    book_year SMALLINT UNSIGNED NOT NULL,
    member_code VARCHAR(32) NOT NULL,
    principal DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (book_year, member_code),
    FOREIGN KEY (member_code) REFERENCES members(code),
    CHECK (principal >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usp_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_number VARCHAR(32) NOT NULL UNIQUE,
    request_key CHAR(32) NOT NULL UNIQUE,
    transaction_date DATE NOT NULL,
    member_code VARCHAR(32) NOT NULL,
    member_name VARCHAR(160) NOT NULL,
    member_status VARCHAR(80) NOT NULL,
    type_code VARCHAR(24) NOT NULL,
    type_name VARCHAR(80) NOT NULL,
    posting_rule ENUM('DEPOSIT', 'DISBURSE', 'REPAYMENT', 'INTEREST') NOT NULL,
    payment_method ENUM('TUNAI', 'BANK', 'QRIS') NOT NULL,
    account_code VARCHAR(6) NOT NULL,
    principal DECIMAL(14,2) NOT NULL,
    service_amount DECIMAL(14,2) NOT NULL,
    withholding_tax DECIMAL(14,2) NOT NULL,
    net_cash DECIMAL(15,2) NOT NULL,
    description VARCHAR(200) NOT NULL,
    journal_id BIGINT UNSIGNED NOT NULL UNIQUE,
    recorded_by INT UNSIGNED NOT NULL,
    INDEX (transaction_date, id),
    INDEX (member_code, transaction_date, id),
    FOREIGN KEY (member_code) REFERENCES members(code),
    FOREIGN KEY (type_code) REFERENCES usp_transaction_types(code),
    FOREIGN KEY (account_code) REFERENCES coa_accounts(code),
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (recorded_by) REFERENCES `user`(id_user),
    CHECK (principal >= 0 AND service_amount >= 0 AND withholding_tax >= 0 AND net_cash > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
