CREATE TABLE IF NOT EXISTS manual_journals (
    journal_id BIGINT UNSIGNED PRIMARY KEY,
    request_key CHAR(32) NOT NULL UNIQUE,
    payload_hash CHAR(64) NOT NULL,
    unit_code ENUM('PUSAT', 'UNIT TOKO', 'UNIT USP') NOT NULL,
    recorded_by INT UNSIGNED NOT NULL,
    FOREIGN KEY (journal_id) REFERENCES journal_entries(id),
    FOREIGN KEY (recorded_by) REFERENCES `user`(id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW journal_postings AS
SELECT e.id AS journal_id, e.journal_date, e.source_type, e.source_number, e.description,
    l.line_number, l.account_code, a.name AS account_name, l.debit, l.credit,
    CASE
        WHEN m.journal_id IS NOT NULL THEN m.unit_code
        WHEN e.source_type = 'RAK' AND l.line_number IN (1, 2) THEN t.from_unit
        WHEN e.source_type = 'RAK' AND l.line_number IN (3, 4) THEN t.to_unit
        WHEN e.source_type IN ('BAPB', 'PO_INVOICE', 'PO_PAYMENT', 'POS', 'POS_AR', 'POS_QRIS') THEN 'UNIT TOKO'
        WHEN e.source_type IN ('USP', 'USP_QRIS') THEN 'UNIT USP'
    END AS unit_code
FROM journal_entries e
JOIN journal_lines l ON l.journal_id = e.id
JOIN coa_accounts a ON a.code = l.account_code
LEFT JOIN manual_journals m ON m.journal_id = e.id
LEFT JOIN fund_transfers t ON t.journal_id = e.id;
