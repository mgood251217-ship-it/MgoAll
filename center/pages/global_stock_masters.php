<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$base = $base ? '/' . $base : '';
if (empty($_SESSION['admin_logged_in'])) { header('Location: ' . $base . '/login'); exit; }
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/../controllers/GlobalStockMasterController.php';
$escape = fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$controller = new GlobalStockMasterController();
if (!$controller->canView()) { http_response_code(403); echo '<div class="alert alert-danger">Halaman ini hanya untuk akun dengan akses ALL.</div>'; return; }
header('Cache-Control: no-store');
try { $data = $controller->getData(); }
catch (Throwable $e) {
    if ($e instanceof CenterApiException) throw $e;
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    error_log('Stock master page: ' . $e->getMessage());
    echo '<div class="alert alert-danger">' . $escape($e instanceof InvalidArgumentException ? $e->getMessage() : 'Master stok opname belum dapat dimuat. Periksa skema database.') . '</div>'; return;
}
$_SESSION['stock_master_csrf'] = $_SESSION['stock_master_csrf'] ?? bin2hex(random_bytes(32));
$path = $base . '/global-stock-masters'; $action = $base . '/action?action=save_stock_master';
$filters = ['tab' => $data['tab'], 'store_id' => $data['store'], 'category_id' => $data['category'], 'search' => $data['search']];
$url = fn($changes = []) => $escape($path . '?' . http_build_query(array_merge($filters, $changes)));
$hidden = function ($command) use ($escape, $filters) {
    echo '<input type="hidden" name="csrf" value="' . $escape($_SESSION['stock_master_csrf']) . '"><input type="hidden" name="command" value="' . $escape($command) . '">';
    foreach ($filters as $key => $value) echo '<input type="hidden" name="return_' . $key . '" value="' . $escape($value) . '">';
};
$byId = array_column($data['items'], null, 'id');
$byCategory = array_column($data['categories'], null, 'id');
$occupiedMasters = array_column($data['localItems'], 'global_stock_master_id');
$units = array_values(array_unique(array_merge(['PCS', 'ROLL', 'LEMBAR', 'RIM', 'SET', 'PAK', 'BOX', 'BOTOL', 'KG', 'GRAM', 'M', 'CM', 'LITER', 'ML'], array_column($data['items'], 'unit_type'))));
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS;
?>
<link rel="stylesheet" href="<?= $escape($base . '/assets/css/global-stocks.css?v=' . filemtime(__DIR__ . '/../assets/css/global-stocks.css')) ?>">
<div class="page-header"><div><h2>Master Stok Opname</h2><p class="mb-0">Daftar barang acuan untuk menghubungkan stok opname antar cabang.</p></div><a class="btn-secondary-custom" href="<?= $escape($base . '/global-stocks') ?>">Stok Opname</a></div>
<?php foreach (['success', 'error'] as $type): if (!empty($_SESSION['stock_master_' . $type])): ?>
    <div class="alert alert-<?= $type === 'error' ? 'danger' : 'success' ?>" role="status"><?= $escape($_SESSION['stock_master_' . $type]) ?></div>
<?php unset($_SESSION['stock_master_' . $type]); endif; endforeach; ?>
<?php if (!$data['ready']): ?>
    <div class="alert alert-warning">Skema Master Stok Opname belum tersedia. Periksa konfigurasi database.</div>
