
<?php

require_once __DIR__ . '/../../bootstrap.php';

requireMethod('POST');
requireAdmin();
requireCsrf();

$data = getRequestData();

$id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    sendResponse(422, 'error', 'ID staff tidak valid.');
}

if (!array_key_exists('is_active', $data) || !is_bool($data['is_active'])) {
    sendResponse(422, 'error', 'Status aktif harus berupa boolean true atau false.');
}

$isActive = $data['is_active'];

try {
    $pdo->beginTransaction();

    // Kunci data staff agar perubahan status aman dari proses bersamaan.
    $stmt = $pdo->prepare("
        SELECT id, name, username, role, is_active, shift_id
        FROM users
        WHERE id = :id
        FOR UPDATE
    ");
    $stmt->execute(['id' => $id]);

    $staff = $stmt->fetch();

    if (!$staff || $staff['role'] !== 'kasir') {
        $pdo->rollBack();
        sendResponse(404, 'error', 'Staff tidak ditemukan.');
    }

    // Cegah penonaktifan kasir yang masih memiliki shift aktif.
    if (!$isActive && $staff['is_active'] && $staff['shift_id'] !== null) {
        $shiftStmt = $pdo->prepare("
            SELECT id
            FROM shifts
            WHERE id = :shift_id
              AND ended_at IS NULL
            LIMIT 1
            FOR UPDATE
        ");
        $shiftStmt->execute(['shift_id' => $staff['shift_id']]);

        if ($shiftStmt->fetch()) {
            $pdo->rollBack();
            sendResponse(409, 'error', 'Staff masih memiliki shift aktif. Akhiri shift terlebih dahulu.');
        }
    }

    // Ubah status dan invalidasi sesi login lama.
    $update = $pdo->prepare("
        UPDATE users
        SET
            is_active = :is_active,
            session_version = session_version + 1,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
          AND role = 'kasir'
    ");

    $update->execute([
        'is_active' => $isActive ? 1 : 0,
        'id' => $id
    ]);

    $pdo->commit();

    sendResponse(
        200,
        'success',
        $isActive
            ? 'Staff berhasil diaktifkan.'
            : 'Staff berhasil dinonaktifkan.',
        [
            'staff' => [
                'id' => (int) $staff['id'],
                'name' => $staff['name'],
                'username' => $staff['username'],
                'is_active' => $isActive
            ]
        ]
    );

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    throw $e;
}