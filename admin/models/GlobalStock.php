<?php
require_once __DIR__ . '/../functions/globalStockCatalog.php';
class GlobalStock {
    private $koneksi;
    private $variantUnitsReady;
    private $openingAdjustmentsReady;
    private $masterLinksReady;

    public function __construct($koneksi) {
        $this->koneksi = $koneksi;
    }

    public function hasVariantUnits() {
        if ($this->variantUnitsReady === null) {
            $columns = $this->koneksi->query('SHOW COLUMNS FROM global_stocks')->fetch_all(MYSQLI_ASSOC);
            $names = array_column($columns, 'Field');
            $this->variantUnitsReady = in_array('variant', $names, true) && in_array('unit_type', $names, true);
        }
        return $this->variantUnitsReady;
    }

    public function hasOpeningAdjustments() {
        if ($this->openingAdjustmentsReady === null) {
            $columns = $this->koneksi->query('SHOW COLUMNS FROM global_stock_monthly_values')->fetch_all(MYSQLI_ASSOC);
            $this->openingAdjustmentsReady = in_array('opening_adjustment', array_column($columns, 'Field'), true);
        }
        return $this->openingAdjustmentsReady;
    }

    public function hasMasterLinks() {
        if ($this->masterLinksReady === null) {
            $columns = $this->koneksi->query('SHOW COLUMNS FROM global_stocks')->fetch_all(MYSQLI_ASSOC);
            $this->masterLinksReady = in_array('global_stock_master_id', array_column($columns, 'Field'), true);
        }
        return $this->masterLinksReady;
    }

    public function getMasterDestination($store, $master) {
        $stmt = $this->koneksi->prepare('SELECT id FROM global_stocks WHERE store_id = ? AND global_stock_master_id = ? ORDER BY id FOR UPDATE');
        $stmt->bind_param('ii', $store, $master); $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        if (count($rows) !== 1) throw new DomainException('Master stok opname belum terhubung dengan tepat pada cabang tujuan. Hubungkan melalui Center > Master Stok Opname.');
        return (int)$rows[0]['id'];
    }

    public function setMasterLink($store, $id, $master) {
        $stmt = $this->koneksi->prepare('UPDATE global_stocks SET global_stock_master_id = ? WHERE id = ? AND store_id = ?');
        $stmt->bind_param('iii', $master, $id, $store); $saved = $stmt->execute(); $stmt->close(); return $saved;
    }

    private function catalogColumns($alias, $prefix = '') {
        return $this->hasVariantUnits()
            ? "$alias.variant AS {$prefix}variant, $alias.unit_type AS {$prefix}unit_type"
            : "$alias.size AS {$prefix}size";
    }

    private function catalogRows($rows, $prefix = '') {
        foreach ($rows as &$row) {
            $legacy = globalStockLegacyCatalog($row[$prefix . 'size'] ?? '');
            $variant = trim((string)($row[$prefix . 'variant'] ?? $legacy['variant']));
            $row[$prefix . 'variant'] = $variant === '-' ? '' : $variant;
            $row[$prefix . 'unit_type'] = strtoupper(trim((string)($row[$prefix . 'unit_type'] ?? $legacy['unit_type']))) ?: 'PCS';
            // Alias untuk aplikasi lama yang masih menampilkan size/item_size.
            $row[$prefix . 'size'] = $row[$prefix . 'variant'] !== '' ? $row[$prefix . 'variant'] : $row[$prefix . 'unit_type'];
        }
        unset($row);
        return $rows;
    }

    private function requireVariantUnits() {
        if (!$this->hasVariantUnits()) throw new DomainException('Jalankan SQL migrasi varian dan satuan stok global terlebih dahulu.');
    }

