
<?php

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../helpers/inventory.php';
require_once __DIR__ . '/../../helpers/upload.php';
require_once __DIR__ . '/../../helpers/inventory-write.php';

requireMethod(['GET', 'POST']);

$user = requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Multipart form fields are parsed by PHP into $_POST.
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
    if ($contentType === 'multipart/form-data') {
        $data = $_POST;
        if (empty($data) && empty($_FILES)) {
            sendResponse(422, 'error', 'Data form tidak terbaca. Periksa multipart boundary dan batas ukuran request PHP.');
        }
    } else {
        $data = getRequestData();
    }

    $kodeMenu = $data['kode_menu'] ?? ('BR-' . strtoupper(bin2hex(random_bytes(6))));
    $namaMenu = $data['nama_menu'] ?? '';
    $kategori = $data['kategori'] ?? '';
    $harga = $data['harga'] ?? '';
    $isFavorit = $data['is_favorit'] ?? '0';

    // 1. Validasi tipe input
    if (
        !is_string($kodeMenu) ||
        !is_string($namaMenu) ||
        !is_string($kategori)
    ) {
        sendResponse(
            422,
            'error',
            'Format input tidak valid.'
        );
    }

    $kodeMenu = strtoupper(trim($kodeMenu));
    $namaMenu = trim($namaMenu);

    // 2. Validasi kode menu
    if (
        $kodeMenu === '' ||
        strlen($kodeMenu) > 20 ||
        !preg_match('/^[A-Z0-9-]+$/', $kodeMenu)
    ) {
        sendResponse(
            422,
            'error',
            'Kode menu tidak valid.'
        );
    }

    // 3. Validasi nama menu
    if (
        $namaMenu === '' ||
        mb_strlen($namaMenu) > 100
    ) {
        sendResponse(
            422,
            'error',
            'Nama menu wajib diisi dan maksimal 100 karakter.'
        );
    }

    // 4. Validasi kategori
    $allowedCategories = [
        'Coffee',
        'Non-Coffee',
        'Bakery'
    ];

    if (!in_array(
        $kategori,
        $allowedCategories,
        true
    )) {
        sendResponse(
            422,
            'error',
            'Kategori tidak valid.'
        );
    }

    // 5. Validasi harga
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

    // 6. Validasi favorit
    if (!in_array(
        $isFavorit,
        [0, 1, '0', '1'],
        true
    )) {
        sendResponse(
            422,
            'error',
            'Status favorit tidak valid.'
        );
    }

    $isFavorit = (int) $isFavorit;

    // 7. Cek duplikasi kode menu
    $stmt = $pdo->prepare("
        SELECT id
        FROM menus
        WHERE kode_menu = ?
        LIMIT 1
    ");

    $stmt->execute([$kodeMenu]);

    if ($stmt->fetch()) {
        sendResponse(
            409,
            'error',
            'Kode menu sudah digunakan.'
        );
    }

    // 8. Upload foto dan simpan menu
    $foto = null;

    try {

        $pdo->beginTransaction();
        $recipeRows = resolveRecipeRows($pdo, $data['recipes'] ?? null, $kategori);

        $foto = uploadMenuImage(
            $_FILES['foto'] ?? null
        );

        $stmt = $pdo->prepare("
            INSERT INTO menus (
                kode_menu,
                nama_menu,
                kategori,
                harga,
                foto,
                is_favorit,
                is_active
            )
            VALUES (?, ?, ?, ?, ?, ?, 1)
        ");

        $stmt->execute([
            $kodeMenu,
            $namaMenu,
            $kategori,
            $harga,
            $foto,
            $isFavorit
        ]);

        $menuId = (int) $pdo->lastInsertId();
        insertRecipeRows($pdo, $menuId, $recipeRows);
        $normal = getMenuAvailability($pdo, $menuId);
        $optional = supportsModifier($kategori)
            ? getMenuAvailability($pdo, $menuId, 'no', 'no') : $normal;
        $pdo->commit();

    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($foto !== null) deleteMenuImage($foto);

        sendResponse(
            422,
            'error',
            $e->getMessage()
        );

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();

        // Hapus foto jika penyimpanan database gagal.
        if ($foto !== null) {
            if (!deleteMenuImage($foto)) {
                error_log('Gagal membersihkan foto menu.');
            }
        }

        if (
            $e instanceof PDOException &&
            (int) ($e->errorInfo[1] ?? 0) === 1062
        ) {
            sendResponse(
                409,
                'error',
                'Kode menu sudah digunakan.'
            );
        }

        error_log('Create menu process failed.');

        sendResponse(
            500,
            'error',
            'Terjadi kesalahan saat menambahkan menu.'
        );
    }

    // 9. Response
    sendResponse(
        201,
        'success',
        'Menu berhasil ditambahkan.',
        [
            'menu' => [
                'id' => $menuId,
                'kode_menu' => $kodeMenu,
                'nama_menu' => $namaMenu,
                'kategori' => $kategori,
                'harga' => $harga,
                'foto' => $foto,
                'is_favorit' => (bool) $isFavorit,
                'is_active' => true,
                'allow_sugar_modifier' =>
                    supportsModifier($kategori),
                'allow_ice_modifier' =>
                    supportsModifier($kategori),
                'available' => $optional['available'],
                'max_qty' => $normal['max_qty'],
                'max_qty_optional' => $optional['max_qty'],
                'status_bahan' => !$optional['available'] ? 'habis' : (!$normal['available'] ? 'modifier_required' : 'tersedia')
            ]
        ]
    );
}


// 1. Ambil query parameter
$kategori = $_GET['kategori'] ?? '';
$search = $_GET['search'] ?? '';
$favorit = $_GET['favorit'] ?? '';

// 2. Validasi parameter
if (
    !is_string($kategori) ||
    !is_string($search) ||
    !is_string($favorit)
) {
    sendResponse(422, 'error', 'Parameter tidak valid.');
}

$allowedCategories = [
    'Coffee',
    'Non-Coffee',
    'Bakery'
];

if (
    $kategori !== '' &&
    !in_array($kategori, $allowedCategories, true)
) {
    sendResponse(422, 'error', 'Kategori tidak valid.');
}

if (!in_array($favorit, ['', '0', '1'], true)) {
    sendResponse(422, 'error', 'Filter favorit tidak valid.');
}

// 3. Query dasar
$sql = "
    SELECT
        id,
        kode_menu,
        nama_menu,
        kategori,
        harga,
        foto,
        is_favorit,
        is_active
    FROM menus
    WHERE 1 = 1
";

$params = [];

// Kasir hanya dapat melihat menu aktif
if ($user['role'] === 'kasir') {
    $sql .= " AND is_active = 1";
}

// Filter kategori
if ($kategori !== '') {
    $sql .= " AND kategori = ?";
    $params[] = $kategori;
}

// Pencarian nama atau kode menu
if (trim($search) !== '') {
    $sql .= "
        AND (
            nama_menu LIKE ?
            OR kode_menu LIKE ?
        )
    ";

    $keyword = '%' . trim($search) . '%';

    $params[] = $keyword;
    $params[] = $keyword;
}

// Filter favorit
if ($favorit !== '') {
    $sql .= " AND is_favorit = ?";
    $params[] = (int) $favorit;
}

$sql .= " ORDER BY is_favorit DESC, nama_menu ASC";

// 4. Eksekusi query
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$menus = $stmt->fetchAll(PDO::FETCH_ASSOC);

$result = [];

// 5. Hitung ketersediaan setiap menu
foreach ($menus as $menu) {

    $menuId = (int) $menu['id'];
    $isActive = (bool) $menu['is_active'];

    $supportsModifier = supportsModifier(
        $menu['kategori']
    );

    // Ketersediaan berdasarkan resep normal
    $normal = getMenuAvailability(
        $pdo,
        $menuId
    );

    // Ketersediaan tanpa gula dan es
    $optional = $supportsModifier
        ? getMenuAvailability(
            $pdo,
            $menuId,
            'no',
            'no'
        )
        : $normal;

    $available = $isActive && $optional['available'];

    // Status ketersediaan
    if (!$isActive) {
        $status = 'nonaktif';
    } elseif (!$available) {
        $status = 'habis';
    } elseif (!$normal['available']) {
        $status = 'modifier_required';
    } else {
        $status = 'tersedia';
    }

    // 6. Format response
    $result[] = [
        'id' => $menuId,
        'kode_menu' => $menu['kode_menu'],
        'nama_menu' => $menu['nama_menu'],
        'kategori' => $menu['kategori'],
        'harga' => (int) $menu['harga'],
        'foto' => $menu['foto'],

        'is_favorit' => (bool) $menu['is_favorit'],
        'is_active' => $isActive,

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
    ];
}

// 7. Kirim response
sendResponse(
    200,
    'success',
    'Daftar menu berhasil diambil.',
    [
        'menus' => $result,
        'total' => count($result)
    ]
);
