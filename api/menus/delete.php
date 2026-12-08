
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('DELETE');

requireAdmin();
requireCsrf();

$data = getRequestData();

// 1. Validasi ID menu
$menuId = filter_var(
    $data['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($menuId === false) {
    sendResponse(422, 'error', 'ID menu tidak valid.');
}

// 2. Cek keberadaan menu
$stmt = $pdo->prepare("
    SELECT id, kode_menu, nama_menu, is_active
    FROM menus
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$menuId]);

$menu = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$menu) {
    sendResponse(404, 'error', 'Menu tidak ditemukan.');
}

// 3. Cek status menu
if (!(bool) $menu['is_active']) {
    sendResponse(
        200,
        'success',
        'Menu sudah dalam kondisi nonaktif.',
        [
            'id' => $menuId,
            'is_active' => false
        ]
    );
}

// 4. Soft delete
$stmt = $pdo->prepare("
    UPDATE menus
    SET is_active = 0
    WHERE id = ?
");

$stmt->execute([$menuId]);

// 5. Response
sendResponse(
    200,
    'success',
    'Menu berhasil dinonaktifkan.',
    [
        'id' => $menuId,
        'kode_menu' => $menu['kode_menu'],
        'nama_menu' => $menu['nama_menu'],
        'is_active' => false
    ]
);
