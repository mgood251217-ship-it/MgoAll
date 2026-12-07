<?php
$action = isset($_GET['action']) ? $_GET['action'] : '';

if (empty($action)) {
    $parts = explode('/', $route);
    if (isset($parts[1])) {
        $action = $parts[1];
    }
}

require_once __DIR__ . '/../functions/centerActions.php';
handleCenterApiAction($action);

http_response_code(404);
echo 'Action not found';
