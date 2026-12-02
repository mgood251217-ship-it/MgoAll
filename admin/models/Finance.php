<?php
require_once __DIR__ . '/../functions/productStock.php';
require_once __DIR__ . '/ProductPriceTier.php';

class Finance{
    private $koneksi;

    public function __construct($koneksi) {
        $this->koneksi = $koneksi;
    }

    public function create_tf($data){
        $stmt = $this->koneksi->prepare("INSERT INTO transfers (order_id, store_id, img, date) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("iiss", $data->order_id, $data->store_id, $data->pictureName, $data->date);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }
    
    public function getTfById($id){
        $stmt = $this->koneksi->prepare("SELECT * FROM transfers WHERE transfer_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function deleteTf($id){
        $stmt = $this->koneksi->prepare("DELETE FROM transfers WHERE transfer_id = ?");
        $stmt->bind_param("i", $id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function getOmsetItemByIntervalDate($store_id, $start_date, $end_date) {
        $stmt = $this->koneksi->prepare("
            SELECT 
                p.name AS nama_barang,
                p.unit_type AS satuan,
                COALESCE(
                    SUM(
                        CASE
                            WHEN p.unit_type = 'KG' AND UPPER(TRIM(oi.size)) REGEXP '^[0-9]+([.][0-9]+)?[[:space:]]*KG$' THEN
                                oi.quantity * CAST(TRIM(SUBSTRING_INDEX(UPPER(oi.size), 'KG', 1)) AS DECIMAL(15,4))
                            WHEN p.unit_type IN ('M', 'M2') AND oi.size LIKE '%x%' THEN
                                oi.quantity * CAST(SUBSTRING_INDEX(oi.size, 'x', 1) AS DECIMAL(10,4)) * CAST(SUBSTRING_INDEX(oi.size, 'x', -1) AS DECIMAL(10,4))
                            WHEN p.unit_type IN ('M', 'M2') THEN
                                oi.quantity
                            ELSE 
                                oi.quantity
                        END
                    ), 0
                ) AS total_terjual,
                COALESCE(SUM(oi.amount), 0) AS total_omset
            FROM products p
            INNER JOIN order_items oi ON oi.product_id = p.product_id AND oi.store_id = ?
            INNER JOIN orders o ON oi.order_id = o.order_id AND o.store_id = ?
            WHERE p.store_id = ?
            AND (" . stockTrackingSql($this->koneksi, 'products', 'p') . ")
            AND DATE(o.date) BETWEEN ? AND ?
            GROUP BY p.product_id
            ORDER BY total_omset DESC
        ");
        $stmt->bind_param("iiiss", $store_id, $store_id, $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (!(new ProductPriceTier($this->koneksi))->isAvailable()) return $result;
        $stmt = $this->koneksi->prepare("SELECT oi.judul AS nama_barang,
                JSON_UNQUOTE(JSON_EXTRACT(oi.tier_price_data, '$.standalone_finishing.unit_type')) AS satuan,
                SUM(oi.quantity * COALESCE(JSON_EXTRACT(oi.tier_price_data, '$.factor'), 1)) AS total_terjual,
                SUM(oi.amount) AS total_omset
            FROM order_items oi JOIN orders o ON o.order_id = oi.order_id AND o.store_id = oi.store_id
            WHERE oi.store_id = ? AND oi.product_id IS NULL AND DATE(o.date) BETWEEN ? AND ?
                AND JSON_EXTRACT(IF(JSON_VALID(oi.tier_price_data), oi.tier_price_data, '{}'), '$.standalone_finishing') IS NOT NULL
            GROUP BY oi.finishing, oi.judul, satuan");
        $stmt->bind_param('iss', $store_id, $start_date, $end_date); $stmt->execute();
        $result = array_merge($result, $stmt->get_result()->fetch_all(MYSQLI_ASSOC)); $stmt->close();
        usort($result, function ($a, $b) { return (float)$b['total_omset'] <=> (float)$a['total_omset']; });
        return $result;
    }

    public function getPaymentsForFinance($start, $end) {
        $stmt = $this->koneksi->prepare("SELECT * FROM payment WHERE date BETWEEN ? AND ?");
        $stmt->bind_param('ss', $start, $end);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getOrderSystemsByIds($store_id, $orderIds) {
        if (!$orderIds) return [];
        $inClause = implode(',', array_map('intval', $orderIds));
        $stmt = $this->koneksi->prepare("SELECT order_id, system FROM orders WHERE order_id IN ($inClause) AND store_id = ?");
        $stmt->bind_param('i', $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getFinanceBalanceByDate($store_id, $date) {
        $saldo = 0;
        $stmt = $this->koneksi->prepare("SELECT saldo FROM finance WHERE store_id = ? AND date = ? LIMIT 1");
        $stmt->bind_param('is', $store_id, $date);
        $stmt->execute();
        $stmt->bind_result($saldo);
        $stmt->fetch();
        $stmt->close();
        return $saldo ?? 0;
    }

    public function saveAutomaticIncome($store_id, $information, $nominal, $date) {
        $income_id = $previousNominal = 0;
        $stmt = $this->koneksi->prepare("SELECT income_id, nominal FROM income WHERE store_id = ? AND information = ? AND DATE(date) = ? LIMIT 1");
        $stmt->bind_param('iss', $store_id, $information, $date);
        $stmt->execute();
        $stmt->bind_result($income_id, $previousNominal);
        $exists = $stmt->fetch();
        $stmt->close();

        if ($exists) {
            $stmt = $this->koneksi->prepare("UPDATE income SET nominal = ? WHERE income_id = ?");
            $stmt->bind_param('di', $nominal, $income_id);
        } else {
            $stmt = $this->koneksi->prepare("INSERT INTO income (store_id, information, nominal, date) VALUES (?, ?, ?, ?)");
            $stmt->bind_param('isds', $store_id, $information, $nominal, $date);
        }
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function getOtherIncomeTotal($store_id, $date) {
        $nominal = 0;
        $stmt = $this->koneksi->prepare("SELECT IFNULL(SUM(nominal),0) FROM income WHERE store_id = ? AND DATE(date) = ? AND information NOT LIKE 'INPUT SALDO OTOMATIS%'");
        $stmt->bind_param('is', $store_id, $date);
        $stmt->execute();
        $stmt->bind_result($nominal);
        $stmt->fetch();
        $stmt->close();
        return $nominal;
    }

    public function getExpenditureTotal($store_id, $date) {
        $nominal = 0;
        $stmt = $this->koneksi->prepare("SELECT IFNULL(SUM(nominal),0) FROM expenditures WHERE store_id = ? AND DATE(date) = ?");
        $stmt->bind_param('is', $store_id, $date);
        $stmt->execute();
        $stmt->bind_result($nominal);
        $stmt->fetch();
        $stmt->close();
        return $nominal;
    }

    public function saveDailyFinance($data) {
        $count = 0;
        $stmt = $this->koneksi->prepare("SELECT COUNT(*) FROM finance WHERE store_id = ? AND date = ?");
        $stmt->bind_param('is', $data->store_id, $data->date);
        $stmt->execute();
        $stmt->bind_result($count);
        $stmt->fetch();
        $stmt->close();

        if ($count > 0) {
            $stmt = $this->koneksi->prepare("UPDATE finance SET omset_offline = ?, omset_online = ?, saldo = ?, transfer = ?, expenditure = ? WHERE store_id = ? AND date = ?");
            $stmt->bind_param('dddddis', $data->omset_offline, $data->omset_online, $data->saldo, $data->transfer, $data->expenditure, $data->store_id, $data->date);
        } else {
            $stmt = $this->koneksi->prepare("INSERT INTO finance (store_id, omset_offline, omset_online, saldo, transfer, expenditure, date) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('iddddds', $data->store_id, $data->omset_offline, $data->omset_online, $data->saldo, $data->transfer, $data->expenditure, $data->date);
        }
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function getExpenditureCategories() {
        return $this->koneksi->query("SELECT * FROM expenditure_categories")->fetch_all(MYSQLI_ASSOC);
    }

    public function getFinanceByIntervalDate($store_id, $start_date, $end_date){
        $stmt = $this->koneksi->prepare("SELECT * FROM finance WHERE store_id = ? AND date BETWEEN ? AND ? ORDER BY date ASC");
        $stmt->bind_param("iss", $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getExpenditureByIntervalDate($store_id, $start_date, $end_date){
        $stmt = $this->koneksi->prepare("
            SELECT e.*,
                CASE WHEN e.expenditure_category_id = 0 THEN 'Lainnya'
                    ELSE ec.name END AS expenditure_category_name
            FROM expenditures e
            LEFT JOIN expenditure_categories ec ON ec.id = e.expenditure_category_id
            WHERE e.store_id = ? AND e.date BETWEEN ? AND ?
            ORDER BY e.date ASC
        ");
        $stmt->bind_param("iss", $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getIncomeByIntervalDate($store_id, $start_date, $end_date){
        $stmt = $this->koneksi->prepare("SELECT * FROM income WHERE store_id = ? AND date BETWEEN ? AND ? ORDER BY date ASC");
        $stmt->bind_param("iss", $store_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }
    
    public function createExpenditure($data){
        $stmt = $this->koneksi->prepare("INSERT INTO expenditures (store_id, information, nominal, img, date, expenditure_category_id) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issssi", $data->store_id, $data->information, $data->nominal, $data->img, $data->date, $data->expenditure_category_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function createIncome($data){
        $stmt = $this->koneksi->prepare("INSERT INTO income (store_id, information, nominal, date) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $data->store_id, $data->information, $data->nominal, $data->date);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function updateExpenditure($data){
        $stmt = $this->koneksi->prepare("UPDATE expenditures SET nominal = ?, information = ? WHERE expenditure_id =?");
        $stmt->bind_param("ssi", $data->nominal, $data->information, $data->expenditure_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function updateIncome($data){
        $stmt = $this->koneksi->prepare("UPDATE income SET nominal = ?, information = ? WHERE income_id =?");
        $stmt->bind_param("ssi", $data->nominal, $data->information, $data->income_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function deleteExpenditure($id, $store_id){
        $stmt = $this->koneksi->prepare("DELETE FROM expenditures WHERE expenditure_id = ? AND store_id = ?");
        $stmt->bind_param("ii", $id, $store_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function deleteIncome($id, $store_id){
        $stmt = $this->koneksi->prepare("DELETE FROM income WHERE income_id = ? AND store_id = ?");
        $stmt->bind_param("ii", $id, $store_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function getExpenditureById($id){
        $stmt = $this->koneksi->prepare("SELECT * FROM expenditures WHERE expenditure_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

}

?>
