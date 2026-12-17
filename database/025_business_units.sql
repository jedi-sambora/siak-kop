CREATE TABLE IF NOT EXISTS business_units (
    code VARCHAR(24) PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO business_units (code, name) VALUES
    ('PUSAT', 'PUSAT'), ('UNIT TOKO', 'UNIT TOKO'), ('UNIT USP', 'UNIT USP')
ON DUPLICATE KEY UPDATE code = business_units.code;
INSERT INTO business_units (code, name)
SELECT DISTINCT default_unit, default_unit FROM coa_accounts
ON DUPLICATE KEY UPDATE code = business_units.code;

-- Support installations where migration 024 has not yet been applied.
SET @siak_po_unit_ddl = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'purchase_orders' AND COLUMN_NAME = 'unit_code'),
    'ALTER TABLE purchase_orders MODIFY unit_code VARCHAR(24) NOT NULL DEFAULT ''UNIT TOKO''',
    'ALTER TABLE purchase_orders ADD COLUMN unit_code VARCHAR(24) NOT NULL DEFAULT ''UNIT TOKO'''
);
PREPARE siak_po_unit FROM @siak_po_unit_ddl;
EXECUTE siak_po_unit;
DEALLOCATE PREPARE siak_po_unit;
SET @siak_po_unit_ddl = NULL;

ALTER TABLE purchase_orders ADD CONSTRAINT fk_purchase_order_business_unit FOREIGN KEY (unit_code) REFERENCES business_units(code);
ALTER TABLE coa_accounts ADD CONSTRAINT fk_coa_business_unit FOREIGN KEY (default_unit) REFERENCES business_units(code);
ALTER TABLE manual_journals MODIFY unit_code VARCHAR(24) NOT NULL,
    ADD CONSTRAINT fk_manual_journal_business_unit FOREIGN KEY (unit_code) REFERENCES business_units(code);
ALTER TABLE fund_transfers
    MODIFY from_unit VARCHAR(24) NOT NULL, MODIFY to_unit VARCHAR(24) NOT NULL,
    ADD CONSTRAINT fk_transfer_from_business_unit FOREIGN KEY (from_unit) REFERENCES business_units(code),
    ADD CONSTRAINT fk_transfer_to_business_unit FOREIGN KEY (to_unit) REFERENCES business_units(code);
ALTER TABLE journal_entries ADD COLUMN business_unit_code VARCHAR(24) DEFAULT NULL,
    ADD CONSTRAINT fk_journal_business_unit FOREIGN KEY (business_unit_code) REFERENCES business_units(code);

START TRANSACTION;
UPDATE journal_entries
SET business_unit_code = CASE
    WHEN source_type IN ('BAPB', 'PO_INVOICE', 'PO_PAYMENT', 'POS', 'POS_AR', 'POS_QRIS') THEN 'UNIT TOKO'
    WHEN source_type IN ('USP', 'USP_QRIS') THEN 'UNIT USP'
END
WHERE source_type IN ('BAPB', 'PO_INVOICE', 'PO_PAYMENT', 'POS', 'POS_AR', 'POS_QRIS', 'USP', 'USP_QRIS');

UPDATE journal_entries e
JOIN goods_receipts r ON r.journal_id = e.id
JOIN purchase_orders p ON p.id = r.order_id
SET e.business_unit_code = p.unit_code;
UPDATE journal_entries e
JOIN supplier_invoices i ON i.journal_id = e.id
JOIN purchase_orders p ON p.id = i.order_id
SET e.business_unit_code = p.unit_code;
UPDATE journal_entries e
JOIN supplier_payments pay ON pay.journal_id = e.id
JOIN purchase_orders p ON p.id = pay.order_id
SET e.business_unit_code = p.unit_code;

INSERT INTO access_features (code, label, sort_order)
VALUES ('master.unit_usaha', 'Master Data — Unit Usaha', 55)
ON DUPLICATE KEY UPDATE label = VALUES(label), sort_order = VALUES(sort_order);
INSERT INTO role_feature_access (role_code, feature_code) VALUES ('ACCOUNTING', 'master.unit_usaha')
ON DUPLICATE KEY UPDATE feature_code = role_feature_access.feature_code;
COMMIT;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW journal_postings AS
SELECT e.id AS journal_id, e.journal_date, e.source_type, e.source_number, e.description,
    l.line_number, l.account_code, a.name AS account_name, l.debit, l.credit,
    CASE
        WHEN m.journal_id IS NOT NULL THEN m.unit_code
        WHEN e.source_type = 'RAK' AND l.line_number IN (1, 2) THEN t.from_unit
        WHEN e.source_type = 'RAK' AND l.line_number IN (3, 4) THEN t.to_unit
        ELSE e.business_unit_code
    END AS unit_code
FROM journal_entries e
JOIN journal_lines l ON l.journal_id = e.id
JOIN coa_accounts a ON a.code = l.account_code
LEFT JOIN manual_journals m ON m.journal_id = e.id
LEFT JOIN fund_transfers t ON t.journal_id = e.id;
