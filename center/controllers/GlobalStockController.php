<?php
require_once __DIR__ . '/ProductHistoryController.php';
require_once __DIR__ . '/StoreController.php';
require_once __DIR__ . '/AdministratorAccessController.php';
require_once __DIR__ . '/../../admin/functions/money.php';
require_once __DIR__ . '/../../admin/functions/cacheHelpers.php';
require_once __DIR__ . '/../../admin/controllers/GlobalStockReportController.php';
require_once __DIR__ . '/../../admin/models/GlobalStockMaster.php';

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
        $masterModel = new GlobalStockMaster($this->db);
        $masterLinksReady = $store && $tab === 'stok' && $masterModel->isAvailable();
        $masterLinks = $masterLinksReady ? array_column($masterModel->storeLinks($store), null, 'stock_id') : [];
        $categories = $store ? $model->getCategories($store) : [];
        $categoryNames = array_column($categories, 'name', 'id');
        if ($category && !isset($categoryNames[$category])) throw new InvalidArgumentException('Kategori tidak tersedia di toko ini.');
        $rows = []; $migrationStocks = [];
        if ($store && $tab === 'stok') {
            $report = (new GlobalStockReportController($this->db))->getData($store, $month, $categories);
            $migrationStocks = $report['stock_rows'];
            foreach ($report['stock_rows'] as $row) {
                $categoryId = (int)$row['global_stock_category_id'];
                if (!isset($categoryNames[$categoryId]) || ($category && $categoryId !== $category)) continue;
                if ($search !== '' && stripos($row['name'] . ' ' . $row['variant'] . ' ' . $row['unit_type'], $search) === false) continue;
                $rows[] = $row;
            }
        } elseif ($store) {
            foreach ($model->getDeliveries($store, $month . '%') as $row) {
                if ($search !== '' && stripos($row['item_name'] . ' ' . $row['item_variant'] . ' ' . $row['item_unit_type'] . ' ' . $row['from_store'] . ' ' . $row['to_store'], $search) === false) continue;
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
        foreach (['add_global_stock', 'edit_global_stock', 'delete_global_stock', 'add_global_stock_category', 'edit_global_stock_category', 'delete_global_stock_category', 'import_global_stock', 'export_global_stock', 'migrate_global_stock'] as $action) {
            $permissions[$action] = true;
            foreach ($access->requiredFor($action, []) as $permission) if (!$access->can($permission)) $permissions[$action] = false;
        }
        $migrationStocks = $permissions['migrate_global_stock'] ? array_map(function ($row) {
            return ['id' => (int)$row['id'], 'name' => $row['name'], 'variant' => $row['variant'], 'unit_type' => $row['unit_type'],
                'category' => $row['category_name'], 'stock' => globalStockNumber(globalStockReadUnits($row['current_stock']))];
        }, $migrationStocks) : [];
        $migrationReady = $permissions['migrate_global_stock'] && $model->hasOpeningAdjustments();
        $canManageMasters = $access->isAll();
        $masterOptions = $canManageMasters && $masterLinksReady ? $masterModel->options() : [];
        return compact('masterOptions', 'masterLinksReady', 'masterLinks', 'canManageMasters', 'migrationReady', 'migrationStocks', 'permissions', 'stores', 'store', 'storeName', 'month', 'days', 'today', 'tab', 'category', 'categories', 'search', 'total', 'rows', 'groups');
    }

    public function catalogStore($action, $input, $write = true) {
        if ($write && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($input['csrf'] ?? null)
            || empty($_SESSION['global_stock_csrf']) || !hash_equals($_SESSION['global_stock_csrf'], $input['csrf']))) {
            throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman.');
        }
        $access = new AdministratorAccessController($this->db);
        foreach ($access->requiredFor($action, $input) as $permission) {
            if (!$access->can($permission)) throw new DomainException('Anda tidak memiliki izin untuk tindakan ini.');
        }
        $store = $this->selectedStore($this->stores(), $input['store_id'] ?? null);
        if (!$store) throw new DomainException('Pilih toko terlebih dahulu.');
        return $store;
    }

    private function stockMetadata($input) {
        $legacy = !array_key_exists('variant', $input) && !array_key_exists('unit_type', $input);
        if ($legacy) {
            if (!is_string($input['size'] ?? null)) throw new InvalidArgumentException('Varian barang tidak valid.');
            $values = globalStockLegacyCatalog($input['size']);
        } else {
            $values = ['variant' => $input['variant'] ?? '', 'unit_type' => $input['unit_type'] ?? '', 'explicit_unit' => true];
        }
        if (!is_string($values['variant']) || !is_string($values['unit_type'])) throw new InvalidArgumentException('Varian atau satuan tidak valid.');
        $values['variant'] = trim($values['variant']);
        $values['unit_type'] = strtoupper(trim($values['unit_type']));
        if (strlen($values['variant']) > 255 || $values['unit_type'] === '' || strlen($values['unit_type']) > 32) throw new InvalidArgumentException('Varian maksimal 255 karakter dan satuan wajib diisi, maksimal 32 karakter.');
        if ($values['variant'] === '-') $values['variant'] = '';
        return $values;
    }

    public function saveCatalog($action, $input) {
        $actions = ['add_global_stock', 'edit_global_stock', 'delete_global_stock', 'add_global_stock_category', 'edit_global_stock_category', 'delete_global_stock_category'];
        if (!in_array($action, $actions, true)) throw new InvalidArgumentException('Tindakan tidak tersedia.');
        $store = $this->catalogStore($action, $input);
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
                $metadata = $this->stockMetadata($input);
                $data->variant = $metadata['variant'];
                $data->unit_type = $metadata['unit_type'];
                $data->price = moneyInputDecimal($input['price'] ?? '0');
                $data->category_id = $data->global_stock_category_id = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($data->price === null || moneyCents($data->price) < 0 || !$data->category_id) {
                    throw new InvalidArgumentException('Kategori atau harga barang tidak valid.');
                }
            }
        }
        $model = new GlobalStock($this->db);
        if (!$this->db->begin_transaction()) throw new RuntimeException('Transaksi gagal dimulai.');
        try {
            if (count($model->lockTransferStores($store, $store)) !== 1) throw new DomainException('Toko tidak tersedia.');
            $existing = $adding ? null : ($isCategory ? $model->getCategory($id, $store, true) : $model->getGlobalStocksByStoreId($id, $store, true));
            if (!$adding && !$existing) throw new DomainException('Barang atau kategori tidak ditemukan di toko ini.');
            if (!$isCategory && !$adding && !$deleting && !$metadata['explicit_unit']) $data->unit_type = $existing['unit_type'];
            if (!$isCategory && !$adding && !$deleting && !empty($existing['global_stock_master_id']) && $data->unit_type !== $existing['unit_type']) throw new DomainException('Lepaskan hubungan Master Stok Opname terlebih dahulu untuk mengganti satuan.');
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

    public function exportCsv($input) {
        $store = $this->catalogStore('export_global_stock', $input, false);
        $result = (new GlobalStock($this->db))->getExportStocks($store);
        $output = fopen('php://temp', 'w+');
        if (!$output) throw new RuntimeException('File ekspor tidak dapat dibuat.');
        try {
            if (fputcsv($output, ['Nama Kategori', 'Nama Barang', 'Varian', 'Satuan', 'Harga Dasar'], ',', '"', '') === false) throw new RuntimeException('Header CSV gagal ditulis.');
            foreach ($result as $row) {
                if (fputcsv($output, [$row['cat_name'], $row['item_name'], $row['variant'], $row['unit_type'], $row['price']], ',', '"', '') === false) throw new RuntimeException('Penulisan CSV gagal.');
            }
            if (!rewind($output)) throw new RuntimeException('CSV tidak dapat dibaca.');
            $csv = stream_get_contents($output);
            if ($csv === false) throw new RuntimeException('Pembacaan CSV gagal.');
            return $csv;
        } finally { fclose($output); }
    }

    public function importCsv($input, $upload) {
        $store_id = $this->catalogStore('import_global_stock', $input);
        $model = new GlobalStock($this->db);
        if (!$model->hasVariantUnits()) throw new DomainException('Jalankan SQL migrasi varian dan satuan stok global terlebih dahulu.');
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('File CSV belum diterima atau gagal diunggah. Pilih file lalu coba lagi.');
        }
        $file = $upload['tmp_name'] ?? '';
        $name = $upload['name'] ?? '';
        if (!is_string($file) || !is_string($name) || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'csv' || !is_uploaded_file($file)) {
            throw new InvalidArgumentException('Pilih file CSV yang valid.');
        }

        $handle = null; $transaction = false; $failure = null;
        $imported_count = $updated_count = $unchanged_count = 0;
        try {
            $handle = fopen($file, 'r');
            if (!$handle) throw new RuntimeException('File CSV tidak dapat dibaca.');
            $header = fgets($handle);
            if ($header === false) throw new InvalidArgumentException('File CSV kosong.');
            if (str_starts_with($header, "\xEF\xBB\xBF")) $header = substr($header, 3);
            $delimiter = null; $legacyCsv = false;
            foreach ([',', ';'] as $separator) {
                $columns = array_map(function ($value) { return strtolower(trim((string)$value)); }, str_getcsv($header, $separator, '"', ''));
                if ($columns === ['nama kategori', 'nama barang', 'varian', 'satuan', 'harga dasar']) { $delimiter = $separator; break; }
                if ($columns === ['nama kategori', 'nama barang', 'ukuran', 'harga dasar']) { $delimiter = $separator; $legacyCsv = true; break; }
            }
            if ($delimiter === null) throw new InvalidArgumentException('Gunakan format Ekspor CSV: Nama Kategori, Nama Barang, Varian, Satuan, Harga Dasar (UTF-8). Format lama dengan kolom Ukuran juga diterima.');
            if (!$this->db->begin_transaction()) throw new RuntimeException('Transaksi impor gagal dimulai.');
            $transaction = true;
            if (count($model->lockTransferStores($store_id, $store_id)) !== 1) throw new RuntimeException('Cabang tidak tersedia.');
            $categories = []; $row_number = 1;
            while (($data = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                $row_number++;
                $data = array_map(function ($value) { return trim((string)$value); }, $data);
                if (!array_filter($data, function ($value) { return $value !== ''; })) continue;
                if (count($data) !== ($legacyCsv ? 4 : 5) || $data[0] === '' || $data[1] === '') {
                    throw new InvalidArgumentException('Baris ' . $row_number . ': jumlah kolom tidak sesuai header, atau nama kategori/barang kosong.');
                }
                $metadata = $this->stockMetadata($legacyCsv ? ['size' => $data[2]] : ['variant' => $data[2], 'unit_type' => $data[3]]);
                $price = str_replace(',', '.', $data[$legacyCsv ? 3 : 4]);
                $price = moneyInputDecimal($price === '' ? '0' : $price);
                if ($price === null || moneyCents($price) < 0) throw new InvalidArgumentException('Baris ' . $row_number . ': harga tidak valid. Gunakan angka seperti 5000 atau 5000.50 tanpa pemisah ribuan.');
                if (!isset($categories[$data[0]])) {
                    $category = $model->findImportedCategory($store_id, $data[0]);
                    $categories[$data[0]] = $category ? (int)$category['id'] : $model->createImportedCategory($store_id, $data[0]);
                    if (!$categories[$data[0]]) throw new RuntimeException('Kategori gagal disimpan.');
                }
                $category_id = $categories[$data[0]];
                $item = $model->findImportedStock($store_id, $category_id, $data[1], $metadata['variant'], $metadata['explicit_unit'] ? $metadata['unit_type'] : null);
                if (!$item) {
                    if (!$model->createImportedStock($store_id, $category_id, $data[1], $metadata['variant'], $metadata['unit_type'], $price)) throw new RuntimeException('Barang gagal disimpan.');
                    $imported_count++;
                } elseif (moneyCents($price) > 0 && moneyCents($price) !== moneyCents($item['price'])) {
                    if (!$model->updateImportedPrice($item['id'], $price, $store_id)) throw new RuntimeException('Harga gagal diperbarui.');
                    $updated_count++;
                } else {
                    $unchanged_count++;
                }
            }
            if (!feof($handle)) throw new RuntimeException('Pembacaan CSV terputus.');
            if ($imported_count + $updated_count + $unchanged_count === 0) throw new InvalidArgumentException('CSV tidak berisi data barang.');
            if (!$this->db->commit()) throw new RuntimeException('Impor gagal disimpan.');
            $transaction = false;
        } catch (Throwable $e) {
            if ($transaction) $this->db->rollback();
            if (!($e instanceof InvalidArgumentException)) error_log('Import global stock CSV: ' . $e->getMessage());
            $failure = $e;
        } finally {
            if (is_resource($handle)) fclose($handle);
        }
        if ($failure) {
            if ($failure instanceof InvalidArgumentException || $failure instanceof DomainException) throw new InvalidArgumentException($failure->getMessage() . ' Tidak ada perubahan yang disimpan.');
            throw new RuntimeException('Impor gagal. Seluruh perubahan dibatalkan.', 0, $failure);
        }
        $message = 'Impor selesai: ' . $imported_count . ' barang baru, ' . $updated_count . ' harga diperbarui, ' . $unchanged_count . ' tidak berubah.';
        if ($imported_count + $updated_count > 0) try { updateStoreCache($store_id, 'global_stocks'); }
        catch (Throwable $e) {
            error_log('Import global stock CSV cache: ' . $e->getMessage());
            $message .= ' Cache belum diperbarui. Gunakan Refresh.';
        }
        return $message;
    }
    public function handleCatalog($action) {
        $input = $action === 'export_global_stock' ? $_GET : $_POST;
        try {
            if ($action === 'export_global_stock') {
                $csv = $this->exportCsv($input);
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="Master_Barang_' . (int)$input['store_id'] . '_' . date('Y-m-d') . '.csv"');
                header('Cache-Control: no-store');
                echo $csv;
                exit;
            }
            if ($action === 'migrate_global_stock') {
                require_once __DIR__ . '/GlobalStockMigrationController.php';
                $_SESSION['global_stock_success'] = (new CenterGlobalStockMigrationController($this->db))->migrate($input);
            } else $_SESSION['global_stock_success'] = $action === 'import_global_stock' ? $this->importCsv($input, $_FILES['csv_file'] ?? null) : $this->saveCatalog($action, $input);
        }
        catch (Throwable $e) {
            error_log('Center global stock catalog: ' . $e->getMessage());
            $_SESSION['global_stock_error'] = $e instanceof InvalidArgumentException || $e instanceof DomainException ? $e->getMessage() : 'Perubahan gagal disimpan. Seluruh perubahan dibatalkan.';
        }
        $filters = [];
        foreach (['store_id', 'month', 'category_id', 'search', 'tab'] as $key) {
            if (is_string($input[$key] ?? null)) $filters[$key] = $input[$key];
        }
        // Kategori yang baru dihapus tidak boleh tertinggal pada filter.
        if ($action === 'delete_global_stock_category') $filters['category_id'] = 0;
        if (isset($input['return_category_id']) && is_string($input['return_category_id']) && $action !== 'delete_global_stock_category') $filters['category_id'] = $input['return_category_id'];
        $base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        header('Location: ' . ($base !== '' ? '/' . $base : '') . '/global-stocks?' . http_build_query($filters), true, 303);
        exit;
    }

}
