<?php
require_once __DIR__ . '/../models/GlobalStock.php';
require_once __DIR__ . '/../functions/helpers.php';
require_once __DIR__ . '/../functions/globalStockNumbers.php';
require_once __DIR__ . '/../functions/cacheHelpers.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';

class GlobalStockController {
    private $globalStockModel;
    private $koneksi;
    private $authMiddleware;

    public function __construct($koneksi) {
        $this->koneksi = $koneksi;
        $this->authMiddleware = new AuthMiddleware($koneksi);
        $this->globalStockModel = new GlobalStock($koneksi);
    }

    private function requireStore() {
        global $store_id;
        if (!filter_var($store_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            http_response_code(403);
            send_json_response(false, 'Sesi cabang tidak valid. Silakan login kembali.');
        }
    }

    private function requireCatalogAccess() {
        $this->requireStore();
        if (!$this->authMiddleware->isAdminOrManager()) {
            http_response_code(403);
            send_json_response(false, 'Akses ditolak. Pengelolaan kategori/barang serta impor dan ekspor hanya untuk ADMIN atau MANAGER.');
        }
    }

    private function catalogData($stock = false) {
        $this->requireCatalogAccess();
        global $store_id;
        $data = (object)['store_id' => $store_id, 'id' => $_POST['id'] ?? 0];
        $data->name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
        if ($data->name === '') {
            http_response_code(400);
            send_json_response(false, 'Nama wajib diisi.');
        }
        if ($stock) {
            $data->size = $_POST['size'] ?? '';
            $data->price = moneyInputDecimal(($_POST['price'] ?? '') === '' ? '0' : $_POST['price']);
            if (!is_string($data->size) || $data->price === null || moneyCents($data->price) < 0) {
                http_response_code(400);
                send_json_response(false, 'Ukuran atau harga barang tidak valid.');
            }
            $data->size = trim($data->size);
            $data->category_id = $data->global_stock_category_id = $_POST['category_id'] ?? 0;
        }
        return $data;
    }

    private function saveCatalog($operation, $message, $stock_id = null, $category_id = null) {
        $this->requireCatalogAccess();
        global $store_id;
        if ($stock_id !== null) $this->requireStock($stock_id, $store_id);
        if ($category_id !== null) $this->requireCategory($category_id, $store_id);
        $transaction = false;
        try {
            if (!$this->koneksi->begin_transaction()) throw new RuntimeException('Transaksi gagal dimulai.');
            $transaction = true;
            if (count($this->globalStockModel->lockTransferStores($store_id, $store_id)) !== 1) throw new RuntimeException('Cabang tidak tersedia.');
            if (($stock_id !== null && !$this->globalStockModel->getGlobalStocksByStoreId($stock_id, $store_id, true))
                || ($category_id !== null && !$this->globalStockModel->getCategory($category_id, $store_id, true))) {
                throw new OutOfBoundsException('Barang atau kategori sudah tidak tersedia. Muat ulang data.');
            }
            if (!$operation() || !$this->koneksi->commit()) throw new RuntimeException('Perubahan gagal disimpan.');
            $transaction = false;
        } catch (Throwable $e) {
            if ($transaction) $this->koneksi->rollback();
            error_log('Global stock catalog: ' . $e->getMessage());
            http_response_code($e instanceof OutOfBoundsException ? 404 : ($e instanceof DomainException ? 409 : 500));
            send_json_response(false, $e instanceof OutOfBoundsException || $e instanceof DomainException ? $e->getMessage() : 'Perubahan gagal disimpan. Seluruh perubahan dibatalkan.');
        }
        try { updateStoreCache($store_id, 'global_stocks'); }
        catch (Throwable $e) {
            error_log('Global stock catalog cache: ' . $e->getMessage());
            send_json_response(true, $message . ' Cache belum diperbarui. Gunakan Refresh.', ['cache_updated' => false]);
        }
        send_json_response(true, $message, ['cache_updated' => true]);
    }

    private function readStock($operation) {
        try { return $operation(); }
        catch (Throwable $e) {
            error_log('Read global stock: ' . $e->getMessage());
            http_response_code(500);
            send_json_response(false, 'Data stok belum dapat dimuat. Silakan coba lagi.');
        }
    }

    private function numericStockRows($rows, $columns) {
        foreach ($rows as &$row) foreach ($columns as $column) $row[$column] = globalStockNumber(globalStockReadUnits($row[$column]));
        unset($row);
        return $rows;
    }

    private function selectedMonth() {
        $month = $_GET['month'] ?? date('Y-m');
        if (!is_string($month) || !preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $month) || (int)substr($month, 0, 4) < 1000) {
            http_response_code(400);
            send_json_response(false, 'Bulan tidak valid. Gunakan format YYYY-MM.');
        }
        return $month;
    }

