<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: /login");
    exit;
}

require_once __DIR__ . '/../functions/helpers.php';
require_once __DIR__ . '/../controllers/UserController.php';

$access = isset($_SESSION['admin_logged_in']['access']) ? startEnk('dek', $_SESSION['admin_logged_in']['access']) : '';

$controller = new UserController();
$data = $controller->getIndexData();
$groupedUsers = $data['groupedUsers'];
$deletedUsers = $data['deletedUsers'];
$stores = $data['stores'];
$productionSectionsAvailable = $data['productionSectionsAvailable'];
$migrationAccess = new AdministratorAccessController();
$canMigrateUsers = $migrationAccess->can('migrate_user');
$canManageUsers = $migrationAccess->can('set_user_session');
$migrationAdministrator = CenterApi::administrator();
$migrationStoreIds = [];
$manageableStoreIds = [];
foreach ($stores as $store) {
    $canAccessStore = $migrationAdministrator && ($migrationAdministrator['access'] === 'ALL'
        || ((string)$migrationAdministrator['access'] !== '' && (string)$migrationAdministrator['access'] === (string)$store['administrator']));
    if ($canAccessStore && $canMigrateUsers) $migrationStoreIds[] = (int)$store['store_id'];
    if ($canAccessStore && $canManageUsers) $manageableStoreIds[] = (int)$store['store_id'];
}
$_SESSION['user_desktop_csrf'] = $_SESSION['user_desktop_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['user_migration_csrf'] = $_SESSION['user_migration_csrf'] ?? bin2hex(random_bytes(32));
$migrationUsers = [];
foreach ($groupedUsers as $group) foreach ($group as $user) {
    if (in_array((int)$user['store_id'], $migrationStoreIds, true)) $migrationUsers[] = [
        'user_id' => (int)$user['user_id'], 'store_id' => (int)$user['store_id'], 'name' => $user['name'], 'username' => $user['username'],
    ];
}
require_once __DIR__ . '/../functions/centerManagement.php';
centerManagementScript(0);
$renderUserMigration = function ($user) use ($migrationStoreIds) {
    if (!in_array((int)$user['store_id'], $migrationStoreIds, true)) return;
    ?>
    <button type="button" class="btn-action btn-kelola btn-open" data-bs-toggle="modal" data-bs-target="#migrateUserModal"
        data-id="<?= (int)$user['user_id'] ?>" data-store="<?= (int)$user['store_id'] ?>" data-count="<?= (int)$user['order_count'] ?>"
        data-name="<?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>" <?= !(int)$user['order_count'] ? 'disabled' : '' ?>>Migrasi Order</button>
    <?php
};
?>



<div class="page-header">
    <h2>User & Karyawan</h2>
    <button class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalTambahUser">
        <i class="fas fa-plus"></i> Tambah User
    </button>
</div>

<?php if (empty($groupedUsers)): ?>
    <div class="table-container">
        <table class="table-modern">
            <tr>
                <td class="migrated-style-80">Tidak ada data user aktif ditemukan</td>
            </tr>
        </table>
    </div>
<?php else: ?>
    <?php foreach ($groupedUsers as $storeName => $users): ?>
        <h4 class="store-group-title"><i class="fas fa-store"></i> <?= htmlspecialchars($storeName) ?></h4>
        <div class="table-container users-table-container">
            <div class="table-scroll">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th class="migrated-style-82">No</th>
                            <th class="migrated-style-99">Foto</th>
                            <th>Nama</th>
                            <th>Username</th>
                            <th>Peran</th>
                        <th title="Jumlah order pada toko user ini">Jumlah Order</th>
                            <th class="migrated-style-9">Aksi & Pindah Toko</th>
                            <?php if ($canManageUsers): ?><th class="migrated-style-9">Kelola</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; foreach ($users as $row): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td>
                                    <?php if (!empty($row['picture'])): ?>
                                        <img src="<?= $_ENV['BASE_URL_UPLOAD'] ?>/image/user/<?= htmlspecialchars($row['picture']) ?>" alt="Foto" class="img-thumbnail-small" />
                                    <?php else: ?>
                                        <div class="img-placeholder"><i class="fas fa-user"></i></div>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
                                <td><?= htmlspecialchars($row['username']) ?></td>
                                <td><span class="badge-role"><?= htmlspecialchars($row['role']) ?></span>
                                    <?php if ($row['role'] === 'PRODUKSI'): ?>
                                        <small class="d-block mt-1"><?= htmlspecialchars(implode(', ', $row['production_sections'] ?? []) ?: 'OUTDOOR') ?></small>
                                    <?php endif; ?>
                                </td>
                            <td><?= number_format((int)$row['order_count'], 0, ',', '.') ?></td>
                                <td class="migrated-style-9">
                                    <?php $renderUserMigration($row); ?>
                                    <button type="button" class="btn-action btn-warning me-1"
                                        data-bs-toggle="modal" 
                                        data-bs-target="#editModal"
                                        data-user-id="<?= $row['user_id'] ?>"
                                        data-name="<?= htmlspecialchars($row['name']) ?>"
                                        data-username="<?= htmlspecialchars($row['username']) ?>"
                                        data-initial="<?= htmlspecialchars($row['initial']) ?>"
                                        data-role="<?= htmlspecialchars($row['role']) ?>"
                                        data-production-sections="<?= htmlspecialchars(implode(',', $row['production_sections'])) ?>"
                                        data-store-id="<?= $row['store_id'] ?>"
                                        title="Edit User">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    
                                    <button type="button" class="btn-action btn-danger me-2"
                                        onclick="deleteUser(<?= $row['user_id'] ?>)" 
                                        title="Hapus User">
                                        <i class="fas fa-trash"></i>
                                    </button>

                                    <div class="dropdown d-inline-block user-store-dropdown">
                                        <button class="btn btn-sm btn-outline-primary migrated-style-100 user-store-toggle" type="button">
                                            Pindah
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 migrated-style-20">
                                            <?php foreach ($stores as $store): ?>
                                                <li>
                                                    <a class="dropdown-item py-2" href="#" onclick="changeStore(<?= $row['user_id'] ?>, <?= $store['store_id'] ?>, '<?= addslashes(htmlspecialchars($store['name'])) ?>'); return false;">
                                                        <?= htmlspecialchars($store['name']) ?>
                                                    </a>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </td>
                                <?php if ($canManageUsers): ?>
                                    <td class="migrated-style-9">
                                        <?php if (in_array((int)$row['store_id'], $manageableStoreIds, true)): ?>
                                            <form class="userDesktopForm d-inline-block" method="post" action="/action?action=set_user_session"><?= centerManagementFields() ?>
                                                <input type="hidden" name="user_id" value="<?= (int)$row['user_id'] ?>">
                                                <input type="hidden" name="store_id" value="<?= (int)$row['store_id'] ?>">
                                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['user_desktop_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="btn-action btn-kelola btn-danger" style="font:inherit">Kelola</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php if (!empty($deletedUsers)): ?>
    <hr class="migrated-style-101">
    <h4 class="store-group-title deleted"><i class="fas fa-trash-alt"></i> User Terhapus</h4>
    <div class="table-container">
        <div class="table-scroll">
            <table class="table-modern">
                <thead>
                    <tr>
                        <th class="migrated-style-82">No</th>
                        <th>Nama</th>
                        <th>Username</th>
                        <th>Toko Terakhir</th>
                        <th>Peran</th>
                        <th title="Jumlah order pada toko user ini">Jumlah Order</th>
                        <th class="migrated-style-9">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; foreach ($deletedUsers as $row): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><strong class="migrated-style-102"><?= htmlspecialchars($row['name']) ?></strong></td>
                            <td><?= htmlspecialchars($row['username']) ?></td>
                            <td><?= htmlspecialchars($row['store_name'] ?: 'Tanpa Toko') ?></td>
                            <td><span class="badge-role"><?= htmlspecialchars($row['role']) ?></span></td>
                            <td><?= number_format((int)$row['order_count'], 0, ',', '.') ?></td>
                            <td class="migrated-style-9">
                                <?php $renderUserMigration($row); ?>
                                <button type="button" class="btn-action btn-restore" 
                                    onclick="restoreUser(<?= $row['user_id'] ?>)" 
                                    title="Restore User">
                                    <i class="fas fa-undo"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php if ($canMigrateUsers): ?>
<div class="modal fade" id="migrateUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-content-custom" method="post" action="/action?action=migrate_user" id="migrateUserForm"><?= centerManagementFields() ?>
            <div class="modal-header modal-header-custom"><h5 class="modal-title-custom">Migrasi Order User</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body modal-body-custom">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['user_migration_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="source_user_id" id="migrate_source_user">
                <input type="hidden" name="store_id" id="migrate_user_store">
                <p>User asal: <strong id="migrate_user_name"></strong></p>
                <p id="migrate_user_count"></p>
                <label for="migrate_target_user" class="form-label-custom">User tujuan (toko yang sama)</label>
                <select name="target_user_id" id="migrate_target_user" class="form-control-custom form-select" required></select>
                <p class="mt-3 mb-0">Seluruh order user asal pada toko ini akan dipindahkan ke user tujuan. Data akun tetap tersimpan.</p>
            </div>
            <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom" id="migrate_user_submit" disabled>Migrasi Order</button></div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const users = <?= json_encode($migrationUsers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const modal = document.getElementById('migrateUserModal');
    const form = document.getElementById('migrateUserForm');
    const target = document.getElementById('migrate_target_user');
    const submit = document.getElementById('migrate_user_submit');
    modal.addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        if (!button) return;
        form.reset();
        document.getElementById('migrate_source_user').value = button.dataset.id;
        document.getElementById('migrate_user_store').value = button.dataset.store;
        document.getElementById('migrate_user_name').textContent = `${button.dataset.name} (#${button.dataset.id})`;
        document.getElementById('migrate_user_count').textContent = `${Number(button.dataset.count).toLocaleString('id-ID')} order pada toko ini.`;
        const choices = users.filter(user => String(user.store_id) === button.dataset.store && String(user.user_id) !== button.dataset.id);
        target.replaceChildren(new Option(choices.length ? 'Pilih user tujuan' : 'Tidak ada user tujuan aktif di toko ini', ''));
        choices.forEach(user => target.add(new Option(`${user.name} (${user.username}) #${user.user_id}`, user.user_id)));
        if (choices.length === 1) target.value = String(choices[0].user_id);
        submit.disabled = !target.value;
        submit.textContent = 'Migrasi Order';
    });
    target.addEventListener('change', () => { submit.disabled = !target.value; });
    form.addEventListener('submit', () => { submit.disabled = true; submit.textContent = 'Memigrasikan...'; });
});
</script>
<?php endif; ?>

