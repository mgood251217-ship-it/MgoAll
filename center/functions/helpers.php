<?php
require_once __DIR__ . '/../../admin/functions/money.php';
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

function formatKeInternasional($nomor) {
    $nomor = preg_replace('/[^0-9]/', '', $nomor);

    if (strpos($nomor, '0') === 0) {
        $nomor = '62' . substr($nomor, 1);
    } 
    return '+' . $nomor;
}

function format_rupiah($angka) {
    return "Rp " . formatMoneyNumber($angka);
}

function format_stock($value) {
    return rtrim(rtrim(number_format((float)$value, 4, ',', '.'), '0'), ',');
}

function title_case($teks) {
    return ucwords(strtolower($teks));
}

function format_tanggal_id($tanggal) {
    if (empty($tanggal)) return '-';
    
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $timestamp = strtotime($tanggal);
    $tgl = date('j', $timestamp);
    $bln = (int)date('n', $timestamp);
    $thn = date('Y', $timestamp);
    
    return $tgl . ' ' . $bulan[$bln] . ' ' . $thn;
} 

function limit_text($text, $limit = 100) {
    if (strlen($text) > $limit) {
        return substr($text, 0, $limit) . '...';
    }
    return $text;
}

function get_versioned_file($filepath) {
    if (file_exists($filepath)) {
        return $filepath . '?v=' . filemtime($filepath);
    }
    return $filepath;
}

function get_json_input() {
    $raw_input = file_get_contents('php://input');
    $data = json_decode($raw_input, true);
    return is_array($data) ? $data : [];
}

function send_json_response($success, $message, $data = []) {
    header('Content-Type: application/json');
    echo json_encode([
        'success'  => $success,
        'message' => $message,
        'data'    => $data
    ]);
    exit;
}

function is_active_page($page_name) {
    $current_page = isset($_GET['page']) ? $_GET['page'] : '';
    return ($current_page === $page_name) ? 'active' : '';
}

function make_slug($string) {
    return strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $string), '-'));
}

function hitungDeadline($deadline_str) {
    date_default_timezone_set('Asia/Jakarta');

    $sekarang = new DateTime();
    $deadline = new DateTime($deadline_str);

    if ($deadline < $sekarang) {
        return "Sudah Terlewat";
    }

    $tgl_sekarang = new DateTime($sekarang->format('Y-m-d'));
    $tgl_deadline = new DateTime($deadline->format('Y-m-d'));
    $selisih = $tgl_sekarang->diff($tgl_deadline);
    $jumlah_hari = $selisih->days;

    $jam = (int)$deadline->format('H');
    $menit = $deadline->format('i');
    
    $jam_12 = $jam % 12;
    if ($jam_12 === 0) {
        $jam_12 = 12;
    }

    if ($jam >= 0 && $jam < 4) {
        $ket_waktu = "Dini Hari";
    } elseif ($jam >= 4 && $jam < 10) {
        $ket_waktu = "Pagi";
    } elseif ($jam >= 10 && $jam < 15) {
        $ket_waktu = "Siang";
    } elseif ($jam >= 15 && $jam < 18) {
        $ket_waktu = "Sore";
    } else {
        $ket_waktu = "Malam";
    }

    $format_jam = "Jam " . $jam_12 . " " . $ket_waktu;

    if ($jumlah_hari === 0) {
        return $format_jam;
    } elseif ($jumlah_hari === 1) {
        return $format_jam . " Besok";
    } else {
        return $jumlah_hari . " hari lagi";
    }
}

function redirect($url){
    header("Location: $url");
    exit;
}


function startEnk($enkdek, $enkvalue){
    $enkkey = getenv('ENCRYPTION_KEY') ?: ($_ENV['ENCRYPTION_KEY'] ?? '');
    $enkmethod = "aes-256-cbc";
    $iv_length = openssl_cipher_iv_length($enkmethod);

    if ($enkdek == 'enk') {
        $iv = openssl_random_pseudo_bytes($iv_length);
        $encrypted = openssl_encrypt($enkvalue, $enkmethod, $enkkey, OPENSSL_RAW_DATA,  $iv);

        return base64_encode($iv . $encrypted);
    } elseif ($enkdek == 'dek') {
        $data = base64_decode($enkvalue);
        $iv = substr($data, 0, $iv_length);
        $ciphertext = substr($data, $iv_length);

        return openssl_decrypt( $ciphertext, $enkmethod, $enkkey, OPENSSL_RAW_DATA, $iv );
    }
}

function authCookieSignature(array $encryptedData){
    $encryptionKey = $_ENV['ENCRYPTION_KEY'] ?? '';
    if ($encryptionKey === '') {
        return '';
    }

    $fields = [
        'user_id', 'username', 'name', 'initial', 'store_id', 'role',
        'foto', 'store_name', 'store_address', 'store_logo'
    ];
    $payload = [];
    foreach ($fields as $field) {
        if (!isset($encryptedData[$field]) || !is_string($encryptedData[$field])) {
            return '';
        }
        $payload[$field] = $encryptedData[$field];
    }

    $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return '';
    }

    $signingKey = hash_hmac('sha256', 'mgo-auth-cookie-v1', $encryptionKey, true);
    return hash_hmac('sha256', $json, $signingKey);
}

function folder($basePath, $storeName, $date){
    $storeFolder = preg_replace('/[^a-zA-Z0-9_-]/', '_', $storeName ?? 'Toko');
    $year = date('Y', strtotime($date));
    $month = date('m', strtotime($date));
    $day = date('d', strtotime($date));
    $folderDate = "$year/$month/$day";
    $uploadDir = "$basePath$storeFolder/$folderDate/";

    return $uploadDir;
}

function isLocalhostRequest() {
    return in_array($_SERVER['HTTP_HOST'], ['localhost', '192.168.100.110', '127.0.0.1', '::1']);
}

function isCenterLocalRequest() {
    $host = strtolower((string)parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST));
    $remoteAddress = (string)($_SERVER['REMOTE_ADDR'] ?? '');

    return in_array($host, ['localhost', 'center.mgoall.test', '127.0.0.1', '::1'], true)
        && in_array($remoteAddress, ['127.0.0.1', '::1'], true);
}

function configureCenterSession() {
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', '86400');
    $cookieParams = [
        'lifetime' => 86400,
        'path' => '/',
        'secure' => $isHttps || !isCenterLocalRequest(),
        'httponly' => true,
        'samesite' => 'Strict'
    ];
    $host = strtolower((string)parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST));
    if ($host === 'mgood.my.id' || str_ends_with($host, '.mgood.my.id')) {
        $cookieParams['domain'] = '.mgood.my.id';
    }
    session_set_cookie_params($cookieParams);
}