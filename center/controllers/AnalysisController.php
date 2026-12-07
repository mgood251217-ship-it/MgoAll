<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/AdministratorAccessController.php';

class AnalysisController {
    public function __construct($db = null) {}
    public function getIndexData($access = null, $start = null, $end = null) {
        return CenterApi::get('/analysis', $_GET);
    }
    public function canView() { return CenterApi::administrator()['access'] === 'ALL'; }
    public function piutang($access = null) {
        $query = $_GET;
        $query['store_id'] = empty($query['store_id']) ? 0 : (int)startEnk('dek', $query['store_id']);
        return CenterApi::get('/analysis/receivables', $query);
    }
}
