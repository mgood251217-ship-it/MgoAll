<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_logged_in'])) { header('Location: /login'); exit; }
require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../controllers/PromotionController.php';
$data = (new PromotionController($koneksi))->getData();
$_SESSION['promotion_csrf'] = $_SESSION['promotion_csrf'] ?? bin2hex(random_bytes(32));
header('Cache-Control: no-store');
$escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
$catalog = [];
foreach ($data['products'] as $product) {
    $catalog[$product['product_id']] = [
        'id' => (int)$product['product_id'], 'name' => $product['name'],
        'category' => (int)$product['category_id'], 'eligible' => ProductPromotion::eligible($product),
    ];
}
$rules = [];
foreach ($data['rules'] as $rule) {
    $rules[$rule['product_id']] = ['buy' => (int)$rule['buy_quantity'], 'free' => (int)$rule['free_quantity']];
}
$modalStart = function ($id, $title, $formId, $command) use ($data, $escape) { ?>
<div class="modal fade promotion-modal" id="<?= $id ?>" tabindex="-1" aria-labelledby="<?= $id ?>Title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="post" action="/action?action=save_promotion" id="<?= $formId ?>" class="modal-content modal-content-custom">
            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['promotion_csrf']) ?>">
            <input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>">
            <input type="hidden" name="command" value="<?= $command ?>">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom" id="<?= $id ?>Title"><?= $escape($title) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body modal-body-custom">
