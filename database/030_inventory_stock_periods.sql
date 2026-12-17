ALTER TABLE inventory_movements
    ADD COLUMN business_unit_code VARCHAR(24) DEFAULT NULL AFTER unit_code,
    ADD KEY ix_inventory_business_unit_date (business_unit_code, movement_date, sku, unit_code),
    ADD KEY ix_inventory_business_unit_item (business_unit_code, sku, unit_code, movement_date),
    ADD CONSTRAINT fk_inventory_business_unit FOREIGN KEY (business_unit_code) REFERENCES business_units(code);

UPDATE inventory_movements m
JOIN journal_entries j ON j.source_number = m.source_number
    AND j.source_type = CASE m.source_type WHEN 'PO_RETURN' THEN 'PO_INVOICE' ELSE m.source_type END
SET m.business_unit_code = j.business_unit_code
WHERE m.business_unit_code IS NULL;

CREATE TABLE inventory_stock_periods (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    business_unit_code VARCHAR(24) NOT NULL,
    closed_through DATE NOT NULL,
    kind ENUM('OPENING', 'CLOSING') NOT NULL,
    recorded_by INT UNSIGNED NOT NULL,
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY (business_unit_code, closed_through),
    FOREIGN KEY (business_unit_code) REFERENCES business_units(code),
    FOREIGN KEY (recorded_by) REFERENCES `user`(id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_stock_balances (
    period_id BIGINT UNSIGNED NOT NULL,
    sku VARCHAR(40) NOT NULL,
    unit_code VARCHAR(32) NOT NULL,
    quantity DECIMAL(18,3) NOT NULL,
    PRIMARY KEY (period_id, sku, unit_code),
    FOREIGN KEY (period_id) REFERENCES inventory_stock_periods(id),
    FOREIGN KEY (sku) REFERENCES items(sku),
    FOREIGN KEY (unit_code) REFERENCES item_units(code),
    CHECK (quantity >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
