<?php
require_once __DIR__ . '/ProductHistoryController.php';
require_once __DIR__ . '/StoreController.php';
require_once __DIR__ . '/AdministratorAccessController.php';
require_once __DIR__ . '/../../admin/functions/money.php';
require_once __DIR__ . '/../../admin/functions/cacheHelpers.php';
require_once __DIR__ . '/../../admin/controllers/GlobalStockReportController.php';

class CenterGlobalStockController {
    private $db;

    public function __construct($db) { $this->db = $db; }

    private function integerFilter($name, $default, $minimum) {
        $value = filter_var($_GET[$name] ?? $default, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
        if ($value === false) throw new InvalidArgumentException('Filter halaman tidak valid.');
        return $value;
    }

    private function stores() {
        $admin = (new ProductHistoryController($this->db))->getAdministrator();
        if (!$admin || trim((string)$admin['access']) === '') throw new DomainException('Silakan login kembali.');
        return (new StoreController($this->db))->getStores($admin['access']);
    }

    private function selectedStore($stores, $value) {
        $store = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($store === false || ($stores && !in_array($store, array_map('intval', array_column($stores, 'store_id')), true)) || (!$stores && $store)) {
            throw new DomainException('Toko tidak tersedia untuk akun Anda.');
        }
        return $store;
    }

    public function getData() {
        $stores = $this->stores();
        $store = $this->selectedStore($stores, $_GET['store_id'] ?? ($stores[0]['store_id'] ?? 0));
        $today = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $month = $_GET['month'] ?? $today->format('Y-m');
        if (!is_string($month) || !preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $month)) {
            throw new InvalidArgumentException('Bulan tidak valid.');
        }
        $tab = $_GET['tab'] ?? 'stok';
        if (!in_array($tab, ['stok', 'pengiriman'], true)) throw new InvalidArgumentException('Jenis laporan tidak valid.');
        $search = $_GET['search'] ?? '';
        if (!is_string($search) || strlen($search) > 200) throw new InvalidArgumentException('Pencarian terlalu panjang atau tidak valid.');
        $search = trim($search);
        $category = $this->integerFilter('category_id', 0, 0);

        $model = new GlobalStock($this->db);
        $categories = $store ? $model->getCategories($store) : [];
        $categoryNames = array_column($categories, 'name', 'id');
        if ($category && !isset($categoryNames[$category])) throw new InvalidArgumentException('Kategori tidak tersedia di toko ini.');
        $rows = [];
        if ($store && $tab === 'stok') {
            $report = (new GlobalStockReportController($this->db))->getData($store, $month, $categories);
            foreach ($report['stock_rows'] as $row) {
                $categoryId = (int)$row['global_stock_category_id'];
                if (!isset($categoryNames[$categoryId]) || ($category && $categoryId !== $category)) continue;
                if ($search !== '' && stripos($row['name'] . ' ' . $row['size'], $search) === false) continue;
                $rows[] = $row;
            }
        } elseif ($store) {
            foreach ($model->getDeliveries($store, $month . '%') as $row) {
                if ($search !== '' && stripos($row['item_name'] . ' ' . $row['item_size'] . ' ' . $row['from_store'] . ' ' . $row['to_store'], $search) === false) continue;
                $rows[] = $row;
            }
        }
        $total = count($rows);
        $groups = [];
        if ($tab === 'stok') {
            foreach ($rows as $row) {
                $id = (int)$row['global_stock_category_id'];
                if (!isset($groups[$id])) $groups[$id] = ['name' => $categoryNames[$id], 'rows' => []];
                $groups[$id]['rows'][] = $row;
            }
        }
        $days = (int)(new DateTimeImmutable($month . '-01'))->format('t');
        $today = $today->format('Y-m-d');
        $storeName = '';
        foreach ($stores as $item) if ((int)$item['store_id'] === $store) $storeName = $item['name'];
        $access = new AdministratorAccessController($this->db);
        $permissions = [];
        foreach (['add_global_stock', 'edit_global_stock', 'delete_global_stock', 'add_global_stock_category', 'edit_global_stock_category', 'delete_global_stock_category'] as $action) {
            $permissions[$action] = true;
            foreach ($access->requiredFor($action, []) as $permission) if (!$access->can($permission)) $permissions[$action] = false;
        }
        return compact('permissions', 'stores', 'store', 'storeName', 'month', 'days', 'today', 'tab', 'category', 'categories', 'search', 'total', 'rows', 'groups');
    }

