-- ==========================================================================
-- Sistem Kelas Sekolah Digital (RuangKelas) - Complete Live SQL Dump
-- Generated dynamically on 2026-12-18T09:52:37.161Z
-- Target: MySQL / MariaDB / phpMyAdmin (PHP 8.0+)
-- Target Database Name: sekolahku
-- ==========================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` varchar(64) NOT NULL,
  `username` varchar(64) NOT NULL,
  `password` varchar(255) NOT NULL,
  `name` varchar(128) NOT NULL,
  `role` varchar(32) NOT NULL,
  `student_id` varchar(64) DEFAULT NULL,
  `class_id` varchar(64) DEFAULT NULL,
  `lock_login_selection` tinyint(1) NOT NULL DEFAULT 0,
  `allowed_menus` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`id`, `username`, `password`, `name`, `role`, `student_id`, `class_id`, `lock_login_selection`, `allowed_menus`) VALUES ('usr-1', 'admin', 'admin', 'Administrator Sistem', 'admin', NULL, NULL, 0, NULL);
INSERT INTO `users` (`id`, `username`, `password`, `name`, `role`, `student_id`, `class_id`, `lock_login_selection`, `allowed_menus`) VALUES ('usr-2', 'guru', 'guru123', 'Ahmad Fauzi, M.Si.', 'guru', NULL, NULL, 0, '["dashboard","penilaian","curhat","kedisiplinan-point","raport-sts-nilai"]');
INSERT INTO `users` (`id`, `username`, `password`, `name`, `role`, `student_id`, `class_id`, `lock_login_selection`, `allowed_menus`) VALUES ('usr-4', 'sekretaris', 'sekretaris123', 'Sekretaris Kelas', 'sekretaris', NULL, NULL, 0, '["dashboard","siswa","absensi-ketidakhadiran","kedisiplinan-point","materi"]');

DROP TABLE IF EXISTS `classes`;
CREATE TABLE `classes` (
  `id` varchar(64) NOT NULL,
  `name` varchar(64) NOT NULL,
  `grade_level` varchar(32) NOT NULL,
  `homeroom_teacher` varchar(128) DEFAULT NULL,
  `academic_year` varchar(32) NOT NULL,
  `capacity` int(11) NOT NULL DEFAULT 32,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `classes` (`id`, `name`, `grade_level`, `homeroom_teacher`, `academic_year`, `capacity`) VALUES ('cls-xa', 'X-A Merdeka', 'Kelas X', 'Dra. Ratna Sari Dewi, M.Pd.', '2026/2027', 32);
INSERT INTO `classes` (`id`, `name`, `grade_level`, `homeroom_teacher`, `academic_year`, `capacity`) VALUES ('cls-xb', 'X-B Merdeka', 'Kelas X', 'Budi Santoso, S.Pd.', '2026/2027', 32);
INSERT INTO `classes` (`id`, `name`, `grade_level`, `homeroom_teacher`, `academic_year`, `capacity`) VALUES ('cls-xi1', 'XI-IPA 1', 'Kelas XI', 'Ahmad Fauzi, M.Si.', '2026/2027', 30);

DROP TABLE IF EXISTS `homeroom_teachers`;
CREATE TABLE `homeroom_teachers` (
  `id` varchar(64) NOT NULL,
  `nip` varchar(64) DEFAULT NULL,
  `name` varchar(128) NOT NULL,
  `subject_specialty` varchar(128) DEFAULT NULL,
  `phone` varchar(32) DEFAULT NULL,
  `email` varchar(128) DEFAULT NULL,
  `class_id` varchar(64) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'Aktif',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `homeroom_teachers` (`id`, `nip`, `name`, `subject_specialty`, `phone`, `email`, `class_id`, `status`) VALUES ('wk-01', '198204152008012011', 'Dra. Ratna Sari Dewi, M.Pd.', 'Matematika', '0812-2201-4401', 'ratna.dewi@ruangkelas.sch.id', 'cls-xa', 'Aktif');
INSERT INTO `homeroom_teachers` (`id`, `nip`, `name`, `subject_specialty`, `phone`, `email`, `class_id`, `status`) VALUES ('wk-02', '198609212010011008', 'Budi Santoso, S.Pd.', 'Bahasa Indonesia', '0813-3302-5502', 'budi.santoso@ruangkelas.sch.id', 'cls-xb', 'Aktif');
INSERT INTO `homeroom_teachers` (`id`, `nip`, `name`, `subject_specialty`, `phone`, `email`, `class_id`, `status`) VALUES ('wk-03', '198401102009021004', 'Ahmad Fauzi, M.Si.', 'IPA Terpadu', '0856-4403-6603', 'ahmad.fauzi@ruangkelas.sch.id', 'cls-xi1', 'Aktif');

DROP TABLE IF EXISTS `students`;
CREATE TABLE `students` (
  `id` varchar(64) NOT NULL,
  `nis` varchar(32) NOT NULL,
  `nisn` varchar(32) DEFAULT NULL,
  `name` varchar(128) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `gender` enum('L','P') NOT NULL,
  `parent_phone` varchar(64) DEFAULT '-',
  `status` varchar(32) NOT NULL DEFAULT 'Aktif',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-01', '20261001', '', 'Aisyah Putri Maharani', 'cls-xa', 'P', '0812-3456-7801', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-02', '20261002', '', 'Bagas Pratama Wijaya', 'cls-xa', 'L', '0812-3456-7802', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-03', '20261003', '', 'Citra Lestari Handayani', 'cls-xa', 'P', '0812-3456-7803', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-04', '20261004', '', 'Dimas Aditya Nugroho', 'cls-xa', 'L', '0812-3456-7804', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-05', '20261005', '', 'Eka Rahmawati', 'cls-xa', 'P', '0812-3456-7805', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-06', '20261006', '', 'Fajar Ramadhan', 'cls-xa', 'L', '0812-3456-7806', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-07', '20261007', '', 'Gita Puspita Sari', 'cls-xa', 'P', '0812-3456-7807', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-08', '20261008', '', 'Hendra Kusuma', 'cls-xa', 'L', '0812-3456-7808', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-09', '20261009', '', 'Intan Permata', 'cls-xb', 'P', '0813-4455-8801', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-10', '20261010', '', 'Joko Susilo', 'cls-xb', 'L', '0813-4455-8802', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-11', '20261011', '', 'Kartika Ayuningtyas', 'cls-xb', 'P', '0813-4455-8803', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-12', '20261012', '', 'Lutfi Hakim', 'cls-xb', 'L', '0813-4455-8804', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-13', '20261013', '', 'Mutiara Azzahra', 'cls-xb', 'P', '0813-4455-8805', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-14', '20252001', '', 'Nadia Safitri', 'cls-xi1', 'P', '0856-7788-9901', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-15', '20252002', '', 'Oki Setiawan', 'cls-xi1', 'L', '0856-7788-9902', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-16', '20252003', '', 'Putri Wulandari', 'cls-xi1', 'P', '0856-7788-9903', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-17', '20252004', '', 'Rizky Maulana', 'cls-xi1', 'L', '0856-7788-9904', 'Aktif');
INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES ('stu-18', '20252005', '', 'Salsa Bila Khairunnisa', 'cls-xi1', 'P', '0856-7788-9905', 'Aktif');

DROP TABLE IF EXISTS `subject_items`;
CREATE TABLE `subject_items` (
  `id` varchar(64) NOT NULL,
  `code` varchar(32) NOT NULL,
  `name` varchar(128) NOT NULL,
  `subject_group` varchar(64) NOT NULL DEFAULT 'Umum',
  `kkm` int(11) NOT NULL DEFAULT 75,
  `hours_per_week` int(11) NOT NULL DEFAULT 2,
  `teacher_name` varchar(128) DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'Aktif',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `subject_items` (`id`, `code`, `name`, `subject_group`, `kkm`, `hours_per_week`, `teacher_name`, `status`) VALUES ('sub-01', 'MAT-01', 'Matematika', 'MIPA & Teknologi', 75, 4, 'Dra. Ratna Sari Dewi, M.Pd.', 'Aktif');
INSERT INTO `subject_items` (`id`, `code`, `name`, `subject_group`, `kkm`, `hours_per_week`, `teacher_name`, `status`) VALUES ('sub-02', 'BIN-02', 'Bahasa Indonesia', 'Bahasa & Sastra', 75, 4, 'Budi Santoso, S.Pd.', 'Aktif');
INSERT INTO `subject_items` (`id`, `code`, `name`, `subject_group`, `kkm`, `hours_per_week`, `teacher_name`, `status`) VALUES ('sub-03', 'IPA-03', 'IPA Terpadu', 'MIPA & Teknologi', 75, 4, 'Ahmad Fauzi, M.Si.', 'Aktif');
INSERT INTO `subject_items` (`id`, `code`, `name`, `subject_group`, `kkm`, `hours_per_week`, `teacher_name`, `status`) VALUES ('sub-04', 'BIG-04', 'Bahasa Inggris', 'Bahasa & Sastra', 75, 3, 'Siti Nurhaliza, S.Pd.', 'Aktif');
INSERT INTO `subject_items` (`id`, `code`, `name`, `subject_group`, `kkm`, `hours_per_week`, `teacher_name`, `status`) VALUES ('sub-05', 'INF-05', 'Informatika', 'MIPA & Teknologi', 75, 3, 'Ahmad Fauzi, M.Si.', 'Aktif');

DROP TABLE IF EXISTS `grades`;
CREATE TABLE `grades` (
  `id` varchar(64) NOT NULL,
  `student_id` varchar(64) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `subject` varchar(128) NOT NULL,
  `tugas_json` text DEFAULT NULL,
  `ph_json` text DEFAULT NULL,
  `sts` int(11) DEFAULT NULL,
  `sas` int(11) DEFAULT NULL,
  `karakter_json` text DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`) VALUES ('cls-xa__Matematika__stu-01', 'stu-01', 'cls-xa', 'Matematika', '[88,90,86,92,91,89,94]', '[85,88,84,90,87,91]', 82, 86, '[90,92,89]', '2026-12-07 15:44:23');
