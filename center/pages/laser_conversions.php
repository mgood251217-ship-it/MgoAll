<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_logged_in'])) {
    header('Location: /login');
    exit;
}
require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../controllers/LaserConversionController.php';
$controller = new LaserConversionController($koneksi);
$data = $controller->getData();
$_SESSION['laser_conversion_csrf'] = $_SESSION['laser_conversion_csrf'] ?? bin2hex(random_bytes(32));
$escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
$laserOptions = function ($selected = 0) use ($data, $escape) {
    echo '<option value="">Pilih bahan print</option>';
    if ($selected && !in_array($selected, array_column($data['laserProducts'], 'product_id'))) {
        echo '<option value="' . (int)$selected . '" selected>Bahan tidak tersedia (#' . (int)$selected . ')</option>';
    }
    foreach ($data['laserProducts'] as $product) {
        echo '<option value="' . (int)$product['product_id'] . '"' . ((int)$selected === (int)$product['product_id'] ? ' selected' : '') . '>'
            . $escape($product['name']) . ' (#' . (int)$product['product_id'] . ')</option>';
    }
};
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
header('Cache-Control: no-store');
$modalStart = function ($id, $title, $formId) use ($escape) { ?>
<div class="modal fade laser-conversion-modal" id="<?= $id ?>" tabindex="-1" aria-labelledby="<?= $id ?>Title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="<?= $formId ?>" method="post" action="/action?action=save_laser_conversion" class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="<?= $id ?>Title"><?= $escape($title) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
            <div class="modal-body modal-body-custom">
<?php };
$modalEnd = function ($label, $danger = false) use ($escape) { ?>
            </div>
            <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="<?= $danger ? 'btn btn-danger' : 'btn-primary-custom' ?>"><?= $escape($label) ?></button></div>
        </form>
    </div>
</div>
<?php }; ?>
<div class="page-header">
    <h2>Konversi Print Laser</h2>
    <a class="btn-primary-custom" href="/products?store_id=<?= (int)$data['store_id'] ?>">Kembali ke Produk</a>
</div>
<?php foreach (['swal_success' => 'success', 'swal_error' => 'danger'] as $key => $type): ?>
    <?php if (isset($_SESSION[$key])): ?>
        <div class="alert alert-<?= $type ?>"><?= $escape($_SESSION[$key]) ?></div>
        <?php unset($_SESSION[$key]); ?>
    <?php endif; ?>
