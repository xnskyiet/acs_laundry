-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 02, 2026 at 06:39 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_acs_laundry`
--

-- --------------------------------------------------------

--
-- Table structure for table `absensi`
--

CREATE TABLE `absensi` (
  `id` int(11) NOT NULL,
  `id_karyawan` int(11) NOT NULL DEFAULT 1,
  `tanggal` date NOT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `jam_keluar` time DEFAULT NULL,
  `jam_masuk` time DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `absensi`
--

INSERT INTO `absensi` (`id`, `id_karyawan`, `tanggal`, `keterangan`, `foto`, `jam_keluar`, `jam_masuk`) VALUES
(105, 1, '2026-10-19', '', 'webcam_1792431844_179.png', NULL, '19:44:04'),
(106, 1, '2026-11-24', '', 'webcam_1795536150_881.png', NULL, '17:02:30'),
(108, 1, '2026-11-25', '', 'webcam_1795610761_164.png', NULL, '13:46:01'),
(110, 1, '2026-12-02', '', 'keluar_webcam_1796223697_809.png', '22:01:37', '22:01:20');

-- --------------------------------------------------------

--
-- Table structure for table `absensi_karyawan`
--

CREATE TABLE `absensi_karyawan` (
  `id` int(11) NOT NULL,
  `nama_karyawan` varchar(100) NOT NULL,
  `tanggal` date NOT NULL,
  `status` enum('Hadir','Izin','Sakit','Alpha') DEFAULT 'Hadir'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `crm_leads`
--

CREATE TABLE `crm_leads` (
  `id` int(11) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `kontak` varchar(50) NOT NULL,
  `status_lead` varchar(50) DEFAULT 'Prospek'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `detail_pesanan`
--

CREATE TABLE `detail_pesanan` (
  `id` int(11) NOT NULL,
  `pesanan_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `karyawan`
--

