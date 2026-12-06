<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_logged_in'])) { header('Location: /login'); exit; }
require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../controllers/PriceTierController.php';
$data = (new PriceTierController($koneksi))->getData();
$_SESSION['price_tier_csrf'] = $_SESSION['price_tier_csrf'] ?? bin2hex(random_bytes(32));
header('Cache-Control: no-store');
$escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
$number = function ($value) { return rtrim(rtrim(number_format((float)$value, 4, '.', ''), '0'), '.'); };
$catalog = [];
foreach ($data['products'] as $product) {
    $id = (int)$product['product_id'];
    $measure = ProductPriceTierController::measure($product);
    $unsupported = '';
    if (!$measure) {
        if (in_array(strtoupper(trim($product['category'])), ['DTF', 'DTF UV'], true)) {
            $unsupported = 'DTF/DTF UV memakai perhitungan khusus. Harga bertingkat untuk perhitungan ini belum tersedia.';
        } elseif (ProductPriceTierController::usesTime($product)) {
            $unsupported = 'Harga bertingkat berdasarkan waktu belum tersedia.';
        } else {
            $unsupported = 'Harga bertingkat tersedia untuk PCS, M/M2, dan CM/CM2.';
        }
    }
    $catalog[$id] = [
        'id' => $id, 'name' => $product['name'], 'category' => (int)$product['category_id'], 'price' => $product['price'],
        'measure' => $measure, 'unit' => ProductPriceTierController::unitLabel($measure ?? 'pcs'),
        'variants' => $data['variantsByProduct'][$id] ?? [], 'unsupported' => $unsupported,
        'promotion' => isset($data['promotions'][$id]) && ProductPromotion::eligible($product),
        'tracksStock' => tracksStock($product), 'minimum' => ProductPriceTierController::minimumAmount($product),
    ];
}
$rules = [];
foreach ($data['groups'] as $key => $rows) {
    $rules[$key] = array_map(function ($row) {
        return ['quantity_above' => $row['quantity_above'], 'price' => $row['price']];
    }, $rows);
}
?>
<div class="page-header">
    <h2>Harga Bertingkat</h2>
    <a class="btn-secondary-custom" href="/products?store_id=<?= (int)$data['store'] ?>&amp;category_id=<?= (int)$data['category'] ?>">Kembali ke Produk</a>
</div>
<?php foreach (['swal_success' => 'success', 'swal_error' => 'danger'] as $key => $type): ?>
    <?php if (isset($_SESSION[$key])): ?><div class="alert alert-<?= $type ?>"><?= $escape($_SESSION[$key]) ?></div><?php unset($_SESSION[$key]); endif; ?>
