# API Contract — Sudut Biru POS

**Version:** 0.1.0  
**Status:** Core Authentication Ready  
**Backend:** PHP Native + MySQL/MariaDB  
**Authentication:** PHP Session + CSRF Token

## 1. Base URL

Local development:

`http://localhost/pos-sudut-biru-be/api`

Base URL dapat disesuaikan dengan alamat server backend saat integrasi.

## 2. Standard Response

Seluruh endpoint menggunakan format JSON berikut:

```json
{
    "status": "success",
    "message": "Pesan response",
    "data": null
}
```

## 3. Available Endpoints

| Method | Endpoint | Authentication | CSRF |
|---|---|---|---|
| GET | /health.php | No | No |
| POST | /auth/login.php | No | No |
| GET | /auth/check-session.php | Yes | No |
| POST | /auth/logout.php | Yes | Yes |

## 4. Health Check

**GET /health.php**

Response 200:

```json
{
    "status": "success",
    "message": "API Sudut Biru POS berjalan normal.",
    "data": {
        "app_env": "local",
        "database": "sudut_biru_pos",
        "db_version": "10.4.28-MariaDB",
        "server_time": "2026-11-26 23:58:24"
    }
}
```

## 5. Login

**POST /auth/login.php**

Header:

`Content-Type: application/json`

Request body:

```json
{
    "username": "FA1707",
    "password": "PASSWORD_ASLI",
    "role": "admin"
}
```

Role yang tersedia: `admin` dan `kasir`.

Response 200:

```json
{
    "status": "success",
    "message": "Login berhasil.",
    "data": {
        "user": {
            "id": 1,
            "name": "Feylisha Azzahra",
            "username": "FA1707",
            "email": "admin@sudutbiru.id",
            "role": "admin",
            "shift_id": null,
            "must_change_password": false
        },
        "csrf_token": "TOKEN_DARI_BACKEND"
    }
}
```

## 6. Check Session

**GET /auth/check-session.php**

Tidak membutuhkan request body.

Response 200 mengembalikan data user dan CSRF token dengan struktur data yang sama seperti login, serta pesan `Session aktif.`.

Jika session tidak valid, backend mengembalikan status 401.

## 7. Logout

**POST /auth/logout.php**

Header:

`X-CSRF-Token: TOKEN_DARI_BACKEND`

Tidak membutuhkan request body.

Response 200:

```json
{
    "status": "success",
    "message": "Logout berhasil.",
    "data": null
}
```

## 8. HTTP Status Codes

| Code | Description |
|---|---|
| 200 | Request berhasil |
| 401 | Kredensial atau session tidak valid |
| 403 | Hak akses atau CSRF token tidak valid |
| 404 | Resource tidak ditemukan |
| 405 | HTTP method tidak sesuai |
| 422 | Validasi input gagal |
| 500 | Internal server error |

## 9. Frontend Integration Rules

- Gunakan `credentials: "include"` pada request Fetch API.
- Gunakan password asli ketika login, bukan password hash.
- Arahkan pengguna berdasarkan role yang dikembalikan backend.
- Jalankan check-session ketika halaman yang dilindungi dibuka atau di-refresh.
- Sertakan CSRF token pada request perubahan data yang membutuhkan autentikasi.
- Jika mendapatkan status 401 pada halaman yang dilindungi, arahkan pengguna ke halaman login.
- Jika mendapatkan status 403, tampilkan pesan akses ditolak.
- Jangan menyimpan password maupun session ID secara manual di localStorage.
- Gunakan origin yang sama selama integrasi lokal apabila memungkinkan.

## 10. Development Status

Core Authentication:
- Login Admin dan Kasir
- Session validation
- Logout
- Role authorization helper
- CSRF protection

Upcoming Features:
- Profile management
- Change password
- Forgot and reset password
- Menu management
- Inventory management
- Transactions and payment
- Shift management
- Staff management
- Dashboard and reports


## Forgot Password

Endpoint: POST /api/auth/forgot-password.php

Authentication: Tidak diperlukan
CSRF Token: Tidak diperlukan

Request Body:
{
    "email": "user@gmail.com"
}

