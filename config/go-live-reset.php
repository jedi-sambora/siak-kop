<?php

function go_live_reset_allowed($user)
{
    return $user['role_code'] === 'ACCOUNTING'
        && ($user['access'] === null
            ? strtoupper(trim($user['role'])) === 'ADMIN'
            : feature_allows($user, 'users.manage'));
}

function go_live_reset_filters()
{
    // Delete dependent rows before their parent rows. Keep this scope aligned
    // with bin/clear-transactions-for-go-live.sql.
    $tables = array(
        'supplier_payments', 'supplier_invoices', 'purchase_returns', 'goods_receipts', 'purchase_order_lines', 'purchase_orders',
        'direct_goods_receipt_lines', 'direct_goods_receipts',
        'pos_bill_payments', 'pos_receivables', 'pos_qris_queue', 'pos_sale_lines', 'pos_sales',
        'usp_qris_settlements', 'usp_transactions', 'fund_transfers', 'manual_journals', 'inventory_movements',
        'inventory_stock_balances', 'inventory_stock_periods',
        'journal_lines', 'journal_entries', 'document_sequences', 'audit_log'
    );
    $filters = array_fill_keys($tables, '');
    $filters['audit_log'] = " WHERE BINARY action_code IN (
        'PO_CREATE', 'PO_UPDATE', 'PO_CANCEL', 'PO_RECEIVE', 'DIRECT_RECEIVE', 'PO_RETURN', 'PO_INVOICE', 'PO_PAYMENT', 'PO_CLOSE_ZERO',
        'POS_SALE', 'POS_UPDATE', 'POS_DELETE', 'POS_PAYMENT_DELETE', 'POS_COA_EDIT', 'POS_COA_RESET', 'POS_HPP_UPDATE', 'POS_PPN_ROUND', 'POS_AR', 'POS_QRIS', 'USP_TRANSACTION', 'USP_QRIS', 'RAK', 'MANUAL_JOURNAL', 'STOCK_OPENING', 'STOCK_CLOSING')";
    return $filters;
}

function go_live_reset_target()
{
    $target = query('SELECT DATABASE() AS db_name, @@hostname AS db_host, @@port AS db_port,
        @@SESSION.foreign_key_checks AS fk_checks')->fields;
    if ($target['db_name'] !== setting_env('SIAK_GO_LIVE_RESET_DB') || (int) $target['fk_checks'] !== 1) {
        throw new DomainException('Database aktif harus cocok dengan konfigurasi reset dan pemeriksaan foreign key harus aktif.');
    }
    return $target;
}

function go_live_reset_check_schema($filters)
{
    $tables = "'" . implode("', '", array_keys($filters)) . "'";
    $ready = query("SELECT COUNT(*) AS total FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE = 'InnoDB'
            AND BINARY TABLE_NAME IN ($tables)")->fields['total'];
    if ((int) $ready !== count($filters)) {
        throw new DomainException('Tabel transaksi belum lengkap atau penyimpanannya bukan InnoDB.');
    }
    $unsafe = query("SELECT
        EXISTS (SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
            WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND BINARY REFERENCED_TABLE_NAME IN ($tables)
                AND (TABLE_SCHEMA <> DATABASE() OR BINARY TABLE_NAME NOT IN ($tables)))
        OR EXISTS (SELECT 1 FROM information_schema.TRIGGERS
            WHERE EVENT_OBJECT_SCHEMA = DATABASE() AND EVENT_MANIPULATION = 'DELETE'
                AND BINARY EVENT_OBJECT_TABLE IN ($tables)) AS unsafe")->fields['unsafe'];
    if ((int) $unsafe) {
        throw new DomainException('Ada referensi eksternal atau trigger DELETE pada tabel transaksi.');
    }
}

function go_live_reset_counts($filters)
{
    $counts = array();
    $selects = array();
    foreach ($filters as $table => $filter) {
        $selects[] = "SELECT '$table' AS table_name, COUNT(*) AS total FROM `$table`$filter";
    }
    foreach (query(implode(' UNION ALL ', $selects)) as $row) {
        $counts[$row['table_name']] = (int) $row['total'];
    }
    return $counts;
}

function go_live_reset_apply($user, $target, $filters)
{
    db_transaction(function () use ($user, $target, $filters) {
        query("SELECT setting_key FROM app_settings WHERE setting_key = 'book_year' FOR UPDATE");
        if (array_sum(go_live_reset_counts($filters)) === 0) {
            throw new DomainException('Seluruh tabel transaksi sudah kosong.');
        }
        foreach ($filters as $table => $filter) {
            query("DELETE FROM `$table`$filter");
        }
        if (array_sum(go_live_reset_counts($filters)) !== 0) {
            throw new RuntimeException('Masih ada baris transaksi setelah reset.');
        }
        audit($user['id'], 'GO_LIVE_RESET', $target['db_name']);
    });
}
