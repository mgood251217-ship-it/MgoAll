<?php
require_once __DIR__ . '/ProductHistoryController.php';
require_once __DIR__ . '/../../admin/models/GlobalStockMaster.php';
require_once __DIR__ . '/../../admin/functions/money.php';
require_once __DIR__ . '/../../admin/functions/cacheHelpers.php';

class GlobalStockMasterController {
    private $db;
    private $model;

    public function __construct($db) { $this->db = $db; $this->model = new GlobalStockMaster($db); }
    public function canView() { return (new ProductHistoryController($this->db))->canView(); }

    private function text($value) {
        $text = preg_replace('/\s+/u', ' ', trim((string)$value));
        return function_exists('mb_strtoupper') ? mb_strtoupper($text, 'UTF-8') : strtoupper($text);
    }

    private function identity($category, $name, $variant, $unit) {
        return hash('sha256', json_encode([$category, $this->text($name), $this->text($variant === '-' ? '' : $variant), $this->text($unit)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function integer($value, $minimum = 0) {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
        if ($id === false) throw new InvalidArgumentException('Pilihan barang, kategori, atau toko tidak valid.');
        return $id;
    }

    private function groupProducts($groups) {
        foreach ($groups as &$group) {
            $products = [];
            foreach ($group['rows'] as $row) {
                $key = $this->text($row['name']);
                if (!isset($products[$key])) $products[$key] = ['name' => $row['name'], 'rows' => []];
                $products[$key]['rows'][] = $row;
            }
            uasort($products, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
            foreach ($products as &$product) usort($product['rows'], fn($a, $b) => strnatcasecmp($a['variant'], $b['variant'])
                ?: strnatcasecmp($a['unit_type'], $b['unit_type']) ?: (int)$a['id'] <=> (int)$b['id']);
            unset($product);
            $group['products'] = array_values($products);
        }
        unset($group);
        return $groups;
    }

    public function getData() {
        if (!$this->canView()) throw new DomainException('Halaman ini hanya untuk akun dengan akses ALL.');
        $ready = $this->model->isAvailable();
        $categories = $ready ? $this->model->categories() : [];
        $items = $ready ? $this->model->all() : [];
        $stores = $ready ? $this->model->stores() : [];
        $category = $this->integer($_GET['category_id'] ?? 0);
        $store = $this->integer($_GET['store_id'] ?? (in_array(5, array_column($stores, 'store_id')) ? 5 : ($stores[0]['store_id'] ?? 0)));
        $id = $this->integer($_GET['id'] ?? 0); $localId = $this->integer($_GET['local_id'] ?? 0);
        $tab = $_GET['tab'] ?? 'master'; $search = $_GET['search'] ?? '';
        if (!in_array($tab, ['master', 'links'], true) || !is_string($search)) throw new InvalidArgumentException('Filter tidak valid.');
        if ($category && !in_array($category, array_column($categories, 'id'))) throw new InvalidArgumentException('Kategori global tidak tersedia.');
        if ($store && !in_array($store, array_column($stores, 'store_id'))) throw new InvalidArgumentException('Toko tidak tersedia.');
        $selected = $id ? $this->model->find($id) : null;
        if ($id && !$selected) throw new InvalidArgumentException('Master stok opname tidak tersedia.');
        $options = array_values(array_filter($items, fn($row) => !$category || (int)$row['category_id'] === $category));
        $localItems = $ready && $store && $tab === 'links' ? $this->model->localItems($store) : [];
        $local = null;
        foreach ($localItems as $row) if ((int)$row['id'] === $localId) $local = $row;
        if ($localId && !$local) throw new InvalidArgumentException('Barang tidak tersedia pada toko ini.');
        $rows = array_values(array_filter($options, fn($row) => $search === '' || str_contains($this->text(globalStockItemLabel($row)), $this->text($search))));
        $groups = $localGroups = [];
        foreach ($rows as $row) {
            $key = (int)$row['category_id'];
            if (!isset($groups[$key])) $groups[$key] = ['name' => $row['category_name'], 'rows' => []];
            $groups[$key]['rows'][] = $row;
        }
        $byId = array_column($items, null, 'id');
        $categoryNames = array_column($categories, 'name', 'id');
        foreach ($localItems as $row) {
            if ($search !== '' && !str_contains($this->text(globalStockItemLabel($row)), $this->text($search))) continue;
            $master = $byId[(int)$row['global_stock_master_id']] ?? null;
            if ($category && ($master ? (int)$master['category_id'] !== $category : $this->text($row['category_name']) !== $this->text($categoryNames[$category]))) continue;
            $key = (int)$row['global_stock_category_id'];
            if (!isset($localGroups[$key])) $localGroups[$key] = ['name' => $row['category_name'], 'rows' => []];
            $localGroups[$key]['rows'][] = $row;
        }
        uasort($localGroups, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        $groups = $this->groupProducts($groups);
        $localGroups = $this->groupProducts($localGroups);
        return compact('groups', 'localGroups', 'ready', 'categories', 'items', 'options', 'stores', 'category', 'store', 'tab', 'search', 'selected', 'local', 'localItems');
    }

    // Hanya satu kandidat per master per toko yang boleh dihubungkan otomatis.
    private function autoLink() {
        $categories = array_column($this->model->categories(), 'id', 'name_key');
        $masters = array_column($this->model->all(), 'id', 'identity_key');
        $candidates = []; $occupied = []; $changed = []; $linked = $ambiguous = 0;
        foreach ($this->model->localItems() as $row) {
            if ($row['global_stock_master_id']) { $occupied[$row['store_id']][(int)$row['global_stock_master_id']] = true; continue; }
            $category = $categories[hash('sha256', $this->text($row['category_name']))] ?? 0;
            $master = $masters[$this->identity((int)$category, $row['name'], $row['variant'], $row['unit_type'])] ?? 0;
            if ($category && $master) $candidates[$row['store_id']][$master][] = $row['id'];
        }
        foreach ($candidates as $store => $matches) foreach ($matches as $master => $ids) {
            if (count($ids) !== 1 || isset($occupied[$store][$master])) { $ambiguous += count($ids); continue; }
            $this->model->link($store, $ids[0], $master); $changed[$store] = true; $linked++;
        }
        return ['stores' => $changed, 'linked' => $linked, 'ambiguous' => $ambiguous];
    }

    private function applyToLinked($id, $data, $categoryName, $fields, $stores) {
        $stock = new GlobalStock($this->db); $changed = []; $count = 0;
        $values = array_intersect_key($data, array_flip(array_intersect($fields, ['name', 'variant', 'unit_type', 'price'])));
        foreach ($this->model->linkedItems($id) as $row) {
            $store = (int)$row['store_id'];
            if (!isset($stores[$store])) throw new DomainException('Ada barang terhubung pada toko yang tidak tersedia.');
            $changes = $values;
            if (in_array('category', $fields, true)) {
                $category = null;
                foreach ($stock->getCategories($store) as $localCategory) {
                    if ($this->text($localCategory['name']) === $this->text($categoryName)) { $category = $localCategory['id']; break; }
                }
                if (!$category) {
                    if (!$stock->createGlobalStockCategory((object)['name' => $categoryName, 'store_id' => $store])) throw new RuntimeException('Kategori cabang gagal dibuat.');
                    $category = $this->db->insert_id;
                }
                $changes['global_stock_category_id'] = $category;
            }
            $this->model->updateLinkedItem($row['id'], $store, $id, $changes);
            $changed[$store] = true; $count++;
        }
        return ['stores' => $changed, 'count' => $count];
    }

    private function provideToAll($input, $stores) {
        $id = $this->integer($input['master_id'] ?? null, 1);
        $global = $this->model->find($id);
        if (!$global) throw new DomainException('Master stok opname tidak tersedia.');
        $scope = $input['provide_scope'] ?? 'variant';
        if (!in_array($scope, ['variant', 'product'], true)) throw new InvalidArgumentException('Pilihan penambahan barang tidak valid.');
        $masters = $scope === 'variant' ? [$global] : array_values(array_filter($this->model->all(),
            fn($row) => (int)$row['category_id'] === (int)$global['category_id'] && $this->text($row['name']) === $this->text($global['name'])));
        $inventory = []; $linked = [];
        foreach ($this->model->inventory() as $row) {
            $key = $this->identity(0, $row['name'], $this->text($row['variant']), $row['unit_type']);
            $inventory[$row['store_id']][$key][] = $row;
            if ($row['global_stock_master_id']) $linked[$row['store_id']][(int)$row['global_stock_master_id']] = true;
        }
        $stock = new GlobalStock($this->db);
        $changed = []; $issues = []; $created = $connected = $existing = $skipped = 0;
        foreach ($stores as $store => $storeName) {
            $categories = null;
            foreach ($masters as $master) {
                $masterId = (int)$master['id'];
                if (isset($linked[$store][$masterId])) { $existing++; continue; }
                $key = $this->identity(0, $master['name'], $this->text($master['variant']), $master['unit_type']);
                $matches = $inventory[$store][$key] ?? [];
                if (count($matches) > 1 || ($matches && $matches[0]['global_stock_master_id'])) {
                    $skipped++;
                    if (count($issues) < 5) $issues[] = $storeName . ' / ' . globalStockItemLabel($master);
                    continue;
                }
                if ($matches) {
                    $localId = (int)$matches[0]['id'];
                    $connected++;
                } else {
                    if ($categories === null) {
                        $categories = [];
                        foreach ($stock->getCategories($store) as $category) $categories[$this->text($category['name'])] ??= (int)$category['id'];
                    }
                    $categoryKey = $this->text($master['category_name']);
                    if (!isset($categories[$categoryKey])) {
                        if (!$stock->createGlobalStockCategory((object)['name' => $master['category_name'], 'store_id' => $store])) throw new RuntimeException('Kategori cabang gagal dibuat.');
                        $categories[$categoryKey] = $this->db->insert_id;
                    }
                    $data = (object)['store_id' => $store, 'name' => $master['name'], 'variant' => $master['variant'],
                        'unit_type' => $master['unit_type'], 'price' => $master['price'], 'global_stock_category_id' => $categories[$categoryKey]];
                    if (!$stock->createGlobalStock($data)) throw new RuntimeException('Barang cabang gagal dibuat.');
                    $localId = $this->db->insert_id;
                    $created++;
                }
                $this->model->link($store, $localId, $masterId);
                $linked[$store][$masterId] = true;
                $inventory[$store][$key] = [['id' => $localId, 'global_stock_master_id' => $masterId]];
                $changed[$store] = true;
            }
        }
        $message = "$created barang ditambahkan dengan stok awal 0; $connected barang lama dihubungkan di " . count($changed) . " cabang. $existing sudah terhubung.";
        if ($skipped) $message .= " $skipped dilewati karena duplikat atau terhubung ke master stok opname lain: " . implode('; ', $issues) . ($skipped > count($issues) ? '; dan lainnya.' : '.');
        return ['stores' => $changed, 'message' => $message];
    }

    public function execute($input) {
        if (!$this->canView()) throw new DomainException('Halaman ini hanya untuk akun dengan akses ALL.');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($input['csrf'] ?? null) || empty($_SESSION['stock_master_csrf']) || !hash_equals($_SESSION['stock_master_csrf'], $input['csrf'])) throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman.');
        if (!$this->model->isAvailable() || !(new GlobalStock($this->db))->hasVariantUnits()) throw new DomainException('Jalankan SQL persiapan Master Stok Opname dan migrasi varian/satuan terlebih dahulu.');
        $command = $input['command'] ?? '';
        if (!in_array($command, ['auto_link', 'category', 'item', 'delete', 'link', 'provide', 'provide_all'], true)) throw new InvalidArgumentException('Tindakan tidak tersedia.');
        if (!$this->db->begin_transaction()) throw new RuntimeException('Transaksi gagal dimulai.');
        $changed = []; $id = 0;
        try {
            // Mengikuti urutan kunci pengiriman, sekaligus melindungi perubahan hubungan.
            $stores = array_column($this->model->stores(true), 'name', 'store_id');
            if ($command === 'auto_link') {
                $result = $this->autoLink(); $changed = $result['stores'];
                $message = $result['linked'] . ' barang cabang dihubungkan.';
                if ($result['ambiguous']) $message .= ' ' . $result['ambiguous'] . ' barang duplikat dilewati; gabungkan melalui Migrasi di Stok Opname.';
            } elseif ($command === 'provide_all') {
                $result = $this->provideToAll($input, $stores);
                $changed = $result['stores']; $message = $result['message'];
            } elseif ($command === 'category') {
                $name = $this->field($input, 'name'); $key = hash('sha256', $this->text($name));
                if (isset(array_column($this->model->categories(), 'id', 'name_key')[$key])) throw new DomainException('Kategori global sudah ada.');
                $this->model->addCategory($name, $key); $message = 'Kategori global ditambahkan.';
            } elseif ($command === 'item') {
                $id = $this->integer($input['id'] ?? 0); $category = $this->integer($input['category_id'] ?? null, 1);
                $categories = array_column($this->model->categories(), null, 'id');
                if (!isset($categories[$category])) throw new DomainException('Kategori global tidak tersedia.');
                $existing = $id ? $this->model->find($id) : null;
                if ($id && !$existing) throw new DomainException('Master stok opname tidak tersedia.');
                $scope = $input['save_scope'] ?? 'global';
                if (!in_array($scope, ['global', 'linked'], true)) throw new InvalidArgumentException('Pilihan penerapan tidak valid.');
                $fields = $scope === 'linked' ? ($input['linked_fields'] ?? []) : [];
                $allowed = ['name', 'variant', 'category', 'unit_type', 'price'];
                if (!is_array($fields) || array_filter($fields, fn($field) => !is_string($field) || !in_array($field, $allowed, true))) throw new InvalidArgumentException('Pilihan kolom barang tidak valid.');
                if ($scope === 'linked' && (!$id || !$fields)) throw new InvalidArgumentException('Pilih minimal satu kolom untuk barang cabang yang terhubung.');
                $name = $this->field($input, 'name'); $variant = $this->field($input, 'variant', false);
                if ($variant === '-') $variant = '';
                $unit = $this->text($this->field($input, 'unit_type')); $price = moneyInputDecimal($input['price'] ?? '0');
                if (strlen($unit) > 32 || $price === null || moneyCents($price) < 0) throw new InvalidArgumentException('Satuan atau harga tidak valid.');
                if ($id && !in_array('unit_type', $fields, true) && $this->model->hasDifferentUnit($id, $unit)) throw new DomainException('Untuk mengganti satuan, pilih Ubah juga barang cabang yang terhubung dan centang Satuan.');
                $key = $this->identity($category, $name, $variant, $unit);
                foreach ($this->model->all() as $row) if ($row['identity_key'] === $key && (int)$row['id'] !== $id) throw new DomainException('Master stok opname dengan kategori, nama, varian, dan satuan tersebut sudah ada.');
                $data = ['category_id' => $category, 'name' => $name, 'variant' => $variant, 'unit_type' => $unit, 'price' => $price, 'identity_key' => $key];
                $id = $this->model->saveItem($data, $id);
                $message = 'Master stok opname disimpan.';
                if ($scope === 'linked') {
                    $result = $this->applyToLinked($id, $data, $categories[$category]['name'], $fields, $stores);
                    $changed = $result['stores'];
                    $message .= ' Kolom terpilih diterapkan ke ' . $result['count'] . ' barang di ' . count($changed) . ' cabang.';
                }
            } elseif ($command === 'delete') {
                $this->model->deleteItem($this->integer($input['id'] ?? null, 1)); $message = 'Master stok opname dihapus.';
            } else {
                $store = $this->integer($input['store_id'] ?? null, 1);
                if (!isset($stores[$store])) throw new DomainException('Toko tidak tersedia.');
                $master = $this->integer($input['master_id'] ?? 0); $global = $master ? $this->model->find($master) : null;
                if ($master && !$global) throw new DomainException('Master stok opname tidak tersedia.');
                $stock = new GlobalStock($this->db);
                if ($command === 'provide') {
                    if (!$global) throw new DomainException('Pilih master stok opname terlebih dahulu.');
                    if ($this->model->linkedInStore($store, $master)) throw new DomainException('Master stok opname sudah terhubung pada toko ini.');
                    // Gunakan barang lama bila cocok; jangan membuat duplikat tanpa sengaja.
                    $matches = array_filter($this->model->localItems($store), fn($row) => $this->text($row['name']) === $this->text($global['name']) && $this->text($row['variant']) === $this->text($global['variant']) && $this->text($row['unit_type']) === $global['unit_type']);
                    if ($matches) throw new DomainException('Barang yang sama sudah ada pada toko ini. Hubungkan barang tersebut terlebih dahulu.');
                    $category = null;
                    foreach ($stock->getCategories($store) as $row) if ($this->text($row['name']) === $this->text($global['category_name'])) { $category = $row['id']; break; }
                    if (!$category) {
                        if (!$stock->createGlobalStockCategory((object)['name' => $global['category_name'], 'store_id' => $store])) throw new RuntimeException('Kategori cabang gagal dibuat.');
                        $category = $this->db->insert_id;
                    }
                    $data = (object)['store_id' => $store, 'name' => $global['name'], 'variant' => $global['variant'], 'unit_type' => $global['unit_type'], 'price' => $global['price'], 'global_stock_category_id' => $category];
                    if (!$stock->createGlobalStock($data)) throw new RuntimeException('Barang cabang gagal dibuat.');
                    $this->model->link($store, $this->db->insert_id, $master);
                    $message = 'Barang ditambahkan ke toko dengan stok awal 0 dan terhubung ke Master Stok Opname.';
                } else {
                    $localId = $this->integer($input['local_id'] ?? null, 1);
                    $local = $stock->getGlobalStocksByStoreId($localId, $store, true);
                    if (!$local) throw new DomainException('Barang tidak tersedia pada toko ini.');
                    if (array_key_exists('expected_master_id', $input) && $this->integer($input['expected_master_id']) !== (int)($local['global_stock_master_id'] ?? 0)) throw new DomainException('Hubungan barang sudah berubah. Muat ulang halaman sebelum menyimpan.');
                    if ($global && $local['unit_type'] !== $global['unit_type']) throw new DomainException('Satuan barang cabang dan global harus sama.');
                    foreach ($master ? $this->model->linkedInStore($store, $master) : [] as $row) if ((int)$row['id'] !== $localId) throw new DomainException('Sudah ada barang lain yang terhubung pada toko ini. Gabungkan barang melalui Migrasi di Stok Opname.');
                    $this->model->link($store, $localId, $master); $message = $master ? 'Barang cabang dihubungkan.' : 'Hubungan barang dilepaskan.';
                }
                $changed[$store] = true;
            }
            if (!$this->db->commit()) throw new RuntimeException('Perubahan gagal disimpan.');
        } catch (Throwable $e) { $this->db->rollback(); throw $e; }
        $cacheFailed = false;
        foreach (array_keys($changed) as $store) try { updateStoreCache($store, 'global_stocks'); }
        catch (Throwable $e) { error_log('Stock master cache: ' . $e->getMessage()); $cacheFailed = true; }
        if ($cacheFailed) $message .= ' Cache aplikasi belum diperbarui. Gunakan Refresh.';
        return $message;
    }

    private function field($input, $key, $required = true) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || strlen(trim($value)) > 255 || ($required && trim($value) === '')) throw new InvalidArgumentException('Nama, varian, atau satuan tidak valid.');
        return trim($value);
    }

    public function save() {
        $returnToStock = ($_POST['return_to'] ?? '') === 'stock_opname' && ($_POST['command'] ?? '') === 'link';
        $prefix = $returnToStock ? 'global_stock_' : 'stock_master_';
        try { $_SESSION[$prefix . 'success'] = $this->execute($_POST); }
        catch (Throwable $e) {
            error_log('Stock master: ' . $e->getMessage());
            $_SESSION[$prefix . 'error'] = $e instanceof InvalidArgumentException || $e instanceof DomainException ? $e->getMessage() : 'Perubahan gagal disimpan. Seluruh perubahan dibatalkan.';
        }
        $filters = [];
        foreach ($returnToStock ? ['tab', 'store_id', 'category_id', 'search', 'month'] : ['tab', 'store_id', 'category_id', 'search'] as $key) if (is_string($_POST['return_' . $key] ?? null)) $filters[$key] = $_POST['return_' . $key];
        $base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        header('Location: ' . ($base ? '/' . $base : '') . ($returnToStock ? '/global-stocks?' : '/global-stock-masters?') . http_build_query($filters), true, 303); exit;
    }
}