INSERT INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`) VALUES ('cls-xa__Matematika__stu-02', 'stu-02', 'cls-xa', 'Matematika', '[78,80,76,82,79,81,84]', '[74,76,72,78,75,79]', 64, 68, '[84,86,85]', '2026-12-07 15:44:23');
INSERT INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`) VALUES ('cls-xa__Matematika__stu-03', 'stu-03', 'cls-xa', 'Matematika', '[92,94,90,95,93,91,96]', '[90,92,89,93,91,94]', 88, 91, '[94,93,95]', '2026-12-07 15:44:23');
INSERT INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`) VALUES ('cls-xa__Matematika__stu-04', 'stu-04', 'cls-xa', 'Matematika', '[72,75,70,76,74,78,75]', '[68,70,65,72,71,74]', 54, 58, '[80,82,79]', '2026-12-07 15:44:23');
INSERT INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`) VALUES ('cls-xa__Matematika__stu-05', 'stu-05', 'cls-xa', 'Matematika', '[84,86,85,88,87,85,89]', '[80,82,81,84,83,85]', 76, 79, '[88,87,90]', '2026-12-07 15:44:23');
INSERT INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`) VALUES ('cls-xa__Matematika__stu-06', 'stu-06', 'cls-xa', 'Matematika', '[68,72,70,74,71,73,75]', '[64,68,66,70,69,71]', 48, 52, '[78,80,77]', '2026-12-07 15:44:23');
INSERT INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`) VALUES ('cls-xa__Matematika__stu-07', 'stu-07', 'cls-xa', 'Matematika', '[86,85,88,87,89,90,88]', '[82,84,85,86,84,87]', 78, 82, '[89,90,88]', '2026-12-07 15:44:23');
INSERT INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`) VALUES ('cls-xa__Matematika__stu-08', 'stu-08', 'cls-xa', 'Matematika', '[80,82,79,83,81,84,82]', '[77,75,79,80,78,81]', 70, 74, '[85,84,86]', '2026-12-07 15:44:23');

DROP TABLE IF EXISTS `katrol_configs`;
CREATE TABLE `katrol_configs` (
  `id` varchar(64) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `subject` varchar(128) NOT NULL,
  `sts_min` int(11) NOT NULL DEFAULT 75,
  `sts_max` int(11) NOT NULL DEFAULT 95,
  `sas_min` int(11) NOT NULL DEFAULT 75,
  `sas_max` int(11) NOT NULL DEFAULT 96,
  `scale_base` varchar(32) NOT NULL DEFAULT 'class',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `katrol_configs` (`id`, `class_id`, `subject`, `sts_min`, `sts_max`, `sas_min`, `sas_max`, `scale_base`) VALUES ('cls-xa__Matematika', 'cls-xa', 'Matematika', 75, 95, 76, 96, 'class');

DROP TABLE IF EXISTS `materials`;
CREATE TABLE `materials` (
  `id` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `subject` varchar(128) NOT NULL,
  `class_id` varchar(255) NOT NULL,
  `target_class_ids` text DEFAULT NULL,
  `type` varchar(64) NOT NULL,
  `summary` text DEFAULT NULL,
  `content` longtext DEFAULT NULL,
  `resource_url` text DEFAULT NULL,
  `cover_image` text DEFAULT NULL,
  `author_name` varchar(128) DEFAULT NULL,
  `published_at` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `materials` (`id`, `title`, `subject`, `class_id`, `type`, `summary`, `content`, `resource_url`, `cover_image`, `author_name`, `published_at`) VALUES ('mat-01', 'Persamaan Linear Dua Variabel & Grafik Koordinat', 'Matematika', 'cls-xa', 'Modul', 'Panduan lengkap menyelesaikan SPLDV dengan metode eliminasi, substitusi, dan interpretasi grafik Kartesius beserta latihan soal.', 'Materi Pertemuan 1–3 Semester Genap:\n\n1. Konsep Dasar SPLDV: Bentuk umum ax + by = c dengan dua variabel berpangkat satu.\n2. Metode Grafik: Menentukan titik potong dua garis lurus pada bidang koordinat.\n3. Metode Substitusi & Eliminasi: Langkah sistematis menyederhanakan persamaan untuk memperoleh himpunan penyelesaian.\n\nLatihan Mandiri: Kerjakan 5 soal studi kasus pada halaman akhir sebelum Penilaian Harian 4.', 'https://belajar.kemdikbud.go.id', '/assets/images/materi_matematika_geometri_1796616998646.jpg', 'Dra. Ratna Sari Dewi, M.Pd.', '2026-12-06');
INSERT INTO `materials` (`id`, `title`, `subject`, `class_id`, `type`, `summary`, `content`, `resource_url`, `cover_image`, `author_name`, `published_at`) VALUES ('mat-02', 'Struktur Sel Tumbuhan, Klorofil & Ekosistem', 'IPA Terpadu', 'ALL', 'Ringkasan', 'Ringkasan anatomi jaringan daun, proses fotosintesis pada tingkat molekuler, serta interaksi biotik-abiotik.', 'Pokok Bahasan Biologi Terpadu:\n\n• Jaringan Epidermis & Mesofil: Peran stomata dalam pertukaran gas CO2 dan O2.\n• Reaksi Terang & Siklus Calvin: Konversi energi cahaya menjadi energi kimia pada kloroplas.\n• Rantai Makanan & Jaring Ekosistem: Aliran energi antar tingkat trofik.\n\nSiapkan laporan pengamatan mikroskop sederhana untuk dikumpulkan pada Tugas 5.', 'https://rumah.belajar.go.id', '/assets/images/materi_sains_ekosistem_1796617000659.jpg', 'Ahmad Fauzi, M.Si.', '2026-12-05');
INSERT INTO `materials` (`id`, `title`, `subject`, `class_id`, `type`, `summary`, `content`, `resource_url`, `cover_image`, `author_name`, `published_at`) VALUES ('mat-03', 'Kaidah Kebahasaan Teks Argumentasi & Resensi Buku', 'Bahasa Indonesia', 'cls-xb', 'Modul', 'Struktur paragraf deduktif-induktif, penggunaan konjungsi kausalitas, dan teknik menyusun kritik sastra yang objektif.', 'Panduan Literasi & Penulisan Akademik:\n\n1. Membedakan fakta empiris dan opini argumentatif dalam tajuk rencana.\n2. Menggunakan kalimat efektif serta ejaan PUEBI/EYD V yang tepat.\n3. Kerangka Resensi: Identitas karya, sinopsis ringkas, analisis keunggulan/kelemahan, dan rekomendasi pembaca.', 'https://badanbahasa.kemdikbud.go.id', '/assets/images/materi_bahasa_literasi_1796617001086.jpg', 'Budi Santoso, S.Pd.', '2026-12-07');
INSERT INTO `materials` (`id`, `title`, `subject`, `class_id`, `type`, `summary`, `content`, `resource_url`, `cover_image`, `author_name`, `published_at`) VALUES ('mat-04', 'Algoritma Percabangan & Logika Dasar Pemrograman', 'Informatika', 'cls-xi1', 'Tautan', 'Memahami flowchart if-else bersarang, operator logika boolean, serta studi kasus sistem penilaian otomatis.', 'Topik Praktikum Lab Komputer:\n\n• Mengubah alur masalah sehari-hari menjadi diagram alir (flowchart).\n• Implementasi kondisi majemuk (AND, OR, NOT) tanpa kebocoran cabang.\n• Latihan membuat kalkulator predikat nilai siswa.', 'https://informatika.belajar.id', NULL, 'Ahmad Fauzi, M.Si.', '2026-12-07');

DROP TABLE IF EXISTS `curhat_entries`;
CREATE TABLE `curhat_entries` (
  `id` varchar(64) NOT NULL,
  `student_name` varchar(128) NOT NULL,
  `is_anonymous` tinyint(1) NOT NULL DEFAULT 0,
  `class_id` varchar(64) NOT NULL,
  `category` varchar(64) NOT NULL,
  `mood` varchar(64) NOT NULL,
  `message` text NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'Menunggu',
  `teacher_reply` text DEFAULT NULL,
  `replied_at` varchar(32) DEFAULT NULL,
  `created_at` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `curhat_entries` (`id`, `student_name`, `is_anonymous`, `class_id`, `category`, `mood`, `message`, `status`, `teacher_reply`, `replied_at`, `created_at`) VALUES ('cur-01', 'Siswa Anonim', 1, 'cls-xa', 'Akademik', 'Cemas', 'Bu/Pak, saya akhir-akhir ini merasa kewalahan membagi waktu antara latihan lomba ekstrakurikuler dan persiapan STS Matematika. Nilai PH terakhir saya turun dan saya takut mengecewakan orang tua.', 'Ditanggapi', 'Terima kasih sudah berani bercerita dengan jujur. Tidak apa-apa merasa lelah saat jadwal padat. Besok setelah jam istirahat kedua kita atur jadwal belajar ringkas bersama dan membahas topik PH yang masih sulit, ya.', '2026-12-06', '2026-12-05');
INSERT INTO `curhat_entries` (`id`, `student_name`, `is_anonymous`, `class_id`, `category`, `mood`, `message`, `status`, `teacher_reply`, `replied_at`, `created_at`) VALUES ('cur-02', 'Citra Lestari Handayani', 0, 'cls-xa', 'Pertemanan', 'Sedih', 'Saya merasa canggung di kelompok tugas proyek karena ide saya sering tidak didengarkan dan pembagian tugasnya terasa kurang adil.', 'Menunggu', '', '', '2026-12-07');
INSERT INTO `curhat_entries` (`id`, `student_name`, `is_anonymous`, `class_id`, `category`, `mood`, `message`, `status`, `teacher_reply`, `replied_at`, `created_at`) VALUES ('cur-03', 'Siswa Anonim', 1, 'cls-xi1', 'Motivasi', 'Lelah', 'Akhir semester mulai terasa berat dan saya kehilangan fokus belajar di rumah karena suasana rumah cukup bising di sore hari.', 'Menunggu', '', '', '2026-12-07');

DROP TABLE IF EXISTS `violation_rules`;
CREATE TABLE `violation_rules` (
  `id` varchar(64) NOT NULL,
  `code` varchar(32) NOT NULL,
  `name` varchar(255) NOT NULL,
  `category` varchar(32) NOT NULL,
  `points` int(11) NOT NULL,
  `sanction_guide` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `violation_rules` (`id`, `code`, `name`, `category`, `points`, `sanction_guide`) VALUES ('rule-01', 'P-01', 'Terlambat hadir melebihi 10 menit tanpa keterangan', 'Ringan', 5, 'Teguran lisan & mencatat alasan keterlambatan');
INSERT INTO `violation_rules` (`id`, `code`, `name`, `category`, `points`, `sanction_guide`) VALUES ('rule-02', 'P-02', 'Atribut seragam sekolah tidak lengkap / tidak rapi', 'Ringan', 5, 'Teguran lisan & pembinaan kerapihan oleh wali kelas');
INSERT INTO `violation_rules` (`id`, `code`, `name`, `category`, `points`, `sanction_guide`) VALUES ('rule-03', 'P-03', 'Menggunakan gawai saat pembelajaran tanpa izin guru', 'Sedang', 15, 'Penitipan gawai hingga jam pulang & pembinaan wali kelas');
INSERT INTO `violation_rules` (`id`, `code`, `name`, `category`, `points`, `sanction_guide`) VALUES ('rule-04', 'P-04', 'Meninggalkan jam pelajaran / membolos', 'Sedang', 20, 'Konseling BK, tugas pembinaan & pemberitahuan orang tua');
INSERT INTO `violation_rules` (`id`, `code`, `name`, `category`, `points`, `sanction_guide`) VALUES ('rule-05', 'P-05', 'Merusak sarana atau fasilitas kelas / sekolah', 'Berat', 35, 'Surat Peringatan 1, perbaikan fasilitas & panggilan orang tua');
INSERT INTO `violation_rules` (`id`, `code`, `name`, `category`, `points`, `sanction_guide`) VALUES ('rule-06', 'P-06', 'Perundungan (bullying) atau perkelahian di lingkungan sekolah', 'Berat', 50, 'Konseling intensif BK, Surat Peringatan & panggilan orang tua');

DROP TABLE IF EXISTS `discipline_records`;
CREATE TABLE `discipline_records` (
  `id` varchar(64) NOT NULL,
  `date` varchar(32) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `student_id` varchar(64) NOT NULL,
  `rule_id` varchar(64) DEFAULT NULL,
  `violation_name` varchar(255) NOT NULL,
  `category` varchar(32) NOT NULL,
  `points` int(11) NOT NULL,
  `description` text DEFAULT NULL,
  `reported_by` varchar(128) DEFAULT NULL,
  `follow_up_status` varchar(64) NOT NULL DEFAULT 'Belum Ditindak',
  `follow_up_action` text DEFAULT NULL,
  `follow_up_date` varchar(32) DEFAULT NULL,
  `follow_up_by` varchar(128) DEFAULT NULL,
  `follow_up_attachments` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `discipline_records` (`id`, `date`, `class_id`, `student_id`, `rule_id`, `violation_name`, `category`, `points`, `description`, `reported_by`, `follow_up_status`, `follow_up_action`, `follow_up_date`, `follow_up_by`, `follow_up_attachments`, `created_at`) VALUES ('disc-01', '2026-12-05', 'cls-xa', 'stu-06', 'rule-01', 'Terlambat hadir melebihi 10 menit tanpa keterangan', 'Ringan', 5, 'Hadir pukul 07.22 WIB saat jam pelajaran pertama sudah berlangsung.', 'Dra. Ratna Sari Dewi, M.Pd.', 'Selesai', 'Teguran lisan dan membuat komitmen datang tepat waktu bersama wali kelas.', '2026-12-05', 'Dra. Ratna Sari Dewi, M.Pd.', '[]', '2026-12-05 15:44:23');
INSERT INTO `discipline_records` (`id`, `date`, `class_id`, `student_id`, `rule_id`, `violation_name`, `category`, `points`, `description`, `reported_by`, `follow_up_status`, `follow_up_action`, `follow_up_date`, `follow_up_by`, `follow_up_attachments`, `created_at`) VALUES ('disc-02', '2026-12-06', 'cls-xb', 'stu-10', 'rule-04', 'Meninggalkan jam pelajaran / membolos', 'Sedang', 20, 'Tidak berada di kelas setelah jam istirahat kedua hingga jam pelajaran terakhir.', 'Budi Santoso, S.Pd.', 'Dalam Pembinaan', 'Dijadwalkan sesi konseling BK dan komunikasi awal dengan orang tua.', '2026-12-07', 'Guru BK & Budi Santoso, S.Pd.', '[]', '2026-12-06 15:44:23');
INSERT INTO `discipline_records` (`id`, `date`, `class_id`, `student_id`, `rule_id`, `violation_name`, `category`, `points`, `description`, `reported_by`, `follow_up_status`, `follow_up_action`, `follow_up_date`, `follow_up_by`, `follow_up_attachments`, `created_at`) VALUES ('disc-03', '2026-12-07', 'cls-xa', 'stu-02', 'rule-03', 'Menggunakan gawai saat pembelajaran tanpa izin guru', 'Sedang', 15, 'Bermain gim di ponsel saat diskusi kelompok berlangsung.', 'Dra. Ratna Sari Dewi, M.Pd.', 'Belum Ditindak', '', '', '', '[]', '2026-12-07 15:44:23');

DROP TABLE IF EXISTS `absences`;
CREATE TABLE `absences` (
  `id` varchar(64) NOT NULL,
  `date` varchar(32) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `student_id` varchar(64) NOT NULL,
  `status` varchar(32) NOT NULL,
  `note` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `absences` (`id`, `date`, `class_id`, `student_id`, `status`, `note`, `created_at`) VALUES ('abs-01', '2026-12-07', 'cls-xa', 'stu-04', 'Sakit', 'Demam, ada surat keterangan orang tua', '2026-12-07 15:44:23');
INSERT INTO `absences` (`id`, `date`, `class_id`, `student_id`, `status`, `note`, `created_at`) VALUES ('abs-02', '2026-12-07', 'cls-xa', 'stu-06', 'Izin', 'Mengikuti lomba olimpiade tingkat kota', '2026-12-07 15:44:23');
INSERT INTO `absences` (`id`, `date`, `class_id`, `student_id`, `status`, `note`, `created_at`) VALUES ('abs-03', '2026-12-06', 'cls-xb', 'stu-10', 'Alpha', 'Belum ada keterangan hingga jam pelajaran ke-4', '2026-12-06 15:44:23');

DROP TABLE IF EXISTS `full_attendance`;
CREATE TABLE `full_attendance` (
  `id` varchar(64) NOT NULL,
  `date` varchar(32) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `total_students` int(11) NOT NULL,
  `note` text DEFAULT NULL,
  `recorded_by` varchar(128) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `full_attendance` (`id`, `date`, `class_id`, `total_students`, `note`, `recorded_by`, `created_at`) VALUES ('full-01', '2026-12-07', 'cls-xi1', 5, 'Seluruh siswa hadir tepat waktu pada jam pertama', 'Ahmad Fauzi, M.Si.', '2026-12-07 15:44:23');
INSERT INTO `full_attendance` (`id`, `date`, `class_id`, `total_students`, `note`, `recorded_by`, `created_at`) VALUES ('full-02', '2026-12-06', 'cls-xa', 8, 'Kehadiran penuh 100%, tidak ada sakit/izin/alpha', 'Dra. Ratna Sari Dewi, M.Pd.', '2026-12-06 15:44:23');
INSERT INTO `full_attendance` (`id`, `date`, `class_id`, `total_students`, `note`, `recorded_by`, `created_at`) VALUES ('full-03', '2026-12-05', 'cls-xb', 5, 'Masuk semua setelah upacara pagi', 'Budi Santoso, S.Pd.', '2026-12-05 15:44:23');

DROP TABLE IF EXISTS `truancies`;
CREATE TABLE `truancies` (
  `id` varchar(64) NOT NULL,
  `date` varchar(32) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `student_id` varchar(64) NOT NULL,
  `hour_slot` varchar(64) NOT NULL,
  `subject` varchar(128) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `recorded_by` varchar(128) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `sts_scores`;
CREATE TABLE `sts_scores` (
  `id` varchar(191) NOT NULL,
  `student_id` varchar(64) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `academic_year` varchar(32) NOT NULL,
  `semester` varchar(64) NOT NULL,
  `subject` varchar(191) NOT NULL,
  `tp1` int(11) DEFAULT NULL,
  `tp2` int(11) DEFAULT NULL,
  `tp3` int(11) DEFAULT NULL,
  `kkm` int(11) NOT NULL DEFAULT 75,
  `score` int(11) DEFAULT NULL,
  `competency_note` text DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Matematika__stu-01', 'stu-01', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Matematika', 88, 85, 88, 75, 92, 'Sangat baik dalam memahami persamaan linear dan pemecahan masalah aljabar.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Indonesia__stu-01', 'stu-01', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Indonesia', 95, 97, 96, 75, 96, 'Menunjukkan penguasaan kompetensi Bahasa Indonesia sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__IPA Terpadu__stu-01', 'stu-01', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'IPA Terpadu', 93, 95, 94, 75, 94, 'Menunjukkan penguasaan kompetensi IPA Terpadu sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Inggris__stu-01', 'stu-01', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Inggris', 94, 96, 95, 75, 95, 'Menunjukkan penguasaan kompetensi Bahasa Inggris sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Informatika__stu-01', 'stu-01', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Informatika', 96, 98, 97, 75, 97, 'Menunjukkan penguasaan kompetensi Informatika sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Matematika__stu-02', 'stu-02', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Matematika', 78, 74, 76, 75, 75, 'Mampu menyelesaikan konsep dasar persamaan linear dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Indonesia__stu-02', 'stu-02', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Indonesia', 78, 80, 79, 75, 79, 'Mencapai ketuntasan belajar Bahasa Indonesia dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__IPA Terpadu__stu-02', 'stu-02', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'IPA Terpadu', 76, 78, 77, 75, 77, 'Mencapai ketuntasan belajar IPA Terpadu dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Inggris__stu-02', 'stu-02', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Inggris', 77, 79, 78, 75, 78, 'Mencapai ketuntasan belajar Bahasa Inggris dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Informatika__stu-02', 'stu-02', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Informatika', 79, 81, 80, 75, 80, 'Mencapai ketuntasan belajar Informatika dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Matematika__stu-03', 'stu-03', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Matematika', 92, 90, 92, 75, 98, 'Sangat baik dalam memahami persamaan linear dan pemecahan masalah aljabar.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Indonesia__stu-03', 'stu-03', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Indonesia', 97, 98, 98, 75, 98, 'Menunjukkan penguasaan kompetensi Bahasa Indonesia sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__IPA Terpadu__stu-03', 'stu-03', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'IPA Terpadu', 97, 98, 98, 75, 98, 'Menunjukkan penguasaan kompetensi IPA Terpadu sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Inggris__stu-03', 'stu-03', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Inggris', 97, 98, 98, 75, 98, 'Menunjukkan penguasaan kompetensi Bahasa Inggris sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Informatika__stu-03', 'stu-03', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Informatika', 97, 98, 98, 75, 98, 'Menunjukkan penguasaan kompetensi Informatika sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Matematika__stu-04', 'stu-04', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Matematika', 72, 68, 70, 75, 75, 'Mampu menyelesaikan konsep dasar persamaan linear dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Indonesia__stu-04', 'stu-04', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Indonesia', 78, 80, 79, 75, 79, 'Mencapai ketuntasan belajar Bahasa Indonesia dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__IPA Terpadu__stu-04', 'stu-04', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'IPA Terpadu', 76, 78, 77, 75, 77, 'Mencapai ketuntasan belajar IPA Terpadu dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Inggris__stu-04', 'stu-04', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Inggris', 77, 79, 78, 75, 78, 'Mencapai ketuntasan belajar Bahasa Inggris dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Informatika__stu-04', 'stu-04', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Informatika', 79, 81, 80, 75, 80, 'Mencapai ketuntasan belajar Informatika dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Matematika__stu-05', 'stu-05', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Matematika', 84, 80, 82, 75, 86, 'Mampu menyelesaikan konsep dasar persamaan linear dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Indonesia__stu-05', 'stu-05', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Indonesia', 89, 91, 90, 75, 90, 'Menunjukkan penguasaan kompetensi Bahasa Indonesia sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__IPA Terpadu__stu-05', 'stu-05', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'IPA Terpadu', 87, 89, 88, 75, 88, 'Menunjukkan penguasaan kompetensi IPA Terpadu sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Inggris__stu-05', 'stu-05', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Inggris', 88, 90, 89, 75, 89, 'Menunjukkan penguasaan kompetensi Bahasa Inggris sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Informatika__stu-05', 'stu-05', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Informatika', 90, 92, 91, 75, 91, 'Menunjukkan penguasaan kompetensi Informatika sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Matematika__stu-06', 'stu-06', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Matematika', 68, 64, 68, 75, 75, 'Mampu menyelesaikan konsep dasar persamaan linear dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Indonesia__stu-06', 'stu-06', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Indonesia', 78, 80, 79, 75, 79, 'Mencapai ketuntasan belajar Bahasa Indonesia dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__IPA Terpadu__stu-06', 'stu-06', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'IPA Terpadu', 76, 78, 77, 75, 77, 'Mencapai ketuntasan belajar IPA Terpadu dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Inggris__stu-06', 'stu-06', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Inggris', 77, 79, 78, 75, 78, 'Mencapai ketuntasan belajar Bahasa Inggris dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Informatika__stu-06', 'stu-06', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Informatika', 79, 81, 80, 75, 80, 'Mencapai ketuntasan belajar Informatika dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Matematika__stu-07', 'stu-07', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Matematika', 86, 82, 84, 75, 88, 'Sangat baik dalam memahami persamaan linear dan pemecahan masalah aljabar.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Indonesia__stu-07', 'stu-07', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Indonesia', 91, 93, 92, 75, 92, 'Menunjukkan penguasaan kompetensi Bahasa Indonesia sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__IPA Terpadu__stu-07', 'stu-07', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'IPA Terpadu', 89, 91, 90, 75, 90, 'Menunjukkan penguasaan kompetensi IPA Terpadu sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Inggris__stu-07', 'stu-07', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Inggris', 90, 92, 91, 75, 91, 'Menunjukkan penguasaan kompetensi Bahasa Inggris sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Informatika__stu-07', 'stu-07', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Informatika', 92, 94, 93, 75, 93, 'Menunjukkan penguasaan kompetensi Informatika sangat baik pada tengah semester.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Matematika__stu-08', 'stu-08', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Matematika', 80, 77, 75, 75, 80, 'Mampu menyelesaikan konsep dasar persamaan linear dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Indonesia__stu-08', 'stu-08', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Indonesia', 83, 85, 84, 75, 84, 'Mencapai ketuntasan belajar Bahasa Indonesia dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__IPA Terpadu__stu-08', 'stu-08', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'IPA Terpadu', 81, 83, 82, 75, 82, 'Mencapai ketuntasan belajar IPA Terpadu dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Bahasa Inggris__stu-08', 'stu-08', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Bahasa Inggris', 82, 84, 83, 75, 83, 'Mencapai ketuntasan belajar Bahasa Inggris dengan baik.', '2026-12-07 15:44:23');
INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__Informatika__stu-08', 'stu-08', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 'Informatika', 84, 86, 85, 75, 85, 'Mencapai ketuntasan belajar Informatika dengan baik.', '2026-12-07 15:44:23');

DROP TABLE IF EXISTS `sts_attendance`;
CREATE TABLE `sts_attendance` (
  `id` varchar(191) NOT NULL,
  `student_id` varchar(64) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `academic_year` varchar(32) NOT NULL,
  `semester` varchar(64) NOT NULL,
  `sakit` int(11) NOT NULL DEFAULT 0,
  `izin` int(11) NOT NULL DEFAULT 0,
  `alpha` int(11) NOT NULL DEFAULT 0,
  `homeroom_note` text DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `sts_attendance` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `sakit`, `izin`, `alpha`, `homeroom_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__stu-01', 'stu-01', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 0, 0, 0, 'Pertahankan kedisiplinan, keaktifan diskusi, dan prestasi belajarmu di kelas.', '2026-12-07 15:44:23');
