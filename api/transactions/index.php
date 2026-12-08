
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('GET');

$user = requireLogin();

$userId = (int) $user['id'];
$role = $user['role'];

// =====================================================
// 1. VALIDASI ROLE
// =====================================================

if (!in_array($role, ['admin', 'kasir'], true)) {
    sendResponse(
        403,
        'error',
        'Anda tidak memiliki hak akses.'
    );
}

// =====================================================
// 2. AMBIL QUERY PARAMETERS
// =====================================================

$search = trim($_GET['search'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$status = trim($_GET['status'] ?? '');
$metodeBayar = trim($_GET['metode_bayar'] ?? '');
$staffId = $_GET['staff_id'] ?? '';

$page = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$perPage = filter_var(
    $_GET['per_page'] ?? 10,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 100]]
);

if ($page === false || $perPage === false) {
    sendResponse(
        422,
        'error',
        'Parameter pagination tidak valid.'
    );
}

$offset = ($page - 1) * $perPage;

// =====================================================
// 3. VALIDASI FILTER TANGGAL
// =====================================================

foreach ([
    'date_from' => $dateFrom,
    'date_to' => $dateTo
] as $field => $value) {

    if ($value === '') {
        continue;
    }

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    if (!$date || $date->format('Y-m-d') !== $value) {
        sendResponse(
            422,
            'error',
            "Format {$field} harus YYYY-MM-DD."
        );
    }
}

if (
    $dateFrom !== '' &&
    $dateTo !== '' &&
    $dateFrom > $dateTo
) {
    sendResponse(
        422,
        'error',
        'Tanggal mulai tidak boleh melebihi tanggal akhir.'
    );
}

// =====================================================
// 4. VALIDASI FILTER STATUS DAN PEMBAYARAN
// =====================================================

$allowedStatuses = [
    'menunggu_pembayaran',
    'lunas',
    'batal'
];

if (
    $status !== '' &&
    !in_array($status, $allowedStatuses, true)
) {
    sendResponse(
        422,
        'error',
        'Status transaksi tidak valid.'
    );
}

$allowedPayments = ['Tunai', 'QRIS'];

if (
    $metodeBayar !== '' &&
    !in_array($metodeBayar, $allowedPayments, true)
) {
    sendResponse(
        422,
        'error',
        'Metode pembayaran tidak valid.'
    );
}

// =====================================================
// 5. SUSUN KONDISI QUERY
// =====================================================

$conditions = [];
$params = [];

// Pencarian nomor pesanan, nama kasir, atau Staff ID
if ($search !== '') {

    $conditions[] = "(
        t.no_pesanan LIKE ?
        OR t.cashier_name LIKE ?
        OR u.username LIKE ?
    )";

    $keyword = '%' . $search . '%';

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

// Filter tanggal awal
if ($dateFrom !== '') {

    $conditions[] = 't.created_at >= ?';
    $params[] = $dateFrom . ' 00:00:00';
}

// Filter tanggal akhir
if ($dateTo !== '') {

    $endDate = new DateTimeImmutable($dateTo);

    $conditions[] = 't.created_at < ?';

    $params[] = $endDate
        ->modify('+1 day')
        ->format('Y-m-d') . ' 00:00:00';
}

// Filter status
if ($status !== '') {

    $conditions[] = 't.status = ?';
    $params[] = $status;
}

// Filter metode pembayaran
if ($metodeBayar !== '') {

    $conditions[] = 't.metode_bayar = ?';
    $params[] = $metodeBayar;
}

// =====================================================
// 6. HAK AKSES BERDASARKAN ROLE
// =====================================================

if ($role === 'kasir') {

    // Kasir hanya dapat melihat transaksi miliknya.
    // Berlaku untuk seluruh shift, termasuk shift lama.

    $conditions[] = 't.user_id = ?';
    $params[] = $userId;

} elseif ($role === 'admin' && $staffId !== '') {

    $validatedStaffId = filter_var(
        $staffId,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($validatedStaffId === false) {
        sendResponse(
            422,
            'error',
            'Staff ID tidak valid.'
        );
    }

    $conditions[] = 't.user_id = ?';
    $params[] = $validatedStaffId;
}

// =====================================================
// 7. SUSUN WHERE CLAUSE
// =====================================================

$whereSql = '';

if (!empty($conditions)) {
    $whereSql = 'WHERE ' . implode(' AND ', $conditions);
}

// =====================================================
// 8. QUERY DATA TRANSAKSI
// =====================================================

try {

    // Hitung total data sebelum pagination

    $countSql = "
        SELECT COUNT(*)
        FROM transactions t
        JOIN users u
            ON u.id = t.user_id
        $whereSql
    ";

    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);

    $total = (int) $countStmt->fetchColumn();

    // Ambil data transaksi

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
            t.status,
            t.created_at,
            t.paid_at

        FROM transactions t

        JOIN users u
            ON u.id = t.user_id

        $whereSql

        ORDER BY
            t.created_at DESC,
            t.id DESC

        LIMIT $perPage
        OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // =================================================
    // 9. FORMAT RESPONSE
    // =================================================

    $transactions = [];

    foreach ($rows as $row) {

        $transactions[] = [
            'id' => (int) $row['id'],

            'no_pesanan' => $row['no_pesanan'],

            'tanggal' => $row['created_at'],

            'cashier' => [
                'id' => (int) $row['user_id'],
                'username' => $row['username'],
                'name' => $row['cashier_name']
            ],

            'shift_id' => $row['shift_id'] !== null
                ? (int) $row['shift_id']
                : null,

            'total_harga' => (int) $row['total_harga'],

            'metode_bayar' => $row['metode_bayar'],

            'status' => $row['status'],

            'paid_at' => $row['paid_at']
        ];
    }

    // =================================================
    // 10. RESPONSE
    // =================================================

    sendResponse(
        200,
        'success',
        'Riwayat transaksi berhasil diambil.',
        [
            'pagination' => [
                'total' => $total,
                'page' => (int) $page,
                'per_page' => (int) $perPage,
                'total_pages' => (int) ceil($total / $perPage)
            ],

            'transactions' => $transactions
        ]
    );

} catch (Throwable $e) {

    error_log(
        'Get transaction history failed: ' . $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat mengambil riwayat transaksi.'
    );
}