<?php
require_once __DIR__ . '/../functions/centerApi.php';

class AdministratorAccessController {
    public function __construct($db = null) {}

    public static function definitions() {
        return CenterApi::get('/permissions')['definitions'];
    }

    public function getData() {
        return CenterApi::get('/administrator-access', $_GET);
    }

    public static function actionPermission($action) {
        $aliases = [
            'save_product_bundle' => 'save_package_price',
            'delete_product_bundle' => 'save_package_price',
            'bulk_update_product_category' => 'edit_product',
            'save_product_finishings' => 'edit_product',
            'bulk_delete_products' => 'delete_product',
        ];
        $key = $aliases[$action] ?? $action;
        foreach (self::definitions() as $group) if (isset($group[$key])) return $key;
        return null;
    }

    public function isAll() {
        return CenterApi::administrator()['access'] === 'ALL';
    }

    public function isAvailable() {
        return $this->getData()['ready'];
    }

    public function permissionsFor($id) {
        return CenterApi::get('/administrator-access', ['administrator_id' => $id])['permissions'];
    }

    public function can($permission) {
        $key = self::actionPermission($permission);
        if ($key === null) return false;
        $data = CenterApi::get('/permissions');
        return $data['all'] || !isset($data['permissions'][$key]) || (int)$data['permissions'][$key] === 1;
    }

    public function requiredFor($action, $input) {
        $permission = self::actionPermission($action);
        $required = $permission ? [$permission] : [];
        if ($action === 'migrate_global_stock') $required = array_merge($required, ['edit_global_stock', 'delete_global_stock']);
        if ($action === 'import_global_stock') $required = array_merge($required, ['add_global_stock', 'add_global_stock_category', 'edit_global_stock']);
        if ($action === 'delete_global_stock_category') $required[] = 'delete_global_stock';
        if ($action === 'migrate_product' && !empty($input['delete_source_products'])) $required[] = 'delete_product';
        if ($action === 'copy_products') $required = array_merge($required, ['add_product', 'add_category']);
        if ($action === 'copy_finishings') $required = array_merge($required, ['add_finishing', 'add_category']);
        if ($action === 'copy_store_catalog') $required = array_merge($required, [
            'add_product', 'add_category', 'add_finishing', 'save_product_variant',
            'save_production_component', 'save_package_price', 'save_price_tiers', 'save_laser_conversion',
        ]);
        return array_values(array_unique($required));
    }

    public function enforce($action, $input = []) {
        foreach ($this->requiredFor($action, $input) as $permission) {
            if (!$this->can($permission)) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki izin untuk tindakan ini. Hubungi administrator dengan akses ALL.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
    }

    public function save() {
        try {
            CenterApi::csrf('administrator_access_csrf');
            $result = CenterApi::post('/administrator-access', [
                'administrator_id' => $_POST['administrator_id'] ?? 0,
                'permissions' => $_POST['permissions'] ?? [],
            ]);
            $_SESSION['swal_success'] = $result['message'];
        } catch (CenterApiException $e) {
            if ($e->getCode() === 401) throw $e;
            $_SESSION['swal_error'] = $e->getMessage();
        }
        header('Location: ' . centerPath('/administrator-access') . '?administrator_id=' . max(0, (int)($_POST['administrator_id'] ?? 0)));
        exit;
    }
}
