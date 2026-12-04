<?php
require_once __DIR__ . '/../models/GlobalStock.php';
require_once __DIR__ . '/../functions/globalStockNumbers.php';

class GlobalStockReportController {
    private $db;
    private $model;

    public function __construct($db) {
        $this->db = $db;
        $this->model = new GlobalStock($db);
    }

    public function getData($store_id, $month, $categories = null) {
        if (!filter_var($store_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            || !is_string($month) || !preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $month)) {
            throw new InvalidArgumentException('Toko atau bulan tidak valid.');
        }
        if (!$this->db->begin_transaction()) throw new RuntimeException('Pembacaan stok gagal dimulai.');
        try {
            $data = $this->buildData($store_id, $month, $categories);
            if (!$this->db->commit()) throw new RuntimeException('Pembacaan stok gagal diselesaikan.');
            return $data;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    private function numericStockRows($rows, $columns) {
        foreach ($rows as &$row) foreach ($columns as $column) $row[$column] = globalStockNumber(globalStockReadUnits($row[$column]));
        unset($row);
        return $rows;
    }

    private function buildData($store_id, $selected_month, $categories) {
        $days_in_month = (int)date('t', strtotime($selected_month . '-01'));
        $selected_month_param = $selected_month . '%';

        $categories = $categories ?? $this->model->getCategories($store_id);
        $stocks_list = $this->model->getStocks($store_id);

        $stocks = [];
        foreach ($stocks_list as $row) {
            $id = $row['id'];
            $stocks[$id] = $row;
            $stocks[$id]['sa_awal'] = 0;
            $stocks[$id]['sa_akhir'] = 0;
            $stocks[$id]['daily'] = [];

            for ($i = 1; $i <= $days_in_month; $i++) {
                $stocks[$id]['daily'][$i] = ['sm' => 0, 'sk' => 0, 'transfer_in' => 0, 'transfer_out' => 0];
            }
        }

        $awal_list = $this->model->getMonthlyValues($store_id, $selected_month);

        $monthly_snapshots = [];
        foreach ($awal_list as $row) {
            if (isset($stocks[$row['global_stock_id']])) {
                $stocks[$row['global_stock_id']]['sa_awal'] = globalStockReadUnits($row['initial_stock']);
                $stocks[$row['global_stock_id']]['sa_akhir'] = globalStockReadUnits($row['final_stock']);
                if ($row['month_year'] === $selected_month) $monthly_snapshots[$row['global_stock_id']] = true;
            }
        }

        $daily_list = $this->model->getDailyValues($store_id, $selected_month_param);

        foreach ($daily_list as $row) {
            $day = (int)$row['day_date'];
            if (isset($stocks[$row['global_stock_id']]['daily'][$day])) {
                $id = $row['global_stock_id'];
                $in = globalStockReadUnits($row['stock_in']); $out = globalStockReadUnits($row['stock_out']);
                $stocks[$id]['daily'][$day]['sm'] = globalStockSum($stocks[$id]['daily'][$day]['sm'], $in);
                $stocks[$id]['daily'][$day]['sk'] = globalStockSum($stocks[$id]['daily'][$day]['sk'], $out);
                if (!isset($monthly_snapshots[$id])) $stocks[$id]['sa_akhir'] = globalStockSum($stocks[$id]['sa_akhir'], $in - $out);
            }
        }

        foreach ($this->model->getTransferDailyTotals($store_id, $selected_month_param) as $row) {
            $id = $row['global_stock_id']; $day = (int)$row['day_date'];
            if (isset($stocks[$id]['daily'][$day])) {
                $stocks[$id]['daily'][$day]['transfer_in'] = globalStockSum($stocks[$id]['daily'][$day]['transfer_in'], globalStockReadUnits($row['stock_in']));
                $stocks[$id]['daily'][$day]['transfer_out'] = globalStockSum($stocks[$id]['daily'][$day]['transfer_out'], globalStockReadUnits($row['stock_out']));
            }
        }

        $grouped_stocks = [];
        $stock_rows = [];
        foreach ($stocks as $id => $s) {
            $s['sa_awal'] = globalStockNumber($s['sa_awal']);
            $s['sa_akhir'] = globalStockNumber($s['sa_akhir']);
            foreach ($s['daily'] as &$day) foreach ($day as &$value) $value = globalStockNumber($value);
            unset($day, $value);
            $stock_rows[] = $s;
            $cat_name = $s['category_name'];
            $item_name = $s['name'];

            if (!isset($grouped_stocks[$cat_name])) {
                $grouped_stocks[$cat_name] = [];
            }
            if (!isset($grouped_stocks[$cat_name][$item_name])) {
                $grouped_stocks[$cat_name][$item_name] = [];
            }
            $grouped_stocks[$cat_name][$item_name][$id] = $s;
        }

        return [
            'stock_rows' => $stock_rows,
            'categories' => $categories,
            'stocks_list' => $this->numericStockRows($stocks_list, ['current_stock']),
            'awal_list' => $this->numericStockRows($awal_list, ['initial_stock', 'final_stock']),
            'daily_list' => $this->numericStockRows($daily_list, ['stock_in', 'stock_out']),
            'grouped_stocks' => $grouped_stocks
        ];
    }

}
