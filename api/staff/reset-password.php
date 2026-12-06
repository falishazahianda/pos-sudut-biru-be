
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('POST');
requireAdmin();
requireCsrf();

$data = getRequestData();

// 1. Validasi ID kasir
$id = filter_var(
    $data['id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$id || $id <= 0) {
    sendResponse(422, 'error', 'ID staff tidak valid.');
}

// 2. Validasi password sementara
$password = $data['password'] ?? '';
$confirmPassword = $data['confirm_password'] ?? '';

if (
    !is_string($password) ||
    !is_string($confirmPassword)
) {
    sendResponse(422, 'error', 'Format password tidak valid.');
}

if (
    strlen($password) < 8 ||
    strlen($password) > 72 ||
    strpos($password, "\0") !== false
) {
    sendResponse(
        422,
        'error',
        'Password harus terdiri dari 8 sampai 72 byte tanpa karakter null.'
    );
}

if ($password !== $confirmPassword) {
    sendResponse(
        422,
        'error',
        'Konfirmasi password tidak sesuai.'
    );
}

// 3. Hash password sementara
$passwordHash = password_hash(
    $password,
    PASSWORD_DEFAULT
);

if ($passwordHash === false) {
    sendResponse(
        500,
        'error',
        'Gagal memproses password.'
    );
}

try {
    $pdo->beginTransaction();

    // 4. Kunci akun kasir yang akan direset
    $stmt = $pdo->prepare("
        SELECT id, name, username, role, is_active
        FROM users
        WHERE id = :id
        FOR UPDATE
    ");

    $stmt->execute(['id' => $id]);

    $staff = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$staff || $staff['role'] !== 'kasir') {
        $pdo->rollBack();

        sendResponse(
            404,
            'error',
            'Staff tidak ditemukan.'
        );
    }

    if ((int) $staff['is_active'] !== 1) {
        $pdo->rollBack();

        sendResponse(
            409,
            'error',
            'Tidak dapat mereset password staff nonaktif.'
        );
    }

    // 5. Perbarui password dan wajibkan perubahan saat login
    $update = $pdo->prepare("
        UPDATE users
        SET
            password_hash = :password_hash,
            must_change_password = 1,
            session_version = session_version + 1,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
          AND role = 'kasir'
    ");

    $update->execute([
        'password_hash' => $passwordHash,
        'id' => $id
    ]);

    // 6. Nonaktifkan seluruh token reset password sebelumnya
    $reset = $pdo->prepare("
        UPDATE password_resets
        SET used_at = NOW()
        WHERE user_id = :user_id
          AND used_at IS NULL
    ");

    $reset->execute([
        'user_id' => $id
    ]);

    $pdo->commit();

    // 7. Response tanpa mengembalikan password atau hash
    sendResponse(
        200,
        'success',
        'Password staff berhasil direset. Staff wajib mengganti password saat login berikutnya.',
        [
            'staff' => [
                'id' => (int) $staff['id'],
                'name' => $staff['name'],
                'username' => $staff['username'],
                'must_change_password' => true
            ]
        ]
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Staff password reset failed.');

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat mereset password staff.'
    );
}