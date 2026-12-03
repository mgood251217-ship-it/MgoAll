<?php
if (session_status()===PHP_SESSION_NONE) session_start();
$base=trim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '')),'/');
$base=$base!=='' ? '/'.$base : '';
if (empty($_SESSION['admin_logged_in'])) { header('Location: '.$base.'/login'); exit; }
require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../controllers/GlobalFinishingController.php';
$controller=new GlobalFinishingController($koneksi);
if (!$controller->canView()) { http_response_code(403); echo '<div class="alert alert-danger">Halaman ini hanya untuk akun dengan akses ALL.</div>'; return; }
$escape=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
try { $data=$controller->getData(); }
catch(Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    error_log('Global finishing page: '.$e->getMessage());
    echo '<div class="alert alert-danger">'.$escape($e instanceof InvalidArgumentException ? $e->getMessage() : 'Finishing global belum dapat dimuat. Periksa file dan skema database.').'</div>'; return;
}
$_SESSION['global_finishing_csrf']=$_SESSION['global_finishing_csrf'] ?? bin2hex(random_bytes(32));
$csrf=$escape($_SESSION['global_finishing_csrf']);
$path=$base.'/global-finishings'; $action=$base.'/action?action=save_global_finishing';
$global=$data['selected']; $local=$data['local'];
$filters=['tab'=>$data['tab'],'global_category'=>$data['category'],'global_id'=>$data['globalId'],'store_id'=>$data['store'],'finishing_id'=>$data['finishing']];
$url=function($changes=[])use($path,$filters,$escape){return $escape($path.'?'.http_build_query(array_merge($filters,$changes)));};
$hidden=function($except=[])use($filters,$escape){foreach($filters as $name=>$value)if(!in_array($name,$except,true))echo '<input type="hidden" name="'.$name.'" value="'.$escape($value).'">';};
$creating=!$global && ($_GET['create'] ?? '')==='1';
$connectionLabels=['linked'=>'Terhubung','unlinked'=>'Belum terhubung','missing'=>'Master tidak tersedia'];
?>
<div class="page-header"><h2>Finishing Global</h2></div>
<?php foreach(['success','error'] as $type): ?>
    <?php if(!empty($_SESSION['global_finishing_'.$type])): ?>
        <div class="alert alert-<?= $type==='error' ? 'danger' : 'success' ?>"><?= $escape($_SESSION['global_finishing_'.$type]) ?></div>
        <?php unset($_SESSION['global_finishing_'.$type]); ?>
    <?php endif; ?>
<?php endforeach; ?>
<?php if(!$data['ready']): ?>
    <div class="filter-card">Jalankan <code>center/utils/global_finishings.sql</code> sekali untuk menyiapkan master dari toko 25 beserta tarif maklun dan harga kegagalannya.</div>
