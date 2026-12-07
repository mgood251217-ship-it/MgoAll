<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$base = $base !== '' ? '/' . $base : '';
if (empty($_SESSION['admin_logged_in'])) { header('Location: ' . $base . '/login'); exit; }
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/../controllers/GlobalProductController.php';
$controller = new GlobalProductController();
if (!$controller->canView()) {
    http_response_code(403);
    echo '<div class="alert alert-danger">Halaman ini hanya untuk akun dengan akses ALL.</div>';
    return;
}
$escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
try { $data = $controller->getData(); }
catch (Throwable $e) {
    if ($e instanceof CenterApiException) throw $e;
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    error_log('Global product page: ' . $e->getMessage());
    echo '<div class="alert alert-danger">' . $escape($e instanceof InvalidArgumentException ? $e->getMessage() : 'Produk global belum dapat dimuat. Periksa kelengkapan file dan skema database.') . '</div>';
    return;
}
$_SESSION['global_product_csrf'] = $_SESSION['global_product_csrf'] ?? bin2hex(random_bytes(32));
$csrf = $escape($_SESSION['global_product_csrf']);
$path = $base . '/global-products';
$action = $base . '/action?action=save_global_product';
$global = $data['selected'];
$modalOnly = ($_GET['modal_only'] ?? '') === '1';
header('Cache-Control: no-store');
$filters = [
    'tab' => $data['tab'], 'global_category' => $data['category'], 'global_id' => $data['globalId'],
    'store_id' => $data['store'], 'local_category' => $data['localCategory'], 'product_id' => $data['product']
];
$url = function ($changes = []) use ($path, $filters, $escape) {
    return $escape($path . '?' . http_build_query(array_merge($filters, $changes)));
};
$hidden = function ($except = []) use ($filters, $escape) {
    foreach ($filters as $name => $value) {
        if (!in_array($name, $except, true)) echo '<input type="hidden" name="' . $name . '" value="' . $escape($value) . '">';
    }
};
$creating = !$global && ($_GET['create'] ?? '') === '1';
$connectionLabels = ['linked' => 'Terhubung', 'unlinked' => 'Belum terhubung', 'missing' => 'Master tidak tersedia'];

$modalStart = function ($id, $title, $formId, $command, $size = 'lg') use ($escape, $action, $csrf) { ?>
<div class="modal fade global-product-modal" id="<?= $escape($id) ?>" tabindex="-1" aria-labelledby="<?= $escape($id) ?>Title" aria-hidden="true">
    <div class="modal-dialog modal-<?= $escape($size) ?> modal-dialog-centered modal-dialog-scrollable">
        <form method="post" action="<?= $escape($action) ?>" class="modal-content modal-content-custom" id="<?= $escape($formId) ?>">
            <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="command" value="<?= $escape($command) ?>">
            <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="<?= $escape($id) ?>Title"><?= $escape($title) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
            <div class="modal-body modal-body-custom">
<?php };
$modalEnd = function ($label, $buttonId = '', $disabled = false) use ($escape) { ?>
            </div>
            <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom" <?= $buttonId !== '' ? 'id="' . $escape($buttonId) . '"' : '' ?> <?= $disabled ? 'disabled' : '' ?>><?= $escape($label) ?></button></div>
        </form>
    </div>
</div>
<?php };

?>
<div class="page-header"><h2>Produk Global</h2></div>
<?php foreach (['success', 'error'] as $type): ?>
    <?php if (!empty($_SESSION['global_product_' . $type])): ?>
        <div class="alert alert-<?= $type === 'error' ? 'danger' : 'success' ?>"><?= $escape($_SESSION['global_product_' . $type]) ?></div>
        <?php unset($_SESSION['global_product_' . $type]); ?>
    <?php endif; ?>
<?php endforeach; ?>
<?php if (!$data['ready']): ?>
    <div class="filter-card">Skema Produk Global belum tersedia. Jalankan SQL persiapan Produk Global terlebih dahulu.</div>
