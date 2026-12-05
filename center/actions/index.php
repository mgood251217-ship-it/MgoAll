<?php
$action = isset($_GET['action']) ? $_GET['action'] : '';

if (empty($action)) {
    $parts = explode('/', $route);
    if (isset($parts[1])) {
        $action = $parts[1];
    }
}

require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../controllers/AdministratorAccessController.php';
$administratorAccess = new AdministratorAccessController($koneksi);
$administratorAccess->enforce($action, $_POST);

switch ($action) {
    case 'save_stock_master':
        require_once __DIR__ . '/../controllers/GlobalStockMasterController.php';
        (new GlobalStockMasterController($koneksi))->save();
        break;
    case 'migrate_global_stock':
    case 'import_global_stock':
    case 'export_global_stock':
    case 'add_global_stock':
    case 'edit_global_stock':
    case 'delete_global_stock':
    case 'add_global_stock_category':
    case 'edit_global_stock_category':
    case 'delete_global_stock_category':
        require_once __DIR__ . '/../controllers/GlobalStockController.php';
        (new CenterGlobalStockController($koneksi))->handleCatalog($action);
        break;
    case 'get_global_product_links':
        require_once __DIR__ . '/../controllers/GlobalProductController.php';
        (new GlobalProductController($koneksi))->getLinkOptions();
        break;
    case 'save_global_finishing':
        require_once __DIR__ . '/../controllers/GlobalFinishingController.php';
        (new GlobalFinishingController($koneksi))->save();
        break;
    case 'save_global_product':
        require_once __DIR__ . '/../controllers/GlobalProductController.php';
        (new GlobalProductController($koneksi))->save();
        break;
    case 'save_administrator_access':
        $administratorAccess->save();
        break;
    case 'login':
    case 'logout':
        require_once __DIR__ . '/../controllers/AuthController.php';
        $authController = new AuthController();
        if ($action === 'login') $authController->login();
        if ($action === 'logout') $authController->logout();
        break;
        
    case 'add_store':
    case 'edit_store':
    case 'copy_store_catalog':
    case 'set_session':
        require_once __DIR__ . '/../controllers/StoreController.php';
        $storeController = new StoreController($koneksi);
        if ($action === 'add_store') $storeController->addStore();
        if ($action === 'edit_store') $storeController->editStore();
        if ($action === 'copy_store_catalog') $storeController->copyCatalog();
        if ($action === 'set_session') $storeController->setSession();
        break;

    case 'add_user':
    case 'edit_user':
    case 'delete_user':
    case 'restore_user':
    case 'change_user_store':
    case 'migrate_user':
    case 'set_user_session':
        require_once __DIR__ . '/../controllers/UserController.php';
        $userController = new UserController($koneksi);
        if ($action === 'add_user') $userController->addUser();
        if ($action === 'edit_user') $userController->editUser();
        if ($action === 'delete_user') $userController->deleteUser();
        if ($action === 'restore_user') $userController->restoreUser();
        if ($action === 'change_user_store') $userController->changeStore();
        if ($action === 'migrate_user') $userController->migrateUser();
        if ($action === 'set_user_session') $userController->setSession();
        break;

    case 'update_help_answer':
        require_once __DIR__ . '/../controllers/HelpdeskController.php';
        $helpdeskController = new HelpdeskController($koneksi);
        if ($helpdeskController->updateAnswer()) {
            $_SESSION['swal_success'] = 'Jawaban tiket berhasil diperbarui.';
        } else {
            $_SESSION['swal_error'] = 'Gagal memperbarui jawaban tiket. Muat ulang halaman dan coba lagi.';
        }
        header('Location: /helpdesk');
        exit;

    case 'update_help_status':
        require_once __DIR__ . '/../controllers/HelpdeskController.php';
        $helpdeskController = new HelpdeskController($koneksi);
        if ($helpdeskController->updateStatus()) {
            $_SESSION['swal_success'] = 'Status tiket berhasil diperbarui.';
        } else {
            $_SESSION['swal_error'] = 'Gagal memperbarui status tiket.';
        }
        header('Location: /helpdesk');
        exit;
        break;

    case 'add_product':
    case 'add_category':
    case 'delete_category':
    case 'edit_product':
    case 'bulk_update_product_category':
    case 'bulk_delete_products':
    case 'delete_product':
    case 'add_finishing':
    case 'edit_finishing':
    case 'delete_finishing':
    case 'get_product':
    case 'migrate_product':
    case 'migrate_finishing':
    case 'copy_products':
    case 'copy_finishings':
    case 'save_product_finishings':
    case 'refresh_product_cache':
    case 'get_finishing':
        require_once __DIR__ . '/../controllers/ProductController.php';
        $productController = new ProductController($koneksi);
        if ($action === 'add_product') $productController->addProduct();
        if ($action === 'add_category') $productController->addCategory();
        if ($action === 'delete_category') $productController->deleteCategory();
        if ($action === 'edit_product') $productController->editProduct();
        if ($action === 'bulk_update_product_category') $productController->bulkUpdateCategory();
        if ($action === 'bulk_delete_products') $productController->bulkDeleteProducts();
        if ($action === 'delete_product') $productController->deleteProduct();
        if ($action === 'add_finishing') $productController->addFinishing();
        if ($action === 'edit_finishing') $productController->editFinishing();
        if ($action === 'delete_finishing') $productController->deleteFinishing();
        if ($action === 'get_product') $productController->getProductByCategoryId();
        if ($action === 'migrate_product') $productController->migrateProduct();
        if ($action === 'migrate_finishing') $productController->migrateFinishing();
        if ($action === 'copy_products') $productController->copyProducts();
        if ($action === 'copy_finishings') $productController->copyFinishings();
        if ($action === 'save_product_finishings') $productController->saveProductFinishings();
        if ($action === 'refresh_product_cache') $productController->refreshCache();
        if ($action === 'get_finishing') $productController->getFinishingByCategoryId();
        break;

    case 'save_laser_conversion':
    case 'get_product_laser_conversions':
        require_once __DIR__ . '/../controllers/LaserConversionController.php';
        $laserConversionController = new LaserConversionController($koneksi);
        if ($action === 'save_laser_conversion') $laserConversionController->save();
        if ($action === 'get_product_laser_conversions') $laserConversionController->getRules();
        break;

    case 'save_price_tiers':
        require_once __DIR__ . '/../controllers/PriceTierController.php';
        (new PriceTierController($koneksi))->save();
        break;

    case 'save_promotion':
        require_once __DIR__ . '/../controllers/PromotionController.php';
        (new PromotionController($koneksi))->save();
        break;

    case 'save_product_variant':
    case 'get_product_variants':
        require_once __DIR__ . '/../controllers/VariantController.php';
        $variantController = new VariantController($koneksi);
        if ($action === 'save_product_variant') $variantController->save();
        else $variantController->getRules();
        break;

    case 'save_production_component':
        require_once __DIR__ . '/../controllers/VariantController.php';
        $variantController = new VariantController($koneksi);
        $variantController->saveComponent();
        break;

    case 'save_product_bundle':
    case 'delete_product_bundle':
        require_once __DIR__ . '/../controllers/BundleController.php';
        $bundleController = new BundleController($koneksi);
        if ($action === 'delete_product_bundle') $bundleController->delete();
        else $bundleController->save();
        break;

    case 'save_package_price':
    case 'get_product_finishing_prices':
        require_once __DIR__ . '/../controllers/PackagePriceController.php';
        $packagePriceController = new PackagePriceController($koneksi);
        if ($action === 'save_package_price') $packagePriceController->save();
        if ($action === 'get_product_finishing_prices') $packagePriceController->getRules();
        break;

    case 'delete_order':
    case 'clear_order_items':
    case 'get_order_items':
    case 'maklun':
    case 'price':
    case 'create_item':
    case 'update_item':
    case 'delete_item':
    case 'delete_order_discount':
    case 'get_note':
    case 'save_note':
        require_once __DIR__ . '/../controllers/OrderController.php';
        $orderController = new OrderController($koneksi);
        if ($action === 'delete_order') $orderController->deleteOrder();
        if ($action === 'clear_order_items') $orderController->clearOrderItems();
        if ($action === 'get_order_items') $orderController->orderDetail();
        if ($action === 'maklun') $orderController->updateMaklun();
        if ($action === 'price') $orderController->fullPrice();
        if ($action === 'create_item') $orderController->createItem();
        if ($action === 'update_item') $orderController->updateItem();
        if ($action === 'delete_item') $orderController->deleteItem();
        if ($action === 'delete_order_discount') $orderController->deleteDiscount();
        if ($action === 'get_note') $orderController->getNoteOrder();
        if ($action === 'save_note') $orderController->createNote();
        break;

    case 'add_payment':
    case 'edit_payment':
    case 'delete_payment':
        require_once __DIR__ . '/../controllers/PaymentController.php';
        $paymentController = new PaymentController($koneksi);
        if ($action === 'add_payment') $paymentController->create();
        if ($action === 'edit_payment') $paymentController->update();
        if ($action === 'delete_payment') $paymentController->delete();
        break;
        
    case 'edit_expenditure':
    case 'delete_expenditure':
    case 'edit_income':
    case 'delete_income':
        require_once __DIR__ . '/../controllers/FinanceController.php';
        $financeController = new FinanceController($koneksi);
        if ($action === 'edit_expenditure') $financeController->updateExpenditure();
        if ($action === 'delete_expenditure') $financeController->deleteExpenditure();
        if ($action === 'edit_income') $financeController->updateIncome();
        if ($action === 'delete_income') $financeController->deleteIncome();
        break;

    case 'save_branch_check':
    case 'upload_branch_check_photo':
    case 'delete_branch_check_photo':
        require_once __DIR__ . '/../controllers/BranchCheckController.php';
        $branchCheckController = new BranchCheckController($koneksi);
        if ($action === 'save_branch_check') $branchCheckController->saveCheck();
        if ($action === 'upload_branch_check_photo') $branchCheckController->uploadPhoto();
        if ($action === 'delete_branch_check_photo') $branchCheckController->deletePhoto();
        break;

    case 'add_checklist_table':
    case 'edit_checklist_table':
    case 'delete_checklist_table':
    case 'add_checklist_category':
    case 'edit_checklist_category':
    case 'delete_checklist_category':
    case 'add_checklist_group':
    case 'edit_checklist_group':
    case 'delete_checklist_group':
    case 'add_checklist_item':
    case 'edit_checklist_item':
    case 'delete_checklist_item':
    case 'save_checklist_visibility':
        require_once __DIR__ . '/../controllers/ChecklistMasterController.php';
        $checklistMasterController = new ChecklistMasterController($koneksi);
        if ($action === 'add_checklist_table') $checklistMasterController->addTable();
        if ($action === 'edit_checklist_table') $checklistMasterController->editTable();
        if ($action === 'delete_checklist_table') $checklistMasterController->deleteTable();
        if ($action === 'add_checklist_category') $checklistMasterController->addCategory();
        if ($action === 'edit_checklist_category') $checklistMasterController->editCategory();
        if ($action === 'delete_checklist_category') $checklistMasterController->deleteCategory();
        if ($action === 'add_checklist_group') $checklistMasterController->addGroup();
        if ($action === 'edit_checklist_group') $checklistMasterController->editGroup();
        if ($action === 'delete_checklist_group') $checklistMasterController->deleteGroup();
        if ($action === 'add_checklist_item') $checklistMasterController->addItem();
        if ($action === 'edit_checklist_item') $checklistMasterController->editItem();
        if ($action === 'delete_checklist_item') $checklistMasterController->deleteItem();
        if ($action === 'save_checklist_visibility') $checklistMasterController->saveVisibility();
        break;

    default:
        http_response_code(404);
        echo "Action not found";
        break;
}