Success Response (200):
{
    "status": "success",
    "message": "Jika email terdaftar, link reset password akan dikirim.",
    "data": null
}

Ketentuan:
- Berlaku untuk Admin dan Kasir.
- Email harus terdaftar pada akun aktif.
- Token berlaku selama 30 menit.
- Token hanya dapat digunakan satu kali.
- Cooldown permintaan: 1 menit per akun.
- Permintaan baru yang diterima menonaktifkan token lama.
- Response untuk email terdaftar dan tidak terdaftar sama.

## Validate Reset Token

Endpoint: GET /api/auth/reset-password.php?token=TOKEN

Authentication: Tidak diperlukan

Success Response (200):
{
    "status": "success",
    "message": "Token valid.",
    "data": {
        "valid": true
    }
}

Error Response (400):
Token tidak valid, kedaluwarsa, atau sudah digunakan.

## Reset Password

Endpoint: POST /api/auth/reset-password.php

Authentication: Tidak diperlukan
CSRF Token: Tidak diperlukan

Request Body:
{
    "token": "TOKEN_DARI_EMAIL",
    "password": "PasswordBaru123!",
    "confirm_password": "PasswordBaru123!"
}

Success Response (200):
{
    "status": "success",
    "message": "Password berhasil direset. Silakan login kembali.",
    "data": null
}

Ketentuan:
- Password minimal 8 byte dan maksimal 72 byte.
- Password dan confirm_password harus sama.
- Token wajib valid dan belum digunakan.
- Seluruh session lama pengguna dinonaktifkan.
- Pengguna diarahkan kembali ke halaman login.

Error Codes:
- 400: Token tidak valid.
- 422: Input password tidak valid.
- 500: Kesalahan server.


## Get Profile

Endpoint: GET /api/auth/profile.php

Authentication: Required
CSRF Token: Not required
Role: Admin, Kasir

Success Response (200):
{
    "status": "success",
    "message": "Profil berhasil diambil.",
    "data": {
        "user": {
            "id": 1,
            "name": "Feylisha Azzahra",
            "username": "FA1707",
            "email": "user@gmail.com",
            "role": "admin",
            "is_active": true,
            "shift_id": null,
            "must_change_password": false
        }
    }
}

Error Codes:
- 401: Session tidak valid.


## Update Profile

Endpoint: PUT /api/auth/profile.php

Authentication: Required
CSRF Token: Required
Role: Admin, Kasir

Headers:
- Content-Type: application/json
- X-CSRF-Token: TOKEN_CSRF

Request Body:
{
    "name": "Nama Lengkap Baru"
}

Success Response (200):
{
    "status": "success",
    "message": "Profil berhasil diperbarui.",
    "data": {
        "user": {
            "id": 1,
            "name": "Nama Lengkap Baru",
            "username": "FA1707",
            "email": "user@gmail.com",
            "role": "admin",
            "is_active": true,
            "shift_id": null,
            "must_change_password": false
        }
    }
}

Ketentuan:
- Pengguna hanya dapat mengubah profil sendiri.
- Nama wajib diisi, maksimal 100 karakter.
- Username, email, role, dan status tidak dapat
  diubah melalui endpoint ini.

Error Codes:
- 401: Session tidak valid.
- 403: CSRF token tidak valid.
- 422: Input tidak valid.


## Change Password

Endpoint: POST /api/auth/change-password.php

Authentication: Required
CSRF Token: Required
Role: Admin, Kasir

Headers:
- Content-Type: application/json
- X-CSRF-Token: TOKEN_CSRF

Request Body:
{
    "current_password": "PasswordLama",
    "new_password": "PasswordBaru123!",
    "confirm_password": "PasswordBaru123!"
}

Success Response (200):
{
    "status": "success",
    "message": "Password berhasil diperbarui.",
    "data": {
        "csrf_token": "TOKEN_CSRF_BARU"
    }
}

