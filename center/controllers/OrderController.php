<?php
require_once __DIR__ . '/../functions/centerApi.php';


class OrderController {
    public function getIndexData($access = null) {
        return CenterApi::get('/orders', $_GET);
    }

    public function overview($store, $order) {
        return CenterApi::get('/stores/' . (int)$store . '/orders/' . (int)$order . '/overview');
    }
}
