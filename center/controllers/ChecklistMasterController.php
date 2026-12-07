<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/AdministratorAccessController.php';

class ChecklistMasterController {
    public function __construct($db = null) {}
    public function getIndexData($access = null, $start = null, $end = null) {
        return CenterApi::get('/checklist-master', $_GET);
    }
    public function canView() { return CenterApi::administrator()['access'] === 'ALL'; }
}