INSERT INTO `sts_attendance` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `sakit`, `izin`, `alpha`, `homeroom_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__stu-04', 'stu-04', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 1, 0, 0, 'Terus tingkatkan ketelitian latihan soal agar capaian tengah semester semakin optimal.', '2026-12-07 15:44:23');
INSERT INTO `sts_attendance` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `sakit`, `izin`, `alpha`, `homeroom_note`, `updated_at`) VALUES ('cls-xa__2026/2027__Semester 1 (Ganjil)__stu-06', 'stu-06', 'cls-xa', '2026/2027', 'Semester 1 (Ganjil)', 0, 1, 0, 'Aktif berprestasi di kegiatan sekolah; tetap jaga keseimbangan dengan tugas harian.', '2026-12-07 15:44:23');

DROP TABLE IF EXISTS `tka_scores`;
CREATE TABLE `tka_scores` (
  `id` varchar(128) NOT NULL,
  `student_id` varchar(64) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `subjects_json` longtext NOT NULL,
  `tka_mat` decimal(6,2) DEFAULT NULL,
  `tka_bin` decimal(6,2) DEFAULT NULL,
  `custom_scores_json` longtext DEFAULT NULL,
  `updated_at` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `semester_scores`;
CREATE TABLE `semester_scores` (
  `id` varchar(191) NOT NULL,
  `student_id` varchar(64) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `academic_year` varchar(32) NOT NULL,
  `semester` varchar(64) NOT NULL,
  `scores_json` longtext NOT NULL,
  `updated_at` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `app_settings`;
CREATE TABLE `app_settings` (
  `setting_key` varchar(128) NOT NULL,
  `setting_value` longtext DEFAULT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('sts_settings', '{"schoolName":"SMP NEGERI 4 TULUNGAGUNG","schoolAddress":"JL. KH ABDUL FATAH IV/1 TLP. (0355)322519","city":"Tulungagung","reportDate":"2026-12-07","principalName":"Drs. Hendra Wijaya, M.Pd.","principalNip":"197108141998021003","logoLeft":"","logoRight":"","showKkm":true,"showDescription":true,"kopLines":{"line1":{"text":"PEMERINTAH DAERAH KABUPATEN TULUNGAGUNG","fontWeight":"bold","fontStyle":"normal","fontSize":13,"spacingAfter":0.5},"line2":{"text":"DINAS PENDIDIKAN","fontWeight":"bold","fontStyle":"normal","fontSize":14,"spacingAfter":0.5},"line3":{"text":"SMP NEGERI 4 TULUNGAGUNG","fontWeight":"bold","fontStyle":"normal","fontSize":18,"spacingAfter":0.5},"line4":{"text":"NPSN: 205155498","fontWeight":"normal","fontStyle":"normal","fontSize":11,"spacingAfter":0.5,"secondaryText":"NSS: 201051601080"},"line5":{"text":"JL. KH ABDUL FATAH IV/1 TLP. (0355)322519","fontWeight":"normal","fontStyle":"normal","fontSize":11,"spacingAfter":0.5},"line6":{"text":"T U L U N G A G U N G","fontWeight":"bold","fontStyle":"normal","fontSize":12,"spacingAfter":1.8},"line7":{"text":"LAPORAN PENILAIAN TENGAH SEMESTER GANJIL","fontWeight":"bold","fontStyle":"normal","fontSize":13,"spacingAfter":0.6},"line8":{"text":"TAHUN PELAJARAN 2026 / 2027","fontWeight":"bold","fontStyle":"normal","fontSize":12,"spacingAfter":2.6}},"keySubjects":[{"order":1,"label":"Pendidikan Agama dan Budi Pekerti","sourceSubject":"","enabled":true},{"order":2,"label":"Pendidikan Pancasila","sourceSubject":"","enabled":true},{"order":3,"label":"Bahasa Indonesia","sourceSubject":"","enabled":true},{"order":4,"label":"Matematika","sourceSubject":"","enabled":true},{"order":5,"label":"Ilmu Pengetahuan Alam","sourceSubject":"","enabled":true},{"order":6,"label":"Ilmu Pengetahuan Sosial","sourceSubject":"","enabled":true},{"order":7,"label":"Bahasa Inggris","sourceSubject":"","enabled":true},{"order":8,"label":"Pendidikan Jasmani, Olah Raga dan Kesehatan","sourceSubject":"","enabled":true},{"order":9,"label":"Informatika","sourceSubject":"","enabled":true},{"order":10,"label":"Seni Budaya / Prakarya","sourceSubject":"","enabled":true},{"order":11,"label":"Bahasa Jawa","sourceSubject":"","enabled":true}],"printPage":{"marginTop":9,"marginBottom":9,"marginLeft":14,"marginRight":14,"kopToTitleGap":3.5,"identityFontSize":9,"tableFontSize":9,"identityLeftWidth":52,"identityRowGap":1.2,"identityToTableGap":4,"tableToAbsenceGap":4,"signatureTopGap":4.5,"signatureSpace":10,"principalTopGap":4.8},"semesterSubjectOrder":["PAIBP","PPKN","BIN","BIG","MULOK","MTK","IPA","IPS","PJOK","PSB","INF","PAK"],"semesterPakClassIds":[]}');
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('login_settings', '{"schoolName":"SMP NEGERI 4 TULUNGAGUNG","schoolTagline":"RuangKelas — Sistem Kelas Sekolah Digital & Manajemen Akademik","logoUrl":"/assets/images/school_logo_1796660079827.jpg","backgroundUrl":"/assets/images/login_school_bg_1796660080821.jpg","backgroundOpacity":40,"appBackgroundUrl":"/assets/images/login_school_bg_1796660080821.jpg","appBackgroundOpacity":100,"appName":"RuangKelas","websiteLogoUrl":""}');
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('auto_backup_settings', '{"enabled":false,"scheduleDay":"everyday","timerHours":0,"timerMinutes":30,"timerSeconds":0,"autoDownloadFile":false,"driveUrl":"","driveFolderId":"1Yf1ufo1kgsUTmIzr50zOpP_CBhDYS9gE","connectionStatus":"disconnected","lastStatusMessage":"Belum terhubung ke URL Drive.","lastCheckedAt":null,"lastBackupAt":null,"lastBackupFileName":"","evidenceDriveUrl":"","evidenceDriveFolderId":"1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf","evidenceConnectionStatus":"disconnected","evidenceLastStatusMessage":"Belum diuji koneksi ke folder Drive bukti kedisiplinan.","evidenceLastCheckedAt":null}');
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('tka_custom_subjects', '[{"id":"tka-mat","code":"MAT","name":"Matematika"},{"id":"tka-bin","code":"BIN","name":"Bahasa Indonesia"}]');
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('academic_years', '[{"id":"tp-20262027-ganjil","year":"2026/2027","semester":"Ganjil","isActive":true,"description":"Tahun Pelajaran aktif bawaan sistem","createdAt":"2026-12-12T09:58:45.624Z","updatedAt":"2026-12-18T09:51:33.180Z","stats":{"classes":3,"students":18,"homeroomTeachers":3,"absences":3,"grades":8,"disciplineRecords":3,"journals":0,"materials":4}}]');
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('active_academic_year_id', '"tp-20262027-ganjil"');
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('active_academic_year', '"2026/2027"');
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('active_semester', '"Ganjil"');

DROP TABLE IF EXISTS `schedules`;
CREATE TABLE `schedules` (
  `id` varchar(64) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `day` varchar(32) NOT NULL,
  `time_slot` varchar(64) NOT NULL,
  `subject` varchar(160) NOT NULL,
  `teacher_name` varchar(160) DEFAULT NULL,
  `room` varchar(100) DEFAULT NULL,
  `note` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `journals`;
CREATE TABLE `journals` (
  `id` varchar(64) NOT NULL,
  `date` varchar(32) NOT NULL,
  `class_id` varchar(64) NOT NULL,
  `subject` varchar(160) NOT NULL,
  `teacher_name` varchar(160) DEFAULT NULL,
  `hour_number` varchar(64) DEFAULT NULL,
  `topic` text NOT NULL,
  `attendance_summary` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `teaching_modules`;
CREATE TABLE `teaching_modules` (
  `id` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `subject` varchar(160) NOT NULL,
  `grade_level` varchar(100) NOT NULL,
  `semester` varchar(32) NOT NULL DEFAULT 'Genap',
  `allocated_hours` varchar(64) DEFAULT NULL,
  `topic` text NOT NULL,
  `learning_objectives` text DEFAULT NULL,
  `pancasila_dimensions` text DEFAULT NULL,
  `learning_model` varchar(160) DEFAULT NULL,
  `activities` text DEFAULT NULL,
  `assessment` text DEFAULT NULL,
  `file_url` text DEFAULT NULL,
  `author_name` varchar(160) DEFAULT NULL,
  `created_at` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `deleted_archive`;
CREATE TABLE `deleted_archive` (
  `id` varchar(64) NOT NULL,
  `entity_type` varchar(64) NOT NULL,
  `category_label` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `detail` text DEFAULT NULL,
  `item_count` int(11) NOT NULL DEFAULT 1,
  `payload_json` longtext NOT NULL,
  `deleted_by` varchar(128) DEFAULT NULL,
  `deleted_at` varchar(64) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `online_presence`;
CREATE TABLE `online_presence` (
  `session_id` varchar(64) NOT NULL,
  `portal` varchar(16) NOT NULL,
  `user_id` varchar(64) NOT NULL,
  `username` varchar(64) DEFAULT '',
  `name` varchar(160) NOT NULL,
  `role` varchar(32) NOT NULL,
  `class_name` varchar(120) DEFAULT '',
  `active_menu_label` varchar(120) DEFAULT '',
  `ip_address` varchar(64) DEFAULT '',
  `logged_in_at` int(11) DEFAULT NULL,
  `last_seen` int(11) NOT NULL,
  PRIMARY KEY (`session_id`),
  KEY `idx_last_seen` (`last_seen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `presence_daily_history`;
