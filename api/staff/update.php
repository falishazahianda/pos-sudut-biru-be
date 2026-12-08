
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('POST');
requireAdmin();
requireCsrf();

$data = getRequestData();

$id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
$name = trim($data['name'] ?? '');
$username = trim($data['username'] ?? '');
$email = trim($data['email'] ?? '');

if (!$id || $id <= 0) {
    sendResponse(422, 'error', 'ID staff tidak valid.');
}

if ($name === '' || strlen($name) > 100) {
    sendResponse(422, 'error', 'Nama wajib diisi dan maksimal 100 karakter.');
}

if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $username)) {
    sendResponse(422, 'error', 'Username harus 3-30 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.');
}

if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendResponse(422, 'error', 'Format email tidak valid.');
}

try {
    // Pastikan akun yang akan diedit adalah staff/kasir.
    $check = $pdo->prepare("
        SELECT id
        FROM users
        WHERE id = :id AND role = 'kasir'
        LIMIT 1
    ");
    $check->execute(['id' => $id]);

    if (!$check->fetch()) {
        sendResponse(404, 'error', 'Staff tidak ditemukan.');
    }

    // Update data staff.
    $stmt = $pdo->prepare("
        UPDATE users
        SET
            name = :name,
            username = :username,
            email = :email,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id AND role = 'kasir'
    ");

    $stmt->execute([
        'name' => $name,
        'username' => $username,
        'email' => $email,
        'id' => $id
    ]);

    // Ambil data terbaru.
    $result = $pdo->prepare("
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
        WHERE id = :id
        LIMIT 1
    ");
    $result->execute(['id' => $id]);

    $staff = $result->fetch();

    $staff['is_active'] = (bool) $staff['is_active'];
    $staff['must_change_password'] = (bool) $staff['must_change_password'];

    sendResponse(200, 'success', 'Data staff berhasil diperbarui.', [
        'staff' => $staff
    ]);

} catch (PDOException $e) {
    $mysqlError = $e->errorInfo[1] ?? null;

    if ($e->getCode() === '23000' || $mysqlError === 1062) {
        sendResponse(409, 'error', 'Username atau email sudah digunakan.');
    }

    throw $e;
}