ALTER TABLE usp_transaction_types
    MODIFY posting_rule ENUM('DEPOSIT', 'DISBURSE', 'REPAYMENT', 'INTEREST', 'DISBURSE_ELECTRO') NOT NULL;

ALTER TABLE usp_transactions
    MODIFY posting_rule ENUM('DEPOSIT', 'DISBURSE', 'REPAYMENT', 'INTEREST', 'DISBURSE_ELECTRO') NOT NULL;

INSERT INTO usp_transaction_types (code, name, posting_rule, account_code)
VALUES ('PENCAIRAN-ELEKTRO', 'Pencairan-Pinjaman Elektro', 'DISBURSE_ELECTRO', '110015')
ON DUPLICATE KEY UPDATE code = usp_transaction_types.code;