<?php };
$modalEnd = function ($label, $danger = false) use ($escape) { ?>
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
    <h2>Promo Beli Gratis</h2>
    <a class="btn-secondary-custom" href="/products?store_id=<?= (int)$data['store'] ?>&amp;category_id=<?= (int)$data['category'] ?>">Kembali ke Produk</a>
</div>
<?php foreach (['swal_success' => 'success', 'swal_error' => 'danger'] as $key => $type): ?>
    <?php if (isset($_SESSION[$key])): ?><div class="alert alert-<?= $type ?>"><?= $escape($_SESSION[$key]) ?></div><?php unset($_SESSION[$key]); endif; ?>
<?php endforeach; ?>
<div class="filter-card">
    <form method="get" action="/promotions" class="filter-form">
        <div class="form-group"><label for="promo_store">Toko</label>
            <select name="store_id" id="promo_store" class="form-control" onchange="this.form.category_id.value='';this.form.submit()">
                <?php foreach ($data['stores'] as $store): ?><option value="<?= (int)$store['store_id'] ?>" <?= (int)$store['store_id'] === $data['store'] ? 'selected' : '' ?>><?= $escape($store['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group"><label for="promo_category">Kategori</label>
            <select name="category_id" id="promo_category" class="form-control" onchange="this.form.submit()">
                <option value="">Semua kategori</option>
                <?php foreach ($data['categories'] as $category): ?><option value="<?= (int)$category['category_id'] ?>" <?= (int)$category['category_id'] === $data['category'] ? 'selected' : '' ?>><?= $escape($category['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
    </form>
</div>
<?php if (!$data['ready']): ?>
    <div class="alert alert-warning">Jalankan <code>center/utils/product_promotions.sql</code> dan pastikan fitur harga bertingkat sudah terpasang.</div>
<?php else: ?>
    <div class="mb-3"><button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#promotionModal" data-promo-new>Tambah Promo</button></div>
    <div class="table-container"><div class="table-scroll"><table class="table-modern">
        <thead><tr><th>Kategori / Produk</th><th>Promo</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php $listed = 0; foreach ($data['rules'] as $rule): ?>
            <?php
            if ($data['category'] && (int)$rule['category_id'] !== $data['category']) continue;
            $listed++; $id = (int)$rule['product_id'];
            $name = $rule['product_name'] ?? 'Produk tidak tersedia (#' . $id . ')';
            ?>
            <tr>
                <td><small class="text-muted"><?= $escape($rule['category'] ?? 'Tanpa kategori') ?></small><br><?= $escape($name) ?></td>
                <td>Beli <?= (int)$rule['buy_quantity'] ?> gratis <?= (int)$rule['free_quantity'] ?>
                    <?php if (empty($catalog[$id]['eligible'])): ?><small class="d-block text-muted">Produk sudah tidak sesuai; promo tidak diterapkan pada nota baru.</small><?php endif; ?>
                </td>
                <td><div class="d-flex flex-wrap gap-2">
                    <?php if (isset($catalog[$id])): ?><button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#promotionModal" data-promo-product="<?= $id ?>">Ubah</button><?php endif; ?>
                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#deletePromotionModal" data-promo-delete="<?= $id ?>" data-promo-name="<?= $escape($name) ?>">Hapus</button>
                </div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$listed): ?><tr><td colspan="3" class="text-center">Belum ada promo<?= $data['category'] ? ' pada kategori ini' : ' di toko ini' ?>.</td></tr><?php endif; ?>
        </tbody>
    </table></div></div>

    <?php $modalStart('promotionModal', 'Tambah Promo', 'promotionForm', 'save'); ?>
        <div class="filter-form mb-3" id="promoProductPicker">
            <div class="form-group"><label for="promoModalCategory">Kategori</label>
                <select name="category_id" id="promoModalCategory" class="form-control" required>
                    <option value="">Pilih kategori</option>
                    <?php foreach ($data['categories'] as $category): ?><option value="<?= (int)$category['category_id'] ?>"><?= $escape($category['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label for="promoProduct">Produk</label><select name="product_id" id="promoProduct" class="form-control" required></select></div>
        </div>
        <p><strong id="promoProductName"></strong></p>
        <div class="alert alert-info" id="promoUnavailable" hidden>Promo tersedia untuk produk satuan PCS dan ~ yang dihitung per pcs. Produk dengan perhitungan waktu, berat, atau luas mengikuti harga biasanya.</div>
        <div id="promoEditor" hidden>
            <p class="small" id="promoExisting" hidden>Produk ini sudah memiliki promo. Penyimpanan akan memperbarui promo tersebut.</p>
            <div class="filter-form mb-3">
                <div class="form-group"><label for="promo_buy">Beli (pcs)</label><input class="form-control" type="number" name="buy_quantity" id="promo_buy" min="1" max="1000000" step="1" value="10" required></div>
                <div class="form-group"><label for="promo_free">Gratis (pcs)</label><input class="form-control" type="number" name="free_quantity" id="promo_free" min="1" max="1000000" step="1" value="1" required></div>
            </div>
            <p id="promo_preview" aria-live="polite"></p>
            <details class="small">
                <summary>Cara kerja promo</summary>
                <p class="mt-2">Isi seluruh barang yang diterima pelanggan, termasuk bonus. Bonus produk yang sama dihitung per baris dan berlaku kelipatan.</p>
                <p>Stok dan pemakaian bahan mengikuti seluruh jumlah, termasuk bonus. Biaya produk dan finishing pada pcs bonus ikut gratis. Promo memakai harga normal dan tidak digabung dengan harga bertingkat.</p>
                <p>Perubahan atau penghapusan promo tidak mengganti aturan pada item nota yang sudah tersimpan.</p>
            </details>
        </div>
    <?php $modalEnd('Simpan Promo'); ?>

    <?php $modalStart('deletePromotionModal', 'Hapus Promo', 'deletePromotionForm', 'delete'); ?>
        <input type="hidden" name="category_id" value="0"><input type="hidden" name="product_id" value="0">
        <p>Hapus promo untuk <strong id="deletePromoName"></strong>?</p>
        <p class="small">Aturan pada nota yang sudah tersimpan tetap dipertahankan.</p>
    <?php $modalEnd('Hapus Promo', true); ?>

    <script>
    (() => {
        const products = <?= json_encode($catalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const rules = <?= json_encode($rules, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const modal = document.getElementById('promotionModal'), form = document.getElementById('promotionForm');
        const category = document.getElementById('promoModalCategory'), product = document.getElementById('promoProduct');
        const buy = document.getElementById('promo_buy'), free = document.getElementById('promo_free'), save = form.querySelector('[type="submit"]');
        const deleteModal = document.getElementById('deletePromotionModal'), deleteForm = document.getElementById('deletePromotionForm');
        document.querySelectorAll('.promotion-modal').forEach(element => document.body.append(element));

        function preview() {
            const b = Number(buy.value), f = Number(free.value);
            document.getElementById('promo_preview').textContent = buy.checkValidity() && free.checkValidity()
                ? `Input ${b + f} pcs: bayar ${b}, gratis ${f}. Input ${(b + f) * 2} pcs: bayar ${b * 2}, gratis ${f * 2}.` : '';
        }
        function populateProducts() {
            const choices = Object.values(products).filter(item => item.category === Number(category.value));
            product.replaceChildren(new Option(!category.value ? 'Pilih kategori dahulu' : (choices.length ? 'Pilih produk' : 'Belum ada produk'), ''));
            choices.forEach(item => product.add(new Option(item.name, item.id)));
            product.disabled = !choices.length;
        }
        function showProduct(id) {
            const item = products[id], rule = rules[id];
            product.value = item ? String(item.id) : '';
            document.getElementById('promoProductName').textContent = item?.name || '';
            document.getElementById('promoUnavailable').hidden = !item || item.eligible;
            document.getElementById('promoEditor').hidden = !item?.eligible;
            document.getElementById('promoExisting').hidden = !rule || document.getElementById('promoProductPicker').hidden;
            buy.value = rule?.buy ?? 10; free.value = rule?.free ?? 1;
            save.disabled = !item?.eligible; delete form.dataset.busy;
            preview();
        }
        modal.addEventListener('show.bs.modal', event => {
            const trigger = event.relatedTarget, adding = trigger?.hasAttribute('data-promo-new');
            const item = products[trigger?.dataset.promoProduct];
            if (!adding && !item) { event.preventDefault(); return; }
            form.reset(); form.querySelector('details').open = false;
            document.getElementById('promotionModalTitle').textContent = adding ? 'Tambah Promo' : 'Ubah Promo';
            document.getElementById('promoProductPicker').hidden = !adding;
            category.value = String(adding ? (<?= (int)$data['category'] ?> || '') : item.category);
            populateProducts(); showProduct(adding ? 0 : item.id);
        });
        category.addEventListener('change', () => { populateProducts(); showProduct(0); });
        product.addEventListener('change', () => showProduct(product.value));
        buy.addEventListener('input', preview); free.addEventListener('input', preview);
        deleteModal.addEventListener('show.bs.modal', event => {
            const trigger = event.relatedTarget, id = trigger?.dataset.promoDelete;
            if (!id) { event.preventDefault(); return; }
            deleteForm.reset(); delete deleteForm.dataset.busy;
            deleteForm.querySelector('[type="submit"]').disabled = false;
            deleteForm.elements.product_id.value = id;
            deleteForm.elements.category_id.value = products[id]?.category ?? <?= (int)$data['category'] ?>;
            document.getElementById('deletePromoName').textContent = trigger.dataset.promoName;
        });
        [form, deleteForm].forEach(element => element.addEventListener('submit', event => {
            if (element.dataset.busy || (element === form && save.disabled) || !element.reportValidity()) { event.preventDefault(); return; }
            element.dataset.busy = '1'; element.querySelector('[type="submit"]').disabled = true;
        }));
        if (products[<?= (int)$data['selected'] ?>]) {
            const trigger = document.createElement('button');
            trigger.dataset.promoProduct = <?= json_encode((string)$data['selected']) ?>;
            bootstrap.Modal.getOrCreateInstance(modal).show(trigger);
        }
    })();
    </script>
<?php endif; ?>
