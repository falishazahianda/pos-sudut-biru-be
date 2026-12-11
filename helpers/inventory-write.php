<?php

// DECIMAL(14,3): 11 digit integer + 3 digit desimal.
function inventoryDecimal(mixed $value, bool $allowZero = false, bool $whole = false): string
{
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        throw new InvalidArgumentException('Jumlah harus berupa angka.');
    }
    $number = trim((string) $value);
    if (!preg_match('/\A[0-9]{1,11}(?:\.[0-9]{1,3})?\z/', $number)) {
        throw new InvalidArgumentException('Jumlah tidak valid; maksimal 11 digit dan 3 desimal.');
    }
    if ((!$allowZero && (float) $number <= 0) || ($whole && floor((float) $number) !== (float) $number)) {
        throw new InvalidArgumentException('Jumlah harus positif (atau nol jika diizinkan); pcs wajib bilangan bulat.');
    }
    return $number;
}

function inventoryId(mixed $value): int
{
    if (!is_int($value) && !is_string($value)) {
        throw new InvalidArgumentException('ID bahan tidak valid.');
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    if ($id === false) throw new InvalidArgumentException('ID bahan tidak valid.');
    return $id;
}

// Pemetaan nama kanonik dari seed ke ID aktual, tidak mengandalkan urutan INSERT.
function resolveRecipeRows(PDO $pdo, mixed $input, string $category): array
{
    if (is_string($input)) {
        $input = json_decode($input, true);
    }
    if (!is_array($input) || !array_is_list($input) || count($input) < 1 || count($input) > 100) {
        throw new InvalidArgumentException('Resep wajib berisi 1 sampai 100 bahan.');
    }
    $amounts = [];
    foreach ($input as $row) {
        if (!is_array($row)) {
            throw new InvalidArgumentException('Format bahan resep tidak valid.');
        }
        $id = inventoryId($row['inventory_item_id'] ?? null);
        if (isset($amounts[$id])) {
            throw new InvalidArgumentException('ID bahan tidak valid atau bahan duplikat.');
        }
        $amounts[$id] = inventoryDecimal($row['jumlah_bahan'] ?? null);
    }
    $modifierIds = [];
    if (supportsModifier($category)) {
        $stmt = $pdo->query("SELECT id, nama_item FROM inventory_items WHERE nama_item IN ('Sugar', 'Ice Cube')");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $modifierIds[(int) $item['id']] = strtolower($item['nama_item']) === 'sugar' ? 'sugar' : 'ice';
        }
    }
    ksort($amounts);
    $stmt = $pdo->prepare('SELECT id, nama_item, satuan, is_active FROM inventory_items WHERE id = ? FOR UPDATE');
    $result = [];
    $hasFixed = false;
    foreach ($amounts as $id => $qty) {
        $stmt->execute([$id]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$item || !(bool) $item['is_active']) {
            throw new InvalidArgumentException('Bahan resep tidak ditemukan atau nonaktif.');
        }
        $qty = inventoryDecimal($qty, false, $item['satuan'] === 'pcs');
        $modifier = $modifierIds[$id] ?? 'none';
        $hasFixed = $hasFixed || $modifier === 'none';
        $result[] = ['inventory_item_id' => $id, 'jumlah_bahan' => $qty, 'modifier_type' => $modifier];
    }
    // Mencegah resep yang seluruh kebutuhannya menjadi nol saat no sugar/no ice.
    if (!$hasFixed) {
        throw new InvalidArgumentException('Resep harus memiliki minimal satu bahan dengan takaran tetap.');
    }
    return $result;
}

function insertRecipeRows(PDO $pdo, int $menuId, array $rows): void
{
    $stmt = $pdo->prepare('INSERT INTO recipes (menu_id, inventory_item_id, jumlah_bahan, modifier_type) VALUES (?, ?, ?, ?)');
    foreach ($rows as $row) {
        $stmt->execute([$menuId, $row['inventory_item_id'], $row['jumlah_bahan'], $row['modifier_type']]);
    }
}

function recordStockIn(PDO $pdo, int $itemId, int $userId, string $amount, string $balance, ?string $supplier, string $note): void
{
    $stmt = $pdo->prepare("INSERT INTO stock_movements (inventory_item_id, user_id, transaction_id, tipe_perubahan, jumlah_perubahan, stok_akhir, supplier, keterangan) VALUES (?, ?, NULL, 'restock', ?, ?, ?, ?)");
    $stmt->execute([$itemId, $userId, $amount, $balance, $supplier, $note]);
}

function inventoryItemResponse(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT id, nama_item, tipe, satuan, stok, minimum_stok, updated_at FROM inventory_items WHERE id = ?');
    $stmt->execute([$id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    $item['id'] = (int) $item['id'];
    $item['stok'] = (float) $item['stok'];
    $item['minimum_stok'] = (float) $item['minimum_stok'];
    $item['status_stok'] = getInventoryStatus($item['stok'], $item['minimum_stok']);
    return $item;
}
