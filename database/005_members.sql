CREATE TABLE IF NOT EXISTS member_statuses (
    kd_sts VARCHAR(20) PRIMARY KEY,
    nm_sts VARCHAR(80) NOT NULL UNIQUE,
    revision INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS members (
    code VARCHAR(32) PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    department VARCHAR(120) NOT NULL,
    kd_sts VARCHAR(20) NOT NULL,
    loan_limit DECIMAL(14,2) NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (kd_sts) REFERENCES member_statuses(kd_sts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO member_statuses (kd_sts, nm_sts)
VALUES ('TETAP', 'Anggota Tetap'), ('NON-TETAP', 'Anggota Non-Tetap')
ON DUPLICATE KEY UPDATE kd_sts = member_statuses.kd_sts;
