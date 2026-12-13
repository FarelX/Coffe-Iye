-- Recovered & reconstructed schema + original data for db_coffe_iye
CREATE DATABASE IF NOT EXISTS `db_coffe_iye` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `db_coffe_iye`;

CREATE TABLE IF NOT EXISTS `kategori_menu` (
  `id_kategori` INT NOT NULL AUTO_INCREMENT,
  `nama_kategori` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id_kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `users` (
  `id_user` INT NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('Admin','Barista','Kasir') NOT NULL DEFAULT 'Kasir',
  `nama_lengkap` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `bahan_baku` (
  `id_bahan` INT NOT NULL AUTO_INCREMENT,
  `nama_bahan` VARCHAR(100) NOT NULL,
  `stok_bahan` FLOAT NOT NULL DEFAULT 0,
  `satuan` VARCHAR(30) NOT NULL DEFAULT 'gram',
  PRIMARY KEY (`id_bahan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `menu` (
  `id_menu` INT NOT NULL AUTO_INCREMENT,
  `id_kategori` INT NOT NULL,
  `nama_menu` VARCHAR(120) NOT NULL,
  `deskripsi` TEXT NULL,
  `harga` INT NOT NULL DEFAULT 0,
  `stok` INT NOT NULL DEFAULT 100,
  `gambar` VARCHAR(255) NULL DEFAULT NULL,
  `status_ketersediaan` ENUM('Tersedia','Habis') NOT NULL DEFAULT 'Tersedia',
  PRIMARY KEY (`id_menu`),
  KEY `idx_menu_kategori` (`id_kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `resep` (
  `id_resep` INT NOT NULL AUTO_INCREMENT,
  `id_menu` INT NOT NULL,
  `id_bahan` INT NOT NULL,
  `jumlah_pakai` FLOAT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_resep`),
  KEY `idx_resep_menu` (`id_menu`),
  KEY `idx_resep_bahan` (`id_bahan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `meja` (
  `id_meja` INT NOT NULL AUTO_INCREMENT,
  `kode_meja` VARCHAR(30) NOT NULL UNIQUE,
  `nama_meja` VARCHAR(60) NOT NULL,
  `kapasitas` INT NOT NULL DEFAULT 4,
  `area` VARCHAR(60) NOT NULL DEFAULT 'Indoor',
  `status_meja` ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_meja`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `closing_kasir` (
  `id_closing` INT NOT NULL AUTO_INCREMENT,
  `tanggal` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `total_transaksi` INT NOT NULL DEFAULT 0,
  `total_porsi` INT NOT NULL DEFAULT 0,
  `total_omzet` BIGINT NOT NULL DEFAULT 0,
  `nama_kasir` VARCHAR(100) DEFAULT '',
  `shift_kasir` VARCHAR(60) DEFAULT '',
  PRIMARY KEY (`id_closing`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `pesanan` (
  `id_pesanan` INT NOT NULL AUTO_INCREMENT,
  `id_meja` INT NULL DEFAULT 0,
  `nama_pelanggan` VARCHAR(120) DEFAULT '',
  `nama_pemesan` VARCHAR(120) DEFAULT '',
  `no_meja` VARCHAR(150) NOT NULL DEFAULT '',
  `id_menu` VARCHAR(255) NOT NULL,
  `qty` INT NOT NULL DEFAULT 1,
  `total_harga` BIGINT NOT NULL DEFAULT 0,
  `status_closing` ENUM('open','closed','archived') NOT NULL DEFAULT 'open',
  `id_closing` INT DEFAULT 0,
  `status_barista` VARCHAR(30) DEFAULT 'menunggu',
  `nama_kasir` VARCHAR(100) DEFAULT '',
  `shift_kasir` VARCHAR(60) DEFAULT '',
  `waktu_pesan` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pesanan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `shift_aktif` (
  `id` INT NOT NULL,
  `shift_nama` VARCHAR(60) NOT NULL DEFAULT 'Shift 1 (Pagi)',
  `nama_kasir` VARCHAR(100) NOT NULL DEFAULT 'Kasir Pagi',
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Recovered original data
INSERT IGNORE INTO `kategori_menu` (`id_kategori`, `nama_kategori`) VALUES (1, 'Minuman');
INSERT IGNORE INTO `kategori_menu` (`id_kategori`, `nama_kategori`) VALUES (2, 'Makanan');
INSERT IGNORE INTO `users` (`id_user`, `username`, `password`, `role`, `nama_lengkap`) VALUES (1, 'admin', 'admin123', 'Admin', 'Admin Kopi Iye');
INSERT IGNORE INTO `users` (`id_user`, `username`, `password`, `role`, `nama_lengkap`) VALUES (2, 'farel', 'farel123', 'Kasir', 'Farel');
INSERT IGNORE INTO `bahan_baku` (`id_bahan`, `nama_bahan`, `stok_bahan`, `satuan`) VALUES (7, 'Gula Aren', 890.0, 'gram');
INSERT IGNORE INTO `bahan_baku` (`id_bahan`, `nama_bahan`, `stok_bahan`, `satuan`) VALUES (8, 'SKM (Susu Kental Manis)', 1000.0, 'gram');
INSERT IGNORE INTO `bahan_baku` (`id_bahan`, `nama_bahan`, `stok_bahan`, `satuan`) VALUES (9, 'Ekstrak Kopi Espresso', 1450.0, 'ml');
INSERT IGNORE INTO `bahan_baku` (`id_bahan`, `nama_bahan`, `stok_bahan`, `satuan`) VALUES (10, 'Susu Full Cream', 760.0, 'ml');
INSERT IGNORE INTO `bahan_baku` (`id_bahan`, `nama_bahan`, `stok_bahan`, `satuan`) VALUES (11, 'taro', 975.0, 'gram');
INSERT IGNORE INTO `bahan_baku` (`id_bahan`, `nama_bahan`, `stok_bahan`, `satuan`) VALUES (12, 'Coklat', 325.0, 'gram');
INSERT IGNORE INTO `bahan_baku` (`id_bahan`, `nama_bahan`, `stok_bahan`, `satuan`) VALUES (13, 'Redvelvet', 1000.0, 'gram');
INSERT IGNORE INTO `bahan_baku` (`id_bahan`, `nama_bahan`, `stok_bahan`, `satuan`) VALUES (14, 'Matcha', 975.0, 'gram');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (2, 1, 'Kopi Susu', 'Ice', 13000, 99, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (3, 2, 'Burger', '', 10000, 95, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (4, 2, 'Pizza', '', 15000, 98, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (5, 1, 'Taro', 'Hot/Ice', 13000, 100, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (9, 2, 'Tahu Cabe garam', '', 10000, 100, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (10, 1, 'Matcha', 'Ice / Hot', 13000, 99, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (11, 1, 'Redvelvet', 'Ice / Hot', 13000, 100, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (12, 2, 'Risol Mayo', '', 4000, 100, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (13, 2, 'Kentang Sosis ', '', 10000, 90, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (14, 1, 'Coklat', 'Ice / Hot', 13000, 96, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (15, 2, 'Mac N''cheese', '', 15000, 100, NULL, 'Tersedia');
INSERT IGNORE INTO `menu` (`id_menu`, `id_kategori`, `nama_menu`, `deskripsi`, `harga`, `stok`, `gambar`, `status_ketersediaan`) VALUES (16, 2, 'Steak Ayam', '', 20000, 100, NULL, 'Tersedia');
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (6, 2, 7, 10.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (9, 2, 8, 25.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (12, 2, 9, 50.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (15, 2, 10, 80.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (17, 5, 11, 25.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (18, 14, 12, 25.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (19, 14, 8, 25.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (20, 14, 10, 80.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (21, 11, 13, 25.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (22, 11, 8, 25.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (23, 11, 10, 80.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (24, 10, 14, 25.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (25, 10, 8, 25.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (26, 10, 10, 80.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (27, 5, 8, 25.0);
INSERT IGNORE INTO `resep` (`id_resep`, `id_menu`, `id_bahan`, `jumlah_pakai`) VALUES (28, 5, 10, 80.0);
INSERT IGNORE INTO `meja` (`id_meja`, `kode_meja`, `nama_meja`, `kapasitas`, `area`, `status_meja`) VALUES (1, 'MEJA-01', 'Meja 01', 2, 'Indoor', 'aktif');
INSERT IGNORE INTO `meja` (`id_meja`, `kode_meja`, `nama_meja`, `kapasitas`, `area`, `status_meja`) VALUES (2, 'MEJA-02', 'Meja 02', 4, 'Indoor', 'aktif');
INSERT IGNORE INTO `meja` (`id_meja`, `kode_meja`, `nama_meja`, `kapasitas`, `area`, `status_meja`) VALUES (3, 'MEJA-03', 'Meja 03', 4, 'Indoor', 'aktif');
INSERT IGNORE INTO `meja` (`id_meja`, `kode_meja`, `nama_meja`, `kapasitas`, `area`, `status_meja`) VALUES (4, 'MEJA-04', 'Meja 04', 4, 'Outdoor', 'aktif');
INSERT IGNORE INTO `meja` (`id_meja`, `kode_meja`, `nama_meja`, `kapasitas`, `area`, `status_meja`) VALUES (5, 'MEJA-05', 'Meja 05', 6, 'Outdoor', 'aktif');
INSERT IGNORE INTO `shift_aktif` (`id`, `shift_nama`, `nama_kasir`, `updated_at`) VALUES (1, 'Shift 1 (08:00 - 16:00)', 'Admin Kopi Iye', NOW());
