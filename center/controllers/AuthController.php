<?php
require_once __DIR__ . '/../functions/centerApi.php';

class AuthController {
    
    public function login() {
        configureCenterSession();
        if (session_status() === PHP_SESSION_NONE) session_start();
        $submitted = $_POST['csrf_token'] ?? null;
        $expected = $_SESSION['login_csrf_token'] ?? '';
        unset($_SESSION['login_csrf_token']);

        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($submitted)
                || !is_string($expected) || $expected === '' || !hash_equals($expected, $submitted)) {
                throw new CenterApiException('Permintaan login tidak valid. Silakan coba lagi.', 403);
            }
            $result = CenterApi::request('POST', '/auth/login', [
                'usernames' => $_POST['usernames'] ?? '',
                'password' => $_POST['password'] ?? '',
                'g-recaptcha-response' => $_POST['g-recaptcha-response'] ?? '',
            ], false);
            $data = $result['data'];
            if (!is_string($data['token'] ?? null) || !is_array($data['administrator'] ?? null)) {
                throw new CenterApiException('Respons login Center tidak valid.');
            }
            $_SESSION = [];
            session_regenerate_id(true);
            $this->clearHostOnlySessionCookie();
            $_SESSION['center_api_token'] = $data['token'];
            CenterApi::syncSession($data['administrator']);
            $this->clearLegacyAuthCookies();
            header('Location: ' . centerPath('/dashboard'));
        } catch (CenterApiException $e) {
            $_SESSION['login_error'] = $e->getMessage();
            header('Location: ' . centerPath('/login'));
        }
        exit;
    }

    public function logout() {
        configureCenterSession();
        if (session_status() === PHP_SESSION_NONE) session_start();
        // Pertahankan sesi lokal jika pencabutan di server gagal agar dapat dicoba lagi.
        if (!empty($_SESSION['center_api_token'])) {
            try {
                CenterApi::post('/auth/logout');
            } catch (CenterApiException $e) {
                if ($e->getCode() !== 401) throw $e;
            }
        }
        $sessionCookie = session_name();
        $sessionParams = session_get_cookie_params();
        $_SESSION = [];
        session_destroy();

        $clearSessionOptions = [
            'expires' => time() - 3600,
            'path' => $sessionParams['path'] ?: '/',
            'secure' => $sessionParams['secure'],
            'httponly' => $sessionParams['httponly'],
            'samesite' => $sessionParams['samesite'] ?? 'Strict'
        ];
        if (!empty($sessionParams['domain'])) {
            $clearSessionOptions['domain'] = $sessionParams['domain'];
        }
        setcookie($sessionCookie, '', $clearSessionOptions);

        $hostOnlySessionOptions = $clearSessionOptions;
        unset($hostOnlySessionOptions['domain']);
        setcookie($sessionCookie, '', $hostOnlySessionOptions);

        $domainSessionOptions = $clearSessionOptions;
        $domainSessionOptions['domain'] = 'mgood.my.id';
        setcookie($sessionCookie, '', $domainSessionOptions);
        $this->clearLegacyAuthCookies();
        
        header('Location: ' . centerPath('/login'));
        exit;
    }

    private function clearHostOnlySessionCookie() {
        $sessionParams = session_get_cookie_params();
        if (empty($sessionParams['domain'])) {
            return;
        }

        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $sessionParams['path'] ?: '/',
            'secure' => $sessionParams['secure'],
            'httponly' => $sessionParams['httponly'],
            'samesite' => $sessionParams['samesite'] ?? 'Strict'
        ]);
    }

    private function clearLegacyAuthCookies() {
        $options = [
            'expires' => time() - 3600,
            'path' => '/',
            'domain' => 'mgood.my.id',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'None'
        ];

        foreach (['admin_administrator_id', 'admin_username', 'admin_access'] as $cookieName) {
            setcookie($cookieName, '', $options);
        }
    }
    
}