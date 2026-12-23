# Sistem Kehadiran Siswa

Aplikasi web untuk mencatat kehadiran siswa SMP/SMA/SMK secara harian dan per jam pelajaran.

> **Status: Tahap 4 dari 8.** Yang sudah ada: login dan ganti password, pengaturan sekolah, guru, mata pelajaran, kelas, siswa, manajemen akun, import CSV, jam pelajaran, jadwal, hari libur, serta pergantian semester (salin data, kenaikan kelas, aktivasi). Belum siap dipakai sekolah. Panduan pemasangan di server produksi dibuat di Tahap 8.

## Kebutuhan

- PHP 8.3 dengan ekstensi `pdo_mysql`, `mbstring`, `intl`, `gd`, `fileinfo`, `curl`
- MySQL 8.0.16+ atau MariaDB 10.6+
- Composer 2

## Menjalankan di komputer sendiri

1. Pasang paket.

   ```bash
   composer install
   ```

2. Buat database kosong dan penggunanya (jalankan sebagai root database).

   ```sql
   CREATE DATABASE kehadiran CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'kehadiran'@'localhost' IDENTIFIED BY 'password-anda';
   GRANT ALL ON kehadiran.* TO 'kehadiran'@'localhost';
   ```

   Khusus MySQL, pembuatan trigger perlu diizinkan sekali:

   ```sql
   SET PERSIST log_bin_trust_function_creators = 1;
   ```

3. Buat berkas `.env`, lalu isi `DB_PASSWORD`. Untuk komputer sendiri, ubah juga `APP_ENV=local` dan `APP_URL=http://localhost:8000`.

   ```bash
   cp .env.example .env
   ```

4. Pasang tabel dan pengaturan awal.

   ```bash
   php bin/pasang-database.php
   ```

5. Buat akun admin pertama. Perintah yang sama me-reset password admin yang sudah ada.

   ```bash
   php bin/buat-admin.php
   ```

6. Jalankan, lalu buka <http://localhost:8000>.

   ```bash
   php -S localhost:8000 -t public public/index.php
   ```

7. Masuk sebagai admin, lalu isi menu Pengaturan Sekolah. Password Default Guru harus diisi sebelum menambahkan guru. Urutan pengisian berikutnya: mata pelajaran, guru, semester, kelas, siswa, jam pelajaran, jadwal. Empat data induk bisa diisi lewat menu Import CSV. Setelah semuanya siap, buka Semester & Kenaikan, tekan Siapkan, lalu aktifkan semesternya.

## Menjalankan tes

Tes **menghapus seluruh isi** database yang dipakainya, sehingga hanya mau berjalan bila namanya berakhiran `_test`. Buat dulu database `kehadiran_test`, beri akses kepada pengguna di `.env`, lalu:

```bash
composer test
```

Tes yang sama berjalan di GitHub Actions dengan MySQL 8.0, MariaDB 10.6, dan MariaDB 10.11.

## Dokumentasi

- [Keputusan atas spesifikasi](docs/keputusan.md)