    public function saveCatalog($action, $input) {
        $actions = ['add_global_stock', 'edit_global_stock', 'delete_global_stock', 'add_global_stock_category', 'edit_global_stock_category', 'delete_global_stock_category'];
        if (!in_array($action, $actions, true)) throw new InvalidArgumentException('Tindakan tidak tersedia.');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($input['csrf'] ?? null)
            || empty($_SESSION['global_stock_csrf']) || !hash_equals($_SESSION['global_stock_csrf'], $input['csrf'])) {
            throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman.');
        }
        $access = new AdministratorAccessController($this->db);
        foreach ($access->requiredFor($action, $input) as $permission) {
            if (!$access->can($permission)) throw new DomainException('Anda tidak memiliki izin untuk tindakan ini.');
        }
        $store = $this->selectedStore($this->stores(), $input['store_id'] ?? null);
        if (!$store) throw new DomainException('Pilih toko terlebih dahulu.');
        $isCategory = str_ends_with($action, '_category');
        $adding = str_starts_with($action, 'add_');
        $deleting = str_starts_with($action, 'delete_');
        $id = $adding ? 0 : filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$adding && !$id) throw new InvalidArgumentException('Barang atau kategori tidak valid.');
        $data = (object)['id' => $id, 'store_id' => $store];
        if (!$deleting) {
            $data->name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
            if ($data->name === '' || strlen($data->name) > 255) throw new InvalidArgumentException('Nama wajib diisi, maksimal 255 karakter.');
            if (!$isCategory) {
                $data->size = is_string($input['size'] ?? null) ? trim($input['size']) : null;
                $data->price = moneyInputDecimal($input['price'] ?? '0');
                $data->category_id = $data->global_stock_category_id = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($data->size === null || strlen($data->size) > 255 || $data->price === null || moneyCents($data->price) < 0 || !$data->category_id) {
                    throw new InvalidArgumentException('Kategori, ukuran atau harga barang tidak valid.');
                }
            }
        }
        $model = new GlobalStock($this->db);
        if (!$this->db->begin_transaction()) throw new RuntimeException('Transaksi gagal dimulai.');
        try {
            if (count($model->lockTransferStores($store, $store)) !== 1) throw new DomainException('Toko tidak tersedia.');
            if (!$adding && !($isCategory ? $model->getCategory($id, $store, true) : $model->getGlobalStocksByStoreId($id, $store, true))) {
                throw new DomainException('Barang atau kategori tidak ditemukan di toko ini.');
            }
            if (!$isCategory && !$deleting && !$model->getCategory($data->category_id, $store, true)) throw new DomainException('Kategori tidak ditemukan di toko ini.');
            if ($deleting) {
                if ($isCategory) {
                    $items = $model->getCategoryStockIds($id, $store);
                    $model->deleteCategoryStockHistory(array_column($items, 'id'), $store);
                    $saved = $model->deleteCategoryStocks($id, $store) && $model->deleteCategory($id, $store);
                } else {
                    $model->deleteStockHistory($id, $store);
                    $saved = $model->deleteStock($id, $store);
                }
            } elseif ($isCategory) {
                $saved = $adding ? $model->createGlobalStockCategory($data) : $model->updateGlobalStockCategory($data);
            } else {
                $saved = $adding ? $model->createGlobalStock($data) : $model->updateGlobalStock($data);
            }
            if (!$saved || !$this->db->commit()) throw new RuntimeException('Perubahan gagal disimpan.');
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        $message = ($isCategory ? 'Kategori' : 'Barang') . ($deleting ? ' berhasil dihapus.' : ($adding ? ' berhasil ditambahkan.' : ' berhasil diperbarui.'));
        try { updateStoreCache($store, 'global_stocks'); }
        catch (Throwable $e) {
            error_log('Center global stock cache: ' . $e->getMessage());
            $message .= ' Cache aplikasi belum diperbarui. Gunakan Refresh di aplikasi.';
        }
        return $message;
    }

    public function handleCatalog($action) {
        try { $_SESSION['global_stock_success'] = $this->saveCatalog($action, $_POST); }
        catch (Throwable $e) {
            error_log('Center global stock catalog: ' . $e->getMessage());
            $_SESSION['global_stock_error'] = $e instanceof InvalidArgumentException || $e instanceof DomainException ? $e->getMessage() : 'Perubahan gagal disimpan. Seluruh perubahan dibatalkan.';
        }
        $filters = [];
        foreach (['store_id', 'month', 'category_id', 'search', 'tab'] as $key) {
            if (is_string($_POST[$key] ?? null)) $filters[$key] = $_POST[$key];
        }
        // Kategori yang baru dihapus tidak boleh tertinggal pada filter.
        if ($action === 'delete_global_stock_category') $filters['category_id'] = 0;
        if (isset($_POST['return_category_id']) && is_string($_POST['return_category_id']) && $action !== 'delete_global_stock_category') $filters['category_id'] = $_POST['return_category_id'];
        $base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        header('Location: ' . ($base !== '' ? '/' . $base : '') . '/global-stocks?' . http_build_query($filters), true, 303);
        exit;
    }

}
