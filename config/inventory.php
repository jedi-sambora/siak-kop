<?php

// Call while holding a write lock on the item's master row.
function inventory_has_quantity($sku, $unit, $quantity)
{
    $row = query('SELECT COALESCE(SUM(quantity), 0) >= CAST(? AS DECIMAL(12,3)) AS enough
        FROM inventory_movements WHERE sku = ? AND unit_code = ? FOR UPDATE', array($quantity, $sku, $unit))->fields;
    return (bool) $row['enough'];
}
