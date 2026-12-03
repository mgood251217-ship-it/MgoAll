<?php
require_once __DIR__ . '/../functions/productStock.php';
require_once __DIR__ . '/GlobalProduct.php';
require_once __DIR__ . '/GlobalFinishing.php';
require_once __DIR__ . '/Order.php';

class Report {
    private $koneksi;
    private $globalProducts;
    private $globalFinishings;
    private $orderModel;
    private $productVariants;

    public function __construct($koneksi) {
        $this->koneksi = $koneksi;
        $this->globalProducts = new GlobalProduct($koneksi);
        $this->globalFinishings = new GlobalFinishing($koneksi);
        $this->orderModel = new Order($koneksi);
        $this->productVariants = new ProductVariant($koneksi);
    }

    public function getPaymentSummary($store_id, $today, $startMonth, $endMonth) {
        $stmt = $this->koneksi->prepare("
            SELECT
                SUM(CASE WHEN DATE(p.date) = ? THEN 1 ELSE 0 END) AS jml_harian,
                SUM(CASE WHEN DATE(p.date) = ? THEN p.nominal ELSE 0 END) AS nom_harian,
                COUNT(p.payment_id) AS jml_bulanan,
                SUM(p.nominal) AS nom_bulanan,
                SUM(CASE WHEN UPPER(p.payment_method) = 'CASH' THEN p.nominal ELSE 0 END) AS cash_total,
                SUM(CASE WHEN UPPER(p.payment_method) IN ('TF', 'TRANSFER') THEN p.nominal ELSE 0 END) AS tf_total
            FROM payment p
            JOIN orders o ON p.order_id = o.order_id
            WHERE o.store_id = ? AND p.date BETWEEN ? AND ?
        ");
        $stmt->bind_param("ssiss", $today, $today, $store_id, $startMonth, $endMonth);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function getProductSales($store_id, $startMonth, $endMonth) {
        $stmt = $this->koneksi->prepare("
            SELECT
                p.product_id,
                p.name,
                SUM(oi.quantity) AS total_qty,
                SUM(CASE WHEN (" . stockTrackingSql($this->koneksi, 'products', 'p') . ") THEN oi.amount ELSE 0 END) AS total_omset
            FROM order_items oi
            JOIN orders o ON oi.order_id = o.order_id
            JOIN products p ON p.product_id = oi.product_id
            WHERE o.store_id = ? AND o.date BETWEEN ? AND ?
            GROUP BY p.product_id, p.name
        ");
        $stmt->bind_param("iss", $store_id, $startMonth, $endMonth);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getUnusedProducts($store_id, $product_ids) {
        $not_in = $product_ids ? implode(',', array_map('intval', $product_ids)) : '0';
        $stmt = $this->koneksi->prepare("SELECT name FROM products WHERE store_id = ? AND product_id NOT IN ($not_in) LIMIT 3");
        $stmt->bind_param("i", $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getDebtSummary($store_id) {
        $count = $amount = 0;
        $stmt = $this->koneksi->prepare("
            SELECT
                COUNT(CASE WHEN IFNULL(p.lunas, 0) = 0 AND o.total > IFNULL(p.total_dp, 0) THEN 1 END),
                SUM(CASE WHEN IFNULL(p.lunas, 0) = 0 AND o.total > IFNULL(p.total_dp, 0) THEN (o.total - IFNULL(p.total_dp, 0)) ELSE 0 END)
            FROM orders o
            LEFT JOIN (
                SELECT order_id,
                    SUM(CASE WHEN status='DP' THEN nominal ELSE 0 END) AS total_dp,
                    MAX(CASE WHEN status='LUNAS' THEN 1 ELSE 0 END) AS lunas
                FROM payment GROUP BY order_id
            ) p ON p.order_id = o.order_id
            WHERE o.store_id = ?
        ");
        $stmt->bind_param("i", $store_id);
        $stmt->execute();
        $stmt->bind_result($count, $amount);
        $stmt->fetch();
        $stmt->close();
        return ['count' => $count, 'amount' => $amount];
    }

    public function getLatestFinance($store_id) {
        $stmt = $this->koneksi->prepare("SELECT omset_offline, omset_online FROM finance WHERE store_id=? ORDER BY date DESC LIMIT 1");
        $stmt->bind_param("i", $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function getTopPickupUser($store_id, $startMonth, $endMonth) {
        $stmt = $this->koneksi->prepare("
            SELECT u.name FROM projects p
            JOIN users u ON p.user_id = u.user_id
            WHERE u.store_id=? AND p.process='DIAMBIL' AND p.date BETWEEN ? AND ?
            GROUP BY p.user_id
            ORDER BY COUNT(*) DESC LIMIT 1
        ");
        $stmt->bind_param("iss", $store_id, $startMonth, $endMonth);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function getTopOrderUser($store_id, $startMonth, $endMonth) {
        $stmt = $this->koneksi->prepare("
            SELECT u.name FROM orders o
            JOIN users u ON o.user_id=u.user_id
            WHERE u.store_id=? AND o.date BETWEEN ? AND ?
            GROUP BY o.user_id
            ORDER BY COUNT(*) DESC LIMIT 1
        ");
        $stmt->bind_param("iss", $store_id, $startMonth, $endMonth);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function getReceivables($store_id) {
        $stmt = $this->koneksi->prepare("
            SELECT
                o.order_id,
                o.customer_name AS nama,
                o.nomorator,
                o.nomor,
                o.total,
                o.user_id,
                o.date,
                IFNULL(u.initial, '') AS op_initial,
                CASE
                WHEN ps.lunas = 1 THEN 0
                ELSE o.total - IFNULL(ps.total_dp, 0)
                END AS hutang
            FROM orders o
            LEFT JOIN (
                SELECT
                    order_id,
                    MAX(CASE WHEN status = 'LUNAS' THEN 1 ELSE 0 END) AS lunas,
                    SUM(CASE WHEN status = 'DP' THEN nominal ELSE 0 END) AS total_dp
                FROM payment
                GROUP BY order_id
            ) ps ON o.order_id = ps.order_id
            LEFT JOIN users u ON o.user_id = u.user_id
            WHERE o.store_id = ?
            HAVING hutang > 0
            ORDER BY o.order_id DESC, o.nomor DESC
        ");
        $stmt->bind_param("i", $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getPaymentsByIntervalDate($store_id, $start_date, $end_date) {
        $stmt = $this->koneksi->prepare("
            SELECT
                p.order_id,
                o.nomorator,
                o.customer_name,
                o.system,
                p.nominal,
                p.payment_method,
                p.status,
                p.date AS payment_date,
                o.date AS order_date
            FROM payment p
            JOIN orders o ON p.order_id = o.order_id
            WHERE o.store_id = ? AND p.date BETWEEN ? AND ?
            ORDER BY o.system ASC, p.date ASC
        ");
        $stmt->bind_param("iss", $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getFirstPayments($orderIds) {
        if (!$orderIds) return [];
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $types = str_repeat('i', count($orderIds));
        $stmt = $this->koneksi->prepare("
            WITH ranked_payments AS (
                SELECT
                    order_id, nominal, payment_method, date,
                    ROW_NUMBER() OVER (PARTITION BY order_id ORDER BY date ASC) as rn,
                    COUNT(*) OVER (PARTITION BY order_id) as total_frekuensi_bayar
                FROM payment
                WHERE order_id IN ($placeholders)
            )
            SELECT
                order_id,
                nominal AS dp_nominal,
                payment_method AS dp_method,
                date AS dp_date,
                total_frekuensi_bayar
            FROM ranked_payments
            WHERE rn = 1
        ");
        $stmt->bind_param($types, ...$orderIds);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getOrderChart30($store_id) {
        $stmt = $this->koneksi->prepare("
            SELECT
                DATE(o.date) AS tanggal,
                COUNT(DISTINCT o.order_id) AS jumlah_order,
                COALESCE(SUM(p.nominal),0) AS total_order
            FROM orders o
            LEFT JOIN payment p ON p.order_id = o.order_id
            WHERE o.store_id = ?
                AND o.date >= CURDATE() - INTERVAL 30 DAY
            GROUP BY tanggal
            ORDER BY tanggal ASC
        ");
        $stmt->bind_param('i', $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getPaymentChart365($store_id) {
        $stmt = $this->koneksi->prepare("
            SELECT
                DATE_FORMAT(p.date, '%Y-%m') AS bulan,
                COUNT(DISTINCT o.order_id) AS jumlah_order,
                SUM(p.nominal) AS total_order
            FROM orders o
            JOIN payment p ON o.order_id = p.order_id
            WHERE o.store_id = ?
                AND p.date >= CURDATE() - INTERVAL 1 YEAR
            GROUP BY bulan
            ORDER BY bulan ASC
        ");
        $stmt->bind_param('i', $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getPaymentTotals($store_id) {
        $stmt = $this->koneksi->prepare("
            SELECT
                SUM(CASE WHEN p.date >= CURDATE() - INTERVAL 30 DAY THEN p.nominal ELSE 0 END ) AS total30,
                SUM(CASE WHEN DATE(p.date) = CURDATE() THEN p.nominal ELSE 0 END ) AS total_today
            FROM payment p
            JOIN orders o ON o.order_id = p.order_id
            WHERE o.store_id = ?
        ");
        $stmt->bind_param('i', $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function getTopCustomer($store_id) {
        $stmt = $this->koneksi->prepare("
            SELECT
                o.customer_name,
                SUM(p.nominal) AS total
            FROM orders o
            JOIN payment p ON o.order_id = p.order_id
            WHERE o.store_id = ?
                AND p.date >= CURDATE() - INTERVAL 30 DAY
            GROUP BY o.customer_name
            ORDER BY total DESC
            LIMIT 1
        ");
        $stmt->bind_param('i', $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function getTransactionOrders($store_id, $start_date, $end_date, $search) {
        $query = "SELECT o.order_id, o.nomorator, o.nomor, o.customer_name, o.date, o.total, o.system, u.name AS operator
                FROM orders o
                LEFT JOIN users u ON o.user_id = u.user_id
                WHERE o.store_id = ? AND o.date BETWEEN ? AND ?";

        if ($search !== '') {
            $query .= " AND (o.nomorator = ? OR o.customer_name LIKE ?)";
        }

        $query .= " ORDER BY o.system ASC, o.order_id DESC";

        $stmt = $this->koneksi->prepare($query);

        if ($search !== '') {
            $search_like = "%" . $search . "%";
            $stmt->bind_param("issss", $store_id, $start_date, $end_date, $search, $search_like);
        } else {
            $stmt->bind_param("iss", $store_id, $start_date, $end_date);
        }

        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getTransactionItems($orderIds) {
        if (!$orderIds) return [];
        $ids = implode(',', array_map('intval', $orderIds));
        return $this->koneksi->query("
            SELECT
                oi.order_id,
                oi.judul,
                oi.finishing,
                oi.size,
                oi.quantity,
                oi.unit,
                oi.amount,
                oi.product_id,
                ( SELECT GROUP_CONCAT(fp.name SEPARATOR ', ')
                FROM finishings fp
                WHERE FIND_IN_SET(fp.finishing_id, REPLACE(oi.finishing, ' ', ''))
                ) AS finishing_names,
                COALESCE(c.name, CASE WHEN oi.product_id IS NULL THEN 'FINISHING' END) AS category
            FROM order_items oi
            LEFT JOIN products p ON oi.product_id = p.product_id
            LEFT JOIN categories c ON p.category_id = c.category_id
            WHERE oi.order_id IN ($ids)
        ")->fetch_all(MYSQLI_ASSOC);
    }

    public function getOrderPayments($orderIds) {
        if (!$orderIds) return [];
        $ids = implode(',', array_map('intval', $orderIds));
        return $this->koneksi->query(" SELECT * FROM payment WHERE order_id IN ($ids) ")->fetch_all(MYSQLI_ASSOC);
    }

    public function getOrderTransfers($orderIds) {
        if (!$orderIds) return [];
        $ids = implode(',', array_map('intval', $orderIds));
        return $this->koneksi->query("SELECT order_id, transfer_id, img, date FROM transfers WHERE order_id IN ($ids) ")->fetch_all(MYSQLI_ASSOC);
    }

    public function getOrderNotes($orderIds) {
        if (!$orderIds) return [];
        $ids = implode(',', array_map('intval', $orderIds));
        return $this->koneksi->query(" SELECT order_id, note FROM note_orders WHERE note_for = 'OP' AND order_id IN ($ids) ")->fetch_all(MYSQLI_ASSOC);
    }

    public function getReceiverCounts($store_id, $start_date, $end_date) {
        $stmt = $this->koneksi->prepare("
            SELECT o.user_id, COUNT(*) as total
            FROM orders o
            WHERE o.store_id = ? AND DATE(o.date) BETWEEN ? AND ?
            GROUP BY o.user_id
        ");
        $stmt->bind_param("iss", $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getPickupCounts($store_id, $start_date, $end_date) {
        $stmt = $this->koneksi->prepare("
            SELECT p.user_id, COUNT(*) as total
            FROM projects p
            JOIN users u ON p.user_id = u.user_id
            WHERE u.store_id = ? AND DATE(p.date) BETWEEN ? AND ? AND p.process = 'DIAMBIL'
            GROUP BY p.user_id
        ");
        $stmt->bind_param("iss", $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getSettingCounts($store_id, $start_date, $end_date) {
        $stmt = $this->koneksi->prepare("
            SELECT o.user_id, COUNT(DISTINCT o.order_id) AS total
            FROM orders o
            JOIN order_items oi ON oi.order_id = o.order_id
            JOIN products p ON p.product_id = oi.product_id
            WHERE o.store_id = ?
            AND p.store_id = ?
            AND p.name = 'SETTING'
            AND o.date BETWEEN ? AND ?
            GROUP BY o.user_id
        ");
        $stmt->bind_param("iiss", $store_id, $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getUserPayments($store_id, $start_date, $end_date) {
        $stmt = $this->koneksi->prepare("
            SELECT p.nominal, p.order_id, o.order_id, o.user_id
            FROM payment p
            JOIN orders o
                ON FIND_IN_SET(o.order_id, p.order_id)
            WHERE p.store_id = ? AND o.store_id = ? AND p.date BETWEEN ? AND ?
        ");
        $stmt->bind_param("iiss", $store_id, $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    private function maklunGlobalPricing() {
        $global = $this->globalProducts->isAvailable();
        $withVariants = $global || $this->productVariants->isAvailable();
        $joins = $withVariants ? 'LEFT JOIN product_variants v ON v.id = oi.product_variant_id AND v.product_id = p.product_id AND v.store_id = p.store_id' : '';
        $fields = $withVariants ? 'oi.product_variant_id, v.options_json AS variant_options_json' : 'NULL AS product_variant_id, NULL AS variant_options_json';
        if (!$global) return ['p.reasonable_price', $joins, $fields];
        return [
            'COALESCE(gv.maklun_price, gp.maklun_price, p.reasonable_price) AS reasonable_price',
            $joins . ' LEFT JOIN global_products gp ON gp.id = p.global_product_id
            LEFT JOIN global_product_variants gv ON gv.id = v.global_variant_id AND gv.global_product_id = gp.id',
            $fields
        ];
    }

    public function getMaklunIn($store_id, $start_date, $end_date) {
        [$price, $globalJoins, $variantFields] = $this->maklunGlobalPricing();
        $process = $this->orderModel->hasMaklunProcess() ? 'oi.maklun_process' : 'NULL';
        $stmt = $this->koneksi->prepare("
        SELECT
            oi.order_item_id, oi.order_id, $process AS maklun_process, oi.judul, oi.product_id, oi.size, oi.quantity, oi.finishing,
            o.store_id, o.date, o.deadline, $variantFields,
            COALESCE(p.name, oi.judul) AS product_name, p.unit_type, $price,
            COALESCE(c.name, CASE WHEN oi.product_id IS NULL THEN 'FINISHING' END) AS category,
            s.name AS branch_name
        FROM order_items oi
        JOIN orders o ON o.order_id = oi.order_id
        LEFT JOIN products p ON p.product_id = oi.product_id
        $globalJoins
        LEFT JOIN categories c ON c.category_id = p.category_id
        LEFT JOIN stores s ON s.store_id = o.store_id
        WHERE oi.maklun = ? AND o.date BETWEEN ? AND ? ORDER BY o.date ASC
        ");
        $stmt->bind_param("iss", $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getMaklunOut($store_id, $start_date, $end_date) {
        [$price, $globalJoins, $variantFields] = $this->maklunGlobalPricing();
        $process = $this->orderModel->hasMaklunProcess() ? 'oi.maklun_process' : 'NULL';
        $stmt = $this->koneksi->prepare("
        SELECT
            oi.order_item_id, oi.order_id, $process AS maklun_process, oi.judul, oi.maklun, oi.product_id, oi.size, oi.quantity, oi.finishing,
            o.date, o.deadline, $variantFields,
            COALESCE(p.name, oi.judul) AS product_name, p.unit_type, $price,
            COALESCE(c.name, CASE WHEN oi.product_id IS NULL THEN 'FINISHING' END) AS category,
            s.name AS branch_name
        FROM order_items oi
        JOIN orders o ON o.order_id = oi.order_id
        LEFT JOIN products p ON p.product_id = oi.product_id
        $globalJoins
        LEFT JOIN categories c ON c.category_id = p.category_id
        LEFT JOIN stores s ON s.store_id = oi.maklun
        WHERE o.store_id = ? AND oi.maklun != 0 AND o.date BETWEEN ? AND ? ORDER BY o.date ASC
        ");
        $stmt->bind_param("iss", $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getMaklunFinishingNames($ids_array) {
        if (!$ids_array) return [];
        $placeholders = implode(',', array_fill(0, count($ids_array), '?'));
        $types = str_repeat('i', count($ids_array));
        $stmt = $this->koneksi->prepare("SELECT finishing_id, name FROM finishings WHERE finishing_id IN ($placeholders)");
        $stmt->bind_param($types, ...$ids_array);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getMaklunFinishingPrices($ids_array) {
        if (!$ids_array) return [];
        $placeholders = implode(',', array_fill(0, count($ids_array), '?'));
        $types = str_repeat('i', count($ids_array));
        $stmt = $this->koneksi->prepare("SELECT finishing_id, unit_type, reasonable_price FROM finishings WHERE finishing_id IN ($placeholders)");
        $stmt->bind_param($types, ...$ids_array);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $prices=array_column($this->globalFinishings->pricesForFinishings(array_column($result,'finishing_id')),null,'finishing_id');
        foreach ($result as &$row) if (isset($prices[$row['finishing_id']])) $row['reasonable_price']=$prices[$row['finishing_id']]['reasonable_price'];
        unset($row);
        return $result;
    }
}
