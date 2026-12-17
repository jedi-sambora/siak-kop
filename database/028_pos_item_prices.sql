ALTER TABLE items
    ADD COLUMN sale_price DECIMAL(11,2) DEFAULT NULL,
    ADD COLUMN unit_cost DECIMAL(11,2) DEFAULT NULL,
    ADD CONSTRAINT chk_items_sale_price CHECK (sale_price > 0),
    ADD CONSTRAINT chk_items_unit_cost CHECK (unit_cost >= 0);

ALTER TABLE pos_sale_lines
    ADD COLUMN unit_cost DECIMAL(11,2) DEFAULT NULL,
    ADD COLUMN cost_total DECIMAL(20,2) GENERATED ALWAYS AS (ROUND(quantity * unit_cost, 2)) STORED,
    ADD CONSTRAINT chk_pos_line_unit_cost CHECK (unit_cost >= 0);
