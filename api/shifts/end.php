
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('POST');

$user = requireCashier();

requireCsrf();

$userId = (int) $user['id'];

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

    // 2. Cari shift aktif milik kasir
    $stmt = $pdo->prepare("
        SELECT
            id,
            tanggal,
            jam_mulai
        FROM shifts
        WHERE user_id = ?
          AND status = 'aktif'
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$userId]);

    $shift = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$shift) {

        $pdo->rollBack();

        sendResponse(
            409,
            'error',
            'Anda tidak memiliki shift aktif.'
        );
    }

    $shiftId = (int) $shift['id'];

    // 3. Cek transaksi yang belum dibayar
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM transactions
        WHERE shift_id = ?
          AND status = 'menunggu_pembayaran'
    ");

    $stmt->execute([$shiftId]);

    $pending = (int) $stmt->fetchColumn();

    if ($pending > 0) {

        $pdo->rollBack();

        sendResponse(
            409,
            'error',
            'Selesaikan atau batalkan transaksi sebelum mengakhiri shift.',
            [
                'pending_transactions' => $pending
            ]
        );
    }

    // 4. Hitung ringkasan penjualan shift
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_transactions,

            COALESCE(SUM(total_harga), 0)
                AS total_sales,

            COALESCE(SUM(
                CASE
                    WHEN metode_bayar = 'Tunai'
                    THEN total_harga
                    ELSE 0
                END
            ), 0) AS total_tunai,

            COALESCE(SUM(
                CASE
                    WHEN metode_bayar = 'QRIS'
                    THEN total_harga
                    ELSE 0
                END
            ), 0) AS total_qris

        FROM transactions
        WHERE shift_id = ?
          AND status = 'lunas'
    ");

    $stmt->execute([$shiftId]);

    $summary = $stmt->fetch(PDO::FETCH_ASSOC);

    // 5. Tentukan jam selesai shift
    $now = new DateTimeImmutable(
        'now',
        new DateTimeZone('Asia/Jakarta')
    );

    $jamSelesai = $now->format('H:i:s');

    // 6. Selesaikan shift
    $stmt = $pdo->prepare("
        UPDATE shifts
        SET
            jam_selesai = ?,
            status = 'selesai'
        WHERE id = ?
    ");

    $stmt->execute([
        $jamSelesai,
        $shiftId
    ]);

    // 7. Kosongkan referensi shift aktif kasir
    $stmt = $pdo->prepare("
        UPDATE users
        SET shift_id = NULL
        WHERE id = ?
    ");

    $stmt->execute([$userId]);

    $pdo->commit();

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'End shift failed: ' . $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat mengakhiri shift.'
    );
}

// 8. Response
sendResponse(
    200,
    'success',
    'Shift berhasil diselesaikan.',
    [
        'cashier' => [
            'username' => $cashier['username'],
            'name' => $cashier['name']
        ],

        'has_active_shift' => false,
        'can_transact' => false,

        'shift' => [
            'id' => $shiftId,
            'tanggal' => $shift['tanggal'],
            'jam_mulai' => $shift['jam_mulai'],
            'jam_selesai' => $jamSelesai,
            'status' => 'selesai'
        ],

        'summary' => [
            'total_transactions' =>
                (int) $summary['total_transactions'],

            'total_sales' =>
                (int) $summary['total_sales'],

            'total_tunai' =>
                (int) $summary['total_tunai'],

            'total_qris' =>
                (int) $summary['total_qris']
        ]
    ]
);
