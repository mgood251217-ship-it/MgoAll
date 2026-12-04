<?php
require_once __DIR__ . '/../models/GlobalStock.php';
require_once __DIR__ . '/../functions/helpers.php';
require_once __DIR__ . '/../functions/cacheHelpers.php';

class GlobalStockController {
    private $globalStockModel;
    private $koneksi;

    public function __construct($koneksi) {
        $this->koneksi = $koneksi;
        $this->globalStockModel = new GlobalStock($koneksi);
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
        $selected_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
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
        global $store_id;

        return $this->globalStockModel->getAvailableStores($store_id);
    }

    public function getOtherStoresStocks() {
        global $store_id;

        return $this->globalStockModel->getOtherStoresStocks($store_id);
    }

    public function getDeliveries() {
        global $store_id;
        $selected_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
        $selected_month_param = $selected_month . '%';

        return $this->globalStockModel->getDeliveries($store_id, $selected_month_param);
    }

    public function getCategories() {
        global $store_id;

        return $this->globalStockModel->getCategories($store_id);
    }

    public function getGroupedStocks($categories = null) {
        global $store_id;
        $selected_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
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

            for ($i = 1; $i <= 31; $i++) {
                $stocks[$id]['daily'][$i] = ['sm' => 0, 'sk' => 0, 'transfer_in' => 0, 'transfer_out' => 0];
            }
        }

        $awal_list = $this->globalStockModel->getMonthlyValues($store_id, $selected_month);

        $monthly_snapshots = [];
        foreach ($awal_list as $row) {
            if (isset($stocks[$row['global_stock_id']])) {
                $stocks[$row['global_stock_id']]['sa_awal'] = $row['initial_stock'];
                $stocks[$row['global_stock_id']]['sa_akhir'] = $row['final_stock'];
                if ($row['month_year'] === $selected_month) $monthly_snapshots[$row['global_stock_id']] = true;
            }
        }

        $daily_list = $this->globalStockModel->getDailyValues($store_id, $selected_month_param);

        foreach ($daily_list as $row) {
            if (isset($stocks[$row['global_stock_id']])) {
                $day = (int)$row['day_date'];
                $stocks[$row['global_stock_id']]['daily'][$day]['sm'] += $row['stock_in'];
                $stocks[$row['global_stock_id']]['daily'][$day]['sk'] += $row['stock_out'];
                if (!isset($monthly_snapshots[$row['global_stock_id']])) {
                    $stocks[$row['global_stock_id']]['sa_akhir'] += $row['stock_in'] - $row['stock_out'];
                }
            }
        }

        foreach ($this->globalStockModel->getTransferDailyTotals($store_id, $selected_month_param) as $row) {
            $id = $row['global_stock_id']; $day = (int)$row['day_date'];
            if (isset($stocks[$id]['daily'][$day])) {
                $stocks[$id]['daily'][$day]['transfer_in'] += $row['stock_in'];
                $stocks[$id]['daily'][$day]['transfer_out'] += $row['stock_out'];
            }
        }

