<?php
// Modul Master Bahan & Produk (bahan_baku, barang_jadi).
$masterTab = $_GET['tab'] ?? 'bahan-baku';
if (!in_array($masterTab, ['bahan-baku', 'barang-jadi'], true)) {
    $masterTab = 'bahan-baku';
}
$masterAction = $_GET['action'] ?? '';
$masterMessage = $_SESSION['master_flash'] ?? null;
unset($_SESSION['master_flash']);
$masterError = null;
$masterFormSubmitted = false;
$masterFormData = [];

// Simpan atau hapus bahan baku / barang jadi.
if ($page === 'master-bahan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = $_POST['post_action'] ?? '';
    if (!in_array($postAction, ['delete_material', 'delete_product'], true)) {
        $masterFormSubmitted = true;
        $masterFormData = $_POST;
    }

    try {
        $postedToken = $_POST['csrf_token'] ?? '';
        if (!is_string($postedToken) || !hash_equals($_SESSION['sia_csrf_token'], $postedToken)) {
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        }

        $pdoWrite = getPDO();

        if ($postAction === 'delete_material') {
            $delId = trim($_POST['id_bahan'] ?? '');
            if ($delId === '') throw new RuntimeException('ID bahan yang akan dihapus tidak ditemukan.');

            $stmt = $pdoWrite->prepare('DELETE FROM bahan_baku WHERE id_bahan = :id');
            $stmt->execute([':id' => $delId]);

            $_SESSION['master_flash'] = 'Data bahan baku berhasil dihapus.';
            header('Location: index.php?page=master-bahan&tab=bahan-baku');
            exit;
        }

        if ($postAction === 'delete_product') {
            $delId = trim($_POST['id_barang'] ?? '');
            if ($delId === '') throw new RuntimeException('ID produk yang akan dihapus tidak ditemukan.');

            $stmt = $pdoWrite->prepare('DELETE FROM barang_jadi WHERE id_barang = :id');
            $stmt->execute([':id' => $delId]);

            $_SESSION['master_flash'] = 'Data barang jadi berhasil dihapus.';
            header('Location: index.php?page=master-bahan&tab=barang-jadi');
            exit;
        }

        if ($postAction === 'save_material') {
            $id = trim($_POST['id_bahan'] ?? '');
            $name = trim($_POST['nama_bahan'] ?? '');
            $category = $_POST['kategori'] ?? '';
            $unit = trim($_POST['satuan'] ?? '');
            $minimum = $_POST['stok_minimum'] ?? '';
            $averagePrice = $_POST['harga_rata_rata'] ?? '0';
            $warehouse = trim($_POST['lokasi_gudang'] ?? '');
            $matStatus = $_POST['status_aktif'] ?? '1';
            if (!in_array((string) $matStatus, ['0', '1'], true)) throw new RuntimeException('Status bahan tidak valid.');
            $mode = $_POST['form_mode'] ?? 'create';
            $oldId = trim($_POST['old_id_bahan'] ?? '');
            $validCategories = ['Susu', 'Bahan Pembuat Keju', 'Kemasan', 'Lainnya'];

            if ($id === '' || strlen($id) > 10) throw new RuntimeException('ID bahan wajib diisi (maksimal 10 karakter).');
            if ($name === '' || strlen($name) > 100) throw new RuntimeException('Nama bahan wajib diisi (maksimal 100 karakter).');
            if (!in_array($category, $validCategories, true)) throw new RuntimeException('Kategori bahan tidak valid.');
            if ($unit === '' || strlen($unit) > 10) throw new RuntimeException('Satuan wajib diisi (maksimal 10 karakter).');
            if (!is_numeric($minimum) || (float) $minimum < 0) throw new RuntimeException('Stok minimum harus berupa angka nol atau lebih.');
            if (!is_numeric($averagePrice) || (float) $averagePrice < 0) throw new RuntimeException('Harga rata-rata harus berupa angka nol atau lebih.');
            if (strlen($warehouse) > 30) throw new RuntimeException('Lokasi gudang maksimal 30 karakter.');

            if ($mode === 'update') {
                if ($oldId === '') throw new RuntimeException('ID bahan untuk diedit tidak ditemukan.');
                $statement = $pdoWrite->prepare(
                    'UPDATE bahan_baku SET nama_bahan = :nama, kategori = :kategori, satuan = :satuan,
                     stok_minimum = :minimum, harga_rata_rata = :harga, lokasi_gudang = :lokasi,
                     status_aktif = :status
                     WHERE id_bahan = :id'
                );
                $statement->execute([
                    ':nama' => $name, ':kategori' => $category, ':satuan' => $unit,
                    ':minimum' => (float) $minimum, ':harga' => (float) $averagePrice,
                    ':lokasi' => ($warehouse === '' ? null : $warehouse), ':status' => (int) $matStatus, ':id' => $oldId,
                ]);
                $_SESSION['master_flash'] = 'Data bahan baku berhasil diperbarui.';
            } else {
                $statement = $pdoWrite->prepare(
                    'INSERT INTO bahan_baku
                     (id_bahan, nama_bahan, kategori, satuan, stok_saat_ini, stok_minimum, harga_rata_rata, lokasi_gudang, status_aktif)
                     VALUES (:id, :nama, :kategori, :satuan, 0, :minimum, :harga, :lokasi, :status)'
                );
                $statement->execute([
                    ':id' => $id, ':nama' => $name, ':kategori' => $category, ':satuan' => $unit,
                    ':minimum' => (float) $minimum, ':harga' => (float) $averagePrice,
                    ':lokasi' => ($warehouse === '' ? null : $warehouse), ':status' => (int) $matStatus,
                ]);
                $_SESSION['master_flash'] = 'Bahan baku berhasil ditambahkan. Stok awal ditetapkan 0.';
            }

            header('Location: index.php?page=master-bahan&tab=bahan-baku');
            exit;
        }

        if ($postAction === 'save_product') {
            $id = trim($_POST['id_barang'] ?? '');
            $name = trim($_POST['nama_produk'] ?? '');
            $variant = trim($_POST['varian'] ?? '');
            $unit = trim($_POST['satuan'] ?? '');
            $sellingPrice = $_POST['harga_jual'] ?? '';
            $status = $_POST['status_aktif'] ?? '1';
            $mode = $_POST['form_mode'] ?? 'create';
            $oldId = trim($_POST['old_id_barang'] ?? '');

            if ($id === '' || strlen($id) > 10) throw new RuntimeException('ID barang wajib diisi (maksimal 10 karakter).');
            if ($name === '' || strlen($name) > 100) throw new RuntimeException('Nama produk wajib diisi (maksimal 100 karakter).');
            if (strlen($variant) > 50) throw new RuntimeException('Varian maksimal 50 karakter.');
            if ($unit === '' || strlen($unit) > 10) throw new RuntimeException('Satuan wajib diisi (maksimal 10 karakter).');
            if (!is_numeric($sellingPrice) || (float) $sellingPrice < 0) throw new RuntimeException('Harga jual harus berupa angka nol atau lebih.');
            if (!in_array((string) $status, ['0', '1'], true)) throw new RuntimeException('Status produk tidak valid.');

            if ($mode === 'update') {
                if ($oldId === '') throw new RuntimeException('ID produk untuk diedit tidak ditemukan.');
                $statement = $pdoWrite->prepare(
                    'UPDATE barang_jadi SET nama_produk = :nama, varian = :varian, satuan = :satuan,
                     harga_jual = :harga, status_aktif = :status WHERE id_barang = :id'
                );
                $statement->execute([
                    ':nama' => $name, ':varian' => ($variant === '' ? null : $variant), ':satuan' => $unit,
                    ':harga' => (float) $sellingPrice, ':status' => (int) $status, ':id' => $oldId,
                ]);
                $_SESSION['master_flash'] = 'Data barang jadi berhasil diperbarui.';
            } else {
                $statement = $pdoWrite->prepare(
                    'INSERT INTO barang_jadi
                     (id_barang, nama_produk, varian, satuan, stok_saat_ini, harga_jual, hpp_per_unit, status_aktif)
                     VALUES (:id, :nama, :varian, :satuan, 0, :harga, 0, :status)'
                );
                $statement->execute([
                    ':id' => $id, ':nama' => $name, ':varian' => ($variant === '' ? null : $variant),
                    ':satuan' => $unit, ':harga' => (float) $sellingPrice, ':status' => (int) $status,
                ]);
                $_SESSION['master_flash'] = 'Barang jadi berhasil ditambahkan. Stok awal dan HPP per unit ditetapkan 0.';
            }

            header('Location: index.php?page=master-bahan&tab=barang-jadi');
            exit;
        }

        throw new RuntimeException('Aksi formulir tidak dikenali.');
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') {
            $masterError = 'Data tidak dapat dihapus karena sudah terpakai di BOM atau transaksi produksi. Ubah statusnya menjadi Tidak Aktif melalui tombol Edit.';
        } else {
            $masterError = 'MySQL menolak proses: ' . $exception->getMessage();
        }
    } catch (Throwable $exception) {
        $masterError = $exception->getMessage() !== ''
            ? $exception->getMessage()
            : 'Terjadi kesalahan saat memproses formulir.';
    }
}


