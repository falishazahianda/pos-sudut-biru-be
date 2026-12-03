
<?php

/**
 * Menentukan apakah kategori menu mendukung modifier.
 */
function supportsModifier(string $category): bool
{
    return in_array(
        $category,
        ['Coffee', 'Non-Coffee'],
        true
    );
}


/**
 * Mengubah level modifier menjadi faktor pengali.
 */
function getModifierFactor(string $level): float
{
    $factors = [
        'no'     => 0.0,
        'less'   => 0.6,
        'normal' => 1.0
    ];

    if (!array_key_exists($level, $factors)) {
        throw new InvalidArgumentException(
            'Level modifier tidak valid.'
        );
    }

    return $factors[$level];
}


/**
 * Mengambil seluruh komposisi resep suatu menu.
 */
function getMenuRecipe(PDO $pdo, int $menuId): array
{
    $stmt = $pdo->prepare("
        SELECT
            r.inventory_item_id,
            r.jumlah_bahan,
            r.modifier_type,
            i.nama_item,
            i.satuan,
            i.stok,
            i.is_active
        FROM recipes r
        JOIN inventory_items i
            ON i.id = r.inventory_item_id
        WHERE r.menu_id = ?
        ORDER BY r.inventory_item_id
    ");

    $stmt->execute([$menuId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/**
 * Menghitung kebutuhan bahan suatu menu.
 */
function calculateIngredientRequirements(
    PDO $pdo,
    int $menuId,
    int $qty = 1,
    ?string $sugarLevel = null,
    ?string $iceLevel = null
): array {

    if ($qty < 1 || $qty > 999) {
        throw new InvalidArgumentException(
            'Quantity tidak valid.'
        );
    }

    // Ambil informasi kategori menu.
    $stmt = $pdo->prepare("
        SELECT kategori, is_active
        FROM menus
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$menuId]);

    $menu = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$menu || !(bool) $menu['is_active']) {
        throw new RuntimeException(
            'Menu tidak tersedia.'
        );
    }

    // Validasi modifier berdasarkan kategori.
    if (supportsModifier($menu['kategori'])) {

        $sugarLevel = $sugarLevel ?? 'normal';
        $iceLevel = $iceLevel ?? 'normal';

        $sugarFactor = getModifierFactor($sugarLevel);
        $iceFactor = getModifierFactor($iceLevel);

    } else {

        if ($sugarLevel !== null || $iceLevel !== null) {
            throw new InvalidArgumentException(
                'Menu tidak mendukung sugar atau ice modifier.'
            );
        }

        $sugarFactor = 1.0;
        $iceFactor = 1.0;
    }

    $recipe = getMenuRecipe($pdo, $menuId);

    if (empty($recipe)) {
        throw new RuntimeException(
            'Menu belum memiliki resep SOP.'
        );
    }

    $requirements = [];

    foreach ($recipe as $ingredient) {

        $factor = 1.0;

        if ($ingredient['modifier_type'] === 'sugar') {
            $factor = $sugarFactor;
        }

        if ($ingredient['modifier_type'] === 'ice') {
            $factor = $iceFactor;
        }

        $required = round(
            (float) $ingredient['jumlah_bahan']
            * $factor
            * $qty,
            3
        );

        // Bahan dengan penggunaan 0 tidak dikurangi.
        if ($required <= 0) {
            continue;
        }

        $requirements[] = [
            'inventory_item_id' =>
                (int) $ingredient['inventory_item_id'],

            'nama_item' => $ingredient['nama_item'],

            'satuan' => $ingredient['satuan'],

            'jumlah_dibutuhkan' => $required,

            'stok_tersedia' => (float) $ingredient['stok'],

            'is_active' => (bool) $ingredient['is_active']
        ];
    }

    return $requirements;
}


/**
 * Menghitung maksimum porsi yang dapat dijual.
 */
function getMenuAvailability(
    PDO $pdo,
    int $menuId,
    ?string $sugarLevel = null,
    ?string $iceLevel = null
): array {

    try {

        $requirements = calculateIngredientRequirements(
            $pdo,
            $menuId,
            1,
            $sugarLevel,
            $iceLevel
        );

    } catch (RuntimeException $e) {

        // Jangan menyembunyikan kegagalan database.
        if ($e instanceof PDOException) {
            throw $e;
        }

        return [
            'available' => false,
            'max_qty' => 0,
            'limiting_item' => null,
            'reason' => $e->getMessage()
        ];
    }

    $maxQty = PHP_INT_MAX;
    $limitingItem = null;

    foreach ($requirements as $ingredient) {

        if (!$ingredient['is_active']) {

            $possibleQty = 0;

        } else {

            $possibleQty = (int) floor(
                $ingredient['stok_tersedia']
                / $ingredient['jumlah_dibutuhkan']
            );
        }

        if ($possibleQty < $maxQty) {

            $maxQty = $possibleQty;

            $limitingItem = $ingredient['nama_item'];
        }
    }

    if ($maxQty === PHP_INT_MAX) {
        $maxQty = 0;
    }

    return [
        'available' => $maxQty > 0,
        'max_qty' => $maxQty,
        'limiting_item' => $limitingItem,
        'reason' => $maxQty > 0
            ? null
            : 'Bahan tidak mencukupi.'
    ];
}


/**
 * Menggabungkan kebutuhan bahan seluruh keranjang.
 *
 * Digunakan pada checkout dan confirm payment.
 * Input items harus sudah divalidasi oleh endpoint.
 */
function aggregateIngredientRequirements(
    PDO $pdo,
    array $items
): array {

    $aggregated = [];

    foreach ($items as $item) {

        $requirements = calculateIngredientRequirements(
            $pdo,
            $item['menu_id'],
            $item['qty'],
            $item['sugar_level'] ?? null,
            $item['ice_level'] ?? null
        );

        foreach ($requirements as $ingredient) {

            $id = $ingredient['inventory_item_id'];

            if (!isset($aggregated[$id])) {

                $aggregated[$id] = $ingredient;

            } else {

                $aggregated[$id]['jumlah_dibutuhkan'] =
                    round(
                        $aggregated[$id]['jumlah_dibutuhkan']
                        + $ingredient['jumlah_dibutuhkan'],
                        3
                    );
            }
        }
    }

    // Urutan konsisten untuk kebutuhan row locking nanti.
    ksort($aggregated);

    return array_values($aggregated);
}


/**
 * Menentukan status stok inventory.
 */
function getInventoryStatus(
    float $stock,
    float $minimumStock
): string {

    if ($stock <= 0) {
        return 'habis';
    }

    if ($stock <= $minimumStock) {
        return 'menipis';
    }

    return 'tersedia';
}
