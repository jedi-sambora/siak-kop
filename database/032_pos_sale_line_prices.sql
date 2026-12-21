ALTER TABLE pos_sale_lines
    DROP INDEX sale_id,
    ADD UNIQUE INDEX uq_pos_sale_lines_sale_sku_price (sale_id, sku, unit_price);
