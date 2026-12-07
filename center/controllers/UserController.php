<?php
require_once __DIR__ . '/../functions/centerApi.php';
require_once __DIR__ . '/AdministratorAccessController.php';
require_once __DIR__ . '/../../admin/functions/userProduction.php';

class UserController {
    public function getIndexData($access = null) {
        return CenterApi::get('/users', $_GET);
    }
}
