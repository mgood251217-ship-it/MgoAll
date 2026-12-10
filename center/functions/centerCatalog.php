<?php
require_once __DIR__ . '/centerManagement.php';

function handleCenterCatalogAction($action) {
    $global = ['save_global_product' => '/global-products', 'save_global_finishing' => '/global-finishings', 'save_stock_master' => '/global-stock-masters'];
    $lookups = ['get_product' => '/products', 'get_finishing' => '/finishings', 'get_product_variants' => '/products/{product_id}/variants', 'get_product_finishing_prices' => '/package-prices/rules', 'get_product_laser_conversions' => '/laser-conversions/rules'];
    $paths = [
        'add_product'=>'/products', 'edit_product'=>'/products/{product_id}/update', 'delete_product'=>'/products/{product_id}/delete',
        'bulk_delete_products'=>'/products/bulk-delete', 'bulk_update_product_category'=>'/products/bulk-category',
        'migrate_product'=>'/products/migrate', 'copy_products'=>'/products/copy', 'refresh_product_cache'=>'/products/refresh-cache',
        'save_product_finishings'=>'/products/{product_id}/finishings', 'add_category'=>'/categories', 'delete_category'=>'/categories/{category_id}/delete',
        'add_finishing'=>'/finishings','edit_finishing'=>'/finishings/{finishing_id}/update','delete_finishing'=>'/finishings/{finishing_id}/delete',
        'migrate_finishing'=>'/finishings/migrate','copy_finishings'=>'/finishings/copy',
        'save_product_variant'=>'/product-variants','save_production_component'=>'/production-components','save_package_price'=>'/package-prices',
        'save_laser_conversion'=>'/laser-conversions','save_product_bundle'=>'/product-bundles','delete_product_bundle'=>'/product-bundles/{bundle_id}/delete',
        'save_price_tiers'=>'/price-tiers','save_promotion'=>'/promotions',
        'add_global_stock'=>'/global-stocks/items','edit_global_stock'=>'/global-stocks/items/{id}/update','delete_global_stock'=>'/global-stocks/items/{id}/delete',
        'add_global_stock_category'=>'/global-stocks/categories','edit_global_stock_category'=>'/global-stocks/categories/{id}/update',
        'delete_global_stock_category'=>'/global-stocks/categories/{id}/delete','migrate_global_stock'=>'/global-stocks/migrate',
        'import_global_stock'=>'/global-stocks/import','export_global_stock'=>'/global-stocks/export',
        'save_branch_check'=>'/branch-checks','upload_branch_check_photo'=>'/branch-checks/photos','delete_branch_check_photo'=>'/branch-checks/photos/{id}/delete',
    ];
    $checklist = preg_match('/^(add|edit|delete)_checklist_(table|category|group|item)$/D', $action, $match);
    $read = isset($lookups[$action]) || in_array($action, ['get_global_product_links','export_global_stock'], true);
    if (!isset($paths[$action]) && !isset($global[$action]) && !isset($lookups[$action]) && !$checklist
        && !in_array($action, ['get_global_product_links','save_checklist_visibility'], true)) return;
    $input = $_POST;
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0) $input = get_json_input();
    $values = array_merge($_GET, $input);
    $files = [];
    $page = 'products';
    foreach (['global_product'=>'global-products','global_finishing'=>'global-finishings','stock_master'=>'global-stock-masters',
        'global_stock'=>'global-stocks','product_variant'=>'product-variants','production_component'=>'product-variants',
        'package_price'=>'package-prices','product_bundle'=>'package-prices','laser_conversion'=>'laser-conversions',
        'price_tiers'=>'price-tiers','promotion'=>'promotions'] as $key=>$target) if (strpos($action,$key)!==false) { $page=$target; break; }
    if (($input['return_to'] ?? '') === 'products' || ($input['return_variant_page'] ?? '') === '1') $page = ($input['return_variant_page'] ?? '') === '1' ? 'product-variants' : 'products';
    if (in_array($input['return_to'] ?? '', ['global-stocks', 'stock_opname'], true)) $page='global-stocks';
    $filters = is_array($input['return_filters'] ?? null) ? $input['return_filters'] : [];
    foreach (['store_id','category_id','search','limit','page','product_id','product_variant_id','global_id','global_category','local_category','finishing_id','tab','month'] as $key) {
        $value = $input['return_'.$key] ?? $values[$key] ?? null;
        if (is_scalar($value)) $filters[$key]=$value;
    }
    if (strpos($action,'product_bundle')!==false) $filters['tab']='bundles';
    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    try {
        if (!$read) centerManagementCsrf();
        if (isset($global[$action])) $path=$global[$action];
        elseif ($action==='get_global_product_links') $path='/global-products/link-options';
        elseif ($action==='save_checklist_visibility') $path='/checklist-master/visibility';
        elseif ($checklist) $path='/checklist-master/'.$match[2].($match[1]==='add' ? '' : '/'.centerManagementId($values,'id').($match[1]==='edit'?'/update':'/delete'));
        elseif ($action==='refresh_product_cache' && ($input['scope'] ?? '')==='all') $path='/products/refresh-cache';
        else {
            $store = $values['source_store_id'] ?? $values['store_id'] ?? 0;
            if (!$store) {
                $context = $values;
                if (strpos($action, 'finishing') !== false && !empty($values['finishing_id'])) unset($context['product_id'], $context['category_id']);
                elseif (!empty($values['product_id'])) unset($context['category_id']);
                $store=CenterApi::get('/context', $context)['store_id'];
            }
            $store=centerManagementId(['store'=>$store],'store');
            $suffix=$lookups[$action] ?? $paths[$action];
            $suffix=preg_replace_callback('/\{(\w+)\}/', fn($m)=>centerManagementId($values,$m[1]), $suffix);
            $path='/stores/'.$store.$suffix;
        }
        if ($action==='save_laser_conversion') $input['finishing_ids']=$input['finishing_ids'] ?? $input['finishings'] ?? [];
        if ($action==='save_production_component') $input['name']=$input['component_new_name'] ?? $input['name'] ?? '';
        foreach (['csv_file','photo'] as $field) if (isset($_FILES[$field])) $files[$field]=$_FILES[$field];
        if ($action==='import_global_stock') $input=array_intersect_key($input,array_flip(['store_id']));
        if ($action==='upload_branch_check_photo') $input=array_intersect_key($input,array_flip(['branch_check_id','kind','id']));
        $export=$action==='export_global_stock';
        $result=CenterApi::request($read?'GET':'POST',$path,$read?$_GET:$input,true,$files,$export);
        if (!$export && isset($result['data']['global_id'])) $filters['global_id']=$result['data']['global_id'];
        if (!$export && ($result['message'] ?? '') === 'Success') $result['message']='Perubahan berhasil disimpan.';
        if (!$export && isset($result['data']['deleted'], $result['data']['skipped'])) {
            $result['message']='Dihapus: '.$result['data']['deleted'].'. Dilewati karena masih digunakan: '.$result['data']['skipped'].'.';
        }
        if (!$export && isset($result['data']['counts']) && is_array($result['data']['counts'])) {
            $parts=[];
            foreach ($result['data']['counts'] as $label=>$count) if (is_scalar($count)) $parts[]=str_replace('_',' ',$label).': '.$count;
            $result['message'].=' '.implode(', ', $parts).'.';
        }
        if (!$export && !empty($result['data']['issues'])) $result['message'].=' Periksa '.count($result['data']['issues']).' data yang dilewati.';
        if ($export) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="Master_Barang.csv"');
            echo $result;
        } elseif (in_array($action, ['delete_product', 'delete_finishing'], true)) {
            header('Content-Type: text/plain; charset=utf-8'); echo 'OK';
        } elseif ($ajax || $read || $checklist || strpos($action,'branch_check')!==false || $action==='save_checklist_visibility') {
            // Checklist lama memakai id/name di tingkat teratas.
            if (($checklist || strpos($action,'branch_check')!==false) && is_array($result['data'])) $result += $result['data'];
            header('Content-Type: application/json; charset=utf-8'); echo json_encode($result,JSON_UNESCAPED_UNICODE);
        } else {
            $_SESSION['swal_success']=$result['message'] . (($result['data']['cache_updated'] ?? true)===false?' Cache belum diperbarui; gunakan Update Cache.':'');
            header('Location: '.centerPath('/'.$page).'?'.http_build_query($filters),true,303);
        }
    } catch (CenterApiException $e) {
        if ($ajax || $read || $e->getCode()===401) throw $e;
        $_SESSION['swal_error']=$e->getMessage();
        header('Location: '.centerPath('/'.$page).'?'.http_build_query($filters),true,303);
    }
    exit;
}
