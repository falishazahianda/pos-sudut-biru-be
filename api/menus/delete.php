<?php

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/upload.php';

requireMethod('DELETE');
requireAdmin();
requireCsrf();

$data = getRequestData();
$menuId = filter_var(
    $data['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($menuId === false) {
    sendResponse(422, 'error', 'ID menu tidak valid.');
}

$conflictMessage = 'Menu tidak dapat dihapus karena memiliki riwayat transaksi. Silakan nonaktifkan menu sebagai gantinya.';

try {
    $pdo->beginTransaction();

    // Lock parent row; foreign keys also protect concurrent inserts.
    $stmt = $pdo->prepare('SELECT id, kode_menu, nama_menu, foto FROM menus WHERE id = ? FOR UPDATE');
    $stmt->execute([$menuId]);
    $menu = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$menu) {
        $pdo->rollBack();
        sendResponse(404, 'error', 'Menu tidak ditemukan.');
    }

    // Protect every recorded order, including pending and cancelled orders.
    $stmt = $pdo->prepare('SELECT id FROM transaction_items WHERE menu_id = ? LIMIT 1 FOR UPDATE');
    $stmt->execute([$menuId]);
    if ($stmt->fetchColumn() !== false) {
        $pdo->rollBack();
        sendResponse(409, 'error', $conflictMessage);
    }

    // Only remove recipe links, not inventory or stock movements.
    $stmt = $pdo->prepare('DELETE FROM recipes WHERE menu_id = ?');
    $stmt->execute([$menuId]);
    $stmt = $pdo->prepare('DELETE FROM menus WHERE id = ?');
    $stmt->execute([$menuId]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('Menu delete affected unexpected rows.');
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1451) {
        sendResponse(409, 'error', $conflictMessage);
    }
    error_log('Delete menu process failed.');
    sendResponse(500, 'error', 'Terjadi kesalahan saat menghapus menu.');
}

// Filesystem is not transactional. Clean up only after database commit.
// Preserve seed/manual photos and shared references.
$photoCleanup = 'not_required';
$foto = $menu['foto'];
if (is_string($foto) && preg_match('#^uploads/menus/[a-f0-9]{32}\.(jpg|png|webp)$#D', $foto)) {
    try {
        $stmt = $pdo->prepare('SELECT id FROM menus WHERE foto = ? LIMIT 1');
        $stmt->execute([$foto]);
        if ($stmt->fetchColumn() !== false) {
            $photoCleanup = 'retained_shared';
        } else {
            $photoCleanup = deleteMenuImage($foto) ? 'deleted' : 'failed';
        }
    } catch (Throwable $e) {
        $photoCleanup = 'failed';
    }
    if ($photoCleanup === 'failed') {
        error_log('Menu deleted, but uploaded photo cleanup failed.');
    }
} elseif (!empty($foto)) {
    $photoCleanup = 'retained_static';
}

sendResponse(200, 'success', 'Menu berhasil dihapus permanen.', [
    'id' => $menuId,
    'kode_menu' => $menu['kode_menu'],
    'nama_menu' => $menu['nama_menu'],
    'deleted' => true,
    'photo_cleanup' => $photoCleanup
]);
