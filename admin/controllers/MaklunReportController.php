<?php
require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/ProductPriceTierController.php';

class MaklunReportController {
    private $reportModel;

    public function __construct($model) { $this->reportModel = $model; }

    public function getData($store_id, $start_date, $end_date) {
        $dataMaklunMasuk = $this->reportModel->getMaklunIn($store_id, $start_date, $end_date);

        $dataMaklunKeluar = $this->reportModel->getMaklunOut($store_id, $start_date, $end_date);

        $all_finishing_ids = [];
        foreach (array_merge($dataMaklunMasuk, $dataMaklunKeluar) as $row) {
            if (!empty($row['finishing']) && $row['finishing'] !== '-') {
                $ids = explode(',', $row['finishing']);
                foreach ($ids as $id) {
                    $clean_id = trim($id);
                    if (ctype_digit($clean_id)) {
                        $all_finishing_ids[$clean_id] = true;
                    }
                }
            }
        }

        $finishing_names_map = [];
        $finishing_prices_map = [];

        if (!empty($all_finishing_ids)) {
            $ids_array = array_keys($all_finishing_ids);
            foreach ($this->reportModel->getMaklunFinishingNames($ids_array) as $finishing) {
                $finishing_names_map[$finishing['finishing_id']] = $finishing['name'];
            }
            foreach ($this->reportModel->getMaklunFinishingPrices($ids_array) as $finishing) {
                $finishing_prices_map[$finishing['finishing_id']] = $finishing;
            }
        }

        $this->processMaklunData($dataMaklunMasuk, $finishing_names_map, $finishing_prices_map);
        $this->processMaklunData($dataMaklunKeluar, $finishing_names_map, $finishing_prices_map);

        return [
            'maklunIn' => $dataMaklunMasuk,
            'maklunOut' => $dataMaklunKeluar
        ];
    }

    private function maklunFinishingPrice($finishing, $size) {
        $price = (float)$finishing['reasonable_price'];
        $unit = productUnitType($finishing);
        if (in_array($unit, ['PCS', '~'], true)) {
            return $price;
        }
        if (finishingUsesLegacyLength($finishing, $size)) {
            return $price * (float)$size;
        }
        if (in_array($unit, ['M2', 'CM2'], true) && preg_match('/^([\d.]+)[xX]([\d.]+)$/', $size, $match)) {
            return $price * (float)$match[1] * (float)$match[2];
        }
        return 0;
    }

    private function processMaklunData(&$dataArray, $finishing_names_map, $finishing_prices_map) {
        $extraCharge = ['XL' => 10000, '2XL' => 20000, '3XL' => 30000, '4XL' => 40000, '5XL' => 50000];
        foreach ($dataArray as &$row) {
            $row['variant'] = null;
            if (!empty($row['product_variant_id'])) {
                $id = (int)$row['product_variant_id'];
                $options = json_decode($row['variant_options_json'] ?? '', true);
                $label = is_array($options) && $options && !array_filter($options, function ($value) { return !is_scalar($value); })
                    ? implode(' / ', array_values($options)) : 'Varian tidak tersedia (#' . $id . ')';
                $row['variant'] = ['id' => $id, 'label' => $label];
            }
            unset($row['variant_options_json']);
            $isFinishing = $row['product_id'] === null;
            $finishing_price = 0;
            $f_names = [];

            if (!empty($row['finishing']) && $row['finishing'] !== '-') {
                $ids = explode(',', $row['finishing']);
                foreach ($ids as $id) {
                    $clean_id = trim($id);
                    if (isset($finishing_names_map[$clean_id])) {
                        $f_names[] = $finishing_names_map[$clean_id];
                    }
                    if (isset($finishing_prices_map[$clean_id])) {
                        $finishing = $finishing_prices_map[$clean_id];
                        $finishing_price += $isFinishing
                            ? $this->maklunFinishingPrice($finishing, $row['size'] ?? '')
                            : (float)$finishing['reasonable_price'];
                    }
                }
            }
            $row['finishing_names'] = !empty($f_names) ? implode(', ', $f_names) : '-';

            $hargaSatuan = $isFinishing ? $finishing_price : 0;
            if (!empty($row['product_id']) && $row['product_id'] != 0) {
                $unit_type = productUnitType($row);
                $type = $row['category'] ?? '';
                $product_name = $row['product_name'] ?? '';
                $reasonable_price = (float)($row['reasonable_price'] ?? 0);
                $size = $row['size'] ?? '';

                $base_price_plus_finishing = $reasonable_price + $finishing_price;

                if ($unit_type === 'MENIT') {
                    $hargaSatuan = $base_price_plus_finishing * ProductPriceTierController::timeFromSize($size);
                } elseif ($unit_type === 'KG') {
                    $hargaSatuan = $base_price_plus_finishing * ProductPriceTierController::weightFromSize($size);
                } elseif (in_array($unit_type, ['M2', 'CM2'], true)) {
                    if (preg_match('/^([\d.]+)[xX]([\d.]+)$/', $size, $match)) {
                        $p = floatval($match[1]);
                        $l = floatval($match[2]);
                        if ($unit_type === 'M2' && in_array($type, ['DTF', 'DTF UV'], true)) {
                            $hargaSatuan = $p * $base_price_plus_finishing;
                        } else {
                            $hargaSatuan = $p * $l * $base_price_plus_finishing;
                        }
                    }
                } elseif ($unit_type === 'PCS') {
                    $hargaSatuan = $base_price_plus_finishing;

                    if (in_array($type, ['TEKSTIL', 'PAKAIAN', 'JERSEY'], true)) {
                        $hargaSatuan += $extraCharge[$size] ?? 0;
                    } elseif ($type === 'SUBLIM' && str_contains((string)$product_name, 'BAHAN')) {
                        $kata = explode(" ", $size);
                        if (isset($kata[0]) && is_numeric($kata[0])) {
                            $hargaSatuan *= (float)$kata[0];
                        }
                    }
                } elseif ($product_name === 'POTONG AKRILIK') {
                    $hargaSatuan = $base_price_plus_finishing;
                    $kata = explode(" ", $size);
                    if (isset($kata[0]) && is_numeric($kata[0])) {
                        $hargaSatuan *= (float)$kata[0];
                    }
                }
            }

            $row['harga_satuan_calc'] = $hargaSatuan;
            $row['jumlah_harga_calc'] = $hargaSatuan * (float)($row['quantity'] ?? 0);
        }
    }
}
