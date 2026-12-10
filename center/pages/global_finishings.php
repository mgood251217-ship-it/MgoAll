<?php
if (session_status()===PHP_SESSION_NONE) session_start();
$base=trim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '')),'/');
$base=$base!=='' ? '/'.$base : '';
if (empty($_SESSION['admin_logged_in'])) { header('Location: '.$base.'/login'); exit; }
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/../controllers/GlobalFinishingController.php';
$controller=new GlobalFinishingController();
if (!$controller->canView()) { http_response_code(403); echo '<div class="alert alert-danger">Halaman ini hanya untuk akun dengan akses ALL.</div>'; return; }
$escape=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
try { $data=$controller->getData(); }
catch(Throwable $e) {
    if ($e instanceof CenterApiException) throw $e;
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    error_log('Global finishing page: '.$e->getMessage());
    echo '<div class="alert alert-danger">'.$escape($e instanceof InvalidArgumentException ? $e->getMessage() : 'Master Finishing belum dapat dimuat. Periksa file dan skema database.').'</div>'; return;
}
$_SESSION['global_finishing_csrf']=$_SESSION['global_finishing_csrf'] ?? bin2hex(random_bytes(32));
$csrf=$escape($_SESSION['global_finishing_csrf']);
$path=$base.'/global-finishings'; $action=$base.'/action?action=save_global_finishing';
$global=$data['selected']; $local=$data['local'];
header('Cache-Control: no-store');
$filters=['tab'=>$data['tab'],'global_category'=>$data['category'],'global_id'=>$data['globalId'],'store_id'=>$data['store'],'finishing_id'=>$data['finishing']];
$url=function($changes=[])use($path,$filters,$escape){return $escape($path.'?'.http_build_query(array_merge($filters,$changes)));};
$hidden=function($except=[])use($filters,$escape){foreach($filters as $name=>$value)if(!in_array($name,$except,true))echo '<input type="hidden" name="'.$name.'" value="'.$escape($value).'">';};
$creating=!$global && ($_GET['create'] ?? '')==='1';
$connectionLabels=['linked'=>'Terhubung','unlinked'=>'Belum terhubung','missing'=>'Master tidak tersedia'];

$modalStart=function($id,$title,$formId,$command)use($escape,$action,$csrf){ ?>
<div class="modal fade global-finishing-modal" id="<?= $escape($id) ?>" tabindex="-1" aria-labelledby="<?= $escape($id) ?>Title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="post" action="<?= $escape($action) ?>" id="<?= $escape($formId) ?>" class="modal-content modal-content-custom">
            <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="command" value="<?= $escape($command) ?>">
            <div class="modal-header modal-header-custom"><h5 class="modal-title-custom" id="<?= $escape($id) ?>Title"><?= $escape($title) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button></div>
            <div class="modal-body modal-body-custom">
<?php };
$modalEnd=function($label)use($escape){ ?>
            </div>
            <div class="modal-footer modal-footer-custom"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-primary-custom"><?= $escape($label) ?></button></div>
        </form>
    </div>
</div>
<?php };

