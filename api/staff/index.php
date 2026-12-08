
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod(['GET', 'POST']);

requireAdmin();

// =====================================================
// 1. GET STAFF
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $search = trim($_GET['search'] ?? '');
    $status = $_GET['status'] ?? 'all';

    if (!in_array($status, ['all', 'active', 'inactive'], true)) {
        sendResponse(
            422,
            'error',
            'Filter status tidak valid.'
        );
    }

    $sql = "
        SELECT
            id,
            name,
            username,
            email,
            role,
            is_active,
            must_change_password,
            shift_id,
            created_at
        FROM users
        WHERE role = 'kasir'
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            AND (
                name LIKE ?
                OR username LIKE ?
                OR email LIKE ?
            )
        ";

        $keyword = '%' . $search . '%';

        $params[] = $keyword;
        $params[] = $keyword;
        $params[] = $keyword;
    }

    if ($status === 'active') {
        $sql .= " AND is_active = 1";
    } elseif ($status === 'inactive') {
        $sql .= " AND is_active = 0";
    }

    $sql .= " ORDER BY id DESC";

    try {

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $staff = [];

        foreach ($rows as $row) {
            $staff[] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'username' => $row['username'],
                'email' => $row['email'],
                'role' => $row['role'],
                'is_active' => (bool) $row['is_active'],
                'must_change_password' =>
                    (bool) $row['must_change_password'],
                'shift_id' => $row['shift_id'] !== null
                    ? (int) $row['shift_id']
                    : null,
                'created_at' => $row['created_at']
            ];
        }

        sendResponse(
            200,
            'success',
            'Daftar staff berhasil diambil.',
            [
                'staff' => $staff,
                'total' => count($staff)
            ]
        );

    } catch (Throwable $e) {

        error_log(
            'Get staff failed: ' . $e->getMessage()
        );

        sendResponse(
            500,
            'error',
            'Terjadi kesalahan saat mengambil daftar staff.'
        );
    }
}

// =====================================================
// 2. POST CREATE STAFF
// =====================================================

requireCsrf();

$data = getRequestData();

$name = trim($data['name'] ?? '');
$username = trim($data['username'] ?? '');
$email = trim($data['email'] ?? '');
$password = $data['password'] ?? '';

// =====================================================
// 3. VALIDASI INPUT
// =====================================================

if (
    !is_string($name) ||
    $name === '' ||
    mb_strlen($name) > 100
) {
    sendResponse(
        422,
        'error',
        'Nama wajib diisi dan maksimal 100 karakter.'
    );
}

if (
    !is_string($username) ||
    !preg_match('/^[A-Za-z0-9._-]{3,30}$/', $username)
) {
    sendResponse(
        422,
        'error',
        'Username harus 3-30 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.'
    );
}

if (
    !is_string($email) ||
    strlen($email) > 254 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {
    sendResponse(
        422,
        'error',
        'Format email tidak valid.'
    );
}

if (
    !is_string($password) ||
    strlen($password) < 8 ||
    strlen($password) > 72
) {
    sendResponse(
        422,
        'error',
        'Password sementara harus 8-72 byte.'
    );
}

// =====================================================
// 4. HASH PASSWORD
// =====================================================

$passwordHash = password_hash(
    $password,
    PASSWORD_DEFAULT
);

if ($passwordHash === false) {
    sendResponse(
        500,
        'error',
        'Password gagal diproses.'
    );
}

// =====================================================
// 5. SIMPAN STAFF
// =====================================================

try {

    $stmt = $pdo->prepare("
        INSERT INTO users (
            name,
            username,
            email,
            password_hash,
            role,
            is_active,
            must_change_password
        ) VALUES (
            ?, ?, ?, ?, 'kasir', 1, 1
        )
    ");

    $stmt->execute([
        $name,
        $username,
        $email,
        $passwordHash
    ]);

    $staffId = (int) $pdo->lastInsertId();

    sendResponse(
        201,
        'success',
        'Staff berhasil ditambahkan.',
        [
            'staff' => [
                'id' => $staffId,
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'role' => 'kasir',
                'is_active' => true,
                'must_change_password' => true,
                'shift_id' => null
            ]
        ]
    );

} catch (PDOException $e) {

    error_log(
        'Create staff failed: ' . $e->getMessage()
    );

    if (
        $e->getCode() === '23000' ||
        (int) ($e->errorInfo[1] ?? 0) === 1062
    ) {
        sendResponse(
            409,
            'error',
            'Username atau email sudah digunakan.'
        );
    }

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat menambahkan staff.'
    );

} catch (Throwable $e) {

    error_log(
        'Create staff failed: ' . $e->getMessage()
    );

    sendResponse(
        500,
        'error',
        'Terjadi kesalahan saat menambahkan staff.'
    );
}