CREATE TABLE `karyawan` (
  `id_karyawan` int(11) NOT NULL,
  `nama_karyawan` varchar(100) NOT NULL,
  `posisi` varchar(50) DEFAULT 'Staf Operasional',
  `shift` varchar(50) DEFAULT 'Shift Pagi (08:00 - 16:00)',
  `gaji` decimal(12,2) DEFAULT 0.00,
  `telepon` varchar(20) DEFAULT NULL,
  `status` enum('Aktif','Non-Aktif') DEFAULT 'Aktif',
  `foto_karyawan` varchar(255) DEFAULT NULL,
  `foto_ktp` varchar(255) DEFAULT NULL,
  `no_ktp` varchar(30) DEFAULT NULL,
  `jenis_kelamin` varchar(20) DEFAULT NULL,
  `tanggal_masuk` date DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `catatan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `karyawan`
--

INSERT INTO `karyawan` (`id_karyawan`, `nama_karyawan`, `posisi`, `shift`, `gaji`, `telepon`, `status`, `foto_karyawan`, `foto_ktp`, `no_ktp`, `jenis_kelamin`, `tanggal_masuk`, `alamat`, `catatan`) VALUES
(1, 'FTRI', 'STAFF OPERASIONAL', 'Shift Pagi (08:00 - 16:00)', 3000000.00, '08774949393', 'Aktif', NULL, NULL, NULL, NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `keranjang`
--

CREATE TABLE `keranjang` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `keranjang`
--

INSERT INTO `keranjang` (`id`, `user_id`, `produk_id`, `jumlah`) VALUES
(2, 4, 2, 2),
(3, 4, 3, 1);

-- --------------------------------------------------------

--
-- Table structure for table `laporan_keuangan`
--

CREATE TABLE `laporan_keuangan` (
  `id` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `jenis` enum('Pemasukan','Pengeluaran') NOT NULL,
  `jumlah` decimal(12,2) NOT NULL,
  `keterangan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `laporan_transaksi`
--

CREATE TABLE `laporan_transaksi` (
  `id` int(11) NOT NULL,
  `pesanan_id` int(11) NOT NULL,
  `pendapatan` decimal(12,2) NOT NULL,
  `tanggal` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pelanggan`
--

CREATE TABLE `pelanggan` (
  `id_pelanggan` int(11) NOT NULL,
  `nama_pelanggan` varchar(150) NOT NULL,
  `email` varchar(100) NOT NULL,
  `telepon` varchar(20) NOT NULL,
  `alamat` text NOT NULL,
  `jenis_pesanan` varchar(255) DEFAULT NULL,
  `berat` decimal(10,2) DEFAULT NULL,
  `jumlah` decimal(10,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pelanggan`
--

INSERT INTO `pelanggan` (`id_pelanggan`, `nama_pelanggan`, `email`, `telepon`, `alamat`, `jenis_pesanan`, `berat`, `jumlah`) VALUES
(38, 'tania', 'tania1@gmail.com', '08337373737', 'jl. siliwangi', 'Cuci Karpet & Bed Cover (1 Pcs), Cuci Komplit Reguler (1 Pcs), Cuci & Treatment Sepatu (1 Pcs)', NULL, NULL),
(39, 'laura', 'lau@gmail.com', '087834453627', 'JL.BARU NO.13', 'Cuci Express 24 Jam (1 Pcs), Cuci & Treatment Sepatu (1 Pcs)', NULL, NULL),
(42, 'Disa', 'disa22@gmail.com', '08187535336', 'JL.BARAT 33', 'Cuci Komplit Reguler (2 Pcs)', 1.00, 2.00),
(43, 'fitris', 'fitris@gmail.com', '-', '-', 'Cuci Express 24 Jam (1 Pcs)', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `pengembalian`
--

CREATE TABLE `pengembalian` (
  `id` int(11) NOT NULL,
  `nama` varchar(100) DEFAULT NULL,
  `pesanan_id` int(11) NOT NULL,
  `alasan` text NOT NULL,
  `tanggal` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` varchar(50) DEFAULT 'Pending',
  `catatan_admin` text DEFAULT NULL,
  `bukti_foto` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pengembalian`
--

INSERT INTO `pengembalian` (`id`, `nama`, `pesanan_id`, `alasan`, `tanggal`, `status`, `catatan_admin`, `bukti_foto`) VALUES
(8, 'olaa', 2, 'KUSAM', '2026-10-19 12:18:29', 'Ditolak', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `pesanan`
--

CREATE TABLE `pesanan` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `nama_pelanggan` varchar(100) NOT NULL,
  `total_harga` decimal(10,2) NOT NULL,
  `status` varchar(50) DEFAULT 'Pending',
  `tanggal_pesan` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `produk`
--

CREATE TABLE `produk` (
  `id` int(11) NOT NULL,
  `nama_produk` varchar(150) NOT NULL,
  `kategori` varchar(50) DEFAULT 'Reguler',
  `deskripsi` text DEFAULT NULL,
  `harga` decimal(10,2) NOT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `produk`
--

INSERT INTO `produk` (`id`, `nama_produk`, `kategori`, `deskripsi`, `harga`, `foto`, `created_at`) VALUES
(1, 'Cuci Komplit Reguler', 'Reguler', 'Cuci, keringkan, dan setrika rapi untuk pakaian sehari-hari.', 7000.00, NULL, '2026-10-17 10:29:43'),
(2, 'Cuci Express 24 Jam', 'Express', 'Pencucian kilat selesai dalam 1 hari untuk kebutuhan mendesak.', 12000.00, NULL, '2026-10-17 10:29:43'),
(3, 'Cuci & Treatment Sepatu', 'Sepatu', 'Pencucian dan perawatan khusus bahan sepatu sneakers/kulit.', 30000.00, NULL, '2026-10-17 10:29:43'),
(4, 'Cuci Karpet & Bed Cover', 'Perlengkapan Rumah', 'Pencucian mendalam dan pengeringan higienis untuk karpet dan bed cover.', 35000.00, NULL, '2026-10-17 10:29:43'),
(5, 'Cuci Kering Jas & Gaun', 'Special Care', 'Perawatan cuci kering khusus pakaian formal, jas, dan gaun pesta.', 25000.00, '', '2026-10-17 10:29:43'),
(10, 'seprai', 'express', 'cuci seprai bersih', 20000.00, '', '2026-11-25 12:52:43');

-- --------------------------------------------------------

--
-- Table structure for table `stok_bahan`
--

CREATE TABLE `stok_bahan` (
  `id` int(11) NOT NULL,
  `nama_barang` varchar(100) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 0,
  `satuan` varchar(50) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stok_bahan_baku`
--

CREATE TABLE `stok_bahan_baku` (
  `id` int(11) NOT NULL,
  `nama_bahan` varchar(100) NOT NULL,
  `kategori` varchar(50) NOT NULL,
  `jumlah` float NOT NULL,
  `satuan` varchar(20) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `stok_bahan_baku`
--

INSERT INTO `stok_bahan_baku` (`id`, `nama_bahan`, `kategori`, `jumlah`, `satuan`, `updated_at`) VALUES
(2, 'Deterjen Liquid Lavender', 'Deterjen', 13, 'Liter', '2026-11-24 16:15:42'),
(3, 'Parfum pakaian', 'Parfume', 10, 'Liter', '2026-12-02 15:23:21'),
(4, 'Pelicin pakaian', 'Pelembut', 3, 'Liter', '2026-11-25 03:21:17'),
(5, 'Plastik Packing 35x50', 'Deterjen', 93, 'Pcs', '2026-11-25 12:50:16');

-- --------------------------------------------------------

--
-- Table structure for table `stok_barang`
--

CREATE TABLE `stok_barang` (
  `id` int(11) NOT NULL,
  `nama_barang` varchar(100) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 0,
  `satuan` varchar(20) DEFAULT 'Pcs'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stok_operasional`
--

CREATE TABLE `stok_operasional` (
  `id` int(11) NOT NULL,
  `nama_item` varchar(100) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tb_profil_web`
--

CREATE TABLE `tb_profil_web` (
  `id` int(11) NOT NULL,
  `nama_web` varchar(100) NOT NULL,
  `no_telepon` varchar(30) NOT NULL,
  `email` varchar(100) NOT NULL,
  `alamat` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tb_return_refund`
--

CREATE TABLE `tb_return_refund` (
  `id_return` int(11) NOT NULL,
  `id_pesanan` int(11) NOT NULL,
  `alasan` text NOT NULL,
  `nominal_refund` decimal(10,2) DEFAULT 0.00,
  `status` varchar(50) DEFAULT 'Pending',
  `tanggal_pengajuan` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `transaksi`
--

CREATE TABLE `transaksi` (
  `id_transaksi` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `total_harga` decimal(10,2) NOT NULL,
  `status_cucian` varchar(100) DEFAULT 'Menunggu Pembayaran',
  `jenis_pesanan` varchar(255) DEFAULT NULL,
  `berat` decimal(10,2) DEFAULT NULL,
  `tanggal` timestamp NOT NULL DEFAULT current_timestamp(),
  `bukti_pembayaran` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `transaksi`
--

INSERT INTO `transaksi` (`id_transaksi`, `id_user`, `total_harga`, `status_cucian`, `jenis_pesanan`, `berat`, `tanggal`, `bukti_pembayaran`) VALUES
(58, 15, 86000.00, 'Sedang Disetrika', 'Cuci Karpet & Bed Cover (1 Pcs), Cuci Komplit Reguler (1 Pcs), Cuci & Treatment Sepatu (1 Pcs)', 5.00, '2026-11-30 07:10:56', NULL),
(59, 16, 66000.00, 'Menunggu Verifikasi Pembayaran', 'Cuci Express 24 Jam (1 Pcs), Cuci & Treatment Sepatu (1 Pcs)', 4.00, '2026-11-30 07:12:44', 'bukti_59_1796022770.png'),
(61, 0, 14000.00, 'Sedang Dicuci / Diproses', 'Cuci Komplit Reguler (2 Pcs)', 1.00, '2026-11-30 01:35:53', NULL),
(62, 10, 36000.00, 'Menunggu Verifikasi Pembayaran', 'Cuci Express 24 Jam (1 Pcs)', 3.00, '2026-12-02 15:25:34', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `nama`, `email`, `password`, `role`, `created_at`) VALUES
(1, 'HERA OWNER', 'heralaundry@gmail.com', 'acslaundry2026', 'admin', '2026-10-17 10:26:37'),
(3, 'olaa', 'olaa88@gmail.com', '12345', 'customer', '2026-10-17 11:29:24'),
(4, 'linda', 'linda@gmail.com', '$2y$10$jSVdLxwqlPuQOez9u05cUDs4m2JYXX43ITAM8g7z0K...', 'customer', '2026-10-17 14:49:22'),
(5, 'SUSI', 'sus2@gmail.com', '$2y$10$SQ/dvqug89aRHA0ozJ0KG2.6bPoB7IFC75b0V30EImNX...', 'customer', '2026-10-17 15:47:52'),
(6, 'karyawanacslaundry', 'karyawan@gmail.com', 'laundry2026', 'karyawan', '2026-10-17 15:57:46'),
(7, 'santi', 'santi@gmail.com', '$2y$10$SFse7e.sICmSaGF.iKKRUUqHerF6AOqilwMZiqzC5...', 'customer', '2026-11-18 06:13:45'),
(8, 'tifa', 'tifa@gmail.com', '$2y$10$Sahog4J0c1Q3zpZCUofbY.NfSBJrY2rTWO5y34vir9Qa6pILnOjmK', 'customer', '2026-11-18 07:01:43'),
(9, 'tani', 'tani13@gmail.com', '$2y$10$jFaxf38tZj0UAZ4lRziVZOBPMhLA7nM64TkxqvRqs7tbnR2HwyKge', 'customer', '2026-11-18 07:22:23'),
(10, 'fitris', 'fitris@gmail.com', '$2y$10$aSoD.2Jj4Fn8tNbsSmZQe.zB562HHkB13aCsWxlAb9w9P.AfTmfBW', 'customer', '2026-11-18 11:50:53'),
(11, 'jokowi', 'jokowi123@gmail.com', '$2y$10$TnUgmwViNUUXWvxfyymwoekStJbF8U1Hz7tfrt3jpKc.gM2Ql17t6', 'customer', '2026-11-24 15:46:19'),
(12, 'olaf12', 'olaf12@gmail.com', '$2y$10$QWaiB0iT.b8SgYVxDe4czu0GxQ5PgkdEQbuic.1RiMqjrMC.Qb8/K', 'customer', '2026-11-25 09:25:20'),
(13, 'jokowi', 'jokowi@gmail.com', '$2y$10$USd1Bn7oxur9A/baZspaDeR4v.c8gDAmAvnP8D1tgNiV5DeiQ9hUe', 'customer', '2026-11-25 10:29:46'),
(14, 'ola', 'olaf@gmail.com', '$2y$10$ByC/qP79YF7CE9/KeIxGDu2PH/fHY8JqzRnaiA6MKdGRboF/nD4Nq', 'customer', '2026-11-30 03:58:44'),
(15, 'tania', 'tania1@gmail.com', '$2y$10$odcqQZ3xk4UqQntUorJrX.DgLxbwUl5UyV2p3bLHV8mYa87MT8ybe', 'customer', '2026-11-30 07:05:50'),
(16, 'laura', 'lau@gmail.com', '$2y$10$HV1T9vX2kSfZRVuP1ODd1e2mM1COieK9ZmuD5YpZbxba0UH56f1nq', 'customer', '2026-11-30 07:06:39');

-- --------------------------------------------------------

--
-- Table structure for table `wishlist`
--

CREATE TABLE `wishlist` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `absensi`
--
ALTER TABLE `absensi`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `absensi_karyawan`
--
ALTER TABLE `absensi_karyawan`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `crm_leads`
--
ALTER TABLE `crm_leads`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `detail_pesanan`
--
ALTER TABLE `detail_pesanan`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `karyawan`
--
ALTER TABLE `karyawan`
  ADD PRIMARY KEY (`id_karyawan`);

--
-- Indexes for table `keranjang`
--
ALTER TABLE `keranjang`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `laporan_keuangan`
--
ALTER TABLE `laporan_keuangan`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `laporan_transaksi`
--
ALTER TABLE `laporan_transaksi`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `pelanggan`
--
ALTER TABLE `pelanggan`
  ADD PRIMARY KEY (`id_pelanggan`);

--
-- Indexes for table `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `pesanan`
--
ALTER TABLE `pesanan`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `produk`
--
ALTER TABLE `produk`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `stok_bahan`
--
ALTER TABLE `stok_bahan`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `stok_bahan_baku`
--
ALTER TABLE `stok_bahan_baku`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `stok_barang`
--
ALTER TABLE `stok_barang`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `stok_operasional`
--
ALTER TABLE `stok_operasional`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `tb_profil_web`
--
ALTER TABLE `tb_profil_web`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `tb_return_refund`
--
ALTER TABLE `tb_return_refund`
  ADD PRIMARY KEY (`id_return`);

--
-- Indexes for table `transaksi`
--
ALTER TABLE `transaksi`
  ADD PRIMARY KEY (`id_transaksi`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `wishlist`
--
ALTER TABLE `wishlist`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `absensi`
--
ALTER TABLE `absensi`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=111;

--
-- AUTO_INCREMENT for table `absensi_karyawan`
--
ALTER TABLE `absensi_karyawan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `crm_leads`
--
ALTER TABLE `crm_leads`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `detail_pesanan`
--
ALTER TABLE `detail_pesanan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `karyawan`
--
ALTER TABLE `karyawan`
  MODIFY `id_karyawan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `keranjang`
--
ALTER TABLE `keranjang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=73;

--
-- AUTO_INCREMENT for table `laporan_keuangan`
--
ALTER TABLE `laporan_keuangan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `laporan_transaksi`
--
ALTER TABLE `laporan_transaksi`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pelanggan`
--
ALTER TABLE `pelanggan`
  MODIFY `id_pelanggan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=45;

--
-- AUTO_INCREMENT for table `pengembalian`
--
ALTER TABLE `pengembalian`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `pesanan`
--
ALTER TABLE `pesanan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `produk`
--
ALTER TABLE `produk`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `stok_bahan`
--
ALTER TABLE `stok_bahan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stok_bahan_baku`
--
ALTER TABLE `stok_bahan_baku`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `stok_barang`
--
ALTER TABLE `stok_barang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stok_operasional`
--
ALTER TABLE `stok_operasional`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tb_profil_web`
--
ALTER TABLE `tb_profil_web`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tb_return_refund`
--
ALTER TABLE `tb_return_refund`
  MODIFY `id_return` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `transaksi`
--
ALTER TABLE `transaksi`
  MODIFY `id_transaksi` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=64;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `wishlist`
--
ALTER TABLE `wishlist`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
