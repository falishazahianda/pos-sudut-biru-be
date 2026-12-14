<?php
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/inventory.php';
require_once __DIR__ . '/../../helpers/inventory-write.php';

requireMethod('POST');
$user = requireAdmin();
requireCsrf();
$data = getRequestData();

try {
    $name = $data['nama_item'] ?? null;
    $unit = $data['satuan'] ?? null;
    $type = $data['tipe'] ?? 'bahan';
    if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 100) {
        throw new InvalidArgumentException('Nama bahan wajib diisi, maksimal 100 karakter.');
    }
    $name = trim($name);
    if (!in_array($unit, ['g', 'ml', 'pcs'], true) || !in_array($type, ['bahan', 'produk'], true) || ($type === 'produk' && $unit !== 'pcs')) {
        throw new InvalidArgumentException('Satuan atau tipe inventory tidak valid.');
    }
    // Registrasi hanya membuat master bahan; stok masuk melalui restock.
    $stock = '0.000';
    if (!array_key_exists('minimum_stok', $data)) {
        throw new InvalidArgumentException('Stok minimum wajib diisi.');
    }
    if (array_key_exists('stok_awal', $data)) {
        throw new InvalidArgumentException('Stok awal otomatis 0. Gunakan fitur restock.');
    }
    $min = inventoryDecimal($data['minimum_stok'], true, $unit === 'pcs');
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        'INSERT INTO inventory_items (
        nama_item, tipe, satuan, stok, minimum_stok, is_active
        ) VALUES (?, ?, ?, ?, ?, 1)'
    );
    $stmt->execute([$name, $type, $unit, $stock, $min]);
    $id = (int) $pdo->lastInsertId();
    $item = inventoryItemResponse($pdo, $id);
    $pdo->commit();
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    sendResponse(422, 'error', $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
        sendResponse(409, 'error', 'Nama bahan sudah terdaftar. Gunakan bahan yang ada.');
    }
    error_log('Create inventory item failed.');
    sendResponse(500, 'error', 'Terjadi kesalahan saat mendaftarkan bahan.');
}
sendResponse(201, 'success', 'Bahan berhasil didaftarkan.', ['item' => $item]);
