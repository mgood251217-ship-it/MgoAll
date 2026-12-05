<?php
require_once __DIR__ . '/ProductHistoryController.php';
require_once __DIR__ . '/../../admin/models/GlobalFinishing.php';
require_once __DIR__ . '/../../admin/functions/productPrices.php';
require_once __DIR__ . '/../../admin/functions/productStock.php';
require_once __DIR__ . '/../functions/cacheHelper.php';

class GlobalFinishingController {
    private $db;
    private $model;
    public function __construct($db) { $this->db=$db; $this->model=new GlobalFinishing($db); }
    public function canView() { return (new ProductHistoryController($this->db))->canView(); }
    private function text($value) {
        if (!is_string($value)) throw new InvalidArgumentException('Isian harus berupa teks.');
        $value=preg_replace('/\s+/u',' ',trim($value));
        return function_exists('mb_strtoupper') ? mb_strtoupper($value,'UTF-8') : strtoupper($value);
    }
    private function unit($value) { $unit=$this->text($value); return ['M2'=>'M','CM2'=>'CM','~'=>'PCS'][$unit] ?? $unit; }
    private function id($value) {
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if ($id===false) throw new InvalidArgumentException('Pilihan finishing atau toko tidak valid.');
        return $id;
    }
    private function price($value) {
        $values=productPriceValues(['price'=>$value]);
        if (!$values) throw new InvalidArgumentException('Harga harus angka positif atau nol, maksimal 2 desimal.');
        return $values[0];
    }
    private function matchKey($row) { return $this->text($row['name']).'|'.$this->unit($row['unit_type']).'|'.$this->text($row['category']); }

    public function getData() {
        if (!$this->canView()) throw new InvalidArgumentException('Halaman ini hanya untuk akun dengan akses ALL.');
        $ready=$this->model->isAvailable();
        $tab=$_GET['tab'] ?? 'prices';
        if (!in_array($tab,['prices','links'],true)) throw new InvalidArgumentException('Halaman tidak valid.');
        $globals=$ready ? $this->model->all() : [];
        $stores=$ready ? $this->model->stores() : [];
        $byId=array_column($globals,null,'id');
        $globalId=$this->id($_GET['global_id'] ?? 0);
        $store=$this->id($_GET['store_id'] ?? (in_array(25,array_column($stores,'store_id')) ? 25 : ($stores[0]['store_id'] ?? 0)));
        $finishing=$this->id($_GET['finishing_id'] ?? 0);
        if ($ready && $globalId && !isset($byId[$globalId])) throw new InvalidArgumentException('Finishing global tidak ditemukan.');
        if ($ready && $store && !in_array($store,array_map('intval',array_column($stores,'store_id')),true)) throw new InvalidArgumentException('Toko tidak ditemukan.');
        $locals=$ready && $store ? $this->model->localFinishings($store) : [];
        $local=null;
        foreach ($locals as &$row) {
            $row['global_name']=$byId[(int)$row['global_finishing_id']]['name'] ?? null;
            $row['global_status']=$row['global_name']!==null ? 'linked' : (!empty($row['global_finishing_id']) ? 'missing' : 'unlinked');
            if ((int)$row['finishing_id']===$finishing) $local=$row;
        }
        unset($row);
        if ($finishing && !$local) throw new InvalidArgumentException('Finishing lokal tidak tersedia pada toko ini.');
        if (!isset($_GET['global_id']) && $local && isset($byId[(int)$local['global_finishing_id']])) $globalId=(int)$local['global_finishing_id'];
        $selected=$byId[$globalId] ?? null;
        $categories=array_values(array_unique(array_column($globals,'category')));
        $category=$_GET['global_category'] ?? ($selected['category'] ?? ($categories[0] ?? ''));
        if (!is_string($category)) throw new InvalidArgumentException('Kategori tidak valid.');
        if (!in_array($category,$categories,true)) $category=$categories[0] ?? '';
        $options=array_values(array_filter($globals,function($row)use($category){return $row['category']===$category;}));
        if ($selected && $selected['category']!==$category) { $globalId=0; $selected=null; }
        $linked=$selected ? $this->model->linked($globalId) : [];
        $linkedCount=count(array_filter($locals,function($row){return $row['global_status']==='linked';}));
        $localCount=count($locals);
        $tracking=hasStockTracking($this->db,'finishings');
        $catalogSummary=$tab==='prices' ? array_column($this->model->catalogSummary(array_column($options,'id')),null,'id') : [];
        return compact('catalogSummary','ready','tab','globals','stores','globalId','store','finishing','locals','local','selected','categories','category','options','linked','tracking','linkedCount','localCount');
    }

