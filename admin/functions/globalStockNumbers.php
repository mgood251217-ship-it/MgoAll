<?php

// Kuantitas disimpan sebagai satuan 1/10.000 selama perhitungan di PHP.
function globalStockUnits($value, $strict = false) {
    if (!is_scalar($value) || is_bool($value)) return null;
    if (is_float($value)) {
        if (!is_finite($value)) return null;
        $value = number_format($value, 10, '.', '');
    }
    $value = trim((string)$value);
    if (strlen($value) > 128 || !preg_match('/^([+-]?)(?:([0-9]+)(?:\.([0-9]*))?|\.([0-9]+))(?:[eE]([+-]?[0-9]{1,3}))?$/D', $value, $parts)) return null;
    $whole = $parts[2] !== '' ? $parts[2] : '0';
    $fraction = $parts[2] !== '' ? ($parts[3] ?? '') : ($parts[4] ?? '');
    $exponent = (int)($parts[5] ?? 0);
    if (abs($exponent) > 30) return null;
    $digits = $whole . $fraction;
    $point = strlen($whole) + $exponent;
    if ($point <= 0) {
        $whole = '0'; $fraction = str_repeat('0', -$point) . $digits;
    } elseif ($point >= strlen($digits)) {
        $whole = $digits . str_repeat('0', $point - strlen($digits)); $fraction = '';
    } else {
        $whole = substr($digits, 0, $point); $fraction = substr($digits, $point);
    }
    $whole = ltrim($whole, '0') ?: '0';
    $fraction = rtrim($fraction, '0');
    if (strlen($whole) > 14 || ($strict && strlen($fraction) > 4)) return null;
    $fraction = str_pad($fraction, 5, '0');
    $units = (int)$whole * 10000 + (int)substr($fraction, 0, 4);
    if ((int)$fraction[4] >= 5) $units++;
    if ($units > 999999999999999999) return null;
    return $parts[1] === '-' ? -$units : $units;
}

function globalStockReadUnits($value) {
    $units = globalStockUnits($value ?? 0);
    if ($units === null) throw new DomainException('Nilai stok lama tidak valid atau terlalu besar. Periksa data stok terlebih dahulu.');
    return $units;
}

function globalStockSum($left, $right) {
    $sum = $left + $right;
    if (!is_int($sum) || abs($sum) > 999999999999999999) throw new DomainException('Jumlah stok melampaui batas yang didukung.');
    return $sum;
}

function globalStockDecimal($units) {
    return ($units < 0 ? '-' : '') . intdiv(abs($units), 10000) . '.' . str_pad((string)(abs($units) % 10000), 4, '0', STR_PAD_LEFT);
}

function globalStockNumber($units) {
    return $units / 10000;
}
