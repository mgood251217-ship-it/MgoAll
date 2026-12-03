<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: /login");
    exit;
}

require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../functions/helpers.php';
require_once __DIR__ . '/../controllers/ProductController.php';

$access = isset($_SESSION['admin_logged_in']['access']) ? startEnk('dek', $_SESSION['admin_logged_in']['access']) : '';

require_once __DIR__ . '/../controllers/AdministratorAccessController.php';
$administratorAccess = new AdministratorAccessController($koneksi);
$canProductAction = function ($action) use ($administratorAccess) {
    foreach ($administratorAccess->requiredFor($action, []) as $permission) if (!$administratorAccess->can($permission)) return false;
    return true;
};
$controller = new ProductController($koneksi);
$data = $controller->getIndexData($access);
$_SESSION['category_csrf'] = $_SESSION['category_csrf'] ?? bin2hex(random_bytes(32));
$returnFilters = [
    'store_id' => $data['current_store_id'],
    'category_id' => $data['current_category_id'],
    'search' => $data['search'],
    'limit' => $data['limit'],
    'page' => $data['current_page'],
];
$returnInputs = '';
foreach ($returnFilters as $key => $value) {
    $returnInputs .= '<input type="hidden" name="return_filters[' . $key . ']" value="' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '">';
}

$_SESSION['product_migration_csrf'] = $_SESSION['product_migration_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['product_cache_csrf'] = $_SESSION['product_cache_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['product_category_csrf'] = $_SESSION['product_category_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['finishing_migration_csrf'] = $_SESSION['finishing_migration_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['product_finishing_csrf'] = $_SESSION['product_finishing_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['product_copy_csrf'] = $_SESSION['product_copy_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['finishing_copy_csrf'] = $_SESSION['finishing_copy_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['product_add_csrf'] = $_SESSION['product_add_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['global_product_csrf'] = $_SESSION['global_product_csrf'] ?? bin2hex(random_bytes(32));
?>



<style>[data-center-access="denied"] { display: none !important; }</style>
<div class="page-header">
    <h2>Data Produk & Finishing</h2>
    <div class="migrated-style-88">
        <?php if ($administratorAccess->isAll() && $canProductAction('refresh_product_cache')): ?>
            <form method="post" action="/action?action=refresh_product_cache" style="display:inline-flex" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Memperbarui semua cabang...';">
                <input type="hidden" name="scope" value="all">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['product_cache_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <?= $returnInputs ?>
                <button type="submit" class="btn-secondary-custom"><i class="fas fa-sync-alt"></i> Update Cache Semua Cabang</button>
            </form>
        <?php endif; ?>
        <?php if ($data['current_store_id']): ?>
            <form <?= !$canProductAction('refresh_product_cache') ? 'hidden data-center-access="denied"' : '' ?> method="post" action="/action?action=refresh_product_cache" style="display:inline-flex" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Memperbarui...';">
                <input type="hidden" name="store_id" value="<?= (int)$data['current_store_id'] ?>">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['product_cache_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <?= $returnInputs ?>
                <button type="submit" class="btn-secondary-custom" title="Perbarui cache toko yang dipilih setelah perubahan melalui SQL"><i class="fas fa-sync-alt"></i> Update Cache</button>
            </form>
            <a class="btn-primary-custom" href="/price-tiers?store_id=<?= (int)$data['current_store_id'] ?>&amp;category_id=<?= (int)$data['current_category_id'] ?>">Harga Bertingkat</a>
            <a class="btn-primary-custom" href="/promotions?store_id=<?= (int)$data['current_store_id'] ?>&amp;category_id=<?= (int)$data['current_category_id'] ?>">Promo Beli Gratis</a>
            <a class="btn-primary-custom" href="/product-variants?store_id=<?= (int)$data['current_store_id'] ?>&amp;category_id=<?= (int)$data['current_category_id'] ?>">Varian Produk</a>
            <a class="btn-primary-custom" href="/package-prices?store_id=<?= (int)$data['current_store_id'] ?>">Harga Paket</a>
            <a class="btn-primary-custom" href="/laser-conversions?store_id=<?= (int)$data['current_store_id'] ?>">Konversi Print Laser</a>
            <button <?= !$canProductAction('add_category') ? 'hidden data-center-access="denied"' : '' ?> class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalTambahKategori">
                <i class="fas fa-tags"></i> Tambah Kategori
            </button>
            <button <?= !$canProductAction('add_product') ? 'hidden data-center-access="denied"' : '' ?> class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalTambahProduk">
                <i class="fas fa-box"></i> Tambah Produk
            </button>
            <button <?= !$canProductAction('add_finishing') ? 'hidden data-center-access="denied"' : '' ?> class="btn-success-custom" data-bs-toggle="modal" data-bs-target="#modalTambahFinishing">
                <i class="fas fa-layer-group"></i> Tambah Finishing
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="filter-card">
    <form method="get" action="/products" class="filter-form">
        <div class="form-group migrated-style-3">
            <label for="store_id">Pilih Toko</label>
            <select name="store_id" id="store_id" class="form-control" onchange="this.form.elements.category_id.value = '0'; this.form.submit()">
                <?php if (empty($data['stores'])): ?>
                    <option value="">Tidak ada toko tersedia</option>
                <?php else: ?>
                    <?php foreach ($data['stores'] as $store): ?>
                        <option value="<?= $store['store_id'] ?>" <?= $data['current_store_id'] == $store['store_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($store['name']) ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </div>
        
        <div class="form-group migrated-style-3">
            <label for="filter_category_id">Kategori</label>
            <select name="category_id" id="filter_category_id" class="form-control" onchange="this.form.submit()">
                <option value="0">Semua Kategori</option>
                <?php foreach ($data['categories'] as $category): ?>
                    <option value="<?= (int)$category['category_id'] ?>" <?= $data['current_category_id'] == $category['category_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group migrated-style-89">
            <label for="search">Cari Data</label>
            <input type="text" name="search" id="search" class="form-control" value="<?= htmlspecialchars($data['search']) ?>" placeholder="Ketik nama produk, varian, atau finishing...">
        </div>
        
        <div class="form-group migrated-style-4">
            <label for="limit">Tampilkan (Produk)</label>
            <select name="limit" id="limit" class="form-control" onchange="this.form.submit()">
                <option value="25" <?= $data['limit'] == 25 ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $data['limit'] == 50 ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $data['limit'] == 100 ? 'selected' : '' ?>>100</option>
            </select>
        </div>

        <div>
            <button type="submit" class="btn-search">
                <i class="fas fa-search"></i> Cari
            </button>
        </div>
    </form>
</div>

<div class="table-container" id="daftar-produk">
    <h3 class="table-header-title"><i class="fas fa-box migrated-style-27"></i> Daftar Produk</h3>
    <?php if (!empty($data['products'])): ?>
        <form id="bulkProductCategoryForm" method="post" action="/action?action=bulk_update_product_category" class="filter-form" style="padding:16px; gap:12px">
            <?= $returnInputs ?>
            <input type="hidden" name="store_id" value="<?= (int)$data['current_store_id'] ?>">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['product_category_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-group">
                <label for="bulkProductCategory">Kategori tujuan</label>
                <select id="bulkProductCategory" name="category_id" class="form-control" required>
                    <option value="">Pilih kategori</option>
                    <?php foreach ($data['categories'] as $category): ?>
                        <option value="<?= (int)$category['category_id'] ?>"><?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button <?= !$canProductAction('edit_product') ? 'hidden data-center-access="denied"' : '' ?> id="bulkUpdateCategory" type="submit" class="btn-primary-custom" disabled>Ganti Kategori</button>
            <button <?= !$canProductAction('migrate_product') ? 'hidden data-center-access="denied"' : '' ?> id="bulkMigrateProducts" type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#migrateProductModal" disabled>Migrasi Terpilih</button>
            <button <?= !$canProductAction('copy_products') ? 'hidden data-center-access="denied"' : '' ?> id="bulkCopyProducts" type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#copyProductsModal" disabled>Salin ke Cabang</button>
            <button <?= !$canProductAction('delete_product') ? 'hidden data-center-access="denied"' : '' ?> id="bulkDeleteProducts" title="Hapus produk tanpa item order; produk yang masih dipakai dilewati" type="submit" class="btn btn-danger" formaction="/action?action=bulk_delete_products" formnovalidate disabled>Hapus Terpilih</button>
            <small id="bulkProductSelectionCount" aria-live="polite">0 produk dipilih pada halaman ini.</small>
        </form>
    <?php endif; ?>
    <div class="table-scroll">
        <table class="table-modern catalog-table catalog-products-table">
            <thead>
                <tr>
                    <th class="product-selection-cell"><label class="product-selection-hit" title="Pilih semua produk pada halaman ini"><input id="selectAllProducts" type="checkbox" class="form-check-input" aria-label="Pilih semua produk pada halaman ini" <?= empty($data['products']) ? 'disabled' : '' ?>></label></th>
                    <th class="migrated-style-78">No</th>
                    <th>ID Produk</th>
                    <th>Kategori</th>
                    <th>Nama Produk</th>
                    <th>Produk Global</th>
                    <th>Harga</th>
                    <th>Stok</th>
                    <th title="Jumlah varian produk">Varian</th>
                    <th title="Jumlah baris order_items pada toko ini, bukan total quantity">Item Order</th>
                    <th class="catalog-actions-cell">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($data['products'])): ?>
                    <tr>
                        <td class="migrated-style-80" colspan="11">Tidak ada produk ditemukan</td>
                    </tr>
                <?php else: ?>
                    <?php 
                    $no = ($data['current_page'] - 1) * $data['limit'] + 1;
                    foreach ($data['products'] as $row): 
                    ?>
                        <tr>
                            <td class="product-selection-cell"><label class="product-selection-hit"><input type="checkbox" class="form-check-input product-category-checkbox" name="product_ids[]" value="<?= (int)$row['product_id'] ?>" form="bulkProductCategoryForm" data-category="<?= htmlspecialchars((string)($row['category_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-name="<?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>" data-price="<?= htmlspecialchars((string)($row['price'] ?? 0), ENT_QUOTES, 'UTF-8') ?>" data-count="<?= (int)$row['order_item_count'] ?>" aria-label="Pilih produk <?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>"></label></td>
                            <td><?= $no++ ?></td>
                            <td><?= (int)$row['product_id'] ?></td>
                            <td><span class="badge-category"><?= htmlspecialchars($row['category'] ?? 'Tanpa Kategori') ?></span></td>
                            <td>
                                <strong><?= htmlspecialchars($row['name']) ?></strong>
                                <?php if (!empty($row['unit_type']) && $row['unit_type'] !== '~'): ?>
                                    <span class="migrated-style-90">(<?= htmlspecialchars($row['unit_type']) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td class="catalog-global-cell">
                                <?php $globalProduct = $row['global_product']; ?>
                                <?php if ($globalProduct): ?>
                                    <?php if ($administratorAccess->isAll()): ?>
                                        <a href="/global-products?tab=prices&amp;global_id=<?= (int)$globalProduct['global_product_id'] ?>&amp;store_id=<?= (int)$data['current_store_id'] ?>"><?= htmlspecialchars($globalProduct['global_name'], ENT_QUOTES, 'UTF-8') ?></a>
                                    <?php else: ?>
                                        <?= htmlspecialchars($globalProduct['global_name'], ENT_QUOTES, 'UTF-8') ?>
                                    <?php endif; ?>
                                    <small style="display:block;color:var(--color-text-muted)">
                                        Maklun: <?= format_rupiah($globalProduct['reasonable_price']) ?><br>
                                        Kegagalan: <?= $data['global_failure_prices_ready'] ? format_rupiah($globalProduct['failed_price']) : 'Belum disiapkan' ?>
                                    </small>
                                <?php else: ?>
                                    <small style="color:var(--color-warning)"><?= !$data['global_products_ready'] ? 'Belum disiapkan' : (!empty($row['global_product_id']) ? 'Master tidak tersedia' : 'Belum terhubung') ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= format_rupiah($row['price'] ?? 0) ?></td>
                            <td><?= tracksStock($row) ? format_stock($row['stock'] ?? 0) : 'Tanpa batas' ?></td>
                            <td><?= number_format($row['variant_count'] ?? 0, 0, ',', '.') ?></td>
                            <td><?= number_format($row['order_item_count'] ?? 0, 0, ',', '.') ?></td>
                            <td class="catalog-actions-cell">
                                <div class="catalog-row-actions">
                                <button <?= !$canProductAction('edit_product') ? 'hidden data-center-access="denied"' : '' ?> type="button" class="btn-action btn-warning"
                                    data-bs-toggle="modal" 
                                    data-bs-target="#modalEditProduk"
                                    data-id="<?= $row['product_id'] ?>"
                                    data-name="<?= htmlspecialchars($row['name']) ?>"
                                    data-category="<?= $row['category_id'] ?>"
                                    data-price="<?= $row['price'] ?>"
                                    data-reasonable-price="<?= $row['reasonable_price'] ?? 0 ?>"
                                    data-failed-price="<?= $row['failed_price'] ?? 0 ?>"
                                    data-stock="<?= $row['stock'] ?>"
                                    data-track-stock="<?= tracksStock($row) ? '1' : '0' ?>" data-unit-type="<?= htmlspecialchars(strtr($row['unit_type'] ?? 'PCS', ['M2' => 'M', 'CM2' => 'CM', '~' => 'PCS'])) ?>">
                                    <i class="fas fa-pen" aria-hidden="true"></i> Edit
                                </button>
                                <button <?= !$canProductAction('delete_product') ? 'hidden data-center-access="denied"' : '' ?> type="button" class="btn-action btn-danger" onclick="deleteData('product', <?= $row['product_id'] ?>)">
                                    <i class="fas fa-trash" aria-hidden="true"></i> Hapus
                                </button>
                                <a <?= !$canProductAction('save_product_variant') ? 'hidden data-center-access="denied"' : '' ?>
                                    class="btn-action btn-kelola btn-open"
                                    href="/product-variants?store_id=<?= (int)$data['current_store_id'] ?>&amp;category_id=<?= (int)$row['category_id'] ?>&amp;product_id=<?= (int)$row['product_id'] ?>"
                                    title="Edit varian <?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>">
                                    Edit Varian
                                </a>
                                <button <?= !$canProductAction('migrate_product') ? 'hidden data-center-access="denied"' : '' ?> type="button" class="btn-action btn-kelola btn-open" data-bs-toggle="modal" data-bs-target="#migrateProductModal"
                                    data-id="<?= (int)$row['product_id'] ?>" data-category="<?= htmlspecialchars((string)($row['category_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                    data-name="<?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>" data-count="<?= (int)$row['order_item_count'] ?>"
                                    data-price="<?= htmlspecialchars((string)($row['price'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"
                                    <?= empty($row['order_item_count']) ? 'disabled' : '' ?>>
                                    Migrasi
                                </button>
                                <button <?= !$canProductAction('copy_products') ? 'hidden data-center-access="denied"' : '' ?> type="button" class="btn-action btn-kelola btn-open" data-bs-toggle="modal" data-bs-target="#copyProductsModal"
                                    data-id="<?= (int)$row['product_id'] ?>" data-name="<?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>" title="Salin produk beserta varian ke cabang lain">Salin</button>
                                <button <?= !$canProductAction('save_product_finishings') ? 'hidden data-center-access="denied"' : '' ?> type="button" class="btn-action btn-kelola btn-open"
                                    data-bs-toggle="modal" data-bs-target="#productFinishingsModal" <?= !$data['finishing_settings_ready'] ? 'disabled title="Jalankan SQL migrate_product_finishing_ids.sql terlebih dahulu"' : '' ?>
                                    data-id="<?= (int)$row['product_id'] ?>" data-name="<?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>"
                                    >Atur Finishing</button>
                                <?php if ($administratorAccess->isAll() && $data['global_products_ready']): ?>
                                    <button type="button" class="btn-action btn-kelola btn-open" data-bs-toggle="modal" data-bs-target="#globalProductLinkModal" data-id="<?= (int)$row['product_id'] ?>"><?= $globalProduct ? 'Ubah hubungan' : 'Hubungkan' ?></button>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    
    <?php if ($data['total_pages'] > 1): ?>
        <div class="pagination-wrapper migrated-style-91">
            <div class="migrated-style-92">
                Menampilkan total <?= number_format($data['total_items'], 0, ',', '.') ?> produk
            </div>
            
            <ul class="migrated-style-93">
                <?php 
                $queryParams = $_GET;
                $currentPage = $data['current_page'];
                $totalPages = $data['total_pages'];
                
                $queryParams['page'] = $currentPage - 1;
                $prevUrl = '?' . http_build_query($queryParams);
                
                $queryParams['page'] = $currentPage + 1;
                $nextUrl = '?' . http_build_query($queryParams);
                ?>
                
                <li>
                    <a href="<?= $prevUrl ?>" class="pagination-link <?= $currentPage <= 1 ? 'disabled' : '' ?>" <?= $currentPage <= 1 ? 'onclick="return false;"' : '' ?>>
                        <i class="fas fa-chevron-left"></i>
                    </a>
                </li>
                
                <?php 
                $startPage = max(1, $currentPage - 2);
                $endPage = min($totalPages, $currentPage + 2);
                
                for ($i = $startPage; $i <= $endPage; $i++): 
                    $queryParams['page'] = $i;
                    $isActive = $i == $currentPage;
                ?>
                    <li>
                        <a href="?<?= http_build_query($queryParams) ?>" class="pagination-link <?= $isActive ? 'active' : '' ?>">
                            <?= $i ?>
                        </a>
                    </li>
                <?php endfor; ?>
                
                <li>
                    <a href="<?= $nextUrl ?>" class="pagination-link <?= $currentPage >= $totalPages ? 'disabled' : '' ?>" <?= $currentPage >= $totalPages ? 'onclick="return false;"' : '' ?>>
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </li>
            </ul>
        </div>
    <?php endif; ?>
</div>

<div class="table-container">
    <h3 class="table-header-title"><i class="fas fa-layer-group migrated-style-14"></i> Daftar Finishing</h3>
    <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
        <button <?= !$canProductAction('copy_finishings') ? 'hidden data-center-access="denied"' : '' ?> id="bulkCopyFinishings" type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#copyFinishingsModal" disabled>Salin ke Cabang</button>
        <small id="finishingSelectionCount" aria-live="polite">0 finishing dipilih.</small>
    </div>
    <div class="table-scroll">
        <table class="table-modern catalog-table catalog-finishings-table">
            <thead>
                <tr>
                    <th class="product-selection-cell"><label class="product-selection-hit" title="Pilih semua finishing yang ditampilkan"><input id="selectAllFinishings" type="checkbox" class="form-check-input" aria-label="Pilih semua finishing yang ditampilkan" <?= empty($data['finishings']) ? 'disabled' : '' ?>></label></th>
                    <th class="migrated-style-78">No</th>
                    <th>Kategori</th>
                    <th>Nama Finishing</th>
                    <th>Finishing Global</th>
                    <th>Harga</th>
                    <th>Stok</th>
                    <th title="Jumlah baris order_items yang memakai finishing ini, bukan total quantity">Jumlah Item Order</th>
                    <th class="catalog-actions-cell">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($data['finishings'])): ?>
                    <tr>
                        <td class="migrated-style-80" colspan="9">Tidak ada finishing ditemukan</td>
                    </tr>
                <?php else: ?>
                    <?php 
                    $no = 1;
                    foreach ($data['finishings'] as $row): 
                    ?>
                        <tr>
                            <td class="product-selection-cell"><label class="product-selection-hit"><input type="checkbox" class="form-check-input finishing-copy-checkbox" value="<?= (int)$row['finishing_id'] ?>" data-name="<?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Pilih finishing <?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>"></label></td>
                            <td><?= $no++ ?></td>
                            <td><span class="badge-category"><?= htmlspecialchars($row['category'] ?? 'Tanpa Kategori') ?></span></td>
                            <td>
                                <strong><?= htmlspecialchars($row['name']) ?></strong>
                                <?php if (!empty($row['unit_type']) && $row['unit_type'] !== '~'): ?>
                                    <span class="migrated-style-90">(<?= htmlspecialchars($row['unit_type']) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td class="catalog-global-cell">
                                <?php $globalFinishing=$row['global_finishing']; ?>
                                <?php if($globalFinishing): ?>
                                    <?php if($administratorAccess->isAll()): ?>
                                        <a href="/global-finishings?global_id=<?= (int)$globalFinishing['global_finishing_id'] ?>&amp;store_id=<?= (int)$data['current_store_id'] ?>"><?= htmlspecialchars($globalFinishing['global_name'],ENT_QUOTES,'UTF-8') ?></a>
                                    <?php else: ?><?= htmlspecialchars($globalFinishing['global_name'],ENT_QUOTES,'UTF-8') ?><?php endif; ?>
                                    <small style="display:block;color:var(--color-text-muted)">Maklun: <?= format_rupiah($globalFinishing['reasonable_price']) ?><br>Kegagalan: <?= format_rupiah($globalFinishing['failed_price']) ?></small>
                                <?php else: ?><small style="color:var(--color-warning)"><?= !$data['global_finishings_ready'] ? 'Belum disiapkan' : (!empty($row['global_finishing_id']) ? 'Master tidak tersedia' : 'Belum terhubung') ?></small><?php endif; ?>
                            </td>
                            <td><?= format_rupiah($row['price'] ?? 0) ?></td>
                            <td><?= tracksStock($row) ? format_stock($row['stock'] ?? 0) : 'Tanpa batas' ?></td>
                            <td><?= number_format((int)($row['order_item_count'] ?? 0), 0, ',', '.') ?></td>
                            <td class="catalog-actions-cell">
                                <div class="catalog-row-actions">
                                <button <?= !$canProductAction('edit_finishing') ? 'hidden data-center-access="denied"' : '' ?> type="button" class="btn-action btn-warning"
                                    data-bs-toggle="modal" 
                                    data-bs-target="#modalEditFinishing"
                                    data-id="<?= $row['finishing_id'] ?>"
                                    data-name="<?= htmlspecialchars($row['name']) ?>"
                                    data-category="<?= $row['category_id'] ?>"
                                    data-price="<?= $row['price'] ?>"
                                    data-reasonable-price="<?= $row['reasonable_price'] ?? 0 ?>"
                                    data-failed-price="<?= $row['failed_price'] ?? 0 ?>"
                                    data-stock="<?= $row['stock'] ?>"
                                    data-track-stock="<?= tracksStock($row) ? '1' : '0' ?>" data-unit-type="<?= htmlspecialchars(strtr($row['unit_type'] ?? 'PCS', ['M2' => 'M', 'CM2' => 'CM', '~' => 'PCS'])) ?>">
                                    <i class="fas fa-pen" aria-hidden="true"></i> Edit
                                </button>
                                <button <?= !$canProductAction('delete_finishing') ? 'hidden data-center-access="denied"' : '' ?> type="button" class="btn-action btn-danger" onclick="deleteData('finishing', <?= $row['finishing_id'] ?>)">
                                    <i class="fas fa-trash" aria-hidden="true"></i> Hapus
                                </button>
                                <button <?= !$canProductAction('migrate_finishing') ? 'hidden data-center-access="denied"' : '' ?> type="button" class="btn-action btn-kelola btn-open"
                                    data-bs-toggle="modal" data-bs-target="#migrateFinishingModal" data-id="<?= (int)$row['finishing_id'] ?>"
                                    data-name="<?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>">Migrasi</button>
                                <button <?= !$canProductAction('copy_finishings') ? 'hidden data-center-access="denied"' : '' ?> type="button" class="btn-action btn-kelola btn-open" data-bs-toggle="modal" data-bs-target="#copyFinishingsModal"
                                    data-id="<?= (int)$row['finishing_id'] ?>" data-name="<?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>">Salin</button>
                                <?php if($administratorAccess->isAll() && $data['global_finishings_ready']): ?>
                                    <a class="btn-action btn-kelola btn-open" href="/global-finishings?tab=links&amp;store_id=<?= (int)$data['current_store_id'] ?>&amp;finishing_id=<?= (int)$row['finishing_id'] ?>"><?= $globalFinishing ? 'Ubah hubungan' : 'Hubungkan' ?></a>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="table-container">
    <h3 class="table-header-title"><i class="fas fa-tags migrated-style-27"></i> Daftar Kategori</h3>
    <div class="table-scroll">
        <table class="table-modern">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Category ID</th>
                    <th>Nama Kategori</th>
                    <th>Jumlah Produk</th>
                    <th>Jumlah Finishing</th>
                    <th class="migrated-style-9">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($data['categories'])): ?>
                    <tr><td class="migrated-style-80" colspan="6">Tidak ada kategori pada toko ini</td></tr>
                <?php else: ?>
                    <?php foreach ($data['categories'] as $index => $category): ?>
                        <?php
                        $categoryUrl = '/products?' . http_build_query([
                            'store_id' => $data['current_store_id'],
                            'category_id' => $category['category_id'],
                            'search' => $data['search'],
                            'limit' => $data['limit'],
                            'page' => 1,
                        ]) . '#daftar-produk';
                        ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= (int)$category['category_id'] ?></td>
                            <td><?= htmlspecialchars($category['name']) ?></td>
                            <td><?= number_format($category['product_count'] ?? 0, 0, ',', '.') ?></td>
                            <td><?= number_format($category['finishing_count'] ?? 0, 0, ',', '.') ?></td>
                            <td class="migrated-style-9">
                                <a class="btn btn-sm btn-primary" href="<?= htmlspecialchars($categoryUrl, ENT_QUOTES, 'UTF-8') ?>">Lihat Produk</a>
                                <?php $canDeleteCategory = (int)($category['product_count'] ?? 0) === 0 && (int)($category['finishing_count'] ?? 0) === 0; ?>
                                <form <?= !$canProductAction('delete_category') ? 'hidden data-center-access="denied"' : '' ?> method="post" action="/action?action=delete_category" style="display:inline-flex" onsubmit="const button = this.querySelector('button'); button.disabled = true; button.textContent = 'Menghapus...';">
                                    <?= $returnInputs ?>
                                    <input type="hidden" name="store_id" value="<?= (int)$data['current_store_id'] ?>">
                                    <input type="hidden" name="category_id" value="<?= (int)$category['category_id'] ?>">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['category_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-sm btn-danger" <?= !$canDeleteCategory ? 'disabled' : '' ?> title="<?= $canDeleteCategory ? 'Hapus kategori kosong' : 'Jumlah produk dan finishing harus sama-sama 0' ?>">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($administratorAccess->isAll() && $data['global_products_ready']): ?>
<div class="modal fade" id="globalProductLinkModal" tabindex="-1" aria-labelledby="globalProductLinkTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content modal-content-custom" method="post" action="/action?action=save_global_product" id="globalProductLinkForm">
            <?= $returnInputs ?>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['global_product_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="command" value="link">
            <input type="hidden" name="return_to" value="products">
            <input type="hidden" name="store_id" value="<?= (int)$data['current_store_id'] ?>">
            <input type="hidden" name="product_id">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom" id="globalProductLinkTitle">Hubungkan Produk Global</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <p id="globalLinkProductName"></p>
                <p id="globalLinkMessage" role="status"></p>
                <div class="mb-3">
                    <label for="globalLinkCategory" class="form-label-custom">Kategori global</label>
                    <select id="globalLinkCategory" class="form-control-custom form-select" disabled></select>
                </div>
                <div class="mb-3">
                    <label for="globalLinkProduct" class="form-label-custom">Produk global</label>
                    <select id="globalLinkProduct" name="global_id" class="form-control-custom form-select" required disabled></select>
                </div>
                <div id="globalLinkVariants" hidden>
                    <p>Varian kosong mengikuti harga dasar produk global.</p>
                    <div class="table-scroll"><table class="table-modern global-link-variants-table">
                        <thead><tr><th>Varian produk</th><th>Varian global</th></tr></thead>
                        <tbody id="globalLinkVariantRows"></tbody>
                    </table></div>
                </div>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-primary-custom" id="globalLinkSubmit" disabled>Simpan Hubungan</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="modal fade" id="modalTambahKategori" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-content-custom" method="post" action="/action?action=add_category" id="addCategoryForm">
            <?= $returnInputs ?>
            <input type="hidden" name="store_id" value="<?= (int)$data['current_store_id'] ?>">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['category_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Tambah Kategori</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <?php foreach ($data['stores'] as $store): ?>
                    <?php if ($store['store_id'] == $data['current_store_id']): ?>
                        <p>Toko: <strong><?= htmlspecialchars($store['name']) ?></strong></p>
                    <?php endif; ?>
                <?php endforeach; ?>
                <label for="new_category_name" class="form-label-custom">Nama Kategori</label>
                <input type="text" name="name" id="new_category_name" class="form-control-custom" placeholder="Masukkan nama kategori" required>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-primary-custom">Simpan Kategori</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalTambahProduk" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-content-custom" method="post" action="/action?action=add_product">
            <?= $returnInputs ?>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['product_add_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="store_id" value="<?= htmlspecialchars($data['current_store_id']) ?>">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Tambah Produk Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <div class="mb-3">
                    <label class="form-label-custom">Nama Produk</label>
                    <input type="text" class="form-control-custom" name="name" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Kategori</label>
                    <select name="category_id" class="form-control-custom form-select">
                        <option value="">-- Tanpa Kategori --</option>
                        <?php foreach ($data['categories'] as $cat): ?>
                            <option value="<?= $cat['category_id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Satuan</label>
                    <select name="unit_type" class="form-control-custom form-select">
                        <option value="PCS">PCS</option>
                        <option value="MENIT">MENIT</option>
                        <option value="KG">KG</option>
                        <option value="M">M</option>
                        <option value="CM">CM</option>
                    </select>
                    <label class="d-flex align-items-center gap-2 mt-2">
                        <input type="hidden" name="track_stock" value="0">
                        <input type="checkbox" name="track_stock" id="add_product_track_stock" value="1" checked>
                        Kelola stok
                    </label>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Jual (Rp)</label>
                    <input type="number" class="form-control-custom" name="price" step="0.01" min="0" max="9999999999999.99" value="0" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Maklun (Rp)</label>
                    <input type="number" class="form-control-custom" name="reasonable_price" step="0.01" min="0" max="9999999999999.99" value="0" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Kegagalan (Rp)</label>
                    <input type="number" class="form-control-custom" name="failed_price" step="0.01" min="0" max="9999999999999.99" value="0" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Stok Awal</label>
                    <input type="number" class="form-control-custom" name="stock" step="0.0001" min="-99999999999.9999" max="99999999999.9999" value="0" required>
                </div>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary migrated-style-20" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-primary-custom migrated-style-94">Simpan Produk</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalEditProduk" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-content-custom" method="post" action="/action?action=edit_product">
            <?= $returnInputs ?>
            <input type="hidden" name="product_id" id="edit_product_id">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Edit Produk</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <div class="mb-3">
                    <label class="form-label-custom">Nama Produk</label>
                    <input type="text" class="form-control-custom" name="name" id="edit_product_name" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Kategori</label>
                    <select name="category_id" id="edit_product_category" class="form-control-custom form-select">
                        <option value="">-- Tanpa Kategori --</option>
                        <?php foreach ($data['categories'] as $cat): ?>
                            <option value="<?= $cat['category_id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Satuan</label>
                    <select name="unit_type" id="edit_product_unit_type" class="form-control-custom form-select">
                        <option value="PCS">PCS</option>
                        <option value="MENIT">MENIT</option>
                        <option value="KG">KG</option>
                        <option value="M">M</option>
                        <option value="CM">CM</option>
                    </select>
                    <label class="d-flex align-items-center gap-2 mt-2">
                        <input type="hidden" name="track_stock" value="0">
                        <input type="checkbox" name="track_stock" id="edit_product_track_stock" value="1" checked>
                        Kelola stok
                    </label>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Jual (Rp)</label>
                    <input type="number" class="form-control-custom" name="price" step="0.01" min="0" max="9999999999999.99" id="edit_product_price" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Maklun (Rp)</label>
                    <input type="number" class="form-control-custom" name="reasonable_price" step="0.01" min="0" max="9999999999999.99" id="edit_product_reasonable_price" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Kegagalan (Rp)</label>
                    <input type="number" class="form-control-custom" name="failed_price" step="0.01" min="0" max="9999999999999.99" id="edit_product_failed_price" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Stok</label>
                    <input type="number" class="form-control-custom" name="stock" step="0.0001" min="-99999999999.9999" max="99999999999.9999" id="edit_product_stock" required>
                </div>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary migrated-style-20" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-primary-custom migrated-style-94">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalTambahFinishing" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-content-custom" method="post" action="/action?action=add_finishing">
            <?= $returnInputs ?>
            <input type="hidden" name="store_id" value="<?= htmlspecialchars($data['current_store_id']) ?>">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Tambah Finishing Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <div class="mb-3">
                    <label class="form-label-custom">Nama Finishing</label>
                    <input type="text" class="form-control-custom" name="name" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Kategori</label>
                    <select name="category_id" class="form-control-custom form-select">
                        <option value="">-- Tanpa Kategori --</option>
                        <?php foreach ($data['categories'] as $cat): ?>
                            <option value="<?= $cat['category_id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Satuan</label>
                    <select name="unit_type" class="form-control-custom form-select">
                        <option value="PCS">PCS</option>
                        <option value="M">M</option>
                        <option value="CM">CM</option>
                    </select>
                    <label class="d-flex align-items-center gap-2 mt-2">
                        <input type="hidden" name="track_stock" value="0">
                        <input type="checkbox" name="track_stock" id="add_finishing_track_stock" value="1" checked>
                        Kelola stok
                    </label>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Jual (Rp)</label>
                    <input type="number" class="form-control-custom" name="price" step="0.01" min="0" max="9999999999999.99" value="0" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Maklun (Rp)</label>
                    <input type="number" class="form-control-custom" name="reasonable_price" step="0.01" min="0" max="9999999999999.99" value="0" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Kegagalan (Rp)</label>
                    <input type="number" class="form-control-custom" name="failed_price" step="0.01" min="0" max="9999999999999.99" value="0" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Stok Awal</label>
                    <input type="number" class="form-control-custom" name="stock" step="0.0001" min="-99999999999.9999" max="99999999999.9999" value="0" required>
                </div>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary migrated-style-20" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-success-custom migrated-style-94">Simpan Finishing</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalEditFinishing" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-content-custom" method="post" action="/action?action=edit_finishing">
            <?= $returnInputs ?>
            <input type="hidden" name="finishing_id" id="edit_finishing_id">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Edit Finishing</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <div class="mb-3">
                    <label class="form-label-custom">Nama Finishing</label>
                    <input type="text" class="form-control-custom" name="name" id="edit_finishing_name" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Kategori</label>
                    <select name="category_id" id="edit_finishing_category" class="form-control-custom form-select">
                        <option value="">-- Tanpa Kategori --</option>
                        <?php foreach ($data['categories'] as $cat): ?>
                            <option value="<?= $cat['category_id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Satuan</label>
                    <select name="unit_type" id="edit_finishing_unit_type" class="form-control-custom form-select">
                        <option value="PCS">PCS</option>
                        <option value="M">M</option>
                        <option value="CM">CM</option>
                    </select>
                    <label class="d-flex align-items-center gap-2 mt-2">
                        <input type="hidden" name="track_stock" value="0">
                        <input type="checkbox" name="track_stock" id="edit_finishing_track_stock" value="1" checked>
                        Kelola stok
                    </label>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Jual (Rp)</label>
                    <input type="number" class="form-control-custom" name="price" step="0.01" min="0" max="9999999999999.99" id="edit_finishing_price" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Maklun (Rp)</label>
                    <input type="number" class="form-control-custom" name="reasonable_price" step="0.01" min="0" max="9999999999999.99" id="edit_finishing_reasonable_price" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Harga Kegagalan (Rp)</label>
                    <input type="number" class="form-control-custom" name="failed_price" step="0.01" min="0" max="9999999999999.99" id="edit_finishing_failed_price" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Stok</label>
                    <input type="number" class="form-control-custom" name="stock" step="0.0001" min="-99999999999.9999" max="99999999999.9999" id="edit_finishing_stock" required>
                </div>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary migrated-style-20" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-success-custom migrated-style-94">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="migrateFinishingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="migrateFinishingForm" class="modal-content modal-content-custom" method="post" action="/action?action=migrate_finishing">
            <?= $returnInputs ?>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['finishing_migration_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="store_id" value="<?= (int)$data['current_store_id'] ?>">
            <input type="hidden" name="source_finishing_id" id="migrationFinishingSource">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Migrasi Finishing</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <p id="migrationFinishingSourceName"></p>
                <label for="migrationFinishingTarget" class="form-label-custom">Finishing pengganti</label>
                <select id="migrationFinishingTarget" name="target_finishing_id" class="form-control-custom form-select mb-3" required>
                    <option value="">Pilih finishing pengganti</option>
                    <?php foreach ($data['migration_finishings'] as $finishing): ?>
                        <option value="<?= (int)$finishing['finishing_id'] ?>">#<?= (int)$finishing['finishing_id'] ?> - <?= htmlspecialchars($finishing['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars(array_column($data['categories'], 'name', 'category_id')[$finishing['category_id']] ?? 'Tanpa kategori', ENT_QUOTES, 'UTF-8') ?>)</option>
                    <?php endforeach; ?>
                </select>
                <small>Nota, arsip, kegagalan dan pengaturan terkait dialihkan. Harga nota dan stok tujuan tetap. Finishing asal tidak otomatis dihapus.</small>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-primary-custom">Migrasi</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="productFinishingsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-content-custom" method="post" action="/action?action=save_product_finishings">
            <?= $returnInputs ?>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['product_finishing_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="store_id" value="<?= (int)$data['current_store_id'] ?>">
            <input type="hidden" name="product_id" id="productFinishingsId">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Atur Finishing Produk</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <p id="productFinishingsName"></p>
                <fieldset id="productFinishingChoices" style="max-height:280px;overflow-y:auto">
                    <?php foreach ($data['migration_finishings'] as $finishing): ?>
                        <label class="d-flex align-items-center gap-2 py-2">
                            <input type="checkbox" class="form-check-input m-0" name="finishing_ids[]" value="<?= (int)$finishing['finishing_id'] ?>" style="width:20px;height:20px;flex-shrink:0">
                            <span><?= htmlspecialchars($finishing['name'], ENT_QUOTES, 'UTF-8') ?> <small>(<?= htmlspecialchars(array_column($data['categories'], 'name', 'category_id')[$finishing['category_id']] ?? 'Tanpa kategori', ENT_QUOTES, 'UTF-8') ?>)</small></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <small>Tanpa centang berarti tidak menggunakan finishing. Stok tetap menggunakan master finishing yang sama.</small>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-primary-custom">Simpan</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="copyProductsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="copyProductsForm" class="modal-content modal-content-custom" method="post" action="/action?action=copy_products">
            <?= $returnInputs ?>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['product_copy_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="store_id" value="<?= (int)$data['current_store_id'] ?>">
            <div id="copyProductSources" class="copy-sources"></div>
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Salin Produk ke Cabang</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <p id="copyProductsSummary"></p>
                <ul id="copyProductsNames" style="max-height:160px;overflow-y:auto"></ul>
                <div class="mb-3">
                    <fieldset>
                        <legend class="form-label-custom fs-6">Cabang tujuan</legend>
                        <label class="d-flex align-items-center gap-2 py-2">
                            <input id="copyProductsSelectAll" type="checkbox" class="form-check-input m-0" style="width:20px;height:20px">
                            <span>Pilih semua cabang</span>
                        </label>
                        <div id="copyProductsTargets" class="border rounded p-2" style="max-height:220px;overflow-y:auto">
                            <?php foreach ($data['stores'] as $store): if ((int)$store['store_id'] === (int)$data['current_store_id']) continue; ?>
                                <label class="d-flex align-items-center gap-2 py-2">
                                    <input type="checkbox" name="target_store_ids[]" value="<?= (int)$store['store_id'] ?>" class="form-check-input m-0" style="width:20px;height:20px;flex-shrink:0">
                                    <span><?= htmlspecialchars($store['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small id="copyProductsTargetCount" aria-live="polite">0 cabang dipilih.</small>
                    </fieldset>
                    <small id="copyProductsNoTarget" hidden>Tidak ada cabang tujuan yang tersedia.</small>
                </div>
                <p>Varian, konversi print laser, dan isi paket gabungan ikut disalin. Data yang sudah ada dipertahankan. Stok produk baru <strong>0</strong>.</p>
                <small>Produk yang sudah ada pada kategori yang sama tidak ditimpa. Hanya varian yang belum ada yang ditambahkan; harga dan stok cabang tujuan tetap.</small>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-primary-custom">Salin Produk</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="copyFinishingsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="copyFinishingsForm" class="modal-content modal-content-custom" method="post" action="/action?action=copy_finishings">
            <?= $returnInputs ?>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['finishing_copy_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="store_id" value="<?= (int)$data['current_store_id'] ?>">
            <div id="copyFinishingSources" class="copy-sources"></div>
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Salin Finishing ke Cabang</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <p id="copyFinishingsSummary"></p>
                <ul id="copyFinishingsNames" style="max-height:160px;overflow-y:auto"></ul>
                <div class="mb-3">
                    <fieldset>
                        <legend class="form-label-custom fs-6">Cabang tujuan</legend>
                        <label class="d-flex align-items-center gap-2 py-2">
                            <input id="copyFinishingsSelectAll" type="checkbox" class="form-check-input m-0" style="width:20px;height:20px">
                            <span>Pilih semua cabang</span>
                        </label>
                        <div id="copyFinishingsTargets" class="border rounded p-2" style="max-height:220px;overflow-y:auto">
                            <?php foreach ($data['stores'] as $store): if ((int)$store['store_id'] === (int)$data['current_store_id']) continue; ?>
                                <label class="d-flex align-items-center gap-2 py-2">
                                    <input type="checkbox" name="target_store_ids[]" value="<?= (int)$store['store_id'] ?>" class="form-check-input m-0" style="width:20px;height:20px;flex-shrink:0">
                                    <span><?= htmlspecialchars($store['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small id="copyFinishingsTargetCount" aria-live="polite">0 cabang dipilih.</small>
                    </fieldset>
                    <small id="copyFinishingsNoTarget" hidden>Tidak ada cabang tujuan yang tersedia.</small>
                </div>
                <small>Harga dan satuan ikut disalin, stok awal 0. Kategori yang belum ada dibuat. Finishing dengan nama yang sama pada kategori tujuan tidak ditimpa.</small>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-primary-custom">Salin Finishing</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="migrateProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="migrateProductForm" class="modal-content modal-content-custom" method="post" action="/action?action=migrate_product">
            <?= $returnInputs ?>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['product_migration_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="store_id" value="<?= (int)$data['current_store_id'] ?>">
            <input type="hidden" name="source_product_id">
            <div id="migrationSources"></div>
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Migrasi Item Order</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <div id="migrationSummary" class="mb-3"></div>
                <div class="mb-3">
                    <label for="migrationTarget" class="form-label-custom">Produk pengganti (kategori yang sama)</label>
                    <select id="migrationTarget" name="target_product_id" class="form-control-custom form-select" required>
                        <option value="">-- Pilih Produk Pengganti --</option>
                        <?php foreach ($data['migration_products'] as $product): ?>
                            <option value="<?= (int)$product['product_id'] ?>" data-category="<?= htmlspecialchars((string)($product['category_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                data-name="<?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?>" data-variant-count="<?= (int)$product['variant_count'] ?>">
                                #<?= (int)$product['product_id'] ?> - <?= htmlspecialchars($product['name']) ?> — <?= format_rupiah($product['price'] ?? 0) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small id="migrationAutoInfo" class="d-block" aria-live="polite"></small>
                    <small id="migrationEmpty" hidden>Tidak ada produk pengganti pada kategori ini.</small>
                    <small class="d-block">Harga yang ditampilkan adalah harga dasar katalog. Harga pada nota tetap dipertahankan saat migrasi.</small>
                </div>
                <div id="migrationVariantWrap" class="mb-3" hidden>
                    <label for="migrationVariant" class="form-label-custom">Varian tujuan</label>
                    <select id="migrationVariant" name="target_variant_id" class="form-control-custom form-select" disabled></select>
                    <small id="migrationVariantInfo" class="d-block"></small>
                </div>
                <div id="migrationBatchWrap" class="mb-3" hidden>
                    <div class="form-label-custom">Varian tujuan per produk asal</div>
                    <div class="table-scroll"><table class="table-modern"><thead><tr><th>Produk asal</th><th>Varian tujuan</th></tr></thead><tbody id="migrationBatchVariants"></tbody></table></div>
                </div>
                <p id="migrationVariantStatus" class="text-muted" hidden></p>
                <div class="mb-3">
                    <div id="migrationFinishingLabel" class="form-label-custom">Finishing tambahan (opsional)</div>
                    <div id="migrationFinishings" class="d-flex flex-wrap" style="gap:4px 10px" role="group" aria-labelledby="migrationFinishingLabel">
                        <?php foreach ($data['migration_finishings'] as $finishing): ?>
                            <div data-category="<?= (int)$finishing['category_id'] ?>">
                                <label style="display:flex;align-items:center;gap:5px;padding:2px 0;margin:0;font-size:13px;line-height:20px;cursor:pointer">
                                    <input type="checkbox" class="form-check-input migration-finishing-checkbox" name="target_finishing_ids[]" value="<?= (int)$finishing['finishing_id'] ?>" style="width:14px;height:14px;margin:0;flex-shrink:0">
                                    <span><?= htmlspecialchars($finishing['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <small id="migrationFinishingEmpty" hidden>Belum ada finishing pada kategori ini.</small>
                    <small class="d-block">Bisa pilih beberapa finishing. Tidak perlu dicentang jika tidak ingin menambah. Finishing lama tetap dipertahankan tanpa duplikat. Harga nota tetap.</small>
                </div>
                <label class="d-flex align-items-center mb-2" style="gap:8px;cursor:pointer">
                    <input type="checkbox" class="form-check-input" name="delete_source_products" value="1" <?= !$canProductAction('delete_product') ? 'disabled' : '' ?> style="width:20px;height:20px;margin:0;flex-shrink:0">
                    <span>Hapus produk asal setelah migrasi</span>
                </label>
                <small class="d-block mb-3">Berlaku untuk semua produk asal yang dipilih. Produk dihapus hanya jika migrasi berhasil dan sudah tidak dipakai item order.</small>
                <p class="mb-0">Pilih produk asal yang akan digabung ke satu produk pengganti. Varian tiap produk asal dicocokkan otomatis dan bisa diubah. Quantity, harga, diskon, dan total nota tetap.</p>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-primary-custom">Migrasi</button>
            </div>
        </form>
    </div>
</div>

<?php if (isset($_SESSION['swal_success'])): ?>
<script>
    Swal.fire({
        icon: 'success',
        title: 'Berhasil',
        text: <?= json_encode($_SESSION['swal_success']) ?>,
        timer: 3500,
        timerProgressBar: true,
        showConfirmButton: false,
        customClass: { popup: 'rounded-4' }
    });
</script>
<?php unset($_SESSION['swal_success']); ?>
<?php elseif (isset($_SESSION['swal_error'])): ?>
<script>
    Swal.fire({
        icon: 'error',
        title: 'Gagal',
        text: <?= json_encode($_SESSION['swal_error']) ?>,
        timer: 3500,
        timerProgressBar: true,
        showConfirmButton: false,
        customClass: { popup: 'rounded-4' }
    });
</script>
<?php unset($_SESSION['swal_error']); ?>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const globalLinkModal = document.getElementById('globalProductLinkModal');
    if (globalLinkModal) {
        const form = document.getElementById('globalProductLinkForm');
        const category = document.getElementById('globalLinkCategory');
        const product = document.getElementById('globalLinkProduct');
        const message = document.getElementById('globalLinkMessage');
        const variantWrap = document.getElementById('globalLinkVariants');
        const variantRows = document.getElementById('globalLinkVariantRows');
        const submit = document.getElementById('globalLinkSubmit');
        let state = null, request = null, sequence = 0, ready = false;
        const unit = value => ({M2: 'M', CM2: 'CM', '~': 'PCS'}[String(value).trim().toUpperCase()] || String(value).trim().toUpperCase());
        const optionsKey = json => JSON.stringify(Object.entries(JSON.parse(json)).map(([key, value]) => [key.trim().replace(/\s+/g, ' ').toUpperCase(), String(value).trim().replace(/\s+/g, ' ').toUpperCase()]).sort((a, b) => a[0].localeCompare(b[0])));
        const label = json => Object.values(JSON.parse(json)).join(' / ');
        function renderVariants(variants, globalId) {
            variantRows.replaceChildren();
            const locals = state.local_variants;
            variantWrap.hidden = !globalId || !locals.length;
            if (!globalId) return;
            locals.forEach(local => {
                const row = document.createElement('tr');
                const name = document.createElement('td');
                name.textContent = label(local.options_json);
                const cell = document.createElement('td');
                const select = document.createElement('select');
                select.className = 'form-control-custom form-select';
                select.name = `variant_links[${local.id}]`;
                select.setAttribute('aria-label', `Varian global untuk ${name.textContent}`);
                select.add(new Option('Ikuti harga dasar produk global', ''));
                variants.forEach(variant => select.add(new Option(label(variant.options_json), variant.id)));
                if (String(globalId) === String(state.local.global_product_id || 0)) {
                    select.value = variants.some(v => String(v.id) === String(local.global_variant_id)) ? String(local.global_variant_id) : '';
                } else {
                    const matches = variants.filter(v => optionsKey(v.options_json) === optionsKey(local.options_json));
                    select.value = matches.length === 1 ? String(matches[0].id) : '';
                }
                cell.append(select); row.append(name, cell); variantRows.append(row);
            });
        }
        function renderProducts(selected = '') {
            product.replaceChildren(new Option('Pilih produk global', ''));
            if (Number(state.local.global_product_id) > 0) product.add(new Option('Lepaskan hubungan', '0'));
            state.globals.filter(global => global.category === category.value && unit(global.unit_type) === unit(state.local.unit_type)).forEach(global => {
                product.add(new Option(`${global.name} (${global.unit_type})`, global.id));
            });
            product.value = selected;
            product.disabled = false;
            variantWrap.hidden = true; variantRows.replaceChildren(); ready = false; submit.disabled = true;
        }
        async function load(globalId) {
            if (request) request.abort();
            request = new AbortController();
            const ticket = ++sequence;
            ready = false; submit.disabled = true; product.disabled = true; category.disabled = true;
            variantRows.replaceChildren(); variantWrap.hidden = true;
            message.textContent = 'Memuat pilihan produk global...'; message.style.color = 'var(--color-text-muted)';
            try {
                const query = new URLSearchParams({action: 'get_global_product_links', store_id: form.elements.store_id.value, product_id: form.elements.product_id.value});
                if (globalId !== undefined) query.set('global_id', globalId);
                const response = await fetch('/action?' + query, {signal: request.signal});
                const result = await response.json();
                if (ticket !== sequence) return;
                if (!response.ok || !result.success) throw new Error(result.message || 'Pilihan produk global gagal dimuat.');
                if (!state) {
                    state = result.data;
                    document.getElementById('globalLinkProductName').textContent = `${state.local.name} (${state.local.unit_type})`;
                    const globals = state.globals.filter(global => unit(global.unit_type) === unit(state.local.unit_type));
                    const categories = [...new Set(globals.map(global => global.category))];
                    category.replaceChildren(...categories.map(value => new Option(value || 'Tanpa Kategori', value)));
                    const selected = globals.find(global => String(global.id) === String(state.global_id));
                    category.value = selected ? selected.category : (categories.includes(state.local.category) ? state.local.category : (categories[0] || ''));
                    renderProducts(selected ? String(selected.id) : '');
                }
                category.disabled = false; product.disabled = false;
                renderVariants(result.data.variants, Number(product.value));
                ready = product.value !== ''; submit.disabled = !ready;
                message.textContent = product.options.length > 1 ? '' : 'Belum ada produk global dengan satuan yang sesuai.';
            } catch (error) {
                if (error.name === 'AbortError' || ticket !== sequence) return;
                message.textContent = error.message || 'Pilihan produk global gagal dimuat. Coba buka kembali.';
                message.style.color = 'var(--color-danger)';
                category.disabled = !state; product.disabled = !state;
            }
        }
        globalLinkModal.addEventListener('show.bs.modal', event => {
            form.reset(); delete form.dataset.busy; state = null;
            form.elements.product_id.value = event.relatedTarget.dataset.id;
            document.getElementById('globalLinkProductName').textContent = '';
            category.replaceChildren(); product.replaceChildren(); submit.textContent = 'Simpan Hubungan';
            load();
        });
        globalLinkModal.addEventListener('hide.bs.modal', () => {
            if (request) request.abort(); sequence++; ready = false;
        });
        category.addEventListener('change', () => {
            renderProducts(); message.textContent = '';
        });
        product.addEventListener('change', () => {
            if (product.value === '0') {
                if (request) request.abort(); sequence++;
                variantRows.replaceChildren(); variantWrap.hidden = true; message.textContent = '';
                ready = true; submit.disabled = false;
            } else if (product.value) load(product.value);
            else { ready = false; submit.disabled = true; variantRows.replaceChildren(); variantWrap.hidden = true; }
        });
        form.addEventListener('submit', event => {
            if (!ready || form.dataset.busy || !form.reportValidity()) { event.preventDefault(); return; }
            form.dataset.busy = '1'; submit.disabled = true; submit.textContent = 'Menyimpan...';
        });
    }

    const migrateFinishingForm = document.getElementById('migrateFinishingForm');
    const migrationFinishingTarget = document.getElementById('migrationFinishingTarget');
    document.getElementById('migrateFinishingModal').addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        if (!button) return;
        migrateFinishingForm.reset(); delete migrateFinishingForm.dataset.busy;
        document.getElementById('migrationFinishingSource').value = button.dataset.id;
        document.getElementById('migrationFinishingSourceName').textContent = 'Finishing asal: #' + button.dataset.id + ' - ' + button.dataset.name;
        Array.from(migrationFinishingTarget.options).forEach(option => { option.disabled = option.value === button.dataset.id; });
        const submit = migrateFinishingForm.querySelector('button[type="submit"]');
        submit.disabled = !Array.from(migrationFinishingTarget.options).some(option => option.value && !option.disabled);
        submit.textContent = 'Migrasi';
    });
    migrateFinishingForm.addEventListener('submit', event => {
        if (migrateFinishingForm.dataset.busy || !migrateFinishingForm.reportValidity()) { event.preventDefault(); return; }
        migrateFinishingForm.dataset.busy = '1';
        const submit = migrateFinishingForm.querySelector('button[type="submit"]');
        submit.disabled = true; submit.textContent = 'Memigrasikan...';
    });

    const productFinishingLinks = <?= json_encode($data['product_finishing_links'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const finishingChoices = document.getElementById('productFinishingChoices');
    document.getElementById('productFinishingsModal').addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        if (!button) return;
        document.getElementById('productFinishingsId').value = button.dataset.id;
        document.getElementById('productFinishingsName').textContent = button.dataset.name;
        const ids = new Set(productFinishingLinks.filter(row => String(row.product_id) === button.dataset.id).map(row => String(row.finishing_id)));
        finishingChoices.querySelectorAll('input').forEach(input => { input.checked = ids.has(input.value); });
    });

    const bulkCategoryForm = document.getElementById('bulkProductCategoryForm');
    if (bulkCategoryForm) {
        const selectAll = document.getElementById('selectAllProducts');
        const checkboxes = Array.from(document.querySelectorAll('.product-category-checkbox'));
        const category = document.getElementById('bulkProductCategory');
        const submit = document.getElementById('bulkUpdateCategory');
        const migrate = document.getElementById('bulkMigrateProducts');
        const copy = document.getElementById('bulkCopyProducts');
        const remove = document.getElementById('bulkDeleteProducts');
        const updateSelection = () => {
            const selected = checkboxes.filter(checkbox => checkbox.checked);
            const count = selected.length;
            const sameCategory = new Set(selected.map(checkbox => checkbox.dataset.category)).size === 1;
            document.getElementById('bulkProductSelectionCount').textContent = `${count} produk dipilih pada halaman ini.${count > 0 && !sameCategory ? ' Pilih kategori yang sama untuk migrasi.' : ''}`;
            selectAll.checked = count === checkboxes.length;
            selectAll.indeterminate = count > 0 && count < checkboxes.length;
            submit.disabled = count === 0 || !category.value;
            migrate.disabled = count === 0 || !sameCategory;
            copy.disabled = count === 0;
            remove.disabled = count === 0;
        };
        selectAll.addEventListener('change', () => {
            checkboxes.forEach(checkbox => { checkbox.checked = selectAll.checked; });
            updateSelection();
        });
        checkboxes.forEach(checkbox => checkbox.addEventListener('change', updateSelection));
        category.addEventListener('change', updateSelection);
        bulkCategoryForm.addEventListener('submit', event => {
            if (bulkCategoryForm.dataset.busy || !checkboxes.some(checkbox => checkbox.checked)) {
                event.preventDefault();
                return;
            }
            bulkCategoryForm.dataset.busy = '1';
            const button = event.submitter || submit;
            submit.disabled = migrate.disabled = copy.disabled = remove.disabled = true;
            button.textContent = button === remove ? 'Menghapus...' : 'Menyimpan...';
        });
        updateSelection();
    }
    document.getElementById('addCategoryForm').addEventListener('submit', function() {
        const button = this.querySelector('button[type="submit"]');
        button.disabled = true;
        button.textContent = 'Menyimpan...';
    });
    const setupCopyTargets = (form, prefix) => {
        const targets = Array.from(document.getElementById(prefix + 'Targets').querySelectorAll('input[name="target_store_ids[]"]'));
        const selectAll = document.getElementById(prefix + 'SelectAll');
        const update = () => {
            const count = targets.filter(checkbox => checkbox.checked).length;
            selectAll.checked = count > 0 && count === targets.length;
            selectAll.indeterminate = count > 0 && count < targets.length;
            selectAll.disabled = targets.length === 0;
            document.getElementById(prefix + 'TargetCount').textContent = count + ' cabang dipilih.';
            document.getElementById(prefix + 'NoTarget').hidden = targets.length > 0;
            if (targets.length) targets[0].setCustomValidity(count ? '' : 'Pilih minimal satu cabang tujuan.');
            form.querySelector('button[type="submit"]').disabled = !!form.dataset.busy || !count || !form.querySelector('.copy-sources').children.length;
        };
        selectAll.addEventListener('change', () => {
            targets.forEach(checkbox => { checkbox.checked = selectAll.checked; });
            update();
        });
        targets.forEach(checkbox => checkbox.addEventListener('change', update));
        update();
        return update;
    };
    const copyProductsModal = document.getElementById('copyProductsModal');
    const copyProductsForm = document.getElementById('copyProductsForm');
    const updateProductTargets = setupCopyTargets(copyProductsForm, 'copyProducts');
    copyProductsModal.addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        if (!button) return;
        copyProductsForm.reset(); delete copyProductsForm.dataset.busy;
        const sources = button.id === 'bulkCopyProducts'
            ? Array.from(document.querySelectorAll('.product-category-checkbox:checked')).map(checkbox => ({ id: checkbox.value, name: checkbox.dataset.name }))
            : [{ id: button.dataset.id, name: button.dataset.name }];
        const hidden = document.getElementById('copyProductSources'), names = document.getElementById('copyProductsNames');
        hidden.replaceChildren(); names.replaceChildren();
        sources.forEach(source => {
            const input = document.createElement('input'); input.type = 'hidden'; input.name = 'product_ids[]'; input.value = source.id; hidden.appendChild(input);
            const item = document.createElement('li'); item.textContent = '#' + source.id + ' - ' + source.name; names.appendChild(item);
        });
        document.getElementById('copyProductsSummary').textContent = sources.length + ' produk beserta varian, konversi print laser, dan isi paketnya akan disalin.';
        updateProductTargets();
        copyProductsForm.querySelector('button[type="submit"]').textContent = 'Salin Produk';
    });
    copyProductsForm.addEventListener('submit', event => {
        if (copyProductsForm.dataset.busy || !copyProductsForm.reportValidity() || !document.getElementById('copyProductSources').children.length) { event.preventDefault(); return; }
        copyProductsForm.dataset.busy = '1';
        const submit = copyProductsForm.querySelector('button[type="submit"]'); submit.disabled = true; submit.textContent = 'Menyalin...';
    });
    const selectAllFinishings = document.getElementById('selectAllFinishings');
    const finishingCheckboxes = Array.from(document.querySelectorAll('.finishing-copy-checkbox'));
    const updateFinishingSelection = () => {
        const count = finishingCheckboxes.filter(checkbox => checkbox.checked).length;
        selectAllFinishings.checked = count > 0 && count === finishingCheckboxes.length;
        selectAllFinishings.indeterminate = count > 0 && count < finishingCheckboxes.length;
        document.getElementById('bulkCopyFinishings').disabled = count === 0;
        document.getElementById('finishingSelectionCount').textContent = count + ' finishing dipilih.';
    };
    selectAllFinishings.addEventListener('change', () => {
        finishingCheckboxes.forEach(checkbox => { checkbox.checked = selectAllFinishings.checked; });
        updateFinishingSelection();
    });
    finishingCheckboxes.forEach(checkbox => checkbox.addEventListener('change', updateFinishingSelection));
    updateFinishingSelection();

    const copyFinishingsForm = document.getElementById('copyFinishingsForm');
    const updateFinishingTargets = setupCopyTargets(copyFinishingsForm, 'copyFinishings');
    document.getElementById('copyFinishingsModal').addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        if (!button) return;
        copyFinishingsForm.reset();
        delete copyFinishingsForm.dataset.busy;
        const sources = button.id === 'bulkCopyFinishings'
            ? finishingCheckboxes.filter(checkbox => checkbox.checked).map(checkbox => ({ id: checkbox.value, name: checkbox.dataset.name }))
            : [{ id: button.dataset.id, name: button.dataset.name }];
        const hidden = document.getElementById('copyFinishingSources');
        const names = document.getElementById('copyFinishingsNames');
        hidden.replaceChildren();
        names.replaceChildren();
        sources.forEach(source => {
            const input = document.createElement('input');
            input.type = 'hidden'; input.name = 'finishing_ids[]'; input.value = source.id;
            hidden.appendChild(input);
            const item = document.createElement('li');
            item.textContent = '#' + source.id + ' - ' + source.name;
            names.appendChild(item);
        });
        document.getElementById('copyFinishingsSummary').textContent = sources.length + ' finishing akan disalin.';
        updateFinishingTargets();
        copyFinishingsForm.querySelector('button[type="submit"]').textContent = 'Salin Finishing';
    });
    copyFinishingsForm.addEventListener('submit', event => {
        if (copyFinishingsForm.dataset.busy || !copyFinishingsForm.reportValidity() || !document.getElementById('copyFinishingSources').children.length) {
            event.preventDefault();
            return;
        }
        copyFinishingsForm.dataset.busy = '1';
        const submit = copyFinishingsForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        submit.textContent = 'Menyalin...';
    });

    const migrationModal = document.getElementById('migrateProductModal');
    const migrationForm = document.getElementById('migrateProductForm');
    const migrationTarget = document.getElementById('migrationTarget');
    const migrationFinishings = document.getElementById('migrationFinishings');
    const migrationSubmit = migrationForm.querySelector('button[type="submit"]');
    const migrationVariant = document.getElementById('migrationVariant');
    const migrationVariantWrap = document.getElementById('migrationVariantWrap');
    const migrationVariantInfo = document.getElementById('migrationVariantInfo');
    const migrationVariantStatus = document.getElementById('migrationVariantStatus');
    const migrationBatchWrap = document.getElementById('migrationBatchWrap');
    const migrationBatchVariants = document.getElementById('migrationBatchVariants');
    const migrationPriceFormat = {
        format(value) {
            const amount = Math.round((Number(value) || 0) * 100) / 100;
            return amount.toLocaleString('id-ID', { minimumFractionDigits: Number.isInteger(amount) ? 0 : 2, maximumFractionDigits: 2 });
        }
    };
    const migrationAutoInfo = document.getElementById('migrationAutoInfo');
    let migrationSources = [];
    // Hanya menyamakan penulisan, tanpa menebak berdasarkan harga atau kemiripan angka.
    const migrationNameTokens = name => {
        let text = String(name).toUpperCase().trim().replace(/\s*\((?:RIM|PCS|~)\)\s*$/, '');
        // Produk lama nota belum memakai kata PORPORASI pada nama induknya.
        text = text.replace(/^NOTA\s+PORPORASI\b/, 'NOTA');
        if (/^BROSUR\b/.test(text)) {
            // Katalog lama menulis AP150 tanpa GR, dan A3 untuk pilihan gabungan A3/A3+.
            text = text.replace(/\b(AP\s*(?:150|210|260))\s*(?:GR|GSM)\b/g, '$1')
                .replace(/\bA3\s*\/\s*A3\+/g, 'A3').replace(/\bA3\+/g, 'A3');
        }
        return text.replace(/\bSPARASI\b/g, 'SEPARASI').replace(/\bHALAMAN\b/g, 'HLM')
            .replace(/\bSATU[\s-]+SISI\b/g, '').replace(/\b(ISI|UKURAN)\b/g, '')
            .replace(/\bAP\s*(150|210|260)\b/g, 'AP_$1').replace(/\bA\s*([345])\b/g, 'A_$1')
            .replace(/([A-Z])([0-9])/g, '$1 $2').replace(/([0-9])([A-Z])/g, '$1 $2')
            // Angka harus melekat pada artinya: 2 RANGKAP berbeda dari 2 WARNA.
            .replace(/\b(\d+)\s+(WARNA|RANGKAP|RIM|PASANG|HLM|GR)\b/g, '$1_$2')
            .replace(/[^A-Z0-9_]+/g, ' ').trim().split(/\s+/).filter(Boolean);
    };
    const migrationNameKey = name => migrationNameTokens(name).sort().join(' ');
    const migrationNameContains = (source, target) => {
        const remaining = migrationNameTokens(source);
        const tokens = migrationNameTokens(target);
        return tokens.length > 0 && tokens.every(token => {
            const index = remaining.indexOf(token);
            if (index < 0) return false;
            remaining.splice(index, 1); return true;
        });
    };
    const migrationMatchingVariant = (sources, productName, variants) => {
        if (!sources.length) return null;
        const matches = sources.map(source => variants.filter(variant => {
            const options = variant.options || {};
            return Object.keys(options).length > 0
                && migrationNameKey(source.name) === migrationNameKey([productName, ...Object.values(options)].join(' '));
        }));
        if (matches.some(list => list.length !== 1)) return null;
        return matches.every(list => String(list[0].id) === String(matches[0][0].id)) ? matches[0][0] : null;
    };
    const migrationSuggestedProduct = (sources, options) => {
        const candidates = options.filter(option => option.value && !option.disabled && !option.hidden
            && Number(option.dataset.variantCount) > 0
            && sources.length && sources.every(source => migrationNameContains(source.name, option.dataset.name)));
        const longest = Math.max(0, ...candidates.map(option => migrationNameTokens(option.dataset.name).length));
        const matches = candidates.filter(option => migrationNameTokens(option.dataset.name).length === longest);
        return matches.length === 1 ? matches[0] : null;
    };
    const updateMigrationVariantInfo = () => {
        const variant = migrationVariants.find(v => String(v.id) === migrationVariant.value);
        migrationVariantInfo.textContent = variant ? 'Meteran per 1 satuan jual: ' + (variant.components.map(c => c.name + ' = ' + c.quantity).join(', ') || 'mengikuti nama varian') : '';
    };
    let migrationRequest = 0, migrationVariants = [], migrationReady = true;
    const resetMigrationVariant = () => {
        migrationRequest++; migrationVariants = []; migrationReady = true;
        migrationVariant.replaceChildren(); migrationVariant.disabled = true; migrationVariant.required = false;
        migrationVariantWrap.hidden = true; migrationVariantInfo.textContent = '';
        migrationVariantStatus.hidden = true; migrationVariantStatus.textContent = '';
        migrationBatchWrap.hidden = true; migrationBatchVariants.replaceChildren();
    };
    migrationTarget.addEventListener('change', async () => {
        resetMigrationVariant();
        migrationAutoInfo.textContent = '';
        const productId = migrationTarget.value, request = migrationRequest;
        if (!productId) return;
        migrationReady = false; migrationSubmit.disabled = true;
        migrationVariantStatus.hidden = false; migrationVariantStatus.textContent = 'Memuat varian tujuan...';
        try {
            const query = new URLSearchParams({ action: 'get_product_variants', store_id: migrationForm.elements.store_id.value, product_id: productId });
            const response = await fetch('/action?' + query, { headers: { Accept: 'application/json' } });
            const result = await response.json();
            if (request !== migrationRequest) return;
            if (!response.ok || !result.success || !Array.isArray(result.data)) throw new Error('Gagal memuat varian. Pilih ulang produk tujuan.');
            migrationVariants = result.data;
            if (migrationVariants.length) {
                migrationVariant.appendChild(new Option('-- Pilih Varian Tujuan --', ''));
                migrationVariants.forEach(v => migrationVariant.appendChild(new Option(Object.entries(v.options).map(([name, value]) => name + ': ' + value).join(' / ').toUpperCase() + ' — Rp ' + migrationPriceFormat.format(Number(v.price)), v.id)));
                migrationVariant.disabled = false; migrationVariant.required = true; migrationVariantWrap.hidden = false;
                const productName = migrationTarget.selectedOptions[0]?.dataset.name || '';
                if (migrationSources.length > 1) {
                    migrationVariant.disabled = true; migrationVariant.required = false; migrationVariantWrap.hidden = true;
                    migrationBatchWrap.hidden = false;
                    let matched = 0;
                    migrationSources.forEach(source => {
                        const row = document.createElement('tr'), nameCell = document.createElement('td'), choiceCell = document.createElement('td');
                        nameCell.textContent = '#' + source.id + ' - ' + source.name;
                        const select = document.createElement('select');
                        select.name = 'source_variant_ids[' + source.id + ']'; select.required = true;
                        select.className = 'form-control-custom form-select'; select.setAttribute('aria-label', 'Varian untuk ' + source.name);
                        select.appendChild(new Option('-- Pilih Varian Tujuan --', ''));
                        migrationVariants.forEach(v => select.appendChild(new Option(Object.values(v.options).join(' / ').toUpperCase() + ' ? Rp ' + migrationPriceFormat.format(Number(v.price)), v.id)));
                        const match = migrationMatchingVariant([source], productName, migrationVariants);
                        if (match) { select.value = String(match.id); matched++; }
                        choiceCell.appendChild(select); row.appendChild(nameCell); row.appendChild(choiceCell); migrationBatchVariants.appendChild(row);
                    });
                    migrationAutoInfo.textContent = matched + ' dari ' + migrationSources.length + ' produk cocok otomatis. Periksa pilihan; lengkapi varian yang masih kosong.';
                } else {
                    const match = migrationMatchingVariant(migrationSources, productName, migrationVariants);
                    if (match) {
                        migrationVariant.value = String(match.id);
                        updateMigrationVariantInfo();
                        migrationAutoInfo.textContent = 'Produk dan varian dipilih berdasarkan nama produk asal. Pilihan tetap bisa diubah.';
                    } else {
                        migrationAutoInfo.textContent = 'Varian belum bisa dicocokkan secara pasti. Pilih varian tujuan secara manual.';
                    }
                }
            }
            migrationReady = true; migrationSubmit.disabled = false; migrationVariantStatus.hidden = true;
        } catch (error) {
            if (request !== migrationRequest) return;
            migrationVariantStatus.textContent = 'Gagal memuat varian. Pilih ulang produk tujuan.';
        }
    });
    migrationVariant.addEventListener('change', () => {
        updateMigrationVariantInfo();
        migrationAutoInfo.textContent = '';
    });
    migrationModal.addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        if (!button) return;
        migrationForm.reset();
        resetMigrationVariant();
        delete migrationForm.dataset.busy;
        const sources = button.id === 'bulkMigrateProducts'
            ? Array.from(document.querySelectorAll('.product-category-checkbox:checked')).map(checkbox => ({ id: checkbox.value, category: checkbox.dataset.category, name: checkbox.dataset.name, price: Number(checkbox.dataset.price) || 0, count: Number(checkbox.dataset.count) || 0 }))
            : [{ id: button.dataset.id, category: button.dataset.category, name: button.dataset.name, price: Number(button.dataset.price) || 0, count: Number(button.dataset.count) || 0 }];
        migrationSources = sources;
        migrationAutoInfo.textContent = '';
        const sourceIds = sources.map(source => String(source.id));
        const sameCategory = sources.length > 0 && new Set(sources.map(source => source.category)).size === 1;
        migrationForm.elements.source_product_id.value = sourceIds[0] || '';
        const sourceInputs = document.getElementById('migrationSources');
        sourceInputs.replaceChildren();
        sources.forEach(source => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'source_product_ids[]';
            input.value = source.id;
            sourceInputs.appendChild(input);
        });
        const count = sources.reduce((sum, source) => sum + source.count, 0);
        const summary = document.getElementById('migrationSummary');
        summary.textContent = `Produk asal (${sources.length} produk, ${count} item order):`;
        sources.forEach(source => {
            const line = document.createElement('div');
            line.textContent = `#${source.id} - ${source.name} — Rp ${migrationPriceFormat.format(source.price)} (${source.count} item order)`;
            summary.appendChild(line);
        });
        let available = 0;
        Array.from(migrationTarget.options).forEach(option => {
            if (!option.value) return;
            const allowed = sameCategory && !sourceIds.includes(option.value) && option.dataset.category === sources[0].category;
            option.hidden = !allowed;
            option.disabled = !allowed;
            if (allowed) available++;
        });
        let availableFinishings = 0;
        migrationFinishings.querySelectorAll('[data-category]').forEach(entry => {
            const checkbox = entry.querySelector('input');
            const allowed = sameCategory && entry.dataset.category === sources[0].category;
            entry.hidden = !allowed; checkbox.disabled = !allowed; checkbox.checked = false;
            if (allowed) availableFinishings++;
        });
        document.getElementById('migrationFinishingEmpty').hidden = availableFinishings > 0;
        document.getElementById('migrationEmpty').hidden = available > 0;
        migrationSubmit.disabled = available === 0;
        migrationSubmit.textContent = 'Migrasi';
        const suggestion = migrationSuggestedProduct(sources, Array.from(migrationTarget.options));
        if (suggestion) {
            migrationTarget.value = suggestion.value;
            migrationTarget.dispatchEvent(new Event('change'));
        }
    });
    migrationModal.addEventListener('hide.bs.modal', resetMigrationVariant);
    migrationForm.addEventListener('submit', function(event) {
        if (!migrationReady || migrationForm.dataset.busy || !migrationForm.reportValidity()) {
            event.preventDefault();
            return;
        }
        migrationForm.dataset.busy = '1';
        migrationSubmit.disabled = true;
        migrationSubmit.textContent = 'Memigrasikan...';
    });
    const editProdukModal = document.getElementById('modalEditProduk');
    if (editProdukModal) {
        editProdukModal.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            document.getElementById('edit_product_id').value = button.getAttribute('data-id');
            document.getElementById('edit_product_name').value = button.getAttribute('data-name');
            document.getElementById('edit_product_category').value = button.getAttribute('data-category');
            document.getElementById('edit_product_price').value = button.getAttribute('data-price');
            document.getElementById('edit_product_reasonable_price').value = button.getAttribute('data-reasonable-price');
            document.getElementById('edit_product_failed_price').value = button.getAttribute('data-failed-price');
            document.getElementById('edit_product_stock').value = button.getAttribute('data-stock');
            document.getElementById('edit_product_unit_type').value = button.getAttribute('data-unit-type') || 'PCS';
            document.getElementById('edit_product_track_stock').checked = button.getAttribute('data-track-stock') !== '0';
        });
    }

    const editFinishingModal = document.getElementById('modalEditFinishing');
    if (editFinishingModal) {
        editFinishingModal.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            document.getElementById('edit_finishing_id').value = button.getAttribute('data-id');
            document.getElementById('edit_finishing_name').value = button.getAttribute('data-name');
            document.getElementById('edit_finishing_category').value = button.getAttribute('data-category');
            document.getElementById('edit_finishing_price').value = button.getAttribute('data-price');
            document.getElementById('edit_finishing_reasonable_price').value = button.getAttribute('data-reasonable-price');
            document.getElementById('edit_finishing_failed_price').value = button.getAttribute('data-failed-price');
            document.getElementById('edit_finishing_stock').value = button.getAttribute('data-stock');
            document.getElementById('edit_finishing_unit_type').value = button.getAttribute('data-unit-type') || 'PCS';
            document.getElementById('edit_finishing_track_stock').checked = button.getAttribute('data-track-stock') !== '0';
        });
    }
});

function deleteData(type, id) {
    let title = type === 'product' ? 'Hapus Produk?' : 'Hapus Finishing?';
    let url = type === 'product' ? '/action?action=delete_product' : '/action?action=delete_finishing';
    let bodyData = new URLSearchParams();
    
    if (type === 'product') {
        bodyData.append('product_id', id);
    } else {
        bodyData.append('finishing_id', id);
    }

    Swal.fire({
        title: title,
        text: 'Data yang dihapus tidak dapat dikembalikan.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#94a3b8',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        customClass: { popup: 'rounded-4' }
    }).then((result) => {
        if (result.isConfirmed) {
            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: bodyData
            })
            .then(res => res.text())
            .then(data => {
                if (data.trim() === 'OK') {
                    location.reload();
                } else {
                    Swal.fire('Gagal!', 'Terjadi kesalahan saat menghapus data.', 'error');
                }
            });
        }
    });
}
</script>
