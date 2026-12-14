<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/AdministratorAccessController.php';

class GlobalProductController {
    public function __construct($db = null) {}
    public function getData($access = null, $start = null, $end = null) {
        return CenterApi::get('/global-products', $_GET);
    }
    public function canView() { return CenterApi::administrator()['access'] === 'ALL'; }

    public static function label($value) {
        $options = is_string($value)
            ? json_decode($value, true, 512, JSON_THROW_ON_ERROR)
            : $value;
        if (!is_array($options)) throw new InvalidArgumentException('Pilihan varian tidak valid.');
        return implode(' / ', array_map([self::class, 'text'], array_values($options)));
    }

    public static function text($value) {
        return trim(preg_replace('/\s+/u', ' ', (string)$value));
    }

    public static function unit($value) {
        $unit = strtoupper(self::text($value));
        return ['M2' => 'M', 'CM2' => 'CM', '~' => 'PCS'][$unit] ?? $unit;
    }
}
