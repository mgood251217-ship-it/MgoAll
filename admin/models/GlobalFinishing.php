<?php

class GlobalFinishing {
    private $db;
    private $ready;

    public function __construct($db) { $this->db = $db; }

    public function isAvailable() {
        if ($this->ready === null) {
            $row = $this->db->query("SELECT
                (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'global_finishings') AS tables_ready,
                (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'finishings' AND COLUMN_NAME = 'global_finishing_id') AS columns_ready")->fetch_assoc();
            $this->ready = (int)$row['tables_ready'] === 1 && (int)$row['columns_ready'] === 1;
        }
        return $this->ready;
    }

    private function query($sql, $params = []) {
        $stmt = $this->db->prepare($sql);
        if ($params) $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        $stmt->execute(); $result = $stmt->get_result();
        $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close(); return $rows;
    }

    public function all() { return $this->query('SELECT * FROM global_finishings ORDER BY category, name, id'); }
    public function catalogSummary($ids) {
        if (!$ids) return [];
        $marks=implode(',',array_fill(0,count($ids),'?'));
        return $this->query("SELECT global_finishing_id AS id, COUNT(*) AS finishings, COUNT(DISTINCT store_id) AS stores
            FROM finishings WHERE global_finishing_id IN ($marks) GROUP BY global_finishing_id",$ids);
    }
    public function stores() { return $this->query('SELECT store_id, name FROM stores ORDER BY name, store_id'); }

    public function localFinishings($store, $lock = false) {
        return $this->query("SELECT f.*, COALESCE(c.name, '') AS category FROM finishings f
            LEFT JOIN categories c ON c.category_id = f.category_id AND c.store_id = f.store_id
            WHERE f.store_id = ? ORDER BY f.finishing_id" . ($lock ? ' FOR UPDATE' : ''), [$store]);
    }

    public function pricesForFinishings($ids, $store = 0) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) { return $id > 0; })));
        if (!$ids || !$this->isAvailable()) return [];
        $marks = implode(',', array_fill(0, count($ids), '?'));
        return $this->query("SELECT f.finishing_id, g.id AS global_finishing_id, g.name AS global_name,
                g.maklun_price AS reasonable_price, g.failed_price
            FROM finishings f JOIN global_finishings g ON g.id = f.global_finishing_id
            WHERE f.finishing_id IN ($marks) AND (? = 0 OR f.store_id = ?)", array_merge($ids, [$store, $store]));
    }

    public function save($id, $name, $category, $unit, $tracked, $maklun, $failed) {
        if ($id) {
            $this->query('UPDATE global_finishings SET name=?, category=?, unit_type=?, track_stock=?, maklun_price=?, failed_price=? WHERE id=?', [$name, $category, $unit, $tracked, $maklun, $failed, $id]);
        } else {
            $this->query('INSERT INTO global_finishings (name,category,unit_type,track_stock,maklun_price,failed_price) VALUES (?,?,?,?,?,?)', [$name, $category, $unit, $tracked, $maklun, $failed]);
            $id = (int)$this->db->insert_id;
        }
        return $id;
    }

    public function savePrices($id, $maklun, $failed) {
        $this->query('UPDATE global_finishings SET maklun_price=?, failed_price=? WHERE id=?', [$maklun, $failed, $id]);
    }

    public function link($store, $finishing, $global) {
        $this->query('UPDATE finishings SET global_finishing_id=? WHERE store_id=? AND finishing_id=?', [$global, $store, $finishing]);
    }

    public function linked($id, $lock = false) {
        return $this->query('SELECT finishing_id,store_id FROM finishings WHERE global_finishing_id=? ORDER BY store_id,finishing_id' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    }

    public function updateLinked($id, $values) {
        if (!$values) return;
        if (array_diff(array_keys($values), ['name','unit_type','track_stock','price'])) throw new InvalidArgumentException('Kolom finishing tidak valid.');
        $columns = array_map(function ($column) { return '`' . $column . '`=?'; }, array_keys($values));
        $this->query('UPDATE finishings SET ' . implode(',', $columns) . ' WHERE global_finishing_id=?', array_merge(array_values($values), [$id]));
    }

    public function categories($store) {
        $this->query('SELECT store_id FROM stores WHERE store_id=? FOR UPDATE', [$store]);
        return $this->query('SELECT category_id,name FROM categories WHERE store_id=? ORDER BY category_id FOR UPDATE', [$store]);
    }

    public function createCategory($store, $name) {
        $this->query('INSERT INTO categories(name,store_id,created_at,updated_at) VALUES(?,?,NOW(),NOW())', [$name,$store]);
        return (int)$this->db->insert_id;
    }

    public function updateLinkedCategory($id, $store, $category) {
        $this->query('UPDATE finishings SET category_id=? WHERE global_finishing_id=? AND store_id=?', [$category,$id,$store]);
    }

    public function copyLinks($map) {
        if (!$map || !$this->isAvailable()) return;
        foreach ($map as $source => $target) {
            $rows = $this->query('SELECT f.global_finishing_id FROM finishings f JOIN global_finishings g ON g.id=f.global_finishing_id WHERE f.finishing_id=?', [$source]);
            if ($rows) $this->query('UPDATE finishings SET global_finishing_id=? WHERE finishing_id=? AND global_finishing_id IS NULL', [$rows[0]['global_finishing_id'],$target]);
        }
    }
}
