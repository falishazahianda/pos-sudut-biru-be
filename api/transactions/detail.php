
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('GET');

$user = requireLogin();

// =====================================================
// 1. VALIDASI ID TRANSAKSI
// =====================================================

$transactionId = filter_var(
    $_GET['transaction_id'] ?? null,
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
// 2. AMBIL DATA TRANSAKSI
// =====================================================

$sql = "
    SELECT
        t.id,
        t.no_pesanan,
        t.shift_id,
        t.user_id,
        t.cashier_name,
        u.username,
        t.total_harga,
        t.metode_bayar,
        t.uang_diterima,
        t.kembalian,
        t.status,
        t.created_at,
        t.paid_at,
        t.updated_at
    FROM transactions t
    JOIN users u ON u.id = t.user_id
    WHERE t.id = ?
";

$params = [$transactionId];

// Kasir hanya dapat mengakses transaksi miliknya.
if ($user['role'] === 'kasir') {

    $sql .= " AND t.user_id = ?";
    $params[] = (int) $user['id'];

} elseif ($user['role'] !== 'admin') {

    sendResponse(
        403,
        'error',
        'Anda tidak memiliki hak akses.'
    );
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$transaction = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$transaction) {
    sendResponse(
        404,
        'error',
        'Transaksi tidak ditemukan.'
    );
}

// =====================================================
// 3. AMBIL DETAIL ITEM TRANSAKSI
// =====================================================

$stmt = $pdo->prepare("
    SELECT
        id,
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

$result = [];
$totalQty = 0;

foreach ($items as $item) {

    $qty = (int) $item['qty'];

    $totalQty += $qty;

    $result[] = [
        'id' => (int) $item['id'],
        'menu_id' => (int) $item['menu_id'],
        'nama_menu' => $item['nama_menu'],
        'qty' => $qty,
        'harga_satuan' => (int) $item['harga_satuan'],
        'subtotal' => (int) $item['subtotal'],
        'sugar_level' => $item['sugar_level'],
        'ice_level' => $item['ice_level'],
        'catatan_barista' => $item['catatan_barista']
    ];
}

// =====================================================
// 4. INFORMASI STRUK
// =====================================================

$canPrintReceipt =
    $transaction['status'] === 'lunas';

// =====================================================
// 5. RESPONSE
// =====================================================

sendResponse(
    200,
    'success',
    'Detail transaksi berhasil diambil.',
    [
        'transaction' => [

            'id' => (int) $transaction['id'],

            'no_pesanan' =>
                $transaction['no_pesanan'],

            'shift_id' =>
                $transaction['shift_id'] !== null
                    ? (int) $transaction['shift_id']
                    : null,

            'outlet' => 'Pondok Labu',

            'cashier' => [
                'username' => $transaction['username'],
                'name' => $transaction['cashier_name']
            ],

            'total_qty' => $totalQty,

            'total_harga' =>
                (int) $transaction['total_harga'],

            'metode_bayar' =>
                $transaction['metode_bayar'],

            'uang_diterima' =>
                (int) $transaction['uang_diterima'],

            'kembalian' =>
                (int) $transaction['kembalian'],

            'status' => $transaction['status'],

            'created_at' => $transaction['created_at'],
            'paid_at' => $transaction['paid_at'],
            'updated_at' => $transaction['updated_at'],

            'can_print_receipt' => $canPrintReceipt,

            'items' => $result
        ]
    ]
);
