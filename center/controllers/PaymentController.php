<?php
require_once __DIR__ . '/../functions/centerApi.php';


class PaymentController {
    public function getIndexData($access = null) {
        return CenterApi::get('/payments', $_GET);
    }
}
