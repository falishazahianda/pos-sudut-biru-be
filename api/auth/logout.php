<?php
require_once __DIR__ . '/../../bootstrap.php';
// 1. validasi method yg dipakai
requireMethod('POST');
// 2. validasi pengguna sudah login
requireLogin(true);
// 3. Validasi CSRF token
requireCsrf();
// 4. hapus seluruh data session saat login
$_SESSION = [];
// 5. hapus session cookie
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 3600,
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax'
    ]);
}
// 6. hapus session di server
session_destroy();
// 7. kirim response
sendResponse(200, 'success', 'Logout berhasil.');
