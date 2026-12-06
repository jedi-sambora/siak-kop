<?php

function inventory_quantity_milli($quantity)
{
    $parts = explode('.', $quantity, 2);
    return (int) $parts[0] * 1000 + (int) str_pad($parts[1] ?? '', 3, '0');
}

// Call while holding a write lock on the item's master row.
function inventory_has_quantity($sku, $unit, $quantity, $date)
{
    $required = inventory_quantity_milli($quantity);
    $balance = 0;
    // A backdated withdrawal must leave enough stock on its date and every subsequent date.
    foreach (query('SELECT movement_date, SUM(quantity) * 1000 AS milli FROM inventory_movements
        WHERE sku = ? AND unit_code = ? GROUP BY movement_date ORDER BY movement_date FOR UPDATE',
        array($sku, $unit)) as $row) {
        if ($row['movement_date'] > $date && $balance < $required) {
            return false;
        }
        $balance += (int) $row['milli'];
    }
    return $balance >= $required;
}