    public function createGlobalStockCategory($data) {
        $stmt = $this->koneksi->prepare("INSERT INTO global_stock_categories (name, store_id) VALUES (?, ?)");
        $stmt->bind_param("ss", $data->name, $data->store_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function getGlobalStockCategoriesByStoreId($store_id) {
        $stmt = $this->koneksi->prepare("SELECT * FROM global_stock_categories WHERE store_id = ?");
        $stmt->bind_param("s", $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getCategory($id, $store_id, $lock = false) {
        $locking = $lock ? ' FOR UPDATE' : '';
        $stmt = $this->koneksi->prepare("SELECT id FROM global_stock_categories WHERE id = ? AND store_id = ?$locking");
        $stmt->bind_param('ii', $id, $store_id);
        $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
        return $row;
    }

    public function getStore($id) {
        $stmt = $this->koneksi->prepare('SELECT store_id FROM stores WHERE store_id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
        return $row;
    }

    public function updateGlobalStockCategory($data) {
        $stmt = $this->koneksi->prepare("UPDATE global_stock_categories SET name = ? WHERE id = ? AND store_id = ?");
        $stmt->bind_param("sii", $data->name, $data->id, $data->store_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function createGlobalStock($data) {
        $this->requireVariantUnits();
        $stmt = $this->koneksi->prepare("INSERT INTO global_stocks (name, variant, unit_type, price, global_stock_category_id, store_id)
            SELECT ?, ?, ?, ?, id, ? FROM global_stock_categories WHERE id = ? AND store_id = ?");
        $stmt->bind_param("ssssiii", $data->name, $data->variant, $data->unit_type, $data->price, $data->store_id, $data->global_stock_category_id, $data->store_id);
        $success = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();
        return $success;
    }

    public function updateGlobalStock($data) {
        $this->requireVariantUnits();
        $stmt = $this->koneksi->prepare("UPDATE global_stocks SET name = ?, variant = ?, unit_type = ?, price = ?, global_stock_category_id = ?
            WHERE id = ? AND store_id = ? AND EXISTS (SELECT 1 FROM global_stock_categories WHERE id = ? AND store_id = ?)");
        $stmt->bind_param("ssssiiiii", $data->name, $data->variant, $data->unit_type, $data->price, $data->category_id, $data->id, $data->store_id, $data->category_id, $data->store_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function getGlobalStocksByStoreId($id, $store_id, $lock = false) {
        $locking = $lock ? ' FOR UPDATE' : '';
        $catalog = $this->catalogColumns('gs');
        $master = $this->hasMasterLinks() ? 'gs.global_stock_master_id' : 'NULL AS global_stock_master_id';
        $stmt = $this->koneksi->prepare("SELECT gs.id, gs.name, $catalog, $master, gs.price, gsc.name as cat_name
            FROM global_stocks gs
            JOIN global_stock_categories gsc ON gs.global_stock_category_id = gsc.id
            WHERE gs.id = ? AND gs.store_id = ?$locking");
        $stmt->bind_param("is", $id, $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result ? $this->catalogRows([$result])[0] : null;
    }

    public function getAvailableStores($store_id) {
        $stmt = $this->koneksi->prepare("SELECT store_id, name FROM stores WHERE store_id != ? ORDER BY name ASC");
        $stmt->bind_param("i", $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getOtherStoresStocks($store_id) {
        $catalog = $this->catalogColumns('gs');
        $master = $this->hasMasterLinks() ? 'gs.global_stock_master_id' : 'NULL AS global_stock_master_id';
        $stmt = $this->koneksi->prepare("
            SELECT gs.id, gs.store_id, gs.name, $catalog, $master, gsc.name as category_name, gs.price
            FROM global_stocks gs
            JOIN global_stock_categories gsc ON gs.global_stock_category_id = gsc.id
            WHERE gs.store_id != ?
            ORDER BY gsc.name ASC, gs.name ASC
        ");
        $stmt->bind_param("i", $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $this->catalogRows($result);
    }

    private function monthRange($pattern) {
        $start = substr($pattern, 0, 7) . '-01';
        return [$start, date('Y-m-t', strtotime($start))];
    }

    public function getDeliveries($store_id, $selected_month_param) {
        [$start, $end] = $this->monthRange($selected_month_param);
        $catalog = $this->catalogColumns('gs_from', 'item_');
        $stmt = $this->koneksi->prepare("
            SELECT
                d.id, d.qty, d.date,
                s_from.name AS from_store,
                s_to.name AS to_store,
                d.to_store_id,
                gs_from.name AS item_name,
                $catalog,
                gs_from.price,
                d.store_id AS sender_id
            FROM global_stock_deliveries d
            JOIN stores s_from ON d.store_id = s_from.store_id
            JOIN stores s_to ON d.to_store_id = s_to.store_id
            JOIN global_stocks gs_from ON d.global_stock_id = gs_from.id
            WHERE (d.store_id = ? OR d.to_store_id = ?)
            AND d.date >= ? AND d.date <= ?
            ORDER BY d.date ASC, d.id ASC
        ");
        $stmt->bind_param("iiss", $store_id, $store_id, $start, $end);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $this->catalogRows($result, 'item_');
    }

    public function getCategories($store_id) {
        $stmt = $this->koneksi->prepare("
            SELECT *
            FROM global_stock_categories
            WHERE store_id = ?
            ORDER BY name ASC
        ");
        $stmt->bind_param("i", $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getStockByStoreId($store_id) {
        $catalog = $this->catalogColumns('gs');
        $master = $this->hasMasterLinks() ? 'gs.global_stock_master_id' : 'NULL AS global_stock_master_id';
        $stmt = $this->koneksi->prepare("
            SELECT gs.id, gs.store_id, gs.name, $catalog, $master, gsc.name as category_name, gs.price
            FROM global_stocks gs
            JOIN global_stock_categories gsc ON gs.global_stock_category_id = gsc.id
            WHERE gs.store_id = ?
            ORDER BY gsc.name ASC, gs.name ASC
        ");
        $stmt->bind_param("i", $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $this->catalogRows($result);
    }

    public function getStocks($store_id) {
        $variantColumn = $this->hasVariantUnits() ? 'gs.variant' : 'gs.size';
        $stmt = $this->koneksi->prepare("
            SELECT
                gs.*,
                gsc.name AS category_name
            FROM global_stocks gs
            JOIN global_stock_categories gsc
                ON gsc.id = gs.global_stock_category_id
            WHERE gs.store_id = ?
            ORDER BY gsc.name ASC, gs.name ASC, $variantColumn ASC
        ");
        $stmt->bind_param("i", $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $this->catalogRows($result);
    }

    public function getMonthlyValues($store_id, $selected_month) {
        // Ambil saldo terakhir sampai bulan terpilih sekaligus untuk seluruh barang.
        $stmt = $this->koneksi->prepare("SELECT m.global_stock_id, m.month_year,
            CASE WHEN m.month_year = ? THEN m.initial_stock ELSE m.final_stock END AS initial_stock, m.final_stock
            FROM global_stock_monthly_values m
            JOIN (SELECT global_stock_id, MAX(month_year) AS latest_month
                FROM global_stock_monthly_values WHERE store_id = ? AND month_year <= ? GROUP BY global_stock_id) latest
                ON latest.global_stock_id = m.global_stock_id AND latest.latest_month = m.month_year
            WHERE m.store_id = ?");
        $stmt->bind_param('sisi', $selected_month, $store_id, $selected_month, $store_id);
        $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $rows;
    }

    public function getDailyValues($store_id, $selected_month_param) {
        [$start, $end] = $this->monthRange($selected_month_param);
        $stmt = $this->koneksi->prepare("
            SELECT global_stock_id, DAY(date) as day_date, stock_in, stock_out
            FROM global_stock_daily_values
            WHERE store_id = ? AND date >= ? AND date <= ?
        ");
        $stmt->bind_param("iss", $store_id, $start, $end);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function getTransferDailyTotals($store_id, $month_pattern) {
        [$start, $end] = $this->monthRange($month_pattern);
        $stmt = $this->koneksi->prepare("SELECT global_stock_id, DAY(date) AS day_date, 0 AS stock_in, SUM(CAST(qty AS DECIMAL(18,4))) AS stock_out
            FROM global_stock_deliveries WHERE store_id = ? AND date >= ? AND date <= ? GROUP BY global_stock_id, DAY(date)
            UNION ALL
            SELECT to_global_stock_id AS global_stock_id, DAY(date) AS day_date, SUM(CAST(qty AS DECIMAL(18,4))) AS stock_in, 0 AS stock_out
            FROM global_stock_deliveries WHERE to_store_id = ? AND date >= ? AND date <= ? GROUP BY to_global_stock_id, DAY(date)");
        $stmt->bind_param('ississ', $store_id, $start, $end, $store_id, $start, $end);
        $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $rows;
    }

    public function getTransferTotals($stock_id, $store_id, $date) {
        $stmt = $this->koneksi->prepare("SELECT
            COALESCE(SUM(CASE WHEN to_store_id = ? AND to_global_stock_id = ? THEN CAST(qty AS DECIMAL(18,4)) ELSE 0 END), 0) AS stock_in,
            COALESCE(SUM(CASE WHEN store_id = ? AND global_stock_id = ? THEN CAST(qty AS DECIMAL(18,4)) ELSE 0 END), 0) AS stock_out
            FROM global_stock_deliveries WHERE date = ?
                AND ((store_id = ? AND global_stock_id = ?) OR (to_store_id = ? AND to_global_stock_id = ?))");
        $stmt->bind_param('iiiisiiii', $store_id, $stock_id, $store_id, $stock_id, $date, $store_id, $stock_id, $store_id, $stock_id);
        $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
        return $row;
    }

    public function getCategoryStockIds($id, $store_id) {
        $stmt = $this->koneksi->prepare('SELECT id FROM global_stocks WHERE global_stock_category_id = ? AND store_id = ?');
        $stmt->bind_param('ii', $id, $store_id);
        $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $rows;
    }

    public function deleteCategoryStockHistory($stock_ids, $store_id) {
        $this->deleteHistory($stock_ids, $store_id);
    }

    public function deleteCategoryStocks($id, $store_id) {
        $stmt = $this->koneksi->prepare('DELETE FROM global_stocks WHERE global_stock_category_id = ? AND store_id = ?');
        $stmt->bind_param('ii', $id, $store_id);
        $success = $stmt->execute(); $stmt->close();
        return $success;
    }

    public function deleteStockHistory($id, $store_id) {
        $this->deleteHistory([$id], $store_id);
    }

    private function deleteHistory($stock_ids, $store_id) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $stock_ids), function ($id) { return $id > 0; })));
        if (!$ids) return;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $owned = "SELECT id FROM global_stocks WHERE store_id = ? AND id IN ($placeholders)";
        foreach (['global_stock_daily_values', 'global_stock_monthly_values'] as $table) {
            $stmt = $this->koneksi->prepare("SELECT 1 FROM $table WHERE store_id = ? AND global_stock_id IN ($owned) LIMIT 1");
            $params = array_merge([$store_id, $store_id], $ids);
            $stmt->bind_param(str_repeat('i', count($params)), ...$params);
            $stmt->execute(); $used = $stmt->get_result()->num_rows > 0; $stmt->close();
            if ($used) throw new DomainException('Barang atau kategori memiliki riwayat stok sehingga tidak dapat dihapus.');
        }
        $stmt = $this->koneksi->prepare("SELECT 1 FROM global_stock_deliveries
            WHERE (store_id = ? AND global_stock_id IN ($owned)) OR (to_store_id = ? AND to_global_stock_id IN ($owned)) LIMIT 1");
        $params = array_merge([$store_id, $store_id], $ids, [$store_id, $store_id], $ids);
        $stmt->bind_param(str_repeat('i', count($params)), ...$params);
        $stmt->execute(); $used = $stmt->get_result()->num_rows > 0; $stmt->close();
        if ($used) throw new DomainException('Barang atau kategori memiliki riwayat pengiriman sehingga tidak dapat dihapus.');
    }

    public function deleteCategory($id, $store_id) {
        $stmt = $this->koneksi->prepare("DELETE FROM global_stock_categories WHERE id = ? AND store_id = ?");
        $stmt->bind_param("is", $id, $store_id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function deleteStock($id, $store_id) {
        $stmt = $this->koneksi->prepare("DELETE FROM global_stocks WHERE id = ? AND store_id = ?");
        $stmt->bind_param("is", $id, $store_id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function lockTransferStores($source, $destination) {
        $stmt = $this->koneksi->prepare('SELECT store_id FROM stores WHERE store_id IN (?, ?) ORDER BY store_id FOR UPDATE');
        $stmt->bind_param('ii', $source, $destination);
        $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $rows;
    }

    public function createDelivery($store_id, $to_store_id, $stock_id, $to_stock_id, $qty, $date) {
        $stmt = $this->koneksi->prepare("INSERT INTO global_stock_deliveries (store_id, to_store_id, global_stock_id, to_global_stock_id, qty, date) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iiiiss", $store_id, $to_store_id, $stock_id, $to_stock_id, $qty, $date);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function getDailyStock($stock_id, $store_id, $date, $direction = null) {
        $columns = match ($direction) {
            'in' => 'id, stock_in',
            'out' => 'id, stock_out',
            default => 'id'
        };
        $stmt = $this->koneksi->prepare("SELECT $columns FROM global_stock_daily_values WHERE global_stock_id = ? AND store_id = ? AND date = ?");
        $stmt->bind_param("iss", $stock_id, $store_id, $date);
        $stmt->execute();
        $rows = $stmt->get_result();
        if ($rows->num_rows > 1) {
            $stmt->close();
            throw new DomainException('Ada data stok harian ganda untuk barang dan tanggal ini. Periksa data sebelum melanjutkan.');
        }
        $result = $rows->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function updateDailyStockIn($id, $quantity) {
        $stmt = $this->koneksi->prepare("UPDATE global_stock_daily_values SET stock_in = ? WHERE id = ?");
        $stmt->bind_param("si", $quantity, $id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function createDailyStockIn($stock_id, $store_id, $quantity, $date) {
        $stmt = $this->koneksi->prepare("INSERT INTO global_stock_daily_values (global_stock_id, store_id, stock_in, stock_out, date) VALUES (?, ?, ?, 0, ?)");
        $stmt->bind_param("isss", $stock_id, $store_id, $quantity, $date);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function updateDailyStockOut($id, $quantity) {
        $stmt = $this->koneksi->prepare("UPDATE global_stock_daily_values SET stock_out = ? WHERE id = ?");
        $stmt->bind_param("si", $quantity, $id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function createDailyStockOut($stock_id, $store_id, $quantity, $date) {
        $stmt = $this->koneksi->prepare("INSERT INTO global_stock_daily_values (global_stock_id, store_id, stock_in, stock_out, date) VALUES (?, ?, 0, ?, ?)");
        $stmt->bind_param("isss", $stock_id, $store_id, $quantity, $date);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function updateDailyStock($id, $stock_in, $stock_out) {
        $stmt = $this->koneksi->prepare("UPDATE global_stock_daily_values SET stock_in = ?, stock_out = ? WHERE id = ?");
        $stmt->bind_param("ssi", $stock_in, $stock_out, $id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function createDailyStock($stock_id, $store_id, $stock_in, $stock_out, $date) {
        $stmt = $this->koneksi->prepare("INSERT INTO global_stock_daily_values (global_stock_id, store_id, stock_in, stock_out, date) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $stock_id, $store_id, $stock_in, $stock_out, $date);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function getPreviousMonthlyValue($stock_id, $store_id, $month) {
        $stmt = $this->koneksi->prepare("SELECT final_stock FROM global_stock_monthly_values WHERE global_stock_id = ? AND store_id = ? AND month_year < ? ORDER BY month_year DESC LIMIT 1");
        $stmt->bind_param("iss", $stock_id, $store_id, $month);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function getMonthlyValue($stock_id, $store_id, $month) {
        $stmt = $this->koneksi->prepare("SELECT id FROM global_stock_monthly_values WHERE global_stock_id = ? AND store_id = ? AND month_year = ?");
        $stmt->bind_param("iss", $stock_id, $store_id, $month);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function createMonthlyValue($stock_id, $store_id, $month, $initial) {
        $stmt = $this->koneksi->prepare("INSERT INTO global_stock_monthly_values (global_stock_id, store_id, month_year, initial_stock, final_stock) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $stock_id, $store_id, $month, $initial, $initial);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function getMonthlyValuesFrom($stock_id, $store_id, $month) {
        $adjustment = $this->hasOpeningAdjustments() ? 'opening_adjustment' : '0 AS opening_adjustment';
        $stmt = $this->koneksi->prepare("SELECT id, month_year, initial_stock, $adjustment FROM global_stock_monthly_values WHERE global_stock_id = ? AND store_id = ? AND month_year >= ? ORDER BY month_year ASC");
        $stmt->bind_param("iss", $stock_id, $store_id, $month);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    public function updateMonthlyInitial($id, $initial) {
        $stmt = $this->koneksi->prepare("UPDATE global_stock_monthly_values SET initial_stock = ? WHERE id = ?");
        $stmt->bind_param("si", $initial, $id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function getMonthlyMovementTotals($stock_id, $store_id, $month_pattern) {
        [$start, $end] = $this->monthRange($month_pattern);
        $stmt = $this->koneksi->prepare("SELECT SUM(CAST(stock_in AS DECIMAL(18,4))) as sm, SUM(CAST(stock_out AS DECIMAL(18,4))) as sk FROM global_stock_daily_values WHERE global_stock_id = ? AND store_id = ? AND date >= ? AND date <= ?");
        $stmt->bind_param("iiss", $stock_id, $store_id, $start, $end);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function updateMonthlyFinal($id, $final) {
        $stmt = $this->koneksi->prepare("UPDATE global_stock_monthly_values SET final_stock = ? WHERE id = ?");
        $stmt->bind_param("si", $final, $id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function updateCurrentStock($id, $store_id) {
        $stmt = $this->koneksi->prepare("UPDATE global_stocks SET current_stock = (SELECT final_stock FROM global_stock_monthly_values
            WHERE global_stock_id = ? AND store_id = ? ORDER BY month_year DESC LIMIT 1) WHERE id = ? AND store_id = ?");
        $stmt->bind_param("iiii", $id, $store_id, $id, $store_id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function lockMigrationStocks($store, $ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->koneksi->prepare("SELECT gs.* FROM global_stocks gs
            JOIN global_stock_categories c ON c.id = gs.global_stock_category_id AND c.store_id = gs.store_id
            WHERE gs.store_id = ? AND gs.id IN ($marks) ORDER BY gs.id FOR UPDATE");
        $params = array_merge([$store], $ids);
        $stmt->bind_param(str_repeat('i', count($params)), ...$params); $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $this->catalogRows($rows);
    }

    public function hasForeignMigrationHistory($store, $ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->koneksi->prepare("SELECT 1 FROM global_stock_daily_values WHERE store_id <> ? AND global_stock_id IN ($marks)
            UNION ALL SELECT 1 FROM global_stock_monthly_values WHERE store_id <> ? AND global_stock_id IN ($marks)
            UNION ALL SELECT 1 FROM global_stock_deliveries WHERE (store_id <> ? AND global_stock_id IN ($marks))
                OR (to_store_id <> ? AND to_global_stock_id IN ($marks)) LIMIT 1");
        $params = array_merge([$store], $ids, [$store], $ids, [$store], $ids, [$store], $ids);
        $stmt->bind_param(str_repeat('i', count($params)), ...$params); $stmt->execute();
        $used = $stmt->get_result()->num_rows > 0; $stmt->close();
        return $used;
    }

    public function getMigrationDailyTotals($store, $ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->koneksi->prepare("SELECT global_stock_id, date, SUM(CAST(stock_in AS DECIMAL(18,4))) AS stock_in,
            SUM(CAST(stock_out AS DECIMAL(18,4))) AS stock_out FROM global_stock_daily_values
            WHERE store_id = ? AND global_stock_id IN ($marks) GROUP BY global_stock_id, date ORDER BY date, global_stock_id");
        $params = array_merge([$store], $ids);
        $stmt->bind_param(str_repeat('i', count($params)), ...$params); $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $rows;
    }

    public function getMigrationMonthlyRows($store, $ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->koneksi->prepare("SELECT global_stock_id, month_year, initial_stock, final_stock, opening_adjustment FROM global_stock_monthly_values
            WHERE store_id = ? AND global_stock_id IN ($marks) ORDER BY month_year, id");
        $params = array_merge([$store], $ids);
        $stmt->bind_param(str_repeat('i', count($params)), ...$params); $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $rows;
    }

    public function lockMigrationDeliveries($store, $ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->koneksi->prepare("SELECT id, store_id, to_store_id FROM global_stock_deliveries
            WHERE (store_id = ? AND global_stock_id IN ($marks)) OR (to_store_id = ? AND to_global_stock_id IN ($marks)) ORDER BY id FOR UPDATE");
        $params = array_merge([$store], $ids, [$store], $ids);
        $stmt->bind_param(str_repeat('i', count($params)), ...$params); $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $rows;
    }

    public function replaceMigrationHistory($store, $ids, $target, $daily, $monthly) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        foreach (['global_stock_daily_values', 'global_stock_monthly_values'] as $table) {
            $stmt = $this->koneksi->prepare("DELETE FROM $table WHERE store_id = ? AND global_stock_id IN ($marks)");
            $params = array_merge([$store], $ids); $stmt->bind_param(str_repeat('i', count($params)), ...$params);
            $saved = $stmt->execute(); $stmt->close();
            if (!$saved) return false;
        }
        foreach ($daily as $date => $values) {
            if (!$this->createDailyStock($target, $store, $values['in'], $values['out'], $date)) return false;
        }
        foreach ($monthly as $month => $values) {
            $stmt = $this->koneksi->prepare('INSERT INTO global_stock_monthly_values (global_stock_id, store_id, month_year, initial_stock, final_stock, opening_adjustment) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('iissss', $target, $store, $month, $values['initial'], $values['final'], $values['adjustment']);
            $saved = $stmt->execute(); $stmt->close();
            if (!$saved) return false;
        }
        return true;
    }

    public function moveMigrationDeliveries($store, $sources, $target) {
        $marks = implode(',', array_fill(0, count($sources), '?'));
        $stmt = $this->koneksi->prepare("UPDATE global_stock_deliveries SET
            global_stock_id = CASE WHEN store_id = ? AND global_stock_id IN ($marks) THEN ? ELSE global_stock_id END,
            to_global_stock_id = CASE WHEN to_store_id = ? AND to_global_stock_id IN ($marks) THEN ? ELSE to_global_stock_id END
            WHERE (store_id = ? AND global_stock_id IN ($marks)) OR (to_store_id = ? AND to_global_stock_id IN ($marks))");
        $params = array_merge([$store], $sources, [$target, $store], $sources, [$target, $store], $sources, [$store], $sources);
        $stmt->bind_param(str_repeat('i', count($params)), ...$params);
        $saved = $stmt->execute(); $stmt->close();
        return $saved;
    }

    public function deleteMigrationSources($store, $sources) {
        $marks = implode(',', array_fill(0, count($sources), '?'));
        $stmt = $this->koneksi->prepare("DELETE FROM global_stocks WHERE store_id = ? AND id IN ($marks)");
        $params = array_merge([$store], $sources); $stmt->bind_param(str_repeat('i', count($params)), ...$params);
        $saved = $stmt->execute() && $stmt->affected_rows === count($sources); $stmt->close();
        return $saved;
    }

    public function getExportStocks($store_id) {
        $catalog = $this->catalogColumns('s');
        $stmt = $this->koneksi->prepare("SELECT c.name as cat_name, s.name as item_name, $catalog, s.price
            FROM global_stocks s JOIN global_stock_categories c ON s.global_stock_category_id = c.id
            WHERE s.store_id = ? ORDER BY c.name ASC, s.name ASC");
        $stmt->bind_param('i', $store_id); $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $this->catalogRows($rows);
    }

    public function findImportedCategory($store_id, $name) {
        $stmt = $this->koneksi->prepare('SELECT id FROM global_stock_categories WHERE store_id = ? AND LOWER(name) = LOWER(?) ORDER BY id LIMIT 1');
        $stmt->bind_param('is', $store_id, $name);
        $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
        return $row;
    }

    public function createImportedCategory($store_id, $name) {
        $stmt = $this->koneksi->prepare('INSERT INTO global_stock_categories (store_id, name) VALUES (?, ?)');
        $stmt->bind_param('is', $store_id, $name);
        $id = $stmt->execute() ? (int)$stmt->insert_id : 0; $stmt->close();
        return $id;
    }

    public function findImportedStock($store_id, $category_id, $name, $variant, $unit_type = null) {
        $this->requireVariantUnits();
        $stmt = $this->koneksi->prepare("SELECT id, price FROM global_stocks WHERE store_id = ? AND global_stock_category_id = ?
            AND LOWER(name) = LOWER(?) AND LOWER(TRIM(COALESCE(variant, ''))) = LOWER(?)
            AND (? IS NULL OR UPPER(TRIM(unit_type)) = ?) ORDER BY id LIMIT 2");
        $stmt->bind_param('iissss', $store_id, $category_id, $name, $variant, $unit_type, $unit_type);
        $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        if (count($rows) > 1) throw new DomainException('Ada beberapa barang dengan nama dan varian yang sama. Gunakan CSV terbaru dengan kolom Satuan dan rapikan barang ganda di Center.');
        return $rows[0] ?? null;
    }

    public function createImportedStock($store_id, $category_id, $name, $variant, $unit_type, $price) {
        $this->requireVariantUnits();
        $stmt = $this->koneksi->prepare('INSERT INTO global_stocks (store_id, global_stock_category_id, name, variant, unit_type, price) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('iissss', $store_id, $category_id, $name, $variant, $unit_type, $price);
        $success = $stmt->execute(); $stmt->close();
        return $success;
    }

    public function updateImportedPrice($id, $price, $store_id) {
        $stmt = $this->koneksi->prepare('UPDATE global_stocks SET price = ? WHERE id = ? AND store_id = ?');
        $stmt->bind_param('sii', $price, $id, $store_id);
        $success = $stmt->execute(); $stmt->close();
        return $success;
    }
}
