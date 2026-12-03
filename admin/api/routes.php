<?php
$router = new Router();

// Auth Controller
$router->add('test_connection' , AuthController::class, 'testConnection');
$router->add('login' , AuthController::class, 'login');
$router->add('desktop_login', AuthController::class, 'desktopLogin');
$router->add('logout', AuthController::class, 'logout', ['auth']);
$router->add('session', AuthController::class, 'session');

// Dataset Controller
$router->add('check_update_dataset', DatasetController::class, 'checkUpdate', ['auth']);

// User Controller
$router->add('users', UserController::class, 'index', ['auth']);
$router->add('update_user', UserController::class, 'update', ['auth']);
$router->add('get_initial', UserController::class, 'getInitial', ['auth']);

// Notifications
$router->add('notifications', NotificationController::class, 'index', ['auth']);
$router->add('read_notification', NotificationController::class, 'read', ['auth']);

// Help Controller
$router->add('create_help', HelpController::class, 'create', ['auth']);
$router->add('helps', HelpController::class, 'index', ['auth']);

// Store Controller
$router->add('store', StoreController::class, 'store', ['auth']);
$router->add('machines', StoreController::class, 'machines', ['auth']);
$router->add('create_machine', StoreController::class, 'createMachine', ['auth']);
$router->add('update_machine', StoreController::class, 'updateMachine', ['auth']);
$router->add('delete_machine', StoreController::class, 'deleteMachine', ['auth']);
$router->add('store_names', StoreController::class, 'storeName', ['auth']);
$router->add('store_logo', StoreController::class, 'storeLogo');

// Setting Controller
$router->add('theme', SettingController::class, 'changeTheme', ['auth']);
$router->add('test', SettingController::class, 'test');
$router->add('app_version', SettingController::class, 'appVersion');

// Product Controller
$router->add('products', ProductController::class, 'index', ['auth']);
$router->add('products_by_category', ProductController::class, 'getProductByCategory', ['auth']);
$router->add('create_product', ProductController::class, 'createProduct', ['auth']);
$router->add('update_product', ProductController::class, 'updateProduct', ['auth']);
$router->add('delete_product', ProductController::class, 'deleteProduct', ['auth']);
$router->add('update_stock_product', ProductController::class, 'updateStock', ['auth']);
$router->add('pagination_products', ProductController::class, 'getProductByPagination', ['auth']);
$router->add('search_order_products', ProductController::class, 'searchOrderProducts', ['auth']);
// Finishing 
$router->add('finishings', ProductController::class, 'getFinishing', ['auth']);
$router->add('finishing_by_category', ProductController::class, 'getFinishingByCategory', ['auth']);
$router->add('product_finishing_prices', ProductController::class, 'getProductFinishingPrices', ['auth']);
$router->add('product_laser_conversions', ProductController::class, 'getProductLaserConversions', ['auth']);
$router->add('product_variants', ProductController::class, 'getProductVariants', ['auth']);
$router->add('product_bundles', ProductController::class, 'getProductBundles', ['auth']);
$router->add('create_finishing', ProductController::class, 'createFinishing', ['auth']);
$router->add('update_finishing', ProductController::class, 'updateFinishing', ['auth']);
$router->add('delete_finishing', ProductController::class, 'deleteFinishing', ['auth']);
$router->add('update_stock_finishing', ProductController::class, 'updateStockFinishing', ['auth']);
// Category
$router->add('categories', ProductController::class, 'getCategory', ['auth']);

// Order Controller
$router->add('get_orders', OrderController::class, 'index', ['auth']);
$router->add('create_order', OrderController::class, 'create', ['auth']);
$router->add('update_order', OrderController::class, 'update', ['auth']);
$router->add('delete_order', OrderController::class, 'delete', ['auth']);
$router->add('history_name_and_nomor', OrderController::class, 'getHistoryNameAndNomor', ['auth']);
$router->add('trigger_order_update', OrderController::class, 'triggerOrderUpdate', ['auth']);
// Order Item 
$router->add('order_detail', OrderController::class, 'orderDetail', ['auth']);
$router->add('item_price', OrderController::class, 'fullPrice', ['auth']);
$router->add('create_order_item', OrderController::class, 'createItem', ['auth']);
$router->add('update_item', OrderController::class, 'updateItem', ['auth']);
$router->add('delete_order_item', OrderController::class, 'deleteItem', ['auth']);
$router->add('delete_order_discount', OrderController::class, 'deleteDiscount', ['auth']);
$router->add('full_price_item', OrderController::class, 'fullPrice', ['auth']);
$router->add('update_maklun', OrderController::class, 'updateMaklun', ['auth']);
$router->add('update_maklun_process', OrderController::class, 'updateMaklunProcess', ['auth']);
// Project
$router->add('update_project', OrderController::class, 'updateProject', ['auth']);
// Note
$router->add('update_customer_note', OrderController::class, 'createNote', ['auth']);
$router->add('update_detail_note', OrderController::class, 'createNoteDetail', ['auth']);

// Location Controller
$router->add('locations', LocationController::class, 'index', ['auth']);
$router->add('set_location', LocationController::class, 'setLocation', ['auth']);

// Payment Controller
$router->add('create_payment', PaymentController::class, 'create', ['auth']);
$router->add('update_payment', PaymentController::class, 'update', ['auth']);
$router->add('delete_payment', PaymentController::class, 'delete', ['auth']);
$router->add('order_payment', PaymentController::class, 'orderPayment', ['auth']);