<?php endforeach; ?>
<div class="filter-card">
    <form method="get" action="/laser-conversions" class="filter-form">
        <div class="form-group">
            <label for="laser_store">Toko</label>
            <select id="laser_store" name="store_id" class="form-control" onchange="this.form.submit()">
                <?php foreach ($data['stores'] as $store): ?>
                    <option value="<?= (int)$store['store_id'] ?>" <?= (int)$store['store_id'] === $data['store_id'] ? 'selected' : '' ?>><?= $escape($store['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>

<?php if (!$data['ready']): ?>
    <div class="alert alert-warning">Jalankan SQL <code>product_laser_variants.sql</code> terlebih dahulu.</div>
<?php elseif ($data['store_id']): ?>
    <?php if (!$data['materialsReady']): ?><div class="alert alert-warning">Jalankan SQL <code>center/utils/product_laser_materials.sql</code> sebelum menambahkan kombinasi dengan beberapa bahan.</div><?php endif; ?>
    <div class="mb-3"><button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#laserConversionModal" data-laser-new>Tambah Konversi</button></div>
    <div class="table-container"><div class="table-scroll"><table class="table-modern">
        <thead><tr><th>Produk</th><th>Ukuran</th><th>Finishing</th><th>Harga Final / pcs</th><th>Konversi</th><th>Bahan Print</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($data['rules'] as $rule): ?>
            <tr>
                <td><?= $escape($rule['product_name'] ?? 'Produk tidak tersedia (#' . (int)$rule['product_id'] . ')') ?><?php if (!$rule['valid']): ?><br><small class="text-danger">Periksa produk, bahan print, dan finishing yang diizinkan.</small><?php endif; ?></td>
                <td><?= $escape($rule['size'] ?: 'Tanpa ukuran') ?></td>
                <td><?= $escape($rule['finishing_names'] ?: 'Tanpa finishing') ?></td>
                <td><?= format_rupiah($rule['price'] ?? $rule['product_price']) ?></td>
                <td><?= (int)$rule['product_quantity'] ?> produk = <?= (int)$rule['print_quantity'] ?> print</td>
                <td><?= $escape($rule['laser_name'] ?? 'Bahan tidak tersedia (#' . (int)$rule['laser_product_id'] . ')') ?></td>
                <td><div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#laserConversionModal" data-laser-id="<?= (int)$rule['id'] ?>">Ubah</button>
                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#deleteLaserModal" data-laser-delete="<?= (int)$rule['id'] ?>">Hapus</button>
                </div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$data['rules']): ?><tr><td colspan="7" class="text-center">Belum ada konversi untuk toko ini.</td></tr><?php endif; ?>
        </tbody>
    </table></div></div>
    <?php $modalStart('laserConversionModal', 'Tambah Konversi', 'laser_new'); ?>
    <div class="filter-form">
            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['laser_conversion_csrf']) ?>">
            <input type="hidden" name="store_id" value="<?= (int)$data['store_id'] ?>">
            <input type="hidden" name="command" value="save"><input type="hidden" name="id" value="0">
            <div class="form-group" style="flex:1; min-width:240px">
                <label for="conversion_product">Produk ANEKA CETAK</label>
                <select id="conversion_product" name="product_id" class="form-control" required>
                    <option value="">Pilih produk ANEKA CETAK</option>
                    <?php foreach ($data['products'] as $product): ?>
                        <option value="<?= (int)$product['product_id'] ?>" data-price="<?= $escape($product['price']) ?>"><?= $escape($product['category']) ?> / <?= $escape($product['name']) ?> (#<?= (int)$product['product_id'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="conversion_size">Ukuran (opsional)</label>
                <input id="conversion_size" type="text" name="size" class="form-control" maxlength="64" placeholder="Contoh: 44 mm / A4">
            </div>
            <div class="form-group" style="flex-basis:100%"><label>Finishing (boleh lebih dari satu)</label><div id="laserFinishings" class="d-flex flex-wrap gap-3"></div></div>
            <div class="form-group">
                <label for="conversion_price">Harga final / pcs (Rp)</label>
                <input id="conversion_price" type="number" name="price" class="form-control" min="0.01" max="9999999999999.99" step="0.01" required>
            </div>
            <div class="form-group">
                <label for="conversion_quantity">Jumlah produk</label>
                <input id="conversion_quantity" type="number" name="product_quantity" class="form-control" min="1" max="1000000" step="1" value="40" required>
            </div>
            <div class="form-group">
                <label for="conversion_laser">Bahan print laser</label>
                <select id="conversion_laser" name="laser_product_id" class="form-control" required><?php $laserOptions(); ?></select>
            </div>
            <div class="form-group">
                <label for="conversion_print_quantity">Jumlah print (pcs)</label>
                <input id="conversion_print_quantity" type="number" name="print_quantity" class="form-control" min="1" max="1000000" step="1" value="1" required>
            </div>

    </div>
        <p id="laserPreview" class="small mt-3" aria-live="polite"></p>
        <details class="small mt-3"><summary>Cara perhitungan</summary>
            <p class="mt-2">Produk berasal dari ANEKA CETAK, bahan print dari LASER A3. Ukuran boleh kosong atau berupa label. Harga final per pcs mencakup finishing yang dicentang.</p>
            <p>Kebutuhan print dibulatkan ke atas per item order. Jika 25 produk = 2 print, maka 12 produk = 1 print dan 26 produk = 3 print.</p>
            <p>Satu produk boleh memiliki beberapa kombinasi bahan, ukuran, dan finishing. Pengaturan juga berlaku pada laporan nota lama; jumlah, harga, dan stok pada nota tetap sama.</p>
        </details>
    <?php $modalEnd('Simpan Konversi'); ?>
    <?php $modalStart('deleteLaserModal', 'Hapus Konversi', 'deleteLaserForm'); ?>
        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['laser_conversion_csrf']) ?>">
        <input type="hidden" name="store_id" value="<?= (int)$data['store_id'] ?>">
        <input type="hidden" name="command" value="delete"><input type="hidden" name="id" value="0">
        <p>Hapus konversi <strong id="deleteLaserName"></strong>?</p>
        <p class="small">Perhitungan bawaan produk berlaku kembali jika tersedia.</p>
    <?php $modalEnd('Hapus Konversi', true); ?>
    <script>
    (() => {
        const rules = <?= json_encode(array_column($data['rules'], null, 'id'), $jsonFlags) ?>;
        const allowed = <?= json_encode($data['productFinishings'], $jsonFlags) ?>;
        const finishings = <?= json_encode(array_column($data['finishings'], null, 'finishing_id'), $jsonFlags) ?>;
        const modal = document.getElementById('laserConversionModal'), form = document.getElementById('laser_new');
        const product = document.getElementById('conversion_product'), laser = document.getElementById('conversion_laser');
        const container = document.getElementById('laserFinishings'), save = form.querySelector('[type="submit"]');
        const deleteModal = document.getElementById('deleteLaserModal'), deleteForm = document.getElementById('deleteLaserForm');
        document.querySelectorAll('.laser-conversion-modal').forEach(element => document.body.append(element));
        const ids = value => String(value || '').split(',').map(Number).filter(id => id > 0);
        function renderFinishings(selected = [], includeSaved = false) {
            const permitted = (allowed[product.value] || []).map(Number);
            const choices = [...new Set([...permitted, ...(includeSaved ? selected : [])])];
            container.replaceChildren();
            choices.forEach(id => {
                const finishing = finishings[id], label = document.createElement('label'), input = document.createElement('input');
                label.className = 'd-flex align-items-center gap-2';
                input.type = 'checkbox'; input.name = 'finishings[]'; input.value = id; input.checked = selected.includes(id);
                const name = finishing ? finishing.name + (finishing.category ? ' / ' + finishing.category : '') : 'Finishing tidak tersedia (#' + id + ')';
                label.append(input, document.createTextNode(name + (finishing && !permitted.includes(id) ? ' (tidak diizinkan)' : '')));
                container.append(label);
            });
            if (!choices.length) container.textContent = product.value ? 'Tidak ada finishing untuk produk ini.' : 'Pilih produk terlebih dahulu.';
        }
        function preview() {
            const quantity = form.elements.product_quantity, print = form.elements.print_quantity;
            document.getElementById('laserPreview').textContent = quantity.checkValidity() && print.checkValidity()
                ? 'Setiap ' + quantity.value + ' produk membutuhkan ' + print.value + ' print, dibulatkan ke atas per item order.' : '';
        }
        modal.addEventListener('show.bs.modal', event => {
            const trigger = event.relatedTarget, adding = trigger?.hasAttribute('data-laser-new'), rule = rules[trigger?.dataset.laserId];
            if (!adding && !rule) { event.preventDefault(); return; }
            form.reset(); delete form.dataset.busy; save.disabled = false;
            form.querySelector('details').open = false;
            document.getElementById('laserConversionModalTitle').textContent = adding ? 'Tambah Konversi' : 'Ubah Konversi';
            form.elements.id.value = rule?.id || 0;
            product.value = rule ? String(rule.product_id) : ''; laser.value = rule ? String(rule.laser_product_id) : '';
            if (!product.value) product.value = ''; if (!laser.value) laser.value = '';
            form.elements.size.value = rule?.size || '';
            form.elements.price.value = rule ? (rule.price ?? rule.product_price ?? '') : '';
            form.elements.product_quantity.value = rule?.product_quantity ?? 40;
            form.elements.print_quantity.value = rule?.print_quantity ?? 1;
            renderFinishings(ids(rule?.finishing_ids), true); preview();
        });
        product.addEventListener('change', () => {
            const selected = [...container.querySelectorAll('input:checked')].map(input => Number(input.value));
            renderFinishings(selected);
            if (Number(form.elements.id.value) === 0) form.elements.price.value = product.selectedOptions[0]?.dataset.price || '';
        });
        form.elements.product_quantity.addEventListener('input', preview); form.elements.print_quantity.addEventListener('input', preview);
        deleteModal.addEventListener('show.bs.modal', event => {
            const rule = rules[event.relatedTarget?.dataset.laserDelete];
            if (!rule) { event.preventDefault(); return; }
            deleteForm.reset(); delete deleteForm.dataset.busy; deleteForm.querySelector('[type="submit"]').disabled = false;
            deleteForm.elements.id.value = rule.id;
            document.getElementById('deleteLaserName').textContent = (rule.product_name || 'Produk #' + rule.product_id) + ' / ' + (rule.laser_name || 'Bahan #' + rule.laser_product_id) + (rule.size ? ' / ' + rule.size : '');
        });
        [form, deleteForm].forEach(element => element.addEventListener('submit', event => {
            if (element.dataset.busy || !element.reportValidity()) { event.preventDefault(); return; }
            element.dataset.busy = '1'; element.querySelector('[type="submit"]').disabled = true;
        }));
    })();
    </script>
<?php endif; ?>
