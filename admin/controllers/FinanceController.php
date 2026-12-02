<?php
require_once __DIR__ . '/../models/Finance.php';
require_once __DIR__ . '/../functions/helpers.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';
require_once __DIR__ . '/../functions/cacheHelpers.php';

class FinanceController {
    private $financeModel;
    private $authMiddleware;

    public function __construct($koneksi) {
        $this->financeModel = new Finance($koneksi);
        $this->authMiddleware = new AuthMiddleware($koneksi);
    }

    public function createTf() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        require_once __DIR__ . '/../functions/imageHelpers.php';
        global $store_id, $storeName;

        $order_id = $_POST['order_id'] ?? 0;
        $date = date('Y-m-d H:i:s');
        $uploadDir = folder($_ENV['BASE_PATH_UPLOAD'] . '/image/buktitf/', $storeName, $date);
        if (empty($_FILES['picture']['name']) || $_FILES['picture']['error'] !== 0) return;

        $result = compress($_FILES['picture'], $uploadDir);
        if (!$result) {
            send_json_response(false, 'Gagal menyimpan ke database');
            exit;
        }

        $data = (object)[
            'order_id' => $order_id,
            'store_id' => $store_id,
            'pictureName' => $result['file'],
            'date' => $date
        ];
        if (!$this->financeModel->create_tf($data)) {
            send_json_response(false, 'Gagal menyimpan ke database');
            exit;
        }
        updateStoreCache($store_id, 'payments');
        send_json_response(true, 'Pembayaran berhasil');
        exit;
    }

    public function deleteTf() {
        global $store_id, $storeName;

        $transfer_id = (int)$_POST['transfer_id'];
        $transfer = $this->financeModel->getTfById($transfer_id);

        $storeFolder = preg_replace('/[^a-zA-Z0-9_-]/', '_', $storeName ?? 'Toko');
        $pathDynamic = folder($_ENV['BASE_PATH_UPLOAD'] . '/image/buktitf/', $storeName, $transfer['date']) . $transfer['img'];
        $pathFallback = rtrim($_ENV['BASE_PATH_UPLOAD'], '/') . '/image/buktitf/' . $storeFolder . '/' . $transfer['img'];

        $this->financeModel->deleteTf($transfer_id);

        if (file_exists($pathDynamic)) {
            unlink($pathDynamic);
        } elseif (file_exists($pathFallback)) {
            unlink($pathFallback);
        }
        updateStoreCache($store_id, 'payments');
        send_json_response(true, 'Berhasil menghapus transfer', $pathDynamic . '&&&' . $pathFallback);
    }

    public function finance() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        global $store_id, $storeName;
        $start_date = $_GET['start_date'] ?? date('Y-m-d');
        $end_date = $_GET['end_date'] ?? date('Y-m-d');
        $data = $this->financeModel->getFinanceByIntervalDate($store_id, $start_date, $end_date);
        $dataFinance = [];
        foreach ($data as $row) {
            $row['total_omset'] = $row['omset_offline'] + $row['omset_online'];
            $row['cash_masuk']  = ($row['omset_offline'] + $row['omset_online']) - $row['transfer'];
            $dataFinance[] = $row;
        }

        $dataPengeluaran = $this->financeModel->getExpenditureByIntervalDate($store_id, $start_date, $end_date);

        foreach ($dataPengeluaran as $key => $data) {
            $url = folder($_ENV['BASE_URL_UPLOAD'] . '/image/bukti/', $storeName, $data['date']);
            if ($data['img']) {
                $dataPengeluaran[$key]['img_link'] = $url . $data['img'];
            } else {
                $dataPengeluaran[$key]['img_link'] = '';
            }
        }

        $dataPemasukan = $this->financeModel->getIncomeByIntervalDate($store_id, $start_date, $end_date);
        return [
            'finance' => $dataFinance,
            'expenditure' => $dataPengeluaran,
            'income' => $dataPemasukan
        ];
    }

    public function refreshFinance($store_id, $date) {
        try {
            $start = $date . ' 00:00:00';
            $end = $date . ' 23:59:59';
            // Pembayaran lama bisa memuat order lintas toko; toko dipilah lewat ordersLookup.
            $payments = $this->financeModel->getPaymentsForFinance($start, $end);
            $allOrderIds = [];
            foreach ($payments as $payment) {
                foreach (explode(',', $payment['order_id']) as $id) {
                    $id = trim($id);
                    if ($id !== '') $allOrderIds[$id] = (int)$id;
                }
            }

            $ordersLookup = [];
            foreach ($this->financeModel->getOrderSystemsByIds($store_id, $allOrderIds) as $order) {
                $ordersLookup[$order['order_id']] = $order['system'];
            }

            $omset_offline = $omset_online = $cash = $transfer = 0;
            foreach ($payments as $payment) {
                $ids = explode(',', $payment['order_id']);
                $countIds = count($ids);
                $perOrder = $payment['nominal'] / max($countIds, 1);

                foreach ($ids as $vid) {
                    $vid = trim($vid);
                    if (isset($ordersLookup[$vid])) {
                        if ($ordersLookup[$vid] === 'OFFLINE') {
                            $omset_offline += $perOrder;
                        } else {
                            $omset_online += $perOrder;
                        }
                        if ($payment['payment_method'] === 'CASH') {
                            $cash += $perOrder;
                        } else {
                            $transfer += $perOrder;
                        }
                    }
                }
            }

            $prevDate = date('Y-m-d', strtotime($date . ' -1 day'));
            $saldoPrev = $this->financeModel->getFinanceBalanceByDate($store_id, $prevDate);
            $infoSaldo = 'INPUT SALDO OTOMATIS ' . $date;
            $this->financeModel->saveAutomaticIncome($store_id, $infoSaldo, $saldoPrev, $date);

            $pemasukan_lain = $this->financeModel->getOtherIncomeTotal($store_id, $date);
            $pengeluaran = $this->financeModel->getExpenditureTotal($store_id, $date);
            $saldo = $saldoPrev + $cash + $pemasukan_lain - $pengeluaran;
            $this->financeModel->saveDailyFinance((object)[
                'store_id' => $store_id,
                'omset_offline' => $omset_offline,
                'omset_online' => $omset_online,
                'saldo' => $saldo,
                'transfer' => $transfer,
                'expenditure' => $pengeluaran,
                'date' => $date
            ]);
            return json_encode(['success' => true]);
        } catch (Exception $e) {
            return json_encode([
                'success' => false,
                'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()
            ]);
        }
    }

    private function getDatesFromRange($start, $end) {
        $dates = [];
        $current = strtotime($start);
        $end = strtotime($end);
        while ($current <= $end) {
            $dates[] = date('Y-m-d', $current);
            $current = strtotime('+1 day', $current);
        }
        return $dates;
    }

    public function syncFinanceInterval() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        global $store_id;
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];

        $dates = $this->getDatesFromRange($start_date, $end_date);
        foreach ($dates as $date) {
            $this->refreshFinance($store_id, $date);
        }
        updateStoreCache($store_id, 'finance');
        updateStoreCache($store_id, 'payments');
        send_json_response(true, 'Sinkron Berhasil');
    }

    private function requestNominal() {
        $nominal = moneyInputDecimal($_POST['nominal'] ?? 0);
        if ($nominal === null) {
            send_json_response(false, 'Nominal harus berupa angka dengan maksimal 2 angka desimal.');
            exit;
        }
        return $nominal;
    }

    public function createExpenditure() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        global $store_id, $storeName;

        $info = strtoupper(trim($_POST['information']));
        $nominal = $this->requestNominal();
        $expenditure_category_id = $_POST['expenditure_category_id'] ?? 0;
        $date = trim($_POST['date']);

        $uploadDir = folder($_ENV['BASE_PATH_UPLOAD'] . '/image/bukti/', $storeName, $date);

        $pictureName = '';

        if (!empty($_FILES['picture']['name'])) {
            if ($_FILES['picture']['error'] !== UPLOAD_ERR_OK) {
                send_json_response(false, 'Gagal mengupload gambar. Silakan pilih file yang valid.');
                exit;
            }

            if ($_FILES['picture']['size'] > 2 * 1024 * 1024) {
                send_json_response(false, 'Ukuran gambar maksimal 2 MB.');
                exit;
            }

            require_once __DIR__ . '/../functions/imageHelpers.php';
            $file = compress($_FILES['picture'], $uploadDir);

            if (!$file || !($file['success'] ?? false)) {
                $errorMessage = $file['error'] ?? 'Gagal mengompres gambar.';
                send_json_response(false, $errorMessage);
                exit;
            }

            $pictureName = $file['file'] ?? '';
        }

        $data = (object)[
            'store_id' => $store_id,
            'information' => $info,
            'nominal' => $nominal,
            'img' => $pictureName,
            'date' => $date,
            'expenditure_category_id' => $expenditure_category_id
        ];
        $this->financeModel->createExpenditure($data);

        $this->refreshFinance($store_id, $date);
        updateStoreCache($store_id, 'finance');
        updateStoreCache($store_id, 'payments');
        send_json_response(true, 'Berhasil Menambahkan Pengeluaran');
    }

    public function createIncome() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        global $store_id;
        $info = strtoupper(trim($_POST['information']));
        $nominal = $this->requestNominal();
        $date = trim($_POST['date']);

        $data = (object)[
            'store_id' => $store_id,
            'information' => $info,
            'nominal' => $nominal,
            'date' => $date
        ];

        $this->financeModel->createIncome($data);

        $this->refreshFinance($store_id, $date);
        updateStoreCache($store_id, 'finance');
        updateStoreCache($store_id, 'payments');
        send_json_response(true, 'Berhasil Menambahkan Pemasukan');
    }

    public function expenditureCategories() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        $data = $this->financeModel->getExpenditureCategories();
        send_json_response(true, 'Sukses Mengambil data', $data);
    }
}
