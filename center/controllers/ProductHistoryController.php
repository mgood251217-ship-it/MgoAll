<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/AdministratorAccessController.php';

class ProductHistoryController {
    public function __construct($db = null) {}
    public function getData($access = null, $start = null, $end = null) {
        return CenterApi::get('/product-history', $_GET);
    }
    public function canView() { return CenterApi::administrator()['access'] === 'ALL'; }
    public function getAdministrator() { return CenterApi::administrator(); }
}
