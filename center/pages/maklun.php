<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$base = $base !== '' ? '/' . $base : '';
if (empty($_SESSION['admin_logged_in'])) { header('Location: ' . $base . '/login'); exit; }
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/../controllers/MaklunController.php';
$escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
try { $data = (new MaklunController())->getData(); }
catch (Throwable $e) {
    if ($e instanceof CenterApiException) throw $e;
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    error_log('Center maklun page: ' . $e->getMessage());
    echo '<div class="alert alert-danger">' . $escape($e instanceof InvalidArgumentException ? $e->getMessage() : 'Maklun belum dapat dimuat. Periksa kelengkapan file dan database.') . '</div>';
    return;
}
$_SESSION['order_maklun_csrf'] = $_SESSION['order_maklun_csrf'] ?? bin2hex(random_bytes(32));
$filters = ['store_id' => $data['store'], 'start_date' => $data['start'], 'end_date' => $data['end'], 'tab' => $data['tab']];
$url = function ($changes = []) use ($filters, $base, $escape) { return $escape($base . '/maklun?' . http_build_query(array_merge($filters, $changes))); };
$dates = function ($value) use ($escape) { return $value ? $escape(date('d M Y, H:i', strtotime($value))) : '-'; };
$statuses = ['BELUM' => 'Belum diproses', 'DIPROSES' => 'Diproses', 'SELESAI' => 'Selesai'];
$allowedStores = array_map('intval', array_column($data['stores'], 'store_id'));
$incoming = $data['tab'] === 'masuk';
require_once __DIR__ . '/../functions/centerManagement.php';
centerManagementScript((int)$data['store']);
?>
<div class="page-header"><h2>Kelola Maklun</h2></div>
<div class="filter-card">
    <form method="get" action="<?= $escape($base . '/maklun') ?>" class="filter-form">
        <input type="hidden" name="tab" value="<?= $escape($data['tab']) ?>">
        <div class="form-group"><label for="maklunStore">Toko</label>
            <select name="store_id" id="maklunStore" class="form-control">
                <?php if (!$data['stores']): ?><option value="0">Tidak ada toko</option><?php endif; ?>
                <?php foreach ($data['stores'] as $store): ?><option value="<?= (int)$store['store_id'] ?>" <?= (int)$store['store_id'] === $data['store'] ? 'selected' : '' ?>><?= $escape($store['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group"><label for="maklunStart">Dari tanggal order</label><input type="date" name="start_date" id="maklunStart" class="form-control" value="<?= $escape($data['start']) ?>" required></div>
        <div class="form-group"><label for="maklunEnd">Sampai tanggal order</label><input type="date" name="end_date" id="maklunEnd" class="form-control" value="<?= $escape($data['end']) ?>" required></div>
        <div class="form-group" style="align-self:end"><button type="submit" class="btn-primary-custom">Tampilkan</button></div>
    </form>
</div>
<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Jenis maklun">
    <?php foreach (['masuk' => 'Maklun Masuk', 'keluar' => 'Maklun Keluar'] as $tab => $label): ?>
        <a class="<?= $tab === $data['tab'] ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab' => $tab]) ?>" <?= $tab === $data['tab'] ? 'aria-current="page"' : '' ?>><?= $label ?> (<?= $data['counts'][$tab] ?>)</a>
    <?php endforeach; ?>
</nav>
<p>Total <?= $incoming ? 'maklun masuk' : 'maklun keluar' ?>: <strong><?= format_rupiah($data['total']) ?></strong></p>
<div class="table-container"><div class="table-scroll"><table class="table-modern" id="maklunTable">
    <thead><tr><th>Order</th><th>Item</th><th>Qty</th><th>Tarif</th><th>Jumlah</th><th><?= $incoming ? 'Dari Cabang' : 'Ke Cabang' ?></th><th>Tanggal Order</th><th>Deadline</th><th>Proses</th><?php if (!$incoming): ?><th>Aksi</th><?php endif; ?></tr></thead>
    <tbody>
    <?php if (!$data['rows']): ?><tr><td colspan="<?= $incoming ? 9 : 10 ?>">Tidak ada maklun pada rentang tanggal ini.</td></tr><?php endif; ?>
    <?php foreach ($data['rows'] as $row): ?>
        <?php $source = $incoming ? (int)$row['store_id'] : $data['store']; $status = $row['maklun_process']; ?>
        <tr data-item-id="<?= (int)$row['order_item_id'] ?>" data-order-id="<?= (int)$row['order_id'] ?>" data-destination="<?= (int)($row['maklun'] ?? $data['store']) ?>">
            <td><?php if (in_array($source, $allowedStores, true)): ?><a href="<?= $escape($base . '/order?' . http_build_query(['id' => startEnk('enk', $row['order_id']), 'store_id' => startEnk('enk', $source)])) ?>">#<?= (int)$row['order_id'] ?></a><?php else: ?>#<?= (int)$row['order_id'] ?><?php endif; ?></td>
            <td style="min-width:200px;max-width:320px;overflow-wrap:anywhere"><strong><?= $escape($row['judul']) ?></strong>
                <?php if (!empty($row['variant'])): ?><br><small>Varian: <?= $escape($row['variant']['label']) ?></small><?php endif; ?>
                <br><small>Ukuran: <?= $escape($row['size'] ?: '-') ?></small>
                <br><small>Finishing: <?= $escape($row['finishing_names']) ?></small>
            </td>
            <td><?= format_stock($row['quantity']) ?></td><td style="white-space:nowrap"><?= format_rupiah($row['harga_satuan_calc']) ?></td><td style="white-space:nowrap"><strong><?= format_rupiah($row['jumlah_harga_calc']) ?></strong></td>
            <td><?= $escape($row['branch_name'] ?: '-') ?></td><td style="white-space:nowrap"><?= $dates($row['date']) ?></td><td style="white-space:nowrap"><?= $dates($row['deadline']) ?></td>
            <td style="min-width:140px;max-width:240px;overflow-wrap:anywhere"><?= $escape($status === null ? 'Belum tersedia' : ($statuses[strtoupper(trim($status))] ?? ($status ?: 'Belum diproses'))) ?></td>
            <?php if (!$incoming): ?><td><button type="button" class="btn-action btn-kelola btn-open" data-action="assign">Atur Maklun</button></td><?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
<?php if ($data['totalPages'] > 1): ?>
<nav class="d-flex align-items-center gap-3 mt-3" aria-label="Halaman maklun">
    <?php if ($data['page'] > 1): ?><a class="btn-secondary-custom" href="<?= $url(['page' => $data['page'] - 1]) ?>">Sebelumnya</a><?php endif; ?>
    <span>Halaman <?= $data['page'] ?> dari <?= $data['totalPages'] ?></span>
    <?php if ($data['page'] < $data['totalPages']): ?><a class="btn-secondary-custom" href="<?= $url(['page' => $data['page'] + 1]) ?>">Berikutnya</a><?php endif; ?>
</nav>
<?php endif; ?>
<?php if (!$incoming): ?>
<script>
document.getElementById('maklunTable').addEventListener('click', async event => {
    const button = event.target.closest('[data-action="assign"]');
    if (!button || button.disabled) return;
    const row = button.closest('tr');
    const stores = <?= json_encode($data['destinations'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const destinations = Object.fromEntries(stores.filter(store => Number(store.store_id) !== <?= (int)$data['store'] ?>).map(store => [String(store.store_id), store.name]));
    destinations['0'] = 'Batalkan Maklun';
    const result = await Swal.fire({
        title: 'Toko Tujuan Maklun', text: row.cells[1].textContent.trim(),
        input: 'select', inputLabel: 'Pilih toko tujuan',
        inputOptions: destinations, inputValue: row.dataset.destination,
        showCancelButton: true, confirmButtonText: 'Simpan Maklun', cancelButtonText: 'Batal',
        showLoaderOnConfirm: true, allowOutsideClick: () => !Swal.isLoading(),
        preConfirm: async target => {
            try {
                const body = new URLSearchParams({ store_id: target, order_id: row.dataset.orderId, order_item_id: row.dataset.itemId, csrf: <?= json_encode($_SESSION['order_maklun_csrf']) ?> });
                const response = await centerFetch(<?= json_encode($base . '/action?action=maklun') ?>, { method: 'POST', body });
                const data = await response.json();
                if (!response.ok || !data.success) throw new Error(data.message || 'Maklun gagal disimpan.');
                return data;
            } catch (error) { Swal.showValidationMessage(error.message || 'Gagal menghubungi server.'); return false; }
        }
    });
    if (result.isConfirmed) window.location.reload();
});
</script>
<?php endif; ?>
