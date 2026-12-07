<?php
require_once __DIR__ . '/../functions/centerApi.php';

class DashboardController {
    public function getIndexData() {
        return CenterApi::get('/dashboard');
    }
}
