-- --------------------------------------------------------
-- Host:                         127.0.0.1
-- Server version:               8.0.30 - MySQL Community Server - GPL
-- Server OS:                    Win64
-- HeidiSQL Version:             12.10.0.7000
-- --------------------------------------------------------

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;


-- Dumping database structure for presensi_resto
CREATE DATABASE IF NOT EXISTS `presensi_resto` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci */ /*!80016 DEFAULT ENCRYPTION='N' */;
USE `presensi_resto`;

-- Dumping structure for table presensi_resto.hari_libur
CREATE TABLE IF NOT EXISTS `hari_libur` (
  `id_libur` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `daftar_hari_mingguan` json DEFAULT NULL COMMENT 'Daftar slug hari (senin..minggu) saat pola_libur = hari_mingguan',
  `tipe_akhir_berulang` enum('pilih_tanggal','tidak_ditentukan') COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Cara batas akhir hari libur berulang ditentukan, hanya dipakai jika pola_libur = hari_mingguan',
  `jenis_libur` enum('Nasional','Operasional','Khusus','Rutin','Lainnya') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Lainnya',
  `id_karyawan` bigint unsigned DEFAULT NULL,
  `pola_libur` enum('tanggal_tertentu','hari_mingguan') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'tanggal_tertentu',
  `keterangan` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id_libur`),
  KEY `hari_libur_id_karyawan_foreign` (`id_karyawan`),
  KEY `idx_hari_libur_tanggal` (`tanggal_mulai`,`tanggal_selesai`),
  CONSTRAINT `hari_libur_id_karyawan_foreign` FOREIGN KEY (`id_karyawan`) REFERENCES `karyawan` (`id_karyawan`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table presensi_resto.izin
CREATE TABLE IF NOT EXISTS `izin` (
  `id_izin` bigint unsigned NOT NULL AUTO_INCREMENT,
  `id_karyawan` bigint unsigned NOT NULL,
  `id_shift` bigint unsigned DEFAULT NULL,
  `jenis` enum('Izin','Sakit','Cuti','Lembur') COLLATE utf8mb4_unicode_ci NOT NULL,
  `durasi` enum('Hari','Jam') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Hari' COMMENT 'Hari = sehari penuh (default, berlaku juga untuk Cuti/Lembur). Jam = beberapa jam pada tanggal_mulai, hanya untuk Izin/Sakit.',
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date NOT NULL,
  `jam_mulai` time DEFAULT NULL COMMENT 'Jam mulai untuk Izin/Sakit durasi Jam, atau override jam mulai lembur untuk Lembur; NULL untuk durasi Hari / memakai aturan rentang lembur shift',
  `jam_selesai` time DEFAULT NULL COMMENT 'Jam selesai untuk Izin/Sakit durasi Jam, atau override jam selesai lembur untuk Lembur; NULL untuk durasi Hari / memakai aturan rentang lembur shift. Boleh melewati tengah malam untuk Lembur.',
  `alasan` text COLLATE utf8mb4_unicode_ci,
  `bukti` text COLLATE utf8mb4_unicode_ci,
  `bukti_nama_file` text COLLATE utf8mb4_unicode_ci,
  `status` enum('Menunggu','Disetujui','Ditolak') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Menunggu',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `diputuskan_oleh` bigint unsigned DEFAULT NULL,
  `diputuskan_pada` datetime DEFAULT NULL,
  `bukti_diarsipkan_pada` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id_izin`),
  KEY `izin_id_shift_foreign` (`id_shift`),
  KEY `idx_izin_karyawan_status_tanggal` (`id_karyawan`,`status`,`tanggal_mulai`),
  CONSTRAINT `izin_id_karyawan_foreign` FOREIGN KEY (`id_karyawan`) REFERENCES `karyawan` (`id_karyawan`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `izin_id_shift_foreign` FOREIGN KEY (`id_shift`) REFERENCES `shift` (`id_shift`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table presensi_resto.jabatan
CREATE TABLE IF NOT EXISTS `jabatan` (
  `id_jabatan` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nama_jabatan` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('aktif','nonaktif') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_jabatan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table presensi_resto.karyawan
CREATE TABLE IF NOT EXISTS `karyawan` (
  `id_karyawan` bigint unsigned NOT NULL AUTO_INCREMENT,
  `id_user` bigint unsigned NOT NULL,
  `id_jabatan` bigint unsigned NOT NULL,
  `id_shift` bigint unsigned NOT NULL,
  `no_hp` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `alamat` text COLLATE utf8mb4_unicode_ci,
  `foto_wajah` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `face_descriptor` text COLLATE utf8mb4_unicode_ci,
  `tanggal_masuk` date NOT NULL,
  `izin_galeri_aktif` tinyint(1) NOT NULL DEFAULT '0',
  `izin_galeri_berlaku_sampai` date DEFAULT NULL,
  `izin_galeri_diberikan_oleh` bigint unsigned DEFAULT NULL,
  `izin_galeri_diberikan_pada` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_karyawan`),
  UNIQUE KEY `uq_karyawan_id_user` (`id_user`),
  KEY `karyawan_id_jabatan_foreign` (`id_jabatan`),
  KEY `karyawan_id_shift_foreign` (`id_shift`),
  CONSTRAINT `karyawan_id_jabatan_foreign` FOREIGN KEY (`id_jabatan`) REFERENCES `jabatan` (`id_jabatan`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `karyawan_id_shift_foreign` FOREIGN KEY (`id_shift`) REFERENCES `shift` (`id_shift`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `karyawan_id_user_foreign` FOREIGN KEY (`id_user`) REFERENCES `user` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table presensi_resto.migrations
CREATE TABLE IF NOT EXISTS `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table presensi_resto.pengaturan
CREATE TABLE IF NOT EXISTS `pengaturan` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `gunakan_foto_selfie` tinyint(1) NOT NULL DEFAULT '1',
  `gunakan_radius_lokasi` tinyint(1) NOT NULL DEFAULT '1',
  `latitude` decimal(10,6) DEFAULT NULL,
  `longitude` decimal(10,6) DEFAULT NULL,
  `radius_nilai` decimal(8,2) NOT NULL DEFAULT '1.00',
  `radius_satuan` enum('Meter','Kilometer') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Kilometer',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table presensi_resto.presensi
CREATE TABLE IF NOT EXISTS `presensi` (
  `id_presensi` bigint unsigned NOT NULL AUTO_INCREMENT,
  `id_karyawan` bigint unsigned NOT NULL,
  `id_shift` bigint unsigned NOT NULL,
  `tanggal` date NOT NULL COMMENT 'Tanggal acuan mulai shift, bukan tanggal pulang',
  `jam_masuk` datetime DEFAULT NULL,
  `foto_masuk` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sumber_foto_masuk` enum('kamera','galeri') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phash_foto_masuk` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `foto_masuk_mirip_sebelumnya` tinyint(1) NOT NULL DEFAULT '0',
  `latitude_masuk` decimal(10,6) DEFAULT NULL,
  `longitude_masuk` decimal(10,6) DEFAULT NULL,
  `jam_pulang` datetime DEFAULT NULL,
  `foto_pulang` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sumber_foto_pulang` enum('kamera','galeri') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phash_foto_pulang` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `foto_pulang_mirip_sebelumnya` tinyint(1) NOT NULL DEFAULT '0',
  `latitude_pulang` decimal(10,6) DEFAULT NULL,
  `longitude_pulang` decimal(10,6) DEFAULT NULL,
  `menit_terlambat` int unsigned NOT NULL DEFAULT '0',
  `jadwal_masuk` datetime DEFAULT NULL COMMENT 'Snapshot target jam masuk shift pada saat presensi masuk terjadi',
  `jadwal_pulang` datetime DEFAULT NULL COMMENT 'Snapshot target jam pulang shift pada saat presensi masuk terjadi',
  `status` enum('Hadir','Terlambat','Izin','Sakit','Alpha','Cuti') COLLATE utf8mb4_unicode_ci NOT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `status_wajah_masuk` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `jarak_wajah_masuk` decimal(6,4) DEFAULT NULL,
  `status_wajah_pulang` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `jarak_wajah_pulang` decimal(6,4) DEFAULT NULL,
  `dikoreksi_oleh` bigint unsigned DEFAULT NULL,
  `dikoreksi_pada` datetime DEFAULT NULL,
  `status_liveness_masuk` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tantangan_liveness_masuk` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status_liveness_pulang` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tantangan_liveness_pulang` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `foto_masuk_diarsipkan_pada` timestamp NULL DEFAULT NULL,
  `foto_pulang_diarsipkan_pada` timestamp NULL DEFAULT NULL,
  `sha256_foto_masuk` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sha256_foto_pulang` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id_presensi`),
  UNIQUE KEY `uq_presensi_harian` (`id_karyawan`,`tanggal`),
  KEY `presensi_id_shift_foreign` (`id_shift`),
  KEY `idx_presensi_tanggal` (`tanggal`),
  CONSTRAINT `presensi_id_karyawan_foreign` FOREIGN KEY (`id_karyawan`) REFERENCES `karyawan` (`id_karyawan`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `presensi_id_shift_foreign` FOREIGN KEY (`id_shift`) REFERENCES `shift` (`id_shift`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table presensi_resto.shift
CREATE TABLE IF NOT EXISTS `shift` (
  `id_shift` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nama_shift` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `jam_masuk` time NOT NULL,
  `jam_pulang` time NOT NULL,
  `buffer_awal` int unsigned DEFAULT '120' COMMENT 'Menit sebelum jam_masuk, tombol presensi masuk mulai muncul',
  `buffer_akhir` int unsigned DEFAULT '60' COMMENT 'Menit sebelum jam_pulang, tombol presensi pulang mulai muncul',
  `toleransi` int unsigned DEFAULT '15' COMMENT 'Menit setelah jam_masuk, batas status masih Hadir (0/kosong = keterlambatan tidak dicek)',
  `status` enum('aktif','nonaktif') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_shift`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table presensi_resto.user
CREATE TABLE IF NOT EXISTS `user` (
  `id_user` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Disimpan dalam bentuk hash (bcrypt/argon2)',
  `role` enum('admin','karyawan') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'karyawan',
  `status` enum('aktif','nonaktif') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `user_username_unique` (`username`),
  UNIQUE KEY `user_email_unique` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;