    private function requireCategory($id, $store_id) {
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id || !$this->globalStockModel->getCategory($id, $store_id)) {
            http_response_code(404);
            send_json_response(false, 'Kategori tidak ditemukan di cabang ini.');
        }
    }

    private function requireStock($id, $store_id) {
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $stock = $id ? $this->globalStockModel->getGlobalStocksByStoreId($id, $store_id) : null;
        if (!$stock) {
            http_response_code(404);
            send_json_response(false, 'Barang tidak ditemukan di cabang ini.');
        }
        return $stock;
    }

    public function index() {
        $this->requireStore();
        $selected_month = $this->selectedMonth();
        $days_in_month = date('t', strtotime($selected_month . '-01'));

        $available_stores = $this->getAvailableStores();
        $other_stores_stocks = $this->getOtherStoresStocks();
        $deliveries = $this->getDeliveries();
        $categories = $this->getCategories();

        $stock_data = $this->getGroupedStocks($categories);

        return [
            'days_in_month' => $days_in_month,
            'available_stores' => $available_stores,
            'other_stores_stocks' => $other_stores_stocks,
            'deliveries' => $deliveries,
            'categories' => $categories,
            'stocks_list' => $stock_data['stocks_list'],
            'awal_list' => $stock_data['awal_list'],
            'daily_list' => $stock_data['daily_list'],
            'grouped_stocks' => $stock_data['grouped_stocks']
        ];
    }

    public function getAvailableStores() {
        $this->requireStore();
        global $store_id;

        return $this->readStock(function () use ($store_id) { return $this->globalStockModel->getAvailableStores($store_id); });
    }

    public function getOtherStoresStocks() {
        $this->requireStore();
        global $store_id;

        return $this->readStock(function () use ($store_id) { return $this->globalStockModel->getOtherStoresStocks($store_id); });
    }

    public function getDeliveries() {
        $this->requireStore();
        global $store_id;
        $selected_month = $this->selectedMonth();
        $selected_month_param = $selected_month . '%';

        return $this->readStock(function () use ($store_id, $selected_month_param) {
            return $this->numericStockRows($this->globalStockModel->getDeliveries($store_id, $selected_month_param), ['qty']);
        });
    }

    public function getCategories() {
        $this->requireStore();
        global $store_id;

        return $this->readStock(function () use ($store_id) { return $this->globalStockModel->getCategories($store_id); });
    }

    public function getGroupedStocks($categories = null) {
        $this->requireStore();
        return $this->readStock(function () use ($categories) {
            if (!$this->koneksi->begin_transaction()) throw new RuntimeException('Pembacaan stok gagal dimulai.');
            try {
                $data = $this->groupedStocks($categories);
                if (!$this->koneksi->commit()) throw new RuntimeException('Pembacaan stok gagal diselesaikan.');
                return $data;
            } catch (Throwable $e) {
                $this->koneksi->rollback();
                throw $e;
            }
        });
    }

    private function groupedStocks($categories = null) {
        global $store_id;
        $selected_month = $this->selectedMonth();
        $days_in_month = (int)date('t', strtotime($selected_month . '-01'));
        $selected_month_param = $selected_month . '%';

        $categories = $categories ?? $this->globalStockModel->getCategories($store_id);
        $stocks_list = $this->globalStockModel->getStocks($store_id);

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

        $awal_list = $this->globalStockModel->getMonthlyValues($store_id, $selected_month);

        $monthly_snapshots = [];
        foreach ($awal_list as $row) {
            if (isset($stocks[$row['global_stock_id']])) {
                $stocks[$row['global_stock_id']]['sa_awal'] = globalStockReadUnits($row['initial_stock']);
                $stocks[$row['global_stock_id']]['sa_akhir'] = globalStockReadUnits($row['final_stock']);
                if ($row['month_year'] === $selected_month) $monthly_snapshots[$row['global_stock_id']] = true;
            }
        }

        $daily_list = $this->globalStockModel->getDailyValues($store_id, $selected_month_param);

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

        foreach ($this->globalStockModel->getTransferDailyTotals($store_id, $selected_month_param) as $row) {
            $id = $row['global_stock_id']; $day = (int)$row['day_date'];
            if (isset($stocks[$id]['daily'][$day])) {
                $stocks[$id]['daily'][$day]['transfer_in'] = globalStockSum($stocks[$id]['daily'][$day]['transfer_in'], globalStockReadUnits($row['stock_in']));
                $stocks[$id]['daily'][$day]['transfer_out'] = globalStockSum($stocks[$id]['daily'][$day]['transfer_out'], globalStockReadUnits($row['stock_out']));
            }
        }

        $grouped_stocks = [];
        foreach ($stocks as $id => $s) {
            $s['sa_awal'] = globalStockNumber($s['sa_awal']);
            $s['sa_akhir'] = globalStockNumber($s['sa_akhir']);
            foreach ($s['daily'] as &$day) foreach ($day as &$value) $value = globalStockNumber($value);
            unset($day, $value);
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
            'categories' => $categories,
            'stocks_list' => $this->numericStockRows($stocks_list, ['current_stock']),
            'awal_list' => $this->numericStockRows($awal_list, ['initial_stock', 'final_stock']),
            'daily_list' => $this->numericStockRows($daily_list, ['stock_in', 'stock_out']),
            'grouped_stocks' => $grouped_stocks
        ];
    }

    public function getStockByStoreId() {
        $this->requireStore();
        $target = filter_var($_GET['store_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$target) { http_response_code(404); send_json_response(false, 'Cabang tujuan tidak ditemukan.'); }
        return $this->readStock(function () use ($target) { return $this->globalStockModel->getStockByStoreId($target); });
    }

    public function createCategory() {
        $data = $this->catalogData();
        $this->saveCatalog(function () use ($data) { return $this->globalStockModel->createGlobalStockCategory($data); }, 'Kategori berhasil ditambahkan.');
    }

    public function updateCategory() {
        $data = $this->catalogData();
        $this->saveCatalog(function () use ($data) { return $this->globalStockModel->updateGlobalStockCategory($data); }, 'Kategori berhasil diperbarui.', null, $data->id);
    }

    public function deleteCategory() {
        global $store_id;
        $id = $_POST['id'] ?? 0;
        $this->saveCatalog(function () use ($id, $store_id) {
            $items = $this->globalStockModel->getCategoryStockIds($id, $store_id);
            $this->globalStockModel->deleteCategoryStockHistory(array_column($items, 'id'), $store_id);
            return $this->globalStockModel->deleteCategoryStocks($id, $store_id) && $this->globalStockModel->deleteCategory($id, $store_id);
        }, 'Kategori dan seluruh barang di dalamnya berhasil dihapus.', null, $id);
    }

    public function createStock() {
        $data = $this->catalogData(true);
        $this->saveCatalog(function () use ($data) { return $this->globalStockModel->createGlobalStock($data); }, 'Barang stok berhasil ditambahkan.', null, $data->category_id);
    }

    public function updateStock() {
        $data = $this->catalogData(true);
        $this->saveCatalog(function () use ($data) { return $this->globalStockModel->updateGlobalStock($data); }, 'Barang stok berhasil diperbarui.', $data->id, $data->category_id);
    }

    public function deleteStock() {
        global $store_id;
        $id = $_POST['id'] ?? 0;
        $this->saveCatalog(function () use ($id, $store_id) {
            $this->globalStockModel->deleteStockHistory($id, $store_id);
            return $this->globalStockModel->deleteStock($id, $store_id);
        }, 'Barang beserta riwayatnya berhasil dihapus.', $id);
    }

    public function sendStock() {
        $this->requireStore();
        global $store_id;
        $global_stock_id = filter_var($_POST['global_stock_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $to_store_id = $_POST['to_store_id'] ?? null;
        $to_global_stock_id_input = $_POST['to_global_stock_id'] ?? null;
        $qty = $_POST['qty'] ?? null;
        $date = $_POST['date'] ?? '';

        $qty_units = globalStockUnits($qty, true);
        if ($qty_units === null || $qty_units <= 0) {
            http_response_code(400);
            send_json_response(false, 'Jumlah pengiriman harus berupa angka lebih dari 0, maksimal 4 angka desimal.');
        }
        $qty = globalStockDecimal($qty_units);
        if (!is_string($date) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
            || (int)$parts[1] < 1000 || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
            http_response_code(400);
            send_json_response(false, 'Tanggal pengiriman tidak valid. Gunakan format YYYY-MM-DD.');
        }
        $month_year = substr($date, 0, 7);
        if (!$global_stock_id) {
            http_response_code(400);
            send_json_response(false, 'Pilih barang pengirim yang valid.');
        }
        $this->requireStock($global_stock_id, $store_id);
        $to_store_id = filter_var($to_store_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$to_store_id || !$this->globalStockModel->getStore($to_store_id)) {
            http_response_code(404);
            send_json_response(false, 'Cabang tujuan tidak ditemukan.');
        }
        if ($to_store_id === (int)$store_id) {
            http_response_code(400);
            send_json_response(false, 'Cabang tujuan harus berbeda dari cabang pengirim.');
        }
        // Tujuan boleh cabang lain, tetapi barang penerimanya wajib milik cabang tersebut.
        if ($to_global_stock_id_input !== 'NEW') $this->requireStock($to_global_stock_id_input, $to_store_id);

        $transaction = false;
        try {
            if (!$this->koneksi->begin_transaction()) throw new RuntimeException('Transaksi pengiriman gagal dimulai.');
            $transaction = true;
            // Urutan kunci cabang selalu sama, termasuk pengiriman berlawanan arah.
            $stores = $this->globalStockModel->lockTransferStores($store_id, $to_store_id);
            if (count($stores) !== count(array_unique([(int)$store_id, $to_store_id]))) throw new RuntimeException('Cabang pengiriman berubah. Muat ulang data.');
            $item = $this->globalStockModel->getGlobalStocksByStoreId($global_stock_id, $store_id, true);
            if (!$item) throw new RuntimeException('Barang pengirim sudah tidak tersedia.');

            if ($to_global_stock_id_input === 'NEW') {
                $category = $this->globalStockModel->findDestinationCategory($to_store_id, $item['cat_name']);
                $to_cat_id = $category ? (int)$category['id']
                    : $this->globalStockModel->createDestinationCategory($to_store_id, $item['cat_name']);
                if (!$to_cat_id) throw new RuntimeException('Kategori tujuan gagal dibuat.');
                $to_global_stock_id = $this->globalStockModel->createDestinationStock($to_store_id, $to_cat_id, $item);
                if (!$to_global_stock_id) throw new RuntimeException('Barang tujuan gagal dibuat.');
            } else {
                $to_global_stock_id = (int)$to_global_stock_id_input;
                if (!$this->globalStockModel->getGlobalStocksByStoreId($to_global_stock_id, $to_store_id, true)) {
                    throw new RuntimeException('Barang tujuan sudah tidak tersedia.');
                }
            }

            if (!$this->globalStockModel->createDelivery($store_id, $to_store_id, $global_stock_id, $to_global_stock_id, $qty, $date)) {
                throw new RuntimeException('Riwayat pengiriman gagal disimpan.');
            }

            $sender = $this->globalStockModel->getDailyStock($global_stock_id, $store_id, $date, 'out');
            $saved = $sender
                ? $this->globalStockModel->updateDailyStockOut($sender['id'], globalStockDecimal(globalStockSum(globalStockReadUnits($sender['stock_out']), $qty_units)))
                : $this->globalStockModel->createDailyStockOut($global_stock_id, $store_id, $qty, $date);
            if (!$saved) throw new RuntimeException('Stok keluar gagal disimpan.');

            $receiver = $this->globalStockModel->getDailyStock($to_global_stock_id, $to_store_id, $date, 'in');
            $saved = $receiver
                ? $this->globalStockModel->updateDailyStockIn($receiver['id'], globalStockDecimal(globalStockSum(globalStockReadUnits($receiver['stock_in']), $qty_units)))
                : $this->globalStockModel->createDailyStockIn($to_global_stock_id, $to_store_id, $qty, $date);
            if (!$saved) throw new RuntimeException('Stok masuk gagal disimpan.');

            if (!$this->recalculateStock($global_stock_id, $store_id, $month_year)
                || !$this->recalculateStock($to_global_stock_id, $to_store_id, $month_year)) {
                throw new RuntimeException('Saldo stok gagal diperbarui.');
            }
            if (!$this->koneksi->commit()) throw new RuntimeException('Pengiriman gagal disimpan.');
            $transaction = false;
        } catch (Throwable $e) {
            if ($transaction) $this->koneksi->rollback();
            error_log('Send global stock: ' . $e->getMessage());
            http_response_code($e instanceof DomainException ? 409 : 500);
            send_json_response(false, $e instanceof DomainException ? $e->getMessage() : 'Pengiriman gagal. Seluruh perubahan dibatalkan. Silakan coba lagi.');
        }

        $cache_updated = true;
        foreach (array_unique([(int)$store_id, $to_store_id]) as $cache_store_id) {
            try { updateStoreCache($cache_store_id, 'global_stocks'); }
            catch (Throwable $e) {
                $cache_updated = false;
                error_log('Send global stock cache, store ' . $cache_store_id . ': ' . $e->getMessage());
            }
        }
        if (!$cache_updated) {
            send_json_response(true, 'Barang sudah dikirim, tetapi cache sebagian cabang belum diperbarui. Gunakan Refresh atau Update Cache.', ['cache_updated' => false]);
        }
        send_json_response(true, 'Barang berhasil dikirim dan terhubung dengan stok toko tujuan.', ['cache_updated' => true]);
    }

    public function updateDailyStock() {
        $this->requireStore();
        global $store_id;
        $global_stock_id = $_POST['global_stock_id'] ?? 0;
        $stock_in = $_POST['stock_in'] ?? '';
        $stock_out = $_POST['stock_out'] ?? '';
        $date = $_POST['date'] ?? '';
        $mode = $_POST['stock_mode'] ?? 'total';
        foreach ([$stock_in, $stock_out] as $value) {
            $units = globalStockUnits($value, true);
            if ($units === null || $units < 0) {
                http_response_code(400);
                send_json_response(false, 'Stok masuk dan keluar harus berupa angka 0 atau lebih, maksimal 4 angka desimal.');
            }
        }
        if (!is_string($date) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
            || (int)$parts[1] < 1000 || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) || !in_array($mode, ['manual', 'total'], true)) {
            http_response_code(400);
            send_json_response(false, 'Tanggal atau jenis pembaruan stok tidak valid.');
        }
        $this->requireStock($global_stock_id, $store_id);
        $global_stock_id = (int)$global_stock_id;
        $stock_in = globalStockUnits($stock_in, true); $stock_out = globalStockUnits($stock_out, true);
        $transaction = false;
        try {
            if (!$this->koneksi->begin_transaction()) throw new RuntimeException('Transaksi stok gagal dimulai.');
            $transaction = true;
            // Memakai kunci yang sama dengan pengiriman agar pembaruan tidak saling menimpa.
            if (count($this->globalStockModel->lockTransferStores($store_id, $store_id)) !== 1
                || !$this->globalStockModel->getGlobalStocksByStoreId($global_stock_id, $store_id, true)) {
                throw new RuntimeException('Barang sudah tidak tersedia.');
            }
            $transfers = $this->globalStockModel->getTransferTotals($global_stock_id, $store_id, $date);
            $transfer_in = globalStockReadUnits($transfers['stock_in']); $transfer_out = globalStockReadUnits($transfers['stock_out']);
            if ($mode === 'manual') {
                $stock_in = globalStockSum($stock_in, $transfer_in); $stock_out = globalStockSum($stock_out, $transfer_out);
            } else {
                // Aplikasi lama tetap mengirim total; jumlah pengiriman dilindungi.
                if ($stock_in < $transfer_in || $stock_out < $transfer_out) {
                    throw new DomainException('Total stok tidak boleh lebih kecil dari jumlah pengiriman antar cabang. Muat ulang data dan ubah stok manual saja.');
                }
            }
            $stock_in = globalStockDecimal($stock_in); $stock_out = globalStockDecimal($stock_out);
            $daily = $this->globalStockModel->getDailyStock($global_stock_id, $store_id, $date);
            $saved = $daily
                ? $this->globalStockModel->updateDailyStock($daily['id'], $stock_in, $stock_out)
                : $this->globalStockModel->createDailyStock($global_stock_id, $store_id, $stock_in, $stock_out, $date);
            if (!$saved || !$this->recalculateStock($global_stock_id, $store_id, substr($date, 0, 7))) {
                throw new RuntimeException('Perubahan stok gagal disimpan.');
            }
            if (!$this->koneksi->commit()) throw new RuntimeException('Perubahan stok gagal disimpan.');
            $transaction = false;
        } catch (Throwable $e) {
            if ($transaction) $this->koneksi->rollback();
            error_log('Update daily global stock: ' . $e->getMessage());
            http_response_code($e instanceof InvalidArgumentException || $e instanceof DomainException ? 409 : 500);
            send_json_response(false, $e instanceof InvalidArgumentException || $e instanceof DomainException ? $e->getMessage() : 'Stok gagal diperbarui. Seluruh perubahan dibatalkan.');
        }
        try { updateStoreCache($store_id, 'global_stocks'); }
        catch (Throwable $e) {
            error_log('Update daily global stock cache: ' . $e->getMessage());
            send_json_response(true, 'Stok sudah diperbarui, tetapi cache belum diperbarui. Gunakan Update Cache.');
        }
        send_json_response(true, 'Data stok berhasil diperbarui.');
    }

    private function recalculateStock($stock_id, $store_id, $month_year) {
        $previous = $this->globalStockModel->getPreviousMonthlyValue($stock_id, $store_id, $month_year);
        $prev_final = $previous ? globalStockDecimal(globalStockReadUnits($previous['final_stock'])) : '0.0000';
        if (!$this->globalStockModel->getMonthlyValue($stock_id, $store_id, $month_year)) {
            if (!$this->globalStockModel->createMonthlyValue($stock_id, $store_id, $month_year, $prev_final)) return false;
        }

        $months = $this->globalStockModel->getMonthlyValuesFrom($stock_id, $store_id, $month_year);
        $running_initial = $previous ? globalStockReadUnits($previous['final_stock']) : null;
        foreach ($months as $month) {
            if ($running_initial !== null) {
                $m_initial = $running_initial;
                if (!$this->globalStockModel->updateMonthlyInitial($month['id'], globalStockDecimal($m_initial))) return false;
            } else {
                $m_initial = globalStockReadUnits($month['initial_stock']);
            }

            $sums = $this->globalStockModel->getMonthlyMovementTotals($stock_id, $store_id, $month['month_year'] . '%');
            $m_final = globalStockSum($m_initial, globalStockReadUnits($sums['sm']) - globalStockReadUnits($sums['sk']));
            if (!$this->globalStockModel->updateMonthlyFinal($month['id'], globalStockDecimal($m_final))) return false;
            $running_initial = $m_final;
        }
        return $this->globalStockModel->updateCurrentStock($stock_id, $store_id);
    }

    public function exportCsv() {
        $this->requireCatalogAccess();
        global $store_id;
        $output = null; $csv = '';
        try {
            $result = $this->globalStockModel->getExportStocks($store_id);
            if (!$result) throw new RuntimeException('Data ekspor tidak dapat dibaca.');
            $output = fopen('php://temp', 'w+');
            if (!$output || fputcsv($output, ['Nama Kategori', 'Nama Barang', 'Ukuran', 'Harga Dasar'], ',', '"', '') === false) {
                throw new RuntimeException('File ekspor tidak dapat dibuat.');
            }
            while ($row = $result->fetch_assoc()) {
                if (fputcsv($output, [$row['cat_name'], $row['item_name'], $row['size'], $row['price']], ',', '"', '') === false) {
                    throw new RuntimeException('Penulisan CSV gagal.');
                }
            }
            if (!rewind($output)) throw new RuntimeException('CSV tidak dapat dibaca.');
            $csv = stream_get_contents($output);
            if ($csv === false) throw new RuntimeException('Pembacaan CSV gagal.');
        } catch (Throwable $e) {
            if (is_resource($output)) fclose($output);
            error_log('Export global stock CSV: ' . $e->getMessage());
            http_response_code(500);
            send_json_response(false, 'Ekspor CSV gagal. Tidak ada file yang dibuat.');
        }
        fclose($output);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="Master_Barang_' . date('Y-m-d') . '.csv"');
        echo $csv;
        exit;
    }

    public function importCsv() {
        $this->requireCatalogAccess();
        global $store_id;
        $upload = $_FILES['csv_file'] ?? null;
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            http_response_code(400);
            send_json_response(false, 'File CSV belum diterima atau gagal diunggah. Pilih file lalu coba lagi.');
        }
        $file = $upload['tmp_name'] ?? '';
        $name = $upload['name'] ?? '';
        if (!is_string($file) || !is_string($name) || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'csv' || !is_uploaded_file($file)) {
            http_response_code(400);
            send_json_response(false, 'Pilih file CSV yang valid.');
        }

        $handle = null; $transaction = false; $failure = null;
        $imported_count = $updated_count = $unchanged_count = 0;
        try {
            $handle = fopen($file, 'r');
            if (!$handle) throw new RuntimeException('File CSV tidak dapat dibaca.');
            $header = fgets($handle);
            if ($header === false) throw new InvalidArgumentException('File CSV kosong.');
            if (str_starts_with($header, "\xEF\xBB\xBF")) $header = substr($header, 3);
            $delimiter = null;
            foreach ([',', ';'] as $separator) {
                $columns = array_map(function ($value) { return strtolower(trim((string)$value)); }, str_getcsv($header, $separator, '"', ''));
                if ($columns === ['nama kategori', 'nama barang', 'ukuran', 'harga dasar']) { $delimiter = $separator; break; }
            }
            if ($delimiter === null) throw new InvalidArgumentException('Header CSV harus: Nama Kategori, Nama Barang, Ukuran, Harga Dasar. Gunakan format Export CSV dan encoding UTF-8.');
            if (!$this->koneksi->begin_transaction()) throw new RuntimeException('Transaksi impor gagal dimulai.');
            $transaction = true;
            if (count($this->globalStockModel->lockTransferStores($store_id, $store_id)) !== 1) throw new RuntimeException('Cabang tidak tersedia.');
            $categories = []; $row_number = 1;
            while (($data = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                $row_number++;
                $data = array_map(function ($value) { return trim((string)$value); }, $data);
                if (!array_filter($data, function ($value) { return $value !== ''; })) continue;
                if (count($data) !== 4 || $data[0] === '' || $data[1] === '') {
                    throw new InvalidArgumentException('Baris ' . $row_number . ': wajib empat kolom serta nama kategori dan barang.');
                }
                $price = str_replace(',', '.', $data[3]);
                $price = moneyInputDecimal($price === '' ? '0' : $price);
                if ($price === null || moneyCents($price) < 0) throw new InvalidArgumentException('Baris ' . $row_number . ': harga tidak valid. Gunakan angka seperti 5000 atau 5000.50 tanpa pemisah ribuan.');
                if (!isset($categories[$data[0]])) {
                    $category = $this->globalStockModel->findImportedCategory($store_id, $data[0]);
                    $categories[$data[0]] = $category ? (int)$category['id'] : $this->globalStockModel->createImportedCategory($store_id, $data[0]);
                    if (!$categories[$data[0]]) throw new RuntimeException('Kategori gagal disimpan.');
                }
                $category_id = $categories[$data[0]];
                $item = $this->globalStockModel->findImportedStock($store_id, $category_id, $data[1], $data[2]);
                if (!$item) {
                    if (!$this->globalStockModel->createImportedStock($store_id, $category_id, $data[1], $data[2], $price)) throw new RuntimeException('Barang gagal disimpan.');
                    $imported_count++;
                } elseif (moneyCents($price) > 0 && moneyCents($price) !== moneyCents($item['price'])) {
                    if (!$this->globalStockModel->updateImportedPrice($item['id'], $price, $store_id)) throw new RuntimeException('Harga gagal diperbarui.');
                    $updated_count++;
                } else {
                    $unchanged_count++;
                }
            }
            if (!feof($handle)) throw new RuntimeException('Pembacaan CSV terputus.');
            if ($imported_count + $updated_count + $unchanged_count === 0) throw new InvalidArgumentException('CSV tidak berisi data barang.');
            if (!$this->koneksi->commit()) throw new RuntimeException('Impor gagal disimpan.');
            $transaction = false;
        } catch (Throwable $e) {
            if ($transaction) $this->koneksi->rollback();
            if (!($e instanceof InvalidArgumentException)) error_log('Import global stock CSV: ' . $e->getMessage());
            $failure = $e;
        } finally {
            if (is_resource($handle)) fclose($handle);
        }
        if ($failure) {
            http_response_code($failure instanceof InvalidArgumentException ? 400 : 500);
            send_json_response(false, $failure instanceof InvalidArgumentException ? $failure->getMessage() . ' Tidak ada perubahan yang disimpan.' : 'Impor gagal. Seluruh perubahan dibatalkan.');
        }
        $message = 'Impor selesai: ' . $imported_count . ' barang baru, ' . $updated_count . ' harga diperbarui, ' . $unchanged_count . ' tidak berubah.';
        $cache_updated = true;
        if ($imported_count + $updated_count > 0) try { updateStoreCache($store_id, 'global_stocks'); }
        catch (Throwable $e) {
            $cache_updated = false;
            error_log('Import global stock CSV cache: ' . $e->getMessage());
            $message .= ' Cache belum diperbarui. Gunakan Refresh.';
        }
        $_SESSION['success'] = $message;
        send_json_response(true, $message, compact('imported_count', 'updated_count', 'unchanged_count', 'cache_updated'));
    }
}
