
<?php

/**
 * Upload foto menu.
 *
 * Return:
 * - Relative path jika berhasil.
 * - null jika tidak ada file.
 */
function uploadMenuImage(?array $file): ?string
{
    // Foto bersifat opsional.
    if (
        $file === null ||
        $file['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    // Validasi proses upload.
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException(
            'Upload foto gagal.'
        );
    }

    // Maksimum ukuran 2 MB.
    $maxSize = 2 * 1024 * 1024;
    if (
        $file['size'] <= 0 ||
        $file['size'] > $maxSize
    ) {
        throw new InvalidArgumentException(
            'Ukuran foto maksimal 2 MB.'
        );
    }

    // Pastikan file berasal dari HTTP upload.
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException(
            'File upload tidak valid.'
        );
    }

    // Validasi MIME type aktual.
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file(
        $file['tmp_name']
    );

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowedTypes[$mimeType])) {
        throw new InvalidArgumentException(
            'Format foto harus JPG, PNG, atau WebP.'
        );
    }

    // Pastikan file dapat dikenali sebagai gambar.
    if (
        @getimagesize($file['tmp_name']) === false
    ) {
        throw new InvalidArgumentException(
            'File bukan gambar yang valid.'
        );
    }

    // Tentukan folder penyimpanan.
    $uploadDir =
        __DIR__ . '/../uploads/menus/';

    if (!is_dir($uploadDir)) {
        if (
            !mkdir($uploadDir, 0755, true) &&
            !is_dir($uploadDir)
        ) {
            throw new RuntimeException(
                'Folder upload tidak dapat dibuat.'
            );
        }
    }

    // Generate nama file acak.
    $extension = $allowedTypes[$mimeType];

    $filename =
        bin2hex(random_bytes(16))
        . '.'
        . $extension;

    $destination = $uploadDir . $filename;

    // Simpan gambar.
    if (
        !move_uploaded_file(
            $file['tmp_name'],
            $destination
        )
    ) {
        throw new RuntimeException(
            'Foto gagal disimpan.'
        );
    }

    // Return relative path untuk database.
    return 'uploads/menus/' . $filename;
}


/**
 * Menghapus foto menu dari penyimpanan.
 */
function deleteMenuImage(?string $relativePath): bool
{
    if (empty($relativePath)) {
        return true;
    }

    // Hanya izinkan path foto di folder menu.
    if (!preg_match(
        '#^uploads/menus/[a-f0-9]{32}\.(jpg|png|webp)$#',
        $relativePath
    )) {
        return false;
    }

    $absolutePath =
        __DIR__ . '/../' . $relativePath;

    if (!is_file($absolutePath)) {
        return true;
    }

    return unlink($absolutePath);
}