<?php else: ?>
    <nav class="d-flex flex-wrap gap-2 mb-3">
        <a class="<?= $data['tab'] === 'master' ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab' => 'master']) ?>">Daftar Barang</a>
        <a class="<?= $data['tab'] === 'links' ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab' => 'links']) ?>">Hubungkan Barang Cabang</a>
    </nav>
    <div class="filter-card"><form method="get" action="<?= $escape($path) ?>" class="filter-form">
        <input type="hidden" name="tab" value="<?= $escape($data['tab']) ?>">
        <input type="hidden" name="category_id" value="<?= (int)$data['category'] ?>">
        <?php if ($data['tab'] === 'links'): ?><div class="form-group"><label for="masterStoreFilter">Toko</label><select id="masterStoreFilter" name="store_id" class="form-control"><?php foreach ($data['stores'] as $row): ?><option value="<?= (int)$row['store_id'] ?>" <?= (int)$row['store_id'] === $data['store'] ? 'selected' : '' ?>><?= $escape($row['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div class="form-group"><label for="masterSearch">Cari Barang</label><input id="masterSearch" name="search" class="form-control" value="<?= $escape($data['search']) ?>"></div>
        <button type="submit" class="btn-primary-custom">Tampilkan</button>
    </form></div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php if ($data['tab'] === 'master'): ?>
            <button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#stockMasterItemModal" data-stock-item="0">Tambah Barang</button>
            <button type="button" class="btn-secondary-custom" data-bs-toggle="modal" data-bs-target="#stockMasterCategoryModal">Kelola Kategori</button>
            <?php else: ?>
                <button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#stockMasterLinkModal">Atur Hubungan</button>
                <button type="button" class="btn-secondary-custom" data-bs-toggle="modal" data-bs-target="#stockMasterProvideModal">Tambah Barang ke Toko Ini</button>
                <?php endif; ?>
                <button type="button" class="btn-secondary-custom" data-bs-toggle="modal" data-bs-target="#stockMasterActionModal" data-stock-command="auto_link">Hubungkan Nama Sama Semua Cabang</button>
            </div>
            <nav class="stock-tabs stock-category-tabs" aria-label="Kategori master stok opname">
                <a class="<?= !$data['category'] ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['category_id' => 0]) ?>" <?= !$data['category'] ? 'aria-current="page"' : '' ?>>Semua kategori</a>
                <?php foreach ($data['categories'] as $category): ?>
                    <a class="<?= (int)$category['id'] === $data['category'] ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['category_id' => (int)$category['id']]) ?>" <?= (int)$category['id'] === $data['category'] ? 'aria-current="page"' : '' ?>><?= $escape($category['name']) ?></a>
                <?php endforeach; ?>
            </nav>
    <?php if ($data['tab'] === 'master'): ?>
        <?php foreach ($data['groups'] as $categoryId => $group): ?>
        <section class="table-container stock-category-report" aria-labelledby="master-category-<?= (int)$categoryId ?>">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h3 id="master-category-<?= (int)$categoryId ?>"><?= $escape($group['name']) ?></h3>
                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#stockMasterActionModal" data-stock-command="provide_all" data-stock-id="<?= (int)$group['products'][0]['rows'][0]['id'] ?>" data-stock-scope="category">Tambahkan Semua Barang Kategori ke Cabang</button>
            </div>
            <div class="table-scroll"><table class="table-modern stock-master-table">
            <thead><tr><th>Nama</th><th>Varian</th><th>Satuan</th><th>Harga Acuan</th><th>Cabang Terhubung</th><th>Aksi</th></tr></thead>
            <?php foreach ($group['products'] as $product): ?><tbody class="stock-master-product-group">
            <?php foreach ($product['rows'] as $index => $row): ?><tr>
                <?php if ($index === 0): ?><th scope="rowgroup" rowspan="<?= count($product['rows']) ?>" class="stock-master-product"><?= $escape($product['name']) ?>
                    <?php if (count($product['rows']) > 1): ?><div class="mt-2"><button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#stockMasterActionModal" data-stock-command="provide_all" data-stock-id="<?= (int)$row['id'] ?>" data-stock-scope="product">Tambah Semua Varian ke Cabang</button></div><?php endif; ?>
                </th><?php endif; ?>
                <td><?= $escape($row['variant'] !== '' ? $row['variant'] : '-') ?></td><td><?= $escape($row['unit_type']) ?></td><td><?= format_rupiah($row['price']) ?></td>
                <td><?php $linkedCount = (int)$row['linked_count']; ?>
                    <button type="button" class="btn btn-sm <?= $linkedCount ? 'btn-primary' : 'btn-secondary' ?>" data-bs-toggle="modal" data-bs-target="#stockMasterStoresModal" data-stock-master="<?= (int)$row['id'] ?>" <?= !$linkedCount ? 'disabled' : '' ?>><?= $linkedCount ?> cabang</button>
                </td>
                <td><div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#stockMasterItemModal" data-stock-item="<?= (int)$row['id'] ?>">Edit</button>
                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#stockMasterActionModal" data-stock-command="delete" data-stock-id="<?= (int)$row['id'] ?>" <?= $row['linked_count'] ? 'disabled title="Masih terhubung dengan barang cabang"' : '' ?>>Hapus</button>
                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#stockMasterActionModal" data-stock-command="provide_all" data-stock-id="<?= (int)$row['id'] ?>" data-stock-scope="variant">Tambah ke Semua Cabang</button>
                </div></td>
            </tr><?php endforeach; ?></tbody><?php endforeach; ?>
            </table></div>
        </section>
        <?php endforeach; if (!$data['groups']): ?><div class="filter-card">Belum ada barang master yang sesuai.</div><?php endif; ?>
    <?php else: ?>
        <?php foreach ($data['localGroups'] as $categoryId => $group): ?>
        <section class="table-container stock-category-report" aria-labelledby="local-stock-category-<?= (int)$categoryId ?>">
            <h3 id="local-stock-category-<?= (int)$categoryId ?>"><?= $escape($group['name']) ?></h3>
            <div class="table-scroll"><table class="table-modern stock-master-table"><thead><tr><th>Nama</th><th>Varian</th><th>Satuan</th><th>Master Stok Opname</th><th>Aksi</th></tr></thead>
            <?php foreach ($group['products'] as $product): ?><tbody class="stock-master-product-group">
            <?php foreach ($product['rows'] as $index => $row): ?><tr>
                <?php if ($index === 0): ?><th scope="rowgroup" rowspan="<?= count($product['rows']) ?>" class="stock-master-product"><?= $escape($product['name']) ?></th><?php endif; ?>
                <td><?= $escape($row['variant'] !== '' ? $row['variant'] : '-') ?> <small>#<?= (int)$row['id'] ?></small></td><td><?= $escape($row['unit_type']) ?></td><td><?= isset($byId[(int)$row['global_stock_master_id']]) ? $escape(globalStockItemLabel($byId[(int)$row['global_stock_master_id']])) : 'Belum terhubung' ?></td>
                <td><button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#stockMasterLinkModal" data-stock-local="<?= (int)$row['id'] ?>">Atur Hubungan</button></td>
            </tr><?php endforeach; ?></tbody><?php endforeach; ?>
            </table></div>
        </section>
        <?php endforeach; if (!$data['localGroups']): ?><div class="filter-card">Tidak ada barang yang sesuai.</div><?php endif; ?>
    <?php endif; ?>

    <?php if ($data['tab'] === 'master'): ?>
    <div class="modal fade" id="stockMasterItemModal" tabindex="-1" aria-labelledby="stockMasterItemTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form method="post" action="<?= $escape($action) ?>" class="modal-content modal-content-custom" id="stockMasterItemForm">
                <?php $hidden('item'); ?><input type="hidden" name="id" value="0">
                <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockMasterItemTitle">Tambah Barang Master</h5><button type="button" class="btn-close stock-master-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
                <div class="modal-body modal-body-custom">
                    <div class="row g-3">
                        <div class="col-md-6"><label for="masterItemCategory" class="form-label-custom">Kategori</label><select id="masterItemCategory" name="category_id" class="form-control-custom" required><option value="">Pilih kategori</option><?php foreach ($data['categories'] as $row): ?><option value="<?= (int)$row['id'] ?>"><?= $escape($row['name']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6"><label for="masterName" class="form-label-custom">Nama</label><input id="masterName" name="name" class="form-control-custom" maxlength="255" required></div>
                        <div class="col-md-6"><label for="masterVariant" class="form-label-custom">Varian</label><input id="masterVariant" name="variant" class="form-control-custom" maxlength="255"></div>
                        <div class="col-md-6"><label for="masterUnit" class="form-label-custom">Satuan</label><select id="masterUnit" name="unit_type" class="form-control-custom"><?php foreach ($units as $unit): ?><option value="<?= $escape($unit) ?>"><?= $escape($unit) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6"><label for="masterPrice" class="form-label-custom">Harga Acuan</label><input id="masterPrice" type="number" name="price" min="0" max="9999999999999.99" step="0.01" class="form-control-custom" required></div>
                    </div>
                    <fieldset id="stockMasterSaveScope" class="mt-3" hidden disabled>
                        <label class="d-block"><input type="radio" name="save_scope" value="global" checked> Ubah barang master ini saja</label>
                        <label class="d-block mt-2"><input type="radio" name="save_scope" value="linked"> Ubah juga barang cabang yang terhubung</label>
                        <fieldset id="stockMasterLinkedFields" class="mt-3" aria-label="Kolom untuk barang cabang" hidden disabled>
                            <p>Centang kolom yang ingin diterapkan ke cabang untuk barang/varian ini.</p>
                            <div class="d-flex flex-wrap gap-3">
                                <label><input type="checkbox" name="linked_fields[]" value="name" checked> Nama</label>
                                <label><input type="checkbox" name="linked_fields[]" value="variant"> Varian</label>
                                <label><input type="checkbox" name="linked_fields[]" value="category"> Kategori</label>
                                <label><input type="checkbox" name="linked_fields[]" value="unit_type"> Satuan</label>
                                <label><input type="checkbox" name="linked_fields[]" value="price"> Harga</label>
                            </div>
                            <small class="text-muted d-block mt-2">Penggantian satuan mempertahankan angka stok masing-masing cabang.</small>
                        </fieldset>
                    </fieldset>
                </div>
                <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom">Simpan</button></div>
            </form>
        </div>
    </div>
    <div class="modal fade" id="stockMasterCategoryModal" tabindex="-1" aria-labelledby="stockMasterCategoryTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content modal-content-custom">
                <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockMasterCategoryTitle">Kelola Kategori Master</h5><button type="button" class="btn-close stock-master-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
                <div class="modal-body modal-body-custom">
                    <form method="post" action="<?= $escape($action) ?>" id="stockMasterCategoryAddForm">
                        <?php $hidden('category'); ?>
                        <label for="masterNewCategory" class="form-label-custom">Tambah Kategori</label>
                        <div class="d-flex gap-2"><input id="masterNewCategory" name="name" class="form-control-custom" maxlength="255" required><button type="submit" class="btn-primary-custom">Tambah</button></div>
                    </form>
                    <hr>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($data['categories'] as $category): ?>
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <span><?= $escape($category['name']) ?></span>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#stockMasterCategoryEditModal" data-stock-category="<?= (int)$category['id'] ?>">Edit</button>
                                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#stockMasterCategoryDeleteModal" data-stock-category="<?= (int)$category['id'] ?>">Hapus</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button></div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="stockMasterCategoryEditModal" tabindex="-1" aria-labelledby="stockMasterCategoryEditTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="<?= $escape($action) ?>" class="modal-content modal-content-custom" id="stockMasterCategoryEditForm">
                <?php $hidden('category'); ?><input type="hidden" name="id">
                <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockMasterCategoryEditTitle">Edit Kategori Master</h5><button type="button" class="btn-close stock-master-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
                <div class="modal-body modal-body-custom"><label for="masterEditCategory" class="form-label-custom">Nama Kategori</label><input id="masterEditCategory" name="name" class="form-control-custom" maxlength="255" required></div>
                <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom">Simpan</button></div>
            </form>
        </div>
    </div>
    <div class="modal fade" id="stockMasterCategoryDeleteModal" tabindex="-1" aria-labelledby="stockMasterCategoryDeleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="<?= $escape($action) ?>" class="modal-content modal-content-custom" id="stockMasterCategoryDeleteForm">
                <?php $hidden('category'); ?><input type="hidden" name="id"><input type="hidden" name="delete" value="1">
                <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockMasterCategoryDeleteTitle">Hapus Kategori Master</h5><button type="button" class="btn-close stock-master-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
                <div class="modal-body modal-body-custom"><p id="stockMasterCategoryDeleteMessage" class="mb-0"></p></div>
                <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Hapus</button></div>
            </form>
        </div>
    </div>
    <?php else: ?>
    <div class="modal fade" id="stockMasterLinkModal" tabindex="-1" aria-labelledby="stockMasterLinkTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form method="post" action="<?= $escape($action) ?>" class="modal-content modal-content-custom" id="stockMasterLinkForm">
                <?php $hidden('link'); ?><input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>"><input type="hidden" name="expected_master_id" value="0">
                <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockMasterLinkTitle">Atur Hubungan Barang Cabang</h5><button type="button" class="btn-close stock-master-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
                <div class="modal-body modal-body-custom">
                    <div class="mb-3"><label for="masterLocalItem" class="form-label-custom">Barang Cabang</label><select id="masterLocalItem" name="local_id" class="form-control-custom" required><option value="">Pilih barang cabang</option><?php foreach ($data['localItems'] as $row): ?><option value="<?= (int)$row['id'] ?>"><?= $escape($row['category_name'] . ' / ' . globalStockItemLabel($row) . ' (#' . $row['id'] . ')') ?></option><?php endforeach; ?></select></div>
                    <label for="masterLinkTarget" class="form-label-custom">Barang Master</label><select id="masterLinkTarget" name="master_id" class="form-control-custom" required disabled></select>
                    <p id="stockMasterLinkMessage" class="small text-muted mt-2 mb-0"></p>
                </div>
                <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom" disabled>Simpan Hubungan</button></div>
            </form>
        </div>
    </div>
    <div class="modal fade" id="stockMasterProvideModal" tabindex="-1" aria-labelledby="stockMasterProvideTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form method="post" action="<?= $escape($action) ?>" class="modal-content modal-content-custom">
                <?php $hidden('provide'); ?><input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>">
                <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockMasterProvideTitle">Tambah Barang ke Toko Ini</h5><button type="button" class="btn-close stock-master-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
                <div class="modal-body modal-body-custom"><p>Barang ditambahkan dengan stok awal 0 dan otomatis terhubung ke master.</p><label for="masterProvide" class="form-label-custom">Barang Master</label><select id="masterProvide" name="master_id" class="form-control-custom" required><option value="">Pilih barang</option><?php foreach ($data['items'] as $row): ?><?php if (!in_array($row['id'], $occupiedMasters)): ?><option value="<?= (int)$row['id'] ?>"><?= $escape($row['category_name'] . ' / ' . globalStockItemLabel($row)) ?></option><?php endif; ?><?php endforeach; ?></select></div>
                <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom">Tambahkan ke Toko</button></div>
            </form>
        </div>
    </div>
    <?php endif; ?>
    <div class="modal fade" id="stockMasterActionModal" tabindex="-1" aria-labelledby="stockMasterActionTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="<?= $escape($action) ?>" class="modal-content modal-content-custom" id="stockMasterActionForm">
                <?php $hidden(''); ?><input type="hidden" name="id"><input type="hidden" name="master_id"><input type="hidden" name="provide_scope">
                <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockMasterActionTitle"></h5><button type="button" class="btn-close stock-master-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
                <div class="modal-body modal-body-custom">
                    <p id="stockMasterActionItem" class="fw-semibold"></p>
                    <p id="stockMasterActionMessage" class="mb-0"></p>
                    <fieldset id="stockMasterStoreTargets" class="mt-3" hidden disabled>
                        <legend class="form-label-custom fs-6">Cabang tujuan</legend>
                        <label class="d-block"><input type="radio" name="target_scope" value="all" checked> Semua cabang</label>
                        <label class="d-block mt-2"><input type="radio" name="target_scope" value="selected"> Cabang tertentu</label>
                        <div id="stockMasterStoreList" class="border rounded p-2 mt-3" style="max-height:220px;overflow-y:auto">
                            <?php foreach ($data['stores'] as $store): ?>
                                <label class="d-flex align-items-center gap-2 py-2">
                                    <input type="checkbox" name="target_store_ids[]" value="<?= (int)$store['store_id'] ?>" class="form-check-input m-0" style="width:20px;height:20px;flex-shrink:0" disabled>
                                    <span><?= $escape($store['name']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small id="stockMasterStoreTargetCount" aria-live="polite">Semua cabang dipilih.</small>
                    </fieldset>
                </div>
                <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom">Lanjutkan</button></div>
            </form>
        </div>
    </div>
    <div class="modal fade" id="stockMasterStoresModal" tabindex="-1" aria-labelledby="stockMasterStoresTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content modal-content-custom">
                <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="stockMasterStoresTitle">Cabang Terhubung</h5><button type="button" class="btn-close stock-master-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
                <div class="modal-body modal-body-custom">
                    <p id="stockMasterStoresItem" class="fw-semibold"></p>
                    <ul id="stockMasterStoresList" class="mb-0"></ul>
                    <p id="stockMasterStoresEmpty" class="mb-0 text-muted" hidden>Belum ada cabang yang terhubung.</p>
                </div>
                <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button></div>
            </div>
        </div>
    </div>
    <script>
    (() => {
        const items = <?= json_encode($byId, $jsonFlags) ?>;
        const categories = <?= json_encode($byCategory, $jsonFlags) ?>;
        const localItems = <?= json_encode(array_column($data['localItems'], null, 'id'), $jsonFlags) ?>;
        const unit = value => value.trim().toUpperCase();
        const label = item => `${item.name}${item.variant ? ' (' + item.variant + ')' : ''} / ${item.unit_type}`;
        const storesModal = document.getElementById('stockMasterStoresModal');
        storesModal?.addEventListener('show.bs.modal', event => {
            const item = items[event.relatedTarget?.dataset.stockMaster];
            const list = document.getElementById('stockMasterStoresList');
            const empty = document.getElementById('stockMasterStoresEmpty');
            const stores = item?.linked_stores || [];
            document.getElementById('stockMasterStoresItem').textContent = item ? label(item) : '';
            list.replaceChildren(...stores.map(store => {
                const row = document.createElement('li');
                row.textContent = store.name;
                return row;
            }));
            empty.hidden = stores.length > 0;
        });
        const resetSubmit = form => {
            delete form.dataset.busy;
            form.querySelectorAll('[type="submit"]').forEach(button => { button.disabled = false; });
        };
        const categoryEditModal = document.getElementById('stockMasterCategoryEditModal');
        categoryEditModal?.addEventListener('show.bs.modal', event => {
            const form = document.getElementById('stockMasterCategoryEditForm');
            const category = categories[event.relatedTarget?.dataset.stockCategory];
            form.reset(); resetSubmit(form);
            form.elements.id.value = category?.id || 0;
            form.elements.name.value = category?.name || '';
        });
        const categoryDeleteModal = document.getElementById('stockMasterCategoryDeleteModal');
        categoryDeleteModal?.addEventListener('show.bs.modal', event => {
            const form = document.getElementById('stockMasterCategoryDeleteForm');
            const category = categories[event.relatedTarget?.dataset.stockCategory];
            form.reset(); resetSubmit(form);
            form.elements.id.value = category?.id || 0;
            document.getElementById('stockMasterCategoryDeleteMessage').textContent = category
                ? 'Hapus kategori "' + category.name + '" beserta seluruh barang master di dalamnya? Hubungan barang cabang akan dilepas.'
                : 'Kategori tidak tersedia.';
        });
        const showFeedback = (message, error = false) => {
            const content = document.querySelector('.content');
            if (!content) return;
            content.querySelector('.stock-master-feedback')?.remove();
            const alert = document.createElement('div');
            alert.className = 'alert alert-' + (error ? 'danger' : 'success') + ' stock-master-feedback';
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
        const itemModal = document.getElementById('stockMasterItemModal');
        if (itemModal) {
            const form = document.getElementById('stockMasterItemForm');
            const scope = document.getElementById('stockMasterSaveScope'), fields = document.getElementById('stockMasterLinkedFields');
            const updateScope = () => { const linked = !scope.disabled && form.elements.save_scope.value === 'linked'; fields.hidden = !linked; fields.disabled = !linked; };
            form.querySelectorAll('[name="save_scope"]').forEach(input => input.addEventListener('change', updateScope));
            let initialId = <?= (int)($data['selected']['id'] ?? 0) ?>;
            itemModal.addEventListener('show.bs.modal', event => {
                form.reset(); resetSubmit(form);
                const id = Number(event.relatedTarget?.dataset.stockItem ?? initialId); initialId = 0;
                const item = items[id];
                form.elements.id.value = item?.id || 0;
                form.elements.category_id.value = item?.category_id || <?= (int)$data['category'] ?> || '';
                form.elements.name.value = item?.name || ''; form.elements.variant.value = item?.variant || '';
                form.elements.unit_type.value = item?.unit_type || 'PCS'; form.elements.price.value = item?.price || 0;
                document.getElementById('stockMasterItemTitle').textContent = item ? 'Edit Barang Master' : 'Tambah Barang Master';
                scope.hidden = !item; scope.disabled = !item; updateScope();
            });
            if (initialId) bootstrap.Modal.getOrCreateInstance(itemModal).show();
        }
        const linkModal = document.getElementById('stockMasterLinkModal');
        if (linkModal) {
            const form = document.getElementById('stockMasterLinkForm');
            const source = document.getElementById('masterLocalItem'), target = document.getElementById('masterLinkTarget');
            const message = document.getElementById('stockMasterLinkMessage');
            const submit = form.querySelector('[type="submit"]');
            const updateTarget = () => {
                const local = localItems[source.value];
                target.replaceChildren(new Option('Pilih barang master', ''));
                target.disabled = !local; submit.disabled = !local;
                form.elements.expected_master_id.value = local?.global_stock_master_id || 0;
                message.textContent = local ? 'Pilih master dengan satuan yang sama. Jika master sudah dipakai barang lain, gabungkan barang melalui Migrasi di Stok Opname.' : 'Pilih barang cabang terlebih dahulu.';
                if (!local) return;
                target.add(new Option('Belum terhubung / lepaskan hubungan', '0'));
                const occupied = new Set(Object.values(localItems).filter(row => String(row.id) !== String(local.id) && row.global_stock_master_id).map(row => String(row.global_stock_master_id)));
                Object.values(items).forEach(item => {
                    const reason = occupied.has(String(item.id)) ? 'sudah dipakai di cabang ini'
                        : unit(item.unit_type) !== unit(local.unit_type) ? 'satuan berbeda' : '';
                    const option = new Option(item.category_name + ' / ' + label(item) + (reason ? ' (' + reason + ')' : ''), item.id);
                    option.disabled = !!reason;
                    target.add(option);
                });
                target.value = String(local.global_stock_master_id || 0);
                if (!target.value) message.textContent = 'Hubungan lama tidak tersedia. Pilih barang master pengganti atau lepaskan hubungan.';
                submit.disabled = !target.value || target.selectedOptions[0]?.disabled;
            };
            source.addEventListener('change', updateTarget);
            target.addEventListener('change', () => { submit.disabled = !target.value || target.selectedOptions[0]?.disabled; });
            let initialId = <?= (int)($data['local']['id'] ?? 0) ?>;
            linkModal.addEventListener('show.bs.modal', event => {
                form.reset(); resetSubmit(form);
                source.value = String(event.relatedTarget?.dataset.stockLocal || initialId || ''); initialId = 0;
                updateTarget();
            });
            if (initialId) bootstrap.Modal.getOrCreateInstance(linkModal).show();
        }
        const actionModal = document.getElementById('stockMasterActionModal');
        const actionForm = document.getElementById('stockMasterActionForm');
        const storeTargets = document.getElementById('stockMasterStoreTargets');
        const updateStoreTargets = () => {
            const selected = actionForm.elements.target_scope.value === 'selected';
            const checkboxes = [...actionForm.querySelectorAll('[name="target_store_ids[]"]')];
            checkboxes.forEach(checkbox => { checkbox.disabled = !selected; });
            const count = checkboxes.filter(checkbox => checkbox.checked).length;
            checkboxes[0]?.setCustomValidity(selected && !count ? 'Pilih minimal satu cabang.' : '');
            document.getElementById('stockMasterStoreTargetCount').textContent = selected
                ? count + ' cabang dipilih.'
                : 'Semua cabang dipilih.';
        };
        actionForm.querySelectorAll('[name="target_scope"]').forEach(input => input.addEventListener('change', updateStoreTargets));
        actionForm.querySelectorAll('[name="target_store_ids[]"]').forEach(input => input.addEventListener('change', updateStoreTargets));
        actionModal.addEventListener('show.bs.modal', event => {
            const form = actionForm; form.reset(); resetSubmit(form);
            const button = event.relatedTarget, command = button?.dataset.stockCommand;
            const item = items[button?.dataset.stockId], scope = button?.dataset.stockScope;
            const product = scope === 'product', category = scope === 'category';
            const titles = { delete: 'Hapus Barang Master', auto_link: 'Hubungkan Nama Sama Semua Cabang', provide_all: category ? 'Tambah Semua Barang Kategori ke Cabang' : product ? 'Tambah Semua Varian ke Cabang' : 'Tambah Barang ke Cabang' };
            if (!titles[command] || (command !== 'auto_link' && !item)) { event.preventDefault(); return; }
            form.elements.command.value = command; form.elements.id.value = item?.id || '';
            form.elements.master_id.value = item?.id || ''; form.elements.provide_scope.value = category ? 'category' : product ? 'product' : 'variant';
            document.getElementById('stockMasterActionTitle').textContent = titles[command];
            document.getElementById('stockMasterActionItem').textContent = item ? (category ? item.category_name : product ? item.name : label(item)) : '';
            document.getElementById('stockMasterActionMessage').textContent = command === 'delete' ? 'Hapus barang ini dari master stok opname?' : command === 'auto_link' ? 'Hubungkan barang cabang yang cocok berdasarkan kategori, nama, varian, dan satuan. Barang duplikat dilewati.' : 'Cabang yang sudah terhubung dilewati. Barang lama yang cocok dihubungkan; barang baru dibuat dengan stok awal 0.';
            const submit = form.querySelector('[type="submit"]'); submit.textContent = command === 'delete' ? 'Hapus' : command === 'auto_link' ? 'Hubungkan' : 'Tambahkan'; submit.className = command === 'delete' ? 'btn btn-danger' : 'btn-primary-custom';
            storeTargets.hidden = command !== 'provide_all'; storeTargets.disabled = command !== 'provide_all';
            updateStoreTargets();
        });
        for (const id of ['stockMasterCategoryModal', 'stockMasterProvideModal']) document.getElementById(id)?.addEventListener('show.bs.modal', event => { const form = event.currentTarget.querySelector('form'); form.reset(); resetSubmit(form); });
        document.querySelectorAll('[id^="stockMaster"].modal form').forEach(form => form.addEventListener('submit', async event => {
            event.preventDefault();
            if (form.dataset.busy || !form.reportValidity()) return;
            form.dataset.busy = '1';
            form.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = true; });
            try {
                const response = await centerFetch(form.action, {
                    method: 'POST',
                    body: new URLSearchParams(new FormData(form))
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
        }));
    })();
    </script>
<?php endif; ?>
