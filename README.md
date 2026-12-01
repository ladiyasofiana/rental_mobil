# FleetPass Enterprise

## Menjalankan aplikasi

1. Jalankan MySQL 8 dan impor `database.sql` bila database belum dibuat.
2. Atur kredensial database di `config.php`, atau gunakan variabel lingkungan `FLEETPASS_DB_HOST`, `FLEETPASS_DB_PORT`, `FLEETPASS_DB_NAME`, `FLEETPASS_DB_USER`, dan `FLEETPASS_DB_PASSWORD`. Tabel `fleetpass_sessions` menyimpan sesi login agar tetap tersedia di deployment yang menjalankan beberapa instance.
3. Sajikan folder proyek melalui Laragon/Apache dengan PHP dan ekstensi `pdo_mysql`. Untuk pengembangan lokal, jalankan `php -S 127.0.0.1:8000 -t .` dari folder proyek, lalu buka `http://127.0.0.1:8000`.
4. Buat akun Super Admin awal dari terminal proyek dengan menjalankan `php seed.php`. Pada instalasi baru, skrip membuat akun `admin@fleetpass.local` dan menghasilkan kata sandi acak yang hanya ditampilkan sekali. Simpan kata sandi tersebut dengan aman. Untuk menentukan kredensial sendiri, atur `FLEETPASS_ADMIN_EMAIL` dan `FLEETPASS_ADMIN_PASSWORD` sebelum menjalankan skrip; kata sandi harus memiliki minimal 16 karakter.
5. Daftarkan akun pelanggan atau pengemudi melalui halaman Daftar. Skrip admin tidak menghapus atau mengubah akun yang sudah ada.

Reservasi, persetujuan, pembayaran, armada, perawatan, dan serah terima memakai database `fleetpass_enterprise`. Pembayaran dicatat untuk diverifikasi petugas; integrasi gerbang pembayaran eksternal belum disiapkan.

Nilai bawaan pada `config.php` ditujukan untuk Laragon lokal. Ganti kredensial sebelum aplikasi dipasang di server produksi.

## Deploy ke Vercel

Proyek ini menggunakan PHP dan MySQL. Deployment Vercel memakai Container Runtime (Beta) melalui `Dockerfile`, bukan runtime PHP bawaan.

1. Siapkan database MySQL 8 yang dapat diakses dari internet, lalu impor `database.sql`. Jika database proyek sudah ada, jalankan migrasi ini di database tersebut:

   ```sql
   CREATE TABLE fleetpass_sessions (
     session_id VARCHAR(128) NOT NULL,
     payload MEDIUMBLOB NOT NULL,
     last_activity INT UNSIGNED NOT NULL,
     PRIMARY KEY (session_id),
     KEY idx_fleetpass_sessions_last_activity (last_activity)
   ) ENGINE=InnoDB;
   ```

2. Push proyek ke repository Git dan impor repository itu ke Vercel. Pastikan project menggunakan preset **Container** jika Vercel tidak memilihnya otomatis.
3. Tambahkan variabel lingkungan `FLEETPASS_DB_HOST`, `FLEETPASS_DB_PORT`, `FLEETPASS_DB_NAME`, `FLEETPASS_DB_USER`, dan `FLEETPASS_DB_PASSWORD` di pengaturan Vercel. Jangan masukkan kredensial database ke file yang di-commit.
4. Deploy. Vercel membangun root `Dockerfile`; setelah selesai, buka URL deployment.
5. Buat admin awal dengan menjalankan `php seed.php` dari komputer yang memiliki PHP CLI dan koneksi ke database deployment. Atur `FLEETPASS_DB_*`, `FLEETPASS_ADMIN_EMAIL`, dan `FLEETPASS_ADMIN_PASSWORD` pada terminal sebelum menjalankannya. Jangan memakai kredensial admin yang pernah dipublikasikan.