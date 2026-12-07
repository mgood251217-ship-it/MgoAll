<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/../../admin/functions/globalStockCatalog.php';
require_once __DIR__ . '/AdministratorAccessController.php';

class CenterGlobalStockController {
    public function __construct($db = null) {}
    public function getData($access = null, $start = null, $end = null) {
        return CenterApi::get('/global-stocks', $_GET);
    }
    public function canView() { return CenterApi::administrator()['access'] === 'ALL'; }
}
