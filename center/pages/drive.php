<?php
require_once __DIR__ . '/../functions/centerApi.php';
if (CenterApi::administrator()['access'] !== 'ALL') { http_response_code(403); echo 'Halaman ini hanya untuk akses ALL.'; return; }
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    centerManagementCsrf();
    $connection = CenterApi::post('/drive/connect');
    header('Location: ' . $connection['data']['url']); exit;
}
$data = CenterApi::get('/drive/status');
?>
<div class="page-header"><h2>Google Drive - File Maklun <small class="badge-pill bg-warning-light">Beta</small></h2></div>
<p>File Maklun masih dalam tahap percobaan publik.</p>
<p><?= $data['connected'] ? 'Akun Drive pusat sudah dihubungkan.' : 'Hubungkan akun Google Drive pusat untuk menyimpan lampiran order.' ?></p>
<p>Authorized redirect URI di Google Cloud Console:</p>
<code><?= htmlspecialchars($data['redirect_uri'], ENT_QUOTES, 'UTF-8') ?></code>
<?php if (!$data['configured']): ?><p>Isi GOOGLE_DRIVE_CLIENT_ID dan GOOGLE_DRIVE_CLIENT_SECRET di environment Express, lalu restart aplikasi API.</p><?php else: ?>
<form method="post"><button type="submit" class="btn-primary-custom"><?= $data['connected'] ? 'Hubungkan Ulang' : 'Hubungkan Google Drive' ?></button></form>
<?php endif; ?>