$materials = [];
$products = [];
$materialCount = 0;
$productCount = 0;
$lowMaterialCount = 0;
$activeProductCount = 0;
$masterDataError = null;
$masterSearch = trim($_GET['q'] ?? '');
$materialRecord = null;
$productRecord = null;

if ($page === 'master-bahan') {
    try {
        $pdoMaster = getPDO();
        $materialCount = (int) $pdoMaster->query('SELECT COUNT(*) FROM bahan_baku')->fetchColumn();
        $lowMaterialCount = (int) $pdoMaster->query('SELECT COUNT(*) FROM v_stok_menipis')->fetchColumn();
        $productCount = (int) $pdoMaster->query('SELECT COUNT(*) FROM barang_jadi')->fetchColumn();
        $activeProductCount = (int) $pdoMaster->query('SELECT COUNT(*) FROM barang_jadi WHERE status_aktif = 1')->fetchColumn();

        $like = '%' . $masterSearch . '%';
        if ($masterTab === 'bahan-baku') {
            $stmt = $pdoMaster->prepare(
                'SELECT id_bahan, nama_bahan, kategori, satuan, stok_saat_ini, stok_minimum,
                        harga_rata_rata, lokasi_gudang, status_aktif
                 FROM bahan_baku
                 WHERE (:q = \'%%\' OR id_bahan LIKE :like_id OR nama_bahan LIKE :like_name)
                 ORDER BY nama_bahan ASC'
            );
            $stmt->execute([':q' => $like, ':like_id' => $like, ':like_name' => $like]);
            $materials = $stmt->fetchAll();
        } else {
            $stmt = $pdoMaster->prepare(
                'SELECT id_barang, nama_produk, varian, satuan, stok_saat_ini,
                        harga_jual, hpp_per_unit, status_aktif
                 FROM barang_jadi
                 WHERE (:q = \'%%\' OR id_barang LIKE :like_id OR nama_produk LIKE :like_name)
                 ORDER BY nama_produk ASC'
            );
            $stmt->execute([':q' => $like, ':like_id' => $like, ':like_name' => $like]);
            $products = $stmt->fetchAll();
        }

        if ($masterAction === 'edit' && isset($_GET['id'])) {
            if ($masterTab === 'bahan-baku') {
                $editStmt = $pdoMaster->prepare('SELECT * FROM bahan_baku WHERE id_bahan = :id');
                $editStmt->execute([':id' => $_GET['id']]);
                $materialRecord = $editStmt->fetch() ?: null;
                if (!$materialRecord) $masterError = 'Data bahan baku yang akan diedit tidak ditemukan.';
            } else {
                $editStmt = $pdoMaster->prepare('SELECT * FROM barang_jadi WHERE id_barang = :id');
                $editStmt->execute([':id' => $_GET['id']]);
                $productRecord = $editStmt->fetch() ?: null;
                if (!$productRecord) $masterError = 'Data barang jadi yang akan diedit tidak ditemukan.';
            }
        }
    } catch (PDOException $exception) {
        $masterDataError = $exception->getMessage();
    }
}

if ($masterFormSubmitted) {
    if ($masterTab === 'bahan-baku') {
        $materialRecord = array_merge($materialRecord ?? [], $_POST);
    } else {
        $productRecord = array_merge($productRecord ?? [], $_POST);
    }
}
?>
            <?php
                $showMasterForm = in_array($masterAction, ['add', 'edit'], true) || $masterFormSubmitted;
                $materialForm = $materialRecord ?? [];
                $productForm = $productRecord ?? [];
                $materialMode = ($masterAction === 'edit' || ($masterFormSubmitted && ($_POST['form_mode'] ?? '') === 'update')) ? 'update' : 'create';
                $productMode = ($masterAction === 'edit' || ($masterFormSubmitted && ($_POST['form_mode'] ?? '') === 'update')) ? 'update' : 'create';
                $materialTitle = $materialMode === 'update' ? 'Edit Bahan Baku' : 'Tambah Bahan Baku';
                $productTitle = $productMode === 'update' ? 'Edit Barang Jadi' : 'Tambah Barang Jadi';
            ?>
            <section class="welcome-row">
                <div>
                    <p class="eyebrow">SIA MBR / MASTER DATA</p>
                    <h1>Master Bahan &amp; Produk</h1>
                    <p class="muted">Kelola data bahan baku dan barang jadi yang digunakan dalam siklus produksi.</p>
                </div>
                <?php if (!$showMasterForm): ?>
                    <a class="button button-primary" href="?page=master-bahan&amp;tab=<?= h($masterTab) ?>&amp;action=add">+ Tambah <?= $masterTab === 'bahan-baku' ? 'Bahan Baku' : 'Barang Jadi' ?></a>
                <?php else: ?>
                    <a class="button button-secondary" href="?page=master-bahan&amp;tab=<?= h($masterTab) ?>">Kembali ke daftar</a>
                <?php endif; ?>
            </section>

            <?php if ($masterMessage): ?>
                <div class="alert alert-success" role="status"><?= h($masterMessage) ?></div>
            <?php endif; ?>
            <?php if ($masterError): ?>
                <div class="alert alert-error" role="alert"><?= h($masterError) ?></div>
            <?php endif; ?>
            <?php if ($masterDataError): ?>
                <div class="alert alert-error" role="alert">Data master gagal dimuat: <?= h($masterDataError) ?></div>
            <?php endif; ?>

            <section class="master-stats">
                <article class="master-stat"><span>Total Bahan Baku</span><strong><?= number_format($materialCount, 0, ',', '.') ?></strong><small>Data pada tabel bahan_baku</small></article>
                <article class="master-stat"><span>Stok di Bawah Minimum</span><strong><?= number_format($lowMaterialCount, 0, ',', '.') ?></strong><small>Bahan yang perlu diperhatikan</small></article>
                <article class="master-stat"><span>Barang Jadi Aktif</span><strong><?= number_format($activeProductCount, 0, ',', '.') ?></strong><small>Dari <?= number_format($productCount, 0, ',', '.') ?> produk terdaftar</small></article>
            </section>

            <nav class="module-tabs" aria-label="Jenis master data">
                <a class="module-tab <?= $masterTab === 'bahan-baku' ? 'active' : '' ?>" href="?page=master-bahan&amp;tab=bahan-baku">Bahan Baku <span><?= number_format($materialCount, 0, ',', '.') ?></span></a>
                <a class="module-tab <?= $masterTab === 'barang-jadi' ? 'active' : '' ?>" href="?page=master-bahan&amp;tab=barang-jadi">Barang Jadi <span><?= number_format($productCount, 0, ',', '.') ?></span></a>
            </nav>

            <?php if ($showMasterForm && $masterTab === 'bahan-baku'): ?>
                <section class="panel master-form-panel">
                    <div class="panel-heading">
                        <div><h2><?= h($materialTitle) ?></h2><p class="muted">Lengkapi informasi master bahan baku.</p></div>
                    </div>
                    <form method="post" action="index.php?page=master-bahan&amp;tab=bahan-baku<?= $materialMode === 'update' && !empty($materialForm['id_bahan']) ? '&amp;action=edit&amp;id=' . urlencode((string) $materialForm['id_bahan']) : '' ?>">
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['sia_csrf_token']) ?>">
                        <input type="hidden" name="post_action" value="save_material">
                        <input type="hidden" name="form_mode" value="<?= h($materialMode) ?>">
                        <?php if ($materialMode === 'update'): ?><input type="hidden" name="old_id_bahan" value="<?= h($materialForm['id_bahan'] ?? '') ?>"><?php endif; ?>
                        <div class="form-grid">
                            <label class="form-field"><span>ID Bahan *</span><input class="form-control" name="id_bahan" maxlength="10" required value="<?= h($materialForm['id_bahan'] ?? '') ?>" <?= $materialMode === 'update' ? 'readonly' : '' ?> placeholder="Contoh: BHN-0005"></label>
                            <label class="form-field"><span>Nama Bahan *</span><input class="form-control" name="nama_bahan" maxlength="100" required value="<?= h($materialForm['nama_bahan'] ?? '') ?>" placeholder="Nama bahan baku"></label>
                            <label class="form-field"><span>Kategori *</span><select class="form-control" name="kategori" required>
                                <option value="">Pilih kategori</option>
                                <?php foreach (['Susu', 'Bahan Pembuat Keju', 'Kemasan', 'Lainnya'] as $category): ?>
                                    <option value="<?= h($category) ?>" <?= ($materialForm['kategori'] ?? '') === $category ? 'selected' : '' ?>><?= h($category) ?></option>
                                <?php endforeach; ?>
                            </select></label>
                            <label class="form-field"><span>Satuan *</span><input class="form-control" name="satuan" maxlength="10" required value="<?= h($materialForm['satuan'] ?? '') ?>" placeholder="liter / kg / pcs"></label>
                            <label class="form-field"><span>Stok Minimum *</span><input class="form-control" type="number" min="0" step="0.01" name="stok_minimum" required value="<?= h($materialForm['stok_minimum'] ?? '0') ?>"></label>
                            <label class="form-field"><span>Harga Rata-rata (Rp)</span><input class="form-control" type="number" min="0" step="0.01" name="harga_rata_rata" value="<?= h($materialForm['harga_rata_rata'] ?? '0') ?>"></label>
                            <label class="form-field"><span>Status Bahan</span><select class="form-control" name="status_aktif"><option value="1" <?= (string)($materialForm['status_aktif'] ?? '1') === '1' ? 'selected' : '' ?>>Aktif</option><option value="0" <?= (string)($materialForm['status_aktif'] ?? '1') === '0' ? 'selected' : '' ?>>Tidak Aktif</option></select></label>
                            <label class="form-field"><span>Lokasi Gudang</span><input class="form-control" name="lokasi_gudang" maxlength="30" value="<?= h($materialForm['lokasi_gudang'] ?? '') ?>" placeholder="Contoh: Gudang A"></label>
                        </div>
                        <p class="form-help">Stok saat ini tidak diubah melalui form master. Perubahan stok harus dicatat melalui proses persediaan agar riwayat mutasi tetap terjaga. <?= $materialMode === 'create' ? 'Stok awal bahan baru dimulai dari 0.' : '' ?></p>
                        <div class="form-actions"><a class="button button-secondary" href="?page=master-bahan&amp;tab=bahan-baku">Batal</a><button class="button button-primary" type="submit" name="submit_material" value="1">Simpan Bahan</button></div>
                    </form>
                </section>
            <?php elseif ($showMasterForm && $masterTab === 'barang-jadi'): ?>
                <section class="panel master-form-panel">
                    <div class="panel-heading">
                        <div><h2><?= h($productTitle) ?></h2><p class="muted">Lengkapi informasi master barang jadi.</p></div>
                    </div>
                    <form method="post" action="?page=master-bahan&amp;tab=barang-jadi<?= $productMode === 'update' && !empty($productForm['id_barang']) ? '&amp;action=edit&amp;id=' . urlencode((string) $productForm['id_barang']) : '' ?>">
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['sia_csrf_token']) ?>">
                        <input type="hidden" name="post_action" value="save_product">
                        <input type="hidden" name="form_mode" value="<?= h($productMode) ?>">
                        <?php if ($productMode === 'update'): ?><input type="hidden" name="old_id_barang" value="<?= h($productForm['id_barang'] ?? '') ?>"><?php endif; ?>
                        <div class="form-grid">
                            <label class="form-field"><span>ID Barang *</span><input class="form-control" name="id_barang" maxlength="10" required value="<?= h($productForm['id_barang'] ?? '') ?>" <?= $productMode === 'update' ? 'readonly' : '' ?> placeholder="Contoh: BRG-0002"></label>
                            <label class="form-field"><span>Nama Produk *</span><input class="form-control" name="nama_produk" maxlength="100" required value="<?= h($productForm['nama_produk'] ?? '') ?>" placeholder="Nama produk"></label>
                            <label class="form-field"><span>Varian</span><input class="form-control" name="varian" maxlength="50" value="<?= h($productForm['varian'] ?? '') ?>" placeholder="Contoh: 165 g"></label>
                            <label class="form-field"><span>Satuan *</span><input class="form-control" name="satuan" maxlength="10" required value="<?= h($productForm['satuan'] ?? 'pcs') ?>" placeholder="pcs"></label>
                            <label class="form-field"><span>Harga Jual (Rp) *</span><input class="form-control" type="number" min="0" step="0.01" name="harga_jual" required value="<?= h($productForm['harga_jual'] ?? '0') ?>"></label>
                            <label class="form-field"><span>Status Produk</span><select class="form-control" name="status_aktif"><option value="1" <?= (string)($productForm['status_aktif'] ?? '1') === '1' ? 'selected' : '' ?>>Aktif</option><option value="0" <?= (string)($productForm['status_aktif'] ?? '1') === '0' ? 'selected' : '' ?>>Tidak Aktif</option></select></label>
                        </div>
                        <p class="form-help">Stok saat ini dan HPP per unit dikelola oleh transaksi penerimaan barang jadi dan proses perhitungan HPP. Keduanya tidak diubah dari master produk. Produk baru dimulai dengan stok dan HPP 0.</p>
                        <div class="form-actions"><a class="button button-secondary" href="?page=master-bahan&amp;tab=barang-jadi">Batal</a><button class="button button-primary" type="submit">Simpan Produk</button></div>
                    </form>
                </section>
            <?php else: ?>
                <section class="panel master-table-panel">
                    <div class="master-toolbar">
                        <div>
                            <h2><?= $masterTab === 'bahan-baku' ? 'Daftar Bahan Baku' : 'Daftar Barang Jadi' ?></h2>
                            <p class="muted"><?= $masterTab === 'bahan-baku' ? 'Data bahan yang digunakan dalam proses produksi.' : 'Data produk hasil proses produksi.' ?></p>
                        </div>
                        <form class="search-form" method="get" action="index.php">
                            <input type="hidden" name="page" value="master-bahan"><input type="hidden" name="tab" value="<?= h($masterTab) ?>">
                            <input class="form-control search-input" type="search" name="q" value="<?= h($masterSearch) ?>" placeholder="Cari ID atau nama...">
                            <button class="button button-secondary" type="submit">Cari</button>
                            <?php if ($masterSearch !== ''): ?><a class="button button-ghost" href="?page=master-bahan&amp;tab=<?= h($masterTab) ?>">Reset</a><?php endif; ?>
                        </form>
                    </div>
                    <div class="table-wrap">
                        <?php if ($masterTab === 'bahan-baku'): ?>
                            <table class="master-table">
                                <thead><tr><th>ID Bahan</th><th>Bahan Baku</th><th>Kategori</th><th>Satuan</th><th>Stok Saat Ini</th><th>Stok Minimum</th><th>Harga Rata-rata</th><th>Lokasi</th><th>Status</th><th>Aksi</th></tr></thead>
                                <tbody>
                                <?php if (!$materials): ?><tr><td colspan="10" class="empty-cell">Belum ada data bahan baku<?= $masterSearch !== '' ? ' yang cocok dengan pencarian.' : '.' ?></td></tr><?php endif; ?>
                                <?php foreach ($materials as $item): ?>
                                    <?php $isLow = (float)$item['stok_saat_ini'] < (float)$item['stok_minimum']; ?>
                                    <tr>
                                        <td class="table-strong"><?= h($item['id_bahan']) ?></td><td class="table-strong"><?= h($item['nama_bahan']) ?></td>
                                        <td><?= h($item['kategori']) ?></td><td><?= h($item['satuan']) ?></td>
                                        <td><span class="<?= $isLow ? 'stock-low' : 'stock-ok' ?>"><?= h(formatQuantity($item['stok_saat_ini'])) ?></span></td>
                                        <td><?= h(formatQuantity($item['stok_minimum'])) ?></td>
                                        <td>Rp <?= number_format((float)$item['harga_rata_rata'], 0, ',', '.') ?></td>
                                        <td><?= h($item['lokasi_gudang'] ?: '-') ?></td>
                                        <td><span class="status-pill <?= (int)$item['status_aktif'] === 1 ? 'status-green' : 'status-amber' ?>"><?= (int)$item['status_aktif'] === 1 ? 'Aktif' : 'Tidak Aktif' ?></span></td>
                                        <td style="white-space: nowrap;">
                                            <a class="table-action" href="?page=master-bahan&amp;tab=bahan-baku&amp;action=edit&amp;id=<?= urlencode($item['id_bahan']) ?>">Edit</a>
                                            <form method="post" action="index.php?page=master-bahan&amp;tab=bahan-baku" style="display:inline-block; margin-left:8px;">
                                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['sia_csrf_token']) ?>">
                                                <input type="hidden" name="post_action" value="delete_material">
                                                <input type="hidden" name="id_bahan" value="<?= h($item['id_bahan']) ?>">
                                                <button type="button" class="table-action" style="color:#dc2626; background:none; border:none; padding:0; cursor:pointer; font:inherit;" onclick="confirmDeleteMaster(this.form, 'Hapus bahan baku?', 'Data <?= h(addslashes($item['nama_bahan'])) ?> yang dihapus tidak dapat dikembalikan.')">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <table class="master-table">
                                <thead><tr><th>ID Produk</th><th>Nama Produk</th><th>Varian</th><th>Satuan</th><th>Stok Saat Ini</th><th>Harga Jual</th><th>HPP / Unit</th><th>Status</th><th>Aksi</th></tr></thead>
                                <tbody>
                                <?php if (!$products): ?><tr><td colspan="9" class="empty-cell">Belum ada data barang jadi<?= $masterSearch !== '' ? ' yang cocok dengan pencarian.' : '.' ?></td></tr><?php endif; ?>
                                <?php foreach ($products as $item): ?>
                                    <tr>
                                        <td class="table-strong"><?= h($item['id_barang']) ?></td><td class="table-strong"><?= h($item['nama_produk']) ?></td>
                                        <td><?= h($item['varian'] ?: '-') ?></td><td><?= h($item['satuan']) ?></td>
                                        <td><?= number_format((int)$item['stok_saat_ini'], 0, ',', '.') ?></td>
                                        <td>Rp <?= number_format((float)$item['harga_jual'], 0, ',', '.') ?></td>
                                        <td>Rp <?= number_format((float)$item['hpp_per_unit'], 0, ',', '.') ?></td>
                                        <td><span class="status-pill <?= (int)$item['status_aktif'] === 1 ? 'status-green' : 'status-amber' ?>"><?= (int)$item['status_aktif'] === 1 ? 'Aktif' : 'Tidak Aktif' ?></span></td>
                                        <td style="white-space: nowrap;">
                                            <a class="table-action" href="?page=master-bahan&amp;tab=barang-jadi&amp;action=edit&amp;id=<?= urlencode($item['id_barang']) ?>">Edit</a>
                                            <form method="post" action="index.php?page=master-bahan&amp;tab=barang-jadi" style="display:inline-block; margin-left:8px;">
                                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['sia_csrf_token']) ?>">
                                                <input type="hidden" name="post_action" value="delete_product">
                                                <input type="hidden" name="id_barang" value="<?= h($item['id_barang']) ?>">
                                                <button type="button" class="table-action" style="color:#dc2626; background:none; border:none; padding:0; cursor:pointer; font:inherit;" onclick="confirmDeleteMaster(this.form, 'Hapus barang jadi?', 'Data <?= h(addslashes($item['nama_produk'])) ?> yang dihapus tidak dapat dikembalikan.')">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                    <p class="table-footnote">Total data: <?= number_format($masterTab === 'bahan-baku' ? $materialCount : $productCount, 0, ',', '.') ?>.</p>
                </section>
            <?php endif; ?>

            <script>
            function confirmDeleteMaster(form, title, message) {
                if (typeof showMfModal === 'function') {
                    showMfModal({
                        type: 'delete_confirm',
                        title: title,
                        message: message,
                        confirmText: 'Hapus',
                        cancelText: 'Batal',
                        onConfirm: function() {
                            form.dataset.confirmed = 'true';
                            form.submit();
                        }
                    });
                } else if (confirm(title + '\n' + message)) {
                    form.submit();
                }
            }
            </script>