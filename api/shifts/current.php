
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod(['GET', 'POST']);

$user = requireCashier();

$userId = (int) $user['id'];
$method = $_SERVER['REQUEST_METHOD'];

// =====================================================
// GET — CURRENT SHIFT
// =====================================================

if ($method === 'GET') {

    $stmt = $pdo->query("
        SELECT
            s.id,
            s.user_id,
            s.tanggal,
            s.jam_mulai,
            s.jam_selesai,
            s.status,
            u.username,
            u.name
        FROM shifts s
        JOIN users u ON u.id = s.user_id
        WHERE s.status = 'aktif'
        LIMIT 1
    ");

    $shift = $stmt->fetch(PDO::FETCH_ASSOC);

    $isOwnShift = $shift &&
        (int) $shift['user_id'] === $userId;

    sendResponse(
        200,
        'success',
        'Status shift berhasil diambil.',
        [
            'cashier' => [
                'username' => $user['username'],
                'name' => $user['name']
            ],

            'has_active_shift' => (bool) $isOwnShift,

            'outlet_has_active_shift' => (bool) $shift,

            'can_start_shift' => !$shift,

            'can_transact' => (bool) $isOwnShift,

            'shift' => $isOwnShift ? [
                'id' => (int) $shift['id'],
                'tanggal' => $shift['tanggal'],
                'jam_mulai' => $shift['jam_mulai'],
                'jam_selesai' => $shift['jam_selesai'],
                'status' => $shift['status']
            ] : null,

            'active_cashier' => $shift ? [
                'username' => $shift['username'],
                'name' => $shift['name']
            ] : null
        ]
    );
}

// =====================================================
// POST — START SHIFT
// =====================================================

requireCsrf();

try {

    $pdo->beginTransaction();

    // 1. Lock dan validasi akun kasir
    $stmt = $pdo->prepare("
        SELECT
            id,
            username,
            name,
            role,
            is_active,
            session_version
        FROM users
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$userId]);

    $cashier = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$cashier ||
        !(bool) $cashier['is_active'] ||
        $cashier['role'] !== 'kasir' ||
        (int) $cashier['session_version'] !==
            (int) $user['session_version']
    ) {
        $pdo->rollBack();

        sendResponse(
            401,
            'error',
            'Session kasir tidak valid.'
        );
    }

    // 2. Cek shift aktif seluruh sistem
    $stmt = $pdo->query("
        SELECT
            s.id,
            s.user_id,
            u.username,
            u.name
        FROM shifts s
        JOIN users u ON u.id = s.user_id
        WHERE s.status = 'aktif'
        LIMIT 1
    ");

    $activeShift = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($activeShift) {

        $pdo->rollBack();

        $message =
            (int) $activeShift['user_id'] === $userId
                ? 'Anda masih memiliki shift aktif.'
                : 'Kasir lain masih menjalankan shift.';

        sendResponse(
            409,
            'error',
            $message,
            [
                'active_cashier' => [
                    'username' => $activeShift['username'],
                    'name' => $activeShift['name']
                ]
            ]
        );
    }

    // 3. Tentukan tanggal dan jam mulai
    $now = new DateTimeImmutable(
        'now',
        new DateTimeZone('Asia/Jakarta')
    );

    $tanggal = $now->format('Y-m-d');
    $jamMulai = $now->format('H:i:s');

    // 4. Buat shift baru
    $stmt = $pdo->prepare("
        INSERT INTO shifts (
            user_id,
            tanggal,
            jam_mulai,
            status
        )
        VALUES (?, ?, ?, 'aktif')
    ");

    $stmt->execute([
        $userId,
        $tanggal,
        $jamMulai
    ]);

    $shiftId = (int) $pdo->lastInsertId();

    // 5. Update shift aktif pengguna
    $stmt = $pdo->prepare("
        UPDATE users
        SET shift_id = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $shiftId,
        $userId
    ]);

    $pdo->commit();

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Proteksi jika dua kasir start bersamaan
    if (
        $e instanceof PDOException &&
        (int) ($e->errorInfo[1] ?? 0) === 1062
    ) {
        sendResponse(
            409,
            'error',
            'Sudah terdapat shift aktif.'
        );
    }

    error_log(
        'Start shift failed: ' . $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat memulai shift.'
    );
}

// 6. Response
sendResponse(
    201,
    'success',
    'Shift berhasil dimulai.',
    [
        'cashier' => [
            'username' => $cashier['username'],
            'name' => $cashier['name']
        ],

        'has_active_shift' => true,
        'outlet_has_active_shift' => true,
        'can_start_shift' => false,
        'can_transact' => true,

        'shift' => [
            'id' => $shiftId,
            'tanggal' => $tanggal,
            'jam_mulai' => $jamMulai,
            'jam_selesai' => null,
            'status' => 'aktif'
        ],

        'active_cashier' => [
            'username' => $cashier['username'],
            'name' => $cashier['name']
        ]
    ]
);
