-- =====================================================================
-- DATA CONTOH (opsional, untuk demo). Jalankan SETELAH 01_pengguna_sementara.sql
-- pada database yang belum berisi data master. Memakai INSERT IGNORE: baris
-- dengan ID yang sudah ada dilewati, bukan ditimpa.
-- Stok awal dicatat juga di mutasi_stok sebagai 'SALDO-AWAL'.
-- =====================================================================
USE `db_produksi`;

INSERT IGNORE INTO `bahan_baku`
  (`id_bahan`,`nama_bahan`,`kategori`,`satuan`,`stok_saat_ini`,`stok_minimum`,`harga_rata_rata`,`lokasi_gudang`) VALUES
  ('BHN-0001','Susu Segar',               'Susu',               'liter', 5000, 1000,   9500, 'Gudang Dingin'),
  ('BHN-0002','Susu Skim Bubuk',          'Susu',               'kg',     300,  100,  72000, 'Gudang A'),
  ('BHN-0003','Kultur Starter',           'Bahan Pembuat Keju', 'kg',      20,    5, 850000, 'Gudang Dingin'),
  ('BHN-0004','Rennet',                   'Bahan Pembuat Keju', 'liter',   15,    5, 450000, 'Gudang Dingin'),
  ('BHN-0005','Garam Keju',               'Bahan Pembuat Keju', 'kg',     200,   50,  12000, 'Gudang A'),
  ('BHN-0006','Pewarna Annatto',          'Bahan Pembuat Keju', 'liter',   10,    3, 120000, 'Gudang A'),
  ('BHN-0007','Kemasan Cheddar/Gold 165 g','Kemasan',           'pcs',   8000, 2000,    650, 'Gudang B'),
  ('BHN-0008','Kemasan Spready 180 g',    'Kemasan',            'pcs',   6000, 2000,    700, 'Gudang B'),
  ('BHN-0009','Kemasan Slice 200 g',      'Kemasan',            'pcs',   5000, 2000,    800, 'Gudang B'),
  ('BHN-0010','Garam Pengemulsi',         'Bahan Pembuat Keju', 'kg',      25,   30,  38000, 'Gudang A');   -- sengaja di bawah minimum (demo stok menipis)

INSERT IGNORE INTO `barang_jadi`
  (`id_barang`,`nama_produk`,`varian`,`satuan`,`stok_saat_ini`,`harga_jual`,`hpp_per_unit`) VALUES
  ('BRG-0001','Prochiz Cheddar', '165 g', 'pcs', 0, 22000, 0),
  ('BRG-0002','Prochiz Gold',    '165 g', 'pcs', 0, 24000, 0),
  ('BRG-0003','Prochiz Spready', '180 g', 'pcs', 0, 21000, 0),
  ('BRG-0004','Prochiz Slice',   '200 g', 'pcs', 0, 26000, 0);

INSERT IGNORE INTO `bom` (`id_barang`,`versi`,`tanggal_berlaku`,`status_aktif`) VALUES
  ('BRG-0001','1.0','2026-01-01',1),
  ('BRG-0002','1.0','2026-01-01',1),
  ('BRG-0003','1.0','2026-01-01',1),
  ('BRG-0004','1.0','2026-01-01',1);

-- Komponen (qty per batch). satuan mengikuti satuan master bahan.
INSERT IGNORE INTO `detail_bom` (`id_bom`,`id_bahan`,`qty_per_batch`,`satuan`)
SELECT b.id_bom, x.id_bahan, x.qty, bb.satuan
FROM (
  SELECT 'BRG-0001' id_barang,'BHN-0001' id_bahan,1000 qty UNION ALL
  SELECT 'BRG-0001','BHN-0003',0.2   UNION ALL SELECT 'BRG-0001','BHN-0004',0.15 UNION ALL
  SELECT 'BRG-0001','BHN-0005',15    UNION ALL SELECT 'BRG-0001','BHN-0006',0.5  UNION ALL
  SELECT 'BRG-0001','BHN-0007',600   UNION ALL
  SELECT 'BRG-0002','BHN-0001',1200  UNION ALL SELECT 'BRG-0002','BHN-0002',20   UNION ALL
  SELECT 'BRG-0002','BHN-0003',0.25  UNION ALL SELECT 'BRG-0002','BHN-0004',0.2  UNION ALL
  SELECT 'BRG-0002','BHN-0005',18    UNION ALL SELECT 'BRG-0002','BHN-0007',720  UNION ALL
  SELECT 'BRG-0003','BHN-0001',800   UNION ALL SELECT 'BRG-0003','BHN-0002',40   UNION ALL
  SELECT 'BRG-0003','BHN-0010',30    UNION ALL SELECT 'BRG-0003','BHN-0005',10   UNION ALL
  SELECT 'BRG-0003','BHN-0008',500   UNION ALL
  SELECT 'BRG-0004','BHN-0001',1000  UNION ALL SELECT 'BRG-0004','BHN-0010',35   UNION ALL
  SELECT 'BRG-0004','BHN-0003',0.2   UNION ALL SELECT 'BRG-0004','BHN-0004',0.15 UNION ALL
  SELECT 'BRG-0004','BHN-0009',500
) x
JOIN bom b ON b.id_barang = x.id_barang AND b.versi = '1.0'
JOIN bahan_baku bb ON bb.id_bahan = x.id_bahan;

-- Saldo awal di kartu stok (hanya sekali per bahan).
INSERT INTO `mutasi_stok` (`tanggal`,`jenis_item`,`id_item`,`jenis_mutasi`,`qty`,`no_referensi`,`id_user`,`nilai_mutasi`)
SELECT NOW(),'Bahan',bb.id_bahan,'Masuk',bb.stok_saat_ini,'SALDO-AWAL',
       (SELECT id_user FROM pengguna WHERE peran='Staff Gudang' ORDER BY id_user LIMIT 1),
       ROUND(bb.stok_saat_ini * bb.harga_rata_rata, 2)
FROM bahan_baku bb
WHERE bb.stok_saat_ini > 0
  AND NOT EXISTS (SELECT 1 FROM mutasi_stok m WHERE m.id_item = bb.id_bahan AND m.no_referensi = 'SALDO-AWAL');
