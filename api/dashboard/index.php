
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('GET');
requireAdmin();

// =====================================================
// 1. VALIDASI TANGGAL
// =====================================================

$timezone = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('today', $timezone);

$dateInput = trim($_GET['date'] ?? $today->format('Y-m-d'));

$date = DateTimeImmutable::createFromFormat(
    '!Y-m-d',
    $dateInput,
    $timezone
);

if (!$date || $date->format('Y-m-d') !== $dateInput) {
    sendResponse(
        422,
        'error',
        'Format date harus YYYY-MM-DD.'
    );
}

if ($date > $today) {
    sendResponse(
        422,
        'error',
        'Tanggal dashboard tidak boleh melebihi hari ini.'
    );
}

$selectedDate = $date->format('Y-m-d');
$previousDate = $date->modify('-1 day')->format('Y-m-d');

// Rentang tujuh hari, termasuk tanggal pilihan.
$trendStart = $date->modify('-6 days')->format('Y-m-d');

// =====================================================
// 2. RINGKASAN OMZET DAN TRANSAKSI
// =====================================================

try {
    $summarySql = "
        SELECT
            COALESCE(SUM(total_harga), 0) AS revenue,
            COUNT(*) AS orders
        FROM transactions
        WHERE status = 'lunas'
          AND paid_at >= ?
          AND paid_at < DATE_ADD(?, INTERVAL 1 DAY)
    ";

    $stmt = $pdo->prepare($summarySql);

    $stmt->execute([
        $selectedDate,
        $selectedDate
    ]);

    $currentSummary = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->execute([
        $previousDate,
        $previousDate
    ]);

    $previousSummary = $stmt->fetch(PDO::FETCH_ASSOC);

    $summary = [
        'revenue' => (int) $currentSummary['revenue'],
        'orders' => (int) $currentSummary['orders'],
        'previous_revenue' => (int) $previousSummary['revenue'],
        'previous_orders' => (int) $previousSummary['orders']
    ];

    // =================================================
    // 3. JUMLAH KASIR YANG SEDANG SHIFT AKTIF
    // =================================================

    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT s.user_id)
        FROM shifts s
        JOIN users u ON u.id = s.user_id
        WHERE s.status = 'aktif'
          AND u.role = 'kasir'
          AND u.is_active = 1
    ");

    $stmt->execute();

    $activeCashiers = (int) $stmt->fetchColumn();

    // =================================================
    // 4. TREN OMZET TUJUH HARI
    // =================================================

    $stmt = $pdo->prepare("
        SELECT
            DATE(paid_at) AS transaction_date,
            COALESCE(SUM(total_harga), 0) AS revenue
        FROM transactions
        WHERE status = 'lunas'
          AND paid_at >= ?
          AND paid_at < DATE_ADD(?, INTERVAL 1 DAY)
        GROUP BY DATE(paid_at)
        ORDER BY transaction_date ASC
    ");

    $stmt->execute([
        $trendStart,
        $selectedDate
    ]);

    $trendRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Siapkan tujuh tanggal dengan omzet awal 0.
    $trendMap = [];

    for ($i = 0; $i < 7; $i++) {
        $day = $date
            ->modify('-' . (6 - $i) . ' days')
            ->format('Y-m-d');

        $trendMap[$day] = 0;
    }

    foreach ($trendRows as $row) {
        $trendMap[$row['transaction_date']] =
            (int) $row['revenue'];
    }

    $trend = [];

    foreach ($trendMap as $day => $revenue) {
        $trend[] = [
            'date' => $day,
            'revenue' => $revenue
        ];
    }

    // =================================================
    // 5. MENU TERLARIS
    // =================================================

    $stmt = $pdo->prepare("
        SELECT
            ti.nama_menu AS name,
            COALESCE(SUM(ti.qty), 0) AS qty,
            COALESCE(SUM(ti.subtotal), 0) AS revenue
        FROM transaction_items ti
        JOIN transactions t
            ON t.id = ti.transaction_id
        WHERE t.status = 'lunas'
          AND t.paid_at >= ?
          AND t.paid_at < DATE_ADD(?, INTERVAL 1 DAY)
        GROUP BY ti.nama_menu
        ORDER BY
            qty DESC,
            revenue DESC,
            name ASC
        LIMIT 10
    ");

    $stmt->execute([
        $selectedDate,
        $selectedDate
    ]);

    $menuRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $topMenus = [];

    foreach ($menuRows as $row) {
        $topMenus[] = [
            'name' => $row['name'],
            'qty' => (int) $row['qty'],
            'revenue' => (int) $row['revenue']
        ];
    }

    // =================================================
    // 6. LAPORAN PENJUALAN PER KASIR
    // =================================================

    $stmt = $pdo->prepare("
        SELECT
            t.user_id,
            t.cashier_name AS name,
            u.username AS staff_code,

            COUNT(*) AS orders,

            COALESCE(
                SUM(
                    CASE
                        WHEN t.metode_bayar = 'QRIS'
                        THEN t.total_harga
                        ELSE 0
                    END
                ),
                0
            ) AS qris,

            COALESCE(
                SUM(
                    CASE
                        WHEN t.metode_bayar = 'Tunai'
                        THEN t.total_harga
                        ELSE 0
                    END
                ),
                0
            ) AS cash,

            COALESCE(
                SUM(t.total_harga),
                0
            ) AS total,

            GROUP_CONCAT(
                DISTINCT
                CASE
                    WHEN s.id IS NOT NULL THEN
                        CONCAT(
                            TIME_FORMAT(s.jam_mulai, '%H.%i'),
                            '–',
                            COALESCE(
                                TIME_FORMAT(s.jam_selesai, '%H.%i'),
                                'aktif'
                            )
                        )
                    ELSE NULL
                END
                ORDER BY s.jam_mulai
                SEPARATOR ', '
            ) AS shift

        FROM transactions t

        JOIN users u
            ON u.id = t.user_id

        LEFT JOIN shifts s
            ON s.id = t.shift_id

        WHERE t.status = 'lunas'
          AND t.paid_at >= ?
          AND t.paid_at < DATE_ADD(?, INTERVAL 1 DAY)

        GROUP BY
            t.user_id,
            t.cashier_name,
            u.username

        ORDER BY total DESC
    ");

    $stmt->execute([
        $selectedDate,
        $selectedDate
    ]);

    $cashierRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $cashiers = [];

    foreach ($cashierRows as $row) {
        $cashiers[] = [
            'staff_code' => $row['staff_code'],
            'name' => $row['name'],
            'shift' => $row['shift'] ?: '—',
            'orders' => (int) $row['orders'],
            'qris' => (int) $row['qris'],
            'cash' => (int) $row['cash'],
            'total' => (int) $row['total']
        ];
    }

    // =================================================
    // 7. RESPONSE DASHBOARD
    // =================================================

    sendResponse(
        200,
        'success',
        'Dashboard berhasil dimuat.',
        [
            'date' => $selectedDate,
            'timezone' => 'Asia/Jakarta',
            'summary' => $summary,
            'active_cashiers' => $activeCashiers,
            'trend' => $trend,
            'top_menus' => $topMenus,
            'cashiers' => $cashiers
        ]
    );

} catch (Throwable $e) {
    error_log(
        'Admin dashboard failed: ' . $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat mengambil data dashboard.'
    );
}