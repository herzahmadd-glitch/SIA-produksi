-- =====================================================================
-- TABEL PENGGUNA SEMENTARA (mode demo)
-- Tabel `pengguna` sebenarnya milik kelompok lain. Skrip ini hanya agar
-- kolom id_user_* pada tabel produksi bisa diisi dan peran bisa dipilih
-- di header. Setelah tabel asli tersedia, hapus tabel ini dan sesuaikan
-- query `currentUser()` di includes/bootstrap.php.
-- Aman dijalankan ulang (IF NOT EXISTS / INSERT IGNORE).
-- =====================================================================
USE `db_produksi`;

CREATE TABLE IF NOT EXISTS `pengguna` (
  `id_user` INT NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(30) NOT NULL,
  `nama_lengkap` VARCHAR(80) NOT NULL,
  `peran` ENUM('Staff Produksi','Staff Gudang','Staff QC','Staff Akuntansi','Manajer Produksi') NOT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `uq_pengguna_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='SEMENTARA - pengganti tabel pengguna kelompok lain.';

INSERT IGNORE INTO `pengguna` (`id_user`, `username`, `nama_lengkap`, `peran`) VALUES
  (1, 'produksi', 'Rina Produksi',   'Staff Produksi'),
  (2, 'gudang',   'Budi Gudang',     'Staff Gudang'),
  (3, 'qc',       'Sari QC',         'Staff QC'),
  (4, 'akuntansi','Dewi Akuntansi',  'Staff Akuntansi'),
  (5, 'manajer',  'Agus Manajer',    'Manajer Produksi');
