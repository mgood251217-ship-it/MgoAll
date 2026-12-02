<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$scriptDirectory = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$loginActivityBase = $scriptDirectory !== '' ? '/' . $scriptDirectory : '';
$loginActivityPath = $loginActivityBase . '/login-activity';

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: ' . $loginActivityBase . '/login');
    exit;
}

require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../controllers/LoginActivityController.php';
$controller = new LoginActivityController($koneksi);
if (!$controller->canView()) {
    http_response_code(403);
    echo '<div class="alert alert-danger">Halaman ini hanya untuk akun dengan akses ALL.</div>';
    return;
}

$escape = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
try {
    $data = $controller->getData();
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo '<div class="alert alert-danger">' . $escape($e->getMessage()) . '</div>';
    echo '<a href="' . $escape($loginActivityPath) . '">Kembali ke Aktivitas Login</a>';
    return;
}

$sources = LoginActivityController::SOURCES;
$pageUrl = function ($page) use ($data, $escape, $loginActivityPath) {
    $params = [
        'store_id' => $data['store'],
        'source' => $data['source'],
        'start_date' => $data['start'],
        'end_date' => $data['end'],
        'page' => $page
    ];
    return $escape($loginActivityPath . '?' . http_build_query($params));
};
?>
<div class="page-header">
    <h2>Aktivitas Login</h2>
</div>

<div class="filter-card">
    <form method="get" action="<?= $escape($loginActivityPath) ?>" class="filter-form">
        <div class="form-group">
            <label for="loginStore">Toko</label>
            <select class="form-control" name="store_id" id="loginStore">
                <option value="0">Semua toko</option>
                <?php foreach ($data['stores'] as $store): ?>
                    <option value="<?= (int)$store['store_id'] ?>" <?= (int)$store['store_id'] === $data['store'] ? 'selected' : '' ?>>
                        <?= $escape($store['name'] . ($store['branch'] ? ' - ' . $store['branch'] : '')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="loginStart">Dari tanggal</label>
            <input type="date" class="form-control" id="loginStart" name="start_date" value="<?= $escape($data['start']) ?>" required>
        </div>
        <div class="form-group">
            <label for="loginEnd">Sampai tanggal</label>
            <input type="date" class="form-control" id="loginEnd" name="end_date" value="<?= $escape($data['end']) ?>" required>
        </div>
        <div class="form-group">
            <label for="loginSource">Sumber login</label>
            <select class="form-control" name="source" id="loginSource">
                <option value="">Semua sumber</option>
                <?php foreach ($sources as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $data['source'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="align-self:end">
            <button class="btn-primary-custom" type="submit">Tampilkan</button>
        </div>
    </form>
</div>

<p><?= number_format($data['total'], 0, ',', '.') ?> login berhasil, diurutkan dari yang terbaru.</p>
<div class="table-container">
    <div class="table-scroll">
        <table class="table-modern">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>User</th>
                    <th>Toko</th>
                    <th>Sumber</th>
                    <th>Alamat IP</th>
                    <th>Administrator melalui Center</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$data['rows']): ?>
                    <tr><td colspan="6">Tidak ada aktivitas login yang sesuai.</td></tr>
                <?php endif; ?>
                <?php foreach ($data['rows'] as $row): ?>
                    <tr>
                        <td style="white-space:nowrap"><?= $escape($row['date']) ?></td>
                        <td>
                            <strong><?= $escape($row['user_name'] ?? 'User dihapus') ?></strong><br>
                            <small><?= $escape($row['username'] ?? '') ?> (#<?= (int)$row['user_id'] ?>)</small>
                        </td>
                        <td>
                            <?php if ($row['store_id'] === null): ?>
                                Belum tercatat
                            <?php else: ?>
                                <?= $escape(($row['store_name'] ?? 'Toko dihapus') . (!empty($row['branch']) ? ' - ' . $row['branch'] : '')) ?>
                                <small>(#<?= (int)$row['store_id'] ?>)</small>
                            <?php endif; ?>
                        </td>
                        <td><?= $escape($sources[$row['source'] ?? ''] ?? 'Belum tercatat') ?></td>
                        <td style="overflow-wrap:anywhere"><?= $escape($row['address']) ?></td>
                        <td>
                            <?php if ($row['administrator_id'] !== null): ?>
                                <?= $escape($row['administrator_name'] ?? 'Akun dihapus') ?> (#<?= (int)$row['administrator_id'] ?>)
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($data['totalPages'] > 1): ?>
    <nav class="d-flex align-items-center gap-3 mt-3" aria-label="Halaman aktivitas login">
        <?php if ($data['page'] > 1): ?>
            <a class="btn-secondary-custom" href="<?= $pageUrl($data['page'] - 1) ?>">Sebelumnya</a>
        <?php endif; ?>
        <span>Halaman <?= $data['page'] ?> dari <?= $data['totalPages'] ?></span>
        <?php if ($data['page'] < $data['totalPages']): ?>
            <a class="btn-secondary-custom" href="<?= $pageUrl($data['page'] + 1) ?>">Berikutnya</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
