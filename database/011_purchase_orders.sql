CREATE TABLE IF NOT EXISTS purchase_orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_number VARCHAR(32) NOT NULL UNIQUE,
    document_date DATE NOT NULL,
    supplier_code VARCHAR(24) NOT NULL,
    supplier_name VARCHAR(160) NOT NULL,
    pkp_status VARCHAR(7) NOT NULL,
    ppn_percent DECIMAL(9,6) NOT NULL,
    notes VARCHAR(500) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'DRAFT_PO',
    dpp DECIMAL(20,2) NOT NULL DEFAULT 0,
    ppn DECIMAL(20,2) NOT NULL DEFAULT 0,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (supplier_code) REFERENCES suppliers(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_order_lines (
    order_id BIGINT UNSIGNED NOT NULL,
    line_number SMALLINT UNSIGNED NOT NULL,
    sku VARCHAR(40) NOT NULL,
    item_name VARCHAR(160) NOT NULL,
    unit_code VARCHAR(32) NOT NULL,
    quantity DECIMAL(9,3) NOT NULL,
    unit_price DECIMAL(11,2) NOT NULL,
    line_total DECIMAL(20,2) GENERATED ALWAYS AS (ROUND(quantity * unit_price, 2)) STORED,
    PRIMARY KEY (order_id, line_number),
    UNIQUE (order_id, sku),
    FOREIGN KEY (order_id) REFERENCES purchase_orders(id),
    FOREIGN KEY (sku) REFERENCES items(sku),
    FOREIGN KEY (unit_code) REFERENCES item_units(code),
    CHECK (quantity > 0),
    CHECK (unit_price > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