// Finance Controller
$router->add('finance', FinanceController::class, 'finance', ['auth']);
$router->add('create_income', FinanceController::class, 'createIncome', ['auth']);
$router->add('update_income', FinanceController::class, 'updateIncome', ['auth']);
$router->add('delete_income', FinanceController::class, 'deleteIncome', ['auth']);
$router->add('expenditure_categories', FinanceController::class, 'expenditureCategories', ['auth']);
$router->add('create_expenditure', FinanceController::class, 'createExpenditure', ['auth']);
$router->add('update_expenditure', FinanceController::class, 'updateExpenditure', ['auth']);
$router->add('delete_expenditure', FinanceController::class, 'deleteExpenditure', ['auth']);
$router->add('create_tf', FinanceController::class, 'createTf', ['auth']);
$router->add('delete_tf', FinanceController::class, 'deleteTf', ['auth']);
$router->add('sync_finance', FinanceController::class, 'syncFinanceInterval', ['auth']); 

// Report Controller
$router->add('report', ReportController::class, 'index', ['auth']);
$router->add('transactions_detail', ReportController::class, 'transactionsDetail', ['auth']);
$router->add('all_detail_order', ReportController::class, 'allDetailOrderByIntervalDate', ['auth']);
$router->add('piutang', ReportController::class, 'piutang', ['auth']);
$router->add('transactions_capture', ReportController::class, 'transactionsCapture', ['auth']);
$router->add('order_analysis', ReportController::class, 'orderAnalysis', ['auth']);
$router->add('omset_item', ReportController::class, 'omsetItem', ['auth']);
$router->add('product_used', ReportController::class, 'productUsed', ['auth']);
$router->add('statistics', ReportController::class, 'statistics', ['auth']);
$router->add('order_archive', ReportController::class, 'orderArchive', ['auth']);
$router->add('maklun', ReportController::class, 'maklun', ['auth']);

// Failure Controller
$router->add('failure_reasons', FailureReasonController::class, 'index', ['auth']);
$router->add('failure', FailureController::class, 'index', ['auth']);
$router->add('create_failure', FailureController::class, 'create', ['auth']);
$router->add('update_failure_info', FailureController::class, 'updateInfo', ['auth']);
$router->add('delete_failure', FailureController::class, 'delete', ['auth']);

// Global Stock Controller
$router->add('global_stock', GlobalStockController::class, 'index', ['auth']);
$router->add('get_store_global_stock', GlobalStockController::class, 'getAvailableStores', ['auth']);
$router->add('get_other_store_stock', GlobalStockController::class, 'getOtherStoresStocks', ['auth']);
$router->add('deliveries_global_stock', GlobalStockController::class, 'getDeliveries', ['auth']);
$router->add('categories_global_stock', GlobalStockController::class, 'getCategories', ['auth']);
$router->add('create_category_global_stock', GlobalStockController::class, 'createCategory', ['auth']);
$router->add('update_category_global_stock', GlobalStockController::class, 'updateCategory', ['auth']);
$router->add('delete_category_global_stock', GlobalStockController::class, 'deleteCategory', ['auth']);
$router->add('grouped_stock_global_stock', GlobalStockController::class, 'getGroupedStocks', ['auth']);
$router->add('global_stocks_by_store', GlobalStockController::class, 'getStockByStoreId', ['auth']);
$router->add('create_global_stock', GlobalStockController::class, 'createStock', ['auth']);
$router->add('update_global_stock', GlobalStockController::class, 'updateStock', ['auth']);
$router->add('delete_global_stock', GlobalStockController::class, 'deleteStock', ['auth']);
$router->add('send_global_stock', GlobalStockController::class, 'sendStock', ['auth']);
$router->add('update_daily_global_stock', GlobalStockController::class, 'updateDailyStock', ['auth']);
$router->add('export_csv_global_stock', GlobalStockController::class, 'exportCsv', ['auth']);
$router->add('import_csv_global_stock', GlobalStockController::class, 'importCsv', ['auth']);

// Meter Controller
$router->add('meter_outdoor', MeterController::class, 'getOutdoor', ['auth']);
$router->add('meter_indoor', MeterController::class, 'getIndoor', ['auth']);
$router->add('meter_jersey', MeterController::class, 'getJersey', ['auth']);
$router->add('meter_pakaian', MeterController::class, 'getPakaian', ['auth']);
$router->add('meter_components', MeterController::class, 'getComponents', ['auth']);
$router->add('meter_akrilik', MeterController::class, 'getAkrilik', ['auth']);
$router->add('meter_laser', MeterController::class, 'getLaser', ['auth']);
$router->add('meter_sublim', MeterController::class, 'getSublim', ['auth']);
$router->add('meter_mercendise_akrilik', MeterController::class, 'getMercendiseAkrilik', ['auth']);
$router->add('meter_dtf', MeterController::class, 'getDtf', ['auth']);
$router->add('meter_cetakan', MeterController::class, 'getCetakan', ['auth']);
$router->add('meter_pelengkap', MeterController::class, 'getPelengkap', ['auth']);
$router->add('meter_bahan_sublim', MeterController::class, 'getBahanSublim', ['auth']);
$router->add('meter_finishing_jersey', MeterController::class, 'getFinishingJersey', ['auth']);
$router->add('meter_finishing_pakaian', MeterController::class, 'getFinishingPakaian', ['auth']);

// Tutorial Controller
$router->add('tutorials', TutorialController::class, 'tutorials');

return $router;
