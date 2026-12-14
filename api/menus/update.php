<?php

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/inventory.php';
require_once __DIR__ . '/../../helpers/upload.php';

requireMethod('POST');
requireAdmin();
requireCsrf();
session_write_close();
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

// 2. Ambil data menu lama
$stmt = $pdo->prepare("
    SELECT *
    FROM menus
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$menuId]);
$menu = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$menu) {
    sendResponse(404, 'error', 'Menu tidak ditemukan.');
}

// 3. Ambil input baru
// Jika field tidak dikirim, gunakan nilai lama.

$namaMenu = $data['nama_menu'] ?? $menu['nama_menu'];
$kategori = $data['kategori'] ?? $menu['kategori'];
$harga = $data['harga'] ?? $menu['harga'];
$isFavorit = $data['is_favorit'] ?? $menu['is_favorit'];
$isActive = $data['is_active'] ?? $menu['is_active'];

// Kode menu tidak boleh diubah.
if (
    array_key_exists('kode_menu', $data) &&
    $data['kode_menu'] !== $menu['kode_menu']
) {
    sendResponse(
        422,
        'error',
        'Kode menu tidak dapat diubah.'
    );
}

// 4. Validasi nama menu
if (!is_string($namaMenu)) {
    sendResponse(422, 'error', 'Format nama tidak valid.');
}
$namaMenu = trim($namaMenu);
if ($namaMenu === '' || mb_strlen($namaMenu) > 100) {
    sendResponse(
        422,
        'error',
        'Nama menu wajib diisi dan maksimal 100 karakter.'
    );
}

// 5. Validasi kategori
$allowedCategories = [
    'Coffee',
    'Non-Coffee',
    'Bakery'
];

if (!in_array($kategori, $allowedCategories, true)) {
    sendResponse(422, 'error', 'Kategori tidak valid.');
}

// Cegah perubahan jenis minuman menjadi bakery
// atau sebaliknya jika menu sudah memiliki resep.

if (
    supportsModifier($kategori) !==
    supportsModifier($menu['kategori'])
) {
    $recipe = getMenuRecipe($pdo, $menuId);
    if (!empty($recipe)) {
        sendResponse(
            422,
            'error',
            'Jenis menu tidak dapat diubah karena sudah memiliki resep SOP.'
        );
    }
}

// 6. Validasi harga
$harga = filter_var(
    $harga,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1,
            'max_range' => 4294967295
        ]
    ]
);

if ($harga === false) {
    sendResponse(
        422,
        'error',
        'Harga harus berupa bilangan bulat positif.'
    );
}

// 7. Validasi status favorit dan aktif
if (!in_array($isFavorit, [0, 1, '0', '1'], true)) {
    sendResponse(422, 'error', 'Status favorit tidak valid.');
}
if (!in_array($isActive, [0, 1, '0', '1'], true)) {
    sendResponse(422, 'error', 'Status aktif tidak valid.');
}
$isFavorit = (int) $isFavorit;
$isActive = (int) $isActive;

// 8. Upload foto dan update database
$fotoLama = null;
$fotoBaru = null;
$fotoFinal = null;
try {
    $fotoBaru = uploadMenuImage(
        $_FILES['foto'] ?? null
    );
    $pdo->beginTransaction();
    // Lock menu agar perubahan foto tidak saling bertabrakan.
    $stmt = $pdo->prepare("
        SELECT foto
        FROM menus
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$menuId]);
    $lockedMenu = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$lockedMenu) {
        throw new RuntimeException('Menu tidak ditemukan.');
    }
    $fotoLama = $lockedMenu['foto'];
    $fotoFinal = $fotoBaru ?? $fotoLama;
    $stmt = $pdo->prepare("
        UPDATE menus
        SET
            nama_menu = ?,
            kategori = ?,
            harga = ?,
            foto = ?,
            is_favorit = ?,
            is_active = ?
        WHERE id = ?
    ");
    $stmt->execute([
        $namaMenu,
        $kategori,
        $harga,
        $fotoFinal,
        $isFavorit,
        $isActive,
        $menuId
    ]);
    $supportsModifier = supportsModifier($kategori);
    $normal = ['available' => false, 'max_qty' => 0];
    $optional = $normal;
    if ($isActive) {
        $normal = getMenuAvailability($pdo, $menuId);
        $optional = $supportsModifier
            ? getMenuAvailability($pdo, $menuId, 'no', 'no')
            : $normal;
    }
    $available = (bool) $isActive && $optional['available'];
    if (!$isActive) {
        $status = 'nonaktif';
    } elseif (!$available) {
        $status = 'habis';
    } elseif (!$normal['available']) {
        $status = 'modifier_required';
    } else {
        $status = 'tersedia';
    }
    $pdo->commit();
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(422, 'error', $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Bersihkan foto baru jika update gagal.
    if ($fotoBaru !== null) {
        deleteMenuImage($fotoBaru);
    }
    error_log('Update menu process failed.');
    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat memperbarui menu.'
    );
}

// 9. Hapus foto upload lama setelah commit berhasil
if ($fotoBaru !== null && $fotoLama !== null) {
    if (!deleteMenuImage($fotoLama)) {
        error_log('Foto lama tidak dihapus.');
    }
}

// 11. Response
sendResponse(
    200,
    'success',
    'Menu berhasil diperbarui.',
    [
        'menu' => [
            'id' => $menuId,
            'kode_menu' => $menu['kode_menu'],
            'nama_menu' => $namaMenu,
            'kategori' => $kategori,
            'harga' => $harga,
            'foto' => $fotoFinal,
            'is_favorit' => (bool) $isFavorit,
            'is_active' => (bool) $isActive,
            'allow_sugar_modifier' => $supportsModifier,
            'allow_ice_modifier' => $supportsModifier,
            'available' => $available,
            'max_qty' => $isActive
                ? $normal['max_qty']
                : 0,
            'max_qty_optional' => $isActive
                ? $optional['max_qty']
                : 0,
            'status_bahan' => $status
        ]
    ]
);
