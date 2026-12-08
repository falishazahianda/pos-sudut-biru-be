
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

$metodeBayar = $data['metode_bayar'] ?? null;
$items = $data['items'] ?? null;

if (!in_array($metodeBayar, ['QRIS', 'Tunai'], true)) {
    sendResponse(
        422,
        'error',
        'Metode pembayaran tidak valid.'
    );
}

if (!is_array($items) || empty($items)) {
    sendResponse(
        422,
        'error',
        'Keranjang tidak boleh kosong.'
    );
}

if (count($items) > 100) {
    sendResponse(
        422,
        'error',
        'Jumlah item keranjang melebihi batas.'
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
            'Anda harus memiliki shift aktif untuk melakukan transaksi.'
        );
    }

    $shiftId = (int) $shift['id'];

    // =================================================
    // 4. VALIDASI SETIAP ITEM KERANJANG
    // =================================================

    $validatedItems = [];
    $totalHarga = 0;

    $menuStmt = $pdo->prepare("
        SELECT
            id,
            kode_menu,
            nama_menu,
            kategori,
            harga,
            is_active
        FROM menus
        WHERE id = ?
        LIMIT 1
    ");

    foreach ($items as $item) {

        if (!is_array($item)) {
            throw new InvalidArgumentException(
                'Format item keranjang tidak valid.'
            );
        }

        $menuId = filter_var(
            $item['menu_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        $qty = filter_var(
            $item['qty'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 999
                ]
            ]
        );

        if ($menuId === false || $qty === false) {
            throw new InvalidArgumentException(
                'ID menu atau quantity tidak valid.'
            );
        }

        // Ambil menu dan harga dari database
        $menuStmt->execute([$menuId]);

        $menu = $menuStmt->fetch(PDO::FETCH_ASSOC);

        if (!$menu || !(bool) $menu['is_active']) {
            throw new InvalidArgumentException(
                'Menu tidak ditemukan atau sudah nonaktif.'
            );
        }

        // Validasi modifier
        $sugarLevel = $item['sugar_level'] ?? null;
        $iceLevel = $item['ice_level'] ?? null;

        if (supportsModifier($menu['kategori'])) {

            $sugarLevel = $sugarLevel ?? 'normal';
            $iceLevel = $iceLevel ?? 'normal';

            $allowedLevels = ['no', 'less', 'normal'];

            if (
                !in_array($sugarLevel, $allowedLevels, true) ||
                !in_array($iceLevel, $allowedLevels, true)
            ) {
                throw new InvalidArgumentException(
                    'Modifier sugar atau ice tidak valid.'
                );
            }

        } else {

            // Bakery tidak mendukung modifier
            if ($sugarLevel !== null || $iceLevel !== null) {
                throw new InvalidArgumentException(
                    'Menu bakery tidak mendukung sugar atau ice modifier.'
                );
            }
        }

        // Validasi catatan barista
        $catatan = $item['catatan_barista'] ?? null;

        if ($catatan !== null) {

            if (!is_string($catatan)) {
                throw new InvalidArgumentException(
                    'Format catatan barista tidak valid.'
                );
            }

            $catatan = trim($catatan);

            if (mb_strlen($catatan) > 64) {
                throw new InvalidArgumentException(
                    'Catatan barista maksimal 64 karakter.'
                );
            }

            if ($catatan === '') {
                $catatan = null;
            }
        }

        // Harga dihitung oleh backend
        $hargaSatuan = (int) $menu['harga'];
        $subtotal = $hargaSatuan * $qty;

        $totalHarga += $subtotal;

        $validatedItems[] = [
            'menu_id' => (int) $menu['id'],
            'kode_menu' => $menu['kode_menu'],
            'nama_menu' => $menu['nama_menu'],
            'qty' => $qty,
            'harga_satuan' => $hargaSatuan,
            'subtotal' => $subtotal,
            'sugar_level' => $sugarLevel,
            'ice_level' => $iceLevel,
            'catatan_barista' => $catatan
        ];
    }

    // =================================================
    // 5. AGREGASI KEBUTUHAN BAHAN
    // =================================================

    try {

        $requirements = aggregateIngredientRequirements(
            $pdo,
            $validatedItems
        );

    } catch (PDOException $e) {

        throw $e;

    } catch (RuntimeException $e) {

        $pdo->rollBack();

        sendResponse(
            409,
            'error',
            'Menu tidak tersedia: ' . $e->getMessage()
        );
    }

    $insufficientItems = [];

    foreach ($requirements as $ingredient) {

        $required = (float)
            $ingredient['jumlah_dibutuhkan'];

        $available = (float)
            $ingredient['stok_tersedia'];

        if (
            !$ingredient['is_active'] ||
            $required > $available
        ) {
            $insufficientItems[] = [
                'nama_item' => $ingredient['nama_item'],
                'satuan' => $ingredient['satuan'],
                'dibutuhkan' => $required,
                'tersedia' => $available
            ];
        }
    }

    if (!empty($insufficientItems)) {

        $pdo->rollBack();

        sendResponse(
            409,
            'error',
            'Stok tidak mencukupi untuk seluruh keranjang.',
            [
                'insufficient_items' => $insufficientItems
            ]
        );
    }

    // =================================================
    // 6. GENERATE NOMOR PESANAN
    // =================================================

    $noPesanan = 'SB-' .
        date('ymd') . '-' .
        strtoupper(bin2hex(random_bytes(5)));

    // =================================================
    // 7. SIMPAN TRANSAKSI
    // =================================================

    $stmt = $pdo->prepare("
        INSERT INTO transactions (
            no_pesanan,
            shift_id,
            user_id,
            cashier_name,
            total_harga,
            metode_bayar,
            status
        )
        VALUES (
            ?, ?, ?, ?, ?, ?,
            'menunggu_pembayaran'
        )
    ");

    $stmt->execute([
        $noPesanan,
        $shiftId,
        $userId,
        $cashier['name'],
        $totalHarga,
        $metodeBayar
    ]);

    $transactionId = (int) $pdo->lastInsertId();

    // =================================================
    // 8. SIMPAN DETAIL TRANSAKSI
    // =================================================

    $stmt = $pdo->prepare("
        INSERT INTO transaction_items (
            transaction_id,
            menu_id,
            nama_menu,
            qty,
            harga_satuan,
            subtotal,
            sugar_level,
            ice_level,
            catatan_barista
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($validatedItems as $item) {

        $stmt->execute([
            $transactionId,
            $item['menu_id'],
            $item['nama_menu'],
            $item['qty'],
            $item['harga_satuan'],
            $item['subtotal'],
            $item['sugar_level'],
            $item['ice_level'],
            $item['catatan_barista']
        ]);
    }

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
        'Checkout failed: ' . $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat membuat transaksi.'
    );
}

// =====================================================
// 9. RESPONSE
// =====================================================

sendResponse(
    201,
    'success',
    'Checkout berhasil.',
    [
        'transaction' => [
            'id' => $transactionId,
            'no_pesanan' => $noPesanan,
            'shift_id' => $shiftId,

            'cashier' => [
                'username' => $cashier['username'],
                'name' => $cashier['name']
            ],

            'total_harga' => $totalHarga,
            'metode_bayar' => $metodeBayar,
            'uang_diterima' => 0,
            'kembalian' => 0,
            'status' => 'menunggu_pembayaran',
            'items' => $validatedItems
        ]
    ]
);
