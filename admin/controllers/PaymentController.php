<?php
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/Project.php';
require_once __DIR__ . '/../controllers/FinanceController.php';
require_once __DIR__ . '/../functions/helpers.php';
require_once __DIR__ . '/../functions/cacheHelpers.php';

class PaymentController {
    private $paymentModel;
    private $orderModel;
    private $projectModel;
    private $financeController;

    public function __construct($koneksi) {
        $this->paymentModel = new Payment($koneksi);
        $this->orderModel = new Order($koneksi);
        $this->projectModel = new Project($koneksi);
        $this->financeController = new FinanceController($koneksi);
    }

    public function create() {
        global $store_id;
        $isLunas = isset($_POST['lunas_method']);
        $order_id = $_POST['order_id'] ?? '';

        if (empty($order_id)) {
            send_json_response(false, 'Order tidak ditemukan');
            exit;
        }

        $total = $this->orderModel->getOneValue($order_id, 'total');
        $paid = $this->paymentModel->getPaidByOrderId($order_id);

        $totalCents = moneyCents($total);
        $paidCents = moneyCents($paid);
        if ($totalCents === null || $paidCents === null) {
            send_json_response(false, 'Nilai tagihan atau pembayaran tidak valid.');
            exit;
        }
        $nominalCents = $isLunas ? $totalCents - $paidCents : paymentInputCents($_POST['nominal'] ?? 0);

        if ($nominalCents === null || $nominalCents <= 0 || $nominalCents > 999999999999999) {
            send_json_response(false, $isLunas ? 'Sudah Lunas' : 'Nominal Invalid');
            exit;
        }

        $totalPaidCents = $paidCents + $nominalCents;
        $isLunasStatus = $totalPaidCents >= $totalCents;

        $data = (object)[
            'order_id' => $order_id,
            'store_id' => $store_id,
            'nominal' => moneyDecimal($nominalCents),
            'payment_method' => $isLunas ? $_POST['lunas_method'] : ($_POST['payment_method'] ?? ''),
            'status' => $isLunasStatus ? 'LUNAS' : 'DP',
            'date' => date('Y-m-d H:i:s')
        ];

        if (!$this->paymentModel->createPayment($data)) {
            send_json_response(false, 'Pembayaran gagal disimpan.');
            exit;
        }
        $this->financeController->refreshFinance($store_id, date('Y-m-d'));

        $keteranganBaru = $this->updateOrderProcess($data);
        $totalBayar = $this->paymentLabel($data, $totalCents, $totalPaidCents);

        updateStoreCache($store_id, 'orders');
        updateStoreCache($store_id, 'payments');
        updateStoreCache($store_id, 'finance');
        updateOrderTrigger($store_id, $order_id);
        send_json_response(true, 'Pembayaran berhasil', [
            'status' => $data->status,
            'bayar' => $totalBayar,
            'keterangan' => $keteranganBaru,
            'isLunas' => $isLunasStatus,
            'payment' => [
                'payment_id' => $data->payment_id,
                'order_id' => (int)$data->order_id,
                'nominal' => $data->nominal,
                'payment_method' => $data->payment_method,
                'status' => $data->status,
                'date' => $data->date
            ],
        ]);
    }

    public function orderPayment() {
        $order_id = $_GET['order_id'] ?? 0;
        $total = $this->orderModel->getOneValue($order_id, 'total');
        $payments = $this->paymentModel->getPaymentByOrderId($order_id);
        $paid = $this->paymentModel->getPaidByOrderId($order_id);

        $totalCents = moneyCents($total);
        $paidCents = moneyCents($paid);

        return [
            'payments' => $payments,
            'paid' => $paid,
            'is_lunas' => $totalCents > 0 && $paidCents >= $totalCents
        ];
    }

    private function updateOrderProcess($data) {
        $lastProcess = $this->projectModel->getLastProjectProcessByOrderId($data->order_id);
        $data->process = ($lastProcess && $lastProcess !== 'BELUM BAYAR') ? $lastProcess : 'BELUM DIPROSES';
        $this->projectModel->updateProject($data);

        $lastStatus = $this->projectModel->getLastProjectStatusByOrderId($data->order_id);
        return title_case($lastProcess ?: ($lastStatus ?: '-'));
    }

    private function paymentLabel($data, $totalCents, $totalPaidCents) {
        if ($data->status === 'LUNAS') return title_case('LUNAS ' . $data->payment_method);
        $totalPaid = format_rupiah(moneyDecimal($totalPaidCents));
        $remaining = format_rupiah(moneyDecimal($totalCents - $totalPaidCents));
        return "<div style='font-size: 12px; line-height: 12px;'>DP: " . $totalPaid . " | Sisa : " . $remaining . "</div>";
    }
}
