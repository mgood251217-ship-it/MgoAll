<?php
require_once __DIR__ . '/GlobalStockController.php';

class CenterGlobalStockMigrationController {
    private $db;

    public function __construct($db) { $this->db = $db; }

    public function migrate($input) {
        $store = (new CenterGlobalStockController($this->db))->catalogStore('migrate_global_stock', $input);
        $target = filter_var($input['target_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $selected = $input['source_ids'] ?? [];
        if (!$target || !is_array($selected) || !$selected || count($selected) > 200) throw new InvalidArgumentException('Pilih 1 sampai 200 barang sumber dan satu barang tujuan.');
        $sources = [];
        foreach ($selected as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$id || $id === $target || isset($sources[$id])) throw new InvalidArgumentException('Barang sumber tidak valid, berulang, atau sama dengan tujuan.');
            $sources[$id] = $id;
        }
        if (isset($input['source_count']) && filter_var($input['source_count'], FILTER_VALIDATE_INT) !== count($sources)) throw new InvalidArgumentException('Pilihan barang tidak lengkap. Pilih ulang barang sumber.');
        $sources = array_values($sources); $ids = array_merge($sources, [$target]); sort($ids, SORT_NUMERIC);
        $model = new GlobalStock($this->db);
        if (!$model->hasOpeningAdjustments()) throw new DomainException('Jalankan SQL persiapan migrasi stok global terlebih dahulu.');
        if (!$this->db->begin_transaction()) throw new RuntimeException('Transaksi migrasi gagal dimulai.');
        try {
            // Semua penulisan stok/pengiriman juga mengunci toko ini.
            if (count($model->lockTransferStores($store, $store)) !== 1) throw new DomainException('Toko tidak tersedia.');
            $stocks = array_column($model->lockMigrationStocks($store, $ids), null, 'id');
            if (count($stocks) !== count($ids)) throw new DomainException('Barang sumber atau tujuan sudah tidak tersedia di toko ini. Muat ulang halaman.');
            $destination = $stocks[$target];
            $masters = array_values(array_unique(array_filter(array_map(fn($row) => (int)($row['global_stock_master_id'] ?? 0), $stocks))));
            if (count($masters) > 1) throw new DomainException('Barang terhubung ke master stok opname berbeda. Sesuaikan hubungan melalui Master Stok Opname sebelum menggabungkan.');
            foreach ($stocks as $stock) if ($stock['unit_type'] !== $destination['unit_type']) throw new DomainException('Satuan seluruh barang sumber dan tujuan harus sama. Sesuaikan satuannya di Center terlebih dahulu.');
            if ($model->hasForeignMigrationHistory($store, $ids)) throw new DomainException('Ada riwayat barang yang memakai cabang berbeda dari pemiliknya. Perbaiki riwayat tersebut sebelum migrasi.');
            $deliveries = $model->lockMigrationDeliveries($store, $ids);
            $snapshots = []; $months = []; $dailyUnits = []; $monthNet = []; $itemNet = []; $firstDaily = [];
            foreach ($model->getMigrationMonthlyRows($store, $ids) as $row) {
                $month = $row['month_year']; $id = $row['global_stock_id'];
                if (!preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $month) || isset($snapshots[$id][$month])) throw new DomainException('Ada periode atau saldo bulanan ganda yang tidak valid. Periksa saldo bulanan sebelum migrasi.');
                $months[$month] = true; $snapshots[$id][$month] = globalStockReadUnits($row['final_stock']);
            }
            foreach ($model->getMigrationDailyTotals($store, $ids) as $row) {
                $date = $row['date'];
                if (!preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $date, $parts) || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) throw new DomainException('Ada tanggal riwayat stok yang tidak valid.');
                $in = globalStockReadUnits($row['stock_in']); $out = globalStockReadUnits($row['stock_out']);
                $change = globalStockSum($in, -$out); $month = substr($date, 0, 7); $id = $row['global_stock_id'];
                $months[$month] = true;
                $monthNet[$id][$month] = globalStockSum($monthNet[$id][$month] ?? 0, $change);
                $itemNet[$id] = globalStockSum($itemNet[$id] ?? 0, $change);
                $firstDaily[$id] = isset($firstDaily[$id]) ? min($firstDaily[$id], $month) : $month;
                $dailyUnits[$date] = [
                    'in' => globalStockSum($dailyUnits[$date]['in'] ?? 0, $in),
                    'out' => globalStockSum($dailyUnits[$date]['out'] ?? 0, $out)
                ];
            }
            $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m');
            $months[$today] = true; ksort($months);
            $opening = []; $firstMonth = []; $balances = []; $daily = []; $monthly = []; $previous = null;
            foreach ($stocks as $id => $stock) {
                $balances[$id] = 0;
                if (empty($snapshots[$id])) {
                    $firstMonth[$id] = $firstDaily[$id] ?? $today;
                    $stored = globalStockReadUnits($stock['current_stock']);
                    $opening[$id] = $stored !== 0 ? globalStockSum($stored, -($itemNet[$id] ?? 0)) : 0;
                }
            }
            // Pertahankan saldo akhir setiap periode, termasuk barang yang mulai berbeda bulan.
            // Penyesuaian pembukaan membuat edit stok berikutnya tetap memakai saldo yang benar.
            foreach (array_keys($months) as $month) {
                $ending = 0; $net = 0;
                foreach ($stocks as $id => $stock) {
                    $change = $monthNet[$id][$month] ?? 0; $net = globalStockSum($net, $change);
                    if (($firstMonth[$id] ?? null) === $month) $balances[$id] = globalStockSum($balances[$id], $opening[$id]);
                    $balances[$id] = $snapshots[$id][$month] ?? globalStockSum($balances[$id], $change);
                    $ending = globalStockSum($ending, $balances[$id]);
                }
                $initial = globalStockSum($ending, -$net);
                $adjustment = globalStockSum($initial, -($previous ?? 0));
                $monthly[$month] = ['initial' => globalStockDecimal($initial), 'final' => globalStockDecimal($ending), 'adjustment' => globalStockDecimal($adjustment)];
                $previous = $ending;
            }
            foreach ($dailyUnits as $date => $values) $daily[$date] = ['in' => globalStockDecimal($values['in']), 'out' => globalStockDecimal($values['out'])];
            if (!$model->replaceMigrationHistory($store, $ids, $target, $daily, $monthly)
                || !$model->moveMigrationDeliveries($store, $sources, $target)
                || !$model->updateCurrentStock($target, $store)) throw new RuntimeException('Riwayat atau saldo migrasi gagal disimpan.');
            $savedDaily = $model->getMigrationDailyTotals($store, [$target]);
            $savedMonthly = $model->getMigrationMonthlyRows($store, [$target]);
            if (count($savedDaily) !== count($daily) || count($savedMonthly) !== count($monthly)) throw new RuntimeException('Jumlah riwayat hasil migrasi tidak sesuai.');
            foreach ($savedDaily as $row) {
                $expected = $daily[$row['date']] ?? null;
                if (!$expected || globalStockReadUnits($row['stock_in']) !== globalStockReadUnits($expected['in']) || globalStockReadUnits($row['stock_out']) !== globalStockReadUnits($expected['out'])) throw new DomainException('Riwayat harian gabungan tidak dapat disimpan dengan tepat pada tipe kolom stok saat ini.');
            }
            foreach ($savedMonthly as $row) {
                $expected = $monthly[$row['month_year']] ?? null;
                if (!$expected || globalStockReadUnits($row['initial_stock']) !== globalStockReadUnits($expected['initial']) || globalStockReadUnits($row['final_stock']) !== globalStockReadUnits($expected['final']) || globalStockReadUnits($row['opening_adjustment']) !== globalStockReadUnits($expected['adjustment'])) throw new DomainException('Saldo bulanan gabungan tidak dapat disimpan dengan tepat pada tipe kolom stok saat ini.');
            }
            $saved = $model->lockMigrationStocks($store, [$target])[0];
            if (globalStockReadUnits($saved['current_stock']) !== $ending) throw new DomainException('Saldo gabungan tidak dapat disimpan dengan tepat pada tipe kolom stok saat ini.');
            if (!$model->deleteMigrationSources($store, $sources)) throw new RuntimeException('Barang sumber gagal dihapus.');
            if ($masters && !$model->setMasterLink($store, $target, $masters[0])) throw new RuntimeException('Hubungan master stok opname gagal dipindahkan.');
            if (!$this->db->commit()) throw new RuntimeException('Migrasi gagal disimpan.');
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        $stores = [$store => true];
        foreach ($deliveries as $delivery) { $stores[(int)$delivery['store_id']] = true; $stores[(int)$delivery['to_store_id']] = true; }
        $cacheFailed = false;
        foreach (array_filter(array_keys($stores), function ($id) { return $id > 0; }) as $id) try { updateStoreCache($id, 'global_stocks'); }
        catch (Throwable $e) { $cacheFailed = true; error_log('Global stock migration cache: ' . $e->getMessage()); }
        $message = 'Migrasi selesai: ' . count($sources) . ' barang digabung ke ' . globalStockItemLabel($destination) . ' (#' . $target . '). Barang sumber telah dihapus.';
        if ($cacheFailed) $message .= ' Cache beberapa cabang belum diperbarui. Gunakan Refresh di aplikasi.';
        return $message;
    }
}
