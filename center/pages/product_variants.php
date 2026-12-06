<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_logged_in'])) { header('Location: /login'); exit; }
require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../controllers/VariantController.php';
$data = (new VariantController($koneksi))->getData();
require_once __DIR__ . '/../controllers/AdministratorAccessController.php';
$canMigrateVariant = (new AdministratorAccessController($koneksi))->can('migrate_product');
$_SESSION['product_migration_csrf'] = $_SESSION['product_migration_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['variant_csrf'] = $_SESSION['variant_csrf'] ?? bin2hex(random_bytes(32));
$escape = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
$query = http_build_query(['store_id' => $data['store'], 'category_id' => $data['category'], 'product_id' => $data['selected']]);
$initialVariant = (int)($data['editing']['id'] ?? 0);
$editing = null;
header('Cache-Control: no-store');
$options = $editing['options'] ?? ($data['variants'] ? array_fill_keys(array_keys($data['variants'][0]['options']), '') : ['KUALITAS' => '', 'PILIHAN' => '']);
$upper = function ($v) { return function_exists('mb_strtoupper') ? mb_strtoupper($v, 'UTF-8') : strtoupper($v); };
$choiceControl = function ($field, $value, $choices, $locked = false) use ($escape, $upper) {
    $value = $upper($value); $choices = array_values(array_unique(array_merge($choices, $value !== '' ? [$value] : [])));
    $html = '<div data-choice-field><input type="hidden" name="' . $field . '[]" value="' . $escape($value) . '"><select class="form-control" data-choice' . ($locked ? ' disabled' : ' required') . '><option value="">Pilih ' . ($field === 'option_name' ? 'nama pilihan' : 'nilai varian') . '</option>';
    foreach ($choices as $v) $html .= '<option value="' . $escape($v) . '"' . ($v === $value ? ' selected' : '') . '>' . $escape($v) . '</option>';
    if (!$locked) $html .= '<option value="__new__">+ Tambah ' . ($field === 'option_name' ? 'nama pilihan' : 'nilai') . ' lain</option>';
    return $html . '</select><input class="form-control mt-2" data-custom-choice data-uppercase maxlength="' . ($field === 'option_name' ? 40 : 80) . '" placeholder="KETIK ' . ($field === 'option_name' ? 'NAMA PILIHAN' : 'NILAI VARIAN') . '" hidden disabled></div>';
};
$componentControl = function ($component = null) use ($escape, $upper) {
    return '<input type="hidden" name="component_row_id[]" value="' . (int)($component['recipe_id'] ?? 0) . '"><input class="form-control" name="component_name[]" data-meter-name data-uppercase data-auto-name="' . ($component ? '0' : '1') . '" value="' . $escape($upper($component['name'] ?? '')) . '" maxlength="150" placeholder="NAMA DI METERAN" required>';
};
$groupControl = function ($original = '') use ($escape, $choiceControl, $data) {
    $value = $original !== '' ? '<input type="hidden" name="option_value[]" value=""><small>Nilai tiap varian tetap</small>' : $choiceControl('option_value', '', []);
    return '<tr><td><input type="hidden" name="group_original[]" value="' . $escape($original) . '">' . $choiceControl('option_name', $original, array_keys($data['optionChoices'])) . '</td><td>' . $value . '</td><td><div style="display:flex;gap:6px"><button type="button" class="btn-secondary-custom" data-group-up aria-label="Naikkan urutan">↑</button><button type="button" class="btn-secondary-custom" data-group-down aria-label="Turunkan urutan">↓</button><button type="button" class="btn btn-danger" data-remove-group>Hapus</button></div></td></tr>';
};
?>
<div class="page-header">
    <h2>Varian Produk</h2>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($data['ready'] && $data['product'] && $data['variants']): ?>
            <button type="button" class="btn-secondary-custom" data-bs-toggle="modal" data-bs-target="#variantGroupsModal">Atur Jenis Varian</button>
        <?php endif; ?>
        <a class="btn-secondary-custom" href="/products?store_id=<?= $data['store'] ?>&amp;category_id=<?= $data['category'] ?>">Kembali ke Produk</a>
    </div>
</div>
<?php foreach (['swal_success' => 'success', 'swal_error' => 'danger'] as $key => $type): ?>
    <?php if (isset($_SESSION[$key])): ?><div class="alert alert-<?= $type ?>"><?= $escape($_SESSION[$key]) ?></div><?php unset($_SESSION[$key]); endif; ?>
<?php endforeach; ?>
<div class="filter-card"><form method="get" action="/product-variants" class="filter-form">
    <div class="form-group"><label for="variant_store">Toko</label><select class="form-control" id="variant_store" name="store_id" onchange="this.form.category_id.value='';this.form.product_id.value='';this.form.submit()">
        <?php foreach ($data['stores'] as $s): ?><option value="<?= (int)$s['store_id'] ?>" <?= (int)$s['store_id'] === $data['store'] ? 'selected' : '' ?>><?= $escape($s['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div class="form-group"><label for="variant_category">Kategori</label><select class="form-control" id="variant_category" name="category_id" onchange="this.form.product_id.value='';this.form.submit()">
        <option value="">Pilih kategori</option><?php foreach ($data['categories'] as $c): ?><option value="<?= (int)$c['category_id'] ?>" <?= (int)$c['category_id'] === $data['category'] ? 'selected' : '' ?>><?= $escape($c['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div class="form-group" style="flex:2"><label for="variant_product">Produk</label><select class="form-control" id="variant_product" name="product_id" onchange="this.form.submit()" <?= !$data['products'] ? 'disabled' : '' ?>>
        <option value=""><?= $data['category'] ? 'Pilih produk' : 'Pilih kategori dahulu' ?></option><?php foreach ($data['products'] as $p): ?><option value="<?= (int)$p['product_id'] ?>" <?= (int)$p['product_id'] === $data['selected'] ? 'selected' : '' ?>><?= $escape($p['name']) ?> (#<?= (int)$p['product_id'] ?>)</option><?php endforeach; ?>
    </select></div>
</form></div>
<?php if (!$data['ready']): ?>
    <div class="alert alert-warning">Jalankan <code>center/utils/product_variants.sql</code> dan pastikan fitur harga bertingkat sudah terpasang.</div>
<?php elseif ($data['product']): ?>
    <?php if ($data['variants']): ?>
    <div>
        <div class="modal fade product-variant-modal" id="variantGroupsModal" tabindex="-1" aria-labelledby="variantGroupsModalTitle" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><form method="post" action="/action?action=save_product_variant" id="variantGroupsForm" class="modal-content modal-content-custom"><div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="variantGroupsModalTitle">Atur Jenis Varian</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div><div class="modal-body modal-body-custom">
            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['variant_csrf']) ?>"><input type="hidden" name="store_id" value="<?= $data['store'] ?>"><input type="hidden" name="product_id" value="<?= $data['selected'] ?>"><input type="hidden" name="category_id" value="<?= $data['category'] ?>"><input type="hidden" name="command" value="configure_options"><input type="hidden" name="options_version" value="<?= $escape($data['optionsVersion']) ?>">
            <div class="table-scroll"><table class="table-modern"><thead><tr><th>Jenis varian</th><th>Nilai awal untuk jenis baru</th><th>Urutan / hapus</th></tr></thead><tbody id="variantGroups">
                <?php foreach (array_keys($data['variants'][0]['options']) as $name) echo $groupControl($name); ?>
            </tbody></table></div>
            <p class="mt-3">Harga dan komponen produksi tetap. Jenis yang membedakan kombinasi tidak bisa dihapus jika hasilnya menjadi duplikat. Data pada nota lama tetap tersimpan.</p>
            <div style="display:flex;gap:12px;flex-wrap:wrap"><button type="button" class="btn-secondary-custom" id="addVariantGroup">Tambah Jenis Varian</button></div>
        </div><div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom">Simpan Jenis Varian</button></div></form></div></div>
    </div>
    <?php endif; ?>
    <div class="mb-3"><button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#variantModal" data-variant-new>Tambah Varian</button>
        <div class="modal fade product-variant-modal" id="variantModal" tabindex="-1" aria-labelledby="variantModalTitle" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><form method="post" action="/action?action=save_product_variant" id="variantForm" class="modal-content modal-content-custom"><div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="variantModalTitle">Tambah Varian</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div><div class="modal-body modal-body-custom">
            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['variant_csrf']) ?>"><input type="hidden" name="store_id" value="<?= $data['store'] ?>"><input type="hidden" name="product_id" value="<?= $data['selected'] ?>"><input type="hidden" name="category_id" value="<?= $data['category'] ?>"><input type="hidden" name="variant_id" value="<?= (int)($editing['id'] ?? 0) ?>"><input type="hidden" name="command" value="save">
            <div class="table-scroll"><table class="table-modern"><thead><tr><th>Nama pilihan</th><th>Nilai varian ini</th><th></th></tr></thead><tbody id="variantOptions">
                <?php foreach ($options as $name => $v): ?><tr><td><?= $choiceControl('option_name', $name, array_keys($data['optionChoices']), (bool)$data['variants']) ?></td><td><?= $choiceControl('option_value', $v, $data['optionChoices'][$upper($name)] ?? []) ?></td><td><?php if (!$data['variants']): ?><button type="button" class="btn btn-danger" data-remove-option>Hapus</button><?php endif; ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php if (!$data['variants']): ?><button type="button" class="btn-secondary-custom" id="addVariantOption" style="margin-top:12px">Tambah Pilihan</button><?php endif; ?>
            <div class="form-group" style="margin-top:16px"><label for="variant_price">Harga dasar varian (Rp / <?= $escape($data['product']['unit_type']) ?>)</label><input id="variant_price" class="form-control" type="number" name="price" min="0.01" max="9999999999999.99" step="0.01" value="<?= $escape($editing['price'] ?? '') ?>" required></div>
            <p>Harga ini menggantikan harga dasar produk. Tambahan ukuran dan finishing tetap mengikuti perhitungan order. <a id="variantTierLink" href="/price-tiers?store_id=<?= $data['store'] ?>&amp;category_id=<?= $data['category'] ?>&amp;product_id=<?= $data['selected'] ?><?= $editing ? '&amp;product_variant_id=' . (int)$editing['id'] : '' ?>">Harga bertingkat dapat diatur per varian</a>; promo beli gratis tetap dapat digunakan. Produk dengan harga paket atau konversi print laser dikelola melalui pengaturannya sendiri.</p>
            <h4>Komponen produksi (opsional)</h4>
            <p>Nama meteran terisi otomatis dan bisa diedit. Untuk setelan, isi dua baris: <strong>MILANO PREMIUM ATASAN = 1</strong> dan <strong>MILANO PREMIUM CELANA = 1</strong>.</p>
            <div class="table-scroll"><table class="table-modern"><thead><tr><th>Nama di meteran</th><th>Jumlah per 1 satuan jual</th><th></th></tr></thead><tbody id="variantComponents">
                <?php foreach ($editing ? $editing['components'] : [null] as $c): ?><tr><td><?= $componentControl($c) ?></td><td><input class="form-control" type="number" name="component_quantity[]" min="0.0001" max="1000000" step="0.0001" value="<?= (float)($c['quantity'] ?? 1) ?>" required></td><td><button type="button" class="btn btn-danger" data-remove-component>Hapus</button></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <p>Komponen dihitung dari seluruh quantity, termasuk pcs bonus. Quantity nota dan stok produk tetap mengikuti satuan jual. Komponen kategori TEKSTIL (termasuk nama lama PAKAIAN/JERSEY) masuk meteran Tekstil; semua komponen juga dapat dilihat di meteran Komponen Produksi.</p>
            <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:16px"><button type="button" class="btn-secondary-custom" id="addVariantComponent">Tambah Komponen</button></div>
            <small class="text-muted">Perubahan nama meteran berlaku juga pada nota yang sudah terhubung. Harga dan jumlah pada nota tetap tersimpan.</small>
        </div><div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom">Simpan Varian</button></div></form></div></div>
    </div>
    <div class="table-container"><div class="table-scroll"><table class="table-modern"><thead><tr><th>Varian</th><th>Harga dasar</th><th>Komponen produksi</th><th>Item order</th><th>Aksi</th></tr></thead><tbody>
        <?php if (!$data['variants']): ?><tr><td colspan="5">Belum ada varian. Produk ini masih mengikuti harga biasa.</td></tr><?php endif; ?>
        <?php foreach ($data['variants'] as $v): ?><tr><td><?php foreach ($v['options'] as $name => $value): ?><div><?= $escape($name) ?>: <strong><?= $escape($value) ?></strong></div><?php endforeach; ?></td><td><?= format_rupiah((float)$v['price']) ?></td><td><?php foreach ($v['components'] as $c): ?><div><?= $escape($c['name']) ?>: <?= (float)$c['quantity'] ?></div><?php endforeach; ?><?= !$v['components'] ? '-' : '' ?></td><td><?= (int)$v['order_item_count'] ?></td><td><div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#variantModal" data-variant-id="<?= (int)$v['id'] ?>">Ubah</button>
            <?php if ($canMigrateVariant): ?><button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#migrateVariantModal" data-id="<?= (int)$v['id'] ?>" data-label="<?= $escape($v['label']) ?>" data-price="<?= $escape($v['price']) ?>" data-count="<?= (int)$v['order_item_count'] ?>" <?= !$v['order_item_count'] ? 'disabled' : '' ?>>Migrasi</button><?php endif; ?>
            <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#deleteVariantModal" data-variant-delete="<?= (int)$v['id'] ?>">Hapus</button>
        </div></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
    <div class="modal fade product-variant-modal" id="deleteVariantModal" tabindex="-1" aria-labelledby="deleteVariantModalTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
        <form method="post" action="/action?action=save_product_variant" id="deleteVariantForm" class="modal-content modal-content-custom">
            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['variant_csrf']) ?>"><input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>"><input type="hidden" name="category_id" value="<?= (int)$data['category'] ?>"><input type="hidden" name="product_id" value="<?= (int)$data['selected'] ?>"><input type="hidden" name="variant_id" value="0"><input type="hidden" name="command" value="delete">
            <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="deleteVariantModalTitle">Hapus Varian</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
            <div class="modal-body modal-body-custom"><p>Hapus varian <strong id="deleteVariantName"></strong>?</p></div>
            <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Hapus Varian</button></div>
        </form>
    </div></div>
    <?php if ($canMigrateVariant): ?>
    <div class="modal fade" id="migrateVariantModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" style="max-width:960px">
            <form id="migrateVariantForm" class="modal-content modal-content-custom" method="post" action="/action?action=migrate_product">
                <input type="hidden" name="csrf" value="<?= $escape($_SESSION['product_migration_csrf']) ?>">
                <input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>">
                <input type="hidden" name="source_product_id" value="<?= (int)$data['selected'] ?>">
                <input type="hidden" name="source_variant_id" id="migrationSourceVariant">
                <input type="hidden" name="return_variant_page" value="1">
                <input type="hidden" name="return_category_id" value="<?= (int)$data['category'] ?>">
                <div class="modal-header modal-header-custom"><h5>Migrasi Item Order Varian</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body modal-body-custom">
                    <p><strong><?= $escape($data['product']['name']) ?></strong><br><span id="migrationSourceSummary"></span></p>
                    <p>Harga, diskon, jumlah, dan stok tidak dihitung ulang. Nama dan komponen meteran mengikuti produk atau varian tujuan.</p>
                    <label for="migrationTargetProduct" class="form-label">Produk tujuan</label>
                    <select id="migrationTargetProduct" name="target_product_id" class="form-control mb-3" required>
                        <?php foreach ($data['migrationProducts'] as $product): ?><option value="<?= (int)$product['product_id'] ?>" data-price="<?= $escape($product['price']) ?>"><?= $escape($product['category'] . ' / ' . $product['name']) ?> (#<?= (int)$product['product_id'] ?>)</option><?php endforeach; ?>
                    </select>
                    <label for="migrationTargetVariant" class="form-label">Varian tujuan</label>
                    <select id="migrationTargetVariant" name="target_variant_id" class="form-control" required disabled><option value="">Pilih varian tujuan</option></select>
                    <small id="migrationVariantError" class="text-danger" role="alert"></small>
                </div>
                <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button id="migrationVariantSubmit" class="btn-primary-custom" type="submit" disabled>Migrasikan</button></div>
            </form>
        </div>
    </div>
    <script>
    (() => {
        const form = document.getElementById('migrateVariantForm');
        const product = document.getElementById('migrationTargetProduct');
        const variant = document.getElementById('migrationTargetVariant');
        const source = document.getElementById('migrationSourceVariant');
        const submit = document.getElementById('migrationVariantSubmit');
        const error = document.getElementById('migrationVariantError');
        const currency = value => 'Rp ' + Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
        let request;
        const loadVariants = async () => {
            request?.abort();
            const current = new AbortController(); request = current;
            variant.replaceChildren(new Option('Memuat varian...', '')); variant.disabled = true; submit.disabled = true; error.textContent = '';
            try {
                const params = new URLSearchParams({ action: 'get_product_variants', store_id: <?= json_encode((int)$data['store']) ?>, product_id: product.value });
                const response = await fetch('/action?' + params, { signal: current.signal });
                const result = await response.json();
                if (current !== request) return;
                if (!response.ok || !result.success) throw new Error(result.message || 'Gagal mengambil varian.');
                if (!result.data.length) {
                    variant.replaceChildren(new Option('Tanpa varian - ' + currency(product.selectedOptions[0]?.dataset.price || 0), '0'));
                    variant.value = '0'; variant.disabled = false; submit.disabled = false;
                    return;
                }
                const options = result.data.filter(row => !(product.value === <?= json_encode((string)$data['selected']) ?> && String(row.id) === source.value));
                variant.replaceChildren(new Option('Pilih varian tujuan', ''), ...options.map(row => new Option(row.label + ' - ' + currency(row.price), row.id)));
                variant.disabled = false;
                if (!options.length) error.textContent = 'Tidak ada varian tujuan yang berbeda pada produk ini.';
            } catch (e) {
                if (current !== request || e.name === 'AbortError') return;
                variant.replaceChildren(new Option('Varian belum tersedia', '')); error.textContent = e.message;
            }
        };
        document.getElementById('migrateVariantModal').addEventListener('show.bs.modal', event => {
            const button = event.relatedTarget;
            source.value = button.dataset.id;
            document.getElementById('migrationSourceSummary').textContent = button.dataset.label + ' / ' + currency(button.dataset.price) + ' / ' + button.dataset.count + ' item order';
            product.value = <?= json_encode((string)$data['selected']) ?>;
            submit.textContent = 'Migrasikan'; delete form.dataset.busy;
            loadVariants();
        });
        product.addEventListener('change', loadVariants);
        variant.addEventListener('change', () => { submit.disabled = !variant.value; });
        form.addEventListener('submit', event => {
            if (form.dataset.busy || !form.reportValidity()) { event.preventDefault(); return; }
            form.dataset.busy = '1'; submit.disabled = true; submit.textContent = 'Memigrasikan...';
        });
    })();
    </script>
    <?php endif; ?>
    <script>
    (() => {
        const optionRows = document.getElementById('variantOptions'), components = document.getElementById('variantComponents');
        const groupRows = document.getElementById('variantGroups');
        const choices = <?= json_encode($data['optionChoices'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const productName = <?= json_encode($data['product']['name'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const upper = value => value.toUpperCase();
        const meterName = () => [productName, ...Array.from(optionRows.querySelectorAll('[name="option_value[]"]'), input => input.value)].filter(Boolean).join(' ').replace(/\s+/g, ' ').trim().toUpperCase();
        const updateMeterNames = () => components.querySelectorAll('[data-meter-name][data-auto-name="1"]').forEach(input => input.value = meterName());
        const setChoices = (field, values) => {
            const select = field.querySelector('[data-choice]');
            select.replaceChildren(new Option('Pilih nilai varian', ''), ...values.map(v => new Option(v, v)), new Option('+ Tambah nilai lain', '__new__'));
            select.value = ''; field.querySelector('input[type="hidden"]').value = '';
            const custom = field.querySelector('[data-custom-choice]'); custom.hidden = true; custom.disabled = true; custom.required = false; custom.value = '';
        };
        [optionRows, groupRows].filter(Boolean).forEach(rows => {
            rows.addEventListener('change', e => {
                if (!e.target.matches('[data-choice]')) return;
                const field = e.target.closest('[data-choice-field]'), custom = field.querySelector('[data-custom-choice]'), hidden = field.querySelector('input[type="hidden"]');
                const isNew = e.target.value === '__new__';
                custom.hidden = !isNew; custom.disabled = !isNew; custom.required = isNew;
                hidden.value = isNew ? upper(custom.value.trim()) : e.target.value;
                if (isNew) custom.focus();
                const valueField = field.closest('tr').children[1].querySelector('[data-choice-field]');
                if (hidden.name === 'option_name[]' && valueField) setChoices(valueField, choices[hidden.value] || []);
                updateMeterNames();
            });
            rows.addEventListener('input', e => {
                if (!e.target.matches('[data-custom-choice]')) return;
                const field = e.target.closest('[data-choice-field]'), hidden = field.querySelector('input[type="hidden"]');
                hidden.value = upper(e.target.value.trim());
                const valueField = field.closest('tr').children[1].querySelector('[data-choice-field]');
                if (hidden.name === 'option_name[]' && valueField) setChoices(valueField, choices[hidden.value] || []);
                updateMeterNames();
            });
        });
        document.getElementById('addVariantGroup')?.addEventListener('click', () => {
            if (groupRows.children.length >= 8) return;
            groupRows.insertAdjacentHTML('beforeend', <?= json_encode($groupControl(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
            groupRows.lastElementChild.querySelector('select').focus();
        });
        groupRows?.addEventListener('click', e => {
            const button = e.target.closest('button'); if (!button) return;
            const row = button.closest('tr');
            if (button.hasAttribute('data-remove-group') && groupRows.children.length > 1) row.remove();
            if (button.hasAttribute('data-group-up') && row.previousElementSibling) groupRows.insertBefore(row, row.previousElementSibling);
            if (button.hasAttribute('data-group-down') && row.nextElementSibling) groupRows.insertBefore(row.nextElementSibling, row);
        });

        document.getElementById('addVariantOption')?.addEventListener('click', () => {
            if (optionRows.children.length >= 8) return;
            const row = document.createElement('tr');
            row.innerHTML = <?= json_encode('<td>' . $choiceControl('option_name', '', array_keys($data['optionChoices'])) . '</td><td>' . $choiceControl('option_value', '', []) . '</td><td><button type="button" class="btn btn-danger" data-remove-option>Hapus</button></td>', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            optionRows.appendChild(row); row.querySelector('select').focus();
        });
        optionRows.addEventListener('click', e => { if (e.target.closest('[data-remove-option]') && optionRows.children.length > 1) { e.target.closest('tr').remove(); updateMeterNames(); } });
        const appendComponent = (value = null) => {
            const control = <?= json_encode($componentControl(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            components.insertAdjacentHTML('beforeend', '<tr><td>' + control + '</td><td><input class="form-control" type="number" name="component_quantity[]" min="0.0001" max="1000000" step="0.0001" value="1" required></td><td><button type="button" class="btn btn-danger" data-remove-component>Hapus</button></td></tr>');
            const row = components.lastElementChild;
            if (value) {
                row.querySelector('[name="component_row_id[]"]').value = value.recipe_id || 0;
                const input = row.querySelector('[data-meter-name]'); input.value = upper(value.name); input.dataset.autoName = '0';
                row.querySelector('[name="component_quantity[]"]').value = value.quantity;
            }
            updateMeterNames();
        };
        document.getElementById('addVariantComponent').addEventListener('click', () => appendComponent());
        components.addEventListener('input', e => { if (e.target.matches('[data-meter-name]')) e.target.dataset.autoName = '0'; });
        components.addEventListener('click', e => { if (e.target.closest('[data-remove-component]')) e.target.closest('tr').remove(); });
        updateMeterNames();

        const variants = <?= json_encode(array_column($data['variants'], null, 'id'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const form = document.getElementById('variantForm'), modal = document.getElementById('variantModal');
        const optionTemplate = optionRows.innerHTML, groupTemplate = groupRows?.innerHTML;
        document.querySelectorAll('.product-variant-modal').forEach(element => document.body.append(element));
        const reset = element => { element.reset(); delete element.dataset.busy; element.querySelector('[type="submit"]').disabled = false; };
        modal.addEventListener('show.bs.modal', event => {
            const adding = event.relatedTarget?.hasAttribute('data-variant-new'), variant = variants[event.relatedTarget?.dataset.variantId];
            if (!adding && !variant) { event.preventDefault(); return; }
            reset(form); optionRows.innerHTML = optionTemplate; components.replaceChildren();
            form.elements.variant_id.value = variant?.id || 0; form.elements.price.value = variant?.price ?? '';
            document.getElementById('variantTierLink').href = '/price-tiers?' + new URLSearchParams({store_id: form.elements.store_id.value, category_id: form.elements.category_id.value, product_id: form.elements.product_id.value, product_variant_id: variant?.id || 0});
            document.getElementById('variantModalTitle').textContent = (adding ? 'Tambah' : 'Ubah') + ' Varian ' + productName;
            if (variant) {
                optionRows.querySelectorAll('tr').forEach(row => {
                    const name = row.querySelector('[name="option_name[]"]').value;
                    const field = row.children[1].querySelector('[data-choice-field]'), value = upper(variant.options[name] || '');
                    field.querySelector('input[type="hidden"]').value = value; field.querySelector('select').value = value;
                });
                variant.components.forEach(appendComponent);
            } else appendComponent();
            updateMeterNames();
        });
        document.getElementById('variantGroupsModal')?.addEventListener('show.bs.modal', () => {
            reset(document.getElementById('variantGroupsForm')); groupRows.innerHTML = groupTemplate;
        });
        document.getElementById('deleteVariantModal').addEventListener('show.bs.modal', event => {
            const variant = variants[event.relatedTarget?.dataset.variantDelete];
            if (!variant) { event.preventDefault(); return; }
            const element = document.getElementById('deleteVariantForm'); reset(element);
            element.elements.variant_id.value = variant.id; document.getElementById('deleteVariantName').textContent = variant.label;
        });
        [form, document.getElementById('variantGroupsForm'), document.getElementById('deleteVariantForm')].filter(Boolean).forEach(element => element.addEventListener('submit', event => {
            if (element.dataset.busy || !element.reportValidity()) { event.preventDefault(); return; }
            element.dataset.busy = '1'; element.querySelector('[type="submit"]').disabled = true;
        }));
        if (variants[<?= $initialVariant ?>]) {
            const trigger = document.createElement('button'); trigger.dataset.variantId = <?= json_encode((string)$initialVariant) ?>;
            bootstrap.Modal.getOrCreateInstance(modal).show(trigger);
        }

    })();
    </script>
<?php endif; ?>

<script>
document.addEventListener('input', e => {
    if (!e.target.matches('[data-uppercase]')) return;
    const start = e.target.selectionStart, end = e.target.selectionEnd;
    e.target.value = e.target.value.toUpperCase();
    if (start !== null) e.target.setSelectionRange(start, end);
});
</script>
