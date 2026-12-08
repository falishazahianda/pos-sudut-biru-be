
<?php

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/mail.php';

requireMethod('POST');
requireAdmin();
requireCsrf();

$data = getRequestData();

// 1. Validasi ID staff
$id = filter_var(
    $data['id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$id || $id <= 0) {
    sendResponse(422, 'error', 'ID staff tidak valid.');
}

try {

    // 2. Ambil data staff
    $stmt = $pdo->prepare("
        SELECT id, name, email, role, is_active
        FROM users
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $staff = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$staff || $staff['role'] !== 'kasir') {
        sendResponse(404, 'error', 'Staff tidak ditemukan.');
    }

    if ((int) $staff['is_active'] !== 1) {
        sendResponse(
            409,
            'error',
            'Tidak dapat mereset password staff nonaktif.'
        );
    }

    // 3. Buat token reset
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    $expiry = (int) ($_ENV['RESET_TOKEN_EXPIRY'] ?? 30);

    $expiresAt = date(
        'Y-m-d H:i:s',
        time() + ($expiry * 60)
    );

    // 4. Simpan token dan invalidasi token sebelumnya
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
         SELECT id, role, is_active
         FROM users
         WHERE id = ?
         FOR UPDATE
    ");

   $stmt->execute([$id]);
   $lockedStaff = $stmt->fetch(PDO::FETCH_ASSOC);
   if (
    !$lockedStaff ||
    $lockedStaff['role'] !== 'kasir' ||
    (int) $lockedStaff['is_active'] !== 1)
    {
    $pdo->rollBack();
     sendResponse(404, 'error', 'Staff tidak ditemukan.');
}

    // 5. Batasi permintaan satu kali per menit
    $stmt = $pdo->prepare("
        SELECT id
        FROM password_resets
        WHERE user_id = ?
          AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
        LIMIT 1
    ");

    $stmt->execute([$id]);

    if ($stmt->fetch()) {
        $pdo->rollBack();

        sendResponse(
            429,
            'error',
            'Permintaan reset password terlalu sering. Silakan coba kembali nanti.'
        );
    }

    // 6. Nonaktifkan token sebelumnya
    $stmt = $pdo->prepare("
        UPDATE password_resets
        SET used_at = NOW()
        WHERE user_id = ?
          AND used_at IS NULL
    ");

    $stmt->execute([$id]);

    // 7. Simpan hash token baru
    $stmt = $pdo->prepare("
        INSERT INTO password_resets
        (user_id, token_hash, expires_at)
        VALUES (?, ?, ?)
    ");

    $stmt->execute([
        $id,
        $tokenHash,
        $expiresAt
    ]);

    $resetId = (int) $pdo->lastInsertId();

    $pdo->commit();

    // 8. Buat link reset
    $resetUrl = $_ENV['RESET_PASSWORD_URL'] ?? '';

    if ($resetUrl === '') {
        throw new RuntimeException(
            'RESET_PASSWORD_URL belum dikonfigurasi.'
        );
    }

    $resetLink = $resetUrl
        . '?token=' . urlencode($token);

    // 9. Kirim email
    $emailSent = sendResetPasswordEmail(
        $staff['email'],
        $staff['name'],
        $resetLink
    );

    if (!$emailSent) {
        throw new RuntimeException(
            'Email reset password gagal dikirim.'
        );
    }

    // 10. Response sukses
    sendResponse(
        200,
        'success',
        'Link reset password berhasil dikirim ke email staff.',
        [
            'staff' => [
                'id' => (int) $staff['id'],
                'name' => $staff['name']
            ]
        ]
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Invalidasi token jika email gagal atau proses setelah
    // penyimpanan token mengalami kegagalan.
    if (isset($resetId) && $resetId > 0) {
        try {
            $stmt = $pdo->prepare("
                UPDATE password_resets
                SET used_at = NOW()
                WHERE id = ?
                  AND used_at IS NULL
            ");

            $stmt->execute([$resetId]);

        } catch (Throwable $cleanupError) {
            error_log('Reset token cleanup failed.');
        }
    }

    error_log(
        'Staff password reset request failed: ' .
        $e->getMessage()
);

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat mengirim link reset password.'
    );
}
