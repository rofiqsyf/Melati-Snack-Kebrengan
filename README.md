# Melati Snack — Sistem Informasi Pemasaran & Administrasi Penjualan

Aplikasi web e-commerce camilan rumahan **Melati Snack** (Kebrengan, Mojotengah, Wonosobo) berbasis **Laravel 13**.

## Fitur Utama
- **Pelanggan:** Beranda interaktif (campaign & bundling), Katalog filter & sorting, Detail produk + ulasan bintang, Promo & voucher ticket, Keranjang real-time (AJAX), Pickup / Delivery dengan **Google Maps Embed** & hitung ongkir otomatis (Haversine, gratis radius `<= 1 km`, `Rp 2.500/km`), Pembayaran otomatis, Tracking pesanan 6 fase, Nota digital A4, Notifikasi, Favorit, dan Profil akun.
- **Admin:** Dasbor operasional + badge notifikasi aksi di navbar, Kelola pesanan, produk, paket hemat, promo/voucher, manajemen akun 4 peran, analitik laporan penjualan (Chart.js + ekspor **CSV, XLSX, PDF** formal A4 putih polos), Log aktivitas + balas pesan masuk (WA/Email otomatis), Pengaturan toko/tema/Google Maps, dan Backup database.
- **Pemilik (Owner):** Ringkasan bisnis, pantauan stok real-time (hanya baca), dan analitik laporan penjualan (ekspor CSV, XLSX, PDF).
- **Tim Developer:** Dasbor teknis (audit kesehatan sistem, grafik tren aktivitas & Top 8 aksi dengan filter tanggal + ruler/crosshair interaktif), **Database Viewer** (SQLite & MySQL/PostgreSQL + SQL Console read-only + ekspor CSV/XLSX), dan **Pusat Keamanan Siber** (checklist OWASP, deteksi brute-force, Firewall IP Blacklist, audit hash password, pemindaian file upload, ekspor CSV/XLSX/PDF).

## Daftar Akun Pengguna

Login dapat menggunakan **Username** atau **Email**.

| Peran | Nama | Username | Email | No. HP / WA | Password |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Admin** | Choirur Ridwan | `admin` | `iwaniwun@melatisnack.com` | `+6288229759415` | `admin123` |
| **Pemilik** | Ibu Solekhah | `pemilik` | `-` *(belum diisi)* | `081234567892` | `pemilik123` |
| **Developer** | Tegar Tri Wibowo | `developer1` | `tegursapa@melatisnack.com` | `+6289628288312` | `developer123` *(atau sesuai yang diubah di Kelola Akun)* |
| **Developer** | Rofiq Syaifurrohman | `developer2` | `tovigdasilva@melatisnack.com` | `+6285878991811` | `*(sesuai yang diatur di Kelola Akun)*` |
| **Pelanggan** | Pelanggan Demo | `pelanggan` | `-` *(belum diisi)* | `081234567890` | `pelanggan123` |

> Disarankan mengganti password default melalui halaman **Profil** atau **Admin → Akun** sebelum digunakan di lingkungan produksi.

## Cara Menjalankan (Laravel 13)

```powershell
cd d:\Ngoding\melatisnack
php artisan serve
```

Buka `http://127.0.0.1:8000` di browser.

## Konfigurasi Database

### SQLite (Default)
Langsung berjalan menggunakan `database/database.sqlite` tanpa konfigurasi tambahan.

### MySQL / MariaDB
Aplikasi sudah siap dual-driver (`sqlite` & `mysql`). Untuk beralih ke MySQL:
1. Jalankan server MySQL/MariaDB di port `3306`.
2. Impor file **`database/melatisnack_mysql.sql`** (berisi skema & seluruh data).
3. Sesuaikan file `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=melatisnack
   DB_USERNAME=root
   DB_PASSWORD=
   ```
4. Jalankan migrasi Laravel & bersihkan cache:
   ```powershell
   php artisan migrate --force
   php artisan optimize:clear
   ```
