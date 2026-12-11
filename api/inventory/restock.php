<?php
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/inventory.php';
require_once __DIR__ . '/../../helpers/inventory-write.php';

requireMethod('POST');
$user = requireAdmin();
requireCsrf();
$data = getRequestData();

try {
    $id = inventoryId($data['inventory_item_id'] ?? null);
    $supplier = $data['supplier'] ?? null;
    $note = $data['keterangan'] ?? 'Penambahan stok';
    if (($supplier !== null && (!is_string($supplier) || mb_strlen($supplier) > 150)) || !is_string($note) || mb_strlen($note) > 255) {
        throw new InvalidArgumentException('Supplier atau keterangan tidak valid.');
    }
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT satuan, stok, is_active FROM inventory_items WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $old = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$old || !(bool) $old['is_active']) {
        $pdo->rollBack();
        sendResponse(404, 'error', 'Bahan tidak ditemukan atau nonaktif.');
    }
    $amount = inventoryDecimal($data['jumlah'] ?? null, false, $old['satuan'] === 'pcs');
    // Penjumlahan DECIMAL dilakukan oleh database, bukan floating point PHP.
    $stmt = $pdo->prepare('UPDATE inventory_items SET stok = stok + CAST(? AS DECIMAL(14,3)) WHERE id = ? AND stok + CAST(? AS DECIMAL(14,3)) <= 99999999999.999');
    $stmt->execute([$amount, $id, $amount]);
    if ($stmt->rowCount() !== 1) throw new InvalidArgumentException('Jumlah melebihi kapasitas stok.');
    $stmt = $pdo->prepare('SELECT stok FROM inventory_items WHERE id = ?');
    $stmt->execute([$id]);
    $balance = (string) $stmt->fetchColumn();
    recordStockIn($pdo, $id, (int) $user['id'], $amount, $balance, $supplier, $note);
    $item = inventoryItemResponse($pdo, $id);
    $pdo->commit();
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    sendResponse(422, 'error', $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Restock failed.');
    sendResponse(500, 'error', 'Terjadi kesalahan saat menambah stok.');
}
sendResponse(200, 'success', 'Stok berhasil ditambahkan.', ['item' => $item]);
