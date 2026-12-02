<?php
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../functions/userProduction.php';
require_once __DIR__ . '/../functions/helpers.php';
require_once __DIR__ . '/../functions/imageHelpers.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';
require_once __DIR__ . '/../functions/cacheHelpers.php';

class UserController {
    private $userModel;
    private $authMiddleware;

    public function __construct($koneksi) {
        $this->userModel = new User($koneksi);
        $this->authMiddleware = new AuthMiddleware($koneksi);
    }

    public function index() {
        global $store_id;
        $users = $this->userModel->getUsersByStoreId($store_id);
        $basePath = $_ENV['BASE_URL_UPLOAD'] . '/image/user/';
        foreach ($users as &$user) {
            $user['production_sections'] = $user['production_sections'] === null
                ? null : effectiveProductionSections($user['production_sections'], $user['role']);
            $user['picture_link'] = $basePath . ($user['picture'] == '' ? 'default.png' : $user['picture']);
        }
        unset($user);
        return $users;
    }

    private function requestData() {
        global $store_id, $storeName;

        return (object)[
            'id' => (int)($_POST['user_id'] ?? 0),
            'name' => strtoupper(trim($_POST['name'] ?? '')),
            'username' => strtolower(trim($_POST['username'] ?? '')),
            'password' => $_POST['password'] ?? '',
            'initial' => strtoupper(trim($_POST['initial'] ?? '')),
            'role' => strtoupper(trim($_POST['role'] ?? '')),
            'store_id' => $store_id,
            'picture' => $_POST['old_picture'] ?? '',
            'store_name' => $storeName
        ];
    }

    public function update() {
        if (!$this->authMiddleware->isAdminOrManager()) return [];
        header('Content-Type: application/json');
        $data = $this->requestData();

        if (empty($data->id)) {
            send_json_response(false, 'ID user tidak ditemukan.');
            exit;
        }

        $previous = $this->userModel->getProductionSettings($data->id, $data->store_id);
        if (!$previous) {
            send_json_response(false, 'User tidak ditemukan pada toko ini.');
            exit;
        }
        try {
            $data->production_sections = requestedProductionSections($_POST, $data->role, $previous['production_sections'], $this->userModel->hasProductionSections());
        } catch (InvalidArgumentException $error) {
            send_json_response(false, $error->getMessage());
            exit;
        }

        $errors = [];
        $this->updatePicture($data, $errors);

        if ($this->userModel->checkDuplicateUser($data)) {
            $errors[] = "Username sudah digunakan oleh user lain.";
        }

        if (!empty($errors)) {
            send_json_response(false, $errors);
            exit;
        }

        if ($this->userModel->updateUser($data)) {
            updateStoreCache($data->store_id, 'users');
            send_json_response(true, "User berhasil diperbarui.");
        } else {
            send_json_response(false, "Gagal memperbarui user.");
        }
        exit;
    }

    private function updatePicture($data, &$errors) {
        $picture = $_FILES['picture'] ?? [];
        if (empty($picture['name']) || $picture['error'] !== UPLOAD_ERR_OK) return;

        $uploadDir = $_ENV['BASE_PATH_UPLOAD'] . '/image/user/';
        $result = compress($picture, $uploadDir);
        if (!$result['success']) {
            $errors[] = $result['error'];
            return;
        }

        $data->picture = $result['file'];
        $oldPicture = $_POST['old_picture'] ?? '';
        if (!empty($oldPicture) && file_exists($uploadDir . $oldPicture)) {
            unlink($uploadDir . $oldPicture);
        }
    }

    public function getInitial() {
        global $store_id;
        $usersInitial = $this->userModel->getUsersInitial($store_id);
        send_json_response(true, "Berhasil mengambil Initial", $usersInitial);
    }
}
