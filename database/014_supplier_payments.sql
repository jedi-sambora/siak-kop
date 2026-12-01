CREATE TABLE IF NOT EXISTS supplier_payments (
    order_id BIGINT UNSIGNED PRIMARY KEY,
    document_number VARCHAR(32) NOT NULL UNIQUE,
    payment_date DATE NOT NULL,
    account_code VARCHAR(6) NULL,
    amount DECIMAL(20,2) NOT NULL,
    payment_reference VARCHAR(80) NOT NULL,
    journal_id BIGINT UNSIGNED NULL UNIQUE,
    recorded_by INT UNSIGNED NOT NULL,
    FOREIGN KEY (order_id) REFERENCES supplier_invoices(order_id),
    FOREIGN KEY (account_code) REFERENCES coa_accounts(code),
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (recorded_by) REFERENCES `user`(id_user),
    CHECK ((amount > 0 AND account_code IS NOT NULL AND journal_id IS NOT NULL)
        OR (amount = 0 AND account_code IS NULL AND journal_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
