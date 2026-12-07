<?php
// Halaman yang sudah memakai Express tidak memerlukan koneksi mysqli.
$centerEnvFile = dirname(__DIR__, 2) . '/.env';
if (is_file($centerEnvFile)) {
    foreach (file($centerEnvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = trim($value, " \t\n\r\0\x0B\"'");
        }
    }
}

function centerEnv($key, $default = '') {
    $value = getenv($key);
    return $value !== false ? $value : ($_ENV[$key] ?? $default);
}