<?php else: ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="<?= $data['tab']==='prices' ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab'=>'prices']) ?>">Tarif Maklun &amp; Kegagalan</a>
        <a class="<?= $data['tab']==='links' ? 'btn-primary-custom' : 'btn-secondary-custom' ?>" href="<?= $url(['tab'=>'links']) ?>">Hubungkan Finishing Lokal</a>
    </div>
    <div class="filter-card">
        <form method="get" action="<?= $escape($path) ?>" class="filter-form">
            <?php $hidden(['global_category','global_id']); ?>
            <div class="form-group"><label for="finishingGlobalCategory">Kategori</label>
                <select id="finishingGlobalCategory" name="global_category" class="form-control" onchange="this.form.elements.global_id.value='0';this.form.submit()">
                    <?php foreach($data['categories'] as $category): ?><option value="<?= $escape($category) ?>" <?= $category===$data['category'] ? 'selected' : '' ?>><?= $escape($category ?: 'Tanpa Kategori') ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="flex:1"><label for="finishingGlobalId">Finishing global</label>
                <select id="finishingGlobalId" name="global_id" class="form-control" onchange="this.form.submit()">
                    <option value="0">Pilih finishing</option>
                    <?php foreach($data['options'] as $row): ?><option value="<?= (int)$row['id'] ?>" <?= (int)$row['id']===$data['globalId'] ? 'selected' : '' ?>><?= $escape($row['name'].' ('.$row['unit_type'].')') ?></option><?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>
    <?php if($data['tab']==='prices'): ?>
        <?php if($global): ?>
            <div class="filter-card">
                <h3><?= $escape($global['name']) ?></h3>
                <p><?= $escape(($global['category'] ?: 'Tanpa Kategori').' / '.$global['unit_type']) ?></p>
                <p class="small"><?= count($data['linked']) ?> finishing di <?= count(array_unique(array_column($data['linked'],'store_id'))) ?> cabang terhubung ke master ini.</p>
                <form method="post" action="<?= $escape($action) ?>">
                    <?php $hidden(); ?><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="command" value="prices">
                    <div class="filter-form mb-3">
                        <div class="form-group" style="flex:1"><label for="finishingMaklun">Maklun per <?= $escape($global['unit_type']) ?></label><input id="finishingMaklun" name="maklun_price" type="number" class="form-control" min="0" max="9999999999999.99" step="0.01" value="<?= $escape($global['maklun_price']) ?>" required></div>
                        <div class="form-group" style="flex:1"><label for="finishingFailure">Kegagalan per <?= $escape($global['unit_type']) ?></label><input id="finishingFailure" name="failed_price" type="number" class="form-control" min="0" max="9999999999999.99" step="0.01" value="<?= $escape($global['failed_price']) ?>" required></div>
                    </div>
                    <button type="submit" class="btn-primary-custom">Simpan Harga</button>
                </form>
            </div>
        <?php elseif(!$creating): ?><div class="filter-card">Pilih kategori dan finishing untuk mengatur tarif global.</div><?php endif; ?>
        <details class="filter-card" <?= $creating ? 'open' : '' ?>>
            <summary><?= $creating ? 'Tambah Finishing Global' : 'Kelola Data Finishing Global' ?></summary>
            <?php if($global || $creating): ?>
                <form method="post" action="<?= $escape($action) ?>" class="mt-3">
                    <?php $hidden(); ?><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="command" value="save">
                    <div class="filter-form mb-3">
                        <div class="form-group" style="flex:2"><label for="finishingName">Nama finishing</label><input id="finishingName" name="name" class="form-control" value="<?= $escape($global['name'] ?? '') ?>" maxlength="255" required></div>
                        <div class="form-group"><label for="finishingCategory">Kategori</label><input id="finishingCategory" name="category" class="form-control" value="<?= $escape($global['category'] ?? $data['category']) ?>" maxlength="255"></div>
                        <div class="form-group"><label for="finishingUnit">Satuan</label><select id="finishingUnit" name="unit_type" class="form-control"><?php foreach(['PCS','M','CM'] as $unit): ?><option value="<?= $unit ?>" <?= ($global['unit_type'] ?? 'PCS')===$unit ? 'selected' : '' ?>><?= $unit ?></option><?php endforeach; ?></select></div>
                        <div class="form-group"><label for="finishingTracking">Kelola stok</label><select id="finishingTracking" name="track_stock" class="form-control"><option value="1" <?= (int)($global['track_stock'] ?? 1)===1 ? 'selected' : '' ?>>Stok terbatas</option><option value="0" <?= (int)($global['track_stock'] ?? 1)===0 ? 'selected' : '' ?>>Tanpa batas</option></select></div>
                    </div>
                    <?php if($global): ?>
                        <div id="finishingSaveScope" class="mb-3">
                            <label class="d-block mb-2"><input type="radio" name="save_scope" value="global" checked> Ubah finishing global saja</label>
                            <label class="d-block"><input type="radio" name="save_scope" value="linked"> Ubah juga finishing yang terhubung</label>
                        </div>
                        <fieldset id="finishingLinkedFields" class="mb-3" hidden disabled>
                            <p><?= count($data['linked']) ?> finishing di <?= count(array_unique(array_column($data['linked'],'store_id'))) ?> cabang terhubung. Centang kolom yang diterapkan.</p>
                            <div class="d-flex flex-wrap gap-3 mb-3">
                                <?php foreach(['name'=>'Nama','category'=>'Kategori','unit_type'=>'Satuan','track_stock'=>'Kelola stok'] as $key=>$label): ?>
                                    <label><input type="checkbox" name="linked_fields[]" value="<?= $key ?>" <?= $key==='name' ? 'checked' : '' ?> <?= $key==='track_stock' && !$data['tracking'] ? 'disabled' : '' ?>> <?= $label ?></label>
                                <?php endforeach; ?>
                            </div>
                            <p class="small">Memakai isian di atas. Kategori cabang yang belum ada akan dibuat. Jumlah stok tiap cabang tetap.</p>
                            <label class="d-block mb-2"><input id="finishingApplyPrice" type="checkbox" name="linked_fields[]" value="price"> Harga jual</label>
                            <input id="finishingLinkedPrice" name="linked_price" type="number" class="form-control" min="0" max="9999999999999.99" step="0.01" placeholder="Harga jual semua finishing terhubung" disabled>
                        </fieldset>
                    <?php endif; ?>
                    <button type="submit" class="btn-secondary-custom">Simpan Data Finishing</button>
                </form>
            <?php endif; ?>
            <?php if(!$creating): ?><a class="btn-secondary-custom mt-3" href="<?= $url(['global_id'=>0,'create'=>1]) ?>">Tambah Finishing Global</a><?php endif; ?>
        </details>
    <?php else: ?>
        <div class="filter-card">
            <form method="get" action="<?= $escape($path) ?>" class="filter-form">
                <?php $hidden(['store_id','finishing_id']); ?>
                <div class="form-group"><label for="finishingStore">Toko</label><select id="finishingStore" name="store_id" class="form-control" onchange="this.form.elements.finishing_id.value='0';this.form.submit()">
                    <?php foreach($data['stores'] as $row): ?><option value="<?= (int)$row['store_id'] ?>" <?= (int)$row['store_id']===$data['store'] ? 'selected' : '' ?>><?= $escape($row['name']) ?></option><?php endforeach; ?>
                </select></div>
                <div class="form-group" style="flex:1"><label for="finishingLocalId">Finishing lokal</label><select id="finishingLocalId" name="finishing_id" class="form-control" onchange="this.form.submit()">
                    <option value="0">Pilih finishing lokal</option>
                    <?php foreach($data['locals'] as $row): ?><option value="<?= (int)$row['finishing_id'] ?>" <?= (int)$row['finishing_id']===$data['finishing'] ? 'selected' : '' ?>><?= $escape($row['name'].' ('.$row['unit_type'].') - '.$connectionLabels[$row['global_status']].($row['global_name']!==null ? ': '.$row['global_name'] : '')) ?></option><?php endforeach; ?>
                </select></div>
            </form>
            <p class="mt-3"><?= $data['linkedCount'] ?> dari <?= $data['localCount'] ?> finishing toko ini sudah terhubung ke master global.</p>
            <p><?= $data['localCount']-$data['linkedCount'] ?> finishing masih perlu dihubungkan.</p>
            <?php if($local): ?>
                <p class="mt-3">Finishing lokal: <strong><?= $escape($local['name']) ?></strong><br>
                    Status: <strong style="color:var(<?= $local['global_status']==='linked' ? '--color-success' : '--color-warning' ?>)"><?= $connectionLabels[$local['global_status']] ?></strong>
                    <?php if($local['global_name']!==null): ?><br>Finishing global: <strong><?= $escape($local['global_name']) ?></strong><?php endif; ?>
                </p>
                <?php if($global): ?>
                    <form method="post" action="<?= $escape($action) ?>"><?php $hidden(); ?><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="command" value="link"><p>Hubungkan ke <strong><?= $escape($global['name']) ?></strong> (<?= $escape($global['unit_type']) ?>).</p><button type="submit" class="btn-primary-custom">Simpan Hubungan</button></form>
                <?php else: ?><p>Pilih finishing global tujuan di atas.</p><?php endif; ?>
                <?php if(!empty($local['global_finishing_id'])): ?>
                    <form method="post" action="<?= $escape($action) ?>" class="mt-3"><?php $hidden(['global_id']); ?><input type="hidden" name="global_id" value="0"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="command" value="link"><button type="submit" class="btn-secondary-custom">Lepaskan Hubungan</button></form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <details class="filter-card"><summary>Hubungkan Nama yang Sama</summary>
            <form method="post" action="<?= $escape($action) ?>" class="mt-3"><?php $hidden(); ?><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="command" value="match">
                <p>Finishing yang belum terhubung dicocokkan berdasarkan nama, satuan, dan kategori. Hubungan yang sudah ada dipertahankan.</p>
                <label class="d-block mb-3"><input type="checkbox" name="all_stores" value="1"> Terapkan ke semua cabang</label>
                <button type="submit" class="btn-secondary-custom">Hubungkan Nama yang Sama</button>
            </form>
        </details>
    <?php endif; ?>
<?php endif; ?>
<script>
(() => {
    const scope=document.getElementById('finishingSaveScope'),fields=document.getElementById('finishingLinkedFields');
    if (!scope || !fields) return;
    const check=document.getElementById('finishingApplyPrice'),price=document.getElementById('finishingLinkedPrice');
    function update() { const apply=scope.querySelector('input:checked').value==='linked'; fields.hidden=!apply; fields.disabled=!apply; price.disabled=!apply || !check.checked; price.required=!price.disabled; }
    scope.addEventListener('change',update); fields.addEventListener('change',update); update();
})();
</script>
