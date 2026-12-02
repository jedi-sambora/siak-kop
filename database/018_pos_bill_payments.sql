CREATE TABLE IF NOT EXISTS pos_bill_payments (
    sale_id BIGINT UNSIGNED PRIMARY KEY,
    document_number VARCHAR(32) NOT NULL UNIQUE,
    action_type ENUM('RECEIVE_AR', 'SETTLE_QRIS') NOT NULL,
    payment_date DATE NOT NULL,
    account_code VARCHAR(6) NOT NULL,
    gross DECIMAL(20,2) NOT NULL,
    fee DECIMAL(20,2) NOT NULL,
    net DECIMAL(20,2) NOT NULL,
    payment_reference VARCHAR(80) NOT NULL,
    journal_id BIGINT UNSIGNED NOT NULL UNIQUE,
    recorded_by INT UNSIGNED NOT NULL,
    FOREIGN KEY (sale_id) REFERENCES pos_sales(id),
    FOREIGN KEY (account_code) REFERENCES coa_accounts(code),
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (recorded_by) REFERENCES `user`(id_user),
    CHECK (gross = net + fee AND net > 0 AND fee >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
