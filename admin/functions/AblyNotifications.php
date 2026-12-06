<?php

final class AblyNotifications {
    private static $pending = [];
    private static $orders = [];

    private static function key() { return $_ENV['ABLY_API_KEY'] ?? (getenv('ABLY_API_KEY') ?: ''); }
    private static function channel($store) {
        $prefix = $_ENV['ABLY_CHANNEL_PREFIX'] ?? (getenv('ABLY_CHANNEL_PREFIX') ?: 'mgo:notifications');
        return $prefix . ':' . (int)$store;
    }
    public static function credentials($store, $user) {
        $key = self::key();
        if (!$key) return ['enabled' => false];
        if (!preg_match('/^([^:\s]+):([^:\s]+)$/D', $key, $parts)) throw new RuntimeException('Format ABLY_API_KEY tidak valid.');
        $encode = static function ($value) { return rtrim(strtr(base64_encode($value), '+/', '-_'), '='); };
        $channel = self::channel($store); $client = 'mgo:user:' . (int)$user; $now = time();
        $header = $encode(json_encode(['typ' => 'JWT', 'alg' => 'HS256', 'kid' => $parts[1]], JSON_THROW_ON_ERROR));
        $claims = $encode(json_encode(['iat' => $now, 'exp' => $now + 900,
            'x-ably-capability' => json_encode([$channel => ['subscribe']], JSON_THROW_ON_ERROR),
            'x-ably-clientId' => $client], JSON_THROW_ON_ERROR));
        $token = $header . '.' . $claims;
        return ['enabled' => true, 'channel' => $channel, 'clientId' => $client,
            'token' => $token . '.' . $encode(hash_hmac('sha256', $token, $parts[2], true))];
    }
    // Dipanggil sesudah commit/cache; satu batch pada akhir request Center/PHP.
    public static function changed($store, $version) {
        if (!self::key()) return;
        if (!self::$pending && !self::$orders) register_shutdown_function(static function () {
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            self::flush();
        });
        self::$pending[(int)$store] = max((int)$version, self::$pending[(int)$store] ?? 0);
    }
    public static function ordersChanged($store, $version) {
        if (!self::key()) return;
        if (!self::$pending && !self::$orders) register_shutdown_function(static function () {
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            self::flush();
        });
        self::$orders[(int)$store] = max((int)$version, self::$orders[(int)$store] ?? 0);
    }
    public static function flush() {
        if (!self::$pending && !self::$orders) return;
        try {
            $batch = [];
            foreach (self::$pending as $store => $version) {
                $batch[] = ['channels' => self::channel($store), 'messages' => ['name' => 'changed',
                    'data' => ['store_id' => $store, 'version' => $version]]];
            }
            foreach (self::$orders as $store => $version) {
                $batch[] = ['channels' => self::channel($store), 'messages' => ['name' => 'orders_changed',
                    'data' => ['store_id' => $store, 'version' => $version]]];
            }
            self::$pending = [];
            self::$orders = [];
            $body = json_encode($batch, JSON_THROW_ON_ERROR);
            $caBundle = $_ENV['ABLY_CA_BUNDLE'] ?? (getenv('ABLY_CA_BUNDLE') ?: '');
            // Apache XAMPP dapat memuat OpenSSL tanpa ekstensi cURL.
            if (!function_exists('curl_init')) {
                $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
                if ($caBundle) $ssl['cafile'] = $caBundle;
                $context = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 1.5,
                    'header' => "Content-Type: application/json\r\nAuthorization: Basic " . base64_encode(self::key()),
                    'content' => $body, 'ignore_errors' => true], 'ssl' => $ssl]);
                $result = @file_get_contents('https://main.realtime.ably.net/messages?clientType=server', false, $context);
                if ($result === false || !preg_match('/^HTTP\/\S+ (200|201)\b/', $http_response_header[0] ?? '')) {
                    error_log('Ably HTTPS publish gagal; notifikasi tetap tersimpan.');
                }
                return;
            }
            $request = curl_init('https://main.realtime.ably.net/messages?clientType=server');
            curl_setopt_array($request, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Basic ' . base64_encode(self::key())],
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_CONNECTTIMEOUT_MS => 500, CURLOPT_TIMEOUT_MS => 1500]);
            if ($caBundle) curl_setopt($request, CURLOPT_CAINFO, $caBundle);
            $result = curl_exec($request); $status = curl_getinfo($request, CURLINFO_HTTP_CODE); curl_close($request);
            if ($result === false || !in_array($status, [200,201], true)) error_log('Ably publish gagal (HTTP ' . $status . '); notifikasi tetap tersimpan.');
        } catch (Throwable $e) { error_log('Ably publish gagal; notifikasi tetap tersimpan.'); }
    }
}
