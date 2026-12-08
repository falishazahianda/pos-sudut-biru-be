
<?php

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/inventory.php';

requireMethod('GET');

requireAdmin();

// 1. Ambil parameter pencarian dan filter
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';

if (!is_string($search) || !is_string($status)) {
    sendResponse(422, 'error', 'Parameter tidak valid.');
}

if (!in_array(
    $status,
    ['', 'tersedia', 'menipis', 'habis'],
    true
)) {
    sendResponse(422, 'error', 'Filter status tidak valid.');
}

// 2. Query inventory
$sql = "
    SELECT
        id,
        nama_item,
        tipe,
        satuan,
        stok,
        minimum_stok,
        updated_at
    FROM inventory_items
    WHERE is_active = 1
";

$params = [];

if (trim($search) !== '') {
    $sql .= " AND nama_item LIKE ?";
    $params[] = '%' . trim($search) . '%';
}

$sql .= " ORDER BY nama_item ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$result = [];

$summary = [
    'total_items' => 0,
    'tersedia' => 0,
    'menipis' => 0,
    'habis' => 0
];

// 3. Hitung status setiap item
foreach ($items as $item) {

    $stock = (float) $item['stok'];
    $minimumStock = (float) $item['minimum_stok'];

    $stockStatus = getInventoryStatus(
        $stock,
        $minimumStock
    );

    $summary['total_items']++;
    $summary[$stockStatus]++;

    // Filter berdasarkan status stok
    if ($status !== '' && $status !== $stockStatus) {
        continue;
    }

    $result[] = [
        'id' => (int) $item['id'],
        'nama_item' => $item['nama_item'],
        'tipe' => $item['tipe'],
        'satuan' => $item['satuan'],
        'stok' => $stock,
        'minimum_stok' => $minimumStock,
        'status_stok' => $stockStatus,
        'updated_at' => $item['updated_at']
    ];
}

// 4. Response
sendResponse(
    200,
    'success',
    'Data inventory berhasil diambil.',
    [
        'items' => $result,
        'total' => count($result),
        'summary' => $summary
    ]
);
