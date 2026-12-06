<?php
function writeMgoCacheFile($filePath, $update) {
    $directory = dirname($filePath);
    if (!is_dir($directory)) {
        set_error_handler(function () { return true; });
        try { $created = mkdir($directory, 0775, true); }
        finally { restore_error_handler(); }
        if (!$created && !is_dir($directory)) throw new RuntimeException('Folder cache tidak dapat dibuat.');
    }
    // Kunci yang sama dengan Node, tanpa menjalankan proses PHP dari Express.
    $lockPath = $filePath . '.node-lock';
    $deadline = microtime(true) + 5;
    $lock = false;
    while (!$lock) {
        $lock = @fopen($lockPath, 'x');
        if ($lock) break;
        clearstatcache(true, $lockPath);
        $pid = (int) @file_get_contents($lockPath);
        if ($pid > 0 && function_exists('posix_kill') && !@posix_kill($pid, 0) && posix_get_last_error() === 3) {
            @unlink($lockPath);
            continue;
        }
        if (microtime(true) >= $deadline) throw new RuntimeException('File cache sedang digunakan.');
        usleep(10000);
    }
    $temporary = null;
    $released = false;
    $release = function () use ($lock, $lockPath, &$released) {
        if ($released) return;
        $released = true;
        fclose($lock);
        $deadline = microtime(true) + 1;
        while (!@unlink($lockPath)) {
            clearstatcache(true, $lockPath);
            if (!is_file($lockPath)) return;
            if (microtime(true) >= $deadline) throw new RuntimeException('Kunci cache tidak dapat dilepas.');
            usleep(10000);
        }
    };
    register_shutdown_function($release);
    try {
        fwrite($lock, (string) getmypid());
        fflush($lock);
        clearstatcache(true, $filePath);
        $exists = is_file($filePath);
        $modified = $exists ? filemtime($filePath) : time();
        $data = $exists ? json_decode(file_get_contents($filePath), true) : [];
        $updated = $update(is_array($data) ? $data : [], $modified);
        $json = json_encode($updated, JSON_THROW_ON_ERROR);
        $temporary = $filePath . '.' . bin2hex(random_bytes(16)) . '.tmp';
        if (file_put_contents($temporary, $json) !== strlen($json)) throw new RuntimeException('Penulisan cache tidak selesai.');
        $renameDeadline = microtime(true) + 1;
        while (!@rename($temporary, $filePath)) {
            if (microtime(true) >= $renameDeadline) throw new RuntimeException('File cache tidak dapat diperbarui.');
            usleep(10000);
        }
    } finally {
        if ($temporary !== null && is_file($temporary)) @unlink($temporary);
        $release();
    }
}

function updateStoreCache($store_id, $module, $realtime = true) {
    $modules = array_unique((array)$module);
    if (!$modules) return;
    $filePath = $_ENV['BASE_PATH_UPLOAD'] . '/temp/dataset/store_' . $store_id . '.json';
    $notificationVersion = null;
    $orderVersion = null;
    writeMgoCacheFile($filePath, function ($data) use ($modules, &$notificationVersion, &$orderVersion) {
        // Satu versi baru selalu lebih tinggi dari seluruh penanda sebelumnya.
        // Ini menjaga pembaca lama yang membandingkan beberapa modul memakai MAX.
        $version = time();
        foreach ($data as $key => $value) {
            if (str_ends_with($key, '_updated_at') && is_numeric($value)) $version = max($version, (int)$value + 1);
        }
        foreach ($modules as $name) $data[$name . '_updated_at'] = $version;
        $notificationVersion = $data['notifications_updated_at'] ?? 0;
        $orderVersion = $data['orders_updated_at'] ?? 0;
        return $data;
    });
    if ($realtime && in_array('notifications', $modules, true)) {
        require_once __DIR__ . '/AblyNotifications.php';
        AblyNotifications::changed($store_id, $notificationVersion);
    }
    if ($realtime && in_array('orders', $modules, true)) {
        require_once __DIR__ . '/AblyNotifications.php';
        AblyNotifications::ordersChanged($store_id, $orderVersion);
    }
}

function updateOrderTrigger($store_id, $order_id) {
    $filePath = $_ENV['BASE_PATH_UPLOAD'] . '/temp/orders/store_' . $store_id . '.json';
    $version = null;
    writeMgoCacheFile($filePath, function ($data, $modified) use ($order_id, &$version) {
        if (date('Y-m-d', $modified) !== date('Y-m-d')) $data = [];
        $data[(string)$order_id] = max(time(), (int)($data[(string)$order_id] ?? 0) + 1);
        $version = $data[(string)$order_id];
        $expireTime = time() - 86400;
        foreach ($data as $id => $timestamp) if ($timestamp < $expireTime) unset($data[$id]);
        return $data;
    });
    require_once __DIR__ . '/AblyNotifications.php';
    AblyNotifications::ordersChanged($store_id, $version);
}

// Menumpang respons API; tidak menghitung notifikasi atau membaca database.
function sendMgoNotificationHeaders($dataset = null) {
    global $store_id;
    static $sent = false;
    $store = (int)($store_id ?? 0);
    if ($sent || $store < 1 || headers_sent()) return;
    if ($dataset === null) {
        $path = ($_ENV['BASE_PATH_UPLOAD'] ?? '') . '/temp/dataset/store_' . $store . '.json';
        if (!is_file($path) || !is_readable($path)) $dataset = [];
        else {
            $file = @fopen($path, 'r');
            if (!$file) return;
            try {
                if (!flock($file, LOCK_SH | LOCK_NB)) return;
                $dataset = json_decode(stream_get_contents($file), true);
            } finally { flock($file, LOCK_UN); fclose($file); }
        }
    }
    $version = max(0, (int)($dataset['notifications_updated_at'] ?? 0));
    header('X-MGO-Store-ID: ' . $store);
    header('X-MGO-Notifications-Version: ' . $version);
    $sent = true;
}
