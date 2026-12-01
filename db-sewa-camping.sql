-- --------------------------------------------------------
-- Host:                         127.0.0.1
-- Server version:               8.4.3 - MySQL Community Server - GPL
-- Server OS:                    Win64
-- HeidiSQL Version:             12.8.0.6908
-- --------------------------------------------------------

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;


-- Dumping database structure for db_sewa_camping
CREATE DATABASE IF NOT EXISTS `db_sewa_camping` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci */ /*!80016 DEFAULT ENCRYPTION='N' */;
USE `db_sewa_camping`;

-- Dumping structure for table db_sewa_camping.barang
CREATE TABLE IF NOT EXISTS `barang` (
  `id_barang` int NOT NULL AUTO_INCREMENT,
  `id_kategori` int NOT NULL,
  `nama_barang` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `stok` int NOT NULL DEFAULT '0',
  `hrg_sewa_hari` decimal(10,2) NOT NULL,
  `kondisi` enum('baik','rusak','perawatan') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'baik',
  PRIMARY KEY (`id_barang`),
  KEY `fk_barang_kategori` (`id_kategori`),
  CONSTRAINT `fk_barang_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_harga` CHECK ((`hrg_sewa_hari` > 0)),
  CONSTRAINT `chk_stok` CHECK ((`stok` >= 0))
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.denda
CREATE TABLE IF NOT EXISTS `denda` (
  `id_denda` int NOT NULL AUTO_INCREMENT,
  `id_sewa` int NOT NULL,
  `hari_telat` int NOT NULL DEFAULT '0',
  `jumlah_denda` decimal(12,2) NOT NULL,
  `alasan` enum('telat','rusak','hilang') COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id_denda`),
  KEY `fk_denda_sewa` (`id_sewa`),
  CONSTRAINT `fk_denda_sewa` FOREIGN KEY (`id_sewa`) REFERENCES `penyewaan` (`id_sewa`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_hari_telat` CHECK ((`hari_telat` >= 0)),
  CONSTRAINT `chk_jml_denda` CHECK ((`jumlah_denda` >= 0))
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.detail_paket
CREATE TABLE IF NOT EXISTS `detail_paket` (
  `id_detail_paket` int NOT NULL AUTO_INCREMENT,
  `id_paket` int NOT NULL,
  `id_barang` int NOT NULL,
  `jumlah` int NOT NULL DEFAULT '1',
  PRIMARY KEY (`id_detail_paket`),
  KEY `fk_dpaket_paket` (`id_paket`),
  KEY `fk_dpaket_barang` (`id_barang`),
  CONSTRAINT `fk_dpaket_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_dpaket_paket` FOREIGN KEY (`id_paket`) REFERENCES `paket_sewa` (`id_paket`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_jumlah_paket` CHECK ((`jumlah` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.detail_sewa
CREATE TABLE IF NOT EXISTS `detail_sewa` (
  `id_detail` int NOT NULL AUTO_INCREMENT,
  `id_sewa` int NOT NULL,
  `id_barang` int NOT NULL,
  `jumlah` int NOT NULL,
  `harga_satuan` decimal(10,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  PRIMARY KEY (`id_detail`),
  KEY `fk_detail_sewa` (`id_sewa`),
  KEY `fk_detail_barang` (`id_barang`),
  CONSTRAINT `fk_detail_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_detail_sewa` FOREIGN KEY (`id_sewa`) REFERENCES `penyewaan` (`id_sewa`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_jumlah_sewa` CHECK ((`jumlah` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=44 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.kategori
CREATE TABLE IF NOT EXISTS `kategori` (
  `id_kategori` int NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id_kategori`),
  UNIQUE KEY `nama_kategori` (`nama_kategori`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.log_stok
CREATE TABLE IF NOT EXISTS `log_stok` (
  `id_log` int NOT NULL AUTO_INCREMENT,
  `id_barang` int NOT NULL,
  `stok_lama` int NOT NULL,
  `stok_baru` int NOT NULL,
  `waktu` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `keterangan` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id_log`),
  KEY `fk_log_barang` (`id_barang`),
  CONSTRAINT `fk_log_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.paket_sewa
CREATE TABLE IF NOT EXISTS `paket_sewa` (
  `id_paket` int NOT NULL AUTO_INCREMENT,
  `nama_paket` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `harga_paket` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id_paket`),
  CONSTRAINT `chk_harga_paket` CHECK ((`harga_paket` >= 0))
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.pelanggan
CREATE TABLE IF NOT EXISTS `pelanggan` (
  `id_pelanggan` int NOT NULL AUTO_INCREMENT,
  `nama_pelanggan` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `alamat` text COLLATE utf8mb4_general_ci,
  `no_tlp` varchar(15) COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id_pelanggan`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.pembayaran
CREATE TABLE IF NOT EXISTS `pembayaran` (
  `id_bayar` int NOT NULL AUTO_INCREMENT,
  `id_sewa` int NOT NULL,
  `tanggal` date NOT NULL,
  `jumlah` decimal(12,2) NOT NULL,
  `metode_pembayaran` enum('tunai','transfer','qris') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'tunai',
  PRIMARY KEY (`id_bayar`),
  KEY `fk_bayar_sewa` (`id_sewa`),
  CONSTRAINT `fk_bayar_sewa` FOREIGN KEY (`id_sewa`) REFERENCES `penyewaan` (`id_sewa`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_jumlah_bayar` CHECK ((`jumlah` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.penyewaan
CREATE TABLE IF NOT EXISTS `penyewaan` (
  `id_sewa` int NOT NULL AUTO_INCREMENT,
  `id_pelanggan` int NOT NULL,
  `id_petugas` int NOT NULL,
  `tgl_sewa` date NOT NULL,
  `tgl_balikin_rencana` date NOT NULL,
  `tgl_balikin_aktual` date DEFAULT NULL,
  `deposit` decimal(10,2) NOT NULL DEFAULT '0.00',
  `status` enum('berjalan','selesai','telat') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'berjalan',
  PRIMARY KEY (`id_sewa`),
  KEY `fk_sewa_pelanggan` (`id_pelanggan`),
  KEY `fk_sewa_petugas` (`id_petugas`),
  CONSTRAINT `fk_sewa_pelanggan` FOREIGN KEY (`id_pelanggan`) REFERENCES `pelanggan` (`id_pelanggan`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sewa_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `petugas` (`id_petugas`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_deposit` CHECK ((`deposit` >= 0)),
  CONSTRAINT `chk_tgl_rencana` CHECK ((`tgl_balikin_rencana` >= `tgl_sewa`))
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.perawatan_barang
CREATE TABLE IF NOT EXISTS `perawatan_barang` (
  `id_perawatan` int NOT NULL AUTO_INCREMENT,
  `id_barang` int NOT NULL,
  `tgl_servis` date NOT NULL,
  `keterangan` text COLLATE utf8mb4_general_ci,
  `biaya` decimal(10,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`id_perawatan`),
  KEY `fk_rawat_barang` (`id_barang`),
  CONSTRAINT `fk_rawat_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_biaya` CHECK ((`biaya` >= 0))
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

-- Dumping structure for table db_sewa_camping.petugas
CREATE TABLE IF NOT EXISTS `petugas` (
  `id_petugas` int NOT NULL AUTO_INCREMENT,
  `nama_petugas` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `role` enum('admin','kasir') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'kasir',
  PRIMARY KEY (`id_petugas`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data exporting was unselected.

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;
