CREATE TABLE IF NOT EXISTS item_units (
    code VARCHAR(32) PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO item_units (code, name) VALUES
    ('PCS', 'Pieces'), ('DUS', 'Dus'), ('KG', 'Kilogram'), ('L', 'Liter'), ('PAK', 'Pak')
ON DUPLICATE KEY UPDATE code = item_units.code;

INSERT INTO item_units (code, name)
SELECT DISTINCT i.unit, i.unit FROM items i
WHERE NOT EXISTS (SELECT 1 FROM item_units u WHERE u.code = i.unit)
ON DUPLICATE KEY UPDATE code = item_units.code;

ALTER TABLE items ADD CONSTRAINT fk_items_unit FOREIGN KEY (unit) REFERENCES item_units(code);
