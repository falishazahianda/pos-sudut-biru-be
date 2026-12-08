
<?php

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/inventory.php';

requireMethod('POST');

$user = requireCashier();

requireCsrf();

$userId = (int) $user['id'];
$data = getRequestData();

// =====================================================
// 1. VALIDASI REQUEST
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
        SELECT *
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

    // Proteksi double payment
    if ($transaction['status'] === 'lunas') {

        $pdo->rollBack();

        sendResponse(
            200,
            'success',
            'Transaksi sudah lunas.',
            [
                'transaction' => [
                    'id' => $transactionId,
                    'no_pesanan' =>
                        $transaction['no_pesanan'],
                    'total_harga' =>
                        (int) $transaction['total_harga'],
                    'metode_bayar' =>
                        $transaction['metode_bayar'],
                    'uang_diterima' =>
                        (int) $transaction['uang_diterima'],
                    'kembalian' =>
                        (int) $transaction['kembalian'],
                    'status' => 'lunas',
                    'paid_at' => $transaction['paid_at']
                ],
                'already_paid' => true
            ]
        );
    }

    if (
        $transaction['status'] !==
        'menunggu_pembayaran'
    ) {
        $pdo->rollBack();

        sendResponse(
            409,
            'error',
            'Transaksi tidak dapat dibayar.'
        );
    }

    // =================================================
    // 5. VALIDASI PEMBAYARAN
    // =================================================

    $totalHarga = (int) $transaction['total_harga'];
    $metodeBayar = $transaction['metode_bayar'];

    $uangDiterima = 0;
    $kembalian = 0;

    if ($metodeBayar === 'Tunai') {

        $uangDiterima = filter_var(
            $data['uang_diterima'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($uangDiterima === false) {
            throw new InvalidArgumentException(
                'Nominal uang diterima tidak valid.'
            );
        }

        if ($uangDiterima < $totalHarga) {

            $pdo->rollBack();

            sendResponse(
                422,
                'error',
                'Uang diterima kurang dari total pembayaran.',
                [
                    'total_harga' => $totalHarga,
                    'uang_diterima' => $uangDiterima,
                    'kekurangan' =>
                        $totalHarga - $uangDiterima
                ]
            );
        }

        $kembalian = $uangDiterima - $totalHarga;

    } elseif ($metodeBayar === 'QRIS') {

        // QRIS simulasi, bukan payment gateway.
        $uangDiterima = $totalHarga;
        $kembalian = 0;

    } else {

        throw new InvalidArgumentException(
            'Metode pembayaran tidak valid.'
        );
    }

    // =================================================
    // 6. AMBIL DETAIL PESANAN
    // =================================================

    $stmt = $pdo->prepare("
        SELECT
            menu_id,
            nama_menu,
            qty,
            harga_satuan,
            subtotal,
            sugar_level,
            ice_level,
            catatan_barista
        FROM transaction_items
        WHERE transaction_id = ?
        ORDER BY id ASC
    ");

    $stmt->execute([$transactionId]);

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($items)) {
        throw new RuntimeException(
            'Detail transaksi tidak tersedia.'
        );
    }

    // =================================================
    // 7. HITUNG ULANG KEBUTUHAN BAHAN
    // =================================================

    try {

        $requirements =
            aggregateIngredientRequirements(
                $pdo,
                $items
            );

    } catch (PDOException $e) {

        throw $e;

    } catch (RuntimeException $e) {

        $pdo->rollBack();

        sendResponse(
            409,
            'error',
            'Pesanan tidak dapat diproses: ' .
                $e->getMessage()
        );
    }

    if (empty($requirements)) {

        $pdo->rollBack();

        sendResponse(
            409,
            'error',
            'Kebutuhan bahan tidak tersedia.'
        );
    }

    // Urutkan ID bahan agar locking konsisten
    usort(
        $requirements,
        function ($a, $b) {
            return $a['inventory_item_id']
                <=> $b['inventory_item_id'];
        }
    );

    // =================================================
    // 8. LOCK DAN VALIDASI STOK TERBARU
    // =================================================

    $stockStmt = $pdo->prepare("
        SELECT
            id,
            nama_item,
            satuan,
            stok,
            is_active
        FROM inventory_items
        WHERE id = ?
        FOR UPDATE
    ");

    $insufficientItems = [];
    $stockUpdates = [];

    foreach ($requirements as $ingredient) {

        $inventoryId =
            (int) $ingredient['inventory_item_id'];

        $required = round(
            (float) $ingredient['jumlah_dibutuhkan'],
            3
        );

        if ($required <= 0) {
            continue;
        }

        $stockStmt->execute([$inventoryId]);

        $stock = $stockStmt->fetch(PDO::FETCH_ASSOC);

        if (!$stock) {
            throw new RuntimeException(
                'Data inventory tidak ditemukan.'
            );
        }

        // Gunakan stok terbaru dari baris yang dikunci
        $stokAwal = (float) $stock['stok'];

        if (
            !(bool) $stock['is_active'] ||
            $required > $stokAwal
        ) {
            $insufficientItems[] = [
                'nama_item' => $stock['nama_item'],
                'satuan' => $stock['satuan'],
                'dibutuhkan' => $required,
                'tersedia' => $stokAwal
            ];

            continue;
        }

        $stokAkhir = round(
            $stokAwal - $required,
            3
        );

        $stockUpdates[] = [
            'inventory_item_id' => $inventoryId,
            'nama_item' => $stock['nama_item'],
            'satuan' => $stock['satuan'],
            'stok_awal' => $stokAwal,
            'jumlah_perubahan' => -$required,
            'stok_akhir' => $stokAkhir
        ];
    }

    if (!empty($insufficientItems)) {

        $pdo->rollBack();

        sendResponse(
            409,
            'error',
            'Stok tidak mencukupi untuk menyelesaikan pembayaran.',
            [
                'insufficient_items' =>
                    $insufficientItems
            ]
        );
    }

    // =================================================
    // 9. KURANGI STOK
    // =================================================

    $updateStockStmt = $pdo->prepare("
        UPDATE inventory_items
        SET stok = ?
        WHERE id = ?
    ");

    // =================================================
    // 10. CATAT STOCK MOVEMENTS
    // =================================================

    $movementStmt = $pdo->prepare("
        INSERT INTO stock_movements (
            inventory_item_id,
            user_id,
            transaction_id,
            tipe_perubahan,
            jumlah_perubahan,
            stok_akhir,
            keterangan
        )
        VALUES (
            ?, ?, ?, 'penjualan', ?, ?, ?
        )
    ");

    foreach ($stockUpdates as $stockUpdate) {

        $updateStockStmt->execute([
            $stockUpdate['stok_akhir'],
            $stockUpdate['inventory_item_id']
        ]);

        $movementStmt->execute([
            $stockUpdate['inventory_item_id'],
            $userId,
            $transactionId,
            $stockUpdate['jumlah_perubahan'],
            $stockUpdate['stok_akhir'],
            'Pemakaian bahan penjualan ' .
                $transaction['no_pesanan']
        ]);
    }

    // =================================================
    // 11. UPDATE TRANSAKSI MENJADI LUNAS
    // =================================================

    $now = new DateTimeImmutable(
        'now',
        new DateTimeZone('Asia/Jakarta')
    );

    $paidAt = $now->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare("
        UPDATE transactions
        SET
            uang_diterima = ?,
            kembalian = ?,
            status = 'lunas',
            paid_at = ?
        WHERE id = ?
          AND status = 'menunggu_pembayaran'
    ");

    $stmt->execute([
        $uangDiterima,
        $kembalian,
        $paidAt,
        $transactionId
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'Status transaksi gagal diperbarui.'
        );
    }

    // Semua proses berhasil
    $pdo->commit();

} catch (InvalidArgumentException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    sendResponse(
        422,
        'error',
        $e->getMessage()
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Confirm payment failed: ' . $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat memproses pembayaran.'
    );
}

// =====================================================
// 12. RESPONSE
// =====================================================

sendResponse(
    200,
    'success',
    'Pembayaran berhasil.',
    [
        'transaction' => [
            'id' => $transactionId,
            'no_pesanan' => $transaction['no_pesanan'],
            'shift_id' => $shiftId,

            'cashier' => [
                'username' => $cashier['username'],
                'name' => $transaction['cashier_name']
            ],

            'total_harga' => $totalHarga,
            'metode_bayar' => $metodeBayar,
            'uang_diterima' => $uangDiterima,
            'kembalian' => $kembalian,
            'status' => 'lunas',
            'paid_at' => $paidAt
        ],

        'already_paid' => false
    ]
);
