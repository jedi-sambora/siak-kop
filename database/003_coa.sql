CREATE TABLE IF NOT EXISTS coa_accounts (
    code VARCHAR(6) PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    category VARCHAR(24) NOT NULL,
    subcategory VARCHAR(120) NOT NULL,
    default_unit VARCHAR(24) NOT NULL,
    normal_side CHAR(1) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coa_opening_balances (
    book_year SMALLINT UNSIGNED NOT NULL,
    account_code VARCHAR(6) NOT NULL,
    debit DECIMAL(14,2) NOT NULL,
    credit DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (book_year, account_code),
    FOREIGN KEY (account_code) REFERENCES coa_accounts(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