Ketentuan:
- Password lama wajib benar.
- Password baru minimal 8 byte dan maksimal 72 byte.
- Password baru harus berbeda dari password lama.
- Konfirmasi password harus sesuai.
- Session perangkat saat ini tetap aktif.
- Session perangkat lain dinonaktifkan.
- Reset password token sebelumnya dinonaktifkan.
- Frontend wajib memperbarui CSRF token
  menggunakan token baru dari response.

Error Codes:
- 401: Session tidak valid.
- 403: CSRF token tidak valid.
- 422: Input atau password tidak sesuai.
- 500: Kesalahan server.


# Menu Management

## GET Menu

Endpoint: GET /api/menus/index.php

Authentication: Required
Role: Admin, Kasir
CSRF Token: Not required

Query Parameters:
- kategori: Coffee, Non-Coffee, Bakery (optional)
- search: Nama atau kode menu (optional)
- favorit: 0 atau 1 (optional)

Success Response (200):

{
    "status": "success",
    "message": "Daftar menu berhasil diambil.",
    "data": {
        "menus": [
            {
                "id": 3,
                "kode_menu": "BR-003",
                "nama_menu": "Cafe Latte",
                "kategori": "Coffee",
                "harga": 30000,
                "foto": null,
                "is_favorit": true,
                "is_active": true,
                "allow_sugar_modifier": true,
                "allow_ice_modifier": true,
                "available": true,
                "max_qty": 4,
                "max_qty_optional": 4,
                "status_bahan": "tersedia"
            }
        ],
        "total": 1
    }
}

Business Rules:
- Admin dapat melihat seluruh menu.
- Kasir hanya dapat melihat menu aktif.
- Harga sudah termasuk pajak.
- Ketersediaan menu dihitung berdasarkan resep SOP.
- max_qty menggunakan resep normal.
- max_qty_optional menggunakan No Sugar dan No Ice
  untuk kategori minuman.
- available menunjukkan apakah menu memungkinkan
  untuk dijual.
- Sugar dan ice modifier ditentukan berdasarkan
  kategori menu, bukan kolom database.
- Bakery tidak mendukung modifier.
- GET Menu tidak mengubah stok.

Status Bahan:
- tersedia: Menu dapat dipesan dengan resep normal.
- habis: Menu tidak dapat dipesan atau belum memiliki SOP.
- modifier_required: Menu hanya dapat dipesan dengan
  penyesuaian modifier tertentu.
- nonaktif: Menu telah dinonaktifkan.

Error Codes:
- 401: Session tidak valid.
- 405: Method tidak diizinkan.
- 422: Parameter tidak valid.


## Create Menu

Endpoint: POST /api/menus/index.php

Authentication: Required
Role: Admin
CSRF Token: Required

Content-Type:
- multipart/form-data untuk upload foto.
- application/json jika tidak mengirim foto.

Request Fields:
- kode_menu: string, required, unique, max 20.
- nama_menu: string, required, max 100.
- kategori: Coffee, Non-Coffee, Bakery.
- harga: integer positif.
- is_favorit: 0 atau 1, optional, default 0.
- foto: file, optional.

Success Response (201):

{
    "status": "success",
    "message": "Menu berhasil ditambahkan.",
    "data": {
        "menu": {
            "id": 7,
            "kode_menu": "BR-007",
            "nama_menu": "Caramel Latte",
            "kategori": "Coffee",
            "harga": 35000,
            "foto": null,
            "is_favorit": false,
            "is_active": true,
            "allow_sugar_modifier": true,
            "allow_ice_modifier": true,
            "available": false,
            "max_qty": 0,
            "max_qty_optional": 0,
            "status_bahan": "habis"
        }
    }
}

Business Rules:
- Hanya Admin yang dapat menambahkan menu.
- Kode menu harus unik.
- Kode menu menggunakan huruf, angka, dan tanda hubung.
- Menu baru aktif secara default.
- Menu baru tanpa resep SOP tidak dapat dijual.
- Tidak menerima input stok atau resep dari FE.
- Foto bersifat opsional.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 409: Kode menu sudah digunakan.
- 422: Input tidak valid.
- 500: Kesalahan server.


## Update Menu

Endpoint: POST /api/menus/update.php

Authentication: Required
Role: Admin
CSRF Token: Required

