<?php

declare(strict_types=1);

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/monthly-report.php';

requireMethod('GET');
requireAdmin();

try {
    $month = $_GET['month'] ?? '';

    if (!is_string($month)) {
        sendResponse(
            422,
            'error',
            'Format month harus YYYY-MM.'
        );
    }

    $report = getMonthlyReportData($pdo, $month);

    sendResponse(
        200,
        'success',
        'Laporan bulanan berhasil diambil.',
        $report
    );

} catch (InvalidArgumentException $e) {
    sendResponse(
        422,
        'error',
        $e->getMessage()
    );

} catch (Throwable $e) {
    error_log(
        '[Monthly Report API] ' . $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat mengambil laporan bulanan.'
    );
}