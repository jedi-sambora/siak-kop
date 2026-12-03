CREATE TABLE IF NOT EXISTS usp_qris_settlements (
    transaction_id BIGINT UNSIGNED PRIMARY KEY,
    document_number VARCHAR(32) NOT NULL UNIQUE,
    payment_date DATE NOT NULL,
    account_code VARCHAR(6) NOT NULL,
    gross DECIMAL(20,2) NOT NULL,
    fee DECIMAL(20,2) NOT NULL,
    net DECIMAL(20,2) NOT NULL,
    payment_reference VARCHAR(80) NOT NULL,
    journal_id BIGINT UNSIGNED NOT NULL UNIQUE,
    recorded_by INT UNSIGNED NOT NULL,
    FOREIGN KEY (transaction_id) REFERENCES usp_transactions(id),
    FOREIGN KEY (account_code) REFERENCES coa_accounts(code),
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (recorded_by) REFERENCES `user`(id_user),
    CHECK (gross = net + fee AND net > 0 AND fee >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fund_transfers (
    document_number VARCHAR(32) PRIMARY KEY,
    request_key CHAR(32) NOT NULL UNIQUE,
    transfer_date DATE NOT NULL,
    from_unit ENUM('PUSAT', 'UNIT TOKO', 'UNIT USP') NOT NULL,
    from_account VARCHAR(6) NOT NULL,
    to_unit ENUM('PUSAT', 'UNIT TOKO', 'UNIT USP') NOT NULL,
    to_account VARCHAR(6) NOT NULL,
    amount DECIMAL(20,2) NOT NULL,
    description VARCHAR(200) NOT NULL,
    journal_id BIGINT UNSIGNED NOT NULL UNIQUE,
    recorded_by INT UNSIGNED NOT NULL,
    INDEX (transfer_date, document_number),
    FOREIGN KEY (from_account) REFERENCES coa_accounts(code),
    FOREIGN KEY (to_account) REFERENCES coa_accounts(code),
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (recorded_by) REFERENCES `user`(id_user),
    CHECK (amount > 0 AND from_account <> to_account)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
