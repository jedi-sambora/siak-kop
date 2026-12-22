<?php

function inventory_lock_unit($unit)
{
    if (!query('SELECT code FROM business_units WHERE code = ? FOR UPDATE', array($unit))->fields) {
        throw new InvalidArgumentException('Unit usaha tidak valid.');
    }
}

function inventory_latest_period($unit)
{
    return query('SELECT CAST(id AS CHAR) AS id, closed_through, kind FROM inventory_stock_periods
        WHERE business_unit_code = ? ORDER BY closed_through DESC LIMIT 1', array($unit))->fields ?: null;
}

// Every stock writer locks its business unit before reading or changing stock.
function inventory_posting_period($unit, $date, $requireOpening = false)
{
    inventory_lock_unit($unit);
    $period = inventory_latest_period($unit);
    if ($requireOpening && !$period) {
        throw new DomainException('Saldo awal stok unit ' . $unit . ' belum diisi oleh Accounting.');
    }
    if ($period && $date <= $period['closed_through']) {
        throw new DomainException('Tanggal transaksi stok harus setelah ' . $period['closed_through'] . ' untuk unit ' . $unit . '.');
    }
    return $period;
}

function inventory_pos_base($unit, $date)
{
    return query('SELECT CAST(id AS CHAR) AS id, closed_through, kind FROM inventory_stock_periods
        WHERE business_unit_code = ? AND closed_through < ? ORDER BY closed_through DESC LIMIT 1',
        array($unit, $date))->fields ?: null;
}

function inventory_pos_posting_period($unit, $date)
{
    $period = inventory_pos_base($unit, $date);
    if (!$period && !inventory_latest_period($unit)) {
        throw new DomainException('Saldo awal stok unit ' . $unit . ' belum diisi.');
    }
    // Sales entered before the first stock period belong to the history before the opening count.
    return $period;
}

function inventory_refresh_pos_closings($unit, $date)
{
    $previous = inventory_pos_base($unit, $date);
    if (!$previous) return;
    $periods = query("SELECT CAST(id AS CHAR) AS id, closed_through, kind FROM inventory_stock_periods
        WHERE business_unit_code = ? AND kind = 'CLOSING' AND closed_through >= ? ORDER BY closed_through",
        array($unit, $date))->GetArray();
    foreach ($periods as $period) {
        $rows = inventory_balance_rows($unit, $previous, $period['closed_through']);
        query('DELETE FROM inventory_stock_balances WHERE period_id = ?', array($period['id']));
        inventory_write_period_balances($period['id'], $rows);
        $previous = $period;
    }
}

function inventory_write_period_balances($id, $rows)
{
    foreach ($rows as $row) {
        $quantity = inventory_quantity_milli($row['quantity']);
        if ($quantity < 0) throw new DomainException('Stok ' . $row['sku'] . ' negatif pada tanggal closing.');
        if ($quantity === 0) continue;
        query('INSERT INTO inventory_stock_balances (period_id, sku, unit_code, quantity) VALUES (?, ?, ?, ?)',
            array($id, $row['sku'], $row['unit_code'], $row['quantity']));
    }
}

function inventory_quantity_milli($value)
{
    $negative = $value[0] === '-';
    $parts = explode('.', $negative ? substr($value, 1) : $value, 2);
    $milli = (int) $parts[0] * 1000 + (int) str_pad($parts[1] ?? '', 3, '0');
    return $negative ? -$milli : $milli;
}

function inventory_balance_rows($unit, $period, $date, $excludePos = null)
{
    $params = array($period['id'] ?? '0', $unit, $period['closed_through'] ?? '1000-01-01', $date);
    $exclude = '';
    if ($excludePos !== null) {
        $exclude = " AND NOT (source_type = 'POS' AND source_number = ?)";
        $params[] = $excludePos;
    }
    return query('SELECT sku, unit_code, SUM(quantity) AS quantity FROM (
        SELECT sku, unit_code, quantity FROM inventory_stock_balances WHERE period_id = ?
        UNION ALL
        SELECT sku, unit_code, quantity FROM inventory_movements WHERE business_unit_code = ?
            AND movement_date > ? AND movement_date <= ?' . $exclude . '
        ) AS stock GROUP BY sku, unit_code', $params)->GetArray();
}

function inventory_require_quantity($unit, $period, $date, $sku, $uom, $quantity)
{
    $opening = query('SELECT quantity FROM inventory_stock_balances WHERE period_id = ? AND sku = ? AND unit_code = ?',
        array($period['id'] ?? '0', $sku, $uom))->fields;
    $available = $balance = inventory_quantity_milli($opening['quantity'] ?? '0.000');
    foreach (query('SELECT movement_date, SUM(quantity) AS quantity FROM inventory_movements
        WHERE business_unit_code = ? AND sku = ? AND unit_code = ? AND movement_date > ?
        GROUP BY movement_date ORDER BY movement_date', array($unit, $sku, $uom, $period['closed_through'] ?? '1000-01-01')) as $row) {
        $balance += inventory_quantity_milli($row['quantity']);
        // A backdated stock reduction must also leave later balances nonnegative.
        $available = $row['movement_date'] <= $date ? $balance : min($available, $balance);
    }
    if ($available < inventory_quantity_milli($quantity)) {
        $available = max(0, $available);
        $formatted = rtrim(rtrim(intdiv($available, 1000) . ',' . str_pad((string) ($available % 1000), 3, '0', STR_PAD_LEFT), '0'), ',');
        throw new DomainException('Stok ' . $sku . ' di ' . $unit . ' tidak cukup. Bisa keluar ' . $formatted . ' ' . $uom
            . ', diminta ' . str_replace('.', ',', $quantity) . ' ' . $uom . '.');
    }
}

function inventory_stock_view($unit, $date, $excludePos = null, $posting = false)
{
    if (!is_string($unit) || !in_array($unit, business_units(), true) || !is_string($date) || !po_valid_date($date) || $date > date('Y-m-d')) {
        throw new InvalidArgumentException('Pilih unit usaha dan tanggal stok yang valid.');
    }
    $result = null;
    db_transaction(function () use ($unit, $date, $excludePos, $posting, &$result) {
        $latest = inventory_latest_period($unit);
        $period = $latest;
        if ($posting) {
            $base = inventory_pos_base($unit, $date);
            if ($base && $excludePos !== null) {
                $movement = query("SELECT MIN(movement_date) AS movement_date FROM inventory_movements
                    WHERE source_type = 'POS' AND source_number = ? AND business_unit_code = ?",
                    array($excludePos, $unit))->fields['movement_date'];
                if ($movement && $movement <= $base['closed_through']) {
                    $base = inventory_pos_base($unit, $movement) ?: $base;
                }
            }
            $period = $base;
        }
        $available = $period && $date >= $period['closed_through'];
        $result = array('period' => $latest, 'available' => (bool) $available,
            'rows' => $available ? inventory_balance_rows($unit, $period, $date, $excludePos) : array());
    });
    return $result;
}

function inventory_save_period($input, $userId, $opening)
{
    $unit = $input['unit'] ?? '';
    $date = $input['stock_date'] ?? '';
    $today = new DateTimeImmutable('today');
    $latest = ($opening ? $today->modify('+1 day') : $today)->format('Y-m-d');
    if (!is_string($unit) || !is_string($date) || !po_valid_date($date) || $date > $latest) {
        throw new InvalidArgumentException('Pilih unit usaha dan tanggal periode yang valid.');
    }
    $raw = $input['quantities'] ?? '';
    $quantities = $opening && is_string($raw) ? json_decode($raw, true) : null;
    if ($opening && !is_array($quantities)) throw new InvalidArgumentException('Rincian stok opname tidak valid.');

    db_transaction(function () use ($unit, $date, $userId, $opening, $quantities) {
        inventory_lock_unit($unit);
        $period = inventory_latest_period($unit);
        if ($opening) {
            if ($period) throw new DomainException('Unit ini sudah memiliki saldo awal stok.');
            $lastSale = query("SELECT s.sale_date FROM pos_sales s JOIN journal_entries j ON j.id = s.journal_id
                WHERE COALESCE(j.business_unit_code, 'UNIT TOKO') = ? AND s.sale_date >= ?
                ORDER BY s.sale_date DESC LIMIT 1", array($unit, $date))->fields;
            if ($lastSale) {
                throw new DomainException('Tanggal mulai saldo awal harus setelah penjualan lama terakhir pada ' . $lastSale['sale_date'] . '.');
            }
            $closedThrough = (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
            $rows = array();
            foreach (query('SELECT sku, unit AS unit_code FROM items ORDER BY sku FOR SHARE') as $item) {
                if (!array_key_exists($item['sku'], $quantities)) continue;
                $quantity = $quantities[$item['sku']];
                if (!is_string($quantity) || !preg_match('/\A[0-9]{1,15}(?:\.[0-9]{1,3})?\z/', $quantity)) {
                    throw new InvalidArgumentException('Qty opname ' . $item['sku'] . ' harus nol atau positif, maksimal tiga desimal.');
                }
                $rows[] = $item + array('quantity' => $quantity);
            }
            if (count($rows) !== count($quantities)) throw new InvalidArgumentException('Ada barang opname yang tidak terdaftar.');
        } else {
            if (!$period || $date <= $period['closed_through']) {
                throw new DomainException('Tanggal closing harus setelah saldo awal atau closing terakhir.');
            }
            $closedThrough = $date;
            $rows = inventory_balance_rows($unit, $period, $date);
        }
        query('INSERT INTO inventory_stock_periods (business_unit_code, closed_through, kind, recorded_by) VALUES (?, ?, ?, ?)',
            array($unit, $closedThrough, $opening ? 'OPENING' : 'CLOSING', $userId));
        $id = (string) db()->Insert_ID();
        inventory_write_period_balances($id, $rows);
        audit($userId, $opening ? 'STOCK_OPENING' : 'STOCK_CLOSING', $unit . ' ' . $closedThrough);
    });
}
