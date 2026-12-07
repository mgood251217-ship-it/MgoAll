<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_logged_in'])) { header('Location: /login'); exit; }
$packageBufferLevel = ob_get_level();
ob_start();
try {
require_once __DIR__ . '/../functions/centerApi.php';
$isBundleTab = ($_GET['tab'] ?? '') === 'bundles';
if ($isBundleTab) {
    require_once __DIR__ . '/../controllers/BundleController.php';
    $bundlePageData = (new BundleController())->getData();
    $data = ['store_id' => $bundlePageData['store'], 'finishings' => []];
} else {
    require_once __DIR__ . '/../controllers/PackagePriceController.php';
    $data = (new PackagePriceController())->getData();
}
$_SESSION['package_price_csrf'] = $_SESSION['package_price_csrf'] ?? bin2hex(random_bytes(32));
header('Cache-Control: no-store');
$escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
$rupiah = function ($value) { return format_rupiah($value); };
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$packageModalStart = function ($id, $title, $formId, $action, $size = 'lg') use ($escape) { ?>
<div class="modal fade package-price-modal" id="<?= $id ?>" tabindex="-1" aria-labelledby="<?= $id ?>Title" aria-hidden="true">
    <div class="modal-dialog modal-<?= $size ?> modal-dialog-centered modal-dialog-scrollable">
        <form method="post" action="/action?action=<?= $action ?>" id="<?= $formId ?>" class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom" id="<?= $id ?>Title"><?= $escape($title) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body modal-body-custom">
<?php };
$packageModalEnd = function ($label, $danger = false) use ($escape) { ?>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="<?= $danger ? 'btn btn-danger' : 'btn-primary-custom' ?>"><?= $escape($label) ?></button>
            </div>
        </form>
    </div>
</div>
<?php }; ?>
<div class="page-header">
    <h2>Harga Paket</h2>
    <a class="btn-secondary-custom" href="/products?store_id=<?= (int)$data['store_id'] ?>">Kembali ke Produk</a>
</div>
<div class="mb-3 d-flex flex-wrap gap-2">
    <a class="<?= !$isBundleTab ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="/package-prices?store_id=<?= (int)$data['store_id'] ?>">Produk + Finishing</a>
    <a class="<?= $isBundleTab ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="/package-prices?tab=bundles&amp;store_id=<?= (int)$data['store_id'] ?>">Gabungan Produk</a>
</div>
<?php foreach (['swal_success' => 'success', 'swal_error' => 'danger'] as $key => $type): ?>
    <?php if (isset($_SESSION[$key])): ?><div class="alert alert-<?= $type ?>"><?= $escape($_SESSION[$key]) ?></div><?php unset($_SESSION[$key]); endif; ?>
<?php endforeach; ?>
<?php if ($isBundleTab) {
    require __DIR__ . '/product_bundles.php';
} else {
    $categories = [];
    foreach (array_merge($data['products'], $data['rules']) as $row) {
        if (!empty($row['category_id'])) $categories[(int)$row['category_id']] = $row['category'];
    }
    asort($categories);
    $category = (int)($_GET['category_id'] ?? 0);
    if (!isset($categories[$category])) $category = 0;
    $products = [];
    foreach ($data['products'] as $product) {
        $products[$product['product_id']] = [
            'id' => (int)$product['product_id'], 'name' => $product['name'], 'category' => (int)$product['category_id'],
            'supportsSize' => ProductFinishingPriceController::supportsDimensions($product),
            'requiresSize' => ProductFinishingPriceController::requiresDimensions($product),
        ];
    }
?>
<div class="filter-card">
    <form method="get" action="/package-prices" class="filter-form">
        <div class="form-group"><label for="package_store">Toko</label>
            <select id="package_store" name="store_id" class="form-control" onchange="this.form.category_id.value='';this.form.submit()">
                <?php foreach ($data['stores'] as $store): ?><option value="<?= (int)$store['store_id'] ?>" <?= (int)$store['store_id'] === $data['store_id'] ? 'selected' : '' ?>><?= $escape($store['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group"><label for="package_category">Kategori</label>
            <select id="package_category" name="category_id" class="form-control" onchange="this.form.submit()">
                <option value="">Semua kategori</option>
                <?php foreach ($categories as $id => $name): ?><option value="<?= $id ?>" <?= $id === $category ? 'selected' : '' ?>><?= $escape($name) ?></option><?php endforeach; ?>
            </select>
        </div>
    </form>
</div>
<?php if (!$data['ready']): ?>
    <div class="alert alert-warning">Jalankan migrasi tabel ke <code>product_package</code> terlebih dahulu.</div>
<?php elseif ($data['store_id']): ?>
    <div class="mb-3"><button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#packageModal" data-package-new>Tambah Paket</button></div>
    <div class="table-container"><div class="table-scroll"><table class="table-modern">
        <thead><tr><th>Kategori / Bahan</th><th>Finishing</th><th>Ukuran (m)</th><th>Harga Final / Set</th><th title="Jumlah baris order_items, bukan total quantity">Jumlah Item Order</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php $listed = 0; foreach ($data['rules'] as $rule): ?>
            <?php if ($category && (int)$rule['category_id'] !== $category) continue; $listed++; ?>
            <tr>
                <td><small class="text-muted"><?= $escape($rule['category'] ?? 'Tanpa kategori') ?></small><br><?= $escape($rule['product_name'] ?? 'Bahan tidak tersedia (#' . (int)$rule['product_id'] . ')') ?>
                    <?php if (!$rule['valid']): ?><br><small class="text-danger">Bahan / finishing perlu diperiksa.</small><?php endif; ?>
                </td>
                <td><?= $escape($rule['finishing_name'] ?? 'Finishing tidak tersedia (#' . (int)$rule['finishing_id'] . ')') ?></td>
                <td><?= $rule['requires_size'] ? (float)$rule['panjang'] . ' × ' . (float)$rule['lebar'] : 'Tanpa ukuran' ?></td>
                <td><?= $rupiah($rule['price']) ?></td>
                <td><?= (int)$rule['order_item_count'] ?></td>
                <td><div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#packageModal" data-package-id="<?= (int)$rule['id'] ?>">Ubah</button>
                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#deletePackageModal" data-package-delete="<?= (int)$rule['id'] ?>">Hapus</button>
                </div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$listed): ?><tr><td colspan="6" class="text-center">Belum ada paket<?= $category ? ' pada kategori ini' : ' untuk toko ini' ?>.</td></tr><?php endif; ?>
        </tbody>
    </table></div></div>

    <?php $packageModalStart('packageModal', 'Tambah Paket', 'packageForm', 'save_package_price'); ?>
        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['package_price_csrf']) ?>">
        <input type="hidden" name="store_id" value="<?= (int)$data['store_id'] ?>">
        <input type="hidden" name="command" value="add"><input type="hidden" name="id" value="0">
        <fieldset class="filter-form mb-3" id="packageProductPicker">
            <div class="form-group"><label for="packageModalCategory">Kategori</label>
                <select id="packageModalCategory" class="form-control" required>
                    <option value="">Pilih kategori</option>
                    <?php foreach ($categories as $id => $name): ?><option value="<?= $id ?>"><?= $escape($name) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label for="target_product">Bahan yang digunakan</label><select id="target_product" name="product_id" class="form-control" required></select></div>
        </fieldset>
        <p id="packageEditSummary" hidden></p>
        <div class="form-group mb-3"><label for="package_finishing">Finishing paket</label>
            <select id="package_finishing" name="finishing_id" class="form-control" required>
                <option value="">Pilih finishing</option>
                <?php foreach ($data['finishings'] as $finishing): ?><option value="<?= (int)$finishing['finishing_id'] ?>"><?= $escape($finishing['name']) ?> (#<?= (int)$finishing['finishing_id'] ?>)</option><?php endforeach; ?>
            </select>
            <small>Finishing boleh berbeda kategori; otomatis ditambahkan ke produk saat disimpan.</small>
        </div>
        <fieldset class="filter-form mb-3" id="packageDimensions" hidden disabled>
            <div class="form-group"><label for="package_panjang">Panjang (m)</label><input id="package_panjang" name="panjang" class="form-control" type="number" min="0.0001" max="999999.9999" step="0.0001"></div>
            <div class="form-group"><label for="package_lebar">Lebar (m)</label><input id="package_lebar" name="lebar" class="form-control" type="number" min="0.0001" max="999999.9999" step="0.0001"></div>
        </fieldset>
        <p id="packageDimensionHint" class="small" hidden></p>
        <div class="form-group"><label for="package_price">Harga final / set (Rp)</label><input id="package_price" name="price" class="form-control" type="number" min="0.01" max="9999999999999.99" step="0.01" required></div>
        <p class="small mt-3">Perubahan pengaturan tidak mengubah item dan harga pada nota lama.</p>
    <?php $packageModalEnd('Simpan Paket'); ?>

    <?php $packageModalStart('deletePackageModal', 'Hapus Paket', 'deletePackageForm', 'save_package_price'); ?>
        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['package_price_csrf']) ?>">
        <input type="hidden" name="store_id" value="<?= (int)$data['store_id'] ?>">
        <input type="hidden" name="command" value="delete"><input type="hidden" name="id" value="0">
        <p>Hapus paket <strong id="deletePackageName"></strong>?</p>
        <p class="small">Item dan harga pada nota lama tetap tersimpan.</p>
    <?php $packageModalEnd('Hapus Paket', true); ?>

    <script>
    (() => {
        const products = <?= json_encode($products, $jsonFlags) ?>;
        const rules = <?= json_encode(array_column($data['rules'], null, 'id'), $jsonFlags) ?>;
        const modal = document.getElementById('packageModal'), form = document.getElementById('packageForm');
        const picker = document.getElementById('packageProductPicker'), category = document.getElementById('packageModalCategory');
        const product = document.getElementById('target_product'), dimensions = document.getElementById('packageDimensions');
        const hint = document.getElementById('packageDimensionHint'), save = form.querySelector('[type="submit"]');
        const deleteModal = document.getElementById('deletePackageModal'), deleteForm = document.getElementById('deletePackageForm');
        document.querySelectorAll('.package-price-modal').forEach(element => document.body.append(element));
        const label = rule => (rule.product_name || 'Bahan #' + rule.product_id) + ' / ' + (rule.finishing_name || 'Finishing #' + rule.finishing_id)
            + (Number(rule.requires_size) ? ' / ' + Number(rule.panjang) + ' × ' + Number(rule.lebar) + ' m' : ' / Tanpa ukuran');
        function updateDimensions() {
            const item = products[product.value], supports = !picker.disabled && !!item?.supportsSize;
            dimensions.hidden = !supports; dimensions.disabled = !supports;
            dimensions.querySelectorAll('input').forEach(input => { input.required = supports && item.requiresSize; if (!supports) input.value = ''; });
            hint.hidden = picker.disabled || !item;
            hint.textContent = item?.requiresSize ? 'Ukuran wajib diisi untuk paket INDOOR / OUTDOOR.'
                : (supports ? 'Ukuran opsional. Meteran dan stok LASER A3 tetap dihitung per pcs.' : 'Paket LASER ini tidak memakai panjang × lebar.');
            save.disabled = !picker.disabled && !item;
        }
        function populateProducts() {
            const choices = Object.values(products).filter(item => item.category === Number(category.value));
            product.replaceChildren(new Option(!category.value ? 'Pilih kategori dahulu' : (choices.length ? 'Pilih bahan' : 'Belum ada bahan yang sesuai'), ''));
            choices.forEach(item => product.add(new Option(item.name, item.id)));
            product.disabled = !choices.length; updateDimensions();
        }
        modal.addEventListener('show.bs.modal', event => {
            const trigger = event.relatedTarget, adding = trigger?.hasAttribute('data-package-new'), rule = rules[trigger?.dataset.packageId];
            if (!adding && !rule) { event.preventDefault(); return; }
            form.reset(); delete form.dataset.busy;
            form.elements.command.value = adding ? 'add' : 'update'; form.elements.id.value = rule?.id || 0;
            picker.hidden = !adding; picker.disabled = !adding;
            category.value = String(adding ? (<?= $category ?> || '') : (products[rule.product_id]?.category || ''));
            populateProducts();
            document.getElementById('packageModalTitle').textContent = adding ? 'Tambah Paket' : 'Ubah Paket';
            const summary = document.getElementById('packageEditSummary'); summary.hidden = adding; summary.textContent = rule ? label(rule) : '';
            form.elements.finishing_id.value = adding ? '' : String(rule.finishing_id);
            if (!form.elements.finishing_id.value) form.elements.finishing_id.value = '';
            form.elements.price.value = rule?.price ?? '';
        });
        category.addEventListener('change', populateProducts); product.addEventListener('change', updateDimensions);
        deleteModal.addEventListener('show.bs.modal', event => {
            const rule = rules[event.relatedTarget?.dataset.packageDelete];
            if (!rule) { event.preventDefault(); return; }
            deleteForm.reset(); delete deleteForm.dataset.busy;
            deleteForm.querySelector('[type="submit"]').disabled = false; deleteForm.elements.id.value = rule.id;
            document.getElementById('deletePackageName').textContent = label(rule);
        });
        [form, deleteForm].forEach(element => element.addEventListener('submit', event => {
            if (element.dataset.busy || (element === form && save.disabled) || !element.reportValidity()) { event.preventDefault(); return; }
            element.dataset.busy = '1'; element.querySelector('[type="submit"]').disabled = true;
        }));
    })();
    </script>
<?php endif; ?>
<?php
}
$packageHtml = ob_get_clean();
echo $packageHtml;
} catch (Throwable $e) {
    if ($e instanceof CenterApiException) throw $e;
    while (ob_get_level() > $packageBufferLevel) ob_end_clean();
    $reference = 'paket-' . ((int)$e->getCode() ?: 'load');
    error_log('Harga paket [' . $reference . ']: ' . $e);
    $message = $e instanceof InvalidArgumentException ? $e->getMessage() : 'Halaman harga paket belum dapat dimuat. Periksa kelengkapan file dan skema database.';
    if ((int)$e->getCode() === 1267) $message = 'Collation kolom database belum seragam. Periksa collation tabel yang digunakan paket gabungan.';
    echo '<div class="page-header"><h2>Harga Paket</h2></div><div class="alert alert-danger" role="alert">'
        . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . ' Kode: ' . $reference . '.</div>';
}
?>