Content-Type:
- multipart/form-data untuk upload foto.
- application/json jika tidak mengganti foto.

Request Fields:
- id: integer, required.
- nama_menu: string, optional.
- kategori: string, optional.
- harga: integer, optional.
- is_favorit: 0 atau 1, optional.
- is_active: 0 atau 1, optional.
- foto: file, optional.

Example JSON Request:

{
    "id": 7,
    "nama_menu": "Caramel Latte",
    "harga": 38000,
    "is_favorit": 1
}

Success Response (200):

{
    "status": "success",
    "message": "Menu berhasil diperbarui.",
    "data": {
        "menu": {
            "id": 7,
            "kode_menu": "BR-007",
            "nama_menu": "Caramel Latte",
            "kategori": "Coffee",
            "harga": 38000,
            "foto": null,
            "is_favorit": true,
            "is_active": true,
            "allow_sugar_modifier": true,
            "allow_ice_modifier": true,
            "available": false,
            "max_qty": 0,
            "max_qty_optional": 0,
            "status_bahan": "habis"
        }
    }
}

Business Rules:
- Mendukung partial update.
- Field yang tidak dikirim mempertahankan nilai lama.
- Kode menu tidak dapat diubah.
- Foto lama dipertahankan jika tidak ada foto baru.
- Foto upload lama dibersihkan setelah update berhasil.
- Foto bawaan dengan nama manual tidak dihapus otomatis.
- Menu dengan resep tidak dapat diubah dari kategori
  minuman menjadi bakery atau sebaliknya.
- Tidak mengubah stok atau komposisi resep.
- Menu nonaktif dapat diaktifkan kembali dengan
  mengirim is_active: 1.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 404: Menu tidak ditemukan.
- 422: Input tidak valid.
- 500: Kesalahan server.


## Delete Menu

Endpoint: DELETE /api/menus/delete.php

Authentication: Required
Role: Admin
CSRF Token: Required

Content-Type: application/json

Request Body:

{
    "id": 7
}

Success Response (200):

{
    "status": "success",
    "message": "Menu berhasil dinonaktifkan.",
    "data": {
        "id": 7,
        "kode_menu": "BR-007",
        "nama_menu": "Caramel Latte",
        "is_active": false
    }
}

Business Rules:
- Menggunakan soft delete.
- is_active diubah menjadi 0.
- Menu nonaktif tidak muncul pada POS Kasir.
- Data resep, foto, dan riwayat transaksi dipertahankan.
- Tidak mengubah stok inventory.
- Request ulang untuk menu yang sudah nonaktif
  tetap menghasilkan status 200.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 404: Menu tidak ditemukan.
- 422: ID menu tidak valid.


## Menu Image Handling

Allowed Formats:
- JPEG/JPG
- PNG
- WebP

Maximum File Size: 2 MB

Form Field: foto

Storage Directory:
uploads/menus/

Database Storage:
Relative path.

Example:
uploads/menus/54e239ace278cd458ae968c138e671ad.png

Frontend Image URL:
BACKEND_BASE_URL + "/" + menu.foto

BACKEND_BASE_URL merupakan URL root backend,
bukan URL yang berakhiran /api.

Jika foto bernilai null, gunakan placeholder image.

Untuk multipart/form-data, jangan menetapkan
Content-Type secara manual. Browser akan
menentukan multipart boundary secara otomatis.


# Inventory Management (Read-only)

## GET Inventory

Endpoint: GET /api/inventory/index.php

Authentication: Required
Role: Admin
CSRF Token: Not required

Query Parameters:
- search: Nama inventory item (optional).
- status: tersedia, menipis, habis (optional).

Success Response (200):

Contoh untuk filter status=menipis:

{
    "status": "success",
    "message": "Data inventory berhasil diambil.",
    "data": {
        "items": [
            {
                "id": 4,
                "nama_item": "Cup",
                "tipe": "bahan",
                "satuan": "pcs",
                "stok": 4,
                "minimum_stok": 5,
                "status_stok": "menipis",
                "updated_at": "2026-12-03 15:00:00"
            }
        ],
        "total": 1,
        "summary": {
            "total_items": 10,
            "tersedia": 8,
            "menipis": 1,
            "habis": 1
        }
    }
}

