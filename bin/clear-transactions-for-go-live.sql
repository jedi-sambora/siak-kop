-- Reset transaksi SIAK-KOP sebelum go-live. Skrip ini bukan migrasi rutin.
--
-- Siapkan backup dan hentikan penulisan dari aplikasi serta pekerjaan terjadwal.
-- Contoh backup dari shell pada server yang benar:
--   mysqldump -u root -p --single-transaction --routines --events --triggers --result-file=db_siak-before-go-live.sql db_siak
--
-- Buka sesi mysql/mariadb khusus untuk database target (tanpa --force).
-- Pratinjau jumlah baris:
--   SOURCE bin/clear-transactions-for-go-live.sql
-- Setelah memeriksa nama server, database, dan jumlah baris, jalankan reset:
--   SET @siak_go_live_database = 'db_siak';
--   SET @siak_go_live_confirmation = 'HAPUS_TRANSAKSI';
--   SOURCE bin/clear-transactions-for-go-live.sql
-- Hasil reset harus menampilkan 0 untuk seluruh baris transaksi yang dilaporkan.
-- Jika pemanggilan prosedur gagal dalam mode batch, hapus prosedur
-- siak_go_live_clear_transactions yang dibuat skrip ini sebelum mencoba ulang.
--
-- Saldo awal COA dan pokok pinjaman USP dipertahankan bersama seluruh master,
-- pengaturan, pengguna, dan hak akses. Periksa saldo awal sebelum mulai posting.
-- Mutasi, saldo awal, dan closing stok dihapus. Isi kembali stok opname sebelum penjualan.
-- Seri nomor dokumen dimulai ulang. ID internal AUTO_INCREMENT tetap berjalan.
-- Audit transaksi dihapus. Audit login dan perubahan master dipertahankan.

SET @siak_go_live_apply = IF(BINARY @siak_go_live_confirmation = BINARY 'HAPUS_TRANSAKSI', 1, 0);
SET @siak_go_live_confirmation = NULL;

