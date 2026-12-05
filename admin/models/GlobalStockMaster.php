<?php
require_once __DIR__ . '/GlobalStock.php';

class GlobalStockMaster {
    private $db;
    private $ready;

    public function __construct($db) { $this->db = $db; }

    private function statement($sql, $types = '', $params = []) {
        $stmt = $this->db->prepare($sql);
        if ($params) $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) throw new RuntimeException('Data master stok opname gagal disimpan.');
        return $stmt;
    }

    private function rows($sql, $types = '', $params = []) {
        $stmt = $this->statement($sql, $types, $params);
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $rows;
    }

    public function isAvailable() {
        if ($this->ready === null) {
            $tables = $this->db->query("SELECT COUNT(*) AS total FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('global_stock_masters', 'global_stock_master_categories')")->fetch_assoc();
            $stock = new GlobalStock($this->db);
            $this->ready = (int)$tables['total'] === 2 && $stock->hasMasterLinks() && $stock->hasVariantUnits();
        }
        return $this->ready;
    }

    public function categories() { return $this->rows('SELECT * FROM global_stock_master_categories ORDER BY name, id'); }
    public function stores($lock = false) { return $this->rows('SELECT store_id, name FROM stores ORDER BY store_id' . ($lock ? ' FOR UPDATE' : '')); }

    public function all() {
        return $this->rows('SELECT m.*, c.name AS category_name, COALESCE(l.linked_count, 0) AS linked_count
            FROM global_stock_masters m JOIN global_stock_master_categories c ON c.id = m.category_id
            LEFT JOIN (SELECT global_stock_master_id, COUNT(*) AS linked_count FROM global_stocks
                WHERE global_stock_master_id IS NOT NULL GROUP BY global_stock_master_id) l ON l.global_stock_master_id = m.id
            ORDER BY c.name, m.name, m.variant, m.id');
    }

    public function find($id) {
        return $this->rows('SELECT m.*, c.name AS category_name FROM global_stock_masters m
            JOIN global_stock_master_categories c ON c.id = m.category_id WHERE m.id = ?', 'i', [$id])[0] ?? null;
    }

    public function options() {
        return $this->rows('SELECT m.id, m.name, m.variant, m.unit_type, m.category_id, c.name AS category_name
            FROM global_stock_masters m JOIN global_stock_master_categories c ON c.id = m.category_id
            ORDER BY c.name, m.name, m.variant, m.id');
    }

    public function localItems($store = 0) {
        return $this->rows('SELECT s.*, c.name AS category_name FROM global_stocks s
            JOIN global_stock_categories c ON c.id = s.global_stock_category_id AND c.store_id = s.store_id'
            . ($store ? ' WHERE s.store_id = ?' : '') . ' ORDER BY s.store_id, s.id', $store ? 'i' : '', $store ? [$store] : []);
    }

    public function inventory() {
        return $this->rows('SELECT id, store_id, name, variant, unit_type, global_stock_master_id FROM global_stocks ORDER BY store_id, id');
    }

    public function storeLinks($store) {
        return $this->rows('SELECT s.id AS stock_id, s.global_stock_master_id AS reference_id,
            m.id AS master_id, m.name, m.variant, m.unit_type, m.category_id, c.name AS category_name
            FROM global_stocks s LEFT JOIN global_stock_masters m ON m.id = s.global_stock_master_id
            LEFT JOIN global_stock_master_categories c ON c.id = m.category_id
            WHERE s.store_id = ? AND s.global_stock_master_id IS NOT NULL', 'i', [$store]);
    }

    public function addCategory($name, $key, $source = null) {
        $stmt = $this->statement('INSERT INTO global_stock_master_categories (name, name_key, source_store_id) VALUES (?, ?, ?)', 'ssi', [$name, $key, $source]);
        $id = $stmt->insert_id; $stmt->close(); return $id;
    }

    public function saveItem($data, $id = 0) {
        $values = [$data['category_id'], $data['name'], $data['variant'], $data['unit_type'], $data['price'], $data['identity_key']];
        if ($id) {
            $values[] = $id;
            $stmt = $this->statement('UPDATE global_stock_masters SET category_id = ?, name = ?, variant = ?, unit_type = ?, price = ?, identity_key = ? WHERE id = ?', 'isssssi', $values);
        } else {
            $values[] = $data['source_store_id'] ?? null;
            $stmt = $this->statement('INSERT INTO global_stock_masters (category_id, name, variant, unit_type, price, identity_key, source_store_id) VALUES (?, ?, ?, ?, ?, ?, ?)', 'isssssi', $values);
            $id = $stmt->insert_id;
        }
        $stmt->close(); return $id;
    }

    public function link($store, $id, $master) {
        $stmt = $this->statement('UPDATE global_stocks SET global_stock_master_id = ? WHERE id = ? AND store_id = ?', 'iii', [$master ?: null, $id, $store]);
        $stmt->close();
    }

    public function linkedInStore($store, $master) {
        return $this->rows('SELECT id, unit_type FROM global_stocks WHERE store_id = ? AND global_stock_master_id = ?', 'ii', [$store, $master]);
    }

    public function hasDifferentUnit($master, $unit) {
        return (bool)$this->rows('SELECT id FROM global_stocks WHERE global_stock_master_id = ? AND UPPER(TRIM(unit_type)) <> ? LIMIT 1', 'is', [$master, $unit]);
    }

    public function linkedItems($master) {
        return $this->rows('SELECT id, store_id FROM global_stocks WHERE global_stock_master_id = ? ORDER BY store_id, id', 'i', [$master]);
    }

    public function updateLinkedItem($id, $store, $master, $changes) {
        $allowed = ['name', 'variant', 'unit_type', 'price', 'global_stock_category_id'];
        if (!$changes || array_diff(array_keys($changes), $allowed)) throw new InvalidArgumentException('Kolom barang cabang tidak valid.');
        $sets = implode(', ', array_map(fn($column) => "$column = ?", array_keys($changes)));
        $stmt = $this->statement("UPDATE global_stocks SET $sets WHERE id = ? AND store_id = ? AND global_stock_master_id = ?",
            str_repeat('s', count($changes)) . 'iii', array_merge(array_values($changes), [$id, $store, $master]));
        $stmt->close();
    }

    public function deleteItem($id) {
        if ($this->rows('SELECT id FROM global_stocks WHERE global_stock_master_id = ? LIMIT 1', 'i', [$id])) throw new DomainException('Master stok opname masih terhubung dengan barang cabang.');
        $stmt = $this->statement('DELETE FROM global_stock_masters WHERE id = ?', 'i', [$id]); $stmt->close();
    }
}