    private function matchStore($store, $globals) {
        $byKey=[]; $byId=array_column($globals,null,'id');
        foreach ($globals as $row) $byKey[$this->matchKey($row)][]=$row['id'];
        $counts=['added'=>0,'kept'=>0,'missing'=>0,'ambiguous'=>0];
        foreach ($this->model->localFinishings($store,true) as $row) {
            if (!empty($row['global_finishing_id'])) { $counts[isset($byId[$row['global_finishing_id']]) ? 'kept' : 'missing']++; continue; }
            $matches=$byKey[$this->matchKey($row)] ?? [];
            if (count($matches)!==1) { $counts[$matches ? 'ambiguous' : 'missing']++; continue; }
            $this->model->link($store,$row['finishing_id'],$matches[0]); $counts['added']++;
        }
        return $counts;
    }

    private function propagate($id, $fields, $values) {
        $changes=[];
        foreach (['name','unit_type','track_stock'] as $field) if (in_array($field,$fields,true)) $changes[$field]=$values[$field];
        if (in_array('track_stock',$fields,true) && !hasStockTracking($this->db,'finishings')) throw new InvalidArgumentException('Pengaturan kelola stok finishing belum tersedia.');
        if (in_array('price',$fields,true)) {
            if (!isset($_POST['linked_price']) || !is_string($_POST['linked_price']) || trim($_POST['linked_price'])==='') throw new InvalidArgumentException('Isi harga jual untuk finishing terhubung.');
            $changes['price']=$this->price($_POST['linked_price']);
        }
        $linked=$this->model->linked($id,true);
        $this->model->updateLinked($id,$changes);
        if (in_array('category',$fields,true)) foreach (array_unique(array_column($linked,'store_id')) as $store) {
            $category=null;
            if ($values['category']!=='') {
                $matches=array_values(array_filter($this->model->categories($store),function($row)use($values){return $this->text($row['name'])===$values['category'];}));
                if (count($matches)>1) throw new InvalidArgumentException('Kategori duplikat di toko #'.$store.'.');
                $category=$matches ? $matches[0]['category_id'] : $this->model->createCategory($store,$values['category']);
            }
            $this->model->updateLinkedCategory($id,$store,$category);
        }
        return count($linked);
    }