<div class="modal fade" id="modalTambahUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content modal-content-custom" method="post" action="/action?action=add_user" enctype="multipart/form-data"><?= centerManagementFields() ?>
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Tambah User Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <div class="mb-3">
                    <label class="form-label-custom">Nama Lengkap</label>
                    <input type="text" class="form-control-custom" name="name" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Username</label>
                    <input type="text" class="form-control-custom" name="username" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Password</label>
                    <input type="password" class="form-control-custom" name="password" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Initial (Singkatan Nama)</label>
                    <input type="text" class="form-control-custom" name="initial" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Peran</label>
                    <select name="role" class="form-control-custom form-select" required>
                        <option value="">-- Pilih Peran --</option>
                        <option value="ADMIN">ADMIN</option>
                        <option value="SETTING">SETTING</option>
                        <option value="ONLINE">ONLINE</option>
                        <option value="PRODUKSI">PRODUKSI</option>
                    </select>
                </div>
                <div class="mb-3" data-production-field data-available="<?= $productionSectionsAvailable ? '1' : '0' ?>" hidden>
                    <label for="add_production_section" class="form-label-custom">Bagian Produksi</label>
                    <input type="hidden" name="production_sections_present" value="1" disabled>
                    <select name="production_sections" id="add_production_section" class="form-control-custom form-select" disabled>
                        <?php foreach (PRODUCTION_SECTIONS as $section): ?>
                            <option value="<?= $section ?>" <?= $section === 'OUTDOOR' ? 'selected' : '' ?>><?= $section ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$productionSectionsAvailable): ?><small>Pengaturan bagian produksi belum tersedia.</small><?php endif; ?>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Toko</label>
                    <select name="store_id" class="form-control-custom form-select" required>
                        <option value="">-- Pilih Toko --</option>
                        <?php foreach ($stores as $s): ?>
                            <option value="<?= $s['store_id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Foto (Otomatis Dikompres)</label>
                    <input type="file" class="form-control-custom" name="picture" accept="image/*">
                </div>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary migrated-style-20" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-primary-custom migrated-style-94">Simpan User</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content modal-content-custom" method="post" action="/action?action=edit_user" enctype="multipart/form-data"><?= centerManagementFields() ?>
            <input type="hidden" name="user_id" id="edit_user_id">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title-custom">Edit User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <div class="mb-3">
                    <label class="form-label-custom">Nama Lengkap</label>
                    <input type="text" class="form-control-custom" name="name" id="edit_name" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Username</label>
                    <input type="text" class="form-control-custom" name="username" id="edit_username" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Password (Kosongkan jika tidak diubah)</label>
                    <input type="password" class="form-control-custom" name="password" placeholder="***">
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Initial (Singkatan Nama)</label>
                    <input type="text" class="form-control-custom" name="initial" id="edit_initial" required>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Peran</label>
                    <select name="role" id="edit_role" class="form-control-custom form-select" required>
                        <option value="">-- Pilih Peran --</option>
                        <option value="ADMIN">ADMIN</option>
                        <option value="SETTING">SETTING</option>
                        <option value="ONLINE">ONLINE</option>
                        <option value="PRODUKSI">PRODUKSI</option>
                    </select>
                </div>
                <div class="mb-3" data-production-field data-available="<?= $productionSectionsAvailable ? '1' : '0' ?>" hidden>
                    <label for="edit_production_section" class="form-label-custom">Bagian Produksi</label>
                    <input type="hidden" name="production_sections_present" value="1" disabled>
                    <select name="production_sections" id="edit_production_section" class="form-control-custom form-select" disabled>
                        <?php foreach (PRODUCTION_SECTIONS as $section): ?>
                            <option value="<?= $section ?>" <?= $section === 'OUTDOOR' ? 'selected' : '' ?>><?= $section ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$productionSectionsAvailable): ?><small>Pengaturan bagian produksi belum tersedia.</small><?php endif; ?>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Toko</label>
                    <select name="store_id" id="edit_store_id" class="form-control-custom form-select" required>
                        <option value="">-- Pilih Toko --</option>
                        <?php foreach ($stores as $s): ?>
                            <option value="<?= $s['store_id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label-custom">Foto (Biarkan kosong jika tidak diubah)</label>
                    <input type="file" class="form-control-custom" name="picture" accept="image/*">
                </div>
            </div>
            <div class="modal-footer modal-footer-custom">
                <button type="button" class="btn btn-secondary migrated-style-20" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success migrated-style-103">Simpan Perubahan</button>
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
document.addEventListener('submit', async function(e) {
    if (!e.target?.classList.contains('userDesktopForm')) return;
    e.preventDefault();
    const form = e.target;
    const button = form.querySelector('button[type="submit"]');
    if (button.disabled) return;
    button.disabled = true;
    try {
        const response = await centerFetch('/action?action=set_user_session', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams(new FormData(form)).toString()
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Gagal menyiapkan sesi aplikasi.');
        if (!/^mgodesktop:\/\/login\?ticket=[a-f0-9]{64}$/.test(result.data?.url || '')) throw new Error('Tautan aplikasi tidak valid.');
        window.location.href = result.data.url;
        Swal.fire({
            icon: 'info', title: 'Membuka MgoDesktop',
            html: '<p>Izinkan browser membuka aplikasi. Gunakan MgoDesktop versi terbaru.</p><a class="btn-primary-custom" href="' + result.data.url + '">Buka aplikasi</a>',
            confirmButtonText: 'Tutup'
        });
    } catch (error) {
        Swal.fire({ icon: 'error', title: 'Gagal', text: error.message || 'Gagal membuka MgoDesktop.' });
    } finally {
        button.disabled = false;
    }
});

function updateProductionFields(form, selected) {
    const field = form?.querySelector('[data-production-field]');
    if (!field) return;
    const select = field.querySelector('select');
    if (selected !== undefined) select.value = selected || 'OUTDOOR';
    if (!select.value) select.value = 'OUTDOOR';
    field.hidden = form.querySelector('[name="role"]').value !== 'PRODUKSI';
    const disabled = field.hidden || field.dataset.available !== '1';
    field.querySelectorAll('input, select').forEach(input => { input.disabled = disabled; });
    select.required = !disabled;
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('[data-production-field]').forEach(field => {
        const form = field.closest('form');
        form.querySelector('[name="role"]').addEventListener('change', () => updateProductionFields(form));
        form.addEventListener('reset', () => queueMicrotask(() => updateProductionFields(form)));
        updateProductionFields(form);
    });
    document.getElementById('modalTambahUser').addEventListener('show.bs.modal', event => {
        const form = event.target.querySelector('form');
        form.reset();
        updateProductionFields(form, 'OUTDOOR');
    });
    const editModal = document.getElementById('editModal');
    if (editModal) {
        editModal.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            if (!button) return;
            const form = event.target.querySelector('form');
            form.reset();
            document.getElementById('edit_user_id').value = button.getAttribute('data-user-id');
            document.getElementById('edit_name').value = button.getAttribute('data-name');
            document.getElementById('edit_username').value = button.getAttribute('data-username');
            document.getElementById('edit_initial').value = button.getAttribute('data-initial');
            document.getElementById('edit_role').value = button.getAttribute('data-role');
            updateProductionFields(form, (button.getAttribute('data-production-sections') || '').split(',')[0]);
            document.getElementById('edit_store_id').value = button.getAttribute('data-store-id');
        });
    }

    let openStoreMenu = null;
    let openStoreToggle = null;

    const positionStoreMenu = () => {
        if (!openStoreMenu || !openStoreToggle) return;

        const rect = openStoreToggle.getBoundingClientRect();
        const menuWidth = openStoreMenu.offsetWidth || 180;
        const menuHeight = openStoreMenu.offsetHeight || 0;
        const left = Math.max(8, Math.min(rect.right - menuWidth, window.innerWidth - menuWidth - 8));
        const belowTop = rect.bottom + 4;
        const aboveTop = rect.top - menuHeight - 4;
        const top = belowTop + menuHeight <= window.innerHeight - 8 || aboveTop < 8
            ? Math.max(8, belowTop)
            : aboveTop;

        openStoreMenu.style.top = `${top}px`;
        openStoreMenu.style.left = `${left}px`;
    };

    const closeStoreMenu = () => {
        if (!openStoreMenu) return;
        openStoreMenu.classList.remove('show');
        openStoreMenu.classList.remove('user-store-menu-overlay');
        openStoreMenu.style.top = '';
        openStoreMenu.style.left = '';
        openStoreMenu.style.position = '';
        openStoreMenu.style.zIndex = '';
        openStoreMenu.style.maxHeight = '';
        openStoreMenu.style.overflowY = '';
        openStoreMenu.style.overscrollBehavior = '';
        openStoreToggle?.closest('.user-store-dropdown')?.appendChild(openStoreMenu);
        openStoreMenu = null;
        openStoreToggle = null;
    };

    document.querySelectorAll('.user-store-toggle').forEach((toggle) => {
        toggle.addEventListener('click', function(event) {
            event.preventDefault();
            event.stopPropagation();

            const dropdown = toggle.closest('.user-store-dropdown');
            const menu = dropdown?.querySelector('.dropdown-menu');
            if (!menu) return;
            if (openStoreMenu === menu) {
                closeStoreMenu();
                return;
            }

            closeStoreMenu();
            openStoreToggle = toggle;
            openStoreMenu = menu;
            document.body.appendChild(menu);
            menu.classList.add('show');
            menu.classList.add('user-store-menu-overlay');
            menu.style.position = 'fixed';
            menu.style.zIndex = '2000';
            menu.style.maxHeight = Math.min(window.innerHeight * 0.7, 360) + 'px';
            menu.style.overflowY = 'auto';
            menu.style.overscrollBehavior = 'contain';

            positionStoreMenu();
        });
    });

    document.addEventListener('click', function(event) {
        if (openStoreMenu && !openStoreMenu.contains(event.target) && event.target !== openStoreToggle) {
            closeStoreMenu();
        }
    });
    document.addEventListener('wheel', function(event) {
        if (openStoreMenu?.contains(event.target)) {
            event.preventDefault();
            event.stopPropagation();
            openStoreMenu.scrollTop += event.deltaY;
        }
    }, { capture: true, passive: false });
    window.addEventListener('resize', positionStoreMenu);
    window.addEventListener('scroll', function(event) {
        if (!openStoreMenu?.contains(event.target)) {
            positionStoreMenu();
        }
    }, true);
});

