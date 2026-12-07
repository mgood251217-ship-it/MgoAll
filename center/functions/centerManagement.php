<?php
require_once __DIR__ . '/centerApi.php';

function centerManagementFields() {
    $_SESSION['center_management_csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="center_csrf" value="' . htmlspecialchars($_SESSION['center_management_csrf'], ENT_QUOTES, 'UTF-8') . '">';
}

function centerManagementCsrf() {
    $token = $_POST['center_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    $expected = $_SESSION['center_management_csrf'] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token)
        || !is_string($expected) || $expected === '' || !hash_equals($expected, $token)) {
        throw new CenterApiException('Sesi formulir tidak valid. Muat ulang halaman.', 403);
    }
}

function centerManagementScript($store = 0) {
    centerManagementFields();
    $config = json_encode(['action' => centerPath('/action'), 'store' => (int)$store,
        'csrf' => $_SESSION['center_management_csrf']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo '<script>window.centerManagement = ' . $config . ';
    function centerFetch(input, options = {}) {
        const url = new URL(input, window.location.href);
        const headers = new Headers(options.headers || {});
        if (url.origin === window.location.origin && (url.pathname === "/action" || url.pathname === centerManagement.action)) {
            url.pathname = centerManagement.action;
            if (centerManagement.store && !url.searchParams.has("source_store_id"))
                url.searchParams.set("source_store_id", centerManagement.store);
            headers.set("X-Requested-With", "XMLHttpRequest");
            if ((options.method || "GET").toUpperCase() !== "GET") headers.set("X-CSRF-Token", centerManagement.csrf);
        }
        return fetch(url, { ...options, headers });
    }</script>';
}

function centerManagementId($input, $key) {
    $id = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) throw new CenterApiException('ID tidak valid. Muat ulang halaman.', 400);
    return $id;
}

function handleCenterManagementAction($action) {
    $forms = ['add_user', 'edit_user', 'migrate_user', 'add_store', 'edit_store', 'copy_store_catalog'];
    $users = ['add_user', 'edit_user', 'delete_user', 'restore_user', 'change_user_store', 'migrate_user', 'set_user_session'];
    $stores = ['add_store', 'edit_store', 'copy_store_catalog', 'set_session'];
    $orders = ['delete_order', 'clear_order_items', 'get_order_items', 'maklun', 'price', 'create_item',
        'update_item', 'delete_item', 'delete_order_discount', 'get_note', 'save_note'];
    $payments = ['add_payment', 'edit_payment', 'delete_payment'];
    $finances = ['edit_expenditure', 'delete_expenditure', 'edit_income', 'delete_income'];
    $lookups = ['get_product', 'get_finishing', 'get_product_variants', 'get_product_finishing_prices', 'get_product_laser_conversions'];
    $lookup = in_array($action, $lookups, true) && isset($_GET['source_store_id']);
    if (!$lookup && !in_array($action, array_merge($users, $stores, $orders, $payments, $finances), true)) return;

    $input = $_POST;
    $redirect = in_array($action, $users, true) ? '/users' : '/stores';
    try {
        $read = $lookup || in_array($action, ['get_order_items', 'get_note'], true);
        if (!$read) centerManagementCsrf();
        $ids = array_merge($_GET, $input);
        $files = [];
        if (in_array($action, $users, true)) {
            $id = in_array($action, ['add_user', 'migrate_user'], true) ? null : centerManagementId($ids, 'user_id');
            $paths = ['add_user' => '/users', 'edit_user' => "/users/$id/update", 'delete_user' => "/users/$id/delete",
                'restore_user' => "/users/$id/restore", 'change_user_store' => "/users/$id/move", 'migrate_user' => '/users/migrate'];
            $path = $action === 'set_user_session'
                ? '/stores/' . centerManagementId($ids, 'store_id') . "/users/$id/desktop-login" : $paths[$action];
            if (isset($_FILES['picture'])) $files['picture'] = $_FILES['picture'];
        } elseif (in_array($action, $stores, true)) {
            $id = in_array($action, ['add_store', 'copy_store_catalog'], true) ? null : centerManagementId($ids, 'store_id');
            $paths = ['add_store' => '/stores', 'edit_store' => "/stores/$id/update", 'copy_store_catalog' => '/stores/copy-catalog',
                'set_session' => "/stores/$id/desktop-login"];
            $path = $paths[$action];
            if (isset($_FILES['logo'])) $files['logo'] = $_FILES['logo'];
        } else {
            $store = centerManagementId(['store' => $_GET['source_store_id'] ?? $input['store_id'] ?? null], 'store');
            $prefix = '/stores/' . $store;
            if ($lookup) {
                $paths = ['get_product' => '/products', 'get_finishing' => '/finishings',
                    'get_product_variants' => '/products/' . (int)($_GET['product_id'] ?? 0) . '/variants',
                    'get_product_finishing_prices' => '/package-prices/rules', 'get_product_laser_conversions' => '/laser-conversions/rules'];
                $path = $prefix . $paths[$action];
            } elseif (in_array($action, $payments, true)) {
                $path = $prefix . '/payments' . ($action === 'add_payment' ? ''
                    : '/' . centerManagementId($ids, 'payment_id') . ($action === 'edit_payment' ? '/update' : '/delete'));
            } elseif (in_array($action, $finances, true)) {
                $kind = strpos($action, 'expenditure') !== false ? 'expenditure' : 'income';
                $path = $prefix . '/' . ($kind === 'income' ? 'income' : 'expenditures') . '/'
                    . centerManagementId($ids, $kind . '_id') . (strpos($action, 'edit_') === 0 ? '/update' : '/delete');
            } elseif ($action === 'price') $path = $prefix . '/order-price';
            elseif (in_array($action, ['update_item', 'delete_item'], true)) {
                $path = $prefix . '/order-items/' . centerManagementId($ids, 'order_item_id')
                    . ($action === 'update_item' ? '/update' : '/delete');
            } else {
                $suffixes = ['delete_order' => '/delete', 'clear_order_items' => '/clear', 'get_order_items' => '',
                    'maklun' => '/maklun', 'create_item' => '/items', 'delete_order_discount' => '/discount/delete',
                    'get_note' => '/note', 'save_note' => '/note'];
                $path = $prefix . '/orders/' . centerManagementId($ids, 'order_id') . $suffixes[$action];
            }
        }
        $result = CenterApi::request($read ? 'GET' : 'POST', $path, $read ? $_GET : $input, true, $files);
        if (in_array($action, $forms, true)) {
            $_SESSION['swal_success'] = $result['message'] . (($result['data']['cache_updated'] ?? true) === false
                ? ' Cache belum diperbarui; gunakan Update Cache.' : '');
            header('Location: ' . centerPath($redirect));
        } elseif (in_array($action, ['delete_user', 'restore_user', 'change_user_store'], true)) {
            header('Content-Type: text/plain; charset=utf-8');
            echo 'OK';
        } else {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        }
    } catch (CenterApiException $e) {
        if (!in_array($action, $forms, true) || $e->getCode() === 401) throw $e;
        $_SESSION['swal_error'] = $e->getMessage();
        header('Location: ' . centerPath($redirect));
    }
    exit;
}
