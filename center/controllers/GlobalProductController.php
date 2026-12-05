<?php
require_once __DIR__ . '/ProductHistoryController.php';
require_once __DIR__ . '/../../admin/models/GlobalProduct.php';
require_once __DIR__ . '/../../admin/controllers/ProductVariantController.php';
require_once __DIR__ . '/../../admin/functions/productPrices.php';
require_once __DIR__ . '/../../admin/functions/productStock.php';
require_once __DIR__ . '/../functions/cacheHelper.php';

class GlobalProductController {
    private $db;
    private $model;

    public function __construct($db) {
        $this->db = $db;
        $this->model = new GlobalProduct($db);
    }

    public function canView() { return (new ProductHistoryController($this->db))->canView(); }

    public static function text($value) {
        $value = preg_replace('/\s+/u', ' ', trim((string)$value));
        return function_exists('mb_strtoupper') ? mb_strtoupper($value, 'UTF-8') : strtoupper($value);
    }

    public static function unit($value) {
        $unit = self::text($value);
        return ['M2' => 'M', 'CM2' => 'CM', '~' => 'PCS'][$unit] ?? $unit;
    }

    public static function variantKey($json) {
        $options = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $normalized = [];
        foreach ($options as $name => $value) $normalized[self::text($name)] = self::text($value);
        ksort($normalized);
        return json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function label($json) {
        return implode(' / ', array_values(json_decode($json, true, 512, JSON_THROW_ON_ERROR)));
    }

    public function getData() {
        if (!$this->canView()) throw new InvalidArgumentException('Halaman ini hanya untuk akun dengan akses ALL.');
        $ready = $this->model->isAvailable();
        $failureReady = $this->model->hasFailurePrices();
        $variantFailureReady = $this->model->hasVariantFailurePrices();
        $stockTrackingReady = hasStockTracking($this->db, 'products');
        $globalStockTrackingReady = $this->model->hasStockTracking();
        $globals = $globalOptions = $categories = $variants = $stores = [];
        $products = $localOptions = $localCategories = $localVariants = [];
        $selected = $local = null;
        $globalId = $store = $product = 0;
        $category = $localCategory = '';
        $tab = $_GET['tab'] ?? 'prices';
        if ($tab === 'failures') $tab = 'prices';
        if (!in_array($tab, ['prices', 'links', 'import'], true)) throw new InvalidArgumentException('Halaman tidak valid.');
        if ($ready) {
            $globals = $this->model->all();
            $stores = $this->model->stores();
            $globalId = filter_var($_GET['global_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $storeIds = array_map('intval', array_column($stores, 'store_id'));
            $store = filter_var($_GET['store_id'] ?? (in_array(5, $storeIds, true) ? 5 : ($storeIds[0] ?? 0)), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $product = filter_var($_GET['product_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($globalId === false || $store === false || $product === false) throw new InvalidArgumentException('Pilihan produk atau toko tidak valid.');
            foreach ($globals as $row) if ((int)$row['id'] === $globalId) $selected = $row;
            if ($globalId && !$selected) throw new InvalidArgumentException('Produk global tidak ditemukan.');
            if ($store && !in_array($store, $storeIds, true)) throw new InvalidArgumentException('Toko tidak ditemukan.');

            $categories = array_values(array_unique(array_column($globals, 'category')));
            $category = $_GET['global_category'] ?? ($selected['category'] ?? ($categories[0] ?? ''));
            if (!is_string($category)) throw new InvalidArgumentException('Kategori tidak valid.');
            if (!in_array($category, $categories, true)) $category = $categories[0] ?? '';
            $globalOptions = array_values(array_filter($globals, function ($row) use ($category) { return $row['category'] === $category; }));
            if ($selected && $selected['category'] !== $category) { $globalId = 0; $selected = null; }
            if ($globalId) $variants = $this->model->variants($globalId);

            if ($store) $products = $this->model->localProducts($store);
            $globalNames = array_column($globals, 'name', 'id');
            foreach ($products as &$row) {
                $row['global_name'] = $globalNames[(int)$row['global_product_id']] ?? null;
                $row['global_status'] = $row['global_name'] !== null ? 'linked'
                    : ((int)$row['global_product_id'] > 0 ? 'missing' : 'unlinked');
            }
            unset($row);
            foreach ($products as $row) if ((int)$row['product_id'] === $product) $local = $row;
            if ($product && !$local) throw new InvalidArgumentException('Produk lokal tidak ditemukan pada toko ini.');
            $localCategories = array_values(array_unique(array_column($products, 'category')));
            $localCategory = $_GET['local_category'] ?? ($local['category'] ?? ($localCategories[0] ?? ''));
            if (!is_string($localCategory)) throw new InvalidArgumentException('Kategori lokal tidak valid.');
            if (!in_array($localCategory, $localCategories, true)) $localCategory = $localCategories[0] ?? '';
            $localOptions = array_values(array_filter($products, function ($row) use ($localCategory) { return $row['category'] === $localCategory; }));
            if ($local && $local['category'] !== $localCategory) { $product = 0; $local = null; }
            if ($local) $localVariants = $this->model->localVariants($store, $product);
        }
        $importSource = $tab === 'import' && $local ? $this->model->localProduct($store, $product) : null;
        $importDuplicate = null;
        if ($importSource) foreach ($globals as $row) {
            if (self::text($row['name']) === self::text($importSource['name']) && self::text($row['category']) === self::text($importSource['category']) && self::unit($row['unit_type']) === self::unit($importSource['unit_type'])) { $importDuplicate = $row; break; }
        }
        $globalIds = array_column($globals, null, 'id');
        $linkedCount = count(array_filter($products, function ($row) use ($globalIds) {
            return isset($globalIds[(int)$row['global_product_id']]);
        }));
        $productCount = count($products);
        $linkedSummary = $globalId ? $this->model->linkedSummary($globalId) : ['products' => 0, 'stores' => 0];
        $variantSales = $variants ? array_column($this->model->variantSaleSummary($globalId), null, 'id') : [];
        $provisionRecipes = [];
        if ($variants && $tab === 'prices') {
            $sources = [];
            foreach ($this->model->provisionRecipes($globalId, (new ProductionComponentController($this->db))->isAvailable()) as $row) {
                $id = (int)$row['global_variant_id'];
                $sources[$id] ??= (int)$row['variant_id'];
                if ($sources[$id] === (int)$row['variant_id']) $provisionRecipes[$id][] = ['name' => $row['name'], 'quantity' => $row['quantity']];
            }
        }
        $variantChoices = [];
        foreach ($variants as $variant) {
            $options = json_decode($variant['options_json'], true);
            if (!is_array($options)) continue;
            foreach ($options as $name => $value) {
                if (!is_scalar($value)) continue;
                $name = self::text($name); $value = self::text($value);
                if (!in_array($value, $variantChoices[$name] ?? [], true)) $variantChoices[$name][] = $value;
            }
        }

        $catalogSummary = $tab === 'prices' && ($_GET['modal_only'] ?? '') !== '1'
            ? array_column($this->model->catalogSummary(array_column($globalOptions, 'id')), null, 'id') : [];
        return compact('catalogSummary', 'provisionRecipes', 'importSource', 'importDuplicate', 'variantChoices', 'variantSales', 'linkedCount', 'productCount', 'linkedSummary', 'stockTrackingReady', 'globalStockTrackingReady', 'ready', 'failureReady', 'variantFailureReady', 'globals', 'globalOptions', 'categories', 'category', 'variants', 'stores',
            'products', 'localOptions', 'localCategories', 'localCategory', 'localVariants', 'selected', 'local', 'globalId', 'store', 'product', 'tab');
    }

    private function price($value, $inherit = false, $label = 'Harga maklun') {
        if ($inherit && $value === '') return null;
        $prices = productPriceValues(['price' => $value]);
        if (!$prices) throw new InvalidArgumentException($label . ' harus angka positif atau 0, maksimal 2 desimal.');
        return $prices[0];
    }

    private function matchStore($store, $globals, $variantGroups) {
        $globalIds = array_column($globals, null, 'id');
        $byName = [];
        foreach ($globals as $global) $byName[self::text($global['name'])][] = $global;
        $localVariants = [];
        foreach ($this->model->localVariants($store, 0, true) as $variant) $localVariants[$variant['product_id']][] = $variant;
        $counts = ['linked' => 0, 'already' => 0, 'missing_name' => 0, 'category' => 0, 'unit' => 0, 'ambiguous' => 0, 'invalid_link' => 0];
        foreach ($this->model->localProducts($store, true) as $product) {
            $currentId = (int)$product['global_product_id'];
            if ($currentId) {
                $counts[isset($globalIds[$currentId]) ? 'already' : 'invalid_link']++;
                continue;
            }
            $matches = $byName[self::text($product['name'])] ?? [];
            if (!$matches) { $counts['missing_name']++; continue; }
            $matches = array_values(array_filter($matches, function ($global) use ($product) {
                return self::text($global['category']) === self::text($product['category']);
            }));
            if (!$matches) { $counts['category']++; continue; }
            $matches = array_values(array_filter($matches, function ($global) use ($product) {
                return self::unit($global['unit_type']) === self::unit($product['unit_type']);
            }));
            if (!$matches) { $counts['unit']++; continue; }
            if (count($matches) !== 1) { $counts['ambiguous']++; continue; }
            $globalId = (int)$matches[0]['id'];
            $this->model->linkProduct($store, $product['product_id'], $globalId);
            foreach ($localVariants[$product['product_id']] ?? [] as $variant) {
                $variants = $variantGroups[$globalId][self::variantKey($variant['options_json'])] ?? [];
                if (count($variants) === 1) $this->model->linkVariant($store, $product['product_id'], $variant['id'], $variants[0]['id']);
            }
            $counts['linked']++;
        }
        return $counts;
    }

    private function matchMessage($counts) {
        $message = $counts['linked'] ? $counts['linked'] . ' produk baru dihubungkan.' : 'Tidak ada hubungan baru yang dibuat.';
        if ($counts['already']) $message .= ' Sudah terhubung: ' . $counts['already'] . ' produk.';
        $reasons = [
            'missing_name' => 'nama tidak ditemukan di master', 'category' => 'kategori berbeda',
            'unit' => 'satuan berbeda', 'ambiguous' => 'lebih dari satu master cocok',
            'invalid_link' => 'master lama tidak tersedia (hubungkan manual)'
        ];
        $skipped = [];
        foreach ($reasons as $key => $label) if ($counts[$key]) $skipped[] = $label . ': ' . $counts[$key];
        if ($skipped) $message .= ' Dilewati - ' . implode('; ', $skipped) . '.';
        return $message;
    }

    private function applyToLinkedProducts($globalId, $fields, $name, $category, $unit, $trackStock) {
        $values = [];
        if (in_array('name', $fields, true)) $values['name'] = $name;
        if (in_array('unit_type', $fields, true)) $values['unit_type'] = $unit;
        if (in_array('price', $fields, true)) {
            if (!isset($_POST['linked_price']) || !is_scalar($_POST['linked_price']) || trim((string)$_POST['linked_price']) === '') throw new InvalidArgumentException('Isi harga jual untuk produk terhubung.');
            $values['price'] = $this->price($_POST['linked_price']);
        }
        if (in_array('track_stock', $fields, true)) {
            if (!hasStockTracking($this->db, 'products')) throw new InvalidArgumentException('Pengaturan kelola stok belum tersedia pada database.');
            if (!$this->model->hasStockTracking()) throw new InvalidArgumentException('Jalankan SQL global_product_stock.sql terlebih dahulu.');
            $values['track_stock'] = $trackStock;
        }
        $linked = $this->model->linkedProducts($globalId);
        $stores = array_unique(array_column($linked, 'store_id'));
        $this->model->updateLinkedProducts($globalId, $values);
        if (in_array('category', $fields, true)) {
            foreach ($stores as $store) {
                $categoryId = null;
                if ($category !== '') {
                    $matches = array_values(array_filter($this->model->categoriesForStore($store), function ($row) use ($category) { return self::text($row['name']) === $category; }));
                    if (count($matches) > 1) throw new InvalidArgumentException('Ada kategori bernama sama di toko #' . $store . '. Rapikan kategori terlebih dahulu.');
                    $categoryId = $matches ? $matches[0]['category_id'] : $this->model->createCategory($store, $category);
                }
                $this->model->updateLinkedCategory($globalId, $store, $categoryId);
            }
        }
        return count($linked) . ' produk di ' . count($stores) . ' cabang ikut diperbarui.';
    }

    private function importProduct($store, $product, $globals) {
        if (!in_array($store, array_map('intval', array_column($this->model->stores(), 'store_id')), true)) throw new InvalidArgumentException('Toko sumber tidak ditemukan.');
        if (!$this->model->hasStockTracking()) throw new InvalidArgumentException('Siapkan kelola stok produk global terlebih dahulu.');
        $source = $this->model->localProduct($store, $product, true);
        if (!$source) throw new InvalidArgumentException('Produk sumber tidak ditemukan pada toko ini.');
        if (!empty($source['global_product_id'])) throw new InvalidArgumentException('Produk sumber sudah memiliki hubungan global. Gunakan tab Hubungkan Produk Lokal untuk mengaturnya.');
        $name = self::text($source['name']); $category = self::text($source['category']); $unit = self::unit($source['unit_type']);
        if ($name === '' || strlen($name) > 255 || strlen($category) > 255 || !preg_match('/^[A-Z0-9]{1,10}$/D', $unit)) throw new InvalidArgumentException('Nama, kategori, atau satuan produk sumber tidak valid.');
        foreach ($globals as $global) {
            if (self::text($global['name']) === $name && self::text($global['category']) === $category && self::unit($global['unit_type']) === $unit) throw new InvalidArgumentException('Produk global dengan nama, kategori, dan satuan yang sama sudah ada. Hubungkan produk sumber ke master tersebut.');
        }
        $variants = $this->model->localVariants($store, $product, true);
        $prepared = [];
        foreach ($variants as $variant) {
            $options = json_decode($variant['options_json'], true);
            if (!is_array($options) || !$options || array_filter($options, function ($value) { return !is_scalar($value); })) throw new InvalidArgumentException('Pilihan varian sumber #' . $variant['id'] . ' tidak valid. Perbaiki di halaman Varian Produk.');
            $names = array_map([self::class, 'text'], array_keys($options));
            $values = array_map([self::class, 'text'], array_values($options));
            $options = ProductVariantController::options($names, $values);
            $json = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $prepared[] = ['id' => $variant['id'], 'json' => $json, 'key' => self::variantKey($json)];
        }
        $globalId = $this->model->save(0, $name, $category, $unit, '0', (int)tracksStock($source));
        if ($this->model->hasFailurePrices()) $this->model->saveFailurePrice($globalId, '0');
        $this->model->linkProduct($store, $product, $globalId);
        $created = [];
        foreach ($prepared as $variant) {
            $key = $variant['key'];
            if (!isset($created[$key])) $created[$key] = $this->model->addVariant($globalId, $variant['json'], hash('sha256', $key));
            $this->model->linkVariant($store, $product, $variant['id'], $created[$key]);
        }
        return ['id' => $globalId, 'category' => $category, 'variants' => count($created)];
    }

    private function provisionVariants($globalId, $input) {
        $available = array_column($this->model->variants($globalId), null, 'id');
        $ids = $input['provide_variant_ids'] ?? [];
        $prices = $input['provide_variant_prices'] ?? [];
        $recipes = $input['provide_recipes'] ?? [];
        if (!is_array($ids) || !is_array($prices) || !is_array($recipes) || ($available && !$ids)) throw new InvalidArgumentException('Pilih minimal satu varian dan isi harga jualnya.');
        $variants = [];
        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string)$id) || !isset($available[$id])) throw new InvalidArgumentException('Varian tidak sesuai dengan produk global.');
            $price = $prices[$id] ?? '';
            if (!is_scalar($price) || trim((string)$price) === '') throw new InvalidArgumentException('Isi harga jual varian yang dipilih.');
            $price = $this->price($price, false, 'Harga jual varian');
            if ((float)$price <= 0) throw new InvalidArgumentException('Harga jual varian harus lebih dari 0.');
            $options = json_decode($available[$id]['options_json'], true, 512, JSON_THROW_ON_ERROR);
            $options = ProductVariantController::options(array_map([self::class, 'text'], array_keys($options)), array_map([self::class, 'text'], array_values($options)));
            $rows = $recipes[$id] ?? [];
            if (!is_array($rows) || count($rows) > 100) throw new InvalidArgumentException('Daftar nama meteran tidak valid.');
            $components = [];
            foreach ($rows as $row) {
                if (!is_array($row) || !is_string($row['name'] ?? null) || !is_scalar($row['quantity'] ?? null)) throw new InvalidArgumentException('Nama meteran atau jumlah tidak valid.');
                if (trim($row['name']) === '' && trim((string)$row['quantity']) === '') continue;
                $name = ProductionComponentController::name($row['name']); $quantity = (string)$row['quantity'];
                if (!preg_match('/^\d+(?:\.\d{1,4})?$/D', $quantity) || (float)$quantity <= 0 || (float)$quantity > 1000000) throw new InvalidArgumentException('Jumlah meteran harus lebih dari 0, maksimal 4 desimal.');
                $components[$name] = round(($components[$name] ?? 0) + (float)$quantity, 4);
                if ($components[$name] > 1000000) throw new InvalidArgumentException('Jumlah meteran terlalu besar.');
            }
            $variants[(int)$id] = ['options' => $options, 'price' => $price, 'components' => $components];
        }
        return $variants;
    }

    private function editVariant($globalId) {
        $id = filter_var($_POST['edit_variant_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $variants = array_column($this->model->variants($globalId, true), null, 'id');
        if (!$id || !isset($variants[$id])) throw new InvalidArgumentException('Pilih varian yang sesuai dengan produk global.');
        $scope = $_POST['variant_save_scope'] ?? 'global';
        if (!in_array($scope, ['global', 'linked'], true)) throw new InvalidArgumentException('Pilihan penerapan varian tidak valid.');
        $options = ProductVariantController::options($_POST['variant_option_names'] ?? [], $_POST['variant_option_values'] ?? []);
        $options = ProductVariantController::options(array_map([self::class, 'text'], array_keys($options)), array_map([self::class, 'text'], array_values($options)));
        $old = json_decode(self::variantKey($variants[$id]['options_json']), true, 512, JSON_THROW_ON_ERROR);
        $json = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $key = self::variantKey($json); $normalized = json_decode($key, true, 512, JSON_THROW_ON_ERROR);
        if (array_keys($old) !== array_keys($normalized)) throw new InvalidArgumentException('Jenis pilihan varian tetap. Ubah nilai pilihan yang tersedia.');
        foreach ($variants as $variant) if ((int)$variant['id'] !== $id && self::variantKey($variant['options_json']) === $key) throw new InvalidArgumentException('Kombinasi varian global sudah ada.');
        $linked = $scope === 'linked' ? $this->model->linkedVariantOptions($globalId, $id) : [];
        $prepared = []; $products = [];
        foreach ($linked as $row) {
            $productKey = $row['store_id'] . ':' . $row['product_id'];
            $products[$productKey] ??= $this->model->localVariants($row['store_id'], $row['product_id'], true);
            $localOptions = json_decode($row['options_json'], true, 512, JSON_THROW_ON_ERROR);
            $localKeys = array_map([self::class, 'text'], array_keys($localOptions)); sort($localKeys);
            if ($localKeys !== array_keys($normalized)) throw new InvalidArgumentException('Jenis pilihan varian pada cabang #' . $row['store_id'] . ' berbeda. Perubahan dibatalkan.');
            foreach ($products[$productKey] as $other) {
                if ((int)$other['id'] !== (int)$row['id'] && (self::variantKey($other['options_json']) === $key || (int)$other['global_variant_id'] === $id)) throw new InvalidArgumentException('Kombinasi varian sudah ada pada cabang #' . $row['store_id'] . '. Perubahan dibatalkan.');
            }
            $values = [];
            foreach ($localOptions as $name => $value) $values[$name] = $normalized[self::text($name)];
            $prepared[] = ['row' => $row, 'options' => $values];
        }
        $this->model->updateVariantOptions($globalId, $id, $json, hash('sha256', $key));
        foreach ($prepared as $item) {
            $row = $item['row'];
            $this->model->updateLocalVariantOptions($row['store_id'], $row['product_id'], $row['id'], $id, $item['options']);
        }
        $stores = $scope === 'linked' ? array_column($linked, 'store_id') : array_column($this->model->linkedStores($globalId), 'store_id');
        $message = 'Pilihan varian global diperbarui.';
        if ($scope === 'linked') $message .= ' ' . count($linked) . ' varian di ' . count(array_unique($stores)) . ' cabang ikut diperbarui.';
        return ['stores' => $stores, 'message' => $message];
    }

    private function provideToAll($global, $stores, $input) {
        if (self::text($global['category']) === '') throw new InvalidArgumentException('Isi kategori produk global sebelum menambahkan ke cabang.');
        $global['unit_type'] = self::unit($global['unit_type']);
        $price = $input['provide_price'] ?? '';
        if (!is_scalar($price) || trim((string)$price) === '') throw new InvalidArgumentException('Isi harga jual untuk produk baru.');
        $price = $this->price($price, false, 'Harga jual produk');
        if (!$this->model->hasStockTracking() || !hasStockTracking($this->db, 'products')) throw new InvalidArgumentException('Siapkan kelola stok produk global dan produk cabang terlebih dahulu.');
        $variants = $this->provisionVariants((int)$global['id'], $input);
        $components = new ProductionComponentController($this->db); $componentMasters = $components->isAvailable();
        $restricted = $variants ? $this->model->variantRestrictedProducts() : [];
        $history = new ProductHistoryController($this->db);
        $administrator = $history->isAvailable() ? $history->getAdministrator() : null;
        $cache = []; $issues = []; $created = $connected = $added = $linked = $skipped = 0;
        foreach ($stores as $storeRow) {
            $store = (int)$storeRow['store_id'];
            $locals = $this->model->localProducts($store, true);
            $matches = array_values(array_filter($locals, fn($p) => (int)$p['global_product_id'] === (int)$global['id']));
            if (!$matches) $matches = array_values(array_filter($locals, fn($p) => self::text($p['name']) === self::text($global['name']) && self::text($p['category']) === self::text($global['category'])));
            if (count($matches) > 1 || ($matches && (self::unit($matches[0]['unit_type']) !== self::unit($global['unit_type']) || (!empty($matches[0]['global_product_id']) && (int)$matches[0]['global_product_id'] !== (int)$global['id'])))) {
                $skipped++; if (count($issues) < 5) $issues[] = $storeRow['name'] . ': produk ganda, satuan berbeda, atau terhubung ke master lain';
                continue;
            }
            $product = $matches[0]['product_id'] ?? 0;
            if ($product && $variants && isset($restricted[$product])) {
                $skipped++; if (count($issues) < 5) $issues[] = $storeRow['name'] . ': produk memakai paket atau konversi laser';
                continue;
            }
            $current = $product ? $this->model->localVariants($store, $product, true) : [];
            $groups = $current ? array_keys(json_decode($current[0]['options_json'], true, 512, JSON_THROW_ON_ERROR)) : [];
            $names = array_map([self::class, 'text'], $groups); sort($names);
            foreach ($variants as $variant) {
                $incoming = array_keys($variant['options']); sort($incoming);
                if ($groups && $incoming !== $names) {
                    $skipped++; if (count($issues) < 5) $issues[] = $storeRow['name'] . ': jenis pilihan varian berbeda';
                    continue 2;
                }
            }
            if (!$product) {
                $categories = array_values(array_filter($this->model->categoriesForStore($store), fn($c) => self::text($c['name']) === self::text($global['category'])));
                if (count($categories) > 1) { $skipped++; if (count($issues) < 5) $issues[] = $storeRow['name'] . ': kategori ganda'; continue; }
                $category = $categories ? $categories[0]['category_id'] : $this->model->createCategory($store, $global['category']);
                $product = $this->model->createLocalProduct($store, $category, $global, $price);
                saveStockTracking($this->db, 'products', $product, ['track_stock' => (int)tracksStock($global)]);
                if ($administrator) $history->record($product, (int)$administrator['administrator_id']);
                $created++; $cache[$store] = true;
            } elseif (empty($matches[0]['global_product_id'])) {
                $this->model->linkProduct($store, $product, $global['id']); $connected++; $cache[$store] = true;
                foreach ($current as &$row) $row['global_variant_id'] = null;
                unset($row);
            }
            foreach ($variants as $id => $variant) {
                $key = self::variantKey(json_encode($variant['options'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                $matches = array_values(array_filter($current, fn($v) => (int)$v['global_variant_id'] === $id));
                if ($matches) continue;
                $matches = array_values(array_filter($current, fn($v) => self::variantKey($v['options_json']) === $key));
                if (count($matches) > 1 || ($matches && !empty($matches[0]['global_variant_id']))) {
                    $skipped++; if (count($issues) < 5) $issues[] = $storeRow['name'] . ': varian ganda atau terhubung ke varian global lain';
                    continue;
                }
                if ($matches) {
                    $this->model->linkVariant($store, $product, $matches[0]['id'], $id); $linked++;
                } else {
                    $options = $variant['options'];
                    if ($groups) {
                        $options = [];
                        foreach ($groups as $name) {
                            $value = $variant['options'][self::text($name)];
                            foreach ($current as $row) foreach (json_decode($row['options_json'], true, 512, JSON_THROW_ON_ERROR) as $existingName => $existingValue) {
                                if (self::text($existingName) === self::text($name) && self::text($existingValue) === $value) { $value = $existingValue; break 2; }
                            }
                            $options[$name] = $value;
                        }
                    }
                    $newId = $this->model->createLocalVariant($store, $product, $id, $options, $variant['price']);
                    foreach ($variant['components'] as $name => $quantity) {
                        $master = $componentMasters ? $components->findOrCreate($store, $name) : null;
                        $this->model->addLocalRecipe($newId, $master['name'] ?? $name, $quantity, $master['id'] ?? null);
                    }
                    $current[] = ['id' => $newId, 'options_json' => json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'global_variant_id' => $id];
                    $added++;
                }
                $cache[$store] = true;
            }
        }
        $message = "$created produk dan $added varian baru ditambahkan ke " . count($cache) . " cabang. $connected produk dan $linked varian lama dihubungkan. Stok awal produk baru 0; harga yang sudah ada dipertahankan.";
        if ($skipped) $message .= " $skipped dilewati: " . implode('; ', $issues) . ($skipped > count($issues) ? '; dan lainnya.' : '.');
        return ['stores' => array_keys($cache), 'message' => $message];
    }

    public function getLinkOptions() {
        if (!$this->canView()) { http_response_code(403); send_json_response(false, 'Halaman ini hanya untuk akun dengan akses ALL.'); }
        try {
            $store = filter_var($_GET['store_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $product = filter_var($_GET['product_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$store || !$product) throw new InvalidArgumentException('Pilihan toko atau produk tidak valid.');
            if (!$this->model->isAvailable()) throw new InvalidArgumentException('Skema Produk Global belum tersedia.');
            $local = $this->model->localProduct($store, $product);
            if (!$local) throw new InvalidArgumentException('Produk lokal tidak ditemukan pada toko ini.');
            $globals = $this->model->all();
            $globalId = filter_var($_GET['global_id'] ?? ($local['global_product_id'] ?? 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($globalId === false) throw new InvalidArgumentException('Pilihan produk global tidak valid.');
            if (!in_array($globalId, array_map('intval', array_column($globals, 'id')), true)) $globalId = 0;
            send_json_response(true, 'Pilihan produk global', [
                'local' => $local, 'globals' => $globals, 'global_id' => $globalId,
                'local_variants' => $this->model->localVariants($store, $product),
                'variants' => $globalId ? $this->model->variants($globalId) : []
            ]);
        } catch (Throwable $e) {
            http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
            if (!$e instanceof InvalidArgumentException) error_log('Global product links: ' . $e->getMessage());
            send_json_response(false, $e instanceof InvalidArgumentException ? $e->getMessage() : 'Pilihan produk global belum dapat dimuat. Coba lagi.');
        }
    }

    public function save() {
        if (!$this->canView()) { http_response_code(403); exit('Halaman ini hanya untuk akun dengan akses ALL.'); }
        $transaction = $saved = $provided = false;
        $cacheStores = [];
        $globalId = filter_var($_POST['global_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $store = filter_var($_POST['store_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $product = filter_var($_POST['product_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $command = $_POST['command'] ?? '';
        try {
            if ($globalId === false || $store === false || $product === false) throw new InvalidArgumentException('Pilihan produk atau toko tidak valid.');
            if (!is_string($_POST['csrf'] ?? null) || empty($_SESSION['global_product_csrf'])
                || !hash_equals($_SESSION['global_product_csrf'], $_POST['csrf'])) throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman.');
            if (!$this->model->isAvailable()) throw new InvalidArgumentException('Jalankan SQL global_products.sql terlebih dahulu.');
            if (!in_array($command, ['save', 'prices', 'failure_prices', 'variant_sale_prices', 'add_variant', 'edit_variant', 'import_product', 'link', 'match', 'provide_all'], true)) throw new InvalidArgumentException('Aksi tidak valid.');
            $this->db->begin_transaction();
            $transaction = true;
            $provisionStores = in_array($command, ['provide_all', 'edit_variant'], true) || ($command === 'add_variant' && ($_POST['add_to_stores'] ?? '') === '1') ? $this->model->stores(true) : [];
            $globals = array_column($this->model->all($command === 'import_product'), null, 'id');
            if ($globalId && !isset($globals[$globalId])) throw new InvalidArgumentException('Produk global tidak ditemukan.');
            if ($command === 'edit_variant') {
                if (!$globalId) throw new InvalidArgumentException('Pilih produk global terlebih dahulu.');
                $result = $this->editVariant($globalId);
                $cacheStores = $result['stores']; $message = $result['message'];
            } elseif ($command === 'provide_all') {
                if (!$globalId) throw new InvalidArgumentException('Pilih produk global terlebih dahulu.');
                $result = $this->provideToAll($globals[$globalId], $provisionStores, $_POST);
                $cacheStores = $result['stores']; $message = $result['message'];
            } elseif ($command === 'import_product') {
                $imported = $this->importProduct($store, $product, $globals);
                $globalId = $imported['id']; $category = $imported['category'];
                $message = 'Produk global beserta ' . $imported['variants'] . ' kombinasi varian berhasil ditambahkan. Produk sumber otomatis terhubung; tarif maklun dan kegagalan dimulai dari 0.';
            } elseif ($command === 'variant_sale_prices') {
                if (!$globalId) throw new InvalidArgumentException('Pilih produk global terlebih dahulu.');
                $ids = $_POST['sale_variant_ids'] ?? [];
                $prices = $_POST['variant_sale_prices'] ?? [];
                if (!is_array($ids) || !$ids || !is_array($prices)) throw new InvalidArgumentException('Pilih varian dan isi harga jual baru.');
                $variants = array_column($this->model->variants($globalId), null, 'id');
                $validated = [];
                foreach ($ids as $id) {
                    if (!is_scalar($id) || !ctype_digit((string)$id) || !isset($variants[$id])) throw new InvalidArgumentException('Varian tidak sesuai dengan produk global.');
                    $value = $prices[$id] ?? null;
                    if (!is_scalar($value) || trim((string)$value) === '') throw new InvalidArgumentException('Isi harga jual baru untuk setiap varian yang dipilih.');
                    $price = $this->price($value);
                    if ((float)$price <= 0) throw new InvalidArgumentException('Harga jual varian harus lebih dari 0.');
                    $validated[(int)$id] = $price;
                }
                $linked = $this->model->linkedSaleVariants($globalId, array_keys($validated));
                $groups = [];
                foreach ($linked as $row) $groups[$row['global_variant_id']][] = $row['id'];
                foreach ($validated as $id => $price) {
                    if (empty($groups[$id])) throw new InvalidArgumentException('Varian ' . self::label($variants[$id]['options_json']) . ' belum memiliki varian cabang yang terhubung.');
                    $this->model->updateVariantSalePrices($groups[$id], $price);
                }
                $cacheStores = array_column($linked, 'store_id');
                $message = count($linked) . ' varian di ' . count(array_unique($cacheStores)) . ' cabang berhasil diperbarui harga jualnya.';
            } elseif ($command === 'add_variant') {
                if (!$globalId) throw new InvalidArgumentException('Pilih produk global sebelum menambah varian.');
                $optionNames = $_POST['variant_option_names'] ?? [];
                $optionValues = $_POST['variant_option_values'] ?? [];
                if (!is_array($optionNames) || !is_array($optionValues) || count($optionNames) !== count($optionValues) || count($optionNames) > 8) throw new InvalidArgumentException('Isi maksimal 8 pasangan nama dan nilai varian.');
                $names = $values = [];
                $optionValues = array_values($optionValues);
                foreach (array_values($optionNames) as $index => $optionName) {
                    $optionValue = $optionValues[$index];
                    if (!is_string($optionName) || !is_string($optionValue)) throw new InvalidArgumentException('Nama dan nilai varian harus berupa teks.');
                    $optionName = self::text($optionName); $optionValue = self::text($optionValue);
                    if ($optionName === '' && $optionValue === '') continue;
                    $names[] = $optionName; $values[] = $optionValue;
                }
                $options = ProductVariantController::options($names, $values);
                $json = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $combination = self::variantKey($json);
                foreach ($this->model->variants($globalId) as $variant) {
                    if (self::variantKey($variant['options_json']) === $combination) throw new InvalidArgumentException('Kombinasi varian global sudah ada.');
                }
                $variantId = $this->model->addVariant($globalId, $json, hash('sha256', $combination));
                $message = 'Varian global berhasil ditambahkan.';
                if (($_POST['add_to_stores'] ?? '') === '1') {
                    $input = $_POST;
                    $input['provide_variant_ids'] = [$variantId];
                    $input['provide_variant_prices'] = [$variantId => $_POST['provide_new_price'] ?? ''];
                    $input['provide_recipes'] = [$variantId => $_POST['provide_new_recipes'] ?? []];
                    $result = $this->provideToAll($globals[$globalId], $provisionStores, $input);
                    $cacheStores = $result['stores']; $provided = true;
                    $message .= ' ' . $result['message'];
                }
            } elseif (in_array($command, ['prices', 'failure_prices'], true)) {
                if (!$globalId) throw new InvalidArgumentException('Pilih produk global terlebih dahulu.');
                $saveMaklun = $command === 'prices';
                $saveFailure = $command === 'failure_prices' || array_key_exists('failed_price', $_POST) || array_key_exists('variant_failure_prices', $_POST);
                $prices = $saveMaklun ? ($_POST['variant_prices'] ?? []) : [];
                $failurePrices = $saveFailure ? ($_POST['variant_failure_prices'] ?? []) : [];
                if (!is_array($prices) || !is_array($failurePrices)) throw new InvalidArgumentException('Harga varian tidak valid.');
                if ($saveFailure && !$this->model->hasFailurePrices()) throw new InvalidArgumentException('Jalankan SQL global_failure_prices.sql terlebih dahulu.');
                if ($failurePrices && !$this->model->hasVariantFailurePrices()) throw new InvalidArgumentException('Jalankan SQL global_variant_failure_prices.sql terlebih dahulu.');
                $variants = array_column($this->model->variants($globalId), null, 'id');
                foreach (array_merge(array_keys($prices), array_keys($failurePrices)) as $id) {
                    if (!isset($variants[$id])) throw new InvalidArgumentException('Varian tidak sesuai dengan produk global.');
                }
                if ($saveMaklun) {
                    $this->model->savePrice($globalId, $this->price($_POST['maklun_price'] ?? $globals[$globalId]['maklun_price']));
                    foreach ($prices as $id => $value) $this->model->saveVariantPrice($id, $globalId, $this->price($value, true));
                }
                if ($saveFailure) {
                    $this->model->saveFailurePrice($globalId, $this->price($_POST['failed_price'] ?? $globals[$globalId]['failed_price']));
                    foreach ($failurePrices as $id => $value) $this->model->saveVariantFailurePrice($id, $globalId, $this->price($value, true));
                }
                $message = $saveMaklun && $saveFailure ? 'Tarif maklun dan harga kegagalan berhasil disimpan.'
                    : ($saveFailure ? 'Harga kegagalan global berhasil disimpan.' : 'Tarif maklun berhasil disimpan.');
            } elseif ($command === 'save') {
                $name = $_POST['name'] ?? '';
                $category = $_POST['category'] ?? '';
                $unit = $_POST['unit_type'] ?? '';
                if (!is_string($name) || !is_string($category) || !is_string($unit)) throw new InvalidArgumentException('Data produk tidak valid.');
                $name = self::text($name); $category = self::text($category); $unit = self::unit($unit);
                if ($name === '' || strlen($name) > 255 || strlen($category) > 255 || !preg_match('/^[A-Z0-9]{1,10}$/D', $unit)) throw new InvalidArgumentException('Isi nama, kategori, dan satuan dengan benar.');
                $scope = $_POST['save_scope'] ?? 'global';
                if (!in_array($scope, ['global', 'linked'], true)) throw new InvalidArgumentException('Pilihan penerapan tidak valid.');
                $fields = $scope === 'linked' ? ($_POST['linked_fields'] ?? []) : [];
                $allowed = ['name', 'category', 'unit_type', 'price', 'track_stock'];
                if (!is_array($fields) || array_filter($fields, function ($field) use ($allowed) { return !is_string($field) || !in_array($field, $allowed, true); })) throw new InvalidArgumentException('Pilihan kolom produk tidak valid.');
                if ($scope === 'linked' && (!$globalId || !$fields)) throw new InvalidArgumentException('Pilih minimal satu kolom untuk produk terhubung.');
                if (in_array('unit_type', $fields, true) && !in_array($unit, ['PCS', 'M', 'CM', 'KG', 'MENIT'], true)) throw new InvalidArgumentException('Satuan produk tidak valid.');
                $trackStock = $globals[$globalId]['track_stock'] ?? null;
                if (array_key_exists('track_stock', $_POST)) {
                    if (!$this->model->hasStockTracking()) throw new InvalidArgumentException('Jalankan SQL global_product_stock.sql terlebih dahulu.');
                    if (!in_array($_POST['track_stock'], ['0', '1'], true)) throw new InvalidArgumentException('Pilihan kelola stok tidak valid.');
                    $trackStock = (int)$_POST['track_stock'];
                }
                $price = $this->price($_POST['maklun_price'] ?? ($globals[$globalId]['maklun_price'] ?? '0'));
                $prices = $_POST['variant_prices'] ?? [];
                if (!is_array($prices)) throw new InvalidArgumentException('Harga varian tidak valid.');
                $variants = array_column($globalId ? $this->model->variants($globalId) : [], null, 'id');
                foreach ($prices as $id => $value) if (!isset($variants[$id])) throw new InvalidArgumentException('Varian tidak sesuai dengan produk global.');
                $globalId = $this->model->save($globalId, $name, $category, $unit, $price, $trackStock);
                foreach ($prices as $id => $value) $this->model->saveVariantPrice($id, $globalId, $this->price($value, true));
                $message = 'Data produk global berhasil disimpan.';
                if ($scope === 'linked') $message .= ' ' . $this->applyToLinkedProducts($globalId, $fields, $name, $category, $unit, $trackStock);
            } else {
                $storeIds = array_map('intval', array_column($this->model->stores(), 'store_id'));
                if (!in_array($store, $storeIds, true)) throw new InvalidArgumentException('Toko tidak ditemukan.');
                if ($command === 'match') {
                    $allStores = ($_POST['all_stores'] ?? '') === '1';
                    $targets = $allStores ? $storeIds : [$store];
                    sort($targets, SORT_NUMERIC);
                    $variantGroups = [];
                    foreach ($this->model->variants() as $variant) {
                        $variantGroups[$variant['global_product_id']][self::variantKey($variant['options_json'])][] = $variant;
                    }
                    $counts = [];
                    foreach ($targets as $target) {
                        foreach ($this->matchStore($target, $globals, $variantGroups) as $key => $count) $counts[$key] = ($counts[$key] ?? 0) + $count;
                    }
                    $message = ($allStores ? count($targets) . ' cabang diproses. ' : '') . $this->matchMessage($counts);
                    $cacheStores = $targets;
                } else {
                    $locals = array_column($this->model->localProducts($store, true), null, 'product_id');
                    if (!isset($locals[$product])) throw new InvalidArgumentException('Produk lokal tidak ditemukan pada toko ini.');
                    if ($globalId && self::unit($locals[$product]['unit_type']) !== self::unit($globals[$globalId]['unit_type'])) throw new InvalidArgumentException('Satuan produk lokal dan global berbeda.');
                    $variants = array_column($globalId ? $this->model->variants($globalId) : [], null, 'id');
                    $links = $_POST['variant_links'] ?? [];
                    if (!is_array($links)) throw new InvalidArgumentException('Hubungan varian tidak valid.');
                    $localVariants = $this->model->localVariants($store, $product, true);
                    $localIds = array_column($localVariants, 'id');
                    foreach ($links as $id => $value) if (!in_array((int)$id, array_map('intval', $localIds), true)) throw new InvalidArgumentException('Varian lokal tidak sesuai.');
                    $this->model->linkProduct($store, $product, $globalId ?: null);
                    foreach ($localVariants as $variant) {
                        $target = $links[$variant['id']] ?? '';
                        if ($target !== '' && (!is_scalar($target) || !ctype_digit((string)$target) || !$globalId || !isset($variants[$target]))) throw new InvalidArgumentException('Varian global tidak sesuai dengan produknya.');
                        $this->model->linkVariant($store, $product, $variant['id'], $target === '' ? null : (int)$target);
                    }
                    $message = 'Hubungan produk global berhasil disimpan.';
                }
            }
            if (!$provided) {
                if (in_array($command, ['save', 'prices', 'failure_prices', 'add_variant', 'import_product'], true)) $cacheStores = array_column($this->model->linkedStores($globalId), 'store_id');
                elseif (!in_array($command, ['match', 'variant_sale_prices', 'provide_all', 'edit_variant'], true)) $cacheStores = [$store];
            }
            $this->db->commit();
            $transaction = false;
            $saved = true;
            $_SESSION['global_product_success'] = $message;
        } catch (Throwable $e) {
            if ($transaction) $this->db->rollback();
            $_SESSION['global_product_error'] = $e instanceof InvalidArgumentException ? $e->getMessage() : 'Produk global gagal disimpan. Periksa data lalu coba lagi.';
            error_log('Global product: ' . $e->getMessage());
        }
        if ($saved) {
            try {
                $modules = $command === 'variant_sale_prices' ? ['products', 'product_variants', 'product_price_tiers', 'orders'] : ['products', 'failures'];
                if ($command === 'import_product') $modules = ['products', 'product_variants', 'failures', 'orders'];
                if ($command === 'provide_all' || $provided) $modules = ['products', 'categories', 'product_variants', 'production_components', 'failures', 'orders'];
                if ($command === 'edit_variant') $modules = ['products', 'product_variants', 'failures', 'orders'];
                if ($command === 'save' && ($scope ?? '') === 'linked') {
                    $modules[] = 'orders';
                    if (in_array('category', $fields, true)) $modules[] = 'categories';
                }
                foreach (array_unique($cacheStores) as $id) updateStoreCache($id, $modules);
            } catch (Throwable $e) {
                error_log('Global product cache: ' . $e->getMessage());
                $_SESSION['global_product_error'] = 'Data tersimpan, tetapi cache belum diperbarui. Gunakan Update Cache di halaman Produk.';
            }
        }
        $base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        if ($command === 'link' && ($_POST['return_to'] ?? '') === 'products') {
            if (!empty($_SESSION['global_product_error'])) $_SESSION['swal_error'] = $_SESSION['global_product_error'];
            else $_SESSION['swal_success'] = $_SESSION['global_product_success'] ?? 'Hubungan produk global berhasil disimpan.';
            unset($_SESSION['global_product_error'], $_SESSION['global_product_success']);
            $filters = is_array($_POST['return_filters'] ?? null) ? $_POST['return_filters'] : [];
            header('Location: ' . ($base !== '' ? '/' . $base : '') . '/products?' . http_build_query([
                'store_id' => $store,
                'category_id' => max(0, (int)($filters['category_id'] ?? 0)),
                'search' => is_string($filters['search'] ?? null) ? $filters['search'] : '',
                'limit' => max(1, (int)($filters['limit'] ?? 25)),
                'page' => max(1, (int)($filters['page'] ?? 1))
            ]));
            exit;
        }
        $returnCategory = in_array($command, ['save', 'import_product'], true) && isset($category) ? $category : ($_POST['global_category'] ?? ($globals[$globalId]['category'] ?? ''));
        header('Location: ' . ($base !== '' ? '/' . $base : '') . '/global-products?' . http_build_query([
            'tab' => $command === 'import_product' && $saved ? 'prices' : ($_POST['tab'] ?? 'prices'), 'global_category' => is_string($returnCategory) ? $returnCategory : '',
            'global_id' => $globalId, 'store_id' => $store, 'product_id' => $product,
            'local_category' => is_string($_POST['local_category'] ?? null) ? $_POST['local_category'] : ''
        ]));
        exit;
    }
}
