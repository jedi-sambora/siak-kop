CREATE TABLE IF NOT EXISTS direct_goods_receipts (
    document_number VARCHAR(32) PRIMARY KEY,
    request_key CHAR(32) NOT NULL,
    receipt_date DATE NOT NULL,
    supplier_code VARCHAR(24) NOT NULL,
    supplier_name VARCHAR(160) NOT NULL,
    delivery_note VARCHAR(80) NOT NULL,
    dpp DECIMAL(20,2) NOT NULL,
    journal_id BIGINT UNSIGNED NOT NULL UNIQUE,
    received_by INT UNSIGNED NOT NULL,
    UNIQUE (received_by, request_key),
    INDEX (receipt_date, document_number),
    FOREIGN KEY (supplier_code) REFERENCES suppliers(code),
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (received_by) REFERENCES `user`(id_user),
    CHECK (dpp > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS direct_goods_receipt_lines (
    document_number VARCHAR(32) NOT NULL,
    line_number SMALLINT UNSIGNED NOT NULL,
    item_name VARCHAR(160) NOT NULL,
    unit_price DECIMAL(11,2) NOT NULL,
    PRIMARY KEY (document_number, line_number),
    FOREIGN KEY (document_number) REFERENCES direct_goods_receipts(document_number),
    CHECK (unit_price > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
