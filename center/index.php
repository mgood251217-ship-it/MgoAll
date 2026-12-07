<?php
error_reporting(E_ALL);
require_once __DIR__ . '/functions/centerApi.php';
$isLocalhost = isCenterLocalRequest();
ini_set('display_errors', $isLocalhost && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest' ? '1' : '0');
ini_set('log_errors', '1');
configureCenterSession();
$request = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$request = trim($request, '/');
$scriptDirectory = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$route = $request;

if ($scriptDirectory !== '' && ($route === $scriptDirectory || strpos($route, $scriptDirectory . '/') === 0)) {
    $route = substr($route, strlen($scriptDirectory));
}

if ($route === 'center' || strpos($route, 'center/') === 0) {
    $route = substr($route, strlen('center'));
}

$route = trim($route, '/');
$route = trim($_GET['url'] ?? $route, '/');

try {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $actionName = $_GET['action'] ?? (explode('/', $route)[1] ?? '');
    $authAction = ($route === 'action' || strpos($route, 'action/') === 0)
        && in_array($actionName, ['login', 'logout'], true);
    if ($route !== 'login' && !$authAction) {
        CenterApi::syncSession(CenterApi::administrator());
    }

    if ($route === 'action' || strpos($route, 'action/') === 0) {
        require 'actions/index.php';
        exit;
    }

    ob_start();
    if (!in_array($route, ['users', 'stores', 'orders', 'order', 'transactions', 'finance', 'maklun', 'login'], true)) {
        require_once __DIR__ . '/functions/centerManagement.php';
        centerManagementScript();
    }

    switch ($route) {
        case 'drive':
            require 'pages/drive.php';
            break;
        case '':
        case 'dashboard':
            require 'pages/dashboard.php';
            break;

        case 'login':
            require 'pages/login.php';
            break;

        case 'orders':
            require 'pages/orders.php';
            break;

        case 'order':
            require 'pages/order.php';
            break;

        case 'products':
            require 'pages/products.php';
            break;

        case 'global-finishings':
            require 'pages/global_finishings.php';
            break;

        case 'global-products':
            require 'pages/global_products.php';
            break;

        case 'global-stocks':
            require 'pages/global_stocks.php';
            break;

        case 'global-stock-masters':
            require 'pages/global_stock_masters.php';
            break;

        case 'product-history':
            require 'pages/product_history.php';
            break;

        case 'administrator-access':
            require 'pages/administrator_access.php';
            break;

        case 'activities':
            require 'pages/activities.php';
            break;

        case 'login-activity':
            require 'pages/login_activity.php';
            break;

        case 'price-tiers':
            require 'pages/price_tiers.php';
            break;

        case 'promotions':
            require 'pages/promotions.php';
            break;

        case 'product-variants':
            require 'pages/product_variants.php';
            break;

        case 'package-prices':
            require 'pages/package_prices.php';
            break;

        case 'laser-conversions':
            require 'pages/laser_conversions.php';
            break;

        case 'transactions':
            require 'pages/transactions.php';
            break;

        case 'stores':
            require 'pages/stores.php';
            break;

        case 'finance':
            require 'pages/finance.php';
            break;

        case 'users':
            require 'pages/users.php';
            break;

        case 'maklun':
            require 'pages/maklun.php';
            break;

        case 'productions':
            require 'pages/productions.php';
            break;

        case 'analysis':
            require 'pages/analysis.php';
            break;

        case 'tutorials':
            require 'pages/tutorials.php';
            break;

        case 'setting':
            require 'pages/settings.php';
            break;

        case 'helpdesk':
            require 'pages/helpdesk.php';
            break;

        case 'piutang':
            require 'pages/piutang.php';
            break;

        case 'branch_check':
            require 'pages/branch_check.php';
            break;

        case 'checklist_master':
            require 'pages/checklist_master.php';
            break;

        default:
            http_response_code(404);
            require 'pages/404.php';
            break;
    }

    $content = ob_get_clean();
    if ($route !== 'login') {
        $content = preg_replace_callback('~<form\b[^>]*>~i', function ($match) {
            return preg_match('~method=["\']post["\']~i', $match[0])
                ? $match[0] . centerManagementFields() : $match[0];
        }, $content);
    }

    if ($route === 'global-products' && ($_GET['modal_only'] ?? '') === '1') {
        header('Cache-Control: no-store');
        echo $content;
        exit;
    }

    if ($route === 'login') {
        echo $content;
    } else {
        require 'utils/layout.php';
    }

} catch (CenterApiException $e) {
    if (ob_get_level() > 0) ob_end_clean();
    $status = $e->getCode();
    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        || strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
    if ($status === 401 && !$ajax) {
        header('Location: ' . centerPath('/login'));
        exit;
    }
    http_response_code($status);
    header('Cache-Control: no-store');
    if ($ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $e->getMessage(), 'data' => null], JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<p role="alert">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
        echo '<a href="' . htmlspecialchars(centerPath('/dashboard'), ENT_QUOTES, 'UTF-8') . '">Kembali ke Center</a>';
    }
}
