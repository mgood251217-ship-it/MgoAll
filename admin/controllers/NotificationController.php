<?php
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../functions/cacheHelpers.php';

class NotificationController {
    private $model;

    public function __construct($db) { $this->model = new Notification($db); }

    public function realtime() {
        global $store_id, $user_id;
        $expected = filter_var($_GET['expected_store_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$expected || $expected !== (int)$store_id) { http_response_code(403); send_json_response(false, 'Sesi toko berubah. Muat ulang notifikasi.'); }
        require_once __DIR__ . '/../functions/AblyNotifications.php';
        return AblyNotifications::credentials($store_id, $user_id);
    }

    // Dipanggil dalam transaksi perubahan tujuan maklun yang sudah mengunci item.
    public function maklunReceived($source, $destination, $order, $item, $previous) {
        if (!$destination || $destination === $source || $destination === $previous || !$this->model->isAvailable()) return false;
        $this->model->create('MAKLUN_IN', $destination, $source, $order, $item);
        return true;
    }

    private function processLabel($value) {
        $value = trim((string)$value);
        return ['BELUM' => 'Belum diproses', 'DIPROSES' => 'Diproses', 'SELESAI' => 'Selesai'][strtoupper($value)] ?? $value;
    }

    public function maklunProcessUpdated($source, $destination, $order, $item, $before, $after) {
        $process = $this->processLabel($after);
        $previous = preg_replace('/\s+/u', ' ', $this->processLabel($before));
        if ($source === $destination || strcasecmp($previous, preg_replace('/\s+/u', ' ', $process)) === 0) return false;
        // Kode dapat diunggah sebelum jenis notifikasi baru disiapkan.
        if (!$this->model->isAvailable() || !$this->model->getType('MAKLUN_PROCESS')) return false;
        $this->model->create('MAKLUN_PROCESS', $source, $destination, $order, $item, ['process' => $process]);
        return true;
    }

    // Dipanggil sebelum commit tindakan Center. Cache diperbarui setelah commit.
    public function centerChanged($code, $store, $administrator, $data = [], $order = null) {
        if (!in_array($code, ['ORDER_DELETE', 'PAYMENT_UPDATE', 'PAYMENT_DELETE', 'USER_CREATE', 'USER_MOVE', 'STORE_UPDATE', 'PRODUCT_CREATE'], true)) {
            throw new InvalidArgumentException('Jenis notifikasi Center tidak valid.');
        }
        if ((int)$store < 1 || (int)$administrator < 1) throw new InvalidArgumentException('Tujuan atau administrator notifikasi tidak valid.');
        if (!$this->model->isAvailable() || !$this->model->getType($code)) return false;
        $data['administrator_id'] = (int)$administrator;
        $this->model->create($code, (int)$store, null, $order, null, $data);
        return true;
    }

    private function centerDetails($data) {
        $labels = ['nominal' => 'Nominal', 'payment_method' => 'Metode pembayaran', 'date' => 'Tanggal pembayaran'];
        $lines = [];
        foreach (($data['changes'] ?? []) as $key => $change) {
            if (!isset($labels[$key]) || !is_array($change)) continue;
            $values = [];
            foreach (['before', 'after'] as $side) {
                $value = $change[$side] ?? '-';
                $values[] = $key === 'nominal' ? $this->money($value) : (string)$value;
            }
            $lines[] = $labels[$key] . ': ' . implode(' => ', $values);
        }
        return implode('; ', $lines);
    }

    private function money($value) {
        $number = number_format((float)$value, 2, ',', '.');
        return 'Rp ' . (str_ends_with($number, ',00') ? substr($number, 0, -3) : $number);
    }

    private function timestamp($value) {
        if (!$value) return null;
        return (new DateTimeImmutable($value, new DateTimeZone(Notification::TIME_ZONE)))->format(DateTimeInterface::ATOM);
    }

    private function describe($row, $context = []) {
        $data = json_decode($row['data'] ?? '', true);
        $values = is_array($data) ? array_filter($data, 'is_scalar') : [];
        $maklun = in_array($row['code'], ['MAKLUN_IN', 'MAKLUN_PROCESS'], true);
        if ($maklun) {
            $values = [
                'source_store' => $row['source_store'] ?: ('#' . $row['source_store_id']),
                'product' => $row['product_name'] ?: ('item #' . $row['order_item_id']),
                'quantity' => $row['quantity'] === null ? '-' : rtrim(rtrim(number_format((float)$row['quantity'], 4, ',', '.'), '0'), ','),
                'nomorator' => $row['nomorator'] ?: ('#' . $row['order_id']),
                'process' => $this->processLabel($values['process'] ?? '')
            ];
        }
        if (isset($data['administrator_id'])) {
            foreach (['administrator', 'user', 'product', 'from_store', 'to_store'] as $key) {
                $id = (int)($data[$key . '_id'] ?? 0);
                $values[$key] = $context[$key][$id] ?? ('#' . $id);
            }
            $values['nomorator'] = $context['order'][$row['store_id'] . ':' . $row['order_id']] ?? ('#' . $row['order_id']);
            $values['nominal'] = $this->money($data['nominal'] ?? 0);
            $values['details'] = $this->centerDetails($data);
        }
        $replacements = [];
        foreach ($values as $key => $value) $replacements['{' . $key . '}'] = (string)$value;
        $message = strtr($row['message_template'], $replacements);
        if (!empty($data['information']) && is_string($data['information'])) $message .= "\nKeterangan: " . $data['information'];
        return [
            'id' => (int)$row['id'], 'code' => $row['code'], 'title' => $row['title'],
            'message' => $message,
            'created_at' => $this->timestamp($row['created_at']), 'read_at' => $this->timestamp($row['read_at']),
            'order_date' => $row['order_date'] ? substr($row['order_date'], 0, 10) : null,
            'active' => $maklun && (bool)$row['active']
        ];
    }

    public function index() {
        global $store_id;
        if ((int)$store_id < 1) { http_response_code(403); send_json_response(false, 'Sesi toko tidak valid.'); }
        $expected = filter_var($_GET['expected_store_id'] ?? $store_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($expected !== (int)$store_id) { http_response_code(403); send_json_response(false, 'Sesi toko berubah. Muat ulang notifikasi.'); }
        if (!$this->model->isAvailable()) return ['available' => false, 'items' => [], 'unread_count' => 0, 'latest_id' => 0, 'next_cursor' => null];
        $before = filter_var($_GET['before_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($before === false) { http_response_code(400); send_json_response(false, 'Halaman notifikasi tidak valid.'); }
        sendMgoNotificationHeaders();
        $rows = $this->model->listing((int)$store_id, $before, 30);
        $more = count($rows) > 30; $rows = array_slice($rows, 0, 30);
        $context = $this->model->centerContext($rows);
        return array_merge($this->model->summary((int)$store_id), [
            'available' => true, 'items' => array_map(function ($row) use ($context) { return $this->describe($row, $context); }, $rows),
            'next_cursor' => $more ? (int)end($rows)['id'] : null
        ]);
    }

    public function read() {
        global $store_id;
        if ((int)$store_id < 1) { http_response_code(403); send_json_response(false, 'Sesi toko tidak valid.'); }
        $expected = filter_var($_POST['store_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$expected || $expected !== (int)$store_id) { http_response_code(403); send_json_response(false, 'Sesi toko berubah. Muat ulang notifikasi.'); }
        $all = ($_POST['all'] ?? '') === '1';
        $id = filter_var($_POST[$all ? 'through_id' : 'id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) { http_response_code(400); send_json_response(false, 'Pilih notifikasi yang akan dibaca.'); }
        if (!$this->model->isAvailable()) { http_response_code(409); send_json_response(false, 'Notifikasi belum tersedia.'); }
        if (!$this->model->markRead((int)$store_id, $id, $all)) { http_response_code(404); send_json_response(false, 'Notifikasi tidak tersedia untuk toko ini.'); }
        try { updateStoreCache((int)$store_id, 'notifications'); }
        catch (Throwable $e) { error_log('Notification cache: ' . $e->getMessage()); }
        return $this->model->summary((int)$store_id);
    }
}
