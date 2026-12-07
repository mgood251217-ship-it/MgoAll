<?php
require_once __DIR__ . '/../functions/centerApi.php';

class LoginActivityController {
    const SOURCES = ['WEB' => 'Website', 'DESKTOP' => 'Desktop', 'MOBILE' => 'Mobile'];

    public function canView() {
        return CenterApi::administrator()['access'] === 'ALL';
    }

    public function getData() {
        return CenterApi::get('/login-activity', $_GET);
    }
}
