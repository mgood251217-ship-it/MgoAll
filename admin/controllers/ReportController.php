<?php
require_once __DIR__ . '/../functions/productStock.php';
require_once __DIR__ . '/ProductPriceTierController.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Finance.php';
require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';
require_once __DIR__ . '/../functions/helpers.php';

class ReportController {
    private $reportModel;
    private $orderModel;
    private $userModel;
    private $productModel;
    private $financeModel;
    private $authMiddleware;

    public function __construct($koneksi) {
        $this->reportModel = new Report($koneksi);
        $this->orderModel = new Order($koneksi);
        $this->userModel = new User($koneksi);
        $this->productModel = new Product($koneksi);
        $this->financeModel = new Finance($koneksi);
        $this->authMiddleware = new AuthMiddleware($koneksi);
    }

    public function index() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];

        global $store_id;

        $startMonth  = date('Y-m-01 00:00:00');
        $endMonth    = date('Y-m-t 23:59:59');
        $today       = date('Y-m-d');

        $total_qty_all_products = $max_qty = $topSalesOmset = 0;
        $top_product_name = $topSalesName = '-';

        $digunakan_short = [];
        $tidak_short = [];

        $row = $this->reportModel->getPaymentSummary($store_id, $today, $startMonth, $endMonth) ?? [];

        $jumlahPaymentHarian = (int)($row['jml_harian'] ?? 0);
        $pendapatanHarian = (float)($row['nom_harian'] ?? 0);
        $jumlahPaymentBulanan = (int)($row['jml_bulanan'] ?? 0);
        $pendapatanBulanan = (float)($row['nom_bulanan'] ?? 0);
        $cashTotal = (float)($row['cash_total'] ?? 0);
        $tfTotal = (float)($row['tf_total'] ?? 0);

        $product_ids = [];
        $rows = $this->reportModel->getProductSales($store_id, $startMonth, $endMonth);

        foreach ($rows as $row) {
            $pid = (int)$row['product_id'];
            $prod_name = $row['name'];
            $qty = (int)$row['total_qty'];
            $omset = (float)$row['total_omset'];

            $product_ids[] = $pid;

            if (count($digunakan_short) < 3) {
                $digunakan_short[] = $prod_name;
            }

            $total_qty_all_products += $qty;

            if ($qty > $max_qty) {
                $max_qty = $qty;
                $top_product_name = $prod_name;
            }

            if ($omset > $topSalesOmset) {
                $topSalesOmset = $omset;
                $topSalesName = $prod_name;
            }
        }

        $rows = $this->reportModel->getUnusedProducts($store_id, $product_ids);

        foreach ($rows as $row) {
            $tidak_short[] = $row['name'];
        }

        $debt = $this->reportModel->getDebtSummary($store_id);
        $jumlah_pelanggan_belum_bayar = (int)$debt['count'];
        $total_hutang = (float)$debt['amount'];

        $row = $this->reportModel->getLatestFinance($store_id) ?? [];

        $omset_offline = (float)($row['omset_offline'] ?? 0);
        $omset_online = (float)($row['omset_online'] ?? 0);

        $row = $this->reportModel->getTopPickupUser($store_id, $startMonth, $endMonth) ?? [];

        $topUserName = $row['name'] ?? '-';

        $row = $this->reportModel->getTopOrderUser($store_id, $startMonth, $endMonth) ?? [];

        $topKonsumenName = $row['name'] ?? '-';

        return [
            'cashTotal' => $cashTotal,
            'tfTotal' => $tfTotal,
            'jumlahPembayaranHarian' => $jumlahPaymentHarian,
            'jumlahPembayaranBulanan' => $jumlahPaymentBulanan,
            'omsetHarian' => $pendapatanHarian,
            'omsetBulanan' => $pendapatanBulanan,
            'productSold' => $total_qty_all_products,
            'piutang' => $jumlah_pelanggan_belum_bayar,
            'totalHutang' => $total_hutang,
            'omsetOffline' => $omset_offline,
            'omsetOnline' => $omset_online,
            'topProductName' => $top_product_name,
            'topProductQty' => $max_qty,
            'topSalesName' => $topSalesName,
            'topSalesOmset' => $topSalesOmset,
            'topUserName' => $topUserName,
            'topCustomerName' => $topKonsumenName,
            'usedItem' => $digunakan_short,
            'unusedItem' => $tidak_short
        ];
    }

    public function allDetailOrderByIntervalDate() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];

        global $store_id;
        $start_date = ($_GET['start_date'] ?? date('Y-m-d')) . ' 00:00:00';
        $end_date = ($_GET['end_date'] ?? date('Y-m-d')) . ' 23:59:59';
        $items = $this->orderModel->getDetailedOrderByIntervalDate($store_id, $start_date, $end_date);

        $transaksi_konsumen = [];
        $transaksi_item = [];

        foreach ($items as $item) {
            $customer = !empty($item['customer_name']) ? $item['customer_name'] : 'Tanpa Nama';
            $transaksi_konsumen[$customer][] = $item;

            $nama_item = !empty($item['judul']) ? $item['judul'] : 'Item Tidak Diketahui';
            $transaksi_item[$nama_item][] = $item;
        }

        return [
            'transaksi_konsumen' => $transaksi_konsumen,
            'transaksi_item' => $transaksi_item
        ];
    }

    public function piutang() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        global $store_id;
        $total_hutang = 0;

        $dataPiutang = $this->reportModel->getReceivables($store_id);

        foreach ($dataPiutang as $row) {
            $total_hutang += $row['hutang'];
        }
        return [
            'data' => $dataPiutang,
            'total' => $total_hutang
        ];
    }

    public function transactionsCapture($custom_start = null, $custom_end = null) {
        if (!$this->authMiddleware->isAdminOrManager()) return [];

        global $store_id;

        $base_start = $custom_start ?? $_GET['start_date'] ?? date('Y-m-d');
        $base_end = $custom_end ?? $_GET['end_date'] ?? date('Y-m-d');

        $start_date = $base_start . ' 00:00:00';
        $end_date = $base_end . ' 23:59:59';

        $rawPayments = $this->reportModel->getPaymentsByIntervalDate($store_id, $start_date, $end_date);

        if (empty($rawPayments)) {
            return [
                'harian'    => ['data' => [], 'total_tf' => 0, 'total_cash' => 0, 'grand_total' => 0],
                'pelunasan' => ['data' => [], 'total_tf' => 0, 'total_cash' => 0, 'grand_total' => 0],
                'rekap'     => ['data_per_tanggal' => [], 'total_bulan' => 0, 'total_bulan_tf' => 0, 'total_bulan_cash' => 0, 'total_transaksi_all' => 0]
            ];
        }

        $orderIds = array_unique(array_column($rawPayments, 'order_id'));
        $dpResult = $this->reportModel->getFirstPayments($orderIds);

        $dpData = [];
        foreach ($dpResult as $d) {
            $dpData[$d['order_id']] = $d;
        }

        $dataHarian     = [];
        $harian_tf      = 0;
        $harian_cash    = 0;
        $harian_total   = 0;

        $dataPelunasan  = [];
        $pelunasan_tf   = 0;
        $pelunasan_cash = 0;

        $rekapPerTanggal = [];
        $uniqueOrdersPerDay = [];
        $total_rekap_tf = 0;
        $total_rekap_cash = 0;
        $total_rekap_nominal = 0;
        $total_rekap_transaksi = 0;

        foreach ($rawPayments as $row) {
            $oid    = $row['order_id'];
            $status = strtoupper($row['status']);
            $pCount = isset($dpData[$oid]) ? $dpData[$oid]['total_frekuensi_bayar'] : 1;

            $tanggal_bayar = date('Y-m-d', strtotime($row['payment_date']));
            $tanggal_order = date('Y-m-d', strtotime($row['order_date']));
            $nominal = (float)$row['nominal'];
            $method = strtoupper(trim($row['payment_method']));

            if (!isset($rekapPerTanggal[$tanggal_bayar])) {
                $rekapPerTanggal[$tanggal_bayar] = [
                    'tanggal' => $tanggal_bayar,
                    'total_nominal' => 0,
                    'jumlah_order' => 0,
                    'jumlah_transaksi' => 0,
                    'CASH' => 0,
                    'TF' => 0
                ];
            }

            $rekapPerTanggal[$tanggal_bayar]['total_nominal'] += $nominal;
            $rekapPerTanggal[$tanggal_bayar]['jumlah_transaksi'] += 1;
            $uniqueOrdersPerDay[$tanggal_bayar][$oid] = true;

            if (in_array($method, ['TF', 'TRANSFER'])) {
                $rekapPerTanggal[$tanggal_bayar]['TF'] += $nominal;
                $total_rekap_tf += $nominal;
            } else {
                $rekapPerTanggal[$tanggal_bayar]['CASH'] += $nominal;
                $total_rekap_cash += $nominal;
            }
            $total_rekap_nominal += $nominal;
            $total_rekap_transaksi += 1;

            if ($status === 'LUNAS' && $pCount > 1) {
                $statusLabel = 'PELUNASAN';
            } elseif ($status === 'DP') {
                $statusLabel = 'BAYAR DP';
            } elseif ($tanggal_bayar > $tanggal_order) {
                $statusLabel = 'PELUNASAN';
            } else {
                $statusLabel = 'LUNAS';
            }

            $row['status_label'] = $statusLabel;

            if ($method === 'TF' || $method === 'TRANSFER') {
                $harian_tf += $nominal;
            } else {
                $harian_cash += $nominal;
            }

            $harian_total += $nominal;
            $dataHarian[]  = $row;

            if ($statusLabel === 'PELUNASAN') {
                $dp = $dpData[$oid] ?? null;
                $punyaDp = ($dp && $pCount > 1);

                $row['dp_nominal'] = $punyaDp ? $dp['dp_nominal'] : 0;
                $row['dp_method']  = $punyaDp ? $dp['dp_method']  : '-';
                $row['dp_date']    = $punyaDp ? $dp['dp_date']    : '-';

                if ($method === 'TF' || $method === 'TRANSFER') {
                    $pelunasan_tf += $nominal;
                } else {
                    $pelunasan_cash += $nominal;
                }

                $dataPelunasan[] = $row;
            }
        }

        $rekapValues = [];
        foreach ($rekapPerTanggal as $tgl => $data) {
            $data['jumlah_order'] = count($uniqueOrdersPerDay[$tgl]);
            $rekapValues[] = $data;
        }

        return [
            'harian' => [
                'data'        => $dataHarian,
                'total_tf'    => $harian_tf,
                'total_cash'  => $harian_cash,
                'grand_total' => $harian_total
            ],
            'pelunasan' => [
                'data'        => $dataPelunasan,
                'total_tf'    => $pelunasan_tf,
                'total_cash'  => $pelunasan_cash,
                'grand_total' => ($pelunasan_tf + $pelunasan_cash)
            ],
            'rekap' => [
                'data_per_tanggal'    => $rekapValues,
                'total_bulan'         => $total_rekap_nominal,
                'total_bulan_tf'      => $total_rekap_tf,
                'total_bulan_cash'    => $total_rekap_cash,
                'total_transaksi_all' => $total_rekap_transaksi
            ]
        ];
    }

    public function orderAnalysis() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];

        global $store_id;

        $data_tanggal = [];
        $data_jumlah = [];
        $data_total = [];
        $data_bulan_365 = [];
        $data_jumlah_365 = [];
        $data_total_365 = [];

        $rows30 = $this->reportModel->getOrderChart30($store_id);

        foreach ($rows30 as $row) {
            $data_tanggal[] = $row['tanggal'];
            $data_jumlah[] = (int)$row['jumlah_order'];
            $data_total[] = (float)$row['total_order'];
        }

        $rows365 = $this->reportModel->getPaymentChart365($store_id);

        foreach ($rows365 as $row) {
            $data_bulan_365[] = $row['bulan'];
            $data_jumlah_365[] = (int)$row['jumlah_order'];
            $data_total_365[] = (float)$row['total_order'];
        }

        $summaryRow = $this->reportModel->getPaymentTotals($store_id);

        $total30 = (float)($summaryRow['total30'] ?? 0);
        $total_today = (float)($summaryRow['total_today'] ?? 0);

        $topRow = $this->reportModel->getTopCustomer($store_id);

        return [
            'chart_30' => [
                'tanggal' => $data_tanggal,
                'jumlah' => $data_jumlah,
                'total' => $data_total
            ],
            'chart_365' => [
                'bulan' => $data_bulan_365,
                'jumlah' => $data_jumlah_365,
                'total' => $data_total_365
            ],
            'summary' => [
                'total_30' => $total30,
                'total_today' => $total_today,
                'top_customer' => $topRow['customer_name'] ?? '-',
                'top_total' => (float)($topRow['total'] ?? 0)
            ]
        ];
    }

    public function transactionsDetail() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];

        global $store_id, $storeName;

        $search = $_GET['search'] ?? '';
        $start_date = ($_GET['start_date'] ?? date('Y-m-d')) . ' 00:00:00';
        $end_date = ($_GET['end_date'] ?? date('Y-m-d')) . ' 23:59:59';

        $orders = $this->reportModel->getTransactionOrders($store_id, $start_date, $end_date, $search);

        $itemsByOrder = [];
        $paymentsByOrder = [];
        $transfersByOrder = [];
        $notesByOrder = [];

        $orderIds = array_column($orders, 'order_id');

        if (!empty($orderIds)) {

            $items = $this->reportModel->getTransactionItems($orderIds);

            foreach ($items as $item) {
                $itemsByOrder[$item['order_id']][] = $item;
            }

            $payments = $this->reportModel->getOrderPayments($orderIds);

            foreach ($payments as $payment) {
                $paymentsByOrder[$payment['order_id']][] = $payment;
            }

            $transfers = $this->reportModel->getOrderTransfers($orderIds);

            foreach ($transfers as $transfer) {
                $storeFolder = preg_replace('/[^a-zA-Z0-9_-]/', '_', $storeName ?? 'Toko');
                $urlDynamic = folder($_ENV['BASE_URL_UPLOAD'] . '/image/buktitf/', $storeName, $transfer['date']) . $transfer['img'];
                $urlFallback = $_ENV['BASE_URL_UPLOAD'] . '/image/buktitf/' . $storeFolder . '/' . $transfer['img'];

                $pathDynamic = folder($_ENV['BASE_PATH_UPLOAD'] . '/image/buktitf/', $storeName, $transfer['date']) . $transfer['img'];
                $pathFallback = rtrim($_ENV['BASE_PATH_UPLOAD'], '/') . '/image/buktitf/' . $storeFolder . '/' . $transfer['img'];

                if (file_exists($pathDynamic)) {
                    $transfer['img_link'] = $urlDynamic;
                } elseif (file_exists($pathFallback)) {
                    $transfer['img_link'] = $urlFallback;
                } else {
                    $transfer['img_link'] = $_ENV['BASE_URL_UPLOAD'] . '/image/buktitf/errortf.png';
                }

                $transfersByOrder[$transfer['order_id']][] = $transfer;
            }

            $notes = $this->reportModel->getOrderNotes($orderIds);

            foreach ($notes as $note) {
                $notesByOrder[$note['order_id']] = $note['note'];
            }
        }

        return [
            'orders' => $orders,
            'itemsByOrder' => $itemsByOrder,
            'paymentsByOrder' => $paymentsByOrder,
            'transfersByOrder' => $transfersByOrder,
            'notesByOrder' => $notesByOrder
        ];
    }

    public function omsetItem() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];

        global $store_id;
        $start_date = ($_GET['start_date'] ?? date('Y-m-d')) . ' 00:00:00';
        $end_date = ($_GET['end_date'] ?? date('Y-m-d')) . ' 23:59:59';

        return $this->financeModel->getOmsetItemByIntervalDate($store_id, $start_date, $end_date);
    }

    public function productUsed() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];

        global $store_id;
        $start_date = ($_GET['start_date'] ?? date('Y-m-d')) . ' 00:00:00';
        $end_date = ($_GET['end_date'] ?? date('Y-m-d')) . ' 23:59:59';

        return $this->productModel->getMaterialUsageByIntervalDate($store_id, $start_date, $end_date);
    }

    public function statistics() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];

        global $store_id;

        $start_date = ($_GET['start_date'] ?? date('Y-m-d')) . ' 00:00:00';
        $end_date = ($_GET['end_date'] ?? date('Y-m-d')) . ' 23:59:59';
        $users = $this->userModel->getUsersInitial($store_id);

        $receiverCounts = [];
        $pickupCounts   = [];
        $settingCounts  = [];
        $omsetPerUser   = [];

        $resOrders = $this->reportModel->getReceiverCounts($store_id, $start_date, $end_date);
        foreach ($resOrders as $row) {
            if (isset($users[$row['user_id']])) {
                $receiverCounts[$row['user_id']] = (int)$row['total'];
            }
        }

        $resHitung = $this->reportModel->getPickupCounts($store_id, $start_date, $end_date);
        foreach ($resHitung as $row) {
            if (isset($users[$row['user_id']])) {
                $pickupCounts[$row['user_id']] = (int)$row['total'];
            }
        }

        $resSetting = $this->reportModel->getSettingCounts($store_id, $start_date, $end_date);

        foreach ($resSetting as $row) {
            if (isset($users[$row['user_id']])) {
                $settingCounts[$row['user_id']] = (int)$row['total'];
            }
        }

        $result = $this->reportModel->getUserPayments($store_id, $start_date, $end_date);

        foreach ($result as $row) {
            $jumlahOrder = substr_count($row['order_id'], ',') + 1;
            $nominal = $row['nominal'] / $jumlahOrder;
            if (!isset($omsetPerUser[$row['user_id']])) {
                $omsetPerUser[$row['user_id']] = 0;
            }
            $omsetPerUser[$row['user_id']] += $nominal;
        }
        return [
            'users' => $users,
            'receiverCounts' => $receiverCounts,
            'pickupCounts' => $pickupCounts,
            'settingCounts' => $settingCounts,
            'omsetPerUser' => $omsetPerUser
        ];
    }

    public function orderArchive() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        global $store_id;

        $start_date = ($_GET['start_date'] ?? date('Y-m-d')) . ' 00:00:00';
        $end_date = ($_GET['end_date'] ?? date('Y-m-d')) . ' 23:59:59';

        $archive = $this->orderModel->getOrderArchive($store_id, $start_date, $end_date);

        $result = [];

        foreach ($archive as $row) {
            $orderId = $row['order_id'] ?? '';
            if (!isset($result[$orderId])) {
                $result[$orderId] = $row;
                $result[$orderId]['items'] = [];
            }

            if ($row['deleted_order_item_id'] !== null) {
                $result[$orderId]['items'][] = [
                    'deleted_order_item_id' => $row['deleted_order_item_id'],
                    'order_item_id'         => $row['order_item_id'],
                    'product_id'            => $row['product_id'],
                    'judul'                 => $row['judul'],
                    'finishing'             => $row['finishing'],
                    'finishing_names'       => $row['finishing_names'],
                    'size'                  => $row['size'],
                    'quantity'              => $row['quantity'],
                    'unit'                  => $row['unit'],
                    'amount'                => $row['amount']
                ];
            }

            unset(
                $result[$orderId]['deleted_order_item_id'],
                $result[$orderId]['order_item_id'],
                $result[$orderId]['product_id'],
                $result[$orderId]['judul'],
                $result[$orderId]['finishing'],
                $result[$orderId]['finishing_names'],
                $result[$orderId]['size'],
                $result[$orderId]['quantity'],
                $result[$orderId]['unit'],
                $result[$orderId]['amount']
            );
        }

        return $result;
    }

    public function maklun() {
        global $store_id;

        $start_date = ($_GET['start_date'] ?? date('Y-m-d')) . ' 00:00:00';
        $end_date = ($_GET['end_date'] ?? date('Y-m-d')) . ' 23:59:59';

        $dataMaklunMasuk = $this->reportModel->getMaklunIn($store_id, $start_date, $end_date);

        $dataMaklunKeluar = $this->reportModel->getMaklunOut($store_id, $start_date, $end_date);

        $all_finishing_ids = [];
        foreach (array_merge($dataMaklunMasuk, $dataMaklunKeluar) as $row) {
            if (!empty($row['finishing']) && $row['finishing'] !== '-') {
                $ids = explode(',', $row['finishing']);
                foreach ($ids as $id) {
                    $clean_id = trim($id);
                    if (ctype_digit($clean_id)) {
                        $all_finishing_ids[$clean_id] = true;
                    }
                }
            }
        }

        $finishing_names_map = [];
        $finishing_prices_map = [];

        if (!empty($all_finishing_ids)) {
            $ids_array = array_keys($all_finishing_ids);
            foreach ($this->reportModel->getMaklunFinishingNames($ids_array) as $finishing) {
                $finishing_names_map[$finishing['finishing_id']] = $finishing['name'];
            }
            foreach ($this->reportModel->getMaklunFinishingPrices($ids_array) as $finishing) {
                $finishing_prices_map[$finishing['finishing_id']] = $finishing;
            }
        }

        $this->processMaklunData($dataMaklunMasuk, $finishing_names_map, $finishing_prices_map);
        $this->processMaklunData($dataMaklunKeluar, $finishing_names_map, $finishing_prices_map);

        return [
            'maklunIn' => $dataMaklunMasuk,
            'maklunOut' => $dataMaklunKeluar
        ];
    }

    private function maklunFinishingPrice($finishing, $size) {
        $price = (float)$finishing['reasonable_price'];
        $unit = productUnitType($finishing);
        if (in_array($unit, ['PCS', '~'], true)) {
            return $price;
        }
        if (finishingUsesLegacyLength($finishing, $size)) {
            return $price * (float)$size;
        }
        if (in_array($unit, ['M2', 'CM2'], true) && preg_match('/^([\d.]+)[xX]([\d.]+)$/', $size, $match)) {
            return $price * (float)$match[1] * (float)$match[2];
        }
        return 0;
    }

    private function processMaklunData(&$dataArray, $finishing_names_map, $finishing_prices_map) {
        $extraCharge = ['XL' => 10000, '2XL' => 20000, '3XL' => 30000, '4XL' => 40000, '5XL' => 50000];
        foreach ($dataArray as &$row) {
            $row['variant'] = null;
            if (!empty($row['product_variant_id'])) {
                $id = (int)$row['product_variant_id'];
                $options = json_decode($row['variant_options_json'] ?? '', true);
                $label = is_array($options) && $options && !array_filter($options, function ($value) { return !is_scalar($value); })
                    ? implode(' / ', array_values($options)) : 'Varian tidak tersedia (#' . $id . ')';
                $row['variant'] = ['id' => $id, 'label' => $label];
            }
            unset($row['variant_options_json']);
            $isFinishing = $row['product_id'] === null;
            $finishing_price = 0;
            $f_names = [];

            if (!empty($row['finishing']) && $row['finishing'] !== '-') {
                $ids = explode(',', $row['finishing']);
                foreach ($ids as $id) {
                    $clean_id = trim($id);
                    if (isset($finishing_names_map[$clean_id])) {
                        $f_names[] = $finishing_names_map[$clean_id];
                    }
                    if (isset($finishing_prices_map[$clean_id])) {
                        $finishing = $finishing_prices_map[$clean_id];
                        $finishing_price += $isFinishing
                            ? $this->maklunFinishingPrice($finishing, $row['size'] ?? '')
                            : (float)$finishing['reasonable_price'];
                    }
                }
            }
            $row['finishing_names'] = !empty($f_names) ? implode(', ', $f_names) : '-';

            $hargaSatuan = $isFinishing ? $finishing_price : 0;
            if (!empty($row['product_id']) && $row['product_id'] != 0) {
                $unit_type = productUnitType($row);
                $type = $row['category'] ?? '';
                $product_name = $row['product_name'] ?? '';
                $reasonable_price = (float)($row['reasonable_price'] ?? 0);
                $size = $row['size'] ?? '';

                $base_price_plus_finishing = $reasonable_price + $finishing_price;

                if ($unit_type === 'MENIT') {
                    $hargaSatuan = $base_price_plus_finishing * ProductPriceTierController::timeFromSize($size);
                } elseif ($unit_type === 'KG') {
                    $hargaSatuan = $base_price_plus_finishing * ProductPriceTierController::weightFromSize($size);
                } elseif (in_array($unit_type, ['M2', 'CM2'], true)) {
                    if (preg_match('/^([\d.]+)[xX]([\d.]+)$/', $size, $match)) {
                        $p = floatval($match[1]);
                        $l = floatval($match[2]);
                        if ($unit_type === 'M2' && in_array($type, ['DTF', 'DTF UV'], true)) {
                            $hargaSatuan = $p * $base_price_plus_finishing;
                        } else {
                            $hargaSatuan = $p * $l * $base_price_plus_finishing;
                        }
                    }
                } elseif ($unit_type === 'PCS') {
                    $hargaSatuan = $base_price_plus_finishing;

                    if (in_array($type, ['TEKSTIL', 'PAKAIAN', 'JERSEY'], true)) {
                        $hargaSatuan += $extraCharge[$size] ?? 0;
                    } elseif ($type === 'SUBLIM' && str_contains((string)$product_name, 'BAHAN')) {
                        $kata = explode(" ", $size);
                        if (isset($kata[0]) && is_numeric($kata[0])) {
                            $hargaSatuan *= (float)$kata[0];
                        }
                    }
                } elseif ($product_name === 'POTONG AKRILIK') {
                    $hargaSatuan = $base_price_plus_finishing;
                    $kata = explode(" ", $size);
                    if (isset($kata[0]) && is_numeric($kata[0])) {
                        $hargaSatuan *= (float)$kata[0];
                    }
                }
            }

            $row['harga_satuan_calc'] = $hargaSatuan;
            $row['jumlah_harga_calc'] = $hargaSatuan * (float)($row['quantity'] ?? 0);
        }
    }
}