Response Notes:
- total merupakan jumlah item setelah filter.
- summary dihitung sebelum filter status,
  tetapi tetap mengikuti parameter search.
- Hanya inventory item aktif yang ditampilkan.
- stok dan minimum_stok dikirim sebagai angka.

Stock Status:
- habis: stok <= 0.
- menipis: 0 < stok <= minimum_stok.
- tersedia: stok > minimum_stok.

Business Rules:
- Inventory hanya dapat dilihat oleh Admin.
- Kasir tidak dapat mengakses detail inventory.
- Tidak tersedia fitur restock.
- Tidak tersedia fitur edit stok.
- Tidak tersedia pengelolaan supplier.
- Tidak tersedia CRUD bahan baku.
- Stok awal disimulasikan melalui database seed.
- SCM merupakan konsep sistem eksternal,
  bukan integrasi API aktual.
- Stok berkurang secara otomatis setelah
  pembayaran berhasil.

Error Codes:
- 401: Session tidak valid.
- 403: Tidak memiliki hak akses.
- 405: Method tidak diizinkan.
- 422: Parameter tidak valid.


## GET Stock Movement History

Endpoint: GET /api/inventory/history.php

Authentication: Required
Role: Admin
CSRF Token: Not required

Query Parameters:
- inventory_item_id: integer positif (optional).
- search: Nama bahan atau nomor pesanan (optional).

Success Response (200):

{
    "status": "success",
    "message": "Riwayat pemakaian stok berhasil diambil.",
    "data": {
        "movements": [
            {
                "id": 1,
                "inventory_item_id": 1,
                "nama_item": "Coffee Beans",
                "satuan": "g",
                "user_id": 2,
                "nama_staf": "Dimas Saputra",
                "transaction_id": 1,
                "no_pesanan": "ORD-001",
                "tipe_perubahan": "penjualan",
                "stok_awal": 2400,
                "jumlah_perubahan": -36,
                "stok_akhir": 2364,
                "keterangan": "Pemakaian bahan penjualan",
                "created_at": "2026-12-03 17:00:00"
            }
        ],
        "total": 1
    }
}

Empty Response (200):

{
    "status": "success",
    "message": "Riwayat pemakaian stok berhasil diambil.",
    "data": {
        "movements": [],
        "total": 0
    }
}

Business Rules:
- Hanya menampilkan tipe perubahan penjualan.
- Diurutkan berdasarkan waktu terbaru.
- Pengurangan stok menggunakan nilai negatif.
- stok_awal = stok_akhir - jumlah_perubahan.
- Tidak mengubah data inventory.
- Checkout tidak menghasilkan stock movement.
- Pembayaran berhasil menghasilkan stock movement.
- Pembatalan transaksi sebelum pembayaran
  tidak menghasilkan stock movement.

Error Codes:
- 401: Session tidak valid.
- 403: Tidak memiliki hak akses.
- 405: Method tidak diizinkan.
- 422: Parameter tidak valid.


# Recipe-Based Inventory Rules

Modifier Values:
- no: 0%
- less: 60%
- normal: 100%

Ingredient Requirement:
SOP quantity x modifier factor x order quantity

Business Rules:
- Coffee dan Non-Coffee mendukung modifier.
- Bakery tidak mendukung modifier.
- Default modifier minuman adalah normal.
- Modifier bakery bernilai null.
- Sugar hanya memengaruhi bahan bertipe sugar.
- Ice hanya memengaruhi bahan bertipe ice.
- Bahan bertipe none tidak berubah.
- Modifier tidak mengubah harga jual.
- Resep hanya dikelola melalui backend/database.
- Bahan dengan kebutuhan 0 tidak dikurangi.
- Ketersediaan menu dihitung dari bahan pembatas.
- Ketersediaan setiap menu bukan jaminan stok
  seluruh keranjang.
- Kebutuhan seluruh keranjang harus diagregasikan.
- Stok divalidasi ulang ketika pembayaran berhasil.
