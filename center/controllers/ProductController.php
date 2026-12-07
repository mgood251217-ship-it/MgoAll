<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/AdministratorAccessController.php';
require_once __DIR__ . '/../../admin/controllers/ProductPriceTierController.php';

class ProductController {
    public function __construct($db = null) {}
    public function getIndexData($access = null, $start = null, $end = null) {
        return CenterApi::get('/products', $_GET);
    }
    public function canView() { return CenterApi::administrator()['access'] === 'ALL'; }
}
