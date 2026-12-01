CREATE TABLE IF NOT EXISTS journal_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_type VARCHAR(24) NOT NULL,
    source_number VARCHAR(32) NOT NULL,
    journal_date DATE NOT NULL,
    description VARCHAR(200) NOT NULL,
    UNIQUE (source_type, source_number),
    INDEX (journal_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS journal_lines (
    journal_id BIGINT UNSIGNED NOT NULL,
    line_number SMALLINT UNSIGNED NOT NULL,
    account_code VARCHAR(6) NOT NULL,
    debit DECIMAL(20,2) NOT NULL DEFAULT 0,
    credit DECIMAL(20,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (journal_id, line_number),
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (account_code) REFERENCES coa_accounts(code),
    CHECK ((debit > 0 AND credit = 0) OR (debit = 0 AND credit > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS goods_receipts (
    order_id BIGINT UNSIGNED PRIMARY KEY,
    document_number VARCHAR(32) NOT NULL UNIQUE,
    receipt_date DATE NOT NULL,
    delivery_note VARCHAR(80) NOT NULL,
    dpp DECIMAL(20,2) NOT NULL,
    journal_id BIGINT UNSIGNED NOT NULL UNIQUE,
    received_by INT UNSIGNED NOT NULL,
    FOREIGN KEY (order_id) REFERENCES purchase_orders(id),
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (received_by) REFERENCES `user`(id_user),
    CHECK (dpp > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_movements (
    source_type VARCHAR(24) NOT NULL,
    source_number VARCHAR(32) NOT NULL,
    source_line SMALLINT UNSIGNED NOT NULL,
    movement_date DATE NOT NULL,
    sku VARCHAR(40) NOT NULL,
    unit_code VARCHAR(32) NOT NULL,
    quantity DECIMAL(12,3) NOT NULL,
    dpp DECIMAL(20,2) NOT NULL,
    PRIMARY KEY (source_type, source_number, source_line),
    INDEX (sku, unit_code, movement_date),
    FOREIGN KEY (sku) REFERENCES items(sku),
    FOREIGN KEY (unit_code) REFERENCES item_units(code),
    CHECK (quantity <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
