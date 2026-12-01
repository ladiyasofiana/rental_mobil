# FleetPass Enterprise

## Menjalankan aplikasi

1. Jalankan MySQL 8 dan impor `database.sql` bila database belum dibuat.
2. Atur kredensial database di `config.php`, atau gunakan variabel lingkungan `FLEETPASS_DB_HOST`, `FLEETPASS_DB_PORT`, `FLEETPASS_DB_NAME`, `FLEETPASS_DB_USER`, dan `FLEETPASS_DB_PASSWORD`.
3. Sajikan folder proyek melalui Laragon/Apache dengan PHP dan ekstensi `pdo_mysql`. Untuk pengembangan lokal, jalankan `php -S 127.0.0.1:8000 -t .` dari folder proyek, lalu buka `http://127.0.0.1:8000`.
4. Buat akun Super Admin awal dari terminal proyek dengan menjalankan `php seed.php`. Pada instalasi baru, skrip membuat akun `admin@fleetpass.local` dan menghasilkan kata sandi acak yang hanya ditampilkan sekali. Simpan kata sandi tersebut dengan aman. Untuk menentukan kredensial sendiri, atur `FLEETPASS_ADMIN_EMAIL` dan `FLEETPASS_ADMIN_PASSWORD` sebelum menjalankan skrip; kata sandi harus memiliki minimal 16 karakter.
5. Daftarkan akun pelanggan atau pengemudi melalui halaman Daftar. Skrip admin tidak menghapus atau mengubah akun yang sudah ada.

Reservasi, persetujuan, pembayaran, armada, perawatan, dan serah terima memakai database `fleetpass_enterprise`. Pembayaran dicatat untuk diverifikasi petugas; integrasi gerbang pembayaran eksternal belum disiapkan.

Nilai bawaan pada `config.php` ditujukan untuk Laragon lokal. Ganti kredensial sebelum aplikasi dipasang di server produksi.

admin@fleetpass.local
b65685f5f7a28c0b011b45e1be849fc7