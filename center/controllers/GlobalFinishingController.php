<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/AdministratorAccessController.php';

class GlobalFinishingController {
    public function __construct($db = null) {}
    public function getData($access = null, $start = null, $end = null) {
        return CenterApi::get('/global-finishings', $_GET);
    }
    public function canView() { return CenterApi::administrator()['access'] === 'ALL'; }
}
