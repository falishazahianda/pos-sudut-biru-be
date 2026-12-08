
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('POST');

$user = requireCashier();

requireCsrf();

$userId = (int) $user['id'];
$data = getRequestData();

// =====================================================
// 1. VALIDASI ID TRANSAKSI
// =====================================================

$transactionId = filter_var(
    $data['transaction_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($transactionId === false) {
    sendResponse(
        422,
        'error',
        'ID transaksi tidak valid.'
    );
}

// =====================================================
// 2. MULAI DATABASE TRANSACTION
// =====================================================

try {

    $pdo->beginTransaction();

    // Lock dan validasi akun kasir

    $stmt = $pdo->prepare("
        SELECT
            id,
            username,
            name,
            role,
            is_active,
            shift_id,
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

    // =================================================
    // 3. VALIDASI SHIFT AKTIF
    // =================================================

    $stmt = $pdo->prepare("
        SELECT id
        FROM shifts
        WHERE id = ?
          AND user_id = ?
          AND status = 'aktif'
        FOR UPDATE
    ");

    $stmt->execute([
        $cashier['shift_id'],
        $userId
    ]);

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

    // =================================================
    // 4. LOCK TRANSAKSI
    // =================================================

    $stmt = $pdo->prepare("
        SELECT
            id,
            no_pesanan,
            cashier_name,
            total_harga,
            metode_bayar,
            status
        FROM transactions
        WHERE id = ?
          AND user_id = ?
          AND shift_id = ?
        FOR UPDATE
    ");

    $stmt->execute([
        $transactionId,
        $userId,
        $shiftId
    ]);

    $transaction = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$transaction) {

        $pdo->rollBack();

        sendResponse(
            404,
            'error',
            'Transaksi tidak ditemukan pada shift Anda.'
        );
    }

    // =================================================
    // 5. VALIDASI STATUS TRANSAKSI
    // =================================================

    if ($transaction['status'] === 'lunas') {

        $pdo->rollBack();

        sendResponse(
            409,
            'error',
            'Transaksi yang sudah lunas tidak dapat dibatalkan.'
        );
    }

    $alreadyCancelled =
        $transaction['status'] === 'batal';

    // =================================================
    // 6. UPDATE STATUS TRANSAKSI
    // =================================================

    if (!$alreadyCancelled) {

        $stmt = $pdo->prepare("
            UPDATE transactions
            SET status = 'batal'
            WHERE id = ?
              AND status = 'menunggu_pembayaran'
        ");

        $stmt->execute([$transactionId]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(
                'Status transaksi gagal diperbarui.'
            );
        }
    }

    $pdo->commit();

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Cancel transaction failed: ' .
        $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat membatalkan transaksi.'
    );
}

// =====================================================
// 7. RESPONSE
// =====================================================

sendResponse(
    200,
    'success',
    $alreadyCancelled
        ? 'Transaksi sudah dibatalkan.'
        : 'Transaksi berhasil dibatalkan.',
    [
        'transaction' => [
            'id' => $transactionId,
            'no_pesanan' =>
                $transaction['no_pesanan'],

            'shift_id' => $shiftId,

            'cashier' => [
                'username' => $cashier['username'],
                'name' => $transaction['cashier_name']
            ],

            'total_harga' =>
                (int) $transaction['total_harga'],

            'metode_bayar' =>
                $transaction['metode_bayar'],

            'status' => 'batal'
        ],

        'already_cancelled' => $alreadyCancelled
    ]
);
