CREATE TABLE IF NOT EXISTS pos_sales (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_number VARCHAR(32) NOT NULL UNIQUE,
    request_key CHAR(32) NOT NULL UNIQUE,
    sale_date DATE NOT NULL,
    customer_code VARCHAR(32) NOT NULL,
    customer_name VARCHAR(160) NOT NULL,
    sale_type VARCHAR(12) NOT NULL,
    payment_method VARCHAR(8) NOT NULL,
    dpp DECIMAL(20,2) NOT NULL DEFAULT 0,
    ppn DECIMAL(20,2) NOT NULL DEFAULT 0,
    hpp DECIMAL(20,2) NOT NULL DEFAULT 0,
    journal_id BIGINT UNSIGNED NULL UNIQUE,
    recorded_by INT UNSIGNED NOT NULL,
    INDEX (sale_date, id),
    FOREIGN KEY (customer_code) REFERENCES customers(code),
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (recorded_by) REFERENCES `user`(id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pos_sale_lines (
    sale_id BIGINT UNSIGNED NOT NULL,
    line_number SMALLINT UNSIGNED NOT NULL,
    sku VARCHAR(40) NOT NULL,
    item_name VARCHAR(160) NOT NULL,
    unit_code VARCHAR(32) NOT NULL,
    quantity DECIMAL(9,3) NOT NULL,
    unit_price DECIMAL(11,2) NOT NULL,
    line_total DECIMAL(20,2) GENERATED ALWAYS AS (ROUND(quantity * unit_price, 2)) STORED,
    PRIMARY KEY (sale_id, line_number),
    UNIQUE (sale_id, sku),
    FOREIGN KEY (sale_id) REFERENCES pos_sales(id),
    FOREIGN KEY (sku) REFERENCES items(sku),
    FOREIGN KEY (unit_code) REFERENCES item_units(code),
    CHECK (quantity > 0 AND unit_price > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pos_receivables (
    sale_id BIGINT UNSIGNED PRIMARY KEY,
    customer_code VARCHAR(32) NOT NULL,
    due_date DATE NOT NULL,
    open_amount DECIMAL(20,2) NOT NULL,
    INDEX (customer_code),
    FOREIGN KEY (sale_id) REFERENCES pos_sales(id),
    FOREIGN KEY (customer_code) REFERENCES customers(code),
    CHECK (open_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pos_qris_queue (
    sale_id BIGINT UNSIGNED PRIMARY KEY,
    amount DECIMAL(20,2) NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'PENDING',
    FOREIGN KEY (sale_id) REFERENCES pos_sales(id),
    CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
