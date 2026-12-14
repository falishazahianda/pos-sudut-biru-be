<?php

require_once __DIR__ . '/../../bootstrap.php';

// 1. Validasi method
requireMethod('GET');

// 2. Periksa session pengguna
$user = requireLogin(true);
$csrfToken = $_SESSION['csrf_token'] ?? '';
if ($csrfToken === '') {
    sendResponse(401, 'error', 'Sesi tidak lengkap. Silakan login kembali.');
}
session_write_close();
header('Cache-Control: no-store');

// 3. Kirim data pengguna
sendResponse(200, 'success', 'Session aktif.', [
    'user' => [
        'id'         => (int) $user['id'],
        'name'       => $user['name'],
        'username'   => $user['username'],
        'email'      => $user['email'],
        'role'       => $user['role'],

        'shift_id' => $user['shift_id'] !== null
            ? (int) $user['shift_id']
            : null,

        'must_change_password' =>
            (bool) $user['must_change_password']
    ],
    'csrf_token' => $csrfToken

]);
