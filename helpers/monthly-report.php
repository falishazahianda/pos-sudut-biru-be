<?php

declare(strict_types=1);

/**
 * Mengambil data laporan penjualan bulanan.
 *
 * Digunakan bersama oleh:
 * - api/reports/monthly.php
 * - api/reports/export-pdf.php
 *
 * Hanya transaksi lunas yang dihitung.
 * Periode berdasarkan paid_at.
 */
function getMonthlyReportData(PDO $pdo, string $month): array
{
    date_default_timezone_set('Asia/Jakarta');

    $timezone = new DateTimeZone('Asia/Jakarta');
    $today = new DateTimeImmutable('today', $timezone);

    /*
    |--------------------------------------------------------------------------
    | 1. Validasi periode laporan
    |--------------------------------------------------------------------------
    */

    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        throw new InvalidArgumentException(
            'Format month harus YYYY-MM.'
        );
    }

    [$year, $monthNumber] = array_map(
        'intval',
        explode('-', $month)
    );

    if ($year < 2000 || !checkdate($monthNumber, 1, $year)) {
        throw new InvalidArgumentException(
            'Periode bulan tidak valid.'
        );
    }

    $selectedMonth = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        sprintf('%04d-%02d-01', $year, $monthNumber),
        $timezone
    );

    if (
        !$selectedMonth ||
        $selectedMonth > $today->modify('first day of this month')
    ) {
        throw new InvalidArgumentException(
            'Periode laporan tidak boleh melebihi bulan berjalan.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Tentukan rentang tanggal laporan
    |--------------------------------------------------------------------------
    */

    $startDate = $selectedMonth->format('Y-m-d');

    $lastDayOfMonth = $selectedMonth->modify('last day of this month');

    $throughDate = $selectedMonth->format('Y-m') === $today->format('Y-m')
        ? $today
        : $lastDayOfMonth;

    $endDateExclusive = $throughDate
        ->modify('+1 day')
        ->format('Y-m-d');

    /*
    |--------------------------------------------------------------------------
    | 3. Rincian penjualan harian
    |--------------------------------------------------------------------------
    */

    $dailySql = "
        SELECT
            DATE(paid_at) AS transaction_date,
            COUNT(*) AS orders,
            COALESCE(SUM(total_harga), 0) AS revenue,
            COALESCE(
                SUM(
                    CASE
                        WHEN metode_bayar = 'QRIS' THEN total_harga
                        ELSE 0
                    END
                ),
                0
            ) AS qris,
            COALESCE(
                SUM(
                    CASE
                        WHEN metode_bayar = 'Tunai' THEN total_harga
                        ELSE 0
                    END
                ),
                0
            ) AS cash
        FROM transactions
        WHERE status = 'lunas'
          AND paid_at >= :start_date
          AND paid_at < :end_date
        GROUP BY DATE(paid_at)
        ORDER BY transaction_date ASC
    ";

    $dailyStmt = $pdo->prepare($dailySql);

    $dailyStmt->execute([
        ':start_date' => $startDate,
        ':end_date' => $endDateExclusive
    ]);

    $dailyRows = $dailyStmt->fetchAll(PDO::FETCH_ASSOC);

    $days = [];

    foreach ($dailyRows as $row) {
        $days[] = [
            'date' => (string) $row['transaction_date'],
            'orders' => (int) $row['orders'],
            'revenue' => (int) $row['revenue'],
            'qris' => (int) $row['qris'],
            'cash' => (int) $row['cash']
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Best seller berdasarkan menu
    |--------------------------------------------------------------------------
    */

    $bestSellerSql = "
        SELECT
            ti.nama_menu AS name,
            SUM(ti.qty) AS qty,
            SUM(ti.subtotal) AS revenue
        FROM transaction_items ti
        INNER JOIN transactions t
            ON t.id = ti.transaction_id
        WHERE t.status = 'lunas'
          AND t.paid_at >= :start_date
          AND t.paid_at < :end_date
        GROUP BY ti.nama_menu
        ORDER BY qty DESC, revenue DESC, name ASC
        LIMIT 1
    ";

    $bestSellerStmt = $pdo->prepare($bestSellerSql);

    $bestSellerStmt->execute([
        ':start_date' => $startDate,
        ':end_date' => $endDateExclusive
    ]);

    $bestSellerRow = $bestSellerStmt->fetch(PDO::FETCH_ASSOC);

    $bestSeller = null;

    if ($bestSellerRow) {
        $bestSeller = [
            'name' => (string) $bestSellerRow['name'],
            'qty' => (int) $bestSellerRow['qty'],
            'revenue' => (int) $bestSellerRow['revenue'],
            'unit' => 'item'
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 5. Hasil laporan
    |--------------------------------------------------------------------------
    */

    return [
        'month' => $selectedMonth->format('Y-m'),
        'timezone' => 'Asia/Jakarta',
        'through_date' => $throughDate->format('Y-m-d'),
        'complete' => true,
        'days' => $days,
        'best_seller' => $bestSeller
    ];
}
