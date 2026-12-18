CREATE TABLE IF NOT EXISTS purchase_returns (
    document_number VARCHAR(32) NOT NULL PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    return_date DATE NOT NULL,
    notes VARCHAR(200) NOT NULL,
    dpp DECIMAL(20,2) NOT NULL,
    journal_id BIGINT UNSIGNED DEFAULT NULL UNIQUE,
    recorded_by INT UNSIGNED NOT NULL,
    FOREIGN KEY (order_id) REFERENCES goods_receipts(order_id),
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (recorded_by) REFERENCES `user`(id_user),
    CHECK (dpp >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
