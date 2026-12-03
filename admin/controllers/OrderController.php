<?php
require_once __DIR__ . '/../functions/productStock.php';
require_once __DIR__ . '/../functions/userProduction.php';
require_once __DIR__ . '/ProductFinishingPriceController.php';
require_once __DIR__ . '/ProductFinishingController.php';
require_once __DIR__ . '/FinishingSaleController.php';
require_once __DIR__ . '/ProductPriceTierController.php';
require_once __DIR__ . '/ProductLaserConversionController.php';
require_once __DIR__ . '/../models/OrderDiscount.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Project.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/Store.php';
require_once __DIR__ . '/../functions/helpers.php';
require_once __DIR__ . '/../functions/cacheHelpers.php';
require_once __DIR__ . '/NotificationController.php';

class OrderController {
    private $koneksi;
    private $packagePrices;
    private $orderModel;
    private $userModel;
    private $projectModel;
    private $productModel;
    private $paymentModel;

    public function __construct($koneksi) {
        $this->koneksi = $koneksi;
        $this->packagePrices = new ProductFinishingPriceController($koneksi);
        $this->orderModel = new Order($koneksi);
        $this->userModel = new User($koneksi);
        $this->projectModel = new Project($koneksi);
        $this->productModel = new Product($koneksi);
        $this->paymentModel = new Payment($koneksi);
    }

    public function index() {
        global $store_id, $koneksi, $role, $user_id;

        $search_text = trim($_GET['search'] ?? '');
        $start_date = ($_GET['start_date'] ?? date('Y-m-d')) . ' 00:00:00';
        $end_date = ($_GET['end_date'] ?? date('Y-m-d')) . ' 23:59:59';

        $is_admin_like = in_array($role, ['SETTING']);
        $is_all_access = in_array($role, ['PRODUKSI', 'MANAGER', 'ADMIN']);
        $system = ($is_admin_like || $is_all_access) ? 'OFFLINE' : 'ONLINE';

        $settingModel = new Setting($koneksi);
        $user_setting = $settingModel->getUserSettingByUserId($user_id);
        $customerLimit = (float)($user_setting['customer_limit'] ?? 0);

        $userModel = new User($koneksi);
        $usersInitial = $userModel->getUsersInitial($store_id);

        $productionCategories = [];
        if ($role === 'PRODUKSI') {
            $productionUser = $this->userModel->getProductionSettings($user_id, $store_id);
            $productionCategories = productionOrderCategories($productionUser['production_sections'] ?? null);
        }

        $all_orders = $this->orderModel->getFilteredOrders(
            $is_all_access, $search_text, $store_id, $customerLimit, $start_date, $end_date, $system, $productionCategories
        );

        $paymentData = [];
        $projectData = [];

        if (!empty($all_orders)) {
            $orderIds = array_column($all_orders, 'order_id');
            $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
            $types = str_repeat('i', count($orderIds));

            $sqlPay = "
                SELECT 
                    order_id,
                    SUM(CASE WHEN status = 'DP' THEN nominal ELSE 0 END) as total_dp,
                    MAX(CASE WHEN status = 'LUNAS' THEN 1 ELSE 0 END) as is_lunas,
                    MAX(CASE WHEN status = 'LUNAS' THEN payment_method ELSE NULL END) as lunas_method,
                    COALESCE(SUM(nominal),0) as total_paid
                FROM payment
                WHERE order_id IN ($placeholders)
                GROUP BY order_id
            ";

            $stmt = $koneksi->prepare($sqlPay);
            $stmt->bind_param($types, ...$orderIds);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $paymentData[$row['order_id']] = $row;
            }
            $stmt->close();

            $sqlProj = "
                SELECT p1.order_id, p1.status, p1.process, p1.user_id
                FROM projects p1
                INNER JOIN (
                    SELECT order_id, MAX(date) as max_date
                    FROM projects
                    WHERE order_id IN ($placeholders)
                    GROUP BY order_id
                ) p2 
                ON p1.order_id = p2.order_id 
                AND p1.date = p2.max_date
            ";

            $stmtProj = $koneksi->prepare($sqlProj);
            $stmtProj->bind_param($types, ...$orderIds);
            $stmtProj->execute();
            $resultProj = $stmtProj->get_result();
            while ($row = $resultProj->fetch_assoc()) {
                $projectData[$row['order_id']] = $row;
            }
            $stmtProj->close();
        }

        $ordersOnline = [];
        $ordersOffline = [];

        foreach ($all_orders as $row) {
            $orderId = $row['order_id'];
            $pay = $paymentData[$orderId] ?? [];
            $proj = $projectData[$orderId] ?? [];

            $row['total_paid'] = $pay['total_paid'] ?? 0;
            $row['total_dp'] = $pay['total_dp'] ?? 0;
            $row['is_lunas_status'] = $pay['is_lunas'] ?? 0;
            $row['lunas_method'] = $pay['lunas_method'] ?? '';
            $row['is_lunas'] = ($row['total'] <= $row['total_paid']);

            $row['project_status'] = $proj['status'] ?? '';
            $row['project_process'] = $proj['process'] ?? '';
            $row['project_user'] = $proj['user_id'] ?? 0;
            $row['project_initial'] = $usersInitial[$row['project_user']] ?? '';
            $row['op_initial'] = $usersInitial[$row['user_id']] ?? '-';

            if ($row['system'] === 'ONLINE') {
                $ordersOnline[] = $row;
            } else {
                $ordersOffline[] = $row;
            }
        }

