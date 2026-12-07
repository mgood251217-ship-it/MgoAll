<?php
require_once __DIR__ . '/../config/environment.php';
require_once __DIR__ . '/helpers.php';

class CenterApiException extends RuntimeException {
    public function __construct($message, $status = 503) {
        parent::__construct($message, $status);
    }
}

class CenterApi {
    private static $reads = [];

    public static function baseUrl() {
        $default = isCenterLocalRequest()
            ? 'http://127.0.0.1:5000/api/center'
            : 'https://api.mgood.my.id/api/center';
        $url = rtrim(centerEnv('CENTER_API_URL', $default), '/');
        $parts = parse_url($url);
        $local = in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '::1', '[::1]'], true);
        if (!$parts || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (($parts['scheme'] ?? '') !== 'https' && !(($parts['scheme'] ?? '') === 'http' && $local))) {
            throw new CenterApiException('Konfigurasi alamat API Center tidak valid.');
        }
        return $url;
    }

    public static function request($method, $path, array $input = [], $authenticated = true, array $files = [], $raw = false) {
        $method = strtoupper($method);
        if (!preg_match('~^/[a-zA-Z0-9/_-]+$~D', $path)) {
            throw new LogicException('Path API Center tidak valid.');
        }
        if (session_status() === PHP_SESSION_NONE) {
            configureCenterSession();
            session_start();
        }
        $token = $authenticated ? ($_SESSION['center_api_token'] ?? '') : '';
        if ($authenticated && (!is_string($token) || $token === '')) {
            unset($_SESSION['center_api_token'], $_SESSION['admin_logged_in']);
            throw new CenterApiException('Silakan login Center kembali.', 401);
        }
        $cacheKey = hash('sha256', $token . $path . serialize($input));
        if ($method === 'GET' && isset(self::$reads[$cacheKey])) return self::$reads[$cacheKey];
        if (!function_exists('curl_init')) throw new CenterApiException('Ekstensi cURL PHP belum tersedia.');

        $url = self::baseUrl() . $path;
        $headers = ['Accept: application/json'];
        if ($authenticated) $headers[] = 'Authorization: Bearer ' . $token;
        if ($method === 'GET' && $input) $url .= '?' . http_build_query($input);
        $handle = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $files ? 115 : 30,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ];
        if ($method !== 'GET') {
            if ($files) {
                $fields = [];
                $flatten = function ($values, $prefix = '') use (&$flatten, &$fields) {
                    foreach ($values as $key => $value) {
                        $name = $prefix === '' ? $key : $prefix . '[' . $key . ']';
                        if (is_array($value)) $flatten($value, $name);
                        else $fields[$name] = (string)$value;
                    }
                };
                $flatten($input);
                foreach ($files as $name => $file) {
                    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']))
                        throw new CenterApiException('Unggahan gambar tidak valid atau terlalu besar.', 400);
                    $fields[$name] = new CURLFile($file['tmp_name'], $file['type'], basename($file['name']));
                }
                $options[CURLOPT_POSTFIELDS] = $fields;
            } else {
                $options[CURLOPT_POSTFIELDS] = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
            }
        }
        $ca = centerEnv('CENTER_API_CA_BUNDLE');
        if ($ca !== '') $options[CURLOPT_CAINFO] = $ca;
        curl_setopt_array($handle, $options);
        $body = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $failed = $body === false;
        unset($handle);
        if ($failed) throw new CenterApiException('API Center tidak dapat dihubungi. Silakan coba lagi.');
        if ($raw && $status >= 200 && $status < 300) return $body;
        $result = json_decode($body, true);
        if (!is_array($result) || !isset($result['success']) || !is_bool($result['success']) || !array_key_exists('data', $result)) {
            throw new CenterApiException('Respons API Center tidak valid. Silakan coba lagi.');
        }
        if ($status < 200 || $status >= 300 || !$result['success']) {
            if ($authenticated && $status === 401) {
                unset($_SESSION['center_api_token'], $_SESSION['admin_logged_in']);
                self::$reads = [];
            }
            $message = $status >= 500 ? 'Layanan API Center sedang tidak tersedia.'
                : ($result['message'] ?? 'Permintaan API Center gagal.');
            throw new CenterApiException($message, $status >= 400 && $status <= 599 ? $status : 400);
        }
        if ($method === 'GET') self::$reads[$cacheKey] = $result;
        else self::$reads = [];
        return $result;
    }

    public static function get($path, array $query = []) {
        return self::request('GET', $path, $query)['data'];
    }

    public static function post($path, array $input = []) {
        return self::request('POST', $path, $input);
    }

    public static function administrator() {
        return self::get('/auth/session')['administrator'];
    }

    public static function syncSession(array $administrator) {
        foreach (['administrator_id', 'username', 'access'] as $key) {
            $_SESSION['admin_logged_in'][$key] = startEnk('enk', (string)$administrator[$key]);
        }
    }

    public static function csrf($key) {
        $token = $_POST['csrf'] ?? null;
        $expected = $_SESSION[$key] ?? '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token)
            || !is_string($expected) || $expected === '' || !hash_equals($expected, $token)) {
            throw new CenterApiException('Sesi formulir tidak valid. Muat ulang halaman.', 403);
        }
    }
}

function centerPath($path) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/.');
    return $base . '/' . ltrim($path, '/');
}
