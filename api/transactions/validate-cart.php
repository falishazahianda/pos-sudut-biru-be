
<?php

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/inventory.php';

requireMethod('POST');

$user = requireCashier();

requireCsrf();

$userId = (int) $user['id'];
$data = getRequestData();

// =====================================================
// 1. VALIDASI SHIFT AKTIF
// =====================================================

$stmt = $pdo->prepare("
    SELECT id
    FROM shifts
    WHERE id = ?
      AND user_id = ?
      AND status = 'aktif'
");

$stmt->execute([
    $user['shift_id'],
    $userId
]);

if (!$stmt->fetch()) {
    sendResponse(
        409,
        'error',
        'Anda harus memiliki shift aktif.',
        ['valid' => false]
    );
}

// =====================================================
// 2. VALIDASI REQUEST
// =====================================================

$items = $data['items'] ?? null;

if (!is_array($items)) {
    sendResponse(
        422,
        'error',
        'Format keranjang tidak valid.',
        ['valid' => false]
    );
}

// Keranjang kosong diizinkan karena kasir
// dapat menghapus seluruh item.

if (empty($items)) {
    sendResponse(
        200,
        'success',
        'Keranjang kosong.',
        [
            'valid' => true,
            'total_qty' => 0,
            'total_harga' => 0,
            'items' => []
        ]
    );
}

if (count($items) > 100) {
    sendResponse(
        422,
        'error',
        'Jumlah item keranjang melebihi batas.',
        ['valid' => false]
    );
}

// =====================================================
// 3. VALIDASI SETIAP ITEM
// =====================================================

try {

    $validatedItems = [];
    $totalHarga = 0;
    $totalQty = 0;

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

        // Ambil data menu dari database

        $menuStmt->execute([$menuId]);

        $menu = $menuStmt->fetch(PDO::FETCH_ASSOC);

        if (!$menu || !(bool) $menu['is_active']) {
            sendResponse(
                409,
                'error',
                'Menu tidak ditemukan atau sudah nonaktif.',
                ['valid' => false]
            );
        }

        // Validasi sugar dan ice modifier

        $sugarLevel = $item['sugar_level'] ?? null;
        $iceLevel = $item['ice_level'] ?? null;

        if (supportsModifier($menu['kategori'])) {

            $sugarLevel = $sugarLevel ?? 'normal';
            $iceLevel = $iceLevel ?? 'normal';

            $allowedLevels = [
                'no',
                'less',
                'normal'
            ];

            if (
                !in_array(
                    $sugarLevel,
                    $allowedLevels,
                    true
                ) ||
                !in_array(
                    $iceLevel,
                    $allowedLevels,
                    true
                )
            ) {
                throw new InvalidArgumentException(
                    'Modifier sugar atau ice tidak valid.'
                );
            }

        } else {

            if (
                $sugarLevel !== null ||
                $iceLevel !== null
            ) {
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

        // Hitung harga berdasarkan database

        $hargaSatuan = (int) $menu['harga'];
        $subtotal = $hargaSatuan * $qty;

        $totalHarga += $subtotal;
        $totalQty += $qty;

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
    // 4. AGREGASI KEBUTUHAN BAHAN SELURUH KERANJANG
    // =================================================

    $requirements = aggregateIngredientRequirements(
        $pdo,
        $validatedItems
    );

    if (empty($requirements)) {
        sendResponse(
            409,
            'error',
            'Menu belum memiliki kebutuhan bahan yang valid.',
            ['valid' => false]
        );
    }

    // =================================================
    // 5. VALIDASI KETERSEDIAAN STOK
    // =================================================

    foreach ($requirements as $ingredient) {

        $required = (float)
            $ingredient['jumlah_dibutuhkan'];

        $available = (float)
            $ingredient['stok_tersedia'];

        if (
            !$ingredient['is_active'] ||
            $required > $available
        ) {
            sendResponse(
                409,
                'error',
                'Stok tidak mencukupi untuk seluruh keranjang.',
                [
                    'valid' => false
                ]
            );
        }
    }

    // =================================================
    // 6. RESPONSE KERANJANG VALID
    // =================================================

    sendResponse(
        200,
        'success',
        'Keranjang valid.',
        [
            'valid' => true,
            'total_qty' => $totalQty,
            'total_harga' => $totalHarga,
            'items' => $validatedItems
        ]
    );

} catch (InvalidArgumentException $e) {

    sendResponse(
        422,
        'error',
        $e->getMessage(),
        ['valid' => false]
    );

} catch (PDOException $e) {

    error_log(
        'Cart validation database error: ' .
        $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat memvalidasi keranjang.',
        ['valid' => false]
    );

} catch (RuntimeException $e) {

    sendResponse(
        409,
        'error',
        'Terdapat menu yang tidak tersedia.',
        ['valid' => false]
    );

} catch (Throwable $e) {

    error_log(
        'Cart validation failed: ' .
        $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat memvalidasi keranjang.',
        ['valid' => false]
    );
}
