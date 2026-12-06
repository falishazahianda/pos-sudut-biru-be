
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('GET');

$user = requireLogin();

$userId = (int) $user['id'];
$role = $user['role'];

// =====================================================
// VALIDASI ROLE
// =====================================================

if (!in_array($role, ['admin', 'kasir'], true)) {
    sendResponse(
        403,
        'error',
        'Anda tidak memiliki hak akses.'
    );
}

// =====================================================
// FILTER QUERY PARAMETERS
// =====================================================

$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$staffId = $_GET['staff_id'] ?? '';
$status = trim($_GET['status'] ?? '');

$conditions = [];
$params = [];

// Filter tanggal mulai
if ($dateFrom !== '') {

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $dateFrom
    );

    if (!$date || $date->format('Y-m-d') !== $dateFrom) {
        sendResponse(
            422,
            'error',
            'Format date_from harus YYYY-MM-DD.'
        );
    }

    $conditions[] = 's.tanggal >= ?';
    $params[] = $dateFrom;
}

// Filter tanggal akhir
if ($dateTo !== '') {

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $dateTo
    );

    if (!$date || $date->format('Y-m-d') !== $dateTo) {
        sendResponse(
            422,
            'error',
            'Format date_to harus YYYY-MM-DD.'
        );
    }

    $conditions[] = 's.tanggal <= ?';
    $params[] = $dateTo;
}

// Validasi rentang tanggal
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

// Filter status shift
if ($status !== '') {

    if (!in_array($status, ['aktif', 'selesai'], true)) {
        sendResponse(
            422,
            'error',
            'Status shift tidak valid.'
        );
    }

    $conditions[] = 's.status = ?';
    $params[] = $status;
}

// =====================================================
// HAK AKSES BERDASARKAN ROLE
// =====================================================

if ($role === 'kasir') {

    // Kasir hanya melihat riwayat miliknya sendiri
    $conditions[] = 's.user_id = ?';
    $params[] = $userId;

} elseif ($role === 'admin' && $staffId !== '') {

    // Filter staff hanya untuk Admin
    $validatedStaffId = filter_var(
        $staffId,
        FILTER_VALIDATE_INT
    );

    if (!$validatedStaffId || $validatedStaffId <= 0) {
        sendResponse(
            422,
            'error',
            'Staff ID tidak valid.'
        );
    }

    $conditions[] = 's.user_id = ?';
    $params[] = $validatedStaffId;
}

// =====================================================
// QUERY SHIFT HISTORY
// =====================================================

$whereSql = '';

if (!empty($conditions)) {
    $whereSql = 'WHERE ' . implode(' AND ', $conditions);
}

try {

    $sql = "
        SELECT
            s.id AS shift_id,
            s.user_id,
            u.username,
            u.name AS cashier_name,
            s.tanggal,
            s.jam_mulai,
            s.jam_selesai,
            s.status,

            COUNT(
                CASE
                    WHEN t.status = 'lunas' THEN 1
                END
            ) AS total_transactions,

            COALESCE(
                SUM(
                    CASE
                        WHEN t.status = 'lunas'
                        THEN t.total_harga
                        ELSE 0
                    END
                ),
                0
            ) AS total_sales,

            COALESCE(
                SUM(
                    CASE
                        WHEN t.status = 'lunas'
                         AND t.metode_bayar = 'Tunai'
                        THEN t.total_harga
                        ELSE 0
                    END
                ),
                0
            ) AS total_tunai,

            COALESCE(
                SUM(
                    CASE
                        WHEN t.status = 'lunas'
                         AND t.metode_bayar = 'QRIS'
                        THEN t.total_harga
                        ELSE 0
                    END
                ),
                0
            ) AS total_qris

        FROM shifts s

        JOIN users u
            ON u.id = s.user_id

        LEFT JOIN transactions t
            ON t.shift_id = s.id

        $whereSql

        GROUP BY
            s.id,
            s.user_id,
            u.username,
            u.name,
            s.tanggal,
            s.jam_mulai,
            s.jam_selesai,
            s.status

        ORDER BY
            s.tanggal DESC,
            s.jam_mulai DESC,
            s.id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // =================================================
    // FORMAT RESPONSE DATA
    // =================================================

    $shifts = [];

    foreach ($rows as $row) {

        $shifts[] = [
            'shift_id' => (int) $row['shift_id'],

            'staff' => [
                'id' => (int) $row['user_id'],
                'username' => $row['username'],
                'name' => $row['cashier_name']
            ],

            'tanggal' => $row['tanggal'],
            'jam_mulai' => $row['jam_mulai'],
            'jam_selesai' => $row['jam_selesai'],
            'status' => $row['status'],

            'summary' => [
                'total_transactions' =>
                    (int) $row['total_transactions'],

                'total_sales' =>
                    (int) $row['total_sales'],

                'total_tunai' =>
                    (int) $row['total_tunai'],

                'total_qris' =>
                    (int) $row['total_qris']
            ]
        ];
    }

    sendResponse(
        200,
        'success',
        'Riwayat shift berhasil diambil.',
        [
            'total' => count($shifts),
            'shifts' => $shifts
        ]
    );

} catch (Throwable $e) {

    error_log(
        'Get shift history failed: ' . $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat mengambil riwayat shift.'
    );
}