        $grouped_stocks = [];
        foreach ($stocks as $id => $s) {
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
            'stocks_list' => $stocks_list,
            'awal_list' => $awal_list,
            'daily_list' => $daily_list,
            'grouped_stocks' => $grouped_stocks
        ];
    }

    public function getStockByStoreId() {
        $store_id = isset($_GET['store_id']) ? $_GET['store_id'] : 0;

        return $this->globalStockModel->getStockByStoreId($store_id);
    }

    public function createCategory() {
        global $store_id;
        header('Content-Type: application/json');
        $data = new stdClass();
        $data->name = $_POST['name'] ?? '';
        $data->store_id = $store_id;

        if ($this->globalStockModel->createGlobalStockCategory($data)) {
            updateStoreCache($store_id, 'global_stocks');
            send_json_response(true, 'Kategori berhasil ditambahkan.');
        } else {
            send_json_response(false, 'Gagal menambahkan kategori.');
        }
        exit;
    }

    public function updateCategory() {
        header('Content-Type: application/json');

        global $store_id;
        $data = new stdClass();
        $data->id = $_POST['id'] ?? 0;
        $data->name = $_POST['name'] ?? '';
        $data->store_id = $store_id;
        $this->requireCategory($data->id, $store_id);

        if ($this->globalStockModel->updateGlobalStockCategory($data)) {
            updateStoreCache($store_id, 'global_stocks');
            send_json_response(true, 'Kategori berhasil diperbarui.');
        } else {
            send_json_response(false, 'Gagal memperbarui kategori.');
        }
        exit;
    }

    public function deleteCategory() {
        global $store_id;
        if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] != true) {
            echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Anda bukan admin.']);
            exit;
        }

        $id = (int) $_POST['id'];

        $this->requireCategory($id, $store_id);
        $items = $this->globalStockModel->getCategoryStockIds($id, $store_id);
        $this->globalStockModel->deleteCategoryStockHistory(array_column($items, 'id'), $store_id);
        $this->globalStockModel->deleteCategoryStocks($id, $store_id);

        if ($this->globalStockModel->deleteCategory($id, $store_id)) {
            updateStoreCache($store_id, 'global_stocks');
            send_json_response(true, "Kategori dan seluruh barang di dalamnya berhasil dihapus.");
        } else {
            send_json_response(false, "Gagal menghapus kategori");
        }
        exit;
    }

    public function createStock() {
        global $store_id;
        header('Content-Type: application/json');
        $data = new stdClass();
        $data->name = $_POST['name'] ?? '';
        $data->size = $_POST['size'] ?? '';
        $data->price = $_POST['price'] ?? 0;
        $data->global_stock_category_id = $_POST['category_id'] ?? 0;
        $data->store_id = $store_id ?? 0;
        $this->requireCategory($data->global_stock_category_id, $store_id);

        if ($this->globalStockModel->createGlobalStock($data)) {
            updateStoreCache($store_id, 'global_stocks');
            send_json_response(true, 'Barang stok berhasil ditambahkan.');
        } else {
            send_json_response(false, 'Gagal menambahkan barang stok.');
        }
        exit;
    }

    public function updateStock() {
        global $store_id;
        header('Content-Type: application/json');
        $data = new stdClass();
        $data->id = $_POST['id'] ?? 0;
        $data->name = $_POST['name'] ?? '';
        $data->size = $_POST['size'] ?? '';
        $data->price = $_POST['price'] ?? 0;
        $data->category_id = $_POST['category_id'] ?? 0;
        $data->store_id = $store_id;
        $this->requireStock($data->id, $store_id);
        $this->requireCategory($data->category_id, $store_id);

        if ($this->globalStockModel->updateGlobalStock($data)) {
            updateStoreCache($store_id, 'global_stocks');
            send_json_response(true, 'Barang stok berhasil diperbarui.');
        } else {
            send_json_response(false, 'Gagal memperbarui barang stok.');
        }
        exit;
    }

    public function deleteStock() {
        global $store_id;
        if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] != true) {
            echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Anda bukan admin.']);
            exit;
        }

        $id = (int) $_POST['id'];

        $this->requireStock($id, $store_id);
        $this->globalStockModel->deleteStockHistory($id, $store_id);
        if ($this->globalStockModel->deleteStock($id, $store_id)) {
            updateStoreCache($store_id, 'global_stocks');
            send_json_response(true, "Barang beserta riwayatnya berhasil dihapus.");
        } else {
            send_json_response(false, "Gagal menghapus barang");
        }
        exit;
    }

    public function sendStock() {
        global $store_id;
        $global_stock_id = filter_var($_POST['global_stock_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $to_store_id = $_POST['to_store_id'] ?? null;
        $to_global_stock_id_input = $_POST['to_global_stock_id'] ?? null;
        $qty = $_POST['qty'] ?? null;
        $date = $_POST['date'] ?? '';

        if (!is_scalar($qty) || is_bool($qty) || !is_numeric($qty) || !is_finite((float)$qty) || (float)$qty <= 0) {
            http_response_code(400);
            send_json_response(false, 'Jumlah pengiriman harus berupa angka lebih dari 0.');
        }
        $qty = (float)$qty;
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
                ? $this->globalStockModel->updateDailyStockOut($sender['id'], $sender['stock_out'] + $qty)
                : $this->globalStockModel->createDailyStockOut($global_stock_id, $store_id, $qty, $date);
            if (!$saved) throw new RuntimeException('Stok keluar gagal disimpan.');

            $receiver = $this->globalStockModel->getDailyStock($to_global_stock_id, $to_store_id, $date, 'in');
            $saved = $receiver
                ? $this->globalStockModel->updateDailyStockIn($receiver['id'], $receiver['stock_in'] + $qty)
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
            http_response_code(500);
            send_json_response(false, 'Pengiriman gagal. Seluruh perubahan dibatalkan. Silakan coba lagi.');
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
        global $store_id;
        $global_stock_id = $_POST['global_stock_id'] ?? 0;
        $stock_in = $_POST['stock_in'] ?? '';
        $stock_out = $_POST['stock_out'] ?? '';
        $date = $_POST['date'] ?? '';
        $mode = $_POST['stock_mode'] ?? 'total';
        foreach ([$stock_in, $stock_out] as $value) {
            if (!is_scalar($value) || is_bool($value) || !is_numeric($value) || !is_finite((float)$value) || (float)$value < 0) {
                http_response_code(400);
                send_json_response(false, 'Stok masuk dan keluar harus berupa angka 0 atau lebih.');
            }
        }
        if (!is_string($date) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
            || (int)$parts[1] < 1000 || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) || !in_array($mode, ['manual', 'total'], true)) {
            http_response_code(400);
            send_json_response(false, 'Tanggal atau jenis pembaruan stok tidak valid.');
        }
        $this->requireStock($global_stock_id, $store_id);
        $global_stock_id = (int)$global_stock_id;
        $stock_in = (float)$stock_in; $stock_out = (float)$stock_out;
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
            $transfer_in = (float)$transfers['stock_in']; $transfer_out = (float)$transfers['stock_out'];
            if ($mode === 'manual') {
                $stock_in += $transfer_in; $stock_out += $transfer_out;
            } else {
                // Aplikasi lama mengirim total. Lindungi pengiriman, termasuk selisih kecil akibat float.
                $tolerance = PHP_FLOAT_EPSILON * max(1, abs($stock_in), abs($stock_out), abs($transfer_in), abs($transfer_out)) * 8;
                if ($stock_in + $tolerance < $transfer_in || $stock_out + $tolerance < $transfer_out) {
                    throw new InvalidArgumentException('Total stok tidak boleh lebih kecil dari jumlah pengiriman antar cabang. Muat ulang data dan ubah stok manual saja.');
                }
                $stock_in = max($stock_in, $transfer_in); $stock_out = max($stock_out, $transfer_out);
            }
            if (!is_finite($stock_in) || !is_finite($stock_out)) throw new InvalidArgumentException('Jumlah stok terlalu besar.');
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
            http_response_code($e instanceof InvalidArgumentException ? 409 : 500);
            send_json_response(false, $e instanceof InvalidArgumentException ? $e->getMessage() : 'Stok gagal diperbarui. Seluruh perubahan dibatalkan.');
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
        $prev_final = $previous ? $previous['final_stock'] : 0;
        if (!$this->globalStockModel->getMonthlyValue($stock_id, $store_id, $month_year)) {
            if (!$this->globalStockModel->createMonthlyValue($stock_id, $store_id, $month_year, $prev_final)) return false;
        }

        $months = $this->globalStockModel->getMonthlyValuesFrom($stock_id, $store_id, $month_year);
        $running_initial = null;
        foreach ($months as $month) {
            if ($running_initial !== null) {
                $m_initial = $running_initial;
                if (!$this->globalStockModel->updateMonthlyInitial($month['id'], $m_initial)) return false;
            } else {
                $m_initial = $month['initial_stock'];
            }

            $sums = $this->globalStockModel->getMonthlyMovementTotals($stock_id, $store_id, $month['month_year'] . '%');
            $m_final = $m_initial + ($sums['sm'] ?? 0) - ($sums['sk'] ?? 0);
            if (!$this->globalStockModel->updateMonthlyFinal($month['id'], $m_final)) return false;
            $running_initial = $m_final;
        }
        return $this->globalStockModel->updateCurrentStock($stock_id, $store_id);
    }

    public function exportCsv() {
        global $store_id;
        if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] != true) {
            die("Akses ditolak.");
        }

        $filename = "Master_Barang_" . date('Y-m-d') . ".csv";

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'w');

        fputcsv($output, ['Nama Kategori', 'Nama Barang', 'Ukuran', 'Harga Dasar'], ",", '"', "");

        $result = $this->globalStockModel->getExportStocks($store_id);
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [
                $row['cat_name'],
                $row['item_name'],
                $row['size'],
                $row['price']
            ], ",", '"', "");
        }
        fclose($output);
        exit;

    }

    public function importCsv() {
        global $store_id;
        if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] != true || (int)$store_id < 1) {
            http_response_code(403);
            send_json_response(false, 'Akses impor CSV ditolak. Anda bukan administrator.');
        }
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
