<?php

declare(strict_types=1);

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/monthly-report.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

requireMethod('GET');
requireAdmin();

date_default_timezone_set('Asia/Jakarta');

try {
    /*
    |--------------------------------------------------------------------------
    | 1. Ambil dan validasi periode laporan
    |--------------------------------------------------------------------------
    */

    $month = $_GET['month'] ?? '';

    if (!is_string($month)) {
        sendResponse(
            422,
            'error',
            'Format month harus YYYY-MM.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Ambil data dari helper yang sama dengan Monthly Report
    |--------------------------------------------------------------------------
    */

    $report = getMonthlyReportData($pdo, $month);

    /*
    |--------------------------------------------------------------------------
    | 3. Hitung ringkasan dari hasil laporan
    |--------------------------------------------------------------------------
    */

    $totalRevenue = 0;
    $totalOrders = 0;
    $totalQris = 0;
    $totalCash = 0;

    foreach ($report['days'] as $day) {
        $totalRevenue += $day['revenue'];
        $totalOrders += $day['orders'];
        $totalQris += $day['qris'];
        $totalCash += $day['cash'];
    }

    $monthNames = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember'
    ];

    $monthNumber = (int) substr($report['month'], 5, 2);
    $year = substr($report['month'], 0, 4);

    $monthLabel = $monthNames[$monthNumber] . ' ' . $year;

    $generatedAt = date('d-m-Y H:i:s');

    /*
    |--------------------------------------------------------------------------
    | 4. Format rincian penjualan harian
    |--------------------------------------------------------------------------
    */

    $dailyRowsHtml = '';

    if (empty($report['days'])) {
        $dailyRowsHtml = '
            <tr>
                <td colspan="5" class="empty">
                    Belum ada transaksi lunas pada periode ini.
                </td>
            </tr>
        ';
    } else {
        foreach ($report['days'] as $day) {
            $dateObject = new DateTimeImmutable(
                $day['date'],
                new DateTimeZone('Asia/Jakarta')
            );

            $formattedDate = $dateObject->format('d-m-Y');

            $dailyRowsHtml .= '
                <tr>
                    <td>' . htmlspecialchars($formattedDate, ENT_QUOTES, 'UTF-8') . '</td>
                    <td class="center">' . $day['orders'] . '</td>
                    <td class="right">Rp ' . number_format($day['revenue'], 0, ',', '.') . '</td>
                    <td class="right">Rp ' . number_format($day['qris'], 0, ',', '.') . '</td>
                    <td class="right">Rp ' . number_format($day['cash'], 0, ',', '.') . '</td>
                </tr>
            ';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 5. Format best seller
    |--------------------------------------------------------------------------
    */

    if ($report['best_seller'] !== null) {
        $bestSellerName = htmlspecialchars(
            $report['best_seller']['name'],
            ENT_QUOTES,
            'UTF-8'
        );

        $bestSellerHtml = '
            <p class="best-name">' . $bestSellerName . '</p>
            <p class="best-detail">
                ' . $report['best_seller']['qty'] . ' item terjual
                · Rp ' . number_format(
                    $report['best_seller']['revenue'],
                    0,
                    ',',
                    '.'
                ) . '
            </p>
        ';
    } else {
        $bestSellerHtml = '
            <p class="best-name">Belum ada penjualan</p>
        ';
    }

    /*
    |--------------------------------------------------------------------------
    | 6. Susun HTML dokumen PDF
    |--------------------------------------------------------------------------
    */

    $html = '
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">

        <style>
            @page {
                margin: 35px 40px;
            }

            body {
                font-family: Helvetica, sans-serif;
                color: #1f2937;
                font-size: 10px;
                line-height: 1.5;
            }

            .header {
                border-bottom: 3px solid #2563eb;
                padding-bottom: 15px;
                margin-bottom: 20px;
            }

            .brand {
                font-size: 23px;
                font-weight: bold;
                color: #123b63;
            }

            .subtitle {
                color: #64748b;
                font-size: 10px;
            }

            h2 {
                font-size: 19px;
                margin: 20px 0 5px;
                color: #111827;
            }

            .period {
                color: #64748b;
                margin-bottom: 20px;
            }

            .summary-table {
                width: 100%;
                margin-bottom: 20px;
                border-collapse: separate;
                border-spacing: 5px;
            }

            .summary-card {
                background: #eff6ff;
                padding: 12px;
                border-radius: 5px;
                width: 50%;
            }

            .summary-label {
                color: #64748b;
                font-size: 9px;
            }

            .summary-value {
                color: #123b63;
                font-size: 16px;
                font-weight: bold;
                margin-top: 5px;
            }

            h3 {
                font-size: 13px;
                margin-top: 22px;
                margin-bottom: 10px;
                color: #111827;
            }

            table.detail {
                width: 100%;
                border-collapse: collapse;
            }

            table.detail th {
                background: #eff6ff;
                color: #334155;
                padding: 9px 6px;
                border: 1px solid #dbe3ee;
                text-align: left;
            }

            table.detail td {
                padding: 8px 6px;
                border: 1px solid #e2e8f0;
            }

            .center {
                text-align: center;
            }

            .right {
                text-align: right;
            }

            .empty {
                text-align: center;
                color: #64748b;
                padding: 20px !important;
            }

            .best-box {
                background: #f8fafc;
                border: 1px solid #e2e8f0;
                padding: 12px;
                border-radius: 5px;
            }

            .best-name {
                font-size: 14px;
                font-weight: bold;
                margin: 0;
            }

            .best-detail {
                color: #64748b;
                margin: 4px 0 0;
            }

            .footer {
                margin-top: 25px;
                padding-top: 10px;
                border-top: 1px solid #e2e8f0;
                color: #64748b;
                font-size: 8px;
                text-align: center;
            }
        </style>
    </head>

    <body>

        <div class="header">
            <div class="brand">SUDUT BIRU</div>
            <div class="subtitle">
                Point of Sale · Laporan Penjualan
            </div>
        </div>

        <h2>Laporan Penjualan Bulanan</h2>

        <div class="period">
            Periode: <strong>' . htmlspecialchars($monthLabel, ENT_QUOTES, 'UTF-8') . '</strong><br>
            Data sampai: ' . htmlspecialchars($report['through_date'], ENT_QUOTES, 'UTF-8') . '
        </div>

        <table class="summary-table">
            <tr>
                <td class="summary-card">
                    <div class="summary-label">Total Omzet</div>
                    <div class="summary-value">
                        Rp ' . number_format($totalRevenue, 0, ',', '.') . '
                    </div>
                </td>

                <td class="summary-card">
                    <div class="summary-label">Transaksi Lunas</div>
                    <div class="summary-value">
                        ' . number_format($totalOrders, 0, ',', '.') . '
                    </div>
                </td>
            </tr>

            <tr>
                <td class="summary-card">
                    <div class="summary-label">Pembayaran QRIS</div>
                    <div class="summary-value">
                        Rp ' . number_format($totalQris, 0, ',', '.') . '
                    </div>
                </td>

                <td class="summary-card">
                    <div class="summary-label">Pembayaran Tunai</div>
                    <div class="summary-value">
                        Rp ' . number_format($totalCash, 0, ',', '.') . '
                    </div>
                </td>
            </tr>
        </table>

        <h3>Menu Terlaris</h3>

        <div class="best-box">
            ' . $bestSellerHtml . '
        </div>

        <h3>Rincian Penjualan Harian</h3>

        <table class="detail">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Pesanan</th>
                    <th>Omzet</th>
                    <th>QRIS</th>
                    <th>Tunai</th>
                </tr>
            </thead>

            <tbody>
                ' . $dailyRowsHtml . '
            </tbody>
        </table>

        <div class="footer">
            Sudut Biru POS · Dokumen laporan dibuat pada
            ' . htmlspecialchars($generatedAt, ENT_QUOTES, 'UTF-8') . '
            <br>
            Laporan ini hanya menghitung transaksi dengan status lunas.
        </div>

    </body>
    </html>
    ';

    /*
    |--------------------------------------------------------------------------
    | 7. Generate PDF menggunakan Dompdf
    |--------------------------------------------------------------------------
    */

    $options = new Options();
    $options->set('defaultFont', 'Helvetica');
    $options->set('isRemoteEnabled', false);

    $dompdf = new Dompdf($options);

    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $filename = 'laporan-penjualan-' . $report['month'] . '.pdf';

    if (ob_get_length()) {
        ob_end_clean();
    }

    header('Content-Type: application/pdf');
    header(
        'Content-Disposition: attachment; filename="' . $filename . '"'
    );
    header('Cache-Control: private, max-age=0, must-revalidate');

    echo $dompdf->output();
    exit;

} catch (InvalidArgumentException $e) {
    sendResponse(
        422,
        'error',
        $e->getMessage()
    );

} catch (Throwable $e) {
    error_log(sprintf(
        '[PDF Export API] %s | %s baris %d',
        $e->getMessage(),
        $e->getFile(),
    $e->getLine()
    ));
    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat membuat laporan PDF.'
    );
}