?>
<div class="page-header"><h2>Master Finishing</h2></div>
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
            <?php if($data['tab']==='links'): ?>
            <div class="form-group" style="flex:1"><label for="finishingGlobalId">Master Finishing</label>
                <select id="finishingGlobalId" name="global_id" class="form-control" onchange="this.form.submit()">
                    <option value="0">Pilih finishing</option>
                    <?php foreach($data['options'] as $row): ?><option value="<?= (int)$row['id'] ?>" <?= (int)$row['id']===$data['globalId'] ? 'selected' : '' ?>><?= $escape($row['name'].' ('.$row['unit_type'].')') ?></option><?php endforeach; ?>
                </select>
            </div>
            <?php else: ?><input type="hidden" name="global_id" value="0"><?php endif; ?>
        </form>
    </div>

    <?php if($data['tab']==='prices'): ?>
        <div class="d-flex flex-wrap gap-2 mb-3"><button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#globalFinishingDataModal" data-finishing-id="0">Tambah Master Finishing</button></div>
        <div class="table-container"><div class="table-scroll"><table class="table-modern">
            <thead><tr><th>Nama Finishing</th><th>Satuan</th><th>Kelola Stok</th><th>Maklun</th><th>Kegagalan</th><th>Cabang Terhubung</th><th>Aksi</th></tr></thead>
            <tbody><?php foreach($data['options'] as $row): ?>
                <?php $summary=$data['catalogSummary'][$row['id']] ?? ['stores'=>0]; ?>
                <tr><td><?= $escape($row['name']) ?></td><td><?= $escape($row['unit_type']) ?></td><td><?= (int)$row['track_stock']===1 ? 'Terbatas' : 'Tanpa batas' ?></td><td><?= format_rupiah($row['maklun_price']) ?></td><td><?= format_rupiah($row['failed_price']) ?></td><td><?= (int)$summary['stores'] ?> cabang</td>
                    <td><div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#globalFinishingDataModal" data-finishing-id="<?= (int)$row['id'] ?>">Edit Finishing</button>
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#globalFinishingPricesModal" data-finishing-id="<?= (int)$row['id'] ?>">Maklun &amp; Kegagalan</button>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            <?php if(!$data['options']): ?><tr><td colspan="7" class="text-center">Belum ada finishing pada kategori ini.</td></tr><?php endif; ?>
            </tbody>
        </table></div></div>
        <?php $modalStart('globalFinishingDataModal','Data Master Finishing','globalFinishingDataForm','save'); ?>
                    <?php $hidden(); ?>
                    <div class="filter-form mb-3">
                        <div class="form-group" style="flex:2"><label for="finishingName">Nama finishing</label><input id="finishingName" name="name" class="form-control" value="<?= $escape($global['name'] ?? '') ?>" maxlength="255" required></div>
                        <div class="form-group"><label for="finishingCategory">Kategori</label><input id="finishingCategory" name="category" class="form-control" value="<?= $escape($global['category'] ?? $data['category']) ?>" maxlength="255"></div>
                        <div class="form-group"><label for="finishingUnit">Satuan</label><select id="finishingUnit" name="unit_type" class="form-control"><?php foreach(['PCS','M','CM'] as $unit): ?><option value="<?= $unit ?>" <?= ($global['unit_type'] ?? 'PCS')===$unit ? 'selected' : '' ?>><?= $unit ?></option><?php endforeach; ?></select></div>
                        <div class="form-group"><label for="finishingTracking">Kelola stok</label><select id="finishingTracking" name="track_stock" class="form-control"><option value="1" <?= (int)($global['track_stock'] ?? 1)===1 ? 'selected' : '' ?>>Stok terbatas</option><option value="0" <?= (int)($global['track_stock'] ?? 1)===0 ? 'selected' : '' ?>>Tanpa batas</option></select></div>
                    </div>

                        <div id="finishingSaveScope" class="mb-3">
                            <label class="d-block mb-2"><input type="radio" name="save_scope" value="global" checked> Ubah master finishing saja</label>
                            <label class="d-block"><input type="radio" name="save_scope" value="linked"> Ubah juga finishing yang terhubung</label>
                        </div>
                        <fieldset id="finishingLinkedFields" class="mb-3" hidden disabled>
                            <p id="finishingLinkedSummary"></p>
                            <div class="d-flex flex-wrap gap-3 mb-3">
                                <?php foreach(['name'=>'Nama','category'=>'Kategori','unit_type'=>'Satuan','track_stock'=>'Kelola stok'] as $key=>$label): ?>
                                    <label><input type="checkbox" name="linked_fields[]" value="<?= $key ?>" <?= $key==='name' ? 'checked' : '' ?> <?= $key==='track_stock' && !$data['tracking'] ? 'disabled' : '' ?>> <?= $label ?></label>
                                <?php endforeach; ?>
                            </div>
                            <p class="small">Memakai isian di atas. Kategori cabang yang belum ada akan dibuat. Jumlah stok tiap cabang tetap.</p>
                            <label class="d-block mb-2"><input id="finishingApplyPrice" type="checkbox" name="linked_fields[]" value="price"> Harga jual</label>
                            <input id="finishingLinkedPrice" name="linked_price" type="number" class="form-control" min="0" max="9999999999999.99" step="0.01" placeholder="Harga jual semua finishing terhubung" disabled>
                        </fieldset>
        <?php $modalEnd('Simpan Data Finishing'); ?>
        <?php $modalStart('globalFinishingPricesModal','Tarif Maklun & Kegagalan','globalFinishingPricesForm','prices'); ?>
                    <?php $hidden(); ?>
                    <p><strong id="finishingTariffName"></strong></p>
                    <p id="finishingTariffSummary" class="small"></p>
                    <div class="filter-form mb-3">
                        <div class="form-group" style="flex:1"><label for="finishingMaklun">Maklun per <span data-finishing-unit></span></label><input id="finishingMaklun" name="maklun_price" type="number" class="form-control" min="0" max="9999999999999.99" step="0.01" required></div>
                        <div class="form-group" style="flex:1"><label for="finishingFailure">Kegagalan per <span data-finishing-unit></span></label><input id="finishingFailure" name="failed_price" type="number" class="form-control" min="0" max="9999999999999.99" step="0.01" required></div>
                    </div>
        <?php $modalEnd('Simpan Harga'); ?>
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
                    <?php if($local['global_name']!==null): ?><br>Master Finishing: <strong><?= $escape($local['global_name']) ?></strong><?php endif; ?>
                </p>
                <?php if($global): ?>
                    <button type="button" class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#globalFinishingLinkModal">Atur Hubungan</button>
                    <?php $modalStart('globalFinishingLinkModal','Atur Hubungan Finishing','globalFinishingLinkForm','link'); ?>
                        <?php $hidden(); ?><p>Hubungkan ke <strong><?= $escape($global['name']) ?></strong> (<?= $escape($global['unit_type']) ?>).</p>
                    <?php $modalEnd('Simpan Hubungan'); ?>
                <?php else: ?><p>Pilih master finishing tujuan di atas.</p><?php endif; ?>
                <?php if(!empty($local['global_finishing_id'])): ?>
                    <button type="button" class="btn-secondary-custom" data-bs-toggle="modal" data-bs-target="#globalFinishingUnlinkModal">Lepaskan Hubungan</button>
                    <?php $modalStart('globalFinishingUnlinkModal','Lepaskan Hubungan Finishing','globalFinishingUnlinkForm','link'); ?>
                        <p>Lepaskan hubungan finishing <strong><?= $escape($local['name']) ?></strong> dari master global?</p>
                        <?php $hidden(['global_id']); ?><input type="hidden" name="global_id" value="0">
                    <?php $modalEnd('Lepaskan Hubungan'); ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <button type="button" class="btn-secondary-custom" data-bs-toggle="modal" data-bs-target="#globalFinishingMatchModal">Hubungkan Nama yang Sama</button>
        <?php $modalStart('globalFinishingMatchModal','Hubungkan Nama yang Sama','globalFinishingMatchForm','match'); ?>
                <?php $hidden(); ?>
                <p>Finishing yang belum terhubung dicocokkan berdasarkan nama, satuan, dan kategori. Hubungan yang sudah ada dipertahankan.</p>
                <label class="d-block mb-3"><input type="checkbox" name="all_stores" value="1"> Terapkan ke semua cabang</label>
        <?php $modalEnd('Hubungkan'); ?>
    <?php endif; ?>
