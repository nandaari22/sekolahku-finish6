# Sistem Kelas Sekolah Digital — Aplikasi Mandiri PHP 8.0+

Aplikasi manajemen kelas, absensi, penilaian katrol, materi belajar, ruang curhat, kedisiplinan, dan rapor STS dalam **satu sistem terpadu** (Node.js/React & PHP 8.0+ / MySQL).

## Mode Penyimpanan (Otomatis & Hemat RAM)
Aplikasi mendukung dua mode otomatis melalui `config/database.php` (`'db_driver' => 'auto'`):
1. **Mode MySQL / MariaDB** (otomatis aktif jika server MySQL/MariaDB tersedia dan database `sekolahku` siap).
2. **Mode JSON Mandiri 6 File** (otomatis aktif sebagai fallback bila MySQL belum berjalan, menggunakan 6 file JSON ringkas di folder `data/`: `master.json`, `attendance.json`, `grades.json`, `learning.json`, `sts.json`, dan `settings.json`).

## Cara Menjalankan Mandiri
### 1. Langsung dengan PHP Built-in Server (Tanpa Node.js)
```bash
php -S 0.0.0.0:3000 router.php
```
Buka `http://localhost:3000/login.php` di browser.

### 2. Hosting / XAMPP / Laragon / cPanel
1. Unggah seluruh file dan folder proyek ini ke `htdocs` atau `public_html`.
2. Sesuaikan konfigurasi MySQL di `config/database.php` (atau lewat file `.env`) bila ingin memakai MySQL.
3. Jalankan `install.php` (atau impor `database/sistem_kelas_sekolah_digital.sql`) jika menggunakan database MySQL baru.

## Akun Bawaan
- **Admin**: `admin` / `admin`
- **Guru**: `guru` / `guru123`
- **Sekretaris Kelas**: `sekretaris` / `sekretaris123`
- **Portal Peserta Didik**: Pilih kelas dan nama siswa tanpa password.