    public function save() {
        if (!$this->canView()) { http_response_code(403); exit('Halaman ini hanya untuk akun dengan akses ALL.'); }
        $transaction=$saved=false; $cacheStores=[]; $modules=['finishings','failures'];
        $globalId=$store=$finishing=0; $category=''; $tab='prices';
        try {
            if (!is_string($_POST['csrf'] ?? null) || empty($_SESSION['global_finishing_csrf']) || !hash_equals($_SESSION['global_finishing_csrf'],$_POST['csrf'])) throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman.');
            if (!$this->model->isAvailable()) throw new InvalidArgumentException('Jalankan SQL global_finishings.sql terlebih dahulu.');
            $globalId=$this->id($_POST['global_id'] ?? 0); $store=$this->id($_POST['store_id'] ?? 0); $finishing=$this->id($_POST['finishing_id'] ?? 0);
            $tab=($_POST['tab'] ?? '')==='links' ? 'links' : 'prices';
            $category=is_string($_POST['global_category'] ?? null) ? $_POST['global_category'] : '';
            $command=$_POST['command'] ?? '';
            if (!in_array($command,['save','prices','link','match'],true)) throw new InvalidArgumentException('Aksi tidak valid.');
            $this->db->begin_transaction(); $transaction=true;
            $globals=$this->model->all(); $byId=array_column($globals,null,'id');
            if ($globalId && !isset($byId[$globalId])) throw new InvalidArgumentException('Finishing global tidak ditemukan.');
            if ($command==='prices') {
                if (!$globalId) throw new InvalidArgumentException('Pilih finishing global.');
                $this->model->savePrices($globalId,$this->price($_POST['maklun_price'] ?? $byId[$globalId]['maklun_price']),$this->price($_POST['failed_price'] ?? $byId[$globalId]['failed_price']));
                $message='Tarif maklun dan harga kegagalan berhasil disimpan.';
            } elseif ($command==='save') {
                $old=$byId[$globalId] ?? [];
                $name=$this->text($_POST['name'] ?? ''); $category=$this->text($_POST['category'] ?? ''); $unit=$this->unit($_POST['unit_type'] ?? '');
                $tracked=$_POST['track_stock'] ?? '';
                if ($name==='' || strlen($name)>255 || strlen($category)>255 || !in_array($unit,['PCS','M','CM'],true) || !in_array($tracked,['0','1'],true)) throw new InvalidArgumentException('Isi nama, kategori, satuan, dan kelola stok dengan benar.');
                $scope=$_POST['save_scope'] ?? 'global'; $fields=$scope==='linked' ? ($_POST['linked_fields'] ?? []) : [];
                if (!in_array($scope,['global','linked'],true) || !is_array($fields) || array_filter($fields,function($value){return !is_string($value) || !in_array($value,['name','category','unit_type','track_stock','price'],true);})) throw new InvalidArgumentException('Pilihan penerapan tidak valid.');
                if ($scope==='linked' && (!$globalId || !$fields)) throw new InvalidArgumentException('Pilih minimal satu kolom untuk finishing terhubung.');
                $globalId=$this->model->save($globalId,$name,$category,$unit,$tracked,$old['maklun_price'] ?? '0',$old['failed_price'] ?? '0');
                $message='Data finishing global berhasil disimpan.';
                if ($scope==='linked') {
                    $count=$this->propagate($globalId,$fields,compact('name','category')+['unit_type'=>$unit,'track_stock'=>$tracked]);
                    $message.=' '.$count.' finishing terhubung ikut diperbarui.';
                    $modules=array_merge($modules,['products','orders']);
                    if (in_array('category',$fields,true)) $modules[]='categories';
                }
            } else {
                $stores=$this->model->stores(); $storeIds=array_map('intval',array_column($stores,'store_id'));
                if (!in_array($store,$storeIds,true)) throw new InvalidArgumentException('Toko tidak ditemukan.');
                if ($command==='match') {
                    $targets=($_POST['all_stores'] ?? '')==='1' ? $storeIds : [$store]; sort($targets);
                    $counts=['added'=>0,'kept'=>0,'missing'=>0,'ambiguous'=>0];
                    foreach ($targets as $target) foreach ($this->matchStore($target,$globals) as $key=>$count) $counts[$key]+=$count;
                    $cacheStores=$targets;
                    $message=$counts['added'].' finishing dihubungkan. '.$counts['kept'].' sudah terhubung. Dilewati: '.$counts['missing'].' tidak cocok, '.$counts['ambiguous'].' ambigu.';
                } else {
                    $locals=array_column($this->model->localFinishings($store,true),null,'finishing_id');
                    if (!$finishing || !isset($locals[$finishing])) throw new InvalidArgumentException('Finishing tidak tersedia pada toko ini.');
                    if ($globalId && $this->unit($locals[$finishing]['unit_type'])!==$this->unit($byId[$globalId]['unit_type'])) throw new InvalidArgumentException('Satuan finishing lokal dan global berbeda.');
                    $this->model->link($store,$finishing,$globalId ?: null); $cacheStores=[$store];
                    $message='Hubungan finishing global berhasil disimpan.';
                }
            }
            if (in_array($command,['save','prices'],true)) $cacheStores=array_column($this->model->linked($globalId),'store_id');
            $this->db->commit(); $transaction=false; $saved=true;
            $_SESSION['global_finishing_success']=$message;
        } catch (Throwable $e) {
            if ($transaction) $this->db->rollback();
            error_log('Global finishing: '.$e->getMessage());
            $_SESSION['global_finishing_error']=$e instanceof InvalidArgumentException ? $e->getMessage() : 'Finishing global gagal disimpan. Semua perubahan dibatalkan.';
        }
        if ($saved) try {
            foreach (array_unique($cacheStores) as $id) updateStoreCache($id,$modules);
        } catch (Throwable $e) {
            error_log('Global finishing cache: '.$e->getMessage());
            $_SESSION['global_finishing_error']='Data tersimpan, tetapi cache belum diperbarui. Gunakan Update Cache pada halaman Produk.';
        }
        $base=trim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '')),'/');
        header('Location: '.($base!=='' ? '/'.$base : '').'/global-finishings?'.http_build_query(['tab'=>$tab,'global_category'=>$category,'global_id'=>$globalId,'store_id'=>$store,'finishing_id'=>$finishing]));
        exit;
    }
}
