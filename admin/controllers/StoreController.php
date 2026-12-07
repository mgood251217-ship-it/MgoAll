<?php
require_once __DIR__ . '/../models/Store.php';
require_once __DIR__ . '/../functions/helpers.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';
require_once __DIR__ . '/../functions/cacheHelpers.php';

class StoreController {
    private $storeModel;
    private $authMiddleware;

    public function __construct($koneksi) {
        $this->storeModel = new Store($koneksi);
        $this->authMiddleware = new AuthMiddleware($koneksi);
    }

    public function store() {
        global $store_id;
        $store = $this->storeModel->getStoreById($store_id);
        send_json_response(true, "Berhasil mengambil data Store", $store);
    }

    private function requestMachineData() {
        global $store_id;
        return (object)[
            'name' => trim($_POST['name'] ?? ''),
            'type' => trim($_POST['type'] ?? ''),
            'store_id' => $store_id
        ];
    }

    public function createMachine() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        global $store_id;
        $data = $this->requestMachineData();

        if ($this->storeModel->createMachine($data)) {
            updateStoreCache($store_id, 'machines');
            send_json_response(true, 'Mesin baru berhasil ditambahkan.');
        } else {
            http_response_code(500);
            send_json_response(false, 'Gagal menyimpan data ke database');
        }
    }

    public function updateMachine() {
        global $store_id;
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        $data = $this->requestMachineData();
        $data->machine_id = trim($_POST['machine_id'] ?? '');

        if (empty($data->machine_id)) {
            send_json_response(false, 'ID mesin tidak ditemukan.');
        }

        if ($this->storeModel->updateMachine($data)) {
            updateStoreCache($store_id, 'machines');
            send_json_response(true, 'Mesin berhasil diperbaharui.');
        } else {
            http_response_code(500);
            send_json_response(false, 'Gagal menyimpan data ke database');
        }
    }

    public function deleteMachine() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        global $store_id;
        $id = $_POST['machine_id'] ?? 0;

        if (empty($id)) {
            send_json_response(false, "ID mesin tidak ditemukan.");
        }

        if ($this->storeModel->deleteMachine($id, $store_id)) {
            updateStoreCache($store_id, 'machines');
            send_json_response(true, 'Mesin berhasil dihapus.');
        } else {
            http_response_code(500);
            send_json_response(false, 'Gagal menghapus mesin');
        }
    }

    public function machines() {
        global $store_id;
        $machines = $this->storeModel->getMachineByStoreId($store_id);
        send_json_response(true, "Berhasil mengambil data mesin", $machines);
    }

    public function storeName() {
        global $store_id;
        $stores = $this->storeModel->getStoreForMaklun($store_id);
        send_json_response(true, "Berhasil mengambil data mesin", $stores);
    }

    public function storeLogo(): void {
        $path = $_GET['path'] ?? null;
        if (!is_string($path) || $path === '' || $path === '0') {
            Response::error('path required', 400);
            return;
        }

        $filename = str_starts_with($path, 'store/') ? substr($path, 6) : '';
        if ($filename === '' || $filename === '.' || $filename === '..' || strpbrk($filename, "/\\\0:") !== false) {
            Response::error('Logo not found', 404);
            return;
        }
        $root = realpath($_ENV['BASE_PATH_UPLOAD'] . '/image/store');
        $fullPath = $root === false ? false : realpath($root . DIRECTORY_SEPARATOR . $filename);
        if ($fullPath === false || !str_starts_with($fullPath, $root . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
            Response::error('Logo not found', 404);
            return;
        }
        $mime = mime_content_type($fullPath);
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/svg+xml', 'image/vnd.microsoft.icon', 'image/x-icon'], true)) {
            Response::error('Logo not found', 404);
            return;
        }

        Response::file($fullPath, $mime);
    }
}
