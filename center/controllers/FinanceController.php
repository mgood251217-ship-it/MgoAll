<?php
require_once __DIR__ . '/../functions/centerApi.php';


class FinanceController {
    public function getIndexData($access = null) {
        return CenterApi::get('/finance', $_GET);
    }
}
