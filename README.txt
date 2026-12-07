SIA MBR - STARTER PROJECT (v2: modul BOM + struktur per-halaman)

CARA PAKAI
1. Ekstrak folder sia-mbr-starter ke C:\xampp\htdocs\
2. Pastikan database db_produksi sudah ada (import db_produksi_final_synced.sql
   HANYA jika database belum ada / masih kosong; file itu membuat database baru).
3. Jalankan Apache dan MySQL di XAMPP, lalu di phpMyAdmin (tab SQL / Import),
   pilih database db_produksi dan jalankan berurutan:
     sql/01_pengguna_sementara.sql   -> tabel pengguna sementara (5 peran)
     sql/02_seed_data_contoh.sql     -> data contoh (opsional): 10 bahan, 4 produk, 4 BOM
   Keduanya aman dijalankan ulang.
4. Buka http://localhost/sia-mbr-starter/
   Pengguna aktif bisa diganti lewat dropdown di pojok kanan atas (mode demo).

STRUKTUR
  index.php                 front controller (memuat pages/<menu>.php)
  includes/bootstrap.php    sesi, CSRF, helper, daftar menu, pengguna aktif
  includes/sidebar.php, header.php
  pages/dashboard.php       ringkasan (memakai view v_stok_menipis)
  pages/master-bahan.php    bahan baku & barang jadi
  pages/bom.php             BOM: daftar, detail, buat, edit, salin versi, aktif/nonaktif, hapus
  pages/placeholder.php     dipakai menu yang belum dibuat
  sql/                      skrip tambahan (pengguna sementara + data contoh)

Menu baru: buat file pages/<kunci-menu>.php (kunci ada di includes/bootstrap.php).

ATURAN BOM
- Satu produk hanya punya satu BOM aktif; mengaktifkan satu versi menonaktifkan yang lain.
- BOM yang sudah dipakai perintah produksi: resep dikunci, tidak bisa dihapus.
  Buat versi baru lewat tombol "Salin sebagai versi baru".
- Satuan komponen mengikuti master bahan; hanya bahan aktif yang bisa dipilih.

PERBAIKAN DARI VERSI SEBELUMNYA
- Bug variabel $masterMode (form edit bahan baku) diperbaiki.
- Tag </a> ganda di sidebar dihapus; CSS yang kurung-nya tidak tertutup dirapikan.
- "Stok menipis" kini seragam dengan view v_stok_menipis (aktif dan stok < minimum).
- Master bahan: tambah status Aktif/Tidak Aktif.

CATATAN
- Tabel pengguna masih sementara (belum ada login/password).
- Jika muncul SQLSTATE[HY000] [2002], start MySQL di XAMPP dan cek DB_PORT di config/database.php.
- Muat ulang browser dengan Ctrl + F5 bila tampilan tidak berubah.
