<?php

class Notification {
    public const TIME_ZONE = 'Asia/Jakarta';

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
        $createdAt = (new DateTimeImmutable('now', new DateTimeZone(self::TIME_ZONE)))->format('Y-m-d H:i:s');
        $this->query('INSERT INTO store_notifications (notification_type_id, store_id, source_store_id, order_id, order_item_id, data, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)', [$type['id'], $store, $source, $order, $item, $json, $createdAt]);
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

    // Ambil nama sekaligus per halaman, bukan satu query untuk setiap notifikasi.
    public function centerContext($rows) {
        $ids = $context = [];
        foreach ($rows as $row) {
            $data = json_decode($row['data'] ?? '', true);
            if (!isset($data['administrator_id'])) continue;
            foreach (['administrator', 'user', 'product', 'from_store', 'to_store'] as $key) {
                $id = (int)($data[$key . '_id'] ?? 0);
                if ($id > 0) $ids[$key][$id] = $id;
            }
            if ($row['order_id']) $ids['order'][(int)$row['order_id']] = (int)$row['order_id'];
        }
        $tables = ['administrator' => ['administrator', 'administrator_id'], 'user' => ['users', 'user_id'],
            'product' => ['products', 'product_id'], 'from_store' => ['stores', 'store_id'], 'to_store' => ['stores', 'store_id']];
        foreach ($tables as $key => [$table, $column]) {
            if (empty($ids[$key])) continue;
            $params = array_values($ids[$key]); $placeholders = implode(',', array_fill(0, count($params), '?'));
            foreach ($this->query("SELECT $column AS id, name FROM $table WHERE $column IN ($placeholders)", $params) as $record) {
                $context[$key][(int)$record['id']] = $record['name'];
            }
        }
        foreach (['orders', 'deleted_orders'] as $table) {
            if (empty($ids['order'])) break;
            $params = array_values($ids['order']); $placeholders = implode(',', array_fill(0, count($params), '?'));
            $sort = $table === 'deleted_orders' ? ' ORDER BY deleted_at DESC' : '';
            foreach ($this->query("SELECT order_id, store_id, nomorator FROM $table WHERE order_id IN ($placeholders)$sort", $params) as $record) {
                $context['order'][(int)$record['store_id'] . ':' . (int)$record['order_id']] ??= $record['nomorator'];
                unset($ids['order'][(int)$record['order_id']]);
            }
        }
        return $context;
    }

    public function markRead($store, $id, $all) {
        $comparison = $all ? '<=' : '=';
        $readAt = (new DateTimeImmutable('now', new DateTimeZone(self::TIME_ZONE)))->format('Y-m-d H:i:s');
        $this->query("UPDATE store_notifications SET read_at = COALESCE(read_at, ?) WHERE store_id = ? AND id $comparison ?", [$readAt, $store, $id]);
        return $all || (bool)($this->query('SELECT id FROM store_notifications WHERE store_id = ? AND id = ?', [$store, $id])[0] ?? null);
    }
}
