<?php
require_once __DIR__ . '/ProductHistoryController.php';
require_once __DIR__ . '/../../admin/models/LoginActivity.php';

class LoginActivityController {
    const SOURCES = ['WEB' => 'Website', 'DESKTOP' => 'Desktop', 'MOBILE' => 'Mobile'];

    private $db;
    private $model;

    public function __construct($db) {
        $this->db = $db;
        $this->model = new LoginActivity($db);
    }

    public function canView() {
        return (new ProductHistoryController($this->db))->canView();
    }

    public function getData() {
        if (!$this->canView()) {
            throw new InvalidArgumentException('Halaman ini hanya untuk akun dengan akses ALL.');
        }

        $startDate = $this->dateFilter($_GET['start_date'] ?? date('Y-m-d'));
        $endDate = $this->dateFilter($_GET['end_date'] ?? date('Y-m-d'));
        if ($startDate > $endDate) {
            throw new InvalidArgumentException('Tanggal awal tidak boleh melewati tanggal akhir.');
        }

        $store = filter_var($_GET['store_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($store === false) {
            throw new InvalidArgumentException('Toko tidak valid.');
        }
        $source = $_GET['source'] ?? '';
        if ($source !== '' && (!is_string($source) || !isset(self::SOURCES[$source]))) {
            throw new InvalidArgumentException('Sumber login tidak valid.');
        }

        $stores = $this->model->getStores();
        $storeIds = array_map('intval', array_column($stores, 'store_id'));
        if ($store && !in_array($store, $storeIds, true)) {
            throw new InvalidArgumentException('Toko tidak ditemukan.');
        }

        $start = $startDate->format('Y-m-d');
        $end = $endDate->format('Y-m-d');
        $from = $start . ' 00:00:00';
        $until = $endDate->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        $limit = 50;
        $total = $this->model->count($from, $until, $store, $source);
        $totalPages = max(1, (int)ceil($total / $limit));
        $page = min(max(1, (int)($_GET['page'] ?? 1)), $totalPages);
        $rows = $this->model->getRows($from, $until, $store, $source, $limit, ($page - 1) * $limit);

        return compact('stores', 'store', 'source', 'start', 'end', 'page', 'limit', 'total', 'totalPages', 'rows');
    }

    private function dateFilter($value) {
        if (!is_string($value)) {
            throw new InvalidArgumentException('Tanggal tidak valid.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Tanggal tidak valid. Gunakan format YYYY-MM-DD.');
        }
        return $date;
    }
}