        return [
            'offline' => $ordersOffline,
            'online' => $ordersOnline
        ];
    }

    public function create() {
        header('Content-Type: application/json');
        date_default_timezone_set('Asia/Jakarta');

        $deadline_input = $_POST['deadline'] ?? '';
        $customer_name = $_POST['customer_name'] ?? '';
        $user_id = $_POST['user_id'] ?? 0;

        $deadline_check = date('Y-m-d', strtotime($deadline_input));
        $today_check = date('Y-m-d');

        if (($deadline_check < $today_check) || $customer_name == '' || $user_id == 0) {
            send_json_response(false, 'Validasi gagal. Data tidak lengkap atau deadline tidak valid.');
            exit;
        }

        $data = $this->requestData();
        $insert = $this->orderModel->createOrder($data);

        if ($insert) {
            $order_id = $this->koneksi->insert_id;
            $data->order_id = $order_id;
            $this->projectModel->createProject($data);
            updateStoreCache($data->store_id, 'orders');

            send_json_response(true, 'Order berhasil ditambahkan', ['order_id' => $order_id, 'id' => startEnk('enk', $order_id)]);
            exit;
        } else {
            send_json_response(false, 'Gagal menambahkan order');
            exit;
        }

    }

    public function nomorator($store_id, $sys) {

        $session = 0;
        $lastNomorator = 0;

        if ($sys == 'OFFLINE') {
            $maxNomorator = 199999;
            $defaultStart = 100001;
        } elseif ($sys == 'ONLINE') {
            $defaultStart = 200001;
            $maxNomorator = 299999;
        }

        $stmt = $this->koneksi->prepare("
            SELECT session, last_nomorator 
            FROM nomorator_sessions 
            WHERE store_id = ? AND system = ?
            ORDER BY session DESC LIMIT 1
        ");
        $stmt->bind_param("is", $store_id, $sys);
        $stmt->execute();
        $stmt->bind_result($session, $lastNomorator);
        $found = $stmt->fetch();
        $stmt->close();

        if ($found) {
            if ($lastNomorator >= $maxNomorator) {
                $session += 1;
                $nextNomorator = $defaultStart;

                $stmtInsert = $this->koneksi->prepare("
                    INSERT INTO nomorator_sessions (store_id, system, session, last_nomorator) 
                    VALUES (?, ?, ?, ?)
                ");
                $stmtInsert->bind_param("isii", $store_id, $sys, $session, $nextNomorator);
                $stmtInsert->execute();
                $stmtInsert->close();
            } else {
                $nextNomorator = $lastNomorator + 1;

                $stmtUpdate = $this->koneksi->prepare("
                    UPDATE nomorator_sessions 
                    SET last_nomorator = ? 
                    WHERE store_id = ? AND system = ? AND session = ?
                ");
                $stmtUpdate->bind_param("iisi", $nextNomorator, $store_id, $sys, $session);
                $stmtUpdate->execute();
                $stmtUpdate->close();
            }
        } else {
            $session = 1;
            $nextNomorator = $defaultStart;

            $stmtInsert = $this->koneksi->prepare("
                INSERT INTO nomorator_sessions (store_id, system, session, last_nomorator) 
                VALUES (?, ?, ?, ?)
            ");
            $stmtInsert->bind_param("isii", $store_id, $sys, $session, $nextNomorator);
            $stmtInsert->execute();
            $stmtInsert->close();
        }

        return str_pad($nextNomorator, 6, '0', STR_PAD_LEFT);
    }

    public function update() {
        $data = $this->requestData();

        if ($data->order_id === 0 || $data->store_id === 0 || $data->user_id === 0 || empty($data->customer_name)) {
            send_json_response(false, 'Data tidak lengkap');
            exit;
        }

        if (!$this->userModel->checkValidOperator($data->user_id, $data->store_id)) {
            send_json_response(false, 'Operator tidak valid');
            exit;
        }

        if ($this->orderModel->updateOrder($data)) {
            updateStoreCache($data->store_id, 'orders');
            send_json_response(true, 'Berhasil edit order');
        } else {
            send_json_response(false, 'Gagal edit order');
        }
    }

    public function createNote() {
        global $store_id;
        $note_for = 'CTM';
        $order_id = (int)($_POST['order_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');

        if (empty($order_id)) {
            send_json_response(false, 'ID order tidak valid.');
            exit;
        }

        if ($order_id && $note !== '') {
            $existing = $this->orderModel->getLatestCustomerNote($order_id);

            if ($existing) {
                $this->orderModel->updateNote((int)$existing['note_order_id'], $note);
            } else {
                $this->orderModel->createNote($order_id, $note, $note_for);
            }
            updateOrderTrigger($store_id,$order_id);
            send_json_response(true, 'Note saved successfully.', ['note' => $note]);
            exit;
        }
    }

    public function orderTotal($id) {
        $result = $this->orderModel->getOrderItemsWithDetails($id);

        $grand_total = 0;
        $outdoorGroups = [];

        foreach ($result as $row) {
            $type = $row['category'];
            $unit_type = productUnitType($row);
            $product_name = $row['product_name'];

            $is_outdoor = (($type === 'OUTDOOR' || ($type === 'SUBLIM' && $unit_type == 'M2')) && $product_name != 'ONEWAY');

            if ($is_outdoor && empty($row['product_finishing_price_id']) && !ProductPriceTierController::hasPromotion($row)) {
                $variant = ProductVariantController::snapshot($row);
                $pid = $row['product_id'] . ':' . ($variant['id'] ?? 0);

                if (!isset($outdoorGroups[$pid])) {
                    $outdoorGroups[$pid] = [
                        'total_size' => 0,
                        'total_amount' => 0,
                        'harga_per_meter_dasar' => max((float)($variant['price'] ?? $row['price']) - (float)($row['diskon'] ?? 0), 0)
                    ];
                }

                $luas = 0;
                if (preg_match('/^([\d.]+)[xX]([\d.]+)$/', $row['size'], $matches)) {
                    $luas = floatval($matches[1]) * floatval($matches[2]);
                }

                $outdoorGroups[$pid]['total_size'] += ($luas * (int)$row['quantity']);
                $outdoorGroups[$pid]['total_amount'] += (float)$row['amount'];

            } else {
                $grand_total += (float)$row['amount'];
            }
        }

        foreach ($outdoorGroups as $group) {
            if ($group['total_size'] > 0 && $group['total_size'] < 1) {
                $harga_full_1_meter = $group['total_amount'] / $group['total_size'];
                $amount_minimal = max($harga_full_1_meter, $group['harga_per_meter_dasar']);

                $grand_total += $amount_minimal;

            } else {
                $grand_total += $group['total_amount'];
            }
        }

        // Harga item tetap desimal; total nota dibulatkan ke bawah per Rp500.
        $grand_total = floor(moneyCents($grand_total) / 50000) * 500;

        return $this->orderModel->updateOrderTotal($id, $grand_total);
    }
    public function discount($order_id, $product_id, $diskonInput) {
        if ($diskonInput > 0) {
            if ($this->orderModel->checkDiscount($order_id, $product_id)) {
                $this->orderModel->updateDiscount($order_id, $product_id, $diskonInput);
            } else {
                $this->orderModel->createDiscount($order_id, $product_id, $diskonInput);
            }
        }

        return $this->orderModel->getDiscount($order_id, $product_id);
    }

    public function paymentStatus($order_id) {
        $total_bayar = (float)$this->paymentModel->getPaidByOrderId($order_id);
        $total_order = (float)$this->orderModel->getOneValue($order_id, 'total');
        $status_bayar = ($total_bayar >= $total_order) ? 'LUNAS' : 'DP';
        $this->paymentModel->updateLastStatusPayment($order_id, $status_bayar);
        return true;
    }

    public function finishingData($input_finishing, $panjang, $lebar) {
        $finishing_ids = [];

        if ($input_finishing !== '-' && !empty($input_finishing)) {
            $ids = explode(',', $input_finishing);
            foreach ($ids as $id) {
                if (is_numeric(trim($id))) {
                    $finishing_ids[] = (int)trim($id);
                }
            }
        }

        $unique_ids = array_values(array_unique($finishing_ids));
        $total_price = 0;
        $required_stocks = [];

        if (!empty($unique_ids)) {
            $placeholders = implode(',', array_fill(0, count($unique_ids), '?'));
            $types = str_repeat('i', count($unique_ids));

            $stmt = $this->koneksi->prepare("SELECT * FROM finishings WHERE finishing_id IN ($placeholders)");

            if (!$stmt) {
                throw new Exception("Query Prepare Error: " . $this->koneksi->error);
            }

            $stmt->bind_param($types, ...$unique_ids);

            if (!$stmt->execute()) {
                throw new Exception("Query Execute Error: " . $stmt->error);
            }

            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $pid = (int)$row['finishing_id'];
                $price = (float)$row['price'];

                $qty = 1;
                if ((float)$panjang > 0 && (float)$lebar > 0) {
                    $qty = (float)$panjang * (float)$lebar;
                }

                $total_price += $price;

                if (tracksStock($row)) {
                    $required_stocks[] = [
                        'finishing_id' => $pid,
                        'qty' => $qty
                    ];
                }
            }
            $stmt->close();
        }

        return [
            'ids' => $unique_ids,
            'price' => $total_price,
            'stocks' => $required_stocks
        ];
    }

    public function calculatePricingDetails($product, $base_price, $finishing_price, $quantity, $panjang, $lebar, $waktu, $kiloan, $size) {
        $unit = $base_price + $finishing_price;

        $name = $product['name'] ?? '';
        $category = $product['category'] ?? '';
        $unit_type = productUnitType($product);

        if ($unit_type === 'M2') {
            $unit *= ($category === 'DTF' || $category === 'DTF UV') ? $panjang : ($panjang * $lebar);
        }

        if ($unit_type === 'CM2') {
            $unit *= ($panjang * $lebar);
        }

        if (ProductPriceTierController::isWeightMaterial($product)) {
            $kiloan = ProductPriceTierController::weightInput($product, $kiloan, $size);
            if ($kiloan > 0) {
                $unit *= $kiloan;
                $size = "{$kiloan} KG";
            }
        }

        if (ProductPriceTierController::usesTime($product)) {
            $perMinute = strtoupper(trim($unit_type)) === 'MENIT';
            $waktu = $waktu > 0 ? $waktu : ProductPriceTierController::timeFromSize($size);
            if ($perMinute && (!is_finite($waktu) || $waktu <= 0)) {
                throw new InvalidArgumentException('Waktu pengerjaan harus lebih dari 0 menit.');
            }
            $isSetting = strtoupper(trim($category)) === 'JASA' && strtoupper(trim($name)) === 'SETTING';
            if ($isSetting) $waktu = max(15, $waktu);
            $unit *= $isSetting && !$perMinute ? $waktu / 60 : $waktu;
            $size = "{$waktu} MENIT";
        }

        if ($category === 'TEKSTIL') {
            $extra_charge = ['5XL' => 50000, '4XL' => 40000, '3XL' => 30000, '2XL' => 20000, 'XL' => 10000];
            $unit += $extra_charge[$size] ?? 0;
        }

        if ($category === 'DTF' && str_contains($name, 'KAOS') && $unit_type === 'PCS') {
            $extra_change = ['5XL' => 50000, '4XL' => 40000, '3XL' => 30000, '2XL' => 20000, 'XL' => 10000];
            $unit += $extra_change[$size] ?? 0;
        }

        $amount = $unit * $quantity;

        if ($category === 'AKRILIK' && $name === 'PRINT UV' && $amount < 7500) {
            $amount = 7500;
        }

        return (object)[
            'unit'   => $unit,
            'size'   => $size,
            'amount' => $amount
        ];
    }

    public function fullPrice() {
        global $store_id;

        try {
            $input = json_decode(file_get_contents('php://input'), true);
            $data = $input ?: $_POST;

            if (empty($data['product_id']) && ($data['item_type'] ?? '') !== 'finishing') {
                send_json_response(false, 'Product ID tidak valid.');
                exit;
            }

            $itemData = $this->_prepareItemData($data, $store_id, true);

            if (isset($itemData['error'])) {
                send_json_response(false, $itemData['error']);
                exit;
            }

            send_json_response(true, 'Berhasil menghitung harga total', ['total' => $itemData['amount'], 'tier_pricing' => $itemData['tier_pricing'] ?? null, 'promotion' => $itemData['promotion'] ?? null]);
            exit;

        } catch (Throwable $e) {
            send_json_response(false, 'Debug fullPrice: ' . $e->getMessage());
            exit;
        }
    }

    public function createItem() {
        global $store_id;

        try {
            $input = json_decode(file_get_contents('php://input'), true);
            $data = $input ?: $_POST;

            if (($data['item_type'] ?? '') === 'finishing' || (new ProductPriceTierController($this->koneksi))->handles($store_id, $data)) {
                $this->saveTierItem($data, $store_id);
                exit;
            }

            $itemData = $this->_prepareItemData($data, $store_id);

            if (isset($itemData['error'])) {
                http_response_code($itemData['status'] ?? 400);
                send_json_response(false, $itemData['error']);
                exit;
            }

            $product = $itemData['product'];
            $stok_butuh = $itemData['stok_butuh'];

            $existing_stock = $this->productModel->getStockByProductId($product['product_id']);
            if (tracksStock($product) && $existing_stock < $stok_butuh) {
                http_response_code(400);
                send_json_response(false, 'Stock Barang Utama tidak mencukupi');
                exit;
            }

            foreach ($itemData['finishing_to_reduce'] as $f_reduce) {
                $f_existing = $this->productModel->getFinishingStockByProductId($f_reduce['finishing_id']);
                if ($f_existing < $f_reduce['qty']) {
                    http_response_code(400);
                    send_json_response(false, 'Stock Finishing tidak mencukupi');
                    exit;
                }
            }

            $data_item = (object)[
                'store_id' => $store_id,
                'order_id' => $itemData['order_id'],
                'product_id' => $itemData['product_id'], 
                'judul' => $itemData['judul'],
                'size' => $itemData['size'],
                'quantity' => $itemData['quantity'],
                'unit' => round($itemData['unit'], 2),
                'amount' => round($itemData['amount'], 2),
                'finishing_str' => $itemData['finishing_str'],
                'product_finishing_price_id' => $itemData['product_finishing_price_id'],
                'is_laser_variant' => $itemData['is_laser_variant'],
                'laser_product_id' => $itemData['laser_product_id'],
            ];

            if ($data_item->order_id <= 0 || $data_item->product_id <= 0 || empty($data_item->judul)) {
                http_response_code(400);
                send_json_response(false, 'Data item tidak lengkap');
                exit;
            }

            $rowExist = $this->orderModel->cekOrderItem($itemData['order_id'], $itemData['judul'], $itemData['finishing_str'], $itemData['size'], $itemData['product_finishing_price_id'], $itemData['product_id'], $itemData['unit'], $itemData['is_laser_variant'], $itemData['laser_product_id']);

            if ($rowExist) {
                $data_item->quantity = $rowExist['quantity'] + $itemData['quantity'];
                $data_item->amount = round($itemData['unit'] * $data_item->quantity, 2);
                $data_item->id = $rowExist['order_item_id'];

                $saved = $this->orderModel->updateOrderItem($data_item);
                $successMessage = 'Item berhasil diperbarui.';
                $errorMessage = 'Gagal memperbarui item';
            } else {
                $saved = $this->orderModel->createOrderItem($data_item);
                $successMessage = 'Item berhasil ditambahkan.';
                $errorMessage = 'Gagal menambahkan item';
            }

            if (!$saved) {
                http_response_code(500);
                send_json_response(false, $errorMessage);
                exit;
            }

            $this->reduceItemStock($itemData);
            $this->orderTotal($itemData['order_id']);
            $this->paymentStatus($itemData['order_id']);

            send_json_response(true, $successMessage);
            exit;

        } catch (Throwable $e) {
            http_response_code(500);
            if ($e instanceof InvalidArgumentException) {
                http_response_code(400);
            }
            send_json_response(false, $e instanceof InvalidArgumentException ? $e->getMessage() : 'Debug createItem: ' . $e->getMessage());
            exit;
        }
    }

    public function updateItem() {
        global $store_id;
        try {
            $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            if ((int)($data['order_item_id'] ?? 0) < 1) {
                throw new InvalidArgumentException('Pilih item yang akan diubah.');
            }
            $this->saveTierItem($data, $store_id);
        } catch (Throwable $e) {
            http_response_code($e instanceof InvalidArgumentException ? 400 : 500);
            send_json_response(false, $e->getMessage());
        }
        exit;
    }

    public function deleteItem() {
        header('Content-Type: application/json');
        global $store_id;

        $order_item_id = (int)$_POST['order_item_id'] ?? 0;

        if ($order_item_id <= 0) {
            http_response_code(400);
            send_json_response(false, 'ID item tidak valid.');
            exit;
        }

        $item = $this->orderModel->getOrderItem($order_item_id, $store_id);

        if (!$item) {
            http_response_code(404);
            send_json_response(false, 'Item tidak ditemukan.');
            exit;
        }

        if (!empty($item['tier_price_data'])) {
            try {
                (new ProductPriceTierController($this->koneksi))->deleteItem(
                    $store_id,
                    $item,
                    function ($order) {
                        $this->finishTierOrder($order);
                    }
                );
                send_json_response(true, 'Item dihapus, stok dan harga bertingkat diperbarui.');
            } catch (Throwable $e) {
                http_response_code($e instanceof InvalidArgumentException ? 400 : 500);
                send_json_response(false, $e->getMessage());
            }
            exit;
        }

        $product_id = $item['product_id'];
        $quantity = $item['quantity'];
        $size = $item['size'];
        $finishing_ids = $item['finishing'];
        $order_id = $item['order_id'];

        $product = $this->productModel->getProductById($product_id);
        $unit_type = productUnitType($product);
        $type = $product['category'] ?? '';

        $isAnekaCetak = strtoupper(trim($type)) === 'ANEKA CETAK';

        $isPackage = !empty($item['product_finishing_price_id']);
        $panjang = 0;
        $lebar = 0;

        if (!$isAnekaCetak && preg_match('/([\d.]+)x([\d.]+)/', $size, $matches)) {
            $panjang = (float)$matches[1];
            $lebar = (float)$matches[2];
        }

        $kiloan = $isAnekaCetak || $isPackage ? 0 : ProductPriceTierController::weightFromSize($size);
        $stok_kembali = $this->requiredProductStock($product ?? [], $quantity, $panjang, $lebar, $kiloan, $isPackage);
        if (tracksStock($product)) {
            $this->productModel->addStock($stok_kembali, $product_id);
        }

        $finishingData = $this->finishingData(
            $finishing_ids,
            $isAnekaCetak || $isPackage ? 0 : $panjang,
            $isAnekaCetak || $isPackage ? 0 : $lebar
        );
        foreach ($finishingData['stocks'] as $finishing) {
            $this->productModel->addFinishingStock($finishing['qty'] * $quantity, $finishing['finishing_id']);
        }

        if ($this->orderModel->deleteOrderItem($order_item_id, $store_id)) {
            $this->orderTotal($order_id);
            send_json_response(true, 'Item berhasil dihapus dan stok dikembalikan.');
            exit;
        } else {
            http_response_code(500);
            send_json_response(false, 'Gagal menghapus item.');
            exit;
        }
    }

    public function deleteDiscount() {
        global $store_id;
        $input = json_decode(file_get_contents('php://input'), true);
        $data = is_array($input) ? $input : $_POST;
        $order_id = (int)($data['order_id'] ?? 0);
        $product_id = (int)($data['product_id'] ?? 0);
        try {
            (new OrderDiscount($this->koneksi))->delete($order_id, $product_id, (int)$store_id);
        } catch (InvalidArgumentException $e) {
            http_response_code(409);
            send_json_response(false, $e->getMessage());
        } catch (Throwable $e) {
            error_log('Delete order discount: ' . $e->getMessage());
            http_response_code(500);
            send_json_response(false, 'Gagal menghapus diskon.');
        }
        updateStoreCache($store_id, 'orders');
        updateOrderTrigger($store_id, $order_id);
        send_json_response(true, 'Diskon produk berhasil dihapus.');
    }

    public function orderDetail() {
        global $store_id;
        $order_id = (int)($_GET['order_id'] ?? 0);
        $total = $this->orderModel->getOneValue($order_id, 'total');
        $items_raw = $this->orderModel->getOrderItemsWithDetails($order_id);
        $note = $this->orderModel->getLatestCustomerNote($order_id);
        $order = $this->orderModel->getOrderById($order_id);

        $diskon_per_produk = [];

        array_walk($items_raw, function($row) use (&$diskon_per_produk) {
            if (!empty($row['diskon']) && $row['diskon'] > 0) {
                $diskon_per_produk[$row['judul']] = (float)$row['diskon'];
            }
        });

        $items = array_map(fn($row) => array_merge($row, [
            'category'         => $row['category'] ?? '',
            'product_name' => $row['product_name'] ?? '',
            'laser_product_id' => $row['laser_product_id'] ?? null,
            'laser_material_name' => $row['laser_material_name'] ?? null
        ]), $items_raw);

        $items = ProductPriceTierController::describe($items);

        send_json_response(true, 'Berhasil mengambil data item', [
            'order' => $order,
            'total' => $total,
            'items' => $items,
            'diskon_per_produk' => $diskon_per_produk,
            'discounts' => (new OrderDiscount($this->koneksi))->getByOrder($order_id, (int)$store_id),
            'note' => $note['note'] ?? ''
        ]);
    }

    public function updateProject() {
        global $store_id;
        date_default_timezone_set('Asia/Jakarta');
        $order_ids = $_POST['order_id'] ?? '';

        if ($order_ids) {
            if (!is_array($order_ids)) {
                $order_ids = explode(',', $order_ids);
            }

            foreach ($order_ids as $order_id) {
                $data = new stdClass();
                $data->id = $order_id;

                $status_terakhir = $this->projectModel->getLastProjectStatusByOrderId($data->id);
                $data->process = $_POST['status'] ?? '';
                $data->status = $status_terakhir;
                $data->user_id = $_POST['user_id'] ?? 0;
                $data->order_id = $order_id;
                $data->date = date('Y-m-d H:i:s');
                $this->projectModel->updateProject($data);
            }
        }
        updateStoreCache($store_id, 'orders');
        send_json_response(true, "Berhasil Update Prosess");
    }

    public function createNoteDetail() {
        $order_id = (int)($_POST['order_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');
        $access = trim($_POST['access'] ?? '');

        if ($order_id && $note !== '') {
            $data = (object)[
                'order_id' => $order_id,
                'note_for' => 'OP'
            ];
            $existing = $this->orderModel->getNoteOrder($data);

            if ($existing) {
                $note_order_id = (int)$existing['note_order_id'];
                $note_session = (int)$existing['session'];
                if ($note_session <= 0 || $access == 'all') {
                    $note_session_set = $note_session + 1;
                    if ($this->orderModel->updateNoteAndSession($note_order_id, $note_session_set, $note)) {
                        send_json_response(true, 'Note berhasil diperbarui', ['value' => $note]);
                    }
                } else {
                    send_json_response(false, 'access', []);
                }
            } else {
                $this->orderModel->createNote($order_id, $note, 'OP');
                send_json_response(true, 'Note berhasil ditambahkan', ['value' => $note]);
            }
        }
    }

    public function updateMaklun() {
        global $store_id;
        $itemId = filter_var($_POST['order_item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $targetStore = filter_var($_POST['store_id'] ?? $_POST['store_id_maklun'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if (!$itemId || !$orderId || $targetStore === false) {
            http_response_code(400);
            send_json_response(false, 'Pilih item, order, dan toko tujuan maklun dengan benar.');
        }

        $item = $this->orderModel->getOrderItem($itemId, $store_id);
        if (!$item || (int)$item['order_id'] !== $orderId) {
            http_response_code(404);
            send_json_response(false, 'Item tidak ditemukan pada order dan toko ini.');
        }
        if ($targetStore === (int)$store_id) {
            $targetStore = 0;
        }
        if ($targetStore && !(new Store($this->koneksi))->getStoreById($targetStore)) {
            http_response_code(404);
            send_json_response(false, 'Toko tujuan maklun tidak tersedia.');
        }

        $data = (object)[
            'store_id' => (int)$store_id,
            'store_id_maklun' => $targetStore,
            'order_item_id' => $itemId,
            'order_id' => $orderId
        ];
        $transaction = false;
        try {
            $this->koneksi->begin_transaction(); $transaction = true;
            $current = $this->orderModel->getOrderItem($itemId, $store_id, true);
            if (!$current || (int)$current['order_id'] !== $orderId || !$this->orderModel->updateMaklun($data)) {
                throw new InvalidArgumentException('Maklun gagal diperbarui. Muat ulang order dan coba lagi.');
            }
            $previous = (int)$current['maklun'];
            $notified = (new NotificationController($this->koneksi))->maklunReceived((int)$store_id, $targetStore, $orderId, $itemId, $previous);
            $this->koneksi->commit(); $transaction = false;
        } catch (Throwable $e) {
            if ($transaction) $this->koneksi->rollback();
            error_log('Maklun assignment: ' . $e->getMessage());
            http_response_code($e instanceof InvalidArgumentException ? 409 : 500);
            send_json_response(false, $e instanceof InvalidArgumentException ? $e->getMessage() : 'Maklun gagal disimpan. Coba lagi.');
        }
        $message = 'Maklun berhasil diperbarui.';
        try {
            foreach (array_unique([(int)$store_id, $previous, $targetStore]) as $store) {
                if ($store < 1) continue;
                $modules = $store === (int)$store_id ? ['orders', 'maklun'] : ['maklun'];
                if ($notified && $store === $targetStore) $modules[] = 'notifications';
                updateStoreCache($store, $modules);
            }
            updateOrderTrigger($store_id, $orderId);
        } catch (Throwable $e) {
            error_log('Maklun assignment cache: ' . $e->getMessage());
            $message = 'Maklun sudah tersimpan, tetapi cache belum diperbarui. Muat ulang data order.';
        }
        send_json_response(true, $message);
    }

    public function updateMaklunProcess() {
        global $store_id;
        $destination = filter_var($store_id ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$destination) {
            http_response_code(403);
            send_json_response(false, 'Pilih toko tujuan maklun terlebih dahulu.');
        }
        $itemId = filter_var($_POST['order_item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $status = is_string($_POST['status'] ?? null) ? trim($_POST['status']) : '';
        if (!$itemId || preg_match('/\A.{1,255}\z/us', $status) !== 1) {
            http_response_code(400);
            send_json_response(false, 'Pilih item dan isi proses maklun, maksimal 255 karakter.');
        }
        if (!$this->orderModel->hasMaklunProcess()) {
            http_response_code(409);
            send_json_response(false, 'Proses maklun belum disiapkan. Jalankan SQL maklun_process.sql terlebih dahulu.');
        }
        $transaction = $saved = false;
        $cacheUpdated = true;
        try {
            $this->koneksi->begin_transaction();
            $transaction = true;
            $item = $this->orderModel->getMaklunItem($itemId, $destination);
            if (!$item) {
                $this->koneksi->rollback();
                $transaction = false;
                http_response_code(404);
                send_json_response(false, 'Item maklun tidak tersedia untuk toko ini. Muat ulang laporan.');
            }
            if (!$this->orderModel->updateMaklunProcess($itemId, $destination, $status)) throw new RuntimeException('Pembaruan proses maklun gagal.');
            $notified = (new NotificationController($this->koneksi))->maklunProcessUpdated((int)$item['store_id'], $destination, (int)$item['order_id'], $itemId, $item['maklun_process'], $status);
            $this->koneksi->commit();
            $transaction = false;
            $saved = true;
            $modules = ['orders', 'maklun'];
            if ($notified) $modules[] = 'notifications';
            updateStoreCache($item['store_id'], $modules);
            updateStoreCache($store_id, 'maklun');
            updateOrderTrigger($item['store_id'], $item['order_id']);
        } catch (Throwable $e) {
            if ($transaction) $this->koneksi->rollback();
            error_log('Maklun process: ' . $e->getMessage());
            if (!$saved) {
                http_response_code(500);
                send_json_response(false, 'Proses maklun gagal disimpan. Coba lagi.');
            }
            $cacheUpdated = false;
        }
        send_json_response(true, $cacheUpdated ? 'Proses maklun berhasil diperbarui.' : 'Proses maklun sudah tersimpan, tetapi cache belum diperbarui. Muat ulang data order.', [
            'order_item_id' => $itemId, 'maklun_process' => $status
        ]);
    }

    public function getHistoryNameAndNomor() {
        global $store_id;
        $data = (object)['name' => $_GET['name'] ?? '', 'store_id' => $store_id];
        if ($data->name != '' && strlen($data->name) < 3) {
            send_json_response(true, 'Nama terlalu pendek.', []);
            return;
        }
        $history = $this->orderModel->getHistoryNameAndNomor($data) ?? [];
        send_json_response(true, 'History retrieved successfully.', $history);
    }

    public function triggerOrderUpdate() {
        global $store_id;
        $order_id = $_POST['order_id'] ?? 0;
        updateStoreCache($store_id, 'products');
        updateStoreCache($store_id, 'orders');
        updateOrderTrigger($store_id, $order_id);
    }

    public function requiredProductStock($product, $quantity, $panjang, $lebar, $kiloan, $isPackage) {
        if ($isPackage && !ProductFinishingPriceController::requiresDimensions($product)) {
            // Ukuran paket LASER A3 memilih harga; pemakaian bahan tetap per pcs.
            return $quantity;
        }
        if (in_array($product['category'] ?? '', ['DTF', 'DTF UV'], true) && $panjang > 0) {
            return $panjang * $quantity;
        }
        if ($panjang > 0 && $lebar > 0) {
            return $panjang * $lebar * $quantity;
        }
        if ($kiloan > 0) {
            return $kiloan * $quantity;
        }

        return $quantity;
    }

    private function requestData() {
        global $store_id;

        $deadline_input = $_POST['deadline'] ?? '';
        $user_id = $_POST['user_id'] ?? 0;
        $system = $_POST['system'] ?? 'OFFLINE';
        if ($system != 'OFFLINE' && $system != 'ONLINE') {
            $system = 'OFFLINE';
        }

        $data = new stdClass();
        $data->order_id = (int)($_POST['order_id'] ?? 0);
        $data->store_id = $store_id;
        $data->user_id = $user_id;
        $data->system = $system;

        if ($data->order_id > 0) {
            $data->nomorator = trim($_POST['nomorator'] ?? '');
        } else {
            $data->nomorator = $this->nomorator($data->store_id, $data->system);
        }

        $data->customer_name = trim($_POST['customer_name'] ?? '');
        $data->nomor = trim($_POST['nomor'] ?? '');
        $data->total = 0;

        $data->deadline = $deadline_input ? date('Y-m-d H:i:s', strtotime($deadline_input)) : null;

        $data->date = trim($_POST['date'] ?? date('Y-m-d H:i:s'));

        return $data;
    }

    private function _prepareItemData($data, $store_id, $previewOnly = false) {
        if (($data['item_type'] ?? '') === 'finishing') return (new FinishingSaleController($this->koneksi))->prepare($store_id, $data);
        $order_id = (int)($data['order_id'] ?? 0);
        $product_id = (int)($data['product_id'] ?? 0);
        $judul = trim($data['judul'] ?? '');
        $size = trim($data['size'] ?? '-');
        $quantity = (int)($data['quantity'] ?? 1);

        if ($quantity < 1) {
            $quantity = 1;
        }

        $panjang = (float)($data['panjang'] ?? 0);
        $lebar = (float)($data['lebar'] ?? 0);
        if ($panjang > 0 && $lebar > 0) {
            $size = "{$panjang}x{$lebar}";
        }

        $product = $this->productModel->getProductById($product_id);
        if (!$product) {
            return ['error' => 'Produk tidak ditemukan', 'status' => 404];
        }
        if ((int)$product['store_id'] !== (int)$store_id) {
            return ['error' => 'Produk bukan milik toko ini', 'status' => 400];
        }

        try {
            $bundle = (new ProductBundleController($this->koneksi))->prepare(
                $store_id,
                $product,
                $data,
                function ($child) use ($store_id) {
                    return $this->_prepareItemData($child, $store_id, true);
                }
            );
            if ($bundle) {
                return $bundle;
            }

            $variant = (new ProductVariantController($this->koneksi))->resolve($store_id, $product, $data);
            if ($variant) {
                $product['price'] = $variant['price'];
            }

            $finishing = trim($data['finishing'] ?? '-');
            (new ProductFinishingController($this->koneksi))->validate($store_id, $product_id, $finishing, (int)($data['order_item_id'] ?? 0));
            $laserVariant = null;
            $isAnekaCetak = strtoupper(trim($product['category'])) === 'ANEKA CETAK' && !ProductPriceTierController::usesTime($product) && !ProductPriceTierController::isWeightMaterial($product);
            if ($isAnekaCetak) {
                $panjang = $lebar = 0;
                $size = ProductLaserConversionController::normalizeSize($data['size'] ?? '') ?: '-';
            }
            if ($isAnekaCetak) {
                $laserVariant = (new ProductLaserConversionController($this->koneksi))->resolve(
                    $store_id, $product_id, $size, $finishing, $data['laser_product_id'] ?? 0
                );
            }

            $package = null;
            if (!$isAnekaCetak) {
                $package = $this->packagePrices->resolve($store_id, $product_id, $finishing, $panjang, $lebar);
            }
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage(), 'status' => 400];
        }
        if ($variant && ($package || $laserVariant)) {
            return ['error' => 'Harga varian tidak digabung dengan harga paket atau konversi print laser.', 'status' => 400];
        }

        $discountValue = moneyInputDecimal(($data['diskon'] ?? '') === '' ? 0 : $data['diskon']);
        if ($discountValue === null) return ['error' => 'Diskon harus berupa angka dengan maksimal 2 angka desimal.', 'status' => 400];
        $diskonInput = (float)$discountValue;
        // Diskon paket dihitung per set; tidak mengubah diskon bahan per meter.
        if ($package || ($laserVariant && $laserVariant['price'] !== null)) {
            $diskon = max(0, $diskonInput);
        } elseif ($previewOnly) {
            $diskon = $diskonInput > 0 ? $diskonInput : $this->orderModel->getDiscount($order_id, $product_id);
        } else {
            $diskon = $this->discount($order_id, $product_id, $diskonInput);
        }

        $waktu = (float)($data['waktu'] ?? 0);
        $kiloan = (float)($data['kiloan'] ?? 0);
        if (ProductPriceTierController::isWeightMaterial($product)) {
            $kiloan = ProductPriceTierController::weightInput($product, $kiloan, $size);
            if ($kiloan > 0) {
                $panjang = $lebar = $waktu = 0;
                $size = "{$kiloan} KG";
            }
        }
        if ($isAnekaCetak) {
            $kiloan = $waktu = 0;
        }
        if ($package) {
            $kiloan = $waktu = 0;
            if (empty($package['requires_size'])) {
                $panjang = $lebar = 0;
                $size = '-';
            }
        }

        $stok_butuh = $this->requiredProductStock($product, $quantity, $panjang, $lebar, $kiloan, (bool)$package);

        if ($package) {
            $fData = [
                'ids' => [(int)$package['finishing_id']],
                'price' => 0,
                'stocks' => !tracksStock(['track_stock' => $package['finishing_track_stock']]) ? [] : [[
                    'finishing_id' => (int)$package['finishing_id'],
                    'qty' => 1
                ]],
            ];
        } else {
            $fData = $this->finishingData($finishing, $panjang, $lebar);
        }
        $finishing_ids = $fData['ids'] ?? [];
        $finishing_price = $fData['price'] ?? 0;
        $finishing_str = count($finishing_ids) ? implode(',', $finishing_ids) : '-';

        $finishing_to_reduce = [];
        if (!empty($fData['stocks'])) {
            foreach ($fData['stocks'] as $f_stock) {
                $finishing_to_reduce[] = [
                    'finishing_id' => $f_stock['finishing_id'],
                    'qty' => (float)$f_stock['qty'] * $quantity
                ];
            }
        }

        $base_unit_price = $product['price'] - $diskon;
        if ($package) {
            $pricing = ProductFinishingPriceController::calculate($package, $quantity, $diskon);
        } else {
            $pricing = $this->calculatePricingDetails(
                $product, $base_unit_price, $finishing_price, $quantity, $panjang, $lebar, $waktu, $kiloan, $size
            );
        }
        if ($laserVariant && $laserVariant['price'] !== null) {
            $unitPrice = max(0, (float)$laserVariant['price'] - $diskon);
            $pricing = (object)['unit' => $unitPrice, 'amount' => $unitPrice * $quantity, 'size' => $laserVariant['size'] ?: '-'];
        }

        $unit = is_array($pricing) ? ($pricing['unit'] ?? 0) : ($pricing->unit ?? 0);
        $amount = is_array($pricing) ? ($pricing['amount'] ?? 0) : ($pricing->amount ?? 0);
        $final_size = is_array($pricing) ? ($pricing['size'] ?? $size) : ($pricing->size ?? $size);

        $item = [
            'success' => true,
            'order_id' => $order_id,
            'product_id' => $product_id,
            'product' => $product,
            'judul' => $judul,
            'size' => $final_size,
            'quantity' => $quantity,
            'product_variant_id' => $variant['id'] ?? null,
            'product_variant_data' => $variant ? json_encode(ProductVariantController::productionData($variant), JSON_THROW_ON_ERROR) : null,
            'variant' => $variant,
            'stok_butuh' => $stok_butuh,
            'finishing_str' => $finishing_str,
            'finishing_to_reduce' => $finishing_to_reduce,
            'product_finishing_price_id' => $package ? (int)$package['id'] : null,
            'is_laser_variant' => $isAnekaCetak,
            'laser_product_id' => $laserVariant ? (int)$laserVariant['laser_product_id'] : null,
            'unit' => $unit,
            'amount' => $amount
        ];
        (new ProductPriceTierController($this->koneksi))->preview($item, $product, $store_id, $data, $diskon, $package || ($laserVariant && $laserVariant['price'] !== null));
        return $item;
    }

    private function reduceItemStock($itemData) {
        if (tracksStock($itemData['product'])) {
            $this->productModel->reduceStock($itemData['stok_butuh'], $itemData['product_id']);
        }
        foreach ($itemData['finishing_to_reduce'] as $finishing) {
            $this->productModel->reduceFinishingStock($finishing['qty'], $finishing['finishing_id']);
        }
    }

    private function finishTierOrder($order) {
        if (!$this->orderTotal($order)) {
            throw new RuntimeException('Gagal memperbarui total nota.');
        }
        $this->paymentStatus($order);
    }

    private function saveTierItem($data, $store_id) {
        (new ProductPriceTierController($this->koneksi))->saveItem(
            $store_id,
            $data,
            function () use ($data, $store_id) {
                return $this->_prepareItemData($data, $store_id);
            },
            function ($order) {
                $this->finishTierOrder($order);
            }
        );
        send_json_response(true, 'Item tersimpan dan perhitungan harga diperbarui.');
    }

}
