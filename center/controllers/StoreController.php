<?php
require_once __DIR__ . '/../functions/centerApi.php';


class StoreController {
    public function getIndexData($access = null) {
        return CenterApi::get('/stores', $_GET);
    }

    public function __construct($db = null) {}

    public function getStores($access) {
        return CenterApi::get('/stores/options', ['all' => $access === 'ALL' ? '1' : '0']);
    }
}