function deleteUser(userId) {
    Swal.fire({
        title: 'Hapus User?',
        text: 'User ini akan dipindahkan ke daftar terhapus.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#94a3b8',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        customClass: { popup: 'rounded-4' }
    }).then((result) => {
        if (result.isConfirmed) {
            centerFetch('/action?action=delete_user', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ user_id: userId })
            })
            .then(res => res.text())
            .then(data => {
                if (data.trim() === 'OK') {
                    location.reload();
                } else {
                    Swal.fire('Gagal!', 'Gagal menghapus user.', 'error');
                }
            });
        }
    });
}

function restoreUser(userId) {
    Swal.fire({
        title: 'Restore User?',
        text: 'User akan dikembalikan ke daftar aktif.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#94a3b8',
        confirmButtonText: 'Ya, Restore',
        cancelButtonText: 'Batal',
        customClass: { popup: 'rounded-4' }
    }).then((result) => {
        if (result.isConfirmed) {
            centerFetch('/action?action=restore_user', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ user_id: userId })
            })
            .then(res => res.text())
            .then(data => {
                if (data.trim() === 'OK') {
                    location.reload();
                } else {
                    Swal.fire('Gagal!', 'Gagal merestore user.', 'error');
                }
            });
        }
    });
}

function changeStore(userId, storeId, storeName) {
    Swal.fire({
        title: 'Konfirmasi',
        text: `Apakah Anda yakin ingin memindahkan user ke toko ${storeName}?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#3b82f6',
        cancelButtonColor: '#94a3b8',
        confirmButtonText: 'Ya, Pindahkan',
        cancelButtonText: 'Batal',
        customClass: { popup: 'rounded-4' }
    }).then((result) => {
        if (result.isConfirmed) {
            centerFetch('/action?action=change_user_store', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ user_id: userId, store_id: storeId })
            })
            .then(res => res.text())
            .then(data => {
                if (data.trim() === 'OK') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: 'User berhasil dipindahkan.',
                        timer: 1500,
                        showConfirmButton: false,
                        customClass: { popup: 'rounded-4' }
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire('Gagal!', data, 'error');
                }
            });
        }
    });
}
</script>