CREATE TABLE `presence_daily_history` (
  `id` varchar(191) NOT NULL,
  `history_date` varchar(16) NOT NULL,
  `account_key` varchar(180) NOT NULL,
  `portal` varchar(16) NOT NULL,
  `user_id` varchar(64) DEFAULT '',
  `username` varchar(64) DEFAULT '',
  `name` varchar(160) NOT NULL,
  `role` varchar(32) NOT NULL,
  `class_name` varchar(120) DEFAULT '',
  `last_menu_label` varchar(120) DEFAULT '',
  `first_login_at` int(11) NOT NULL,
  `last_seen_at` int(11) NOT NULL,
  `last_accounted_at` int(11) NOT NULL,
  `active_seconds` int(11) NOT NULL DEFAULT 0,
  `login_count` int(11) NOT NULL DEFAULT 1,
  `last_session_id` varchar(64) DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_history_date` (`history_date`),
  KEY `idx_last_seen_at` (`last_seen_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `presence_daily_history` (`id`, `history_date`, `account_key`, `portal`, `user_id`, `username`, `name`, `role`, `class_name`, `last_menu_label`, `first_login_at`, `last_seen_at`, `last_accounted_at`, `active_seconds`, `login_count`, `last_session_id`) VALUES ('d8d7bf1a78ea66c8d04af721bf0b7be38988c1b4', '2026-12-17', 'staff::usr-1::administrator sistem::admin::', 'staff', 'usr-1', 'admin', 'Administrator Sistem', 'admin', '', 'Daftar Akun Aktif', 1797501789, 1797502456, 1797502456, 536, 2, 'sid-8a237114-c14d-4253-aaf0-80c3dd5685e2');
INSERT INTO `presence_daily_history` (`id`, `history_date`, `account_key`, `portal`, `user_id`, `username`, `name`, `role`, `class_name`, `last_menu_label`, `first_login_at`, `last_seen_at`, `last_accounted_at`, `active_seconds`, `login_count`, `last_session_id`) VALUES ('79649a8eec2e3bcd81b99fbf826076c983554d5c', '2026-12-17', 'staff::usr-2::ahmad fauzi, m.si.::guru::', 'staff', 'usr-2', 'guru', 'Ahmad Fauzi, M.Si.', 'guru', '', 'Dashboard', 1797501871, 1797502306, 1797502306, 66, 2, 'sid-8a237114-c14d-4253-aaf0-80c3dd5685e2');
INSERT INTO `presence_daily_history` (`id`, `history_date`, `account_key`, `portal`, `user_id`, `username`, `name`, `role`, `class_name`, `last_menu_label`, `first_login_at`, `last_seen_at`, `last_accounted_at`, `active_seconds`, `login_count`, `last_session_id`) VALUES ('cef01171e74eb21d48007967d1faf9edf45d5e74', '2026-12-17', 'staff::usr-4::sekretaris kelas::sekretaris::', 'staff', 'usr-4', 'sekretaris', 'Sekretaris Kelas', 'sekretaris', '', 'Dashboard', 1797502309, 1797502315, 1797502315, 6, 1, 'sid-8a237114-c14d-4253-aaf0-80c3dd5685e2');
INSERT INTO `presence_daily_history` (`id`, `history_date`, `account_key`, `portal`, `user_id`, `username`, `name`, `role`, `class_name`, `last_menu_label`, `first_login_at`, `last_seen_at`, `last_accounted_at`, `active_seconds`, `login_count`, `last_session_id`) VALUES ('1a00292522fd44c533cd639d9f540ad85652c49b', '2026-12-18', 'staff::usr-1::administrator sistem::admin::', 'staff', 'usr-1', 'admin', 'Administrator Sistem', 'admin', '', 'Rekap Nilai', 1797567837, 1797587552, 1797587552, 247, 2, 'sid-1402d1b9-601d-46af-975a-d59066bb0031');

SET FOREIGN_KEY_CHECKS = 1;
COMMIT;
