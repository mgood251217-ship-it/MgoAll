<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/AdministratorAccessController.php';

class ActivityController {
    public function __construct($db = null) {}
    public function getData($access = null, $start = null, $end = null) {
        return CenterApi::get('/activities', $_GET);
    }
    public function canView() { return CenterApi::administrator()['access'] === 'ALL'; }
}
