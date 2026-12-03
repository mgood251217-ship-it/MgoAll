<?php
require_once __DIR__ . '/ProductHistoryController.php';
require_once __DIR__ . '/StoreController.php';
require_once __DIR__ . '/../../admin/controllers/MaklunReportController.php';

class MaklunController {
    private $db;

    public function __construct($db) { $this->db = $db; }

    private function stores() {
        $admin = (new ProductHistoryController($this->db))->getAdministrator();
        if (!$admin || trim((string)$admin['access']) === '') throw new InvalidArgumentException('Silakan login kembali.');
        return (new StoreController($this->db))->getStores($admin['access']);
    }

    private function date($value) {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if (!$date || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException('Tanggal tidak valid. Gunakan format YYYY-MM-DD.');
        return $value;
    }

    public function getData() {
        $stores = $this->stores();
        $store = filter_var($_GET['store_id'] ?? ($stores[0]['store_id'] ?? 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($store === false || ($stores && !in_array($store, array_map('intval', array_column($stores, 'store_id')), true)) || (!$stores && $store)) throw new InvalidArgumentException('Toko tidak tersedia untuk akun Anda.');
        $start = $this->date($_GET['start_date'] ?? date('Y-m-d'));
        $end = $this->date($_GET['end_date'] ?? date('Y-m-d'));
        if ($start > $end) throw new InvalidArgumentException('Tanggal awal tidak boleh melewati tanggal akhir.');
        $tab = $_GET['tab'] ?? 'masuk';
        if (!in_array($tab, ['masuk', 'keluar'], true)) throw new InvalidArgumentException('Jenis maklun tidak valid.');
        $destinations = $tab === 'keluar' ? (new StoreController($this->db))->getStores('ALL') : [];
        $report = $store ? (new MaklunReportController(new Report($this->db)))->getData($store, $start . ' 00:00:00', $end . ' 23:59:59') : ['maklunIn' => [], 'maklunOut' => []];
        $counts = ['masuk' => count($report['maklunIn']), 'keluar' => count($report['maklunOut'])];
        $rows = $report[$tab === 'masuk' ? 'maklunIn' : 'maklunOut'];
        $total = array_sum(array_column($rows, 'jumlah_harga_calc'));
        $limit = 50; $totalPages = max(1, (int)ceil(count($rows) / $limit));
        $page = min($totalPages, max(1, (int)($_GET['page'] ?? 1)));
        $rows = array_slice($rows, ($page - 1) * $limit, $limit);
        return compact('destinations', 'stores', 'store', 'start', 'end', 'tab', 'rows', 'counts', 'total', 'page', 'totalPages');
    }
}
