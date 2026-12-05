<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$base = $base !== '' ? '/' . $base : '';
if (empty($_SESSION['admin_logged_in'])) { header('Location: ' . $base . '/login'); exit; }
require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../controllers/GlobalStockController.php';
$escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
header('Cache-Control: no-store');
try { $data = (new CenterGlobalStockController($koneksi))->getData(); }
catch (Throwable $e) {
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
$catalogAction = $base . '/action?action=';
$catalogInputs = function () use ($data, $escape) {
    $fields = ['csrf' => $_SESSION['global_stock_csrf'], 'store_id' => $data['store'], 'month' => $data['month'], 'return_category_id' => $data['category'], 'search' => $data['search'], 'tab' => $data['tab']];
    foreach ($fields as $key => $value) echo '<input type="hidden" name="' . $key . '" value="' . $escape($value) . '">';
};
$renderStockTable = function ($rows, $from, $until, $firstNumber, $weekly = false) use ($data, $escape, $permissions) {
    $rowNumber = $firstNumber;
?>
    <table class="table-modern center-global-stock-table<?= $weekly ? ' stock-week-table' : '' ?>">
        <colgroup><col class="stock-col-no"><col class="stock-col-item"><col class="stock-col-price"><col class="stock-col-balance"><col class="stock-col-kind">
            <?php for ($day = $from; $day <= $until; $day++): ?><col><?php endfor; ?>
            <col class="stock-col-balance">
        </colgroup>
        <thead><tr><th>No</th><th>Barang / Varian</th><th>Harga</th><th title="Stok awal bulan">Awal</th><th title="Masuk / Keluar">M/K</th>
            <?php for ($day = $from; $day <= $until; $day++): $date = $data['month'] . '-' . str_pad((string)$day, 2, '0', STR_PAD_LEFT); ?><th class="stock-day <?= $date === $data['today'] ? 'is-today' : '' ?>" title="<?= $date ?>"><?= $day ?></th><?php endfor; ?>
            <th title="Stok akhir bulan">Akhir</th>
        </tr></thead>
        <tbody><?php foreach ($rows as $row): ?>
            <tr class="stock-row-in">
                <td rowspan="2" class="stock-no"><?= ++$rowNumber ?></td>
                <th rowspan="2" scope="row" class="stock-item"><strong><?= $escape($row['name']) ?></strong><small><?= $escape($row['variant'] !== '' ? $row['variant'] . ' / ' . $row['unit_type'] : $row['unit_type']) ?></small>
                    <div class="stock-item-actions">
                        <?php if ($permissions['edit_global_stock']): ?><button type="button" class="stock-text-action" data-bs-toggle="modal" data-bs-target="#stockItemModal" data-stock="<?= $escape(json_encode(['id' => $row['id'], 'name' => $row['name'], 'variant' => $row['variant'], 'unit_type' => $row['unit_type'], 'price' => $row['price'], 'category_id' => $row['global_stock_category_id']])) ?>">Edit</button><?php endif; ?>
                        <?php if ($permissions['delete_global_stock']): ?><button type="button" class="stock-text-action stock-delete-action" data-bs-toggle="modal" data-bs-target="#stockDeleteModal" data-action="delete_global_stock" data-id="<?= (int)$row['id'] ?>" data-label="<?= $escape($row['name']) ?>">Hapus</button><?php endif; ?>
                    </div>
                </th>
                <td rowspan="2" class="stock-price"><?= format_rupiah($row['price']) ?></td>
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
        <div><h2>Stok Global</h2><p class="stock-description">Pantau stok harian dan pengiriman antar cabang.</p></div>
        <div class="stock-toolbar">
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
            <?php if ($isStock): ?><div class="form-group"><label for="stockCategory">Kategori</label>
                <select name="category_id" id="stockCategory" class="form-control"><option value="0">Semua kategori</option>
                    <?php foreach ($data['categories'] as $category): ?><option value="<?= (int)$category['id'] ?>" <?= (int)$category['id'] === $data['category'] ? 'selected' : '' ?>><?= $escape($category['name']) ?><?= $categoryCounts[$category['name']] > 1 ? ' (#' . (int)$category['id'] . ')' : '' ?></option><?php endforeach; ?>
                </select>
            </div><?php else: ?><input type="hidden" name="category_id" value="<?= $data['category'] ?>"><?php endif; ?>
            <div class="form-group"><label for="stockSearch">Cari</label><input type="search" id="stockSearch" name="search" class="form-control" maxlength="200" value="<?= $escape($data['search']) ?>" placeholder="<?= $isStock ? 'Nama, varian atau satuan' : 'Barang atau nama cabang' ?>"></div>
            <button type="submit" class="btn-primary-custom" <?= !$data['stores'] ? 'disabled' : '' ?>>Tampilkan</button>
        </form>
    </div>
    <nav class="stock-tabs" aria-label="Laporan stok global">
        <?php foreach (['stok' => 'Stok Harian', 'pengiriman' => 'Riwayat Pengiriman'] as $tab => $label): ?><a class="<?= $data['tab'] === $tab ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab' => $tab]) ?>" <?= $data['tab'] === $tab ? 'aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?>
    </nav>
    <div class="stock-report-heading"><strong><?= $escape($data['storeName'] ?: 'Belum ada toko yang dapat diakses') ?></strong><span><?= $data['total'] ?> <?= $isStock ? 'barang' : 'pengiriman / penerimaan' ?> · <?= $escape($data['month']) ?></span></div>
    <?php if (!$data['rows']): ?>
        <div class="table-container stock-empty">Tidak ada <?= $isStock ? 'barang stok' : 'riwayat pengiriman' ?> yang sesuai dengan filter.</div>
    <?php elseif ($isStock): ?>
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
    for (const form of document.querySelectorAll('#stockItemForm, #stockDeleteForm, #stockImportForm, .stock-category-form')) {
        form.addEventListener('submit', () => { for (const button of form.querySelectorAll('button[type="submit"]')) button.disabled = true; });
    }
})();
</script>
<?php endif; ?>
