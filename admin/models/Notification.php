<?php

class Notification {
    private $db;
    private $ready;
    private $types = [];

    public function __construct($db) { $this->db = $db; }

    public function isAvailable() {
        if ($this->ready === null) {
            $row = $this->db->query("SELECT COUNT(*) AS tables_ready FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('notification_types', 'store_notifications')")->fetch_assoc();
            $this->ready = (int)($row['tables_ready'] ?? 0) === 2;
        }
        return $this->ready;
    }

    private function query($sql, $params = []) {
        $stmt = $this->db->prepare($sql);
        if ($params) $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        if (!$stmt->execute()) throw new RuntimeException('Penyimpanan atau pembacaan notifikasi gagal.');
        $result = $stmt->get_result();
        $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close(); return $rows;
    }

    public function getType($code) {
        if (!array_key_exists($code, $this->types)) $this->types[$code] = $this->query('SELECT id FROM notification_types WHERE code = ?', [$code])[0] ?? null;
        return $this->types[$code];
    }

    public function create($code, $store, $source, $order, $item, $data = []) {
        $type = $this->getType($code);
        if (!$type) throw new RuntimeException('Jenis notifikasi belum tersedia. Jalankan notifications.sql.');
        $json = $data ? json_encode((object)$data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;
        $this->query('INSERT INTO store_notifications (notification_type_id, store_id, source_store_id, order_id, order_item_id, data)
            VALUES (?, ?, ?, ?, ?, ?)', [$type['id'], $store, $source, $order, $item, $json]);
        return (int)$this->db->insert_id;
    }

    public function summary($store) {
        $row = $this->query('SELECT COUNT(CASE WHEN read_at IS NULL THEN 1 END) AS unread_count,
            COALESCE(MAX(id), 0) AS latest_id FROM store_notifications WHERE store_id = ?', [$store])[0];
        return ['unread_count' => (int)$row['unread_count'], 'latest_id' => (int)$row['latest_id']];
    }

    public function listing($store, $before, $limit) {
        $where = $before ? ' AND n.id < ?' : '';
        $params = $before ? [$store, $before, $limit + 1] : [$store, $limit + 1];
        return $this->query("SELECT n.*, t.code, t.title, t.message_template,
            s.name AS source_store, o.nomorator, o.date AS order_date,
            COALESCE(p.name, oi.judul) AS product_name, oi.quantity,
            CASE WHEN o.order_id IS NOT NULL AND
                ((t.code = 'MAKLUN_IN' AND oi.maklun = n.store_id)
                OR (t.code = 'MAKLUN_PROCESS' AND oi.maklun = n.source_store_id)) THEN 1 ELSE 0 END AS active
            FROM store_notifications n JOIN notification_types t ON t.id = n.notification_type_id
            LEFT JOIN stores s ON s.store_id = n.source_store_id
            LEFT JOIN orders o ON o.order_id = n.order_id AND o.store_id = CASE WHEN t.code = 'MAKLUN_PROCESS' THEN n.store_id ELSE n.source_store_id END
            LEFT JOIN order_items oi ON oi.order_item_id = n.order_item_id AND oi.order_id = o.order_id AND oi.store_id = o.store_id
            LEFT JOIN products p ON p.product_id = oi.product_id AND p.store_id = o.store_id
            WHERE n.store_id = ? $where ORDER BY n.id DESC LIMIT ?", $params);
    }

    public function markRead($store, $id, $all) {
        $comparison = $all ? '<=' : '=';
        $this->query("UPDATE store_notifications SET read_at = COALESCE(read_at, NOW()) WHERE store_id = ? AND id $comparison ?", [$store, $id]);
        return $all || (bool)($this->query('SELECT id FROM store_notifications WHERE store_id = ? AND id = ?', [$store, $id])[0] ?? null);
    }
}
