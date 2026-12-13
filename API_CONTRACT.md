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
    "password": "PASSWORD_ASLI"
}
```

Backend mengambil peran dari database. FE mengirim username dan password saja. Jika data.user.must_change_password bernilai true, tampilkan ganti sandi terlebih dahulu. Gunakan data.user.role untuk memilih workspace admin atau kasir.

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

Completed Features:
- Core Authentication (Login, Session, Logout)
- Role authorization dan CSRF protection
- Profile management
- Change password
- Forgot password dan reset password melalui email
- Menu management
- Inventory management (Read-only)
- Shift management dan shift history
- Transaction management dan payment
- Transaction history
- Staff management
- Admin dashboard
- Monthly sales report
- PDF report export

In Progress:
- Force change password enforcement (Frontend integration)
- Final API contract review
- Final integration testing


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

## Force Change Password

Authentication: Required
Role: Admin, Kasir

Ketentuan:
- Pengguna dengan must_change_password bernilai true wajib mengganti password sebelum menggunakan fitur lainnya.
- Pembatasan berlaku untuk Admin dan Kasir.
- Pemeriksaan dilakukan melalui helper requireLogin().
- Secara default, requireLogin() akan menolak akses jika pengguna masih wajib mengganti password.
- Pengguna tetap diperbolehkan mengakses check-session, change-password, dan logout.
- Endpoint forgot-password dan reset-password publik tetap dapat diakses tanpa login.
- Endpoint reset-password staff oleh Admin tetap memerlukan
  autentikasi Admin dan CSRF.
- Setelah password berhasil diganti, must_change_password diatur menjadi false.
- Pembatasan akses dilakukan di backend sehingga tidak dapat dilewati hanya dengan mengubah navigasi frontend.

Error Response (403):

```json
{
    "status": "error",
    "message": "Anda wajib mengganti kata sandi sebelum menggunakan fitur lainnya.",
    "data": {
        "code": "PASSWORD_CHANGE_REQUIRED"
    }
}
```

Error Codes:
- 401: Session tidak valid.
- 403: Password wajib diganti sebelum mengakses fitur lainnya.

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


# Shift Management

## Get Current Shift

Endpoint: GET /api/shifts/current.php

Authentication: Required
Role: Kasir
CSRF Token: Not required

Success Response (200):

{
    "status": "success",
    "message": "Status shift berhasil diambil.",
    "data": {
        "cashier": {
            "username": "AL1709",
            "name": "Ayu Lestari"
        },
        "has_active_shift": true,
        "outlet_has_active_shift": true,
        "can_start_shift": false,
        "can_transact": true,
        "shift": {
            "id": 4,
            "tanggal": "2026-12-05",
            "jam_mulai": "14:30:00",
            "jam_selesai": null,
            "status": "aktif"
        },
        "active_cashier": {
            "username": "AL1709",
            "name": "Ayu Lestari"
        }
    }
}

Response Notes:
- has_active_shift: Kasir memiliki shift aktif.
- outlet_has_active_shift: Terdapat shift aktif.
- can_start_shift: Kasir dapat memulai shift.
- can_transact: Kasir dapat melakukan transaksi.
- shift: Detail shift milik kasir yang login.
- active_cashier: Kasir yang sedang bertugas.

Business Rules:
- Sistem hanya memiliki satu outlet, Pondok Labu.
- Maksimal satu shift aktif dalam seluruh sistem.
- Login dan shift merupakan dua proses berbeda.
- Logout tidak mengakhiri shift.
- Setelah login, FE wajib mengecek current shift.
- Staff ID ditampilkan menggunakan username.
- ID numerik digunakan untuk kebutuhan internal.


## Start Shift

Endpoint: POST /api/shifts/current.php

Authentication: Required
Role: Kasir
CSRF Token: Required
Request Body: None

Success Response: 201 Created

Response structure sama seperti Get Current Shift,
dengan kondisi has_active_shift dan can_transact
bernilai true.

Business Rules:
- Identitas kasir diambil dari session.
- Tanggal dan jam mulai ditentukan backend.
- Shift tidak dapat dimulai jika masih terdapat
  shift aktif milik kasir sendiri atau kasir lain.
- Tidak mengubah stok inventory.
- Pergantian shift dilakukan secara manual.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 409: Masih terdapat shift aktif.
- 500: Kesalahan server.


## End Shift

Endpoint: POST /api/shifts/end.php

Authentication: Required
Role: Kasir
CSRF Token: Required
Request Body: None

Success Response (200):

{
    "status": "success",
    "message": "Shift berhasil diselesaikan.",
    "data": {
        "cashier": {
            "username": "AL1709",
            "name": "Ayu Lestari"
        },
        "has_active_shift": false,
        "can_transact": false,
        "shift": {
            "id": 4,
            "tanggal": "2026-12-05",
            "jam_mulai": "14:30:00",
            "jam_selesai": "18:30:00",
            "status": "selesai"
        },
        "summary": {
            "total_transactions": 3,
            "total_sales": 132000,
            "total_tunai": 110000,
            "total_qris": 22000
        }
    }
}

Business Rules:
- Hanya pemilik shift yang dapat mengakhirinya.
- Tidak boleh memiliki transaksi pending.
- Rekap hanya menghitung transaksi lunas.
- Transaksi batal tidak dihitung sebagai penjualan.
- Total Tunai merupakan nilai penjualan,
  bukan jumlah uang yang diterima pelanggan.
- users.shift_id dikembalikan menjadi NULL.
- Stok tidak direset saat pergantian shift.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 409: Tidak memiliki shift aktif atau masih
  terdapat transaksi menunggu pembayaran.
- 500: Kesalahan server.


# POS & Transactions

## Validate Cart

Endpoint: POST /api/transactions/validate-cart.php

Authentication: Required
Role: Kasir
CSRF Token: Required
Content-Type: application/json

Request Body:

{
    "items": [
        {
            "menu_id": 3,
            "qty": 1,
            "sugar_level": "less",
            "ice_level": "no",
            "catatan_barista": "Tidak terlalu manis"
        }
    ]
}

Success Response (200):

{
    "status": "success",
    "message": "Keranjang valid.",
    "data": {
        "valid": true,
        "total_qty": 1,
        "total_harga": 30000,
        "items": [
            {
                "menu_id": 3,
                "kode_menu": "BR-003",
                "nama_menu": "Cafe Latte",
                "qty": 1,
                "harga_satuan": 30000,
                "subtotal": 30000,
                "sugar_level": "less",
                "ice_level": "no",
                "catatan_barista": "Tidak terlalu manis"
            }
        ]
    }
}

Insufficient Stock Response (409):

{
    "status": "error",
    "message": "Stok tidak mencukupi untuk seluruh keranjang.",
    "data": {
        "valid": false
    }
}

Business Rules:
- Kasir harus memiliki shift aktif.
- FE mengirim calon isi keranjang secara keseluruhan.
- Validasi dilakukan sebelum memperbarui keranjang.
- Kebutuhan bahan seluruh item diagregasikan.
- Harga dihitung oleh backend.
- Jika validasi gagal, pertahankan keranjang sebelumnya.
- Keranjang kosong diizinkan.
- Tidak membuat transaksi.
- Tidak mereservasi atau mengurangi stok.
- Tidak menghasilkan stock movement.

FE Integration:
Panggil endpoint saat:
- Add to Cart.
- Menambah atau mengurangi quantity.
- Mengubah modifier.
- Menghapus item.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 409: Shift, menu, atau stok tidak tersedia.
- 422: Input tidak valid.
- 500: Kesalahan server.


## Checkout Transaction

Endpoint: POST /api/transactions/checkout.php

Authentication: Required
Role: Kasir
CSRF Token: Required
Content-Type: application/json

Request Body:

{
    "metode_bayar": "Tunai",
    "items": [
        {
            "menu_id": 3,
            "qty": 2,
            "sugar_level": "less",
            "ice_level": "no",
            "catatan_barista": "Tidak terlalu manis"
        },
        {
            "menu_id": 5,
            "qty": 1
        }
    ]
}

Success Response (201):

{
    "status": "success",
    "message": "Checkout berhasil.",
    "data": {
        "transaction": {
            "id": 1,
            "no_pesanan": "SB-261205-A1B2C3D4E5",
            "shift_id": 4,
            "cashier": {
                "username": "AL1709",
                "name": "Ayu Lestari"
            },
            "total_harga": 80000,
            "metode_bayar": "Tunai",
            "uang_diterima": 0,
            "kembalian": 0,
            "status": "menunggu_pembayaran",
            "items": [
                {
                    "menu_id": 3,
                    "kode_menu": "BR-003",
                    "nama_menu": "Cafe Latte",
                    "qty": 2,
                    "harga_satuan": 30000,
                    "subtotal": 60000,
                    "sugar_level": "less",
                    "ice_level": "no",
                    "catatan_barista": "Tidak terlalu manis"
                },
                {
                    "menu_id": 5,
                    "kode_menu": "BR-005",
                    "nama_menu": "Butter Croissant",
                    "qty": 1,
                    "harga_satuan": 20000,
                    "subtotal": 20000,
                    "sugar_level": null,
                    "ice_level": null,
                    "catatan_barista": null
                }
            ]
        }
    }
}

Business Rules:
- Kasir wajib memiliki shift aktif.
- Keranjang tidak boleh kosong.
- Maksimal 100 baris keranjang.
- Quantity per baris: 1 sampai 999.
- Harga dan subtotal dihitung backend.
- Harga sudah termasuk pajak.
- Nama dan harga menu disimpan sebagai snapshot.
- Nama kasir disimpan sebagai snapshot.
- Nomor pesanan dibuat otomatis.
- Metode pembayaran: Tunai atau QRIS.
- Catatan barista maksimal 64 karakter.
- Stok divalidasi secara agregat.
- Checkout tidak mengurangi atau mereservasi stok.
- Status awal menunggu_pembayaran.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 409: Shift atau stok tidak tersedia.
- 422: Input tidak valid.
- 500: Kesalahan server.


## Confirm Payment

Endpoint: POST /api/transactions/confirm-payment.php

Authentication: Required
Role: Kasir
CSRF Token: Required
Content-Type: application/json

Tunai Request:

{
    "transaction_id": 1,
    "uang_diterima": 100000
}

QRIS Request:

{
    "transaction_id": 2
}

Success Response (200):

{
    "status": "success",
    "message": "Pembayaran berhasil.",
    "data": {
        "transaction": {
            "id": 1,
            "no_pesanan": "SB-261205-A1B2C3D4E5",
            "shift_id": 4,
            "cashier": {
                "username": "AL1709",
                "name": "Ayu Lestari"
            },
            "total_harga": 80000,
            "metode_bayar": "Tunai",
            "uang_diterima": 100000,
            "kembalian": 20000,
            "status": "lunas",
            "paid_at": "2026-12-05 15:45:00"
        },
        "already_paid": false
    }
}

Business Rules:
- Kasir harus memiliki shift aktif.
- Transaksi harus milik kasir dan shift tersebut.
- Metode pembayaran mengikuti data checkout.
- Tunai: uang_diterima minimal sebesar total harga.
- Kembalian dihitung oleh backend.
- QRIS merupakan simulasi, bukan payment gateway.
- QRIS: uang_diterima sama dengan total harga.
- Stok divalidasi ulang menggunakan database lock.
- Pengurangan stok berdasarkan SOP dan modifier.
- Stock movements dicatat otomatis.
- Status transaksi diperbarui menjadi lunas.
- Seluruh perubahan dilakukan secara atomic.
- Jika proses gagal, seluruh perubahan di-rollback.
- Transaksi batal tidak dapat dibayar.
- Tidak tersedia refund.

Double Payment:
- Request ulang transaksi lunas pada shift aktif
  menghasilkan 200 OK.
- already_paid bernilai true.
- Stok tidak berkurang kembali.
- Tidak menghasilkan stock movement tambahan.
- Gunakan detail.php untuk memperoleh detail
  transaksi lengkap dan konsisten.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 404: Transaksi tidak ditemukan.
- 409: Shift, status transaksi, atau stok tidak valid.
- 422: Nominal atau input pembayaran tidak valid.
- 500: Kesalahan server.


## Cancel Transaction

Endpoint: POST /api/transactions/cancel.php

Authentication: Required
Role: Kasir
CSRF Token: Required
Content-Type: application/json

Request Body:

{
    "transaction_id": 4
}

Success Response (200):

{
    "status": "success",
    "message": "Transaksi berhasil dibatalkan.",
    "data": {
        "transaction": {
            "id": 4,
            "no_pesanan": "SB-261205-54217704BF",
            "shift_id": 4,
            "cashier": {
                "username": "AL1709",
                "name": "Ayu Lestari"
            },
            "total_harga": 22000,
            "metode_bayar": "QRIS",
            "status": "batal"
        },
        "already_cancelled": false
    }
}

Business Rules:
- Hanya transaksi pending yang dapat dibatalkan.
- Transaksi harus milik kasir dan shift aktif.
- Transaksi lunas tidak dapat dibatalkan.
- Pembatalan tidak menghapus data transaksi.
- Tidak mengubah stok.
- Tidak menghasilkan stock movement.
- Request pembatalan ulang menghasilkan 200 OK
  dan already_cancelled: true.
- Transaksi batal tidak dihitung sebagai penjualan.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 404: Transaksi tidak ditemukan.
- 409: Shift atau status transaksi tidak valid.
- 422: Input tidak valid.
- 500: Kesalahan server.


## Transaction Detail

Endpoint: GET /api/transactions/detail.php

Authentication: Required
Role: Admin, Kasir
CSRF Token: Not required

Query Parameters:
- transaction_id: integer positif, required.

Success Response (200):

{
    "status": "success",
    "message": "Detail transaksi berhasil diambil.",
    "data": {
        "transaction": {
            "id": 1,
            "no_pesanan": "SB-261205-A1B2C3D4E5",
            "shift_id": 4,
            "outlet": "Pondok Labu",
            "cashier": {
                "username": "AL1709",
                "name": "Ayu Lestari"
            },
            "total_qty": 3,
            "total_harga": 80000,
            "metode_bayar": "Tunai",
            "uang_diterima": 100000,
            "kembalian": 20000,
            "status": "lunas",
            "created_at": "2026-12-05 15:30:00",
            "paid_at": "2026-12-05 15:45:00",
            "updated_at": "2026-12-05 15:45:00",
            "can_print_receipt": true,
            "items": [
                {
                    "id": 1,
                    "menu_id": 3,
                    "nama_menu": "Cafe Latte",
                    "qty": 2,
                    "harga_satuan": 30000,
                    "subtotal": 60000,
                    "sugar_level": "less",
                    "ice_level": "no",
                    "catatan_barista": "Tidak terlalu manis"
                },
                {
                    "id": 2,
                    "menu_id": 5,
                    "nama_menu": "Butter Croissant",
                    "qty": 1,
                    "harga_satuan": 20000,
                    "subtotal": 20000,
                    "sugar_level": null,
                    "ice_level": null,
                    "catatan_barista": null
                }
            ]
        }
    }
}

Business Rules:
- Admin dapat melihat seluruh transaksi.
- Kasir hanya dapat melihat transaksi miliknya.
- Shift aktif tidak diperlukan untuk melihat detail.
- Nama dan harga menu menggunakan snapshot.
- Staff ID menggunakan username.
- Detail transaksi batal tetap dapat dilihat.
- can_print_receipt hanya true untuk transaksi lunas.
- Struk dibuat oleh FE menggunakan HTML dan print.
- Endpoint tidak mengubah database.

Error Codes:
- 401: Session tidak valid.
- 403: Tidak memiliki hak akses.
- 404: Transaksi tidak ditemukan.
- 422: ID transaksi tidak valid.


# Transaction Status Lifecycle

menunggu_pembayaran -> lunas
menunggu_pembayaran -> batal

Status lunas dan batal merupakan status akhir.
Tidak ada refund atau pengembalian status ke pending.


# Modifier Rules

- no: 0%
- less: 60%
- normal: 100%
- Coffee dan Non-Coffee mendukung modifier.
- Bakery menggunakan null.
- Default modifier minuman adalah normal.
- Modifier tidak mengubah harga.

# Frontend Transaction Flow

1. Login kasir.
2. GET Current Shift.
3. Start Shift jika belum ada shift aktif.
4. GET Menu.
5. Validate Cart sebelum memperbarui keranjang.
6. Checkout.
7. Confirm Payment atau Cancel Transaction.
8. GET Transaction Detail.
9. Tampilkan struk jika transaksi lunas.
10. Refresh ketersediaan menu.
11. End Shift setelah seluruh transaksi selesai.

Important:
- Gunakan credentials: include pada fetch.
- Gunakan X-CSRF-Token untuk request POST.
- Gunakan token terbaru setelah login ulang.
- Jangan menggunakan harga dari FE sebagai sumber perhitungan pembayaran.
- FE wajib menangani response 409 ketika stok tidak mencukupi.
- Tampilkan username sebagai Staff ID.
- QRIS hanya digunakan untuk simulasi.


# Staff Management

## GET Staff

Endpoint: GET /api/staff/index.php

Authentication: Required
Role: Admin
CSRF Token: Not required

Query Parameters:
- search: string, optional. Mencari berdasarkan nama, username, atau email.
- status: all, active, inactive (optional, default: all).

Success Response (200):

{
    "status": "success",
    "message": "Daftar staff berhasil diambil.",
    "data": {
        "staff": [
            {
                "id": 4,
                "name": "Test Staff",
                "username": "TS1210",
                "email": "test.staff@example.com",
                "role": "kasir",
                "is_active": true,
                "must_change_password": true,
                "shift_id": null,
                "created_at": "2026-12-06 10:00:00"
            }
        ],
        "total": 1
    }
}

Business Rules:
- Hanya Admin yang dapat melihat daftar staff.
- Endpoint hanya menampilkan akun dengan role kasir.
- Pencarian dilakukan berdasarkan name, username, dan email.
- Filter status menerima all, active, atau inactive.
- Data diurutkan berdasarkan ID terbaru.
- Total menunjukkan jumlah staff setelah filter diterapkan.
- Endpoint belum menggunakan pagination.
- Akun nonaktif tetap dapat ditampilkan melalui filter status.

Error Codes:
- 401: Session tidak valid.
- 403: Tidak memiliki hak akses.
- 405: Method tidak diizinkan.
- 422: Filter status tidak valid.
- 500: Kesalahan server.


## Create Staff

Endpoint: POST /api/staff/index.php

Authentication: Required
Role: Admin
CSRF Token: Required
Content-Type: application/json

Request Body:

{
    "name": "Test Staff",
    "username": "TS1210",
    "email": "test.staff@example.com",
    "password": "TemporaryPassword123!"
}

Success Response (201):

{
    "status": "success",
    "message": "Staff berhasil ditambahkan.",
    "data": {
        "staff": {
            "id": 4,
            "name": "Test Staff",
            "username": "TS1210",
            "email": "test.staff@example.com",
            "role": "kasir",
            "is_active": true,
            "must_change_password": true,
            "shift_id": null
        }
    }
}

Validation Rules:
- name: wajib diisi, maksimal 100 karakter.
- username: wajib, 3-30 karakter.
- Username hanya boleh menggunakan huruf, angka, titik,
  garis bawah, dan tanda hubung.
- email: wajib, format email valid, maksimal 254 karakter.
- password: wajib, panjang 8-72 byte.

Business Rules:
- Hanya Admin yang dapat menambahkan staff.
- Akun baru otomatis memiliki role kasir.
- Username dan email harus unik.
- Akun baru otomatis berstatus aktif.
- Password disimpan menggunakan password hashing.
- must_change_password otomatis bernilai true.
- Staff wajib mengganti password saat login pertama.
- shift_id pada akun baru bernilai null.
- Password tidak dikembalikan dalam response.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 409: Username atau email sudah digunakan.
- 422: Input tidak valid.
- 500: Kesalahan server.


## Update Staff

Endpoint: POST /api/staff/update.php

Authentication: Required
Role: Admin
CSRF Token: Required
Content-Type: application/json

Request Body:

{
    "id": 4,
    "name": "Test Staff Updated",
    "username": "TS1210",
    "email": "test.staff@example.com"
}

Success Response (200):

{
    "status": "success",
    "message": "Staff berhasil diperbarui.",
    "data": {
        "staff": {
            "id": 4,
            "name": "Test Staff Updated",
            "username": "TS1210",
            "email": "test.staff@example.com",
            "role": "kasir"
        }
    }
}

Business Rules:
- Hanya Admin yang dapat memperbarui data staff.
- Endpoint hanya dapat memperbarui akun dengan role kasir.
- Field yang dapat diperbarui: name, username, dan email.
- Username dan email harus tetap unik.
- Password dan role tidak dapat diubah melalui endpoint ini.
- Staff tidak dihapus dari database melalui proses update.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 404: Staff tidak ditemukan.
- 409: Username atau email sudah digunakan.
- 422: Input tidak valid.
- 500: Kesalahan server.


## Update Staff Status

Endpoint: POST /api/staff/status.php

Authentication: Required
Role: Admin
CSRF Token: Required
Content-Type: application/json

Request Body (Deactivate Staff):

{
    "id": 4,
    "is_active": false
}

Request Body (Reactivate Staff):

{
    "id": 4,
    "is_active": true
}

Success Response (200):

{
    "status": "success",
    "message": "Status staff berhasil diperbarui.",
    "data": {
        "staff": {
            "id": 4,
            "is_active": false
        }
    }
}

Business Rules:
- Hanya Admin yang dapat mengubah status staff.
- Endpoint hanya dapat mengubah status akun dengan role kasir.
- is_active bernilai true untuk akun aktif dan false untuk akun nonaktif.
- Staff tidak dihapus secara permanen (hard delete).
- Staff yang masih memiliki shift aktif tidak dapat dinonaktifkan.
- Jika staff berhasil dinonaktifkan atau statusnya diperbarui, session_version akan dinaikkan untuk menginvalidasi sesi login sebelumnya.
- Staff yang dinonaktifkan tidak dapat menggunakan sesi login lama.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 404: Staff tidak ditemukan.
- 409: Staff masih memiliki shift aktif sehingga tidak dapat dinonaktifkan.
- 422: Input tidak valid.
- 500: Kesalahan server.


## Reset Staff Password

Endpoint: POST /api/staff/reset-password.php

Authentication: Required
Role: Admin
CSRF Token: Required
Content-Type: application/json

Request Body:

{
    "id": 4
}

Success Response (200):

{
    "status": "success",
    "message": "Link reset password berhasil dikirim ke email staff.",
    "data": {
        "staff": {
            "id": 4,
            "name": "Test Staff Updated"
        }
    }
}

Validation Rules:
- id: wajib diisi dan harus berupa ID staff yang valid.

Business Rules:
- Hanya Admin yang dapat meminta reset password staff.
- Reset password hanya berlaku untuk akun dengan role kasir.
- Akun staff harus dalam kondisi aktif.
- Admin tidak memasukkan password baru secara langsung.
- Backend membuat token reset password secara acak.
- Token disimpan dalam bentuk hash pada database.
- Link reset password dikirim ke email staff menggunakan PHPMailer.
- Token memiliki masa berlaku sesuai konfigurasi RESET_TOKEN_EXPIRY.
- Token hanya dapat digunakan satu kali.
- Permintaan reset baru yang diterima akan menginvalidasi token sebelumnya.
- Cooldown permintaan reset password adalah 1 menit per akun.
- Jika pengiriman email gagal, proses reset dianggap gagal dan token yang dibuat diinvalidasi.
- Password baru ditentukan oleh staff melalui halaman reset password.
- Setelah reset berhasil, session lama staff dinonaktifkan.
- Admin tidak dapat melihat password baru milik staff.

Error Codes:
- 401: Session tidak valid.
- 403: Role atau CSRF tidak valid.
- 404: Staff tidak ditemukan.
- 409: Tidak dapat mereset password staff nonaktif.
- 422: ID staff tidak valid.
- 429: Permintaan reset password terlalu sering.
- 500: Kesalahan server atau pengiriman email gagal.

## Shift History

Endpoint: GET /api/shifts/history.php

Authentication: Required
Role: Admin, Kasir
CSRF Token: Not required

Query Parameters:
- date_from: string, optional. Tanggal awal dengan format YYYY-MM-DD.
- date_to: string, optional. Tanggal akhir dengan format YYYY-MM-DD.
- status: string, optional. Filter status shift.
- staff_id: integer, optional. Filter berdasarkan ID staff (khusus Admin).

Success Response (200):

{
    "status": "success",
    "message": "Riwayat shift berhasil diambil.",
    "data": {
        "shifts": [
            {
                "id": 1,
                "staff_id": 2,
                "staff_name": "Dimas Saputra",
                "username": "DS1708",
                "started_at": "2026-12-06 03:53:00",
                "ended_at": null,
                "status": "active",
                "total_transactions": 1,
                "total_revenue": 32000,
                "total_qris": 32000,
                "total_cash": 0
            }
        ]
    }
}

Business Rules:
- Admin dapat melihat riwayat shift seluruh kasir.
- Admin dapat memfilter riwayat berdasarkan staff_id.
- Kasir hanya dapat melihat riwayat shift miliknya sendiri.
- Kasir tidak dapat mengakses riwayat shift kasir lain dengan mengubah parameter request.
- Riwayat shift dapat difilter berdasarkan rentang tanggal dan status.
- Perhitungan transaksi dan pendapatan shift hanya memasukkan transaksi dengan status lunas.
- Pembayaran Tunai dan QRIS dihitung secara terpisah.
- Shift yang belum diakhiri ditampilkan dengan status aktif.
- Endpoint hanya membaca data dan tidak mengubah status shift.

Error Codes:
- 401: Session tidak valid.
- 403: Role tidak memiliki hak akses.
- 422: Parameter filter tidak valid.
- 500: Kesalahan server.


## Transaction History

Endpoint: GET /api/transactions/index.php

Authentication: Required
Role: Admin, Kasir
CSRF Token: Not required

Query Parameters:
- search: string, optional. Mencari berdasarkan nomor pesanan, nama kasir, atau username.
- date_from: string, optional. Tanggal awal dengan format YYYY-MM-DD.
- date_to: string, optional. Tanggal akhir dengan format YYYY-MM-DD.
- status: string, optional. Filter status transaksi: menunggu_pembayaran, lunas, atau batal.
- metode_bayar: string, optional. Filter metode pembayaran: Tunai atau QRIS.
- staff_id: integer, optional. Filter berdasarkan ID kasir (khusus Admin).
- page: integer, optional. Nomor halaman (default: 1).
- per_page: integer, optional. Jumlah data per halaman (default mengikuti implementasi endpoint, maksimal 100).

Success Response (200):

{
    "status": "success",
    "message": "Riwayat transaksi berhasil diambil.",
    "data": {
        "pagination": {
            "total": 2,
            "page": 1,
            "per_page": 10,
            "total_pages": 1
        },
        "transactions": [
            {
                "id": 1,
                "no_pesanan": "TRX-001",
                "tanggal": "2026-12-06 10:00:00",
                "cashier": {
                    "id": 2,
                    "username": "DS1708",
                    "name": "Dimas Saputra"
                },
                "shift_id": 1,
                "total_harga": 32000,
                "metode_bayar": "QRIS",
                "status": "lunas",
                "paid_at": "2026-12-06 10:05:00"
            }
        ]
    }
}

Business Rules:
- Admin dapat melihat transaksi seluruh kasir.
- Admin dapat memfilter transaksi berdasarkan staff_id.
- Kasir hanya dapat melihat transaksi miliknya sendiri.
- Kasir tetap dapat melihat transaksi dari shift sebelumnya.
- Pencarian dapat dilakukan berdasarkan nomor pesanan, nama kasir, dan username.
- Filter transaksi mendukung rentang tanggal, status, dan metode pembayaran.
- Status transaksi yang diperbolehkan adalah menunggu_pembayaran, lunas, dan batal.
- Metode pembayaran yang diperbolehkan adalah Tunai dan QRIS.
- Format tanggal harus YYYY-MM-DD.
- date_from tidak boleh lebih besar dari date_to.
- Pagination menggunakan page dan per_page.
- Nilai per_page harus berada dalam rentang 1 sampai 100.
- Data diurutkan berdasarkan created_at terbaru, kemudian ID terbaru.
- Endpoint hanya membaca data dan tidak mengubah transaksi.

Error Codes:
- 401: Session tidak valid.
- 403: Role tidak memiliki hak akses.
- 422: Parameter filter atau pagination tidak valid.
- 500: Kesalahan server.


## Admin Dashboard

Endpoint: GET /api/dashboard/index.php

Authentication: Required
Role: Admin
CSRF Token: Not required

Query Parameters:
- date: string, optional. Tanggal acuan dashboard dengan format YYYY-MM-DD. Jika tidak diisi, menggunakan tanggal saat ini berdasarkan timezone Asia/Jakarta.

Success Response (200):

{
    "status": "success",
    "message": "Dashboard berhasil diambil.",
    "data": {
        "date": "2026-12-06",
        "revenue": 32000,
        "orders": 1,
        "previous_revenue": 0,
        "previous_orders": 0,
        "active_cashiers": 1,
        "sales_trend": [
            {
                "date": "2026-11-30",
                "revenue": 0,
                "orders": 0
            }
        ],
        "top_menus": [
            {
                "menu_name": "Matcha Latte",
                "quantity": 1,
                "revenue": 32000
            }
        ],
        "cashier_performance": [
            {
                "staff_code": "DS1708",
                "cashier_name": "Dimas Saputra",
                "shift": "03:53 - aktif",
                "orders": 1,
                "qris": 32000,
                "cash": 0,
                "total": 32000
            }
        ]
    }
}

Business Rules:
- Endpoint hanya dapat diakses oleh Admin.
- Dashboard menggunakan tanggal acuan berdasarkan timezone Asia/Jakarta.
- Pendapatan dan jumlah transaksi dihitung dari transaksi berstatus lunas.
- Perbandingan pendapatan dan jumlah transaksi menggunakan periode pembanding sebelumnya.
- Sales trend menyajikan tren penjualan selama 7 hari.
- Top menus menampilkan menu berdasarkan jumlah penjualan.
- Cashier performance menampilkan performa kasir berdasarkan transaksi yang tercatat.
- Informasi metode pembayaran Tunai dan QRIS dihitung secara terpisah.
- Active cashiers menunjukkan jumlah kasir yang sedang memiliki shift aktif.
- Endpoint hanya membaca data dan tidak mengubah transaksi maupun shift.

Error Codes:
- 401: Session tidak valid.
- 403: Tidak memiliki hak akses Admin.
- 422: Format tanggal tidak valid atau tanggal acuan berada di masa depan.
- 500: Kesalahan server.


## Monthly Sales Report

Endpoint: GET /api/reports/monthly.php

Authentication: Required
Role: Admin
CSRF Token: Not required

Query Parameters:
- month: string, required. Bulan laporan dengan format YYYY-MM.

Success Response (200):

{
    "status": "success",
    "message": "Laporan penjualan bulanan berhasil diambil.",
    "data": {
        "month": "2026-12",
        "through_date": "2026-12-06",
        "total_transactions": 1,
        "total_revenue": 32000,
        "total_qris": 32000,
        "total_cash": 0,
        "best_seller": {
            "menu_name": "Matcha Latte",
            "total_quantity": 1,
            "total_revenue": 32000
        },
        "daily": [
            {
                "date": "2026-12-06",
                "total_transactions": 1,
                "total_revenue": 32000,
                "total_qris": 32000,
                "total_cash": 0
            }
        ]
    }
}

Business Rules:
- Endpoint hanya dapat diakses oleh Admin.
- Parameter month wajib menggunakan format YYYY-MM.
- Laporan hanya menghitung transaksi dengan status lunas.
- Periode laporan menggunakan paid_at sebagai acuan tanggal transaksi.
- Transaksi yang belum dibayar atau dibatalkan tidak masuk perhitungan pendapatan.
- Total pendapatan dihitung dari transaksi yang berhasil dibayar.
- Pembayaran Tunai dan QRIS dihitung secara terpisah.
- Laporan menyediakan rincian penjualan harian.
- Menu terlaris dihitung berdasarkan data item transaksi.
- Perhitungan menu menggunakan snapshot nama menu pada transaksi.
- Untuk bulan berjalan, through_date menunjukkan tanggal terakhir yang dicakup laporan.
- Endpoint hanya membaca data dan tidak mengubah transaksi.

Error Codes:
- 401: Session tidak valid.
- 403: Tidak memiliki hak akses Admin.
- 422: Format bulan tidak valid atau bulan berada di masa depan.
- 500: Kesalahan server.


## Export Monthly Report to PDF

Endpoint: GET /api/reports/export-pdf.php

Authentication: Required
Role: Admin
CSRF Token: Not required

Query Parameters:
- month: string, required. Bulan laporan dengan format YYYY-MM.

Example Request:

GET /api/reports/export-pdf.php?month=2026-12

Success Response (200):

Content-Type: application/pdf

Response:
- File laporan penjualan bulanan dalam format PDF.
- Browser dapat menampilkan atau mengunduh file PDF sesuai pengaturan client.

PDF Contents:
- Nama bisnis: Sudut Biru.
- Periode laporan.
- Tanggal terakhir data laporan yang dicakup.
- Total pendapatan.
- Total transaksi lunas.
- Total pembayaran QRIS.
- Total pembayaran Tunai.
- Informasi menu terlaris.
- Rincian penjualan harian.
- Waktu pembuatan laporan.
- Keterangan bahwa laporan hanya menghitung transaksi lunas.

Business Rules:
- Endpoint hanya dapat diakses oleh Admin.
- Parameter month wajib menggunakan format YYYY-MM.
- Laporan hanya menghitung transaksi dengan status lunas.
- Perhitungan tanggal transaksi menggunakan paid_at.
- Data laporan menggunakan helper getMonthlyReportData().
- Perhitungan laporan PDF harus konsisten dengan Monthly Sales Report.
- Pembayaran Tunai dan QRIS ditampilkan secara terpisah.
- Laporan dibuat menggunakan library Dompdf.
- File PDF menggunakan ukuran halaman A4.
- Endpoint hanya membaca data dan tidak mengubah transaksi.

Error Codes:
- 401: Session tidak valid.
- 403: Tidak memiliki hak akses Admin.
- 422: Format bulan tidak valid atau bulan berada di masa depan.
- 500: Kesalahan server.