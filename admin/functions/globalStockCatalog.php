<?php
// Hanya nama satuan yang jelas; M tetap varian karena dapat berarti MAGENTA.
function globalStockLegacyUnits() {
    return ['ROLL' => 'ROLL', 'PCS' => 'PCS', 'LEMBAR' => 'LEMBAR', 'RIM' => 'RIM', 'SET' => 'SET',
        'PAK' => 'PAK', 'PACK' => 'PAK', 'BOX' => 'BOX', 'BOTOL' => 'BOTOL', 'KG' => 'KG',
        'GRAM' => 'GRAM', 'LITER' => 'LITER', 'LITRE' => 'LITER', 'ML' => 'ML', 'METER' => 'M'];
}

function globalStockLegacyCatalog($size) {
    $value = trim((string)$size);
    $unit = globalStockLegacyUnits()[strtoupper($value)] ?? null;
    return ['variant' => $unit !== null || $value === '-' ? '' : $value, 'unit_type' => $unit ?? 'PCS', 'explicit_unit' => $unit !== null];
}

function globalStockItemLabel($stock, $prefix = '') {
    $legacy = globalStockLegacyCatalog($stock[$prefix . 'size'] ?? '');
    $variant = $stock[$prefix . 'variant'] ?? $legacy['variant'];
    $unit = $stock[$prefix . 'unit_type'] ?? $legacy['unit_type'];
    return ($stock[$prefix . 'name'] ?? '') . ($variant !== '' ? ' (' . $variant . ')' : '') . ' / ' . $unit;
}