<?php else: ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="<?= $data['tab'] === 'prices' ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab' => 'prices']) ?>">Tarif Maklun &amp; Kegagalan</a>
        <a class="<?= $data['tab'] === 'links' ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab' => 'links']) ?>">Hubungkan Produk Lokal</a>
        <a class="<?= $data['tab'] === 'import' ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab' => 'import', 'global_id' => 0, 'product_id' => 0]) ?>">Ambil dari Toko</a>
    </div>
    <?php if ($data['tab'] !== 'import'): ?>
    <div class="filter-card">
        <form method="get" action="<?= $escape($path) ?>" class="filter-form">
            <?php $hidden(['global_category', 'global_id']); ?>
            <div class="form-group">
                <label for="globalCategoryFilter">Kategori</label>
                <select name="global_category" id="globalCategoryFilter" class="form-control" onchange="this.form.elements.global_id.value='0';this.form.submit()">
                    <?php foreach ($data['categories'] as $category): ?>
                        <option value="<?= $escape($category) ?>" <?= $category === $data['category'] ? 'selected' : '' ?>><?= $escape($category ?: 'Tanpa Kategori') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($data['tab'] === 'links'): ?>
            <div class="form-group" style="flex:1">
                <label for="globalProduct"><?= $data['tab'] === 'links' ? 'Produk global tujuan' : 'Produk global' ?></label>
                <select name="global_id" id="globalProduct" class="form-control" onchange="this.form.submit()">
                    <option value="0">Pilih produk</option>
                    <?php foreach ($data['globalOptions'] as $row): ?>
                        <option value="<?= (int)$row['id'] ?>" <?= (int)$row['id'] === $data['globalId'] ? 'selected' : '' ?>><?= $escape($row['name'] . ' (' . $row['unit_type'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php else: ?><input type="hidden" name="global_id" value="0"><?php endif; ?>
        </form>
    </div>

    <?php endif; ?>


    <?php if ($data['tab'] === 'prices'): ?>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#globalProductDataModal" data-global-product-mode="new">Tambah Produk Global</button>
        </div>
        <p id="globalProductModalFeedback" role="status" class="small" hidden></p>
        <div class="table-container"><div class="table-scroll"><table class="table-modern">
            <thead><tr><th>Nama Produk</th><th>Satuan</th><th>Varian</th><th>Cabang Terhubung</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($data['globalOptions'] as $row): ?>
                <?php $summary = $data['catalogSummary'][$row['id']] ?? ['variants' => 0, 'stores' => 0]; ?>
                <tr><td><?= $escape($row['name']) ?></td><td><?= $escape($row['unit_type']) ?></td><td><?= (int)$summary['variants'] ?></td><td><?= (int)$summary['stores'] ?> cabang</td>
                    <td><div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-warning" data-global-product="<?= (int)$row['id'] ?>" data-global-modal="globalProductDataModal" data-global-product-mode="edit">Edit Produk</button>
                        <button type="button" class="btn btn-sm btn-primary" data-global-product="<?= (int)$row['id'] ?>" data-global-modal="globalPricesModal">Maklun &amp; Kegagalan</button>
                        <button type="button" class="btn btn-sm btn-primary" data-global-product="<?= (int)$row['id'] ?>" data-global-modal="globalProvisionModal">Varian / Tambah ke Cabang</button>
                        <?php if ($summary['variants']): ?><button type="button" class="btn btn-sm btn-secondary" data-global-product="<?= (int)$row['id'] ?>" data-global-modal="globalVariantSaleModal">Harga Jual Varian</button><?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$data['globalOptions']): ?><tr><td colspan="5" class="text-center">Belum ada produk pada kategori ini.</td></tr><?php endif; ?>
            </tbody>
        </table></div></div>
        <?php if ($global): ?>
<?php $modalStart('globalProvisionModal', 'Kelola Produk / Varian', 'globalProvisionForm', 'provide_all', 'xl'); ?>
                    <?php $hidden(); ?>

                    <div class="d-flex flex-wrap gap-3 mb-3">
                        <label><input type="radio" name="provide_mode" value="existing" checked> Produk / varian yang sudah ada</label>
                        <label><input type="radio" name="provide_mode" value="new"> Varian baru</label>
                        <?php if ($data['variants']): ?><label><input type="radio" name="provide_mode" value="edit"> Edit varian</label><?php endif; ?>
                    </div>
                    <fieldset id="globalNewVariant" hidden disabled>
                        <fieldset id="globalEditVariant" class="mb-3" hidden disabled>
                            <div class="form-group mb-3"><label for="globalEditVariantId">Varian yang diubah</label>
                                <select id="globalEditVariantId" name="edit_variant_id" class="form-control">
                                    <option value="">Pilih varian</option>
                                    <?php foreach ($data['variants'] as $variant): ?>
                                    <?php $sales = $data['variantSales'][$variant['id']] ?? null; ?>
                                    <option value="<?= (int)$variant['id'] ?>"><?= $escape(GlobalProductController::label($variant['options_json'])) ?> — <?= $sales ? (int)$sales['store_count'] . ' cabang terhubung' : 'Belum terhubung' ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <label class="d-block mb-2"><input type="radio" name="variant_save_scope" value="global" checked> Ubah varian global saja</label>
                            <label class="d-block"><input type="radio" name="variant_save_scope" value="linked"> Ubah juga varian cabang yang terhubung</label>
                        </fieldset>
                    <?php if ($data['variantChoices']): ?>
                        <p class="small mt-3">Pilihan yang sudah digunakan (sebagai panduan):</p>
                        <dl class="mb-3" style="display:grid;grid-template-columns:minmax(90px,max-content) minmax(0,1fr);gap:6px 12px;font-size:.875rem">
                            <?php foreach ($data['variantChoices'] as $optionName => $optionValues): ?>
                                <dt style="font-weight:600"><?= $escape($optionName) ?></dt>
                                <dd style="margin:0;overflow-wrap:anywhere"><?= $escape(implode(', ', $optionValues)) ?></dd>
                            <?php endforeach; ?>
                        </dl>
                    <?php else: ?>
                        <p class="small mt-3">Produk ini belum memiliki pilihan varian.</p>
                    <?php endif; ?>

                        <div id="globalVariantOptionRows" class="d-flex flex-column gap-2 mb-3"></div>
                        <button type="button" id="addGlobalVariantOption" class="btn-secondary-custom">Tambah Baris Pilihan</button>
                        <output id="globalVariantJsonPreview" hidden>{}</output>
                        <datalist id="globalVariantOptionNames">
                            <?php foreach (array_keys($data['variantChoices']) as $optionName): ?><option value="<?= $escape($optionName) ?>"><?php endforeach; ?>
                        </datalist>
                        <script type="application/json" id="globalVariantChoices"><?= json_encode($data['variantChoices'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
                        <script type="application/json" id="globalEditableVariants"><?= json_encode(array_column($data['variants'], 'options_json', 'id'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
                        <template id="globalVariantOptionTemplate">
                            <div class="filter-form" data-variant-option-row>
                                <div class="form-group" style="flex:1"><label>Nama pilihan</label><input name="variant_option_names[]" class="form-control" list="globalVariantOptionNames" maxlength="120" placeholder="Pilih atau ketik nama" style="text-transform:uppercase"></div>
                                <div class="form-group" style="flex:1"><label>Nilai</label><input name="variant_option_values[]" class="form-control" maxlength="240" placeholder="Pilih atau ketik nilai" style="text-transform:uppercase"><datalist></datalist></div>
                                <button type="button" class="btn-secondary-custom" data-remove-option>Hapus Baris</button>
                            </div>
                        </template>

                        <fieldset id="globalNewVariantBranch">
                        <label class="d-block my-3"><input type="checkbox" name="add_to_stores" value="1" checked> Tambahkan juga ke semua cabang yang belum terhubung</label>
                        <fieldset id="globalNewVariantPrice">
                            <div class="form-group mb-3"><label for="globalNewVariantSalePrice">Harga jual varian baru</label><input id="globalNewVariantSalePrice" type="number" name="provide_new_price" class="form-control" min="0.01" max="9999999999999.99" step="0.01" required></div>
                            <div data-provide-new>
                                <label class="mb-2">Nama meteran dan jumlah per produk</label>
                                <div data-provide-recipes class="d-flex flex-column gap-2 mb-2">
                                    <div class="d-flex flex-wrap gap-2" data-provide-recipe>
                                        <input name="provide_new_recipes[0][name]" class="form-control" data-auto-meter maxlength="150" aria-label="Nama meteran" placeholder="Nama meteran" style="flex:2;min-width:160px;text-transform:uppercase" required>
                                        <input name="provide_new_recipes[0][quantity]" type="number" class="form-control" value="1" min="0.0001" max="1000000" step="0.0001" aria-label="Jumlah per produk" style="flex:1;min-width:90px" required>
                                        <button type="button" class="btn btn-sm btn-danger" data-remove-recipe>Hapus</button>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-sm btn-secondary mb-3" data-add-recipe>Tambah Nama Meteran</button>
                            </div>
                        </fieldset>
                        </fieldset>
                    </fieldset>

                    <fieldset id="globalProvideProductPrice">
                    <div class="form-group mb-3">
                        <label for="globalProvidePrice">Harga jual produk baru</label>
                        <input id="globalProvidePrice" type="number" name="provide_price" class="form-control" min="0" max="9999999999999.99" step="0.01" value="<?= $data['variants'] ? '0' : '' ?>" required>
                        <?php if ($data['variants']): ?><small>Produk yang memakai varian menggunakan harga jual tiap varian di bawah.</small><?php endif; ?>
                    </div>
                    </fieldset>
                    <fieldset id="globalExistingVariants">
                    <p class="small mb-3">Produk terhubung: <?= (int)$data['linkedSummary']['products'] ?> produk / <?= (int)$data['linkedSummary']['stores'] ?> cabang.</p>
                    <?php if ($data['variants']): ?>
                    <div class="table-scroll mb-3"><table class="table-modern">
                        <thead><tr><th><input type="checkbox" id="globalProvideAll" class="form-check-input" aria-label="Pilih semua varian" checked></th><th>Varian</th><th>Terhubung</th><th>Harga jual varian baru</th><th>Nama meteran</th></tr></thead>
                        <tbody><?php foreach ($data['variants'] as $variant): ?>
                            <?php
                            $variantId = (int)$variant['id'];
                            $provisionSales = $data['variantSales'][$variantId] ?? null;
                            $recipe = $data['provisionRecipes'][$variantId] ?? [['name' => GlobalProductController::text($global['name'] . ' ' . GlobalProductController::label($variant['options_json'])), 'quantity' => 1]];
                            ?>
                            <tr data-provide-variant="<?= $variantId ?>">
                                <td class="product-selection-cell"><label class="product-selection-hit"><input type="checkbox" class="form-check-input" name="provide_variant_ids[]" value="<?= $variantId ?>" aria-label="Tambahkan <?= $escape(GlobalProductController::label($variant['options_json'])) ?>" checked></label></td>
                                <td><div class="d-flex flex-wrap align-items-center gap-2"><span><?= $escape(GlobalProductController::label($variant['options_json'])) ?></span><button type="button" class="btn btn-sm btn-secondary" data-edit-global-variant="<?= $variantId ?>">Edit</button></div></td>
                                <td><?= $provisionSales ? (int)$provisionSales['variant_count'] . ' varian / ' . (int)$provisionSales['store_count'] . ' cabang' : 'Belum terhubung' ?></td>
                                <td><input type="number" name="provide_variant_prices[<?= $variantId ?>]" class="form-control" min="0.01" max="9999999999999.99" step="0.01" required aria-label="Harga jual <?= $escape(GlobalProductController::label($variant['options_json'])) ?>"></td>
                                <td><details><summary>Atur nama meteran</summary>
                                    <div data-provide-recipes class="d-flex flex-column gap-2 mt-2">
                                    <?php foreach ($recipe as $index => $component): ?>
                                        <div class="d-flex flex-wrap gap-2" data-provide-recipe data-index="<?= (int)$index ?>">
                                            <input name="provide_recipes[<?= $variantId ?>][<?= (int)$index ?>][name]" class="form-control" value="<?= $escape($component['name']) ?>" maxlength="150" aria-label="Nama meteran" placeholder="Nama meteran" style="flex:2;min-width:160px;text-transform:uppercase" required>
                                            <input name="provide_recipes[<?= $variantId ?>][<?= (int)$index ?>][quantity]" type="number" class="form-control" value="<?= $escape($component['quantity']) ?>" min="0.0001" max="1000000" step="0.0001" aria-label="Jumlah per produk" style="flex:1;min-width:90px" required>
                                            <button type="button" class="btn btn-sm btn-danger" data-remove-recipe>Hapus</button>
                                        </div>
                                    <?php endforeach; ?>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-secondary mt-2" data-add-recipe>Tambah Nama Meteran</button>
                                </details></td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                    <?php endif; ?>
                    </fieldset>


<?php $modalEnd('Tambahkan ke Semua Cabang', '', false); ?>
<?php $modalStart('globalPricesModal', 'Tarif Maklun & Kegagalan', 'globalPricesForm', 'prices', 'xl'); ?>
                    <?php $hidden(); ?>


                    <div class="filter-form mb-3">
                        <div class="form-group" style="flex:1">
                            <label for="globalMaklunPrice">Harga maklun per <?= $escape($global['unit_type']) ?></label>
                            <input id="globalMaklunPrice" type="number" name="maklun_price" class="form-control" value="<?= $escape($global['maklun_price']) ?>" min="0" max="9999999999999.99" step="0.01" required>
                        </div>
                        <?php if ($data['failureReady']): ?>
                            <div class="form-group" style="flex:1">
                                <label for="globalFailurePrice">Harga kegagalan per <?= $escape($global['unit_type']) ?></label>
                                <input id="globalFailurePrice" type="number" name="failed_price" class="form-control" value="<?= $escape($global['failed_price']) ?>" min="0" max="9999999999999.99" step="0.01" required>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if (!$data['failureReady']): ?>
                        <p>Jalankan <code>center/utils/global_failure_prices.sql</code> sekali untuk menyiapkan harga kegagalan global.</p>
                    <?php elseif (!$data['variantFailureReady']): ?>
                        <p>Untuk tarif kegagalan khusus varian, jalankan <code>center/utils/global_variant_failure_prices.sql</code> sekali.</p>
                    <?php endif; ?>
                    <?php if ($data['variants']): ?>
                        <p>Harga varian yang kosong mengikuti harga produk masing-masing.</p>
                        <div class="table-scroll mb-3">
                            <table class="table-modern">
                                <thead><tr><th>Varian</th><th>Harga maklun</th><th>Harga kegagalan</th></tr></thead>
                                <tbody>
                                <?php foreach ($data['variants'] as $variant): ?>
                                    <tr>
                                        <td><?= $escape(GlobalProductController::label($variant['options_json'])) ?></td>
                                        <td><input type="number" class="form-control" name="variant_prices[<?= (int)$variant['id'] ?>]" value="<?= $escape($variant['maklun_price'] ?? '') ?>" placeholder="Ikuti produk" min="0" max="9999999999999.99" step="0.01"></td>
                                        <td>
                                            <?php if ($data['variantFailureReady']): ?>
                                                <input type="number" class="form-control" name="variant_failure_prices[<?= (int)$variant['id'] ?>]" value="<?= $escape($variant['failed_price'] ?? '') ?>" placeholder="Ikuti produk" min="0" max="9999999999999.99" step="0.01">
                                            <?php else: ?>
                                                Belum tersedia
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>


<?php $modalEnd('Simpan Harga', '', false); ?>
<?php if ($data['variants']): ?>
<?php $modalStart('globalVariantSaleModal', 'Harga Jual Varian Semua Cabang', 'globalVariantSaleForm', 'variant_sale_prices', 'xl'); ?>
<p>Centang varian yang harganya ingin diterapkan ke seluruh cabang yang terhubung.</p>
                        <?php $hidden(); ?>

                        <div class="table-scroll mb-3"><table class="table-modern">
                            <thead><tr><th>Ubah</th><th>Varian</th><th>Harga saat ini</th><th>Terhubung</th><th>Harga baru</th></tr></thead>
                            <tbody>
                            <?php foreach ($data['variants'] as $variant): ?>
                                <?php $sales = $data['variantSales'][$variant['id']] ?? null; $samePrice = $sales && (string)$sales['min_price'] === (string)$sales['max_price']; ?>
                                <tr>
                                    <td class="product-selection-cell"><label class="product-selection-hit"><input type="checkbox" class="form-check-input" name="sale_variant_ids[]" value="<?= (int)$variant['id'] ?>" data-price-input="variantSalePrice<?= (int)$variant['id'] ?>" aria-label="Ubah harga <?= $escape(GlobalProductController::label($variant['options_json'])) ?>" <?= !$sales ? 'disabled' : '' ?>></label></td>
                                    <td><?= $escape(GlobalProductController::label($variant['options_json'])) ?></td>
                                    <td><?= $sales ? $escape(format_rupiah($sales['min_price']) . ($samePrice ? '' : ' - ' . format_rupiah($sales['max_price']))) : '-' ?></td>
                                    <td><?= $sales ? (int)$sales['variant_count'] . ' varian / ' . (int)$sales['store_count'] . ' cabang' : 'Belum terhubung' ?></td>
                                    <td><input type="number" class="form-control" id="variantSalePrice<?= (int)$variant['id'] ?>" name="variant_sale_prices[<?= (int)$variant['id'] ?>]" value="<?= $samePrice ? $escape($sales['min_price']) : '' ?>" placeholder="Harga jual baru" min="0.01" max="9999999999999.99" step="0.01" disabled></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table></div>


<?php $modalEnd('Terapkan Harga ke Semua Cabang', 'saveGlobalVariantSales', true); ?>
<?php endif; ?>

        <?php endif; ?>
<?php $modalStart('globalProductDataModal', 'Data Produk Global', 'globalProductDataForm', 'save', 'lg'); ?>
                    <?php $hidden(); ?>

                    <div class="filter-form mb-3">
                        <div class="form-group" style="flex:2"><label for="globalName">Nama produk</label><input id="globalName" name="name" class="form-control" value="<?= $escape($global['name'] ?? '') ?>" maxlength="255" required></div>
                        <div class="form-group"><label for="globalCategory">Kategori</label><input id="globalCategory" name="category" class="form-control" value="<?= $escape($global['category'] ?? $data['category']) ?>" maxlength="255"></div>
                        <div class="form-group"><label for="globalUnit">Satuan</label><input id="globalUnit" name="unit_type" class="form-control" value="<?= $escape($global['unit_type'] ?? 'PCS') ?>" maxlength="10" required list="globalUnits"><datalist id="globalUnits"><option value="PCS"><option value="M"><option value="CM"><option value="KG"><option value="MENIT"></datalist></div>
                    </div>
                    <div class="form-group mb-3">
                        <label for="globalTrackStock">Kelola stok</label>
                        <select id="globalTrackStock" name="track_stock" class="form-control" required <?= !$data['globalStockTrackingReady'] ? 'disabled' : '' ?>>
                            <option value="1" <?= (int)($global['track_stock'] ?? 1) === 1 ? 'selected' : '' ?>>Stok terbatas</option>
                            <option value="0" <?= (int)($global['track_stock'] ?? 1) === 0 ? 'selected' : '' ?>>Tanpa batas</option>
                        </select>
                        <?php if (!$data['globalStockTrackingReady']): ?><small>Jalankan <code>center/utils/global_product_stock.sql</code> untuk menyiapkan kelola stok global dari toko 5.</small><?php endif; ?>
                    </div>
                    <?php if ($global): ?>
                        <div class="mb-3" id="globalSaveScope">
                            <label class="d-block mb-2"><input type="radio" name="save_scope" value="global" checked> Ubah produk global saja</label>
                            <label class="d-block"><input type="radio" name="save_scope" value="linked"> Ubah juga produk yang terhubung</label>
                        </div>
                        <fieldset id="globalPropagationFields" class="mb-3" disabled hidden>
                            <p><?= (int)$data['linkedSummary']['products'] ?> produk di <?= (int)$data['linkedSummary']['stores'] ?> cabang terhubung. Centang kolom yang ingin diterapkan.</p>
                            <div class="d-flex flex-wrap gap-3 mb-3">
                                <label><input type="checkbox" name="linked_fields[]" value="name" checked> Nama produk</label>
                                <label><input type="checkbox" name="linked_fields[]" value="category"> Kategori</label>
                                <label><input type="checkbox" name="linked_fields[]" value="unit_type"> Satuan</label>
                                <label><input type="checkbox" name="linked_fields[]" value="track_stock" <?= !$data['stockTrackingReady'] || !$data['globalStockTrackingReady'] ? 'disabled' : '' ?>> Kelola stok</label>
                            </div>
                            <p class="small">Nama, kategori, satuan, dan kelola stok memakai isian di atas. Kategori yang belum ada di cabang akan dibuat.</p>
                            <div class="filter-form">
                                <div class="form-group">
                                    <label><input type="checkbox" name="linked_fields[]" value="price" data-enable="globalLinkedPrice"> Harga jual</label>
                                    <input id="globalLinkedPrice" type="number" name="linked_price" class="form-control" min="0" max="9999999999999.99" step="0.01" placeholder="Harga jual semua produk terhubung" disabled>
                                </div>
                            </div>
                        </fieldset>
                    <?php endif; ?>


<?php $modalEnd('Simpan Data Produk', '', false); ?>
    <?php elseif ($data['tab'] === 'import'): ?>
        <div class="filter-card">
            <h3>Ambil Produk dari Toko</h3>
            <form method="get" action="<?= $escape($path) ?>" class="filter-form">
                <input type="hidden" name="tab" value="import"><input type="hidden" name="global_id" value="0">
                <div class="form-group"><label for="importGlobalStore">Toko sumber</label>
                    <select id="importGlobalStore" name="store_id" class="form-control" onchange="this.form.elements.local_category.selectedIndex=0;this.form.elements.product_id.value='0';this.form.submit()">
                        <?php foreach ($data['stores'] as $store): ?><option value="<?= (int)$store['store_id'] ?>" <?= (int)$store['store_id'] === $data['store'] ? 'selected' : '' ?>><?= $escape($store['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label for="importGlobalCategory">Kategori sumber</label>
                    <select id="importGlobalCategory" name="local_category" class="form-control" onchange="this.form.elements.product_id.value='0';this.form.submit()">
                        <?php foreach ($data['localCategories'] as $category): ?><option value="<?= $escape($category) ?>" <?= $category === $data['localCategory'] ? 'selected' : '' ?>><?= $escape($category ?: 'Tanpa Kategori') ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="flex:1"><label for="importGlobalProduct">Produk sumber yang belum terhubung</label>
                    <select id="importGlobalProduct" name="product_id" class="form-control" onchange="this.form.submit()">
                        <option value="0">Pilih produk sumber</option>
                        <?php foreach ($data['localOptions'] as $row): ?>
                            <?php if (empty($row['global_product_id'])): ?><option value="<?= (int)$row['product_id'] ?>" <?= (int)$row['product_id'] === $data['product'] ? 'selected' : '' ?>><?= $escape('#' . $row['product_id'] . ' - ' . $row['name'] . ' (' . $row['unit_type'] . ')') ?></option><?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
        <?php if ($data['importSource']): ?>
            <?php $source = $data['importSource']; ?>
            <div class="filter-card">
                <h3><?= $escape($source['name']) ?></h3>
                <p><?= $escape(($source['category'] ?: 'Tanpa Kategori') . ' / ' . GlobalProductController::unit($source['unit_type'])) ?><br>Kelola stok: <?= tracksStock($source) ? 'Stok terbatas' : 'Tanpa batas' ?></p>
                <p>Tarif maklun dan kegagalan pada master baru dimulai dari <strong>0</strong>. Produk sumber dan variannya otomatis dihubungkan.</p>
                <?php if ($data['localVariants']): ?>
                    <div class="table-scroll mb-3"><table class="table-modern">
                        <thead><tr><th>Varian yang diambil</th><th>Harga jual sumber</th></tr></thead>
                        <tbody><?php foreach ($data['localVariants'] as $variant): ?><tr><td><?= $escape(GlobalProductController::label($variant['options_json'])) ?></td><td><?= format_rupiah($variant['price']) ?></td></tr><?php endforeach; ?></tbody>
                    </table></div>
                <?php else: ?><p>Produk sumber tidak memiliki varian.</p><?php endif; ?>
                <?php if (!empty($source['global_product_id'])): ?>
                    <p>Produk sumber sudah memiliki hubungan global. Kelola melalui tab Hubungkan Produk Lokal.</p>
                <?php elseif ($data['importDuplicate']): ?>
                    <p>Produk global dengan nama, kategori, dan satuan yang sama sudah ada: <strong><?= $escape($data['importDuplicate']['name']) ?></strong>.</p>
                    <a class="btn-secondary-custom" href="<?= $url(['tab' => 'links', 'global_id' => $data['importDuplicate']['id'], 'global_category' => $data['importDuplicate']['category']]) ?>">Hubungkan ke Produk Global Ini</a>
                <?php elseif (!$data['globalStockTrackingReady']): ?><p>Siapkan pengaturan kelola stok produk global terlebih dahulu.</p>
                <?php else: ?>
                    <button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#globalImportModal" >Tambahkan Produk dan Varian ke Global</button>
<?php $modalStart('globalImportModal', 'Ambil Produk dari Toko', 'globalImportForm', 'import_product', 'lg'); ?>
<p><strong><?= $escape($source['name']) ?></strong></p><p>Produk dan variannya diambil ke master global. Tarif maklun dan kegagalan dimulai dari 0.</p>

                        <input type="hidden" name="tab" value="import"><input type="hidden" name="global_id" value="0">
                        <input type="hidden" name="store_id" value="<?= (int)$data['store'] ?>"><input type="hidden" name="product_id" value="<?= (int)$data['product'] ?>">
                        <input type="hidden" name="local_category" value="<?= $escape($data['localCategory']) ?>">


<?php $modalEnd('Tambahkan ke Global', '', false); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="filter-card">
            <form method="get" action="<?= $escape($path) ?>" class="filter-form">
                <?php $hidden(['store_id', 'local_category', 'product_id']); ?>
                <div class="form-group">
                    <label for="globalStore">Toko</label>
                    <select id="globalStore" class="form-control" name="store_id" onchange="this.form.elements.local_category.selectedIndex=0;this.form.elements.product_id.value='0';this.form.submit()">
                        <?php foreach ($data['stores'] as $store): ?><option value="<?= (int)$store['store_id'] ?>" <?= (int)$store['store_id'] === $data['store'] ? 'selected' : '' ?>><?= $escape($store['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="localCategory">Kategori lokal</label>
                    <select name="local_category" id="localCategory" class="form-control" onchange="this.form.elements.product_id.value='0';this.form.submit()">
                        <?php foreach ($data['localCategories'] as $category): ?><option value="<?= $escape($category) ?>" <?= $category === $data['localCategory'] ? 'selected' : '' ?>><?= $escape($category ?: 'Tanpa Kategori') ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="flex:1">
                    <label for="localProduct">Produk lokal</label>
                    <select id="localProduct" class="form-control" name="product_id" onchange="this.form.submit()">
                        <option value="0">Pilih produk lokal</option>
                        <?php foreach ($data['localOptions'] as $product): ?>
                            <option value="<?= (int)$product['product_id'] ?>" <?= (int)$product['product_id'] === $data['product'] ? 'selected' : '' ?>>
                                <?= $escape($product['name'] . ' (' . $product['unit_type'] . ') - ' . $connectionLabels[$product['global_status']] . ($product['global_name'] !== null ? ': ' . $product['global_name'] : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
            <p class="mt-3"><?= $data['linkedCount'] ?> dari <?= $data['productCount'] ?> produk toko ini sudah terhubung ke master global.</p>
            <p><?= $data['productCount'] - $data['linkedCount'] ?> produk masih perlu dihubungkan.</p>
            <?php if ($data['local']): ?>
                <?php $currentGlobal = $data['local']['global_name']; ?>
                <p class="mt-3">
                    Status: <strong style="color:var(<?= $currentGlobal !== null ? '--color-success' : '--color-warning' ?>)"><?= $connectionLabels[$data['local']['global_status']] ?></strong>
                    <?php if ($currentGlobal !== null): ?><br>Produk global: <strong><?= $escape($currentGlobal) ?></strong><?php endif; ?>
                </p>
                <?php if ($global): ?>
                    <button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#globalLinkModal" >Atur Hubungan</button>
<?php $modalStart('globalLinkModal', 'Atur Hubungan Produk Global', 'globalProductLinkForm', 'link', 'lg'); ?>
                        <?php $hidden(); ?>

                        <p>Hubungkan ke <strong><?= $escape($global['name']) ?></strong> (<?= $escape($global['unit_type']) ?>).</p>
                        <?php if ($data['localVariants']): ?>
                            <div class="table-scroll mb-3"><table class="table-modern">
                                <thead><tr><th>Varian lokal</th><th>Varian global</th></tr></thead>
                                <tbody>
                                <?php foreach ($data['localVariants'] as $localVariant): ?>
                                    <tr><td><?= $escape(GlobalProductController::label($localVariant['options_json'])) ?></td><td><select class="form-control" name="variant_links[<?= (int)$localVariant['id'] ?>]">
                                        <option value="">Ikuti harga produk global</option>
                                        <?php foreach ($data['variants'] as $variant): ?><option value="<?= (int)$variant['id'] ?>" <?= (int)$variant['id'] === (int)$localVariant['global_variant_id'] ? 'selected' : '' ?>><?= $escape(GlobalProductController::label($variant['options_json'])) ?></option><?php endforeach; ?>
                                    </select></td></tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table></div>
                        <?php endif; ?>


<?php $modalEnd('Simpan Hubungan', '', false); ?>
                <?php else: ?><p>Pilih produk global tujuan di atas.</p><?php endif; ?>
                <?php if ($currentGlobal !== null): ?>
                    <button type="button" class="btn-secondary-custom" data-bs-toggle="modal" data-bs-target="#globalUnlinkModal" >Lepaskan Hubungan</button>
<?php $modalStart('globalUnlinkModal', 'Lepaskan Hubungan Produk', 'globalProductUnlinkForm', 'link', 'lg'); ?>
<p>Lepaskan hubungan produk <strong><?= $escape($data['local']['name']) ?></strong> dari master global?</p>
                        <?php $hidden(['global_id']); ?>
                        <input type="hidden" name="global_id" value="0">


<?php $modalEnd('Lepaskan Hubungan', '', false); ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if ($data['store']): ?>
<button type="button" class="btn-secondary-custom" data-bs-toggle="modal" data-bs-target="#globalMatchModal" >Hubungkan Nama yang Sama</button>
<?php $modalStart('globalMatchModal', 'Hubungkan Nama yang Sama', 'globalProductMatchForm', 'match', 'lg'); ?>
                    <?php $hidden(); ?>

                    <p>Produk yang belum terhubung dicocokkan berdasarkan nama, kategori, dan satuan. Varian yang sama ikut dihubungkan.</p>
                    <label class="d-block mb-3"><input type="checkbox" name="all_stores" value="1"> Terapkan ke semua cabang</label>


<?php $modalEnd('Hubungkan', '', false); ?>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>


<script type="application/json" id="globalProductModalContext"><?= json_encode(['product' => $global, 'category' => $data['category'], 'creating' => $creating, 'ready' => $data['ready'], 'tab' => $data['tab']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php if (!$modalOnly): ?>
<script>
function initializeGlobalProductModals() {
    const context = JSON.parse(document.getElementById('globalProductModalContext').textContent);

(() => {
    const scope = document.getElementById('globalSaveScope');
    const fields = document.getElementById('globalPropagationFields');
    if (!scope || !fields) return;
    function updateFields() {
        const apply = scope.querySelector('input:checked').value === 'linked';
        fields.disabled = !apply;
        fields.hidden = !apply;
        fields.querySelectorAll('[data-enable]').forEach(checkbox => {
            const input = document.getElementById(checkbox.dataset.enable);
            input.disabled = !apply || !checkbox.checked || checkbox.disabled;
            input.required = !input.disabled;
        });
    }
    scope.addEventListener('change', updateFields);
    fields.addEventListener('change', updateFields);
    updateFields();
})();



(() => {
    const form = document.getElementById('globalProvisionForm');
    if (!form) return;
    const rows = [...form.querySelectorAll('[data-provide-variant]')];
    const all = document.getElementById('globalProvideAll');
    const submit = form.querySelector('button[type="submit"]');
    const existing = document.getElementById('globalExistingVariants');
    const creating = document.getElementById('globalNewVariant');
    const newPrice = document.getElementById('globalNewVariantPrice');
    const productPrice = document.getElementById('globalProvideProductPrice');
    const editing = document.getElementById('globalEditVariant');
    const editSelect = document.getElementById('globalEditVariantId');
    const newBranch = document.getElementById('globalNewVariantBranch');
    const variants = JSON.parse(document.getElementById('globalEditableVariants').textContent);
    function update() {
        const isNew = form.elements.provide_mode.value === 'new';
        const isEdit = form.elements.provide_mode.value === 'edit';
        const toStores = !isEdit && (!isNew || form.elements.add_to_stores.checked);
        form.elements.command.value = isEdit ? 'edit_variant' : isNew ? 'add_variant' : 'provide_all';
        existing.hidden = isNew || isEdit; existing.disabled = isNew || isEdit;
        creating.hidden = !isNew && !isEdit; creating.disabled = !isNew && !isEdit;
        editing.hidden = !isEdit; editing.disabled = !isEdit;
        newBranch.hidden = isEdit; newBranch.disabled = isEdit;
        creating.querySelectorAll('[name="variant_option_names[]"]').forEach(input => { input.readOnly = isEdit; });
        creating.querySelectorAll('[data-remove-option],#addGlobalVariantOption').forEach(button => { button.hidden = isEdit; });
        newPrice.hidden = !toStores; newPrice.disabled = !toStores;
        productPrice.hidden = !toStores || isNew || rows.length > 0; productPrice.disabled = !toStores;
        if ((isNew || rows.length > 0) && !form.elements.provide_price.value) form.elements.provide_price.value = '0';
        const checked = rows.filter(row => row.querySelector('[name="provide_variant_ids[]"]').checked);
        rows.forEach(row => {
            const selected = row.querySelector('[name="provide_variant_ids[]"]').checked;
            row.querySelectorAll('input:not([type="checkbox"]),button:not([data-edit-global-variant])').forEach(input => { input.disabled = !selected; });
        });
        if (all) { all.checked = checked.length === rows.length; all.indeterminate = checked.length > 0 && checked.length < rows.length; }
        submit.disabled = isEdit ? !editSelect.value || form.dataset.variantReady !== '1' : isNew ? form.dataset.variantReady !== '1' : rows.length > 0 && checked.length === 0;
        submit.textContent = isEdit ? 'Simpan Perubahan Varian' : isNew ? (toStores ? 'Tambah Varian ke Global dan Semua Cabang' : 'Tambah Varian Global') : 'Tambahkan ke Semua Cabang';
    }
    const loadVariant = () => form.dispatchEvent(new CustomEvent('load-variant-options', { detail: editSelect.value && variants[editSelect.value] ? JSON.parse(variants[editSelect.value]) : {} }));
    editSelect.addEventListener('change', loadVariant);
    all?.addEventListener('change', () => { rows.forEach(row => { row.querySelector('[name="provide_variant_ids[]"]').checked = all.checked; }); update(); });
    form.addEventListener('change', event => {
        if (event.target.name === 'provide_mode') {
            if (event.target.value === 'edit') loadVariant();
            else if (event.target.value === 'new') form.dispatchEvent(new CustomEvent('load-variant-options', { detail: {} }));
        }
        if (['checkbox', 'radio'].includes(event.target.type)) update();
    });
    form.addEventListener('variant-options-change', event => {
        form.dataset.variantReady = Object.keys(event.detail).length ? '1' : '0';
        const name = form.querySelector('[data-auto-meter]');
        if (name && !name.dataset.manual) name.value = [context.product?.name || '', ...Object.values(event.detail)].join(' ').toUpperCase().slice(0, 150);
        update();
    });
    form.addEventListener('input', event => { if (event.target.matches('[data-auto-meter]')) event.target.dataset.manual = '1'; });
    form.addEventListener('click', event => {
        const edit = event.target.closest('[data-edit-global-variant]');
        if (edit) {
            form.querySelector('[name="provide_mode"][value="edit"]').checked = true;
            editSelect.value = edit.dataset.editGlobalVariant; loadVariant(); update(); creating.scrollIntoView({ block: 'nearest' });
            return;
        }
        const remove = event.target.closest('[data-remove-recipe]');
        if (remove) { remove.closest('[data-provide-recipe]').remove(); return; }
        const add = event.target.closest('[data-add-recipe]');
        if (!add) return;
        const row = add.closest('[data-provide-variant],[data-provide-new]'), list = row.querySelector('[data-provide-recipes]');
        const prefix = row.hasAttribute('data-provide-new') ? 'provide_new_recipes' : `provide_recipes[${row.dataset.provideVariant}]`;
        const index = Number(list.dataset.sequence || 0) + 1;
        list.dataset.sequence = index;
        const recipe = document.createElement('div'); recipe.className = 'd-flex flex-wrap gap-2'; recipe.dataset.provideRecipe = '';
        const name = document.createElement('input'); name.className = 'form-control'; name.name = `${prefix}[new${index}][name]`;
        name.placeholder = 'Nama meteran'; name.setAttribute('aria-label', 'Nama meteran'); name.maxLength = 150; name.required = true; name.style.cssText = 'flex:2;min-width:160px;text-transform:uppercase';
        const quantity = document.createElement('input'); quantity.className = 'form-control'; quantity.type = 'number'; quantity.name = `${prefix}[new${index}][quantity]`;
        quantity.value = '1'; quantity.min = '0.0001'; quantity.max = '1000000'; quantity.step = '0.0001'; quantity.required = true; quantity.setAttribute('aria-label', 'Jumlah per produk'); quantity.style.cssText = 'flex:1;min-width:90px';
        const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-sm btn-danger'; button.dataset.removeRecipe = ''; button.textContent = 'Hapus';
        recipe.append(name, quantity, button); list.append(recipe); name.focus();
    });
    form.addEventListener('submit', event => {
        if (form.dataset.busy) { event.preventDefault(); return; }
        form.dataset.busy = '1'; submit.disabled = true; submit.textContent = 'Menyimpan...';
    });
    update();
})();



(() => {
    const form = document.getElementById('globalVariantSaleForm');
    if (!form) return;
    const checks = [...form.querySelectorAll('[data-price-input]')];
    const button = document.getElementById('saveGlobalVariantSales');
    function update() {
        checks.forEach(check => {
            const input = document.getElementById(check.dataset.priceInput);
            input.disabled = !check.checked || check.disabled;
            input.required = !input.disabled;
        });
        button.disabled = !checks.some(check => check.checked && !check.disabled);
    }
    form.addEventListener('change', update);
    update();
})();



(() => {
    const rows = document.getElementById('globalVariantOptionRows');
    if (!rows) return;
    const template = document.getElementById('globalVariantOptionTemplate');
    const add = document.getElementById('addGlobalVariantOption');
    const preview = document.getElementById('globalVariantJsonPreview');
    const form = rows.closest('form');
    const choices = JSON.parse(document.getElementById('globalVariantChoices').textContent);
    const normalize = value => value.trim().replace(/\s+/g, ' ').toUpperCase();
    let sequence = 0;
    function update() {
        const options = Object.create(null);
        const seen = new Set();
        [...rows.children].forEach(row => {
            const name = row.querySelector('[name="variant_option_names[]"]');
            const value = row.querySelector('[name="variant_option_values[]"]');
            const key = normalize(name.value), text = normalize(value.value);
            name.required = !!text;
            value.required = !!key;
            name.setCustomValidity(key && seen.has(key) ? 'Nama pilihan tidak boleh berulang.' : '');
            if (key) seen.add(key);
            if (key && text) options[key] = text;
            row.querySelector('datalist').replaceChildren(...(choices[key] || []).map(choice => new Option(choice, choice)));
        });
        preview.textContent = JSON.stringify(options);
        form.dispatchEvent(new CustomEvent('variant-options-change', { detail: options }));
        add.disabled = rows.children.length >= 8;
    }
    function addRow(name = '', value = '') {
        if (rows.children.length >= 8) return;
        const row = template.content.firstElementChild.cloneNode(true);
        const inputs = row.querySelectorAll('input');
        const labels = row.querySelectorAll('label');
        const id = ++sequence;
        inputs[0].id = `globalOptionName${id}`; labels[0].htmlFor = inputs[0].id;
        inputs[1].id = `globalOptionValue${id}`; labels[1].htmlFor = inputs[1].id;
        row.querySelector('datalist').id = `globalOptionValues${id}`;
        inputs[1].setAttribute('list', `globalOptionValues${id}`);
        inputs[0].value = name; inputs[1].value = value;
        rows.append(row);
        update();
    }
    rows.addEventListener('input', update);
    rows.addEventListener('change', event => {
        if (event.target.matches('input')) event.target.value = normalize(event.target.value);
        update();
    });
    rows.addEventListener('click', event => {
        if (!event.target.closest('[data-remove-option]')) return;
        const row = event.target.closest('[data-variant-option-row]');
        if (rows.children.length === 1) row.querySelectorAll('input').forEach(input => { input.value = ''; });
        else row.remove();
        update();
    });
    add.addEventListener('click', () => addRow());
    form.addEventListener('load-variant-options', event => {
        rows.replaceChildren();
        const options = Object.entries(event.detail);
        if (options.length) options.forEach(([name, value]) => addRow(name, value));
        else addRow();
    });
    addRow();
})();


(() => {
    const globalProduct = context.product;
    document.querySelectorAll('.global-product-modal').forEach(modal => {
        document.body.append(modal);
        if (globalProduct && ['globalPricesModal', 'globalProvisionModal', 'globalVariantSaleModal'].includes(modal.id)) modal.querySelector('.modal-title-custom').textContent += ' / ' + globalProduct.name;
        const form = modal.querySelector('form'), submit = form.querySelector('[type="submit"]');
        const submitLabel = submit.textContent;
        const recipes = [...form.querySelectorAll('[data-provide-recipes]')].map(list => ({ list, html: list.innerHTML }));
        modal.addEventListener('show.bs.modal', event => {
            for (const { list, html } of recipes) { list.innerHTML = html; delete list.dataset.sequence; }
            form.reset(); delete form.dataset.busy; submit.textContent = submitLabel; submit.disabled = false;
            if (form.id === 'globalProvisionForm') {
                const mode = event.relatedTarget?.dataset.globalMode || 'existing';
                const control = form.querySelector(`[name="provide_mode"][value="${mode}"]`) || form.querySelector('[name="provide_mode"][value="existing"]');
                control.checked = true;
                form.elements.edit_variant_id.value = event.relatedTarget?.dataset.globalVariant || '';
                control.dispatchEvent(new Event('change', { bubbles: true }));
            } else if (form.id === 'globalVariantSaleForm') {
                form.dispatchEvent(new Event('change'));
            } else if (form.id === 'globalProductDataForm') {
                const editing = event.relatedTarget?.dataset.globalProductMode === 'edit' && globalProduct;
                form.elements.global_id.value = editing ? globalProduct.id : 0;
                form.elements.name.value = editing ? globalProduct.name : '';
                form.elements.category.value = editing ? globalProduct.category : context.category;
                form.elements.unit_type.value = editing ? globalProduct.unit_type : 'PCS';
                form.elements.track_stock.value = editing ? String(globalProduct.track_stock ?? 1) : '1';
                document.getElementById('globalProductDataModalTitle').textContent = editing ? 'Edit Produk Global' : 'Tambah Produk Global';
                const scope = document.getElementById('globalSaveScope');
                if (scope) {
                    scope.hidden = !editing;
                    scope.querySelectorAll('input').forEach(input => { input.disabled = !editing; });
                    scope.dispatchEvent(new Event('change'));
                }
            }
        });
        if (form.id !== 'globalProvisionForm') form.addEventListener('submit', event => {
            if (form.dataset.busy || !form.reportValidity()) { event.preventDefault(); return; }
            form.dataset.busy = '1'; submit.disabled = true;
        });
    });
    if (context.creating && context.ready && context.tab === 'prices') bootstrap.Modal.getOrCreateInstance(document.getElementById('globalProductDataModal')).show();
})();


}
initializeGlobalProductModals();
</script>
<?php if ($data['tab'] === 'prices'): ?>
<script>
(() => {
    let loadedId = Number(JSON.parse(document.getElementById('globalProductModalContext').textContent).product?.id || 0);
    let request = null;
    const feedback = document.getElementById('globalProductModalFeedback');
    document.querySelectorAll('[data-global-product][data-global-modal]').forEach(button => button.addEventListener('click', async () => {
        request?.abort();
        const current = new AbortController(); request = current;
        const id = Number(button.dataset.globalProduct), label = button.textContent;
        button.disabled = true; button.textContent = 'Memuat...';
        feedback.hidden = false; feedback.className = 'small text-muted'; feedback.textContent = 'Memuat data produk...'; feedback.setAttribute('role', 'status');
        try {
            if (loadedId !== id) {
                const url = new URL(<?= json_encode($path, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, location.origin);
                url.search = new URLSearchParams({
                    tab: 'prices', global_id: String(id), global_category: <?= json_encode($data['category'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    store_id: <?= json_encode((string)$data['store']) ?>, modal_only: '1'
                });
                const response = await centerFetch(url, { signal: current.signal, cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                if (request !== current) return;
                const context = page.getElementById('globalProductModalContext');
                if (!response.ok || !context) throw new Error(page.querySelector('.alert')?.textContent || 'Data produk belum dapat dimuat. Muat ulang halaman lalu coba lagi.');
                const data = JSON.parse(context.textContent);
                if (Number(data.product?.id) !== id || !page.getElementById(button.dataset.globalModal)) throw new Error('Data produk yang dimuat tidak sesuai. Muat ulang halaman.');
                document.querySelectorAll('.global-product-modal').forEach(modal => { bootstrap.Modal.getInstance(modal)?.dispose(); modal.remove(); });
                document.getElementById('globalProductModalContext').remove();
                page.querySelectorAll('.global-product-modal').forEach(modal => document.body.append(document.importNode(modal, true)));
                document.body.append(document.importNode(context, true));
                initializeGlobalProductModals(); loadedId = id;
            }
            if (request !== current) return;
            const modal = document.getElementById(button.dataset.globalModal);
            modal.addEventListener('hidden.bs.modal', () => { if (button.isConnected) button.focus(); }, { once: true });
            bootstrap.Modal.getOrCreateInstance(modal).show(button);
            feedback.hidden = true;
        } catch (error) {
            if (request === current && error.name !== 'AbortError') { feedback.hidden = false; feedback.className = 'small text-danger'; feedback.setAttribute('role', 'alert'); feedback.textContent = error.message || 'Gagal memuat data produk. Coba lagi.'; }
        } finally {
            button.disabled = false; button.textContent = label;
            if (request === current) request = null;
        }
    }));
})();
</script>
<?php endif; ?>
<?php endif; ?>
