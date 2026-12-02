<?php

class LoginActivity {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    public function getStores() {
        return $this->query('SELECT store_id, name, branch FROM stores ORDER BY name, branch, store_id');
    }

    public function count($start, $end, $store, $source) {
        [$where, $types, $params] = $this->filter($start, $end, $store, $source);
        $rows = $this->query('SELECT COUNT(*) AS total FROM login_activity l' . $where, $types, $params);
        return (int)$rows[0]['total'];
    }

    public function getRows($start, $end, $store, $source, $limit, $offset) {
        [$where, $types, $params] = $this->filter($start, $end, $store, $source);
        $sql = 'SELECT l.user_id, l.store_id, l.date, l.address, l.source, l.administrator_id,
                u.name AS user_name, u.username, s.name AS store_name, s.branch,
                a.name AS administrator_name
            FROM login_activity l
            LEFT JOIN users u ON u.user_id = l.user_id
            LEFT JOIN stores s ON s.store_id = l.store_id
            LEFT JOIN administrator a ON a.administrator_id = l.administrator_id'
            . $where . ' ORDER BY l.date DESC, l.user_id DESC LIMIT ? OFFSET ?';

        array_push($params, $limit, $offset);
        return $this->query($sql, $types . 'ii', $params);
    }

    private function filter($start, $end, $store, $source) {
        $where = ' WHERE l.date >= ? AND l.date < ?';
        $types = 'ss';
        $params = [$start, $end];

        if ($store) {
            $where .= ' AND l.store_id = ?';
            $types .= 'i';
            $params[] = $store;
        }
        if ($source !== '') {
            $where .= ' AND l.source = ?';
            $types .= 's';
            $params[] = $source;
        }

        return [$where, $types, $params];
    }

    private function query($sql, $types = '', $params = []) {
        $stmt = $this->db->prepare($sql);
        if ($params) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }
}
