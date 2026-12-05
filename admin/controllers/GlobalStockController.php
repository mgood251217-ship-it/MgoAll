<?php
require_once __DIR__ . '/../models/GlobalStock.php';
require_once __DIR__ . '/GlobalStockReportController.php';
require_once __DIR__ . '/../functions/helpers.php';
require_once __DIR__ . '/../functions/globalStockNumbers.php';
require_once __DIR__ . '/../functions/cacheHelpers.php';

class GlobalStockController {
    private $globalStockModel;
    private $koneksi;

    public function __construct($koneksi) {
        $this->koneksi = $koneksi;
        $this->globalStockModel = new GlobalStock($koneksi);
    }

    private function requireStore() {
        global $store_id;
        if (!filter_var($store_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            http_response_code(403);
            send_json_response(false, 'Sesi cabang tidak valid. Silakan login kembali.');
        }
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
        global $store_id;
        return $this->readStock(function () use ($categories, $store_id) {
            $data = (new GlobalStockReportController($this->koneksi))->getData($store_id, $this->selectedMonth(), $categories);
            unset($data['stock_rows']);
            return $data;
        });
    }

    public function getStockByStoreId() {
        $this->requireStore();
        $target = filter_var($_GET['store_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$target) { http_response_code(404); send_json_response(false, 'Cabang tujuan tidak ditemukan.'); }
        return $this->readStock(function () use ($target) { return $this->globalStockModel->getStockByStoreId($target); });
    }

    public function sendStock() {
        $this->requireStore();
        global $store_id;
        $global_stock_id = filter_var($_POST['global_stock_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $to_store_id = $_POST['to_store_id'] ?? null;
        $to_global_stock_id_input = $_POST['to_global_stock_id'] ?? null;
        $automatic = ($_POST['stock_destination_mode'] ?? '') === 'global';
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
        $source = $this->requireStock($global_stock_id, $store_id);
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
        if (!$automatic && empty($source['global_stock_master_id']) && $to_global_stock_id_input === 'NEW') {
            http_response_code(400);
            send_json_response(false, 'Barang dan kategori baru dikelola melalui Center. Pilih barang tujuan yang sudah tersedia.');
        }
        if (!$automatic && empty($source['global_stock_master_id'])) $this->requireStock($to_global_stock_id_input, $to_store_id);

        $transaction = false;
        try {
            if (!$this->koneksi->begin_transaction()) throw new RuntimeException('Transaksi pengiriman gagal dimulai.');
            $transaction = true;
            // Urutan kunci cabang selalu sama, termasuk pengiriman berlawanan arah.
            $stores = $this->globalStockModel->lockTransferStores($store_id, $to_store_id);
            if (count($stores) !== count(array_unique([(int)$store_id, $to_store_id]))) throw new RuntimeException('Cabang pengiriman berubah. Muat ulang data.');
            $item = $this->globalStockModel->getGlobalStocksByStoreId($global_stock_id, $store_id, true);
            if (!$item) throw new RuntimeException('Barang pengirim sudah tidak tersedia.');

            $master = (int)($item['global_stock_master_id'] ?? 0);
            if ($automatic && !$master) throw new DomainException('Barang pengirim belum terhubung ke Master Stok Opname. Hubungkan melalui Center terlebih dahulu.');
            $to_global_stock_id = $master
                ? $this->globalStockModel->getMasterDestination($to_store_id, $master)
                : (int)$to_global_stock_id_input;
            if ($master && !$automatic && $to_global_stock_id_input !== null && (string)$to_global_stock_id_input !== (string)$to_global_stock_id) throw new DomainException('Barang tujuan berbeda dengan hubungan Master Stok Opname. Muat ulang data dan pilih barang yang terhubung.');
            $destination = $this->globalStockModel->getGlobalStocksByStoreId($to_global_stock_id, $to_store_id, true);
            if (!$destination) {
                throw new RuntimeException('Barang tujuan sudah tidak tersedia.');
            }
            if ($item['unit_type'] !== $destination['unit_type']) throw new DomainException('Satuan barang asal dan tujuan berbeda (' . $item['unit_type'] . ' dan ' . $destination['unit_type'] . '). Sesuaikan satuannya di Center terlebih dahulu.');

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
                $m_initial = globalStockSum($running_initial, globalStockReadUnits($month['opening_adjustment']));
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
}
