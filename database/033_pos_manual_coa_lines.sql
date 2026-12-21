ALTER TABLE journal_lines
    ADD COLUMN is_manual_addition TINYINT UNSIGNED NOT NULL DEFAULT 0;

UPDATE journal_lines l
JOIN journal_entries j ON j.id = l.journal_id AND j.source_type = 'POS'
JOIN audit_log a ON a.action_code = 'POS_COA_EDIT'
    AND LEFT(a.reference_id, CHAR_LENGTH(a.reference_id) - 6) = CONCAT(j.source_number, ' #', l.line_number, ' +')
    AND RIGHT(a.reference_id, 6) REGEXP '^[0-9]{6}$'
SET l.is_manual_addition = 1;
