<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$base = $base ? '/' . $base : '';
if (empty($_SESSION['admin_logged_in'])) { header('Location: ' . $base . '/login'); exit; }
require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../controllers/GlobalStockMasterController.php';
$escape = fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$controller = new GlobalStockMasterController($koneksi);
if (!$controller->canView()) { http_response_code(403); echo '<div class="alert alert-danger">Halaman ini hanya untuk akun dengan akses ALL.</div>'; return; }
header('Cache-Control: no-store');
try { $data = $controller->getData(); }
catch (Throwable $e) {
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
$global = $data['selected'];
$byId = array_column($data['items'], null, 'id');
$units = ['PCS', 'ROLL', 'LEMBAR', 'RIM', 'SET', 'PAK', 'BOX', 'BOTOL', 'KG', 'GRAM', 'M', 'CM', 'LITER', 'ML'];
if ($global && !in_array($global['unit_type'], $units, true)) $units[] = $global['unit_type'];
?>
<link rel="stylesheet" href="<?= $escape($base . '/assets/css/global-stocks.css?v=' . filemtime(__DIR__ . '/../assets/css/global-stocks.css')) ?>">
<div class="page-header"><div><h2>Master Stok Opname</h2><p class="mb-0">Daftar barang acuan untuk menghubungkan stok opname antar cabang.</p></div><a class="btn-secondary-custom" href="<?= $escape($base . '/global-stocks') ?>">Stok Opname</a></div>
<?php foreach (['success', 'error'] as $type): if (!empty($_SESSION['stock_master_' . $type])): ?>
    <div class="alert alert-<?= $type === 'error' ? 'danger' : 'success' ?>" role="status"><?= $escape($_SESSION['stock_master_' . $type]) ?></div>
<?php unset($_SESSION['stock_master_' . $type]); endif; endforeach; ?>
<?php if (!$data['ready']): ?>
    <div class="alert alert-warning">Skema Master Stok Opname belum tersedia. Periksa konfigurasi database.</div>
<?php else: ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <form method="post" action="<?= $escape($action) ?>"><?php $hidden('auto_link'); ?><button type="submit" class="btn-secondary-custom">Hubungkan Nama Sama Semua Cabang</button></form>
    </div>
    <nav class="d-flex flex-wrap gap-2 mb-3">
        <a class="<?= $data['tab'] === 'master' ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab' => 'master']) ?>">Daftar Barang</a>
        <a class="<?= $data['tab'] === 'links' ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab' => 'links']) ?>">Hubungkan Barang Cabang</a>
    </nav>
    <div class="filter-card"><form method="get" action="<?= $escape($path) ?>" class="filter-form">
        <input type="hidden" name="tab" value="<?= $escape($data['tab']) ?>">
        <div class="form-group"><label for="masterCategoryFilter">Kategori Master</label><select id="masterCategoryFilter" name="category_id" class="form-control"><option value="0">Semua kategori</option><?php foreach ($data['categories'] as $row): ?><option value="<?= (int)$row['id'] ?>" <?= (int)$row['id'] === $data['category'] ? 'selected' : '' ?>><?= $escape($row['name']) ?></option><?php endforeach; ?></select></div>
        <?php if ($data['tab'] === 'links'): ?><div class="form-group"><label for="masterStoreFilter">Toko</label><select id="masterStoreFilter" name="store_id" class="form-control"><?php foreach ($data['stores'] as $row): ?><option value="<?= (int)$row['store_id'] ?>" <?= (int)$row['store_id'] === $data['store'] ? 'selected' : '' ?>><?= $escape($row['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div class="form-group"><label for="masterSearch">Cari Barang</label><input id="masterSearch" name="search" class="form-control" value="<?= $escape($data['search']) ?>"></div>
        <button type="submit" class="btn-primary-custom">Tampilkan</button>
    </form></div>
    <?php if ($data['tab'] === 'master'): ?>
        <details class="filter-card mb-3" <?= $global ? 'open' : '' ?>><summary><?= $global ? 'Edit Master Stok Opname' : 'Tambah Master Stok Opname' ?></summary>
            <form method="post" action="<?= $escape($action) ?>" class="filter-form mt-3">
                <?php $hidden('item'); ?><input type="hidden" name="id" value="<?= (int)($global['id'] ?? 0) ?>">
                <div class="form-group"><label for="masterItemCategory">Kategori</label><select id="masterItemCategory" name="category_id" class="form-control" required><option value="">Pilih kategori</option><?php foreach ($data['categories'] as $row): ?><option value="<?= (int)$row['id'] ?>" <?= (int)$row['id'] === (int)($global['category_id'] ?? $data['category']) ? 'selected' : '' ?>><?= $escape($row['name']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label for="masterName">Nama</label><input id="masterName" name="name" class="form-control" maxlength="255" value="<?= $escape($global['name'] ?? '') ?>" required></div>
                <div class="form-group"><label for="masterVariant">Varian</label><input id="masterVariant" name="variant" class="form-control" maxlength="255" value="<?= $escape($global['variant'] ?? '') ?>"></div>
                <div class="form-group"><label for="masterUnit">Satuan</label><select id="masterUnit" name="unit_type" class="form-control"><?php foreach ($units as $unit): ?><option value="<?= $escape($unit) ?>" <?= $unit === ($global['unit_type'] ?? 'PCS') ? 'selected' : '' ?>><?= $escape($unit) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label for="masterPrice">Harga Acuan</label><input id="masterPrice" type="number" name="price" min="0" max="9999999999999.99" step="0.01" class="form-control" value="<?= $escape($global['price'] ?? 0) ?>" required></div>
                <?php if ($global): ?><div class="form-group stock-master-save-scope">
                    <label class="d-block"><input type="radio" name="save_scope" value="global" checked> Ubah master stok opname ini saja</label>
                    <label class="d-block mt-2"><input type="radio" name="save_scope" value="linked"> Ubah juga barang cabang yang terhubung</label>
                    <fieldset id="stockMasterLinkedFields" class="mt-3" aria-label="Kolom untuk barang cabang" hidden disabled>
                        <p>Centang kolom yang ingin diterapkan ke semua cabang untuk barang/varian ini.</p>
                        <div class="d-flex flex-wrap gap-3">
                            <label><input type="checkbox" name="linked_fields[]" value="name" checked> Nama</label>
                            <label><input type="checkbox" name="linked_fields[]" value="variant"> Varian</label>
                            <label><input type="checkbox" name="linked_fields[]" value="category"> Kategori</label>
                            <label><input type="checkbox" name="linked_fields[]" value="unit_type"> Satuan</label>
                            <label><input type="checkbox" name="linked_fields[]" value="price"> Harga</label>
                        </div>
                        <small class="text-muted d-block mt-2">Penggantian satuan mempertahankan angka stok masing-masing cabang.</small>
                    </fieldset>
                </div><?php endif; ?>
                <button type="submit" class="btn-primary-custom">Simpan</button><?php if ($global): ?><a class="btn-secondary-custom" href="<?= $url() ?>">Batal</a><?php endif; ?>
            </form>
        </details>
        <details class="filter-card mb-3"><summary>Tambah Kategori Master</summary><form method="post" action="<?= $escape($action) ?>" class="filter-form mt-3"><?php $hidden('category'); ?><div class="form-group"><label for="masterNewCategory">Nama Kategori</label><input id="masterNewCategory" name="name" class="form-control" maxlength="255" required></div><button type="submit" class="btn-primary-custom">Tambah</button></form></details>
        <?php foreach ($data['groups'] as $categoryId => $group): ?>
        <section class="table-container stock-category-report" aria-labelledby="master-category-<?= (int)$categoryId ?>">
            <h3 id="master-category-<?= (int)$categoryId ?>"><?= $escape($group['name']) ?></h3>
            <div class="table-scroll"><table class="table-modern stock-master-table">
            <thead><tr><th>Nama</th><th>Varian</th><th>Satuan</th><th>Harga Acuan</th><th>Cabang Terhubung</th><th>Aksi</th></tr></thead>
            <?php foreach ($group['products'] as $product): ?><tbody class="stock-master-product-group">
            <?php foreach ($product['rows'] as $index => $row): ?><tr>
                <?php if ($index === 0): ?><th scope="rowgroup" rowspan="<?= count($product['rows']) ?>" class="stock-master-product"><?= $escape($product['name']) ?>
                    <?php if (count($product['rows']) > 1): ?><form method="post" action="<?= $escape($action) ?>" class="mt-2"><?php $hidden('provide_all'); ?><input type="hidden" name="master_id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="provide_scope" value="product"><button type="submit" class="btn btn-sm btn-primary">Tambah Semua Varian ke Cabang</button></form><?php endif; ?>
                </th><?php endif; ?>
                <td><?= $escape($row['variant'] !== '' ? $row['variant'] : '-') ?></td><td><?= $escape($row['unit_type']) ?></td><td><?= format_rupiah($row['price']) ?></td><td><?= (int)$row['linked_count'] ?></td>
                <td><div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-warning" href="<?= $url(['id' => $row['id']]) ?>">Edit</a><form method="post" action="<?= $escape($action) ?>"><?php $hidden('delete'); ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button type="submit" class="btn btn-sm btn-danger" <?= $row['linked_count'] ? 'disabled title="Masih terhubung dengan barang cabang"' : '' ?>>Hapus</button></form>
                    <form method="post" action="<?= $escape($action) ?>"><?php $hidden('provide_all'); ?><input type="hidden" name="master_id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="provide_scope" value="variant"><button type="submit" class="btn btn-sm btn-primary" title="Cabang yang sudah terhubung dilewati; barang baru memiliki stok awal 0.">Tambah ke Semua Cabang</button></form>
                </div></td>
            </tr><?php endforeach; ?></tbody><?php endforeach; ?>
        </table></div></section>
        <?php endforeach; if (!$data['groups']): ?><div class="filter-card">Belum ada barang master yang sesuai.</div><?php endif; ?>
    <?php else: ?>
        <div class="filter-card"><h3>Hubungkan Barang Cabang</h3><form method="post" action="<?= $escape($action) ?>" class="filter-form">
            <?php $hidden('link'); ?><input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>">
            <div class="form-group" style="flex:1"><label for="masterLocalItem">Barang Cabang</label><select id="masterLocalItem" name="local_id" class="form-control" required><option value="">Pilih barang cabang</option><?php foreach ($data['localItems'] as $row): ?><option value="<?= (int)$row['id'] ?>" <?= (int)$row['id'] === (int)($data['local']['id'] ?? 0) ? 'selected' : '' ?>><?= $escape($row['category_name'] . ' / ' . globalStockItemLabel($row) . ' (#' . $row['id'] . ')') ?></option><?php endforeach; ?></select></div>
            <div class="form-group" style="flex:1"><label for="masterLinkTarget">Master Stok Opname</label><select id="masterLinkTarget" name="master_id" class="form-control"><option value="0">Belum terhubung / lepaskan hubungan</option><?php foreach ($data['options'] as $row): ?><option value="<?= (int)$row['id'] ?>" <?= (int)$row['id'] === (int)($data['local']['global_stock_master_id'] ?? 0) ? 'selected' : '' ?>><?= $escape($row['category_name'] . ' / ' . globalStockItemLabel($row)) ?></option><?php endforeach; ?></select></div>
            <button type="submit" class="btn-primary-custom">Simpan Hubungan</button>
        </form></div>
        <details class="filter-card mb-3"><summary>Tambahkan Master Stok Opname ke Toko Ini</summary><form method="post" action="<?= $escape($action) ?>" class="filter-form mt-3">
            <?php $hidden('provide'); ?><input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>">
            <div class="form-group" style="flex:1"><label for="masterProvide">Master Stok Opname</label><select id="masterProvide" name="master_id" class="form-control" required><option value="">Pilih barang</option><?php foreach ($data['options'] as $row): ?><option value="<?= (int)$row['id'] ?>"><?= $escape(globalStockItemLabel($row)) ?></option><?php endforeach; ?></select></div><button type="submit" class="btn-primary-custom">Tambahkan ke Toko</button>
        </form><p class="text-muted mt-3 mb-0">Untuk barang yang belum ada di toko ini. Stok awal 0.</p></details>
        <?php foreach ($data['localGroups'] as $categoryId => $group): ?>
        <section class="table-container stock-category-report" aria-labelledby="local-stock-category-<?= (int)$categoryId ?>">
            <h3 id="local-stock-category-<?= (int)$categoryId ?>"><?= $escape($group['name']) ?></h3>
            <div class="table-scroll"><table class="table-modern stock-master-table"><thead><tr><th>Nama</th><th>Varian</th><th>Satuan</th><th>Master Stok Opname</th><th>Aksi</th></tr></thead>
        <?php foreach ($group['products'] as $product): ?><tbody class="stock-master-product-group">
        <?php foreach ($product['rows'] as $index => $row): ?><tr>
            <?php if ($index === 0): ?><th scope="rowgroup" rowspan="<?= count($product['rows']) ?>" class="stock-master-product"><?= $escape($product['name']) ?></th><?php endif; ?>
            <td><?= $escape($row['variant'] !== '' ? $row['variant'] : '-') ?> <small>#<?= (int)$row['id'] ?></small></td><td><?= $escape($row['unit_type']) ?></td><td><?= isset($byId[(int)$row['global_stock_master_id']]) ? $escape(globalStockItemLabel($byId[(int)$row['global_stock_master_id']])) : 'Belum terhubung' ?></td><td><a class="btn btn-sm btn-primary" href="<?= $url(['local_id' => $row['id'], 'category_id' => $byId[(int)$row['global_stock_master_id']]['category_id'] ?? $data['category']]) ?>">Atur Hubungan</a></td>
        </tr><?php endforeach; ?></tbody><?php endforeach; ?></table></div></section>
        <?php endforeach; if (!$data['localGroups']): ?><div class="filter-card">Tidak ada barang yang sesuai.</div><?php endif; ?>
        <script>
        (() => {
            const links = <?= json_encode(array_column($data['localItems'], 'global_stock_master_id', 'id'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS) ?>;
            const categories = <?= json_encode(array_column($data['items'], 'category_id', 'id'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS) ?>;
            document.getElementById('masterLocalItem').addEventListener('change', event => {
                const select = document.getElementById('masterLinkTarget');
                const master = links[event.target.value] || 0;
                select.value = String(master);
                if (master && !select.value && categories[master]) {
                    const url = new URL(location.href);
                    url.searchParams.set('local_id', event.target.value);
                    url.searchParams.set('category_id', categories[master]);
                    location.href = url.href;
                    return;
                }
                if (!select.value) select.value = '0';
            });
        })();
        </script>
    <?php endif; ?>
    <script>
    (() => {
        const fields = document.getElementById('stockMasterLinkedFields');
        if (fields) {
            const form = fields.closest('form');
            const updateScope = () => { const linked = form.elements.save_scope.value === 'linked'; fields.hidden = !linked; fields.disabled = !linked; };
            form.querySelectorAll('[name="save_scope"]').forEach(input => input.addEventListener('change', updateScope));
            updateScope();
        }
        document.querySelectorAll('form[method="post"]').forEach(form => form.addEventListener('submit', () => form.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = true; })));
    })();
    </script>
<?php endif; ?>
