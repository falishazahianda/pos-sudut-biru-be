# Sudut Biru POS — Backend

Backend Sudut Biru POS menyediakan REST API untuk operasional satu outlet kafe di Pondok Labu. Frontend admin dan kasir memakai API yang sama untuk mengakses menu, persediaan, shift, transaksi, dan laporan. Backend menggunakan PHP native, PDO, serta MySQL/MariaDB. Composer mengelola PHPMailer untuk email pemulihan dan Dompdf untuk laporan PDF.

[Repository frontend](https://github.com/nailahmarsa/sudut-biru-fe) · [Kontrak REST API](API_CONTRACT.md)

## Fitur dan aturan bisnis

| Modul | Implementasi backend |
| --- | --- |
| Autentikasi | Login menerima username dan kata sandi. Backend membaca peran dari database, membuat sesi, dan mengembalikan peran serta token CSRF. Frontend mengarahkan pengguna ke halaman ganti sandi awal jika diwajibkan, kemudian ke workspace sesuai peran. |
| Kelola staf | Admin mengelola akun kasir, status akun, dan reset sandi. Kewajiban mengganti sandi mengikuti nilai `must_change_password` pada akun. |
| Master menu dan resep | Admin mengelola menu, harga, foto, status aktif, serta resep saat menambah menu. Ketersediaan di kasir mempertimbangkan status menu, resep, dan stok bahan. |
| Inventori | Admin dapat mendaftarkan bahan, mencatat restock, dan melihat riwayat mutasi. Saat transaksi dibayar, kebutuhan bahan mengikuti takaran resep, jumlah pesanan, dan pilihan gula atau es. |
| Shift dan transaksi | Kasir membuka shift, memvalidasi keranjang, lalu checkout. Transaksi berstatus `menunggu_pembayaran` sampai pembayaran dikonfirmasi. Backend mencatat pelunasan, pengurangan stok, dan mutasi dalam satu transaksi database. QRIS digunakan sebagai simulasi. |
| Analitik dan laporan | Admin dapat melihat dashboard penjualan, mengambil rekap bulanan, dan mengekspor laporan dalam format PDF. |

## Struktur backend

| Lokasi | Isi |
| --- | --- |
| `api/` | Endpoint autentikasi, staf, menu, inventori, shift, transaksi, dashboard, laporan, dan pemeriksaan koneksi. |
| `bootstrap.php`, `config/` | Pemuatan lingkungan, konfigurasi CORS, sesi, dan koneksi PDO. |
| `helpers/` | Fungsi bersama untuk otorisasi, CSRF, permintaan, respons, inventori, dan unggahan. |
| `database/` | Skema dan data awal untuk instalasi baru. |
| `uploads/menus/` | File foto menu. Database menyimpan path yang digunakan frontend. |
| `vendor/` | Dependensi yang dipasang melalui Composer. |

## Menjalankan aplikasi lokal

1. Aktifkan Apache dan MySQL pada XAMPP. Siapkan Git, Composer, dan PHP 8 yang kompatibel dengan dependensi di `composer.lock`. Pada macOS, buka Terminal di folder proyek web. Untuk Windows, buka terminal langsung di folder `htdocs` XAMPP.

   ```bash
   cd /Applications/XAMPP/xamppfiles/htdocs
   ```

2. Untuk instalasi baru, clone kedua repository sebagai folder sejajar. Contoh ini memakai nama folder frontend `sudut-biru-fe`.

   ```bash
   git clone https://github.com/falishazahianda/pos-sudut-biru-be.git
   git clone https://github.com/nailahmarsa/sudut-biru-fe.git
   cd pos-sudut-biru-be
   composer install
   composer check-platform-reqs
   ```

3. Salin `.env.example` menjadi `.env`. Pada macOS gunakan `cp .env.example .env`. Pada PowerShell gunakan `Copy-Item .env.example .env`. Sesuaikan nilai di bawah dengan instalasi lokal. Contoh bawaan repository memakai port database `3308`; gunakan `3306` jika MySQL berjalan pada port tersebut.

   ```dotenv
   APP_ENV=local
   APP_URL=http://localhost/pos-sudut-biru-be
   FRONTEND_URL=http://localhost/sudut-biru-fe
   FE_ORIGIN=http://localhost
   RESET_PASSWORD_URL=http://localhost/sudut-biru-fe/reset-sandi.html
   DB_HOST=127.0.0.1
   DB_PORT=3308
   DB_NAME=sudut_biru_pos
   DB_USER=root
   DB_PASS=
   ```

   Untuk pemulihan sandi, lengkapi pengaturan SMTP `MAIL_*` di `.env`. Alamat reset harus menuju halaman frontend. Jika FE dijalankan pada origin lain, isi `FE_ORIGIN` dengan skema, host, dan port FE, tanpa path.

4. Untuk database lokal baru, impor [schema.sql](database/schema.sql) lalu [seed.sql](database/seed.sql) melalui menu **Import** di phpMyAdmin. Kedua skrip merujuk ke database `sudut_biru_pos`. Pada database yang sudah dipakai, tinjau perubahan SQL dan buat cadangan sebelum menerapkannya.

5. Buka [health API lokal](http://localhost/pos-sudut-biru-be/api/health.php). Respons JSON dengan status `success` menunjukkan API dapat mengakses database. Pada `js/config.js` frontend, arahkan `API_BASE_URL` ke `/pos-sudut-biru-be/api` jika FE dan BE berada pada origin yang sama. Buka [halaman login lokal](http://localhost/sudut-biru-fe/login.html).

## Akun uji lokal

Seed menyediakan akun aktif berikut. Gunakan kata sandi uji yang tercantum pada komentar bagian **USERS** di [seed.sql](database/seed.sql). Untuk hosting, gunakan kredensial tersendiri.

| Peran | Username |
| --- | --- |
| Admin | `feylisha.admin` |
| Kasir | `dimas.kasir` |
| Kasir | `falisha.kasir` |

## Integrasi dengan frontend

Frontend mengirim cookie sesi melalui `credentials: 'include'`. Setelah login, frontend dapat memanggil `GET /api/auth/check-session.php` untuk membaca pengguna aktif dan token CSRF. Operasi yang memerlukan CSRF mengirim token melalui header `X-CSRF-Token`.

Pada POS Kasir, urutan utama adalah `validate-cart.php` → `checkout.php` → `confirm-payment.php` pada direktori `api/transactions/`. Checkout mencatat pesanan. Konfirmasi pembayaran memvalidasi kembali stok sebelum mencatat pelunasan. Rincian metode HTTP dan payload tersedia di [kontrak API](API_CONTRACT.md).

## Panduan pengujian manual

| Skenario | Hasil yang diperiksa |
| --- | --- |
| Login admin dan kasir melalui form yang sama | Masing-masing masuk ke workspace sesuai peran akun. Akun dengan kewajiban ganti sandi diarahkan ke form ganti sandi. |
| Tambah stok sebagai admin | Jumlah bahan bertambah dan mutasi tercatat pada riwayat. |
| Bayar satu pesanan pada shift kasir | Status menjadi lunas, struk memuat rincian pesanan, dan stok berkurang sesuai resep. |
| Batalkan pesanan yang menunggu pembayaran | Pesanan berstatus batal dan stok tetap pada jumlah sebelum checkout. |
| Unduh laporan bulanan | File PDF dapat dibuka dan rekap sesuai bulan yang dipilih. |
| Minta pemulihan kata sandi | Email berisi tautan ke halaman reset FE pada lingkungan yang sama. |

Tabel ini menjadi panduan pemeriksaan setelah instalasi. Catat hasil aktual beserta lingkungan pengujian di laporan proyek.
