<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/AdministratorAccessController.php';

class ProductionController {
    public function __construct($db = null) {}
    public function getIndexData($access = null, $start = null, $end = null) {
        return CenterApi::get('/production', $_GET);
    }
    public function canView() { return CenterApi::administrator()['access'] === 'ALL'; }
}
