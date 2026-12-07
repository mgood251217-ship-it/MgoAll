<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/AdministratorAccessController.php';
require_once __DIR__ . '/../../admin/functions/productStock.php';

class BundleController {
    public function __construct($db = null) {}
    public function getData($access = null, $start = null, $end = null) {
        return CenterApi::get('/product-bundles', $_GET);
    }
    public function canView() { return CenterApi::administrator()['access'] === 'ALL'; }
}
