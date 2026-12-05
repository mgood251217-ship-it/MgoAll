<?php

class GlobalProduct {
    private $db;
    private $ready;
    private $failurePricesReady;
    private $variantFailurePricesReady;
    private $stockTrackingReady;

    public function __construct($db) { $this->db = $db; }

    public function isAvailable() {
        if ($this->ready === null) {
            $row = $this->db->query("SELECT
                (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME IN ('global_products', 'global_product_variants')) AS tables_ready,
                (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                    AND ((TABLE_NAME = 'products' AND COLUMN_NAME = 'global_product_id')
                      OR (TABLE_NAME = 'product_variants' AND COLUMN_NAME = 'global_variant_id'))) AS columns_ready")->fetch_assoc();
            $this->ready = (int)$row['tables_ready'] === 2 && (int)$row['columns_ready'] === 2;
        }
        return $this->ready;
    }

    public function hasStockTracking() {
        if (!$this->isAvailable()) return false;
        if ($this->stockTrackingReady === null) {
            $row = $this->db->query("SELECT COUNT(*) AS total FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'global_products' AND COLUMN_NAME = 'track_stock'")->fetch_assoc();
            $this->stockTrackingReady = (int)$row['total'] === 1;
        }
        return $this->stockTrackingReady;
    }

    public function hasFailurePrices() {
        if (!$this->isAvailable()) return false;
        if ($this->failurePricesReady === null) {
            $row = $this->db->query("SELECT COUNT(*) AS total FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'global_products' AND COLUMN_NAME = 'failed_price'")->fetch_assoc();
            $this->failurePricesReady = (int)$row['total'] === 1;
        }
        return $this->failurePricesReady;
    }

    public function hasVariantFailurePrices() {
        if (!$this->hasFailurePrices()) return false;
        if ($this->variantFailurePricesReady === null) {
            $row = $this->db->query("SELECT COUNT(*) AS total FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND
                    ((TABLE_NAME = 'global_product_variants' AND COLUMN_NAME = 'failed_price')
                     OR (TABLE_NAME = 'failure' AND COLUMN_NAME = 'product_variant_id'))")->fetch_assoc();
            $this->variantFailurePricesReady = (int)$row['total'] === 2;
        }
        return $this->variantFailurePricesReady;
    }

    public function failureVariants($ids, $store) {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) return [];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $price = $joins = '';
        if ($this->hasVariantFailurePrices()) {
            $price = ', COALESCE(gv.failed_price, gp.failed_price, 0) AS failed_price';
            $joins = 'LEFT JOIN global_products gp ON gp.id = p.global_product_id
                LEFT JOIN global_product_variants gv ON gv.id = v.global_variant_id AND gv.global_product_id = gp.id';
        }
        return $this->query("SELECT v.id, v.product_id, v.options_json $price FROM product_variants v
            JOIN products p ON p.product_id = v.product_id AND p.store_id = v.store_id
            $joins WHERE v.store_id = ? AND v.id IN ($placeholders)", array_merge([$store], $ids));
    }

    public function saveVariantFailurePrice($id, $product, $price) {
        $this->query('UPDATE global_product_variants SET failed_price = ? WHERE id = ? AND global_product_id = ?', [$price, $id, $product]);
    }

    public function pricesForProducts($ids, $store) {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids || !$this->isAvailable()) return [];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $failedPrice = $this->hasFailurePrices() ? 'g.failed_price' : '0';
        return $this->query("SELECT p.product_id, g.id AS global_product_id, g.name AS global_name,
                g.maklun_price AS reasonable_price, $failedPrice AS failed_price
            FROM products p JOIN global_products g ON g.id = p.global_product_id
            WHERE p.store_id = ? AND p.product_id IN ($placeholders)", array_merge([$store], $ids));
    }

    public function saveFailurePrice($id, $price) {
        $this->query('UPDATE global_products SET failed_price = ? WHERE id = ?', [$price, $id]);
    }

    public function linkedStores($id) {
        return $this->query('SELECT DISTINCT store_id FROM products WHERE global_product_id = ?', [$id]);
    }

    private function query($sql, $params = []) {
        $stmt = $this->db->prepare($sql);
        if ($params) $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        return $rows;
    }

    public function all($lock = false) {
        return $this->query('SELECT * FROM global_products ORDER BY category, name, id' . ($lock ? ' FOR UPDATE' : ''));
    }

    public function catalogSummary($ids) {
        if (!$ids) return [];
        $marks = implode(',', array_fill(0, count($ids), '?'));
        return $this->query("SELECT g.id, COALESCE(v.variants, 0) AS variants,
                COALESCE(p.products, 0) AS products, COALESCE(p.stores, 0) AS stores
            FROM global_products g
            LEFT JOIN (SELECT global_product_id, COUNT(*) AS variants FROM global_product_variants GROUP BY global_product_id) v ON v.global_product_id = g.id
            LEFT JOIN (SELECT global_product_id, COUNT(*) AS products, COUNT(DISTINCT store_id) AS stores FROM products
                WHERE global_product_id IS NOT NULL GROUP BY global_product_id) p ON p.global_product_id = g.id
            WHERE g.id IN ($marks)", $ids);
    }

    public function variants($product = 0, $lock = false) {
        return $this->query('SELECT * FROM global_product_variants WHERE (? = 0 OR global_product_id = ?) ORDER BY id' . ($lock ? ' FOR UPDATE' : ''), [$product, $product]);
    }

    public function updateVariantOptions($product, $variant, $json, $key) {
        $this->query('UPDATE global_product_variants SET options_json = ?, combination_key = ? WHERE id = ? AND global_product_id = ?', [$json, $key, $variant, $product]);
    }

    public function linkedVariantOptions($product, $variant) {
        return $this->query('SELECT v.id, v.store_id, v.product_id, v.options_json FROM product_variants v
            JOIN products p ON p.product_id = v.product_id AND p.store_id = v.store_id
            WHERE p.global_product_id = ? AND v.global_variant_id = ? ORDER BY v.store_id, v.product_id, v.id FOR UPDATE', [$product, $variant]);
    }

    public function updateLocalVariantOptions($store, $product, $variant, $global, $options) {
        $json = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $key = json_encode(array_values($options), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->query('UPDATE product_variants SET options_json = ?, combination_key = SHA2(LOWER(?), 256)
            WHERE id = ? AND store_id = ? AND product_id = ? AND global_variant_id = ?', [$json, $key, $variant, $store, $product, $global]);
    }

    public function stores($lock = false) {
        return $this->query('SELECT store_id, name FROM stores ORDER BY ' . ($lock ? 'store_id FOR UPDATE' : 'name, store_id'));
    }

    public function provisionRecipes($id, $masters) {
        $name = $masters ? 'COALESCE(m.name, c.name)' : 'c.name';
        $join = $masters ? 'LEFT JOIN production_components m ON m.id = c.component_id AND m.store_id = v.store_id' : '';
        return $this->query("SELECT v.id AS variant_id, v.global_variant_id, $name AS name, c.quantity
            FROM product_variants v JOIN products p ON p.product_id = v.product_id AND p.store_id = v.store_id
            JOIN global_product_variants g ON g.id = v.global_variant_id AND g.global_product_id = p.global_product_id
            JOIN product_variant_components c ON c.variant_id = v.id $join
            WHERE p.global_product_id = ? ORDER BY (v.store_id = 5) DESC, (v.store_id = 25) DESC, v.store_id, v.id, c.id", [$id]);
    }

    public function variantRestrictedProducts() {
        $tables = $this->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME IN ('product_package', 'product_laser_conversion', 'product_bundles')");
        $ids = [];
        foreach ($tables as $table) foreach ($this->query('SELECT DISTINCT product_id FROM `' . $table['TABLE_NAME'] . '`') as $row) $ids[(int)$row['product_id']] = true;
        return $ids;
    }

    public function createLocalProduct($store, $category, $global, $price) {
        $this->query('INSERT INTO products (store_id, category_id, name, unit_type, price, stock, global_product_id) VALUES (?, ?, ?, ?, ?, 0, ?)',
            [$store, $category, $global['name'], $global['unit_type'], $price, $global['id']]);
        return (int)$this->db->insert_id;
    }

    public function createLocalVariant($store, $product, $global, $options, $price) {
        $json = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $key = json_encode(array_values($options), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->query('INSERT INTO product_variants (store_id, product_id, options_json, combination_key, price, global_variant_id) VALUES (?, ?, ?, SHA2(LOWER(?), 256), ?, ?)',
            [$store, $product, $json, $key, $price, $global]);
        return (int)$this->db->insert_id;
    }

    public function addLocalRecipe($variant, $name, $quantity, $component = null) {
        $sql = 'INSERT INTO product_variant_components (variant_id, name, quantity' . ($component === null ? '' : ', component_id') . ') VALUES (?, ?, ?' . ($component === null ? '' : ', ?') . ')';
        $params = [$variant, $name, $quantity];
        if ($component !== null) $params[] = $component;
        $this->query($sql, $params);
    }

    public function localProducts($store, $lock = false) {
        return $this->query('SELECT p.product_id, p.store_id, p.name, p.unit_type, p.global_product_id,
                COALESCE(c.name, \'\') AS category
            FROM products p LEFT JOIN categories c ON c.category_id = p.category_id AND c.store_id = p.store_id
            WHERE p.store_id = ? ORDER BY c.name, p.name, p.product_id' . ($lock ? ' FOR UPDATE' : ''), [$store]);
    }

    public function localProduct($store, $product, $lock = false) {
        $rows = $this->query("SELECT p.*, COALESCE(c.name, '') AS category
            FROM products p LEFT JOIN categories c ON c.category_id = p.category_id AND c.store_id = p.store_id
            WHERE p.store_id = ? AND p.product_id = ?" . ($lock ? ' FOR UPDATE' : ''), [$store, $product]);
        return $rows[0] ?? null;
    }

    public function localVariants($store, $product = 0, $lock = false) {
        return $this->query('SELECT id, product_id, options_json, global_variant_id, price FROM product_variants
            WHERE store_id = ? AND (? = 0 OR product_id = ?) ORDER BY id' . ($lock ? ' FOR UPDATE' : ''), [$store, $product, $product]);
    }

    public function save($id, $name, $category, $unit, $price, $trackStock = null) {
        if ($id) {
            $this->query('UPDATE global_products SET name = ?, category = ?, unit_type = ?, maklun_price = ? WHERE id = ?', [$name, $category, $unit, $price, $id]);
        } else {
            $this->query('INSERT INTO global_products (name, category, unit_type, maklun_price) VALUES (?, ?, ?, ?)', [$name, $category, $unit, $price]);
            $id = (int)$this->db->insert_id;
        }
        if ($trackStock !== null) $this->query('UPDATE global_products SET track_stock = ? WHERE id = ?', [$trackStock, $id]);
        return $id;
    }

    public function linkedSummary($id) {
        return $this->query('SELECT COUNT(*) AS products, COUNT(DISTINCT store_id) AS stores FROM products WHERE global_product_id = ?', [$id])[0];
    }

    public function linkedProducts($id) {
        return $this->query('SELECT product_id, store_id FROM products WHERE global_product_id = ? ORDER BY store_id, product_id FOR UPDATE', [$id]);
    }

    public function updateLinkedProducts($id, $values) {
        if (!$values) return;
        $allowed = ['name', 'unit_type', 'price', 'track_stock'];
        if (array_diff(array_keys($values), $allowed)) throw new InvalidArgumentException('Kolom produk tidak valid.');
        $columns = array_map(function ($column) { return '`' . $column . '` = ?'; }, array_keys($values));
        $this->query('UPDATE products SET ' . implode(', ', $columns) . ' WHERE global_product_id = ?', array_merge(array_values($values), [$id]));
    }

    public function categoriesForStore($store) {
        $this->query('SELECT store_id FROM stores WHERE store_id = ? FOR UPDATE', [$store]);
        return $this->query('SELECT category_id, name FROM categories WHERE store_id = ? ORDER BY category_id FOR UPDATE', [$store]);
    }

    public function createCategory($store, $name) {
        $this->query('INSERT INTO categories (name, store_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())', [$name, $store]);
        return (int)$this->db->insert_id;
    }

    public function updateLinkedCategory($id, $store, $category) {
        $this->query('UPDATE products SET category_id = ? WHERE global_product_id = ? AND store_id = ?', [$category, $id, $store]);
    }

    public function savePrice($id, $price) {
        $this->query('UPDATE global_products SET maklun_price = ? WHERE id = ?', [$price, $id]);
    }

    public function saveVariantPrice($id, $product, $price) {
        $this->query('UPDATE global_product_variants SET maklun_price = ? WHERE id = ? AND global_product_id = ?', [$price, $id, $product]);
    }

    public function addVariant($product, $json, $key) {
        $this->query('INSERT INTO global_product_variants (global_product_id, options_json, combination_key) VALUES (?, ?, ?)', [$product, $json, $key]);
        return (int)$this->db->insert_id;
    }

    public function variantSaleSummary($product) {
        return $this->query('SELECT v.global_variant_id AS id, COUNT(*) AS variant_count,
                COUNT(DISTINCT v.store_id) AS store_count, MIN(v.price) AS min_price, MAX(v.price) AS max_price
            FROM product_variants v
            JOIN products p ON p.product_id=v.product_id AND p.store_id=v.store_id
            JOIN global_product_variants g ON g.id=v.global_variant_id AND g.global_product_id=p.global_product_id
            WHERE p.global_product_id=? GROUP BY v.global_variant_id', [$product]);
    }

    public function linkedSaleVariants($product, $variants) {
        if (!$variants) return [];
        $marks=implode(',',array_fill(0,count($variants),'?'));
        return $this->query("SELECT v.id,v.store_id,v.global_variant_id FROM product_variants v
            JOIN products p ON p.product_id=v.product_id AND p.store_id=v.store_id
            JOIN global_product_variants g ON g.id=v.global_variant_id AND g.global_product_id=p.global_product_id
            WHERE p.global_product_id=? AND v.global_variant_id IN ($marks)
            ORDER BY v.store_id,v.id FOR UPDATE", array_merge([$product],$variants));
    }

    public function updateVariantSalePrices($ids, $price) {
        if (!$ids) return;
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $this->query("UPDATE product_variants SET price=? WHERE id IN ($marks)",array_merge([$price],$ids));
    }

    public function linkProduct($store, $product, $global) {
        // Hubungan varian lama dilepas saat produk dipindahkan ke master lain.
        $this->query('UPDATE product_variants SET global_variant_id = NULL WHERE store_id = ? AND product_id = ?
            AND EXISTS (SELECT 1 FROM products p WHERE p.product_id = ? AND p.store_id = ?
                AND NOT (p.global_product_id <=> ?))', [$store, $product, $product, $store, $global]);
        $this->query('UPDATE products SET global_product_id = ? WHERE product_id = ? AND store_id = ?', [$global, $product, $store]);
    }

    public function linkVariant($store, $product, $variant, $global) {
        $this->query('UPDATE product_variants SET global_variant_id = ? WHERE id = ? AND product_id = ? AND store_id = ?', [$global, $variant, $product, $store]);
    }

    public function copyLinks($products, $variants = []) {
        if (!$this->isAvailable()) return;
        foreach ($products as $source => $target) {
            $rows = $this->query('SELECT p.global_product_id FROM products p JOIN global_products g ON g.id = p.global_product_id WHERE p.product_id = ?', [$source]);
            if ($rows) $this->query('UPDATE products SET global_product_id = ? WHERE product_id = ? AND global_product_id IS NULL', [$rows[0]['global_product_id'], $target]);
        }
        foreach ($variants as $source => $target) {
            $rows = $this->query('SELECT v.global_variant_id, g.global_product_id FROM product_variants v
                JOIN global_product_variants g ON g.id = v.global_variant_id
                JOIN products p ON p.product_id = v.product_id AND p.store_id = v.store_id AND p.global_product_id = g.global_product_id
                WHERE v.id = ?', [$source]);
            if ($rows) $this->query('UPDATE product_variants SET global_variant_id = ? WHERE id = ? AND global_variant_id IS NULL
                AND EXISTS (SELECT 1 FROM products p WHERE p.product_id = product_variants.product_id
                    AND p.store_id = product_variants.store_id AND p.global_product_id = ?)', [$rows[0]['global_variant_id'], $target, $rows[0]['global_product_id']]);
        }
    }
}
