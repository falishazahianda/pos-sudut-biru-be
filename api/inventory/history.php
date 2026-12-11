
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('GET');

requireAdmin();

// 1. Ambil query parameter
$inventoryItemId = $_GET['inventory_item_id'] ?? '';
$search = $_GET['search'] ?? '';
$type = $_GET['tipe_perubahan'] ?? '';
if (!in_array($type, ['', 'restock', 'penjualan', 'penyesuaian'], true)) {
    sendResponse(422, 'error', 'Tipe perubahan tidak valid.');
}

// 2. Validasi parameter
if (
    !is_string($inventoryItemId) ||
    !is_string($search)
) {
    sendResponse(422, 'error', 'Parameter tidak valid.');
}

if ($inventoryItemId !== '') {

    $inventoryItemId = filter_var(
        $inventoryItemId,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($inventoryItemId === false) {
        sendResponse(
            422,
            'error',
            'ID inventory tidak valid.'
        );
    }
}

// 3. Query riwayat pemakaian stok
$sql = "
    SELECT
        sm.id,
        sm.inventory_item_id,
        i.nama_item,
        i.satuan,
        sm.user_id,
        COALESCE(t.cashier_name, u.name) AS nama_staf,
        sm.transaction_id,
        t.no_pesanan,
        sm.tipe_perubahan,
        sm.jumlah_perubahan,
        sm.stok_akhir,
        sm.supplier,
        sm.keterangan,
        sm.created_at
    FROM stock_movements sm

    JOIN inventory_items i
        ON i.id = sm.inventory_item_id

    JOIN users u
        ON u.id = sm.user_id

    LEFT JOIN transactions t
        ON t.id = sm.transaction_id

    WHERE 1 = 1
";

$params = [];
if ($type !== '') {
    $sql .= ' AND sm.tipe_perubahan = ?';
    $params[] = $type;
}

// Filter berdasarkan bahan
if ($inventoryItemId !== '') {
    $sql .= " AND sm.inventory_item_id = ?";
    $params[] = $inventoryItemId;
}

// Pencarian berdasarkan nama bahan atau nomor pesanan
if (trim($search) !== '') {

    $sql .= "
        AND (
            i.nama_item LIKE ?
            OR t.no_pesanan LIKE ?
        )
    ";

    $keyword = '%' . trim($search) . '%';

    $params[] = $keyword;
    $params[] = $keyword;
}

$sql .= " ORDER BY sm.created_at DESC, sm.id DESC";

// 4. Eksekusi query
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$movements = $stmt->fetchAll(PDO::FETCH_ASSOC);

$result = [];

// 5. Format response
foreach ($movements as $movement) {

    $jumlahPerubahan =
        (float) $movement['jumlah_perubahan'];

    $stokAkhir =
        (float) $movement['stok_akhir'];

    $result[] = [
        'id' => (int) $movement['id'],

        'inventory_item_id' =>
            (int) $movement['inventory_item_id'],

        'nama_item' => $movement['nama_item'],
        'satuan' => $movement['satuan'],

        'user_id' => (int) $movement['user_id'],
        'nama_staf' => $movement['nama_staf'],

        'transaction_id' =>
            $movement['transaction_id'] !== null
                ? (int) $movement['transaction_id']
                : null,

        'no_pesanan' => $movement['no_pesanan'],

        'tipe_perubahan' =>
            $movement['tipe_perubahan'],

        'stok_awal' => round(
            $stokAkhir - $jumlahPerubahan,
            3
        ),

        'jumlah_perubahan' => $jumlahPerubahan,
        'stok_akhir' => $stokAkhir,

        'supplier' => $movement['supplier'],
        'keterangan' => $movement['keterangan'],
        'created_at' => $movement['created_at']
    ];
}

// 6. Response
sendResponse(
    200,
    'success',
    'Riwayat pergerakan stok berhasil diambil.',
    [
        'movements' => $result,
        'total' => count($result)
    ]
);

