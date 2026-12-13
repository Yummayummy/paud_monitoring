-- --------------------------------------------------------
-- Host:                         127.0.0.1
-- Versi server:                 8.4.3 - MySQL Community Server - GPL
-- OS Server:                    Win64
-- HeidiSQL Versi:               12.8.0.6908
-- --------------------------------------------------------

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;


-- Membuang struktur basisdata untuk paud_monitoring
CREATE DATABASE IF NOT EXISTS `paud_monitoring` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci */ /*!80016 DEFAULT ENCRYPTION='N' */;
USE `paud_monitoring`;

-- membuang struktur untuk table paud_monitoring.absensi
CREATE TABLE IF NOT EXISTS `absensi` (
  `id_absensi` int NOT NULL AUTO_INCREMENT,
  `id_siswa` int DEFAULT NULL,
  `tanggal` date DEFAULT NULL,
  `status_kehadiran` enum('hadir','izin','sakit','alpha') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `keterangan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  PRIMARY KEY (`id_absensi`),
  KEY `id_siswa` (`id_siswa`),
  CONSTRAINT `absensi_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.absensi: ~0 rows (lebih kurang)
INSERT INTO `absensi` (`id_absensi`, `id_siswa`, `tanggal`, `status_kehadiran`, `keterangan`) VALUES
	(1, 1, '2026-11-23', 'hadir', '');

-- membuang struktur untuk table paud_monitoring.admin
CREATE TABLE IF NOT EXISTS `admin` (
  `id_admin` int NOT NULL AUTO_INCREMENT,
  `id_user` int DEFAULT NULL,
  `nama_admin` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id_admin`),
  KEY `id_user` (`id_user`),
  CONSTRAINT `admin_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.admin: ~0 rows (lebih kurang)
INSERT INTO `admin` (`id_admin`, `id_user`, `nama_admin`) VALUES
	(1, 1, 'Administrator PAUD');

-- membuang struktur untuk table paud_monitoring.guru
CREATE TABLE IF NOT EXISTS `guru` (
  `id_guru` int NOT NULL AUTO_INCREMENT,
  `id_user` int DEFAULT NULL,
  `nama_guru` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `nip` char(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `jabatan` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `alamat` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `no_hp` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `pendidikan_terakhir` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` enum('aktif','non-aktif') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id_guru`),
  KEY `id_user` (`id_user`),
  CONSTRAINT `guru_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.guru: ~0 rows (lebih kurang)
INSERT INTO `guru` (`id_guru`, `id_user`, `nama_guru`, `nip`, `jabatan`, `alamat`, `no_hp`, `pendidikan_terakhir`, `status`) VALUES
	(3, 2, 'parjo sudyatmoko', '112334124241', 'Guru Kelas', NULL, '089976531123', NULL, 'aktif');

-- membuang struktur untuk table paud_monitoring.jurnal_harian
CREATE TABLE IF NOT EXISTS `jurnal_harian` (
  `id_jurnal` int NOT NULL AUTO_INCREMENT,
  `id_siswa` int DEFAULT NULL,
  `tanggal` date DEFAULT NULL,
  `kegiatan_belajar` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `jam_tidur` time DEFAULT NULL,
  `jam_bangun` time DEFAULT NULL,
  `ibadah` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `catatan_ortu` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `status` enum('draft','terkirim') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'draft',
  `status_puasa` enum('berpuasa','belajar_berpuasa','tidak_berpuasa') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `baca_quran` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `catatan_ramadan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  PRIMARY KEY (`id_jurnal`),
  KEY `id_siswa` (`id_siswa`),
  CONSTRAINT `jurnal_harian_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.jurnal_harian: ~0 rows (lebih kurang)
INSERT INTO `jurnal_harian` (`id_jurnal`, `id_siswa`, `tanggal`, `kegiatan_belajar`, `jam_tidur`, `jam_bangun`, `ibadah`, `catatan_ortu`, `status`, `status_puasa`, `baca_quran`, `catatan_ramadan`) VALUES
	(4, 1, '2026-11-23', 'asd asd asda sd as', '09:57:00', '15:58:00', 'Subuh, Dzuhur, Ashar, Maghrib, Isya', 'asdasdqwdq wq q', 'terkirim', 'berpuasa', 'asdas das dasd', 'asd asd asd asdasd asd asd asd');

-- membuang struktur untuk table paud_monitoring.kegiatan_foto
CREATE TABLE IF NOT EXISTS `kegiatan_foto` (
  `id_foto` int NOT NULL AUTO_INCREMENT,
  `id_kegiatan` int NOT NULL,
  `nama_file` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id_foto`),
  KEY `idx_kegiatan_foto` (`id_kegiatan`),
  CONSTRAINT `fk_kegiatan_foto_kegiatan` FOREIGN KEY (`id_kegiatan`) REFERENCES `kegiatan_pembelajaran` (`id_kegiatan`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.kegiatan_foto: ~0 rows (lebih kurang)
INSERT INTO `kegiatan_foto` (`id_foto`, `id_kegiatan`, `nama_file`) VALUES
	(1, 3, 'kgt_3_d88cac4da5be.jpg');

-- membuang struktur untuk table paud_monitoring.kegiatan_pembelajaran
CREATE TABLE IF NOT EXISTS `kegiatan_pembelajaran` (
  `id_kegiatan` int NOT NULL AUTO_INCREMENT,
  `id_guru` int DEFAULT NULL,
  `tanggal` date DEFAULT NULL,
  `tema` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `deskripsi` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `foto` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id_kegiatan`),
  KEY `id_guru` (`id_guru`),
  CONSTRAINT `kegiatan_pembelajaran_ibfk_1` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.kegiatan_pembelajaran: ~0 rows (lebih kurang)
INSERT INTO `kegiatan_pembelajaran` (`id_kegiatan`, `id_guru`, `tanggal`, `tema`, `deskripsi`, `foto`) VALUES
	(3, 3, '2026-11-24', 'BEGADANG', 'hahahahyuuhk', 'kgt_3_d88cac4da5be.jpg');

-- membuang struktur untuk table paud_monitoring.laporan_perkembangan
CREATE TABLE IF NOT EXISTS `laporan_perkembangan` (
  `id_laporan` int NOT NULL AUTO_INCREMENT,
  `id_siswa` int DEFAULT NULL,
  `semester` enum('Semester 1','Semester 2') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bulan` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `berat_badan` decimal(5,2) DEFAULT NULL,
  `tinggi_badan` decimal(5,2) DEFAULT NULL,
  `aspek_perkembangan` enum('kognitif','motorik','agama','sosial emosional') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `capaian` enum('BSB','BSH','MB','BB') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `catatan_guru` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `evaluasi_semester` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  PRIMARY KEY (`id_laporan`),
  KEY `id_siswa` (`id_siswa`),
  CONSTRAINT `laporan_perkembangan_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.laporan_perkembangan: ~4 rows (lebih kurang)
INSERT INTO `laporan_perkembangan` (`id_laporan`, `id_siswa`, `semester`, `bulan`, `berat_badan`, `tinggi_badan`, `aspek_perkembangan`, `capaian`, `catatan_guru`) VALUES
	(4, 1, 'Semester 2', '2026-11-01', 34.00, 100.00, 'kognitif', 'BSB', ''),
	(5, 1, 'Semester 2', '2026-11-01', 34.00, 100.00, 'motorik', 'BSH', ''),
	(6, 1, 'Semester 2', '2026-11-01', 34.00, 100.00, 'sosial emosional', 'BSB', ''),
	(7, 1, 'Semester 2', '2026-11-01', 34.00, 100.00, 'agama', 'BSB', '');

-- membuang struktur untuk table paud_monitoring.laporan_semester_foto
CREATE TABLE IF NOT EXISTS `laporan_semester_foto` (
  `id_foto` int NOT NULL AUTO_INCREMENT,
  `id_siswa` int NOT NULL,
  `semester` enum('Semester 1','Semester 2') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tahun` int NOT NULL,
  `aspek_perkembangan` enum('kognitif','motorik','agama','sosial emosional') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `nama_file` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_foto`),
  KEY `idx_lsf_siswa_periode` (`id_siswa`,`semester`,`tahun`,`aspek_perkembangan`),
  CONSTRAINT `fk_lsf_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- membuang struktur untuk table paud_monitoring.log_reminder_whatsapp
CREATE TABLE IF NOT EXISTS `log_reminder_whatsapp` (
  `id_log` int NOT NULL AUTO_INCREMENT,
  `id_ortu` int NOT NULL,
  `tanggal` date NOT NULL,
  `status` enum('pending','terkirim','gagal') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pending',
  `pesan_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `waktu_kirim` datetime DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_log`),
  UNIQUE KEY `unique_reminder_ortu_tanggal` (`id_ortu`,`tanggal`),
  CONSTRAINT `fk_reminder_ortu` FOREIGN KEY (`id_ortu`) REFERENCES `orang_tua` (`id_ortu`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.log_reminder_whatsapp: ~7 rows (lebih kurang)
INSERT INTO `log_reminder_whatsapp` (`id_log`, `id_ortu`, `tanggal`, `status`, `pesan_error`, `waktu_kirim`, `dibuat_pada`) VALUES
	(1, 1, '2026-11-24', 'terkirim', NULL, '2026-11-24 23:41:34', '2026-11-24 16:41:31'),
	(2, 2, '2026-11-24', 'terkirim', NULL, '2026-11-24 23:41:36', '2026-11-24 16:41:34'),
	(7, 1, '2026-11-27', 'gagal', 'Koneksi Fonnte gagal: Connection timed out after 15013 milliseconds', NULL, '2026-11-26 23:30:02'),
	(8, 2, '2026-11-27', 'gagal', 'Koneksi Fonnte gagal: Connection timed out after 15018 milliseconds', NULL, '2026-11-26 23:30:17'),
	(9, 1, '2026-12-06', 'terkirim', NULL, '2026-12-06 06:30:04', '2026-12-05 23:30:02'),
	(10, 2, '2026-12-06', 'terkirim', NULL, '2026-12-06 06:30:06', '2026-12-05 23:30:05'),
	(11, 3, '2026-12-06', 'terkirim', NULL, '2026-12-06 06:30:08', '2026-12-05 23:30:07');

-- membuang struktur untuk table paud_monitoring.log_uji_whatsapp
CREATE TABLE IF NOT EXISTS `log_uji_whatsapp` (
  `id` int NOT NULL AUTO_INCREMENT,
  `id_ortu` int NOT NULL,
  `nomor_tujuan` varchar(20) NOT NULL,
  `status` enum('pending','terkirim','gagal') NOT NULL DEFAULT 'pending',
  `pesan_error` text,
  `waktu_kirim` datetime DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_log_uji_ortu` (`id_ortu`),
  CONSTRAINT `fk_log_uji_ortu` FOREIGN KEY (`id_ortu`) REFERENCES `orang_tua` (`id_ortu`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Membuang data untuk tabel paud_monitoring.log_uji_whatsapp: ~1 rows (lebih kurang)
INSERT INTO `log_uji_whatsapp` (`id`, `id_ortu`, `nomor_tujuan`, `status`, `pesan_error`, `waktu_kirim`, `dibuat_pada`) VALUES
	(1, 2, '6281215860570', 'terkirim', NULL, '2026-12-03 23:30:40', '2026-12-03 16:30:37');

-- membuang struktur untuk table paud_monitoring.orang_tua
CREATE TABLE IF NOT EXISTS `orang_tua` (
  `id_ortu` int NOT NULL AUTO_INCREMENT,
  `id_user` int DEFAULT NULL,
  `nama_ortu` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `nik` char(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `pekerjaan` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `alamat` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `no_hp` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id_ortu`),
  KEY `id_user` (`id_user`),
  CONSTRAINT `orang_tua_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.orang_tua: ~3 rows (lebih kurang)
INSERT INTO `orang_tua` (`id_ortu`, `id_user`, `nama_ortu`, `nik`, `pekerjaan`, `alamat`, `no_hp`) VALUES
	(1, 3, 'Budi Santoso', '', 'Karyawan', 'Jl. Mawar No 102', '081298765432'),
	(2, 3, 'paimon', '3307092811980003', 'Karyawan', 'Jl. Mawar No 102', '081215860570'),
	(3, 6, 'Lina Nurhaliza', '1122334412321433', 'Karyawan MBG', 'Mendolo RT02/RW03, Bumireso, Wonosobo, Jawa Tengah, Indonesia', '0876543112098');

-- membuang struktur untuk table paud_monitoring.parenting
CREATE TABLE IF NOT EXISTS `parenting` (
  `id_parenting` int NOT NULL AUTO_INCREMENT,
  `judul` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `deskripsi` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `nama_penulis` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `kategori` enum('Pendidikan','Psikologi','Kesehatan','Aktivitas','Teknologi') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `sumber_link` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tanggal_post` date DEFAULT NULL,
  `foto` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` enum('draft','published','archived') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id_parenting`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.parenting: ~0 rows (lebih kurang)

-- membuang struktur untuk table paud_monitoring.pengaturan_fitur
CREATE TABLE IF NOT EXISTS `pengaturan_fitur` (
  `id_pengaturan` int NOT NULL AUTO_INCREMENT,
  `nama_fitur` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `status_aktif` tinyint(1) NOT NULL DEFAULT '0',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pengaturan`),
  UNIQUE KEY `nama_fitur` (`nama_fitur`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.pengaturan_fitur: ~0 rows (lebih kurang)
INSERT INTO `pengaturan_fitur` (`id_pengaturan`, `nama_fitur`, `status_aktif`, `updated_at`) VALUES
	(1, 'ramadan', 1, '2026-11-22 17:39:30');

-- membuang struktur untuk table paud_monitoring.pengaturan_whatsapp
CREATE TABLE IF NOT EXISTS `pengaturan_whatsapp` (
  `id` int NOT NULL AUTO_INCREMENT,
  `jam_kirim` time NOT NULL DEFAULT '06:30:00',
  `status_aktif` tinyint(1) NOT NULL DEFAULT '0',
  `tanggal_terakhir_dijalankan` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Membuang data untuk tabel paud_monitoring.pengaturan_whatsapp: ~1 rows (lebih kurang)
INSERT INTO `pengaturan_whatsapp` (`id`, `jam_kirim`, `status_aktif`, `tanggal_terakhir_dijalankan`, `created_at`, `updated_at`) VALUES
	(1, '06:30:00', 1, '2026-12-06', '2026-12-03 15:48:51', '2026-12-05 23:30:08');

-- membuang struktur untuk table paud_monitoring.siswa
CREATE TABLE IF NOT EXISTS `siswa` (
  `id_siswa` int NOT NULL AUTO_INCREMENT,
  `id_ortu` int DEFAULT NULL,
  `nama_siswa` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `nis` char(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tempat_lahir` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tanggal_lahir` date DEFAULT NULL,
  `jenis_kelamin` enum('Laki-laki','Perempuan') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id_siswa`),
  UNIQUE KEY `uk_siswa_nis` (`nis`),
  KEY `id_ortu` (`id_ortu`),
  CONSTRAINT `siswa_ibfk_1` FOREIGN KEY (`id_ortu`) REFERENCES `orang_tua` (`id_ortu`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.siswa: ~3 rows (lebih kurang)
INSERT INTO `siswa` (`id_siswa`, `id_ortu`, `nama_siswa`, `nis`, `tempat_lahir`, `tanggal_lahir`, `jenis_kelamin`) VALUES
	(1, 1, 'paimo sujiantio', '22143', 'wonosobo', '2026-11-22', 'Laki-laki'),
	(2, 2, 'listiyanti', '123344', 'wonosobo', '2026-11-23', 'Perempuan'),
	(3, 3, 'karman sudjati', '22156', 'Wonosobo', '2026-11-29', 'Laki-laki');

-- membuang struktur untuk table paud_monitoring.users
CREATE TABLE IF NOT EXISTS `users` (
  `id_user` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `role` enum('admin','guru','orang_tua') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id_user`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Membuang data untuk tabel paud_monitoring.users: ~4 rows (lebih kurang)
INSERT INTO `users` (`id_user`, `username`, `email`, `password`, `role`) VALUES
	(1, 'admin', 'admin@paud.com', '$2y$10$MfLMBliGj8TKPVCZ6Be5fuf//hp4g2aFOaSCDOUVHCwWrcPy9Gfde', 'admin'),
	(2, 'guru1', 'guru@paud.com', '$2y$10$Cso9m9OcSyXIbLX09QZAjOqbwpRafb4Z1UisWqu8jt/iaZi5lBXVa', 'guru'),
	(3, 'ortu1', 'ortu@paud.com', '$2y$10$6opv8axrUAf.xY12wB2g/eTTPfwiVYh8eqzz/49m8sSfl7I/4mrL6', 'orang_tua'),
	(6, 'ortu2', 'ortu2@app.com', '$2y$10$aSw.L.uf9ILNNeGGK.6WQ.84GsvAJUfuD/muzSXvhwvqeqLeQTKP6', 'orang_tua');

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;