<?php endif; ?>
<script>
(() => {
    const globals=<?= json_encode(array_column($data['globals'],null,'id'),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
    const summaries=<?= json_encode($data['catalogSummary'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
    const category=<?= json_encode($data['category'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
    const unit=value=>({M2:'M',CM2:'CM','~':'PCS'}[value] || value);
    const summary=id=>{const row=summaries[id] || {finishings:0,stores:0};return row.finishings+' finishing / '+row.stores+' cabang terhubung.';};
    const scope=document.getElementById('finishingSaveScope'),fields=document.getElementById('finishingLinkedFields');
    const check=document.getElementById('finishingApplyPrice'),price=document.getElementById('finishingLinkedPrice');
    const updateScope=()=>{
        if(!scope) return;
        const apply=!scope.hidden && scope.querySelector('input:checked')?.value==='linked';
        fields.hidden=!apply;fields.disabled=!apply;price.disabled=!apply || !check.checked;price.required=!price.disabled;
    };
    scope?.addEventListener('change',updateScope);fields?.addEventListener('change',updateScope);
    document.querySelectorAll('.global-finishing-modal').forEach(modal=>{
        document.body.append(modal);
        const form=modal.querySelector('form'),submit=form.querySelector('[type=submit]');
        modal.addEventListener('show.bs.modal',event=>{
            form.reset();delete form.dataset.busy;submit.disabled=false;
            const id=Number(event.relatedTarget?.dataset.finishingId || 0),item=globals[id];
            if(form.id==='globalFinishingDataForm'){
                form.elements.global_id.value=item?.id || 0;
                form.elements.name.value=item?.name || '';form.elements.category.value=item?.category ?? category;
                form.elements.unit_type.value=unit(item?.unit_type || 'PCS');form.elements.track_stock.value=String(item?.track_stock ?? 1);
                document.getElementById('globalFinishingDataModalTitle').textContent=item ? 'Edit Master Finishing' : 'Tambah Master Finishing';
                document.getElementById('finishingLinkedSummary').textContent=summary(id);
                scope.hidden=!item;scope.querySelectorAll('input').forEach(input=>{input.disabled=!item;});updateScope();
            }else if(form.id==='globalFinishingPricesForm'){
                if(!item){event.preventDefault();return;}
                form.elements.global_id.value=item.id;form.elements.maklun_price.value=item.maklun_price;form.elements.failed_price.value=item.failed_price;
                document.getElementById('finishingTariffName').textContent=item.name;document.getElementById('finishingTariffSummary').textContent=summary(id);
                form.querySelectorAll('[data-finishing-unit]').forEach(label=>{label.textContent=unit(item.unit_type);});
            }
        });
        form.addEventListener('submit',event=>{
            if(form.dataset.busy || !form.reportValidity()){event.preventDefault();return;}
            form.dataset.busy='1';submit.disabled=true;
        });
    });
    <?php if($creating && $data['ready'] && $data['tab']==='prices'): ?>
    bootstrap.Modal.getOrCreateInstance(document.getElementById('globalFinishingDataModal')).show();
    <?php endif; ?>
})();
</script>
