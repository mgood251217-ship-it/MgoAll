<?php
require_once __DIR__ . '/../controllers/BundleController.php';

$bundleData = $bundlePageData ?? (new BundleController($koneksi))->getData();
$canBundle = (new AdministratorAccessController($koneksi))->can('save_product_bundle');
$_SESSION['product_bundle_csrf'] = $_SESSION['product_bundle_csrf'] ?? bin2hex(random_bytes(32));
$editing = null;
foreach ($bundleData['bundles'] as $bundle) {
    if ((int) $bundle['product_id'] === (int) ($_GET['product_id'] ?? 0)) {
        $editing = $bundle;
    }
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<div class="filter-card">
    <form method="get" action="/package-prices" class="filter-form">
        <input type="hidden" name="tab" value="bundles">
        <div class="form-group">
            <label for="bundleStore">Toko</label>
            <select id="bundleStore" name="store_id" class="form-control" onchange="this.form.submit()">
                <?php foreach ($bundleData['stores'] as $store): ?>
                    <option value="<?= (int) $store['store_id'] ?>" <?= (int) $store['store_id'] === $bundleData['store'] ? 'selected' : '' ?>>
                        <?= $escape($store['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>

<?php foreach ($bundleData['warnings'] as $warning): ?>
    <div class="alert alert-warning"><?= $escape($warning) ?></div>
<?php endforeach; ?>

<?php if (!$bundleData['ready']): ?>
    <div class="alert alert-warning">Pengaturan paket gabungan belum tersedia.</div>
<?php elseif ($bundleData['store']): ?>
    <?php if ($canBundle): ?>
        <div class="mb-3"><button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#bundleModal" data-bundle-new>Tambah Paket Gabungan</button></div>
        <?php $packageModalStart('bundleModal', 'Tambah Paket Gabungan', 'bundleForm', 'save_product_bundle', 'xl'); ?>
                <input type="hidden" name="csrf" value="<?= $escape($_SESSION['product_bundle_csrf']) ?>">
                <input type="hidden" name="store_id" value="<?= $bundleData['store'] ?>">
                <div class="filter-form">
                    <div class="form-group">
                        <label for="bundleProduct">Produk paket</label>
                        <select id="bundleProduct" name="product_id" class="form-control" required>
                            <option value="">Pilih produk paket</option>
                            <?php foreach ($bundleData['products'] as $product): ?>
                                <?php if ((!in_array($product['unit_type'], ['PCS', '~'], true) || tracksStock($product)) || strtoupper(trim($product['category'])) !== 'PELENGKAP') continue; ?>
                                <option value="<?= (int) $product['product_id'] ?>">
                                    #<?= (int) $product['product_id'] ?> <?= $escape($product['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="bundlePrice">Harga paket (Rp)</label>
                        <input id="bundlePrice" name="price" type="number" min="0.01" max="9999999999999.99" step="0.01"
                               class="form-control" required>
                    </div>
                </div>
                <div class="table-scroll">
                    <table class="table-modern bundle-editor-table">
                        <thead>
                            <tr><th>Produk</th><th>Varian</th><th>Konversi print laser</th><th>Ukuran (opsional)</th><th>Jumlah</th><th></th></tr>
                        </thead>
                        <tbody id="bundleRows"></tbody>
                    </table>
                </div>
                <div class="mt-3">
                    <button type="button" class="btn-secondary-custom" id="addBundleRow">Tambah Isi</button>
                </div>
        <?php $packageModalEnd('Simpan Paket'); ?>
    <?php endif; ?>

    <div class="table-container"><div class="table-scroll">
        <table class="table-modern">
            <thead><tr><th>Paket</th><th>Harga</th><th>Isi</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php if (!$bundleData['bundles']): ?>
                    <tr><td colspan="4">Belum ada paket gabungan.</td></tr>
                <?php endif; ?>
                <?php foreach ($bundleData['bundles'] as $bundle): ?>
                    <tr>
                        <td><?= $escape($bundle['name'] ?? 'Produk tidak tersedia') ?></td>
                        <td><?= $rupiah($bundle['price']) ?></td>
                        <td>
                            <?php foreach ($bundle['display_items'] as $item): ?>
                                <div><?= (int) $item['quantity'] ?> x <?= $escape($item['label']) ?></div>
                            <?php endforeach; ?>
                            <?php if (isset($bundle['error'])): ?>
                                <div class="text-danger"><?= $escape($bundle['error']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($canBundle): ?>
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#bundleModal" data-bundle-product="<?= (int)$bundle['product_id'] ?>">Ubah</button>
                                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#deleteBundleModal" data-bundle-delete="<?= (int)$bundle['id'] ?>">Hapus</button>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>

    <?php if ($canBundle): ?>
        <?php $packageModalStart('deleteBundleModal', 'Hapus Paket Gabungan', 'deleteBundleForm', 'delete_product_bundle'); ?>
            <input type="hidden" name="csrf" value="<?= $escape($_SESSION['product_bundle_csrf']) ?>">
            <input type="hidden" name="store_id" value="<?= (int)$bundleData['store'] ?>">
            <input type="hidden" name="bundle_id" value="0">
            <p>Hapus pengaturan paket <strong id="deleteBundleName"></strong>?</p>
            <p class="small">Produk, stok, dan nota lama tetap tersimpan.</p>
        <?php $packageModalEnd('Hapus Paket', true); ?>
    <?php endif; ?>

    <script>
    (() => {
        const products = <?= json_encode($bundleData['products'], $jsonFlags) ?>;
        const variants = <?= json_encode($bundleData['variants'], $jsonFlags) ?>;
        const rules = <?= json_encode($bundleData['rules'], $jsonFlags) ?>;
        const bundles = <?= json_encode(array_column($bundleData['bundles'], null, 'product_id'), $jsonFlags) ?>;
        const rows = document.getElementById('bundleRows');
        if (!rows) return;
        const modal = document.getElementById('bundleModal'), form = document.getElementById('bundleForm');
        const parent = document.getElementById('bundleProduct'), add = document.getElementById('addBundleRow');
        const deleteModal = document.getElementById('deleteBundleModal'), deleteForm = document.getElementById('deleteBundleForm');
        document.querySelectorAll('.package-price-modal').forEach(element => document.body.append(element));
        let serial = 0;
        const updateButtons = () => {
            add.disabled = rows.children.length >= 30;
            rows.querySelectorAll('[data-remove-bundle-row]').forEach(button => { button.disabled = rows.children.length <= 2; });
        };

        const addRow = (value = {}) => {
            if (rows.children.length >= 30) return;
            const index = serial++;
            const row = document.createElement('tr');
            const field = (tag, key) => {
                const cell = document.createElement('td');
                cell.dataset.label = {product_id: 'Produk', product_variant_id: 'Varian', laser_conversion_id: 'Konversi print laser', size: 'Ukuran (opsional)', quantity: 'Jumlah'}[key];
                const element = document.createElement(tag);
                element.className = 'form-control';
                element.name = `items[${index}][${key}]`;
                cell.appendChild(element);
                row.appendChild(cell);
                return element;
            };
            const product = field('select', 'product_id');
            const variant = field('select', 'product_variant_id');
            const laser = field('select', 'laser_conversion_id');
            const size = field('input', 'size');
            const quantity = field('input', 'quantity');
            product.required = true;
            size.maxLength = 80;
            quantity.type = 'number';
            quantity.min = '1';
            quantity.max = '10000';
            quantity.step = '1';
            quantity.required = true;
            quantity.value = value.quantity || 1;
            product.add(new Option('Pilih produk isi', ''));
            products.forEach(item => product.add(new Option(`${item.category} - ${item.name}`, item.product_id)));

            const refresh = () => {
                const productId = Number(product.value);
                const productVariants = variants.filter(item => Number(item.product_id) === productId);
                const productRules = rules.filter(item => Number(item.product_id) === productId);
                variant.replaceChildren(new Option(productVariants.length ? 'Pilih varian' : 'Tanpa varian', ''));
                productVariants.forEach(item => variant.add(new Option(item.label, item.id)));
                variant.required = Boolean(productVariants.length);
                laser.replaceChildren(new Option(productRules.length ? 'Pilih konversi' : 'Tanpa konversi', ''));
                productRules.forEach(item => {
                    const label = [item.laser_name, item.size, item.finishing_names].filter(Boolean).join(' / ');
                    laser.add(new Option(label, item.id));
                });
                laser.required = Boolean(productRules.length);
                if (productVariants.length === 1) variant.value = String(productVariants[0].id);
                if (productRules.length === 1) laser.value = String(productRules[0].id);
                size.disabled = Boolean(productRules.length);
            };

            product.value = String(value.product_id || '');
            refresh();
            if (value.product_variant_id) variant.value = String(value.product_variant_id);
            if (value.laser_conversion_id) laser.value = String(value.laser_conversion_id);
            size.value = value.size || '';
            product.addEventListener('change', () => { size.value = ''; refresh(); });

            const cell = document.createElement('td');
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-danger';
            remove.dataset.removeBundleRow = '';
            remove.textContent = 'Hapus';
            remove.addEventListener('click', () => {
                if (rows.children.length > 2) { row.remove(); updateButtons(); }
            });
            cell.appendChild(remove);
            row.appendChild(cell);
            rows.appendChild(row);
            updateButtons();
        };

        function loadParent(bundle = bundles[parent.value]) {
            document.getElementById('bundlePrice').value = bundle?.price ?? '';
            document.getElementById('bundleModalTitle').textContent = bundle ? 'Ubah Paket Gabungan' : 'Tambah Paket Gabungan';
            rows.replaceChildren(); serial = 0;
            (bundle?.items?.length ? bundle.items : [[], []]).forEach(addRow);
            while (rows.children.length < 2) addRow();
        }
        modal.addEventListener('show.bs.modal', event => {
            const trigger = event.relatedTarget, adding = trigger?.hasAttribute('data-bundle-new');
            const bundle = bundles[trigger?.dataset.bundleProduct];
            if (!adding && !bundle) { event.preventDefault(); return; }
            form.reset(); delete form.dataset.busy; form.querySelector('[type="submit"]').disabled = false;
            parent.value = adding ? '' : String(bundle.product_id);
            loadParent(adding ? null : bundle);
        });
        parent.addEventListener('change', () => loadParent());
        add.addEventListener('click', () => addRow());
        deleteModal.addEventListener('show.bs.modal', event => {
            const bundle = Object.values(bundles).find(item => Number(item.id) === Number(event.relatedTarget?.dataset.bundleDelete));
            if (!bundle) { event.preventDefault(); return; }
            deleteForm.reset(); delete deleteForm.dataset.busy; deleteForm.querySelector('[type="submit"]').disabled = false;
            deleteForm.elements.bundle_id.value = bundle.id;
            document.getElementById('deleteBundleName').textContent = bundle.name || 'Produk #' + bundle.product_id;
        });
        [form, deleteForm].forEach(element => element.addEventListener('submit', event => {
            if (element.dataset.busy || !element.reportValidity()) { event.preventDefault(); return; }
            element.dataset.busy = '1'; element.querySelector('[type="submit"]').disabled = true;
        }));
        if (bundles[<?= (int)($editing['product_id'] ?? 0) ?>]) {
            const trigger = document.createElement('button'); trigger.dataset.bundleProduct = <?= json_encode((string)($editing['product_id'] ?? 0)) ?>;
            bootstrap.Modal.getOrCreateInstance(modal).show(trigger);
        }
    })();
    </script>
<?php endif; ?>