<?php endforeach; ?>
<div class="filter-card">
    <form method="get" action="/price-tiers" class="filter-form">
        <div class="form-group"><label for="tier_store">Toko</label>
            <select name="store_id" id="tier_store" class="form-control" onchange="this.form.category_id.value='';this.form.submit()">
                <?php foreach ($data['stores'] as $store): ?><option value="<?= (int)$store['store_id'] ?>" <?= (int)$store['store_id'] === $data['store'] ? 'selected' : '' ?>><?= $escape($store['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group"><label for="tier_category">Kategori</label>
            <select name="category_id" id="tier_category" class="form-control" onchange="this.form.submit()">
                <option value="">Semua kategori</option>
                <?php foreach ($data['categories'] as $category): ?><option value="<?= (int)$category['category_id'] ?>" <?= (int)$category['category_id'] === $data['category'] ? 'selected' : '' ?>><?= $escape($category['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
    </form>
</div>
<?php if (!$data['ready']): ?>
    <div class="alert alert-warning">Jalankan SQL <code>center/utils/product_price_tiers.sql</code> terlebih dahulu.</div>
<?php else: ?>
    <div class="mb-3"><button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#priceTierModal" data-tier-new>Tambah Harga Bertingkat</button></div>
    <div class="table-container"><div class="table-scroll"><table class="table-modern">
        <thead><tr><th>Kategori / Produk</th><th>Varian</th><th>Harga Bertingkat</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php $listed = 0; foreach ($data['groups'] as $group): ?>
            <?php
            $row = $group[0];
            if ($data['category'] && (int)$row['category_id'] !== $data['category']) continue;
            $listed++; $id = (int)$row['product_id']; $variantId = (int)$row['product_variant_id'];
            $name = $row['product_name'] ?? 'Produk tidak tersedia (#' . $id . ')';
            $label = $variantId ? strtoupper($row['variant_label']) : 'Tanpa varian';
            $unit = $catalog[$id]['unit'] ?? ProductPriceTierController::unitLabel(strtolower($row['unit_type'] ?? ''));
            ?>
            <tr>
                <td><small class="text-muted"><?= $escape($row['category'] ?? 'Tanpa kategori') ?></small><br><?= $escape($name) ?></td>
                <td><?= $escape($label) ?></td>
                <td><?php foreach ($group as $tier): ?><div>Lebih dari <?= $number($tier['quantity_above']) ?> <?= $escape($unit) ?>: <strong><?= format_rupiah($tier['price']) ?></strong></div><?php endforeach; ?></td>
                <td><div class="d-flex flex-wrap gap-2">
                    <?php if (isset($catalog[$id])): ?><button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#priceTierModal" data-tier-product="<?= $id ?>" data-tier-variant="<?= $variantId ?>">Ubah</button><?php endif; ?>
                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#deletePriceTierModal" data-delete-product="<?= $id ?>" data-delete-variant="<?= $variantId ?>" data-delete-name="<?= $escape($name . ' / ' . $label) ?>">Hapus</button>
                </div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$listed): ?><tr><td colspan="4" class="text-center">Belum ada harga bertingkat<?= $data['category'] ? ' pada kategori ini' : ' di toko ini' ?>.</td></tr><?php endif; ?>
        </tbody>
    </table></div></div>

    <div class="modal fade price-tier-modal" id="priceTierModal" tabindex="-1" aria-labelledby="priceTierModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <form method="post" action="/action?action=save_price_tiers" id="tierForm" class="modal-content modal-content-custom">
                <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['price_tier_csrf']) ?>">
                <input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>">
                <input type="hidden" name="command" value="save">
                <div class="modal-header modal-header-custom">
                    <h5 class="modal-title-custom" id="priceTierModalTitle">Atur Harga Bertingkat</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body modal-body-custom">
                    <div class="filter-form mb-3" id="tierProductPicker">
                        <div class="form-group"><label for="tierModalCategory">Kategori</label>
                            <select name="category_id" id="tierModalCategory" class="form-control" required>
                                <option value="">Pilih kategori</option>
                                <?php foreach ($data['categories'] as $category): ?><option value="<?= (int)$category['category_id'] ?>"><?= $escape($category['name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label for="tierProduct">Produk</label><select name="product_id" id="tierProduct" class="form-control" required></select></div>
                    </div>
                    <p><strong id="tierProductName"></strong></p>
                    <div class="form-group mb-3" id="tierVariantGroup" hidden>
                        <label for="tierVariant">Varian</label>
                        <select name="product_variant_id" id="tierVariant" class="form-control"></select>
                    </div>
                    <div class="alert alert-warning" id="tierUnavailable" hidden></div>
                    <div id="tierEditor">
                        <p>Harga dasar normal: <strong id="tierBasePrice"></strong>.</p>
                        <div class="alert alert-info" id="tierPromotion" hidden>Promo beli gratis sedang berlaku. Harga bertingkat digunakan setelah promo dihapus.</div>
                        <p class="small" id="tierQuantityNote"></p>
                        <div class="table-scroll"><table class="table-modern">
                            <thead><tr><th>Jumlah lebih dari (<span data-tier-unit></span>)</th><th>Harga dasar / <span data-tier-unit></span> (Rp)</th><th>Aksi</th></tr></thead>
                            <tbody id="tierRows"></tbody>
                        </table></div>
                        <button type="button" class="btn-secondary-custom mt-3" id="addTier">Tambah Tingkat</button>
                        <details class="mt-3 small">
                            <summary>Cara perhitungan</summary>
                            <p class="mt-2">Batas harus dilewati. Tingkat tertinggi yang terpenuhi berlaku untuk seluruh jumlah. Harga menggantikan harga dasar; biaya finishing tetap ditambahkan. Harga paket dan konversi print laser mengikuti pengaturannya masing-masing.</p>
                            <p id="tierStockNote" hidden>Stok produk tidak dibatasi dan tidak dikurangi.</p>
                            <p id="tierMinimumNote" hidden>Minimum tagihan item PRINT UV tetap Rp7.500.</p>
                            <p>Perubahan berlaku untuk nota baru. Nota yang sudah tersimpan tetap memakai aturan sebelumnya.</p>
                        </details>
                    </div>
                </div>
                <div class="modal-footer modal-footer-custom">
                    <button type="button" class="btn btn-danger me-auto" id="deleteTier" data-bs-toggle="modal" data-bs-target="#deletePriceTierModal" hidden>Hapus Tingkatan</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn-primary-custom" id="saveTier">Simpan Harga Bertingkat</button>
                </div>
            </form>
        </div>
    </div>
    <div class="modal fade price-tier-modal" id="deletePriceTierModal" tabindex="-1" aria-labelledby="deletePriceTierModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="/action?action=save_price_tiers" id="deleteTierForm" class="modal-content modal-content-custom">
                <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['price_tier_csrf']) ?>">
                <input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>">
                <input type="hidden" name="category_id" value="<?= (int)$data['category'] ?>">
                <input type="hidden" name="product_id" value="0">
                <input type="hidden" name="product_variant_id" value="0">
                <input type="hidden" name="command" value="delete">
                <div class="modal-header modal-header-custom">
                    <h5 class="modal-title-custom" id="deletePriceTierModalTitle">Hapus Harga Bertingkat</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body modal-body-custom"><p>Hapus seluruh tingkatan untuk <strong id="deleteTierName"></strong>?</p><p class="small">Aturan pada nota yang sudah tersimpan tetap dipertahankan.</p></div>
                <div class="modal-footer modal-footer-custom">
                    <button type="button" class="btn btn-secondary" id="cancelDeleteTier" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger">Hapus Tingkatan</button>
                </div>
            </form>
        </div>
    </div>
    <template id="tierRowTemplate">
        <tr><td><input class="form-control" type="number" name="quantity_above[]" min="0" max="999999999999.9999" aria-label="Jumlah lebih dari" required></td>
            <td><input class="form-control" type="number" name="price[]" min="0.01" max="9999999999999.99" step="0.01" aria-label="Harga tingkat" required></td>
            <td><button type="button" class="btn btn-sm btn-danger" data-remove-tier>Hapus baris</button></td></tr>
    </template>
    <script>
    (() => {
        const products = <?= json_encode($catalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const rules = <?= json_encode($rules, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const variantReady = <?= json_encode($data['variantReady']) ?>;
        const modal = document.getElementById('priceTierModal'), form = document.getElementById('tierForm');
        const variantSelect = document.getElementById('tierVariant'), rows = document.getElementById('tierRows');
        const categorySelect = document.getElementById('tierModalCategory'), productSelect = document.getElementById('tierProduct');
        const save = document.getElementById('saveTier'), remove = document.getElementById('deleteTier');
        const deleteModal = document.getElementById('deletePriceTierModal'), deleteForm = document.getElementById('deleteTierForm');
        const money = new Intl.NumberFormat('id-ID', {style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 2});
        let product;
        document.querySelectorAll('.price-tier-modal').forEach(element => document.body.append(element));

        function addRow(rule = {}) {
            const row = document.getElementById('tierRowTemplate').content.firstElementChild.cloneNode(true);
            row.querySelector('[name="quantity_above[]"]').step = product.measure === 'pcs' ? '1' : '0.0001';
            row.querySelector('[name="quantity_above[]"]').value = rule.quantity_above ?? '';
            row.querySelector('[name="price[]"]').value = rule.price ?? '';
            rows.append(row);
            return row;
        }

        function showVariant() {
            const id = Number(variantSelect.value), variant = product.variants.find(item => item.id === id);
            const unavailable = product.unsupported || (id && !variant ? 'Varian tidak tersedia pada produk ini.' : '')
                || (id && !variantReady ? 'Jalankan SQL product_variant_price_tiers.sql untuk mengatur harga per varian.' : '');
            const alert = document.getElementById('tierUnavailable');
            alert.textContent = unavailable; alert.hidden = !unavailable;
            document.getElementById('tierEditor').hidden = !!unavailable;
            rows.replaceChildren();
            const savedRules = rules[product.id + ':' + id] || [];
            if (!unavailable) (savedRules.length ? savedRules : [{}]).forEach(addRow);
            save.disabled = !!unavailable; delete form.dataset.busy;
            remove.hidden = !savedRules.length;
            document.getElementById('tierBasePrice').textContent = money.format(variant?.price ?? product.price) + '/' + product.unit;
            document.querySelectorAll('[data-tier-unit]').forEach(label => { label.textContent = product.unit; });
            document.getElementById('tierQuantityNote').textContent = 'Jumlah dikumpulkan per ' + (id ? 'varian' : 'produk tanpa varian') + ' dalam satu nota; antar varian tidak digabung. '
                + (product.measure === 'pcs' ? 'Batas 10 berarti mulai 11 pcs.' : 'Luas = panjang × lebar × jumlah. Batas 500 berarti lebih dari 500 ' + product.unit + '.');
            document.getElementById('tierPromotion').hidden = !product.promotion;
            document.getElementById('tierStockNote').hidden = product.tracksStock;
            document.getElementById('tierMinimumNote').hidden = !product.minimum;
        }

        function populateProducts(category) {
            const choices = Object.values(products).filter(item => item.category === Number(category));
            productSelect.replaceChildren(new Option(!category ? 'Pilih kategori dahulu' : (choices.length ? 'Pilih produk' : 'Belum ada produk'), ''));
            choices.forEach(item => productSelect.add(new Option(item.name, item.id)));
            productSelect.disabled = !choices.length;
        }

        function showProduct(id, variantId = null) {
            product = products[id];
            delete form.dataset.busy;
            if (!product) {
                rows.replaceChildren(); variantSelect.replaceChildren(new Option('Harga produk', '0'));
                document.getElementById('tierProductName').textContent = '';
                document.getElementById('tierVariantGroup').hidden = true;
                document.getElementById('tierUnavailable').hidden = true;
                document.getElementById('tierEditor').hidden = true;
                remove.hidden = true; save.disabled = true;
                return;
            }
            productSelect.value = String(product.id);
            document.getElementById('tierProductName').textContent = product.name;
            variantSelect.replaceChildren(new Option(product.variants.length ? 'Tanpa varian (harga produk)' : 'Harga produk', '0'));
            product.variants.forEach(variant => variantSelect.add(new Option(variant.label.toUpperCase(), variant.id)));
            variantId = Number(variantId ?? product.variants[0]?.id ?? 0);
            if (variantId && !product.variants.some(item => item.id === variantId)) variantSelect.add(new Option('Varian tidak tersedia', variantId));
            variantSelect.value = String(variantId);
            document.getElementById('tierVariantGroup').hidden = !product.variants.length && !variantId;
            showVariant();
        }

        modal.addEventListener('show.bs.modal', event => {
            const trigger = event.relatedTarget;
            if (!trigger?.hasAttribute('data-tier-new') && !trigger?.dataset.tierProduct) return;
            const adding = trigger.hasAttribute('data-tier-new'), item = products[trigger.dataset.tierProduct];
            if (!adding && !item) { event.preventDefault(); return; }
            form.reset(); form.querySelector('details').open = false;
            document.getElementById('tierProductPicker').hidden = !adding;
            document.getElementById('priceTierModalTitle').textContent = adding ? 'Tambah Harga Bertingkat' : 'Ubah Harga Bertingkat';
            categorySelect.value = String(adding ? (<?= (int)$data['category'] ?> || '') : item.category);
            populateProducts(categorySelect.value);
            showProduct(adding ? 0 : item.id, trigger.dataset.tierVariant);
        });
        categorySelect.addEventListener('change', () => { populateProducts(categorySelect.value); showProduct(0); });
        productSelect.addEventListener('change', () => showProduct(productSelect.value));
        variantSelect.addEventListener('change', showVariant);
        document.getElementById('addTier').addEventListener('click', () => addRow().querySelector('input').focus());
        rows.addEventListener('click', event => { if (event.target.closest('[data-remove-tier]')) event.target.closest('tr').remove(); });
        deleteModal.addEventListener('show.bs.modal', event => {
            const trigger = event.relatedTarget, fromEditor = trigger === remove;
            const id = fromEditor ? product.id : trigger?.dataset.deleteProduct;
            if (!id) { event.preventDefault(); return; }
            deleteForm.reset(); delete deleteForm.dataset.busy;
            deleteForm.querySelector('[type="submit"]').disabled = false;
            deleteForm.elements.product_id.value = id;
            deleteForm.elements.product_variant_id.value = fromEditor ? variantSelect.value : trigger.dataset.deleteVariant;
            deleteForm.elements.category_id.value = products[id]?.category ?? <?= (int)$data['category'] ?>;
            document.getElementById('deleteTierName').textContent = fromEditor
                ? product.name + (Number(variantSelect.value) ? ' / ' + variantSelect.selectedOptions[0].text : ' (tanpa varian)')
                : trigger.dataset.deleteName;
            const cancel = document.getElementById('cancelDeleteTier');
            ['data-bs-toggle', 'data-bs-target', 'data-bs-dismiss'].forEach(name => cancel.removeAttribute(name));
            if (fromEditor) { cancel.setAttribute('data-bs-toggle', 'modal'); cancel.setAttribute('data-bs-target', '#priceTierModal'); }
            else cancel.setAttribute('data-bs-dismiss', 'modal');
        });
        [form, deleteForm].forEach(element => element.addEventListener('submit', event => {
            if (element.dataset.busy || (element === form && save.disabled) || !element.reportValidity()) { event.preventDefault(); return; }
            element.dataset.busy = '1'; element.querySelector('[type="submit"]').disabled = true;
        }));
        if (products[<?= (int)$data['selected'] ?>]) {
            const trigger = document.createElement('button');
            trigger.dataset.tierProduct = <?= json_encode((string)$data['selected']) ?>;
            trigger.dataset.tierVariant = <?= json_encode((string)$data['variantId']) ?>;
            bootstrap.Modal.getOrCreateInstance(modal).show(trigger);
        }
    })();
    </script>
<?php endif; ?>
