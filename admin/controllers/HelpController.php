<?php
require_once __DIR__ . '/../models/Help.php';
require_once __DIR__ . '/../functions/helpers.php';

class HelpController {
    private $helpModel;

    public function __construct($koneksi) {
        $this->helpModel = new Help($koneksi);
    }

    public function create() {
        global $user_id;
        if (empty($user_id)) {
            send_json_response(false, 'ID user tidak ditemukan.');
        }

        $data = (object)[
            'user_id' => $user_id,
            'category' => strtoupper(trim($_POST['category'] ?? '')),
            'subject' => strtoupper(trim($_POST['subject'] ?? '')),
            'detail' => strtoupper(trim($_POST['detail'] ?? '')),
            'status' => 'TERKIRIM',
            'datetime' => strtoupper(trim($_POST['datetime'] ?? '')),
            'picture' => $this->uploadPicture()
        ];
        if ($this->helpModel->createHelp($data)) {
            send_json_response(true, 'Berhasil mengirim pengajuan');
        } else {
            send_json_response(false, 'Gagal mengirim pengajuan');
        }
    }

    private function uploadPicture() {
        $picture = $_FILES['picture'] ?? [];
        if (empty($picture['name']) || $picture['error'] !== UPLOAD_ERR_OK) return '';

        $ext = strtolower(pathinfo($picture['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            send_json_response(false, 'Format gambar tidak didukung.');
        }
        if ($picture['size'] > 5 * 1024 * 1024) {
            send_json_response(false, 'Ukuran gambar maksimal 5MB.');
        }

        $filename = uniqid('help_') . '_' . time() . '.' . $ext;
        $uploadDir = rtrim($_ENV['BASE_PATH_UPLOAD'], '/') . '/image/help_center/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        if (!move_uploaded_file($picture['tmp_name'], $uploadDir . $filename)) {
            send_json_response(false, 'Gagal mengupload gambar.');
        }
        return $filename;
    }

    public function updateStatus() {
        $id = (int)($_POST['id'] ?? 0);
        $status = strtoupper(trim($_POST['status'] ?? ''));
        if ($this->helpModel->updateHelpStatus($id, $status)) {
            send_json_response(true, 'Berhasil update pengajuan');
        } else {
            send_json_response(false, 'Gagal update pengajuan');
        }
    }

    public function index() {
        global $user_id;
        if (!$user_id) {
            send_json_response(false, 'Gagal mengambil data pengajuan');
        }

        $data = $this->helpModel->getHelps($user_id);
        foreach ($data as &$ticket) {
            $ticket['picture_link'] = !empty($ticket['picture'])
                ? rtrim($_ENV['BASE_URL_UPLOAD'], '/') . '/image/help_center/' . $ticket['picture'] : null;
        }
        unset($ticket);
        send_json_response(true, 'Berhasil mengambil data pengajuan', $data);
    }
}
