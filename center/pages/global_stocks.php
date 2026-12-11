<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$base = $base !== '' ? '/' . $base : '';
if (empty($_SESSION['admin_logged_in'])) { header('Location: ' . $base . '/login'); exit; }
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/../controllers/GlobalStockController.php';
$escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
header('Cache-Control: no-store');
try { $data = (new CenterGlobalStockController())->getData(); }
catch (Throwable $e) {
    if ($e instanceof CenterApiException) throw $e;
    http_response_code($e instanceof DomainException ? 403 : ($e instanceof InvalidArgumentException ? 422 : 500));
    error_log('Center global stock: ' . $e->getMessage());
    echo '<div class="alert alert-danger" role="alert">' . $escape($e instanceof DomainException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'Stok global belum dapat dimuat. Silakan coba lagi.') . '</div>';
    return;
}
$filters = ['store_id' => $data['store'], 'month' => $data['month'], 'category_id' => $data['category'], 'search' => $data['search'], 'tab' => $data['tab']];
$url = function ($changes = []) use ($filters, $base, $escape) { return $escape($base . '/global-stocks?' . http_build_query(array_merge($filters, $changes))); };
$categoryCounts = array_count_values(array_column($data['categories'], 'name'));
$isStock = $data['tab'] === 'stok';
$number = 0;
$permissions = $data['permissions'];
$_SESSION['global_stock_csrf'] = $_SESSION['global_stock_csrf'] ?? bin2hex(random_bytes(32));
if ($data['canManageMasters'] && $data['masterLinksReady']) $_SESSION['stock_master_csrf'] = $_SESSION['stock_master_csrf'] ?? bin2hex(random_bytes(32));
$catalogAction = $base . '/action?action=';
$catalogInputs = function () use ($data, $escape) {
    $fields = ['csrf' => $_SESSION['global_stock_csrf'], 'store_id' => $data['store'], 'month' => $data['month'], 'return_category_id' => $data['category'], 'search' => $data['search'], 'tab' => $data['tab']];
    foreach ($fields as $key => $value) echo '<input type="hidden" name="' . $key . '" value="' . $escape($value) . '">';
};
$renderStockTable = function ($rows, $from, $until, $firstNumber, $weekly = false) use ($data, $escape, $permissions, $base) {
    $rowNumber = $firstNumber;
    $showActions = $permissions['migrate_global_stock'] || $permissions['edit_global_stock'] || $permissions['delete_global_stock'];
?>
    <table class="table-modern center-global-stock-table<?= $weekly ? ' stock-week-table' : '' ?>">
        <colgroup><col class="stock-col-no"><col class="stock-col-name"><col class="stock-col-variant"><col class="stock-col-unit"><col class="stock-col-price">
            <?php if ($showActions): ?><col class="stock-col-actions"><?php endif; ?>
            <col class="stock-col-balance"><col class="stock-col-kind">
            <?php for ($day = $from; $day <= $until; $day++): ?><col><?php endfor; ?>
            <col class="stock-col-balance">
        </colgroup>
        <thead><tr><th>No</th><th>Nama</th><th>Varian</th><th>Satuan</th><th>Harga</th>
            <?php if ($showActions): ?><th>Aksi</th><?php endif; ?>
            <th title="Stok awal bulan">Awal</th><th title="Masuk / Keluar">M/K</th>
            <?php for ($day = $from; $day <= $until; $day++): $date = $data['month'] . '-' . str_pad((string)$day, 2, '0', STR_PAD_LEFT); ?><th class="stock-day <?= $date === $data['today'] ? 'is-today' : '' ?>" title="<?= $date ?>"><?= $day ?></th><?php endfor; ?>
            <th title="Stok akhir bulan">Akhir</th>
        </tr></thead>
        <tbody><?php foreach ($rows as $row): ?>
            <tr class="stock-row-in">
                <td rowspan="2" class="stock-no"><span class="stock-selection-number"><?= ++$rowNumber ?>
                    <?php if ($permissions['migrate_global_stock']): ?><input type="checkbox" class="stock-selection" data-stock-selection="<?= (int)$row['id'] ?>" aria-label="<?= $escape('Pilih ' . globalStockItemLabel($row) . ' (#' . (int)$row['id'] . ')') ?>"><?php endif; ?></span></td>
                <th rowspan="2" scope="row" class="stock-name"><?= $escape($row['name']) ?>
                    <?php $link = $data['masterLinks'][(int)$row['id']] ?? null; ?>
                    <?php if (!empty($link['master_id'])): ?>
                        <small class="stock-master-status"><span class="stock-master-state">Terhubung</span>
                        <?php if ($data['canManageMasters']): ?><a class="stock-master-reference" href="<?= $escape($base . '/global-stock-masters?' . http_build_query(['tab' => 'links', 'store_id' => $data['store'], 'local_id' => $row['id'], 'category_id' => $link['category_id'] ?? 0])) ?>" title="<?= $escape(($link['category_name'] ?? '') . ' / #' . $link['master_id']) ?>"><?= $escape(globalStockItemLabel($link)) ?></a>
                        <?php else: ?><span class="stock-master-reference"><?= $escape(globalStockItemLabel($link)) ?></span><?php endif; ?>
                        </small>
                    <?php else: ?><small class="stock-master-status stock-master-unlinked"><?= !empty($link['reference_id']) ? 'Master tidak tersedia' : ($data['masterLinksReady'] ? 'Belum terhubung' : 'Hubungan global belum tersedia') ?></small><?php endif; ?>
                    <?php if ($data['canManageMasters'] && $data['masterLinksReady']): ?><div class="stock-master-link-control"><button type="button" class="btn-action btn-open stock-link-button" data-bs-toggle="modal" data-bs-target="#stockMasterLinkModal" data-link-stock="<?= $escape(json_encode(['id' => (int)$row['id'], 'name' => $row['name'], 'variant' => $row['variant'], 'unit_type' => $row['unit_type'], 'category_name' => $row['category_name'], 'master_id' => (int)($link['reference_id'] ?? 0)])) ?>" title="<?= empty($link['master_id']) ? 'Hubungkan ke Master Stok Opname' : 'Ubah hubungan Master Stok Opname' ?>"><?= empty($link['master_id']) ? 'Hubungkan' : 'Hubungan' ?></button></div><?php endif; ?>
                </th>
                <td rowspan="2" class="stock-variant"><?= $escape($row['variant'] !== '' ? $row['variant'] : '-') ?></td>
                <td rowspan="2" class="stock-unit"><?= $escape($row['unit_type']) ?></td>
                <td rowspan="2" class="stock-price"><?= format_rupiah($row['price']) ?></td>
                <?php if ($showActions): ?><td rowspan="2" class="stock-actions"><div class="stock-item-actions">
                    <?php if ($permissions['migrate_global_stock']): ?><button type="button" class="btn-action btn-open stock-action-button" data-bs-toggle="modal" data-bs-target="#stockMigrationModal" data-source="<?= (int)$row['id'] ?>">Migrasi</button><?php endif; ?>
                    <?php if ($permissions['edit_global_stock']): ?><button type="button" class="btn-action btn-warning stock-action-button" data-bs-toggle="modal" data-bs-target="#stockItemModal" data-stock="<?= $escape(json_encode(['id' => $row['id'], 'name' => $row['name'], 'variant' => $row['variant'], 'unit_type' => $row['unit_type'], 'price' => $row['price'], 'category_id' => $row['global_stock_category_id']])) ?>">Edit</button><?php endif; ?>
                    <?php if ($permissions['delete_global_stock']): ?><button type="button" class="btn-action btn-danger stock-action-button" data-bs-toggle="modal" data-bs-target="#stockDeleteModal" data-action="delete_global_stock" data-id="<?= (int)$row['id'] ?>" data-label="<?= $escape($row['name']) ?>">Hapus</button><?php endif; ?>
                </div></td><?php endif; ?>
                <td rowspan="2" class="stock-balance"><?= format_stock($row['sa_awal']) ?></td>
                <th class="stock-kind stock-in" scope="row" title="Masuk">M</th>
                <?php for ($day = $from; $day <= $until; $day++): $value = $row['daily'][$day]['sm'] ?? 0; ?><td class="stock-value stock-in" title="<?= $data['month'] . '-' . str_pad((string)$day, 2, '0', STR_PAD_LEFT) ?> | Masuk: <?= format_stock($value) ?>"><?= $value != 0 ? format_stock($value) : '' ?></td><?php endfor; ?>
                <td rowspan="2" class="stock-balance stock-closing"><?= format_stock($row['sa_akhir']) ?></td>
            </tr>
            <tr class="stock-row-out"><th class="stock-kind stock-out" scope="row" title="Keluar">K</th>
                <?php for ($day = $from; $day <= $until; $day++): $value = $row['daily'][$day]['sk'] ?? 0; ?><td class="stock-value stock-out" title="<?= $data['month'] . '-' . str_pad((string)$day, 2, '0', STR_PAD_LEFT) ?> | Keluar: <?= format_stock($value) ?>"><?= $value != 0 ? format_stock($value) : '' ?></td><?php endfor; ?>
            </tr>
        <?php endforeach; ?></tbody>
    </table>
<?php
};
?>
<link rel="stylesheet" href="<?= $escape($base . '/assets/css/global-stocks.css?v=' . filemtime(__DIR__ . '/../assets/css/global-stocks.css')) ?>">
<section class="center-global-stocks">
    <div class="page-header">
        <div><h2>Stok Opname</h2><p class="stock-description">Pantau stok harian dan pengiriman antar cabang.</p></div>
        <div class="stock-toolbar">
            <?php if ($data['canManageMasters']): ?><a class="btn-secondary-custom" href="<?= $escape($base . '/global-stock-masters?tab=links&store_id=' . (int)$data['store']) ?>">Master Stok Opname</a><?php endif; ?>
            <?php if ($data['store'] && $permissions['add_global_stock']): ?><button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#stockItemModal" <?= !$data['categories'] ? 'disabled' : '' ?>>Tambah Barang</button><?php endif; ?>
            <?php if ($data['store'] && ($permissions['add_global_stock_category'] || $permissions['edit_global_stock_category'] || $permissions['delete_global_stock_category'])): ?><button type="button" class="btn-secondary-custom" data-bs-toggle="modal" data-bs-target="#stockCategoryModal">Kelola Kategori</button><?php endif; ?>
            <?php if ($data['store'] && $permissions['export_global_stock']): ?><a class="btn-secondary-custom" href="<?= $escape($catalogAction . 'export_global_stock&' . http_build_query($filters)) ?>">Ekspor CSV</a><?php endif; ?>
            <?php if ($data['store'] && $permissions['import_global_stock']): ?><button type="button" class="btn-secondary-custom" data-bs-toggle="modal" data-bs-target="#stockImportModal">Impor CSV</button><?php endif; ?>
            <a class="btn-secondary-custom" href="<?= $url() ?>"><i class="fas fa-sync-alt" aria-hidden="true"></i> Refresh</a>
        </div>
    </div>
    <?php foreach (['success', 'error'] as $type): if (!empty($_SESSION['global_stock_' . $type])): ?>
        <div class="alert alert-<?= $type === 'error' ? 'danger' : 'success' ?>" role="status"><?= $escape($_SESSION['global_stock_' . $type]) ?></div>
    <?php unset($_SESSION['global_stock_' . $type]); endif; endforeach; ?>
    <div class="filter-card">
        <form method="get" action="<?= $escape($base . '/global-stocks') ?>" class="filter-form">
            <input type="hidden" name="tab" value="<?= $escape($data['tab']) ?>">
            <div class="form-group"><label for="stockStore">Toko</label>
                <select name="store_id" id="stockStore" class="form-control" onchange="this.form.elements.category_id.value='0'; this.form.requestSubmit()">
                    <?php if (!$data['stores']): ?><option value="0">Tidak ada toko</option><?php endif; ?>
                    <?php foreach ($data['stores'] as $store): ?><option value="<?= (int)$store['store_id'] ?>" <?= (int)$store['store_id'] === $data['store'] ? 'selected' : '' ?>><?= $escape($store['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label for="stockMonth">Bulan</label><input type="month" id="stockMonth" name="month" value="<?= $escape($data['month']) ?>" min="1000-01" max="9999-12" class="form-control" required></div>
            <input type="hidden" name="category_id" value="<?= (int)$data['category'] ?>">
            <div class="form-group"><label for="stockSearch">Cari</label><input type="search" id="stockSearch" name="search" class="form-control" maxlength="200" value="<?= $escape($data['search']) ?>" placeholder="<?= $isStock ? 'Nama, varian atau satuan' : 'Barang atau nama cabang' ?>"></div>
            <button type="submit" class="btn-primary-custom" <?= !$data['stores'] ? 'disabled' : '' ?>>Tampilkan</button>
        </form>
    </div>
    <nav class="stock-tabs" aria-label="Laporan stok global">
        <?php foreach (['stok' => 'Stok Harian', 'pengiriman' => 'Riwayat Pengiriman'] as $tab => $label): ?><a class="<?= $data['tab'] === $tab ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab' => $tab]) ?>" <?= $data['tab'] === $tab ? 'aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?>
    </nav>
    <?php if ($isStock && $data['categories']): ?>
    <nav class="stock-tabs stock-category-tabs" aria-label="Kategori stok global">
        <a class="<?= !$data['category'] ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['category_id' => 0]) ?>" <?= !$data['category'] ? 'aria-current="page"' : '' ?>>Semua kategori</a>
        <?php foreach ($data['categories'] as $category): ?>
            <a class="<?= (int)$category['id'] === $data['category'] ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['category_id' => (int)$category['id']]) ?>" <?= (int)$category['id'] === $data['category'] ? 'aria-current="page"' : '' ?>><?= $escape($category['name']) ?><?= $categoryCounts[$category['name']] > 1 ? ' (#' . (int)$category['id'] . ')' : '' ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <div class="stock-report-heading"><strong><?= $escape($data['storeName'] ?: 'Belum ada toko yang dapat diakses') ?></strong><span><?= $data['total'] ?> <?= $isStock ? 'barang' : 'pengiriman / penerimaan' ?> · <?= $escape($data['month']) ?></span></div>
    <?php if (!$data['rows']): ?>
        <div class="table-container stock-empty">Tidak ada <?= $isStock ? 'barang stok' : 'riwayat pengiriman' ?> yang sesuai dengan filter.</div>
    <?php elseif ($isStock): ?>
        <?php if ($permissions['migrate_global_stock'] && $data['rows']): ?><div class="stock-bulk-actions">
            <label><input type="checkbox" id="stockSelectAll" class="stock-selection"> Pilih semua yang ditampilkan</label>
            <span id="stockSelectedCount">0 barang dipilih</span>
            <button type="button" class="btn-secondary-custom" id="stockMigrateSelected" data-bs-toggle="modal" data-bs-target="#stockMigrationModal" disabled>Migrasi Terpilih</button>
        </div><?php endif; ?>
        <p class="stock-legend"><span class="stock-in">M: masuk</span><span class="stock-out">K: keluar</span><span>Jumlah harian sudah termasuk pengiriman antar cabang.</span></p>
        <?php foreach ($data['groups'] as $id => $group): $firstNumber = $number; $number += count($group['rows']); ?>
            <section class="table-container stock-category-report" aria-labelledby="stock-category-<?= (int)$id ?>">
                <h3 id="stock-category-<?= (int)$id ?>"><?= $escape($group['name']) ?><?= $categoryCounts[$group['name']] > 1 ? ' (#' . (int)$id . ')' : '' ?></h3>
                <div class="stock-month-view"><?php $renderStockTable($group['rows'], 1, $data['days'], $firstNumber); ?></div>
                <div class="stock-week-view">
                    <?php for ($from = 1; $from <= $data['days']; $from += 7): $until = min($from + 6, $data['days']); ?>
                        <div class="stock-week-heading">Tanggal <?= $from ?> - <?= $until ?></div>
                        <?php $renderStockTable($group['rows'], $from, $until, $firstNumber, true); ?>
                    <?php endfor; ?>
                </div>
            </section>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="table-container"><div class="table-scroll"><table class="table-modern stock-deliveries">
            <thead><tr><th>No</th><th>Tanggal</th><th>Jenis</th><th>Barang / Varian</th><th>Dari Cabang</th><th>Ke Cabang</th><th>Jumlah</th></tr></thead>
            <tbody><?php foreach ($data['rows'] as $row): $outgoing = (int)$row['sender_id'] === $data['store']; ?><tr>
                <td><?= ++$number ?></td><td class="stock-date"><?= $escape(date('d M Y', strtotime($row['date']))) ?></td>
                <td><span class="<?= $outgoing ? 'stock-out' : 'stock-in' ?>"><?= $outgoing ? 'Keluar' : 'Masuk' ?></span></td>
                <td><strong><?= $escape($row['item_name']) ?></strong><small><?= $escape($row['item_variant'] !== '' ? $row['item_variant'] . ' / ' . $row['item_unit_type'] : $row['item_unit_type']) ?></small></td>
                <td><?= $escape($row['from_store']) ?></td><td><?= $escape($row['to_store']) ?></td><td class="stock-balance"><?= format_stock($row['qty']) ?></td>
            </tr><?php endforeach; ?></tbody>
        </table></div></div>
    <?php endif; ?>
</section>

<?php if ($data['store']): ?>
<?php if ($data['canManageMasters'] && $data['masterLinksReady']): ?>
<div class="modal fade" id="stockMasterLinkModal" tabindex="-1" aria-labelledby="stockMasterLinkTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><form class="modal-content modal-content-custom" method="post" action="<?= $escape($catalogAction . 'save_stock_master') ?>" id="stockMasterLinkForm">
        <input type="hidden" name="csrf" value="<?= $escape($_SESSION['stock_master_csrf']) ?>"><input type="hidden" name="command" value="link"><input type="hidden" name="return_to" value="stock_opname">
        <input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>"><input type="hidden" name="local_id"><input type="hidden" name="expected_master_id">
        <?php foreach ($filters as $key => $value): ?><input type="hidden" name="return_<?= $key ?>" value="<?= $escape($value) ?>"><?php endforeach; ?>
        <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockMasterLinkTitle">Hubungkan Master Stok Opname</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body modal-body-custom">
            <p><?= $escape($data['storeName']) ?> — <strong id="stockMasterLinkSource"></strong></p>
            <div class="mb-3"><label for="stockMasterLinkCategory" class="form-label-custom">Kategori Master</label><select id="stockMasterLinkCategory" class="form-control-custom"></select></div>
            <div class="mb-3"><label for="stockMasterLinkTarget" class="form-label-custom">Master Stok Opname</label><select id="stockMasterLinkTarget" name="master_id" class="form-control-custom" required></select></div>
            <p id="stockMasterLinkMessage" class="stock-migration-preview" aria-live="polite"></p>
        </div>
        <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom" id="stockMasterLinkSubmit" disabled>Simpan Hubungan</button></div>
    </form></div>
</div>
<script type="application/json" id="stockMasterLinkData"><?= json_encode(['options' => $data['masterOptions'], 'links' => $data['masterLinks']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php endif; ?>
<?php if ($permissions['import_global_stock']): ?>
<div class="modal fade" id="stockImportModal" tabindex="-1" aria-labelledby="stockImportTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><form class="modal-content modal-content-custom" method="post" enctype="multipart/form-data" action="<?= $escape($catalogAction . 'import_global_stock') ?>" id="stockImportForm">
        <?php $catalogInputs(); ?>
        <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockImportTitle">Impor CSV Barang</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body modal-body-custom">
            <p>Toko: <strong><?= $escape($data['storeName']) ?></strong></p>
            <p>Gunakan format Ekspor CSV: Nama Kategori, Nama Barang, Varian, Satuan, Harga Dasar. CSV lama dengan kolom Ukuran tetap diterima.</p>
            <p>Barang baru ditambahkan. Harga barang yang sama diperbarui jika harga CSV lebih dari 0. Jumlah stok dan riwayat tetap.</p>
            <label for="stockCsvFile" class="form-label-custom">File CSV (UTF-8)</label><input type="file" name="csv_file" id="stockCsvFile" accept=".csv,text/csv" class="form-control-custom" required>
        </div>
        <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom">Impor</button></div>
    </form></div>
</div>
<?php endif; ?>
<?php if ($permissions['migrate_global_stock'] && $data['migrationStocks']): ?>
<div class="modal fade" id="stockMigrationModal" tabindex="-1" aria-labelledby="stockMigrationTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg"><form class="modal-content modal-content-custom" method="post" action="<?= $escape($catalogAction . 'migrate_global_stock') ?>" id="stockMigrationForm">
        <?php $catalogInputs(); ?><input type="hidden" name="source_count" value="0"><div id="stockMigrationSourceInputs"></div>
        <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockMigrationTitle">Migrasi Barang Stok</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body modal-body-custom">
            <p>Toko: <strong><?= $escape($data['storeName']) ?></strong></p>
            <p>Seluruh stok dan riwayat semua tanggal digabung ke tujuan. Barang sumber dihapus setelah berhasil. Nama, varian, kategori, dan harga tujuan tetap.</p>
            <?php if (!$data['migrationReady']): ?><div class="alert alert-warning">Migrasi belum siap. Jalankan <code>center/utils/global_stock_migration.sql</code> sekali pada database.</div><?php endif; ?>
            <label class="form-label-custom">Barang Sumber</label><ul id="stockMigrationSources" class="stock-migration-sources"></ul>
            <div id="stockMigrationError" class="alert alert-danger" role="alert" hidden></div>
            <label for="stockMigrationTarget" class="form-label-custom">Gabungkan ke Barang</label><select id="stockMigrationTarget" name="target_id" class="form-control-custom" required></select>
            <p id="stockMigrationPreview" class="stock-migration-preview" aria-live="polite"></p>
        </div>
        <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom" id="stockMigrationSubmit" disabled>Gabungkan dan Hapus Sumber</button></div>
    </form></div>
</div>
<script type="application/json" id="stockMigrationData"><?= json_encode($data['migrationStocks'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php endif; ?>
<div class="modal fade" id="stockItemModal" tabindex="-1" aria-labelledby="stockItemTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-content-custom" method="post" action="<?= $escape($catalogAction . 'add_global_stock') ?>" id="stockItemForm">
            <?php $catalogInputs(); ?><input type="hidden" name="id" value="">
            <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockItemTitle">Tambah Barang</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body modal-body-custom">
                <p><?= $escape($data['storeName']) ?></p>
                <div class="mb-3"><label for="stockItemName" class="form-label-custom">Nama Barang</label><input id="stockItemName" name="name" class="form-control-custom" maxlength="255" required></div>
                <div class="mb-3"><label for="stockItemCategory" class="form-label-custom">Kategori</label><select id="stockItemCategory" name="category_id" class="form-control-custom" required><?php foreach ($data['categories'] as $category): ?><option value="<?= (int)$category['id'] ?>"><?= $escape($category['name']) ?><?= $categoryCounts[$category['name']] > 1 ? ' (#' . (int)$category['id'] . ')' : '' ?></option><?php endforeach; ?></select></div>
                <div class="mb-3"><label for="stockItemVariant" class="form-label-custom">Varian (opsional)</label><input id="stockItemVariant" name="variant" class="form-control-custom" maxlength="255" placeholder="Contoh: Y, CMYK, lebar 1,6 m"></div>
                <div class="mb-3"><label for="stockItemUnit" class="form-label-custom">Satuan Stok</label><select id="stockItemUnit" name="unit_type" class="form-control-custom" required><?php foreach (['PCS', 'ROLL', 'LEMBAR', 'RIM', 'SET', 'PAK', 'BOX', 'BOTOL', 'KG', 'GRAM', 'M', 'CM', 'LITER', 'ML'] as $unit): ?><option value="<?= $unit ?>"><?= $unit ?></option><?php endforeach; ?></select></div>
                <div><label for="stockItemPrice" class="form-label-custom">Harga per Satuan</label><input id="stockItemPrice" name="price" type="number" min="0" step="0.01" class="form-control-custom" value="0" required></div>
            </div>
            <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom">Simpan</button></div>
        </form>
    </div>
</div>
<div class="modal fade" id="stockCategoryModal" tabindex="-1" aria-labelledby="stockCategoryTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content modal-content-custom">
        <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockCategoryTitle">Kelola Kategori</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body modal-body-custom stock-category-editor">
            <p><?= $escape($data['storeName']) ?></p>
            <?php if ($permissions['add_global_stock_category']): ?><form method="post" action="<?= $escape($catalogAction . 'add_global_stock_category') ?>" class="stock-category-form">
                <?php $catalogInputs(); ?><input name="name" class="form-control-custom" maxlength="255" placeholder="Nama kategori baru" aria-label="Nama kategori baru" required><button type="submit" class="btn-primary-custom">Tambah</button>
            </form><?php endif; ?>
            <?php foreach ($data['categories'] as $category): ?>
                <form method="post" action="<?= $escape($catalogAction . 'edit_global_stock_category') ?>" class="stock-category-form">
                    <?php $catalogInputs(); ?><input type="hidden" name="id" value="<?= (int)$category['id'] ?>">
                    <?php if ($permissions['edit_global_stock_category']): ?><input name="name" class="form-control-custom" maxlength="255" value="<?= $escape($category['name']) ?>" aria-label="Nama kategori #<?= (int)$category['id'] ?>" required><button type="submit" class="btn-secondary-custom">Simpan</button><?php else: ?><span class="stock-category-name"><?= $escape($category['name']) ?></span><?php endif; ?>
                    <?php if ($permissions['delete_global_stock_category']): ?><button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#stockDeleteModal" data-action="delete_global_stock_category" data-id="<?= (int)$category['id'] ?>" data-label="<?= $escape($category['name']) ?>">Hapus</button><?php endif; ?>
                </form>
            <?php endforeach; ?>
        </div>
    </div></div>
</div>
<div class="modal fade" id="stockDeleteModal" tabindex="-1" aria-labelledby="stockDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><form class="modal-content modal-content-custom" method="post" action="<?= $escape($catalogAction . 'delete_global_stock') ?>" id="stockDeleteForm">
        <?php $catalogInputs(); ?><input type="hidden" name="id" value="">
        <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockDeleteTitle">Hapus Barang</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body modal-body-custom"><p id="stockDeleteMessage"></p><p>Barang yang memiliki riwayat stok atau pengiriman tidak dapat dihapus.</p></div>
        <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Hapus</button></div>
    </form></div>
</div>
<script>
(() => {
    const actionUrl = <?= json_encode($catalogAction, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const resetSubmit = form => {
        delete form.dataset.busy;
        form.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = false; });
    };
    const showFeedback = (message, error = false) => {
        const content = document.querySelector('.content');
        if (!content) return;
        content.querySelector('.stock-feedback')?.remove();
        const alert = document.createElement('div');
        alert.className = 'alert alert-' + (error ? 'danger' : 'success') + ' stock-feedback';
        alert.setAttribute('role', error ? 'alert' : 'status');
        alert.textContent = message;
        content.prepend(alert);
    };
    const refreshPage = async () => {
        const scroll = { x: window.scrollX, y: window.scrollY };
        const response = await centerFetch(window.location.href, { cache: 'no-store' });
        const html = await response.text();
        if (!response.ok) throw new Error('Perubahan berhasil disimpan, tetapi data halaman belum dapat dimuat ulang.');
        const page = new DOMParser().parseFromString(html, 'text/html');
        const source = page.querySelector('.content');
        const target = document.querySelector('.content');
        if (!source || !target) throw new Error('Data halaman belum dapat dimuat ulang.');
        target.innerHTML = source.innerHTML;
        target.querySelectorAll('script').forEach(oldScript => {
            const script = document.createElement('script');
            [...oldScript.attributes].forEach(attribute => script.setAttribute(attribute.name, attribute.value));
            script.textContent = oldScript.textContent;
            oldScript.replaceWith(script);
        });
        window.scrollTo(scroll.x, scroll.y);
    };
    const masterModal = document.getElementById('stockMasterLinkModal');
    if (masterModal) {
        const data = JSON.parse(document.getElementById('stockMasterLinkData').textContent);
        const form = document.getElementById('stockMasterLinkForm');
        const category = document.getElementById('stockMasterLinkCategory');
        const target = document.getElementById('stockMasterLinkTarget');
        const submit = document.getElementById('stockMasterLinkSubmit');
        const message = document.getElementById('stockMasterLinkMessage');
        const normalize = value => value.trim().replace(/\s+/g, ' ').toUpperCase();
        const label = item => item.name + (item.variant ? ' (' + item.variant + ')' : '') + ' / ' + item.unit_type;
        let source = null; let occupied = new Set();
        const unavailable = item => occupied.has(Number(item.id)) ? 'sudah dipakai di cabang ini'
            : normalize(item.unit_type) !== normalize(source.unit_type) ? 'satuan berbeda' : '';
        const preview = () => {
            const selected = data.options.find(item => String(item.id) === target.value);
            const valid = target.value === '0' || (selected && !unavailable(selected));
            submit.disabled = !valid || target.value === String(source.master_id);
            message.textContent = target.value === '0' ? 'Hubungan dengan master stok opname akan dilepaskan.'
                : selected ? 'Master tujuan: ' + label(selected)
                : 'Pilih master dengan satuan yang sama. Jika master sudah dipakai barang lain, gabungkan barang melalui Migrasi di Stok Opname.';
        };
        const fillTargets = (selected = '') => {
            target.replaceChildren(new Option('Pilih master stok opname', ''));
            if (source.master_id) target.add(new Option('Lepaskan hubungan', '0'));
            for (const item of data.options) {
                if (!category.value || category.value === '0' || String(item.category_id) === category.value) {
                    const reason = unavailable(item);
                    const option = new Option((category.value === '0' ? item.category_name + ' / ' : '') + label(item) + (reason ? ' (' + reason + ')' : ''), item.id);
                    option.disabled = !!reason;
                    target.add(option);
                }
            }
            target.value = selected;
            preview();
        };
        masterModal.addEventListener('show.bs.modal', event => {
            source = JSON.parse(event.relatedTarget.dataset.linkStock);
            form.elements.local_id.value = source.id;
            form.elements.expected_master_id.value = source.master_id;
            document.getElementById('stockMasterLinkSource').textContent = label(source);
            occupied = new Set(Object.values(data.links).filter(link => Number(link.stock_id) !== Number(source.id)).map(link => Number(link.reference_id)));
            const categories = new Map(data.options.map(item => [String(item.category_id), item.category_name]));
            category.replaceChildren(new Option('Semua kategori', '0'));
            for (const [id, name] of categories) category.add(new Option(name, id));
            const current = data.options.find(item => Number(item.id) === source.master_id);
            const matching = [...categories].filter(([, name]) => normalize(name) === normalize(source.category_name));
            category.value = current ? String(current.category_id) : matching.length === 1 ? matching[0][0] : '0';
            fillTargets(current ? String(current.id) : '');
        });
        category.addEventListener('change', () => fillTargets());
        target.addEventListener('change', preview);
    }
    const itemForm = document.getElementById('stockItemForm');
    document.getElementById('stockItemModal').addEventListener('show.bs.modal', event => {
        const row = event.relatedTarget?.dataset.stock ? JSON.parse(event.relatedTarget.dataset.stock) : null;
        itemForm.reset();
        const unitSelect = itemForm.elements.unit_type;
        unitSelect.querySelectorAll('[data-current-unit]').forEach(option => option.remove());
        if (row && !Array.from(unitSelect.options).some(option => option.value === row.unit_type)) {
            const option = new Option(row.unit_type, row.unit_type);
            option.dataset.currentUnit = '1';
            unitSelect.add(option);
        }
        itemForm.action = actionUrl + (row ? 'edit_global_stock' : 'add_global_stock');
        document.getElementById('stockItemTitle').textContent = row ? 'Edit Barang' : 'Tambah Barang';
        itemForm.elements.id.value = row?.id ?? '';
        for (const name of ['name', 'variant', 'unit_type', 'price', 'category_id']) {
            if (row) itemForm.elements[name].value = row[name];
        }
        if (!row && <?= (int)$data['category'] ?>) itemForm.elements.category_id.value = <?= (int)$data['category'] ?>;
    });
    document.getElementById('stockDeleteModal').addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        const form = document.getElementById('stockDeleteForm');
        const category = button.dataset.action === 'delete_global_stock_category';
        form.action = actionUrl + button.dataset.action;
        form.elements.id.value = button.dataset.id;
        document.getElementById('stockDeleteTitle').textContent = category ? 'Hapus Kategori' : 'Hapus Barang';
        document.getElementById('stockDeleteMessage').textContent = category ? 'Hapus kategori "' + button.dataset.label + '" beserta seluruh barang di dalamnya?' : 'Hapus barang "' + button.dataset.label + '"?';
    });
    const migrationModal = document.getElementById('stockMigrationModal');
    if (migrationModal) {
        const catalog = JSON.parse(document.getElementById('stockMigrationData').textContent);
        const byId = new Map(catalog.map(item => [String(item.id), item]));
        const selected = new Set();
        const boxes = Array.from(document.querySelectorAll('[data-stock-selection]'));
        const visibleIds = [...new Set(boxes.map(box => box.dataset.stockSelection))];
        const all = document.getElementById('stockSelectAll');
        const bulk = document.getElementById('stockMigrateSelected');
        const count = document.getElementById('stockSelectedCount');
        const target = document.getElementById('stockMigrationTarget');
        const submit = document.getElementById('stockMigrationSubmit');
        const error = document.getElementById('stockMigrationError');
        const form = document.getElementById('stockMigrationForm');
        const quantity = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 });
        const label = item => item.name + (item.variant ? ' (' + item.variant + ')' : '') + ' / ' + item.unit_type;
        const key = item => [item.name, item.variant, item.unit_type].map(value => value.trim().replace(/\s+/g, ' ').toUpperCase()).join('|');
        let sources = [];
        const syncSelection = () => {
            boxes.forEach(box => { box.checked = selected.has(box.dataset.stockSelection); });
            if (count) count.textContent = selected.size + ' barang dipilih';
            if (bulk) bulk.disabled = selected.size === 0;
            if (all) { all.checked = visibleIds.length > 0 && selected.size === visibleIds.length; all.indeterminate = selected.size > 0 && selected.size < visibleIds.length; }
        };
        boxes.forEach(box => box.addEventListener('change', () => {
            if (box.checked) selected.add(box.dataset.stockSelection); else selected.delete(box.dataset.stockSelection);
            syncSelection();
        }));
        all?.addEventListener('change', () => { selected.clear(); if (all.checked) visibleIds.forEach(id => selected.add(id)); syncSelection(); });
        const preview = () => {
            const destination = byId.get(target.value);
            submit.disabled = !<?= $data['migrationReady'] ? 'true' : 'false' ?> || !destination || !sources.length || !error.hidden;
            const total = sources.reduce((sum, item) => sum + Number(item.stock), 0);
            document.getElementById('stockMigrationPreview').textContent = destination
                ? 'Stok tercatat: sumber ' + quantity.format(total) + ' + tujuan ' + quantity.format(destination.stock) + ' = ' + quantity.format(total + Number(destination.stock)) + ' ' + destination.unit_type + '. Saldo bulanan dihitung ulang dari riwayat.'
                : '';
        };
        target.addEventListener('change', preview);
        migrationModal.addEventListener('show.bs.modal', event => {
            const ids = event.relatedTarget?.dataset.source ? [event.relatedTarget.dataset.source] : [...selected];
            sources = ids.map(id => byId.get(id)).filter(Boolean);
            document.getElementById('stockMigrationSources').replaceChildren(...sources.map(item => {
                const row = document.createElement('li'); row.textContent = label(item) + ' (#' + item.id + '), stok ' + quantity.format(item.stock); return row;
            }));
            document.getElementById('stockMigrationSourceInputs').replaceChildren(...sources.map(item => {
                const input = document.createElement('input'); input.type = 'hidden'; input.name = 'source_ids[]'; input.value = item.id; return input;
            }));
            form.elements.source_count.value = sources.length;
            const units = new Set(sources.map(item => item.unit_type));
            error.hidden = sources.length > 0 && sources.length <= 200 && units.size === 1;
            error.textContent = units.size > 1 ? 'Pilih barang sumber dengan satuan yang sama.' : 'Pilih 1 sampai 200 barang sumber.';
            target.replaceChildren(new Option('Pilih barang tujuan', ''));
            const available = catalog.filter(item => !ids.includes(String(item.id)) && item.unit_type === sources[0]?.unit_type);
            const groups = new Map();
            for (const item of available) {
                if (!groups.has(item.category)) { const group = document.createElement('optgroup'); group.label = item.category; groups.set(item.category, group); target.add(group); }
                groups.get(item.category).append(new Option(label(item) + ' (#' + item.id + '), stok ' + quantity.format(item.stock), item.id));
            }
            if (!available.length && error.hidden) { error.hidden = false; error.textContent = 'Belum ada barang tujuan lain dengan satuan yang sama di toko ini.'; }
            const match = sources.length && sources.every(item => key(item) === key(sources[0])) ? available.filter(item => key(item) === key(sources[0])).sort((a, b) => a.id - b.id)[0] : null;
            if (match) target.value = match.id;
            preview();
        });
    }
    for (const form of document.querySelectorAll('#stockItemForm, #stockDeleteForm, #stockImportForm, #stockMigrationForm, #stockMasterLinkForm, .stock-category-form')) {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (form.dataset.busy || !form.reportValidity()) return;
            form.dataset.busy = '1';
            form.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = true; });
            try {
                const response = await centerFetch(form.action, {
                    method: 'POST',
                    body: form.id === 'stockImportForm' ? new FormData(form) : new URLSearchParams(new FormData(form))
                });
                const result = await response.json();
                if (!response.ok || result.success === false) throw new Error(result.message || 'Aksi gagal dijalankan.');
                await refreshPage();
                showFeedback(result.message || 'Perubahan berhasil disimpan.');
                document.querySelectorAll('.modal-backdrop').forEach(backdrop => backdrop.remove());
                document.body.classList.remove('modal-open');
                document.body.style.removeProperty('overflow');
                document.body.style.removeProperty('padding-right');
            } catch (error) {
                resetSubmit(form);
                showFeedback(error.message || 'Aksi gagal dijalankan.', true);
            }
        });
    }
})();
</script>
<?php endif; ?>