DELIMITER //
CREATE PROCEDURE siak_go_live_clear_transactions(IN p_database VARCHAR(64), IN p_apply TINYINT)
SQL SECURITY INVOKER
BEGIN
    DECLARE v_tables VARCHAR(1024) DEFAULT CONCAT(
        'supplier_payments,supplier_invoices,purchase_returns,goods_receipts,purchase_order_lines,purchase_orders,',
        'direct_goods_receipt_lines,direct_goods_receipts,',
        'pos_bill_payments,pos_receivables,pos_qris_queue,pos_sale_lines,pos_sales,',
        'usp_qris_settlements,usp_transactions,fund_transfers,manual_journals,inventory_movements,inventory_stock_balances,inventory_stock_periods,',
        'journal_lines,journal_entries,document_sequences,audit_log'
    );
    DECLARE v_audit_codes VARCHAR(512) DEFAULT CONCAT(
        'PO_CREATE,PO_UPDATE,PO_CANCEL,PO_RECEIVE,DIRECT_RECEIVE,PO_RETURN,PO_INVOICE,PO_PAYMENT,PO_CLOSE_ZERO,',
        'POS_SALE,POS_COA_EDIT,POS_AR,POS_QRIS,USP_TRANSACTION,USP_QRIS,RAK,MANUAL_JOURNAL,STOCK_OPENING,STOCK_CLOSING'
    );
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_apply = 1 AND (p_database IS NULL OR BINARY DATABASE() <> BINARY p_database) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Database aktif tidak cocok dengan @siak_go_live_database.';
    END IF;

    IF (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE BINARY TABLE_SCHEMA = BINARY DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE = 'InnoDB'
            AND FIND_IN_SET(BINARY TABLE_NAME, BINARY v_tables) > 0)
        <> LENGTH(v_tables) - LENGTH(REPLACE(v_tables, ',', '')) + 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tabel transaksi belum lengkap atau bukan InnoDB.';
    END IF;

    IF p_apply = 1 THEN
        IF @@SESSION.foreign_key_checks <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Aktifkan FOREIGN_KEY_CHECKS sebelum menjalankan reset.';
        END IF;

        IF EXISTS (
            SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
            WHERE BINARY REFERENCED_TABLE_SCHEMA = BINARY DATABASE()
                AND FIND_IN_SET(BINARY REFERENCED_TABLE_NAME, BINARY v_tables) > 0
                AND (BINARY TABLE_SCHEMA <> BINARY DATABASE() OR FIND_IN_SET(BINARY TABLE_NAME, BINARY v_tables) = 0)
        ) OR EXISTS (
            SELECT 1 FROM information_schema.TRIGGERS
            WHERE BINARY EVENT_OBJECT_SCHEMA = BINARY DATABASE() AND EVENT_MANIPULATION = 'DELETE'
                AND FIND_IN_SET(BINARY EVENT_OBJECT_TABLE, BINARY v_tables) > 0
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada referensi eksternal atau trigger DELETE pada tabel transaksi.';
        END IF;

        START TRANSACTION;

        DELETE FROM supplier_payments;
        DELETE FROM supplier_invoices;
        DELETE FROM purchase_returns;
        DELETE FROM goods_receipts;
        DELETE FROM purchase_order_lines;
        DELETE FROM purchase_orders;
        DELETE FROM direct_goods_receipt_lines;
        DELETE FROM direct_goods_receipts;

        DELETE FROM pos_bill_payments;
        DELETE FROM pos_receivables;
        DELETE FROM pos_qris_queue;
        DELETE FROM pos_sale_lines;
        DELETE FROM pos_sales;

        DELETE FROM usp_qris_settlements;
        DELETE FROM usp_transactions;
        DELETE FROM fund_transfers;
        DELETE FROM manual_journals;
        DELETE FROM inventory_movements;
        DELETE FROM inventory_stock_balances;
        DELETE FROM inventory_stock_periods;
        DELETE FROM journal_lines;
        DELETE FROM journal_entries;

        DELETE FROM document_sequences;
        DELETE FROM audit_log WHERE FIND_IN_SET(BINARY action_code, BINARY v_audit_codes) > 0;

        COMMIT;
    END IF;

    SELECT @@hostname AS server, @@port AS port, DATABASE() AS database_target,
        IF(p_apply = 1, 'RESET SELESAI', 'PRATINJAU') AS mode;

    SELECT 'supplier_payments' AS tabel, COUNT(*) AS baris_transaksi FROM supplier_payments
    UNION ALL SELECT 'supplier_invoices', COUNT(*) FROM supplier_invoices
    UNION ALL SELECT 'goods_receipts', COUNT(*) FROM goods_receipts
    UNION ALL SELECT 'purchase_returns', COUNT(*) FROM purchase_returns
    UNION ALL SELECT 'purchase_order_lines', COUNT(*) FROM purchase_order_lines
    UNION ALL SELECT 'purchase_orders', COUNT(*) FROM purchase_orders
    UNION ALL SELECT 'direct_goods_receipt_lines', COUNT(*) FROM direct_goods_receipt_lines
    UNION ALL SELECT 'direct_goods_receipts', COUNT(*) FROM direct_goods_receipts
    UNION ALL SELECT 'pos_bill_payments', COUNT(*) FROM pos_bill_payments
    UNION ALL SELECT 'pos_receivables', COUNT(*) FROM pos_receivables
    UNION ALL SELECT 'pos_qris_queue', COUNT(*) FROM pos_qris_queue
    UNION ALL SELECT 'pos_sale_lines', COUNT(*) FROM pos_sale_lines
    UNION ALL SELECT 'pos_sales', COUNT(*) FROM pos_sales
    UNION ALL SELECT 'usp_qris_settlements', COUNT(*) FROM usp_qris_settlements
    UNION ALL SELECT 'usp_transactions', COUNT(*) FROM usp_transactions
    UNION ALL SELECT 'fund_transfers', COUNT(*) FROM fund_transfers
    UNION ALL SELECT 'manual_journals', COUNT(*) FROM manual_journals
    UNION ALL SELECT 'inventory_movements', COUNT(*) FROM inventory_movements
    UNION ALL SELECT 'inventory_stock_balances', COUNT(*) FROM inventory_stock_balances
    UNION ALL SELECT 'inventory_stock_periods', COUNT(*) FROM inventory_stock_periods
    UNION ALL SELECT 'journal_lines', COUNT(*) FROM journal_lines
    UNION ALL SELECT 'journal_entries', COUNT(*) FROM journal_entries
    UNION ALL SELECT 'document_sequences', COUNT(*) FROM document_sequences
    UNION ALL SELECT 'audit_log (transaksi)', COUNT(*) FROM audit_log WHERE FIND_IN_SET(BINARY action_code, BINARY v_audit_codes) > 0;
END//
DELIMITER ;

CALL siak_go_live_clear_transactions(@siak_go_live_database, @siak_go_live_apply);
DROP PROCEDURE siak_go_live_clear_transactions;
SET @siak_go_live_database = NULL, @siak_go_live_apply = NULL;
