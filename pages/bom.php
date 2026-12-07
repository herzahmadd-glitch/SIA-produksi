<?php
/**
 * Modul BOM (Bill of Materials / resep produk): tabel bom + detail_bom.
 *
 * Aturan yang dijaga halaman ini:
 *  - Satu produk boleh punya beberapa versi, tetapi hanya SATU versi aktif.
 *    Mengaktifkan sebuah versi otomatis menonaktifkan versi aktif lainnya.
 *  - BOM yang sudah dipakai perintah produksi tidak boleh diubah resepnya
 *    (produk, versi, komponen). Hanya status aktif yang bisa diubah; untuk
 *    perubahan resep buat versi baru (tombol "Salin sebagai versi baru").
 *  - BOM yang sudah dipakai tidak bisa dihapus; nonaktifkan saja.
 *  - Satuan komponen selalu mengikuti satuan di master bahan.
 */

$action = $_GET['action'] ?? 'list';
if (!in_array($action, ['list', 'add', 'edit', 'view'], true)) {
    $action = 'list';
}
$bomId = (int) ($_GET['id'] ?? 0);
$copyId = (int) ($_GET['copy'] ?? 0);
$formError = null;
$form = null;
$formLines = [];
$loadError = null;

function bomUsedCount(PDO $pdo, int $idBom): int
{
    $s = $pdo->prepare('SELECT COUNT(*) FROM perintah_produksi WHERE id_bom = :id');
    $s->execute([':id' => $idBom]);
    return (int) $s->fetchColumn();
}

/** Nonaktifkan versi aktif lain milik produk yang sama; kembalikan jumlah yang dinonaktifkan. */
function bomDeactivateOthers(PDO $pdo, int $idBom, string $idBarang): int
{
    $s = $pdo->prepare('UPDATE bom SET status_aktif = 0 WHERE id_barang = :b AND id_bom <> :i AND status_aktif = 1');
    $s->execute([':b' => $idBarang, ':i' => $idBom]);
    return $s->rowCount();
}

function bomLoadLines(PDO $pdo, int $idBom): array
{
    $s = $pdo->prepare('SELECT id_bahan, qty_per_batch AS qty FROM detail_bom WHERE id_bom = :id ORDER BY id_detail');
    $s->execute([':id' => $idBom]);
    return $s->fetchAll();
}

function bomLineRow(array $materials, array $line = [], bool $readonly = false): string
{
    $sel = (string) ($line['id_bahan'] ?? '');
    $qty = $line['qty'] ?? '';
    if ($qty !== '' && is_numeric($qty)) {
        $qty = rtrim(rtrim(number_format((float) $qty, 3, '.', ''), '0'), '.');
    }
    $html = '<tr class="bom-line"><td><select name="bahan[]" class="form-control line-bahan"><option value="">Pilih bahan</option>';
    foreach ($materials as $m) {
        $html .= '<option value="' . h($m['id_bahan']) . '" data-satuan="' . h($m['satuan']) . '" data-harga="' . h($m['harga_rata_rata']) . '"'
            . ($sel === $m['id_bahan'] ? ' selected' : '') . '>' . h($m['id_bahan'] . ' – ' . $m['nama_bahan']) . '</option>';
    }
    $html .= '</select></td><td><input type="number" class="form-control line-qty" name="qty[]" min="0.001" step="0.001" value="' . h($qty) . '" placeholder="0"></td>'
        . '<td class="line-unit">-</td><td class="line-sub">Rp 0</td>'
        . '<td><button type="button" class="button button-ghost line-remove">Hapus</button></td></tr>';
    return $html;
}

// ---------------------------------------------------------------- POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = $_POST['post_action'] ?? '';
    try {
        verifyCsrf();
        $pdo = getPDO();

        if ($postAction === 'save_bom') {
            $mode = ($_POST['form_mode'] ?? '') === 'update' ? 'update' : 'create';
            $idBom = (int) ($_POST['id_bom'] ?? 0);
            $action = $mode === 'update' ? 'edit' : 'add';
            $bomId = $idBom;

            $form = [
                'id_bom' => $idBom,
                'id_barang' => trim((string) ($_POST['id_barang'] ?? '')),
                'versi' => trim((string) ($_POST['versi'] ?? '')),
                'tanggal_berlaku' => trim((string) ($_POST['tanggal_berlaku'] ?? '')),
                'status_aktif' => (($_POST['status_aktif'] ?? '1') === '0') ? 0 : 1,
            ];
            $formLines = [];
            $rawB = is_array($_POST['bahan'] ?? null) ? $_POST['bahan'] : [];
            $rawQ = is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [];
            foreach ($rawB as $i => $b) {
                $b = trim((string) $b);
                $q = trim((string) ($rawQ[$i] ?? ''));
                if ($b === '' && $q === '') {
                    continue;
                }
                $formLines[] = ['id_bahan' => $b, 'qty' => $q];
            }

            $used = 0;
            if ($mode === 'update') {
                $cur = $pdo->prepare('SELECT * FROM bom WHERE id_bom = :id');
                $cur->execute([':id' => $idBom]);
                $existing = $cur->fetch();
                if (!$existing) {
                    throw new RuntimeException('BOM yang akan diubah tidak ditemukan.');
                }
                $used = bomUsedCount($pdo, $idBom);
            }

            if ($mode === 'update' && $used > 0) {
                // BOM terpakai: hanya status aktif yang boleh berubah.
                $pdo->beginTransaction();
                $upd = $pdo->prepare('UPDATE bom SET status_aktif = :s WHERE id_bom = :id');
                $upd->execute([':s' => $form['status_aktif'], ':id' => $idBom]);
                $off = $form['status_aktif'] ? bomDeactivateOthers($pdo, $idBom, $existing['id_barang']) : 0;
                $pdo->commit();
                flash('Status BOM diperbarui. Resep tidak diubah karena BOM sudah dipakai perintah produksi.' . ($off ? " $off versi aktif lain dinonaktifkan." : ''));
                header('Location: index.php?page=bom&action=view&id=' . $idBom);
                exit;
            }

            // --- validasi penuh
            $barang = $pdo->prepare('SELECT status_aktif FROM barang_jadi WHERE id_barang = :id');
            $barang->execute([':id' => $form['id_barang']]);
            $barangRow = $barang->fetch();
            if ($form['id_barang'] === '' || !$barangRow) {
                throw new RuntimeException('Pilih produk yang valid.');
            }
            if ($mode === 'create' && (int) $barangRow['status_aktif'] !== 1) {
                throw new RuntimeException('Produk tidak aktif tidak bisa diberi BOM baru.');
            }
            if ($form['versi'] === '' || strlen($form['versi']) > 10) {
                throw new RuntimeException('Versi wajib diisi (maksimal 10 karakter), contoh: 1.0');
            }
            $dt = DateTime::createFromFormat('Y-m-d', $form['tanggal_berlaku']);
            if (!$dt || $dt->format('Y-m-d') !== $form['tanggal_berlaku']) {
                throw new RuntimeException('Tanggal berlaku tidak valid.');
            }
            if (!$formLines) {
                throw new RuntimeException('BOM harus memiliki minimal satu komponen bahan.');
            }

            $matMap = [];
            foreach ($pdo->query('SELECT id_bahan, nama_bahan, satuan, status_aktif FROM bahan_baku') as $m) {
                $matMap[$m['id_bahan']] = $m;
            }
            $clean = [];
            $seen = [];
            foreach ($formLines as $n => $ln) {
                $row = $n + 1;
                if ($ln['id_bahan'] === '' || !isset($matMap[$ln['id_bahan']])) {
                    throw new RuntimeException("Baris $row: pilih bahan yang valid.");
                }
                $mat = $matMap[$ln['id_bahan']];
                if ((int) $mat['status_aktif'] !== 1) {
                    throw new RuntimeException("Baris $row: bahan {$mat['nama_bahan']} tidak aktif.");
                }
                if (isset($seen[$ln['id_bahan']])) {
                    throw new RuntimeException("Baris $row: bahan {$mat['nama_bahan']} dipilih lebih dari sekali.");
                }
                if (!is_numeric($ln['qty']) || (float) $ln['qty'] <= 0 || (float) $ln['qty'] >= 1000000000) {
                    throw new RuntimeException("Baris $row: jumlah per batch harus lebih dari 0.");
                }
                $seen[$ln['id_bahan']] = true;
                $clean[] = ['id_bahan' => $ln['id_bahan'], 'qty' => round((float) $ln['qty'], 3), 'satuan' => $mat['satuan']];
            }

            // --- simpan (satu transaksi)
            $pdo->beginTransaction();
            if ($mode === 'create') {
                $ins = $pdo->prepare('INSERT INTO bom (id_barang, versi, tanggal_berlaku, status_aktif) VALUES (:b, :v, :t, :s)');
                $ins->execute([':b' => $form['id_barang'], ':v' => $form['versi'], ':t' => $form['tanggal_berlaku'], ':s' => $form['status_aktif']]);
                $idBom = (int) $pdo->lastInsertId();
            } else {
                $upd = $pdo->prepare('UPDATE bom SET id_barang = :b, versi = :v, tanggal_berlaku = :t, status_aktif = :s WHERE id_bom = :id');
                $upd->execute([':b' => $form['id_barang'], ':v' => $form['versi'], ':t' => $form['tanggal_berlaku'], ':s' => $form['status_aktif'], ':id' => $idBom]);
                $pdo->prepare('DELETE FROM detail_bom WHERE id_bom = :id')->execute([':id' => $idBom]);
            }
            $insD = $pdo->prepare('INSERT INTO detail_bom (id_bom, id_bahan, qty_per_batch, satuan) VALUES (:i, :b, :q, :s)');
            foreach ($clean as $c) {
                $insD->execute([':i' => $idBom, ':b' => $c['id_bahan'], ':q' => $c['qty'], ':s' => $c['satuan']]);
            }
            $off = $form['status_aktif'] ? bomDeactivateOthers($pdo, $idBom, $form['id_barang']) : 0;
            $pdo->commit();

            flash(($mode === 'create' ? 'BOM berhasil dibuat.' : 'BOM berhasil diperbarui.') . ($off ? " $off versi aktif lain untuk produk ini dinonaktifkan." : ''));
            header('Location: index.php?page=bom&action=view&id=' . $idBom);
            exit;
        }

        if ($postAction === 'toggle_bom') {
            $idBom = (int) ($_POST['id_bom'] ?? 0);
            $cur = $pdo->prepare('SELECT id_bom, id_barang, status_aktif FROM bom WHERE id_bom = :id');
            $cur->execute([':id' => $idBom]);
            $row = $cur->fetch();
            if (!$row) {
                throw new RuntimeException('BOM tidak ditemukan.');
            }
            $new = (int) $row['status_aktif'] === 1 ? 0 : 1;
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE bom SET status_aktif = :s WHERE id_bom = :id')->execute([':s' => $new, ':id' => $idBom]);
            $off = $new ? bomDeactivateOthers($pdo, $idBom, $row['id_barang']) : 0;
            $pdo->commit();
            flash($new ? 'BOM diaktifkan.' . ($off ? " $off versi aktif lain dinonaktifkan." : '') : 'BOM dinonaktifkan.');
            header('Location: ' . (($_POST['back'] ?? '') === 'view' ? 'index.php?page=bom&action=view&id=' . $idBom : 'index.php?page=bom'));
            exit;
        }

        if ($postAction === 'delete_bom') {
            $idBom = (int) ($_POST['id_bom'] ?? 0);
            $action = 'view';
            $bomId = $idBom;
            if (bomUsedCount($pdo, $idBom) > 0) {
                throw new RuntimeException('BOM sudah dipakai perintah produksi dan tidak bisa dihapus. Nonaktifkan saja.');
            }
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM detail_bom WHERE id_bom = :id')->execute([':id' => $idBom]);
            $pdo->prepare('DELETE FROM bom WHERE id_bom = :id')->execute([':id' => $idBom]);
            $pdo->commit();
            flash('BOM berhasil dihapus.');
            header('Location: index.php?page=bom');
            exit;
        }

        throw new RuntimeException('Aksi formulir tidak dikenali.');
    } catch (PDOException $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $formError = ((int) ($e->errorInfo[1] ?? 0) === 1062)
            ? 'Versi "' . ($form['versi'] ?? '') . '" sudah ada untuk produk ini. Gunakan nomor versi lain.'
            : 'MySQL menolak penyimpanan: ' . $e->getMessage();
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $formError = $e->getMessage() !== '' ? $e->getMessage() : 'Terjadi kesalahan saat memproses formulir.';
    }
}

// ---------------------------------------------------------------- DATA TAMPILAN
$flashMsg = flash();
$boms = [];
$stats = ['total' => 0, 'aktif' => 0, 'tanpa_bom' => 0];
$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = $_GET['status'] ?? '';
if (!in_array($statusFilter, ['', 'aktif', 'nonaktif'], true)) {
    $statusFilter = '';
}
$bomRow = null;
$bomLines = [];
$usedCount = 0;
$batchMax = null;
$totalEst = 0.0;
$products = [];
$materials = [];

try {
    $pdo = getPDO();

    if ($action === 'list') {
        $stats['total'] = (int) $pdo->query('SELECT COUNT(*) FROM bom')->fetchColumn();
        $stats['aktif'] = (int) $pdo->query('SELECT COUNT(*) FROM bom WHERE status_aktif = 1')->fetchColumn();
        $stats['tanpa_bom'] = (int) $pdo->query(
            'SELECT COUNT(*) FROM barang_jadi bj WHERE bj.status_aktif = 1
             AND NOT EXISTS (SELECT 1 FROM bom b WHERE b.id_barang = bj.id_barang AND b.status_aktif = 1)'
        )->fetchColumn();

        $like = '%' . $search . '%';
        $st = $pdo->prepare(
            "SELECT b.id_bom, b.id_barang, bj.nama_produk, bj.varian, b.versi, b.tanggal_berlaku, b.status_aktif,
                    (SELECT COUNT(*) FROM detail_bom d WHERE d.id_bom = b.id_bom) AS jml_komponen,
                    (SELECT COALESCE(SUM(d.qty_per_batch * bb.harga_rata_rata), 0)
                       FROM detail_bom d JOIN bahan_baku bb ON bb.id_bahan = d.id_bahan
                      WHERE d.id_bom = b.id_bom) AS estimasi,
                    (SELECT COUNT(*) FROM perintah_produksi p WHERE p.id_bom = b.id_bom) AS dipakai
             FROM bom b JOIN barang_jadi bj ON bj.id_barang = b.id_barang
             WHERE (:q1 = '%%' OR bj.nama_produk LIKE :q2 OR b.versi LIKE :q3 OR bj.id_barang LIKE :q4)
               AND (:s1 = '' OR (:s2 = 'aktif' AND b.status_aktif = 1) OR (:s3 = 'nonaktif' AND b.status_aktif = 0))
             ORDER BY bj.nama_produk ASC, b.tanggal_berlaku DESC, b.versi DESC"
        );
        $st->execute([':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like,
                      ':s1' => $statusFilter, ':s2' => $statusFilter, ':s3' => $statusFilter]);
        $boms = $st->fetchAll();
    }

    if ($action === 'view' || ($action === 'edit' && $form === null)) {
        $st = $pdo->prepare(
            'SELECT b.*, bj.nama_produk, bj.varian, bj.satuan AS satuan_produk
             FROM bom b JOIN barang_jadi bj ON bj.id_barang = b.id_barang WHERE b.id_bom = :id'
        );
        $st->execute([':id' => $bomId]);
        $bomRow = $st->fetch() ?: null;
        if (!$bomRow) {
            $loadError = 'BOM tidak ditemukan.';
            $action = 'list';
        } else {
            $usedCount = bomUsedCount($pdo, $bomId);
        }
    }

    if ($action === 'view' && $bomRow) {
        $st = $pdo->prepare(
            'SELECT d.id_bahan, bb.nama_bahan, d.qty_per_batch, d.satuan, bb.harga_rata_rata, bb.stok_saat_ini, bb.status_aktif
             FROM detail_bom d JOIN bahan_baku bb ON bb.id_bahan = d.id_bahan
             WHERE d.id_bom = :id ORDER BY d.id_detail'
        );
        $st->execute([':id' => $bomId]);
        $bomLines = $st->fetchAll();
        foreach ($bomLines as $ln) {
            $totalEst += (float) $ln['qty_per_batch'] * (float) $ln['harga_rata_rata'];
            if ((float) $ln['qty_per_batch'] > 0) {
                $n = (int) floor((float) $ln['stok_saat_ini'] / (float) $ln['qty_per_batch']);
                $batchMax = $batchMax === null ? $n : min($batchMax, $n);
            }
        }
    }

    if (in_array($action, ['add', 'edit'], true)) {
        $products = $pdo->query('SELECT id_barang, nama_produk, varian, status_aktif FROM barang_jadi ORDER BY nama_produk')->fetchAll();
        $materials = $pdo->query('SELECT id_bahan, nama_bahan, satuan, harga_rata_rata FROM bahan_baku WHERE status_aktif = 1 ORDER BY nama_bahan')->fetchAll();

        if ($form === null) {
            if ($action === 'edit' && $bomRow) {
                $form = ['id_bom' => (int) $bomRow['id_bom'], 'id_barang' => $bomRow['id_barang'], 'versi' => $bomRow['versi'],
                         'tanggal_berlaku' => $bomRow['tanggal_berlaku'], 'status_aktif' => (int) $bomRow['status_aktif']];
                $formLines = bomLoadLines($pdo, $bomId);
            } else {
                $form = ['id_bom' => 0, 'id_barang' => '', 'versi' => '1.0', 'tanggal_berlaku' => date('Y-m-d'), 'status_aktif' => 1];
                if ($copyId > 0) {
                    $c = $pdo->prepare('SELECT id_barang, versi FROM bom WHERE id_bom = :id');
                    $c->execute([':id' => $copyId]);
                    if ($src = $c->fetch()) {
                        $form['id_barang'] = $src['id_barang'];
                        $form['versi'] = '';
                        $formLines = bomLoadLines($pdo, $copyId);
                        $copyNote = 'Komponen disalin dari BOM versi ' . $src['versi'] . '. Isi nomor versi baru, ubah komponen bila perlu, lalu simpan.';
                    }
                }
            }
        } elseif ($action === 'edit' && !$bomRow) {
            $st = $pdo->prepare('SELECT * FROM bom WHERE id_bom = :id');
            $st->execute([':id' => $bomId]);
            $bomRow = $st->fetch() ?: null;
            $usedCount = $bomRow ? bomUsedCount($pdo, $bomId) : 0;
        }
        if (!$formLines) {
            $formLines = [['id_bahan' => '', 'qty' => '']];
        }
    }
} catch (PDOException $e) {
    $loadError = 'Data BOM gagal dimuat: ' . $e->getMessage();
    $action = 'list';
}

$bomTitle = ['list' => 'Bill of Materials', 'view' => 'Detail BOM', 'add' => 'Buat BOM Baru', 'edit' => 'Edit BOM'][$action];
$locked = ($action === 'edit' && $usedCount > 0);
?>
<section class="welcome-row">
    <div>
        <p class="eyebrow">SIA MBR / PRODUKSI</p>
        <h1><?= h($bomTitle) ?><?= ($action === 'view' && $bomRow) ? ' – ' . h($bomRow['nama_produk']) . ' v' . h($bomRow['versi']) : '' ?></h1>
        <p class="muted">Resep (komposisi bahan per batch) untuk setiap produk jadi. Dipakai saat membuat perintah produksi.</p>
    </div>
    <?php if ($action === 'list'): ?>
        <a class="button button-primary" href="?page=bom&amp;action=add">+ Buat BOM</a>
    <?php else: ?>
        <a class="button button-secondary" href="?page=bom">Kembali ke daftar</a>
    <?php endif; ?>
</section>

<?php if ($flashMsg): ?><div class="alert alert-<?= $flashMsg['type'] === 'error' ? 'error' : 'success' ?>" role="status"><?= h($flashMsg['message']) ?></div><?php endif; ?>
<?php if ($formError): ?><div class="alert alert-error" role="alert"><?= h($formError) ?></div><?php endif; ?>
<?php if ($loadError): ?><div class="alert alert-error" role="alert"><?= h($loadError) ?></div><?php endif; ?>

<?php if ($action === 'list'): ?>
    <section class="master-stats">
        <article class="master-stat"><span>Total BOM</span><strong><?= number_format($stats['total'], 0, ',', '.') ?></strong><small>Semua versi resep</small></article>
        <article class="master-stat"><span>BOM Aktif</span><strong><?= number_format($stats['aktif'], 0, ',', '.') ?></strong><small>Maksimal satu per produk</small></article>
        <article class="master-stat"><span>Produk Aktif Tanpa BOM Aktif</span><strong><?= number_format($stats['tanpa_bom'], 0, ',', '.') ?></strong><small>Belum bisa dibuatkan perintah produksi</small></article>
    </section>

    <section class="panel master-table-panel">
        <div class="master-toolbar">
            <div><h2>Daftar BOM</h2><p class="muted">Estimasi biaya memakai harga rata-rata bahan saat ini, bukan HPP final.</p></div>
            <form class="search-form" method="get" action="index.php">
                <input type="hidden" name="page" value="bom">
                <select class="form-control search-input" name="status" aria-label="Filter status" style="max-width:130px">
                    <option value="">Semua status</option>
                    <option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="nonaktif" <?= $statusFilter === 'nonaktif' ? 'selected' : '' ?>>Tidak aktif</option>
                </select>
                <input class="form-control search-input" type="search" name="q" value="<?= h($search) ?>" placeholder="Cari produk atau versi...">
                <button class="button button-secondary" type="submit">Cari</button>
                <?php if ($search !== '' || $statusFilter !== ''): ?><a class="button button-ghost" href="?page=bom">Reset</a><?php endif; ?>
            </form>
        </div>
        <div class="table-wrap">
            <table class="master-table">
                <thead><tr><th>Produk</th><th>Versi</th><th>Berlaku</th><th>Komponen</th><th>Estimasi Bahan / Batch</th><th>Dipakai</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php if (!$boms): ?><tr><td colspan="8" class="empty-cell">Belum ada BOM<?= ($search !== '' || $statusFilter !== '') ? ' yang cocok dengan filter.' : '. Klik "Buat BOM" untuk membuat resep pertama.' ?></td></tr><?php endif; ?>
                <?php foreach ($boms as $b): ?>
                    <tr>
                        <td class="table-strong"><?= h($b['nama_produk']) ?><?= $b['varian'] ? ' <small class="muted">' . h($b['varian']) . '</small>' : '' ?><br><small class="muted"><?= h($b['id_barang']) ?></small></td>
                        <td class="table-strong">v<?= h($b['versi']) ?></td>
                        <td><?= h(date('d M Y', strtotime($b['tanggal_berlaku']))) ?></td>
                        <td><?= (int) $b['jml_komponen'] ?> bahan</td>
                        <td><?= h(formatRupiah($b['estimasi'])) ?></td>
                        <td><?= (int) $b['dipakai'] > 0 ? (int) $b['dipakai'] . ' perintah' : '–' ?></td>
                        <td><span class="status-pill <?= (int) $b['status_aktif'] === 1 ? 'status-green' : 'status-amber' ?>"><?= (int) $b['status_aktif'] === 1 ? 'Aktif' : 'Tidak Aktif' ?></span></td>
                        <td class="row-actions">
                            <a class="table-action" href="?page=bom&amp;action=view&amp;id=<?= (int) $b['id_bom'] ?>">Lihat</a>
                            <a class="table-action" href="?page=bom&amp;action=edit&amp;id=<?= (int) $b['id_bom'] ?>">Edit</a>
                            <form method="post" action="index.php?page=bom" class="inline-form">
                                <?= csrfField() ?><input type="hidden" name="post_action" value="toggle_bom"><input type="hidden" name="id_bom" value="<?= (int) $b['id_bom'] ?>">
                                <button type="submit" class="table-action link-button"><?= (int) $b['status_aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="table-footnote">BOM yang sudah dipakai perintah produksi tidak dapat diubah resepnya atau dihapus. Untuk perubahan resep, salin sebagai versi baru dari halaman detail.</p>
    </section>

<?php elseif ($action === 'view' && $bomRow): ?>
    <section class="master-stats">
        <article class="master-stat"><span>Status</span><strong style="font-size:18px"><?= (int) $bomRow['status_aktif'] === 1 ? 'Aktif' : 'Tidak Aktif' ?></strong><small>Berlaku sejak <?= h(date('d M Y', strtotime($bomRow['tanggal_berlaku']))) ?></small></article>
        <article class="master-stat"><span>Estimasi Bahan / Batch</span><strong style="font-size:20px"><?= h(formatRupiah($totalEst)) ?></strong><small>Harga rata-rata bahan saat ini</small></article>
        <article class="master-stat"><span>Stok Cukup untuk</span><strong><?= $batchMax === null ? '–' : number_format($batchMax, 0, ',', '.') ?></strong><small>batch, menurut stok bahan saat ini</small></article>
    </section>

    <section class="panel master-table-panel">
        <div class="master-toolbar">
            <div><h2>Komponen Resep</h2><p class="muted"><?= h($bomRow['nama_produk']) ?> <?= h($bomRow['varian'] ?? '') ?> · versi <?= h($bomRow['versi']) ?> · dipakai <?= (int) $usedCount ?> perintah produksi</p></div>
            <div class="row-actions">
                <a class="button button-secondary" href="?page=bom&amp;action=add&amp;copy=<?= (int) $bomRow['id_bom'] ?>">Salin sebagai versi baru</a>
                <a class="button button-secondary" href="?page=bom&amp;action=edit&amp;id=<?= (int) $bomRow['id_bom'] ?>">Edit</a>
                <form method="post" action="index.php?page=bom&amp;action=view&amp;id=<?= (int) $bomRow['id_bom'] ?>" class="inline-form">
                    <?= csrfField() ?><input type="hidden" name="post_action" value="toggle_bom"><input type="hidden" name="back" value="view"><input type="hidden" name="id_bom" value="<?= (int) $bomRow['id_bom'] ?>">
                    <button type="submit" class="button button-secondary"><?= (int) $bomRow['status_aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                </form>
                <?php if ($usedCount === 0): ?>
                    <form method="post" action="index.php?page=bom&amp;action=view&amp;id=<?= (int) $bomRow['id_bom'] ?>" class="inline-form" onsubmit="return confirm('Hapus BOM ini beserta seluruh komponennya?');">
                        <?= csrfField() ?><input type="hidden" name="post_action" value="delete_bom"><input type="hidden" name="id_bom" value="<?= (int) $bomRow['id_bom'] ?>">
                        <button type="submit" class="button button-danger">Hapus</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <div class="table-wrap">
            <table class="master-table">
                <thead><tr><th>Bahan</th><th>Qty / Batch</th><th>Satuan</th><th>Harga Rata-rata</th><th>Subtotal</th><th>Stok Saat Ini</th></tr></thead>
                <tbody>
                <?php foreach ($bomLines as $ln): $sub = (float) $ln['qty_per_batch'] * (float) $ln['harga_rata_rata']; $short = (float) $ln['stok_saat_ini'] < (float) $ln['qty_per_batch']; ?>
                    <tr>
                        <td class="table-strong"><?= h($ln['nama_bahan']) ?> <small class="muted"><?= h($ln['id_bahan']) ?></small><?= (int) $ln['status_aktif'] === 0 ? ' <span class="status-pill status-amber">Bahan nonaktif</span>' : '' ?></td>
                        <td><?= h(formatQuantity($ln['qty_per_batch'])) ?></td>
                        <td><?= h($ln['satuan']) ?></td>
                        <td><?= h(formatRupiah($ln['harga_rata_rata'])) ?></td>
                        <td><?= h(formatRupiah($sub)) ?></td>
                        <td><span class="<?= $short ? 'stock-low' : 'stock-ok' ?>"><?= h(formatQuantity($ln['stok_saat_ini'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="4" style="text-align:right" class="table-strong">Total estimasi bahan per batch</td><td class="table-strong"><?= h(formatRupiah($totalEst)) ?></td><td></td></tr></tfoot>
            </table>
        </div>
        <?php if ($usedCount > 0): ?><p class="table-footnote">BOM ini sudah dipakai perintah produksi, sehingga resepnya dikunci dan tidak dapat dihapus. Gunakan "Salin sebagai versi baru" untuk perubahan resep.</p><?php endif; ?>
    </section>

<?php elseif (in_array($action, ['add', 'edit'], true) && $form !== null): ?>
    <section class="panel master-form-panel">
        <div class="panel-heading">
            <div><h2><?= h($bomTitle) ?></h2><p class="muted">Tentukan produk, versi, dan komposisi bahan untuk satu batch produksi.</p></div>
        </div>
        <?php if (!empty($copyNote)): ?><div class="alert alert-success"><?= h($copyNote) ?></div><?php endif; ?>
        <?php if ($locked): ?><div class="alert alert-error">BOM ini sudah dipakai <?= (int) $usedCount ?> perintah produksi. Hanya status yang dapat diubah. Untuk mengubah resep, <a class="text-link" href="?page=bom&amp;action=add&amp;copy=<?= (int) $form['id_bom'] ?>">buat versi baru</a>.</div><?php endif; ?>

        <form method="post" action="index.php?page=bom&amp;action=<?= $action ?><?= $action === 'edit' ? '&amp;id=' . (int) $form['id_bom'] : '' ?>">
            <?= csrfField() ?>
            <input type="hidden" name="post_action" value="save_bom">
            <input type="hidden" name="form_mode" value="<?= $action === 'edit' ? 'update' : 'create' ?>">
            <input type="hidden" name="id_bom" value="<?= (int) $form['id_bom'] ?>">
            <div class="form-grid">
                <label class="form-field"><span>Produk *</span>
                    <select class="form-control" name="id_barang" required <?= $locked ? 'disabled' : '' ?>>
                        <option value="">Pilih produk</option>
                        <?php foreach ($products as $p): if ((int) $p['status_aktif'] !== 1 && $p['id_barang'] !== $form['id_barang']) continue; ?>
                            <option value="<?= h($p['id_barang']) ?>" <?= $form['id_barang'] === $p['id_barang'] ? 'selected' : '' ?>><?= h($p['id_barang'] . ' – ' . $p['nama_produk'] . ($p['varian'] ? ' ' . $p['varian'] : '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field"><span>Versi *</span><input class="form-control" name="versi" maxlength="10" required value="<?= h($form['versi']) ?>" placeholder="Contoh: 1.0" <?= $locked ? 'readonly' : '' ?>></label>
                <label class="form-field"><span>Tanggal Berlaku *</span><input class="form-control" type="date" name="tanggal_berlaku" required value="<?= h($form['tanggal_berlaku']) ?>" <?= $locked ? 'readonly' : '' ?>></label>
                <label class="form-field"><span>Status</span>
                    <select class="form-control" name="status_aktif">
                        <option value="1" <?= (int) $form['status_aktif'] === 1 ? 'selected' : '' ?>>Aktif</option>
                        <option value="0" <?= (int) $form['status_aktif'] === 0 ? 'selected' : '' ?>>Tidak Aktif</option>
                    </select>
                </label>
            </div>

            <?php if (!$locked): ?>
                <h3 class="bom-subtitle">Komponen Bahan per Batch</h3>
                <div class="table-wrap">
                    <table class="master-table bom-lines">
                        <thead><tr><th style="width:45%">Bahan</th><th>Qty / Batch</th><th>Satuan</th><th>Estimasi Biaya</th><th></th></tr></thead>
                        <tbody id="bom-lines-body">
                            <?php foreach ($formLines as $ln) echo bomLineRow($materials, $ln); ?>
                        </tbody>
                        <tfoot><tr><td colspan="3" style="text-align:right" class="table-strong">Total estimasi bahan per batch</td><td class="table-strong" id="bom-total">Rp 0</td><td></td></tr></tfoot>
                    </table>
                </div>
                <button type="button" class="button button-secondary" id="bom-add-line" style="margin-top:12px">+ Tambah Bahan</button>
                <template id="bom-line-template"><?= bomLineRow($materials) ?></template>
                <p class="form-help">Hanya bahan aktif yang muncul. Satuan mengikuti master bahan. Jika status diset Aktif, versi aktif lain untuk produk yang sama otomatis dinonaktifkan.</p>
            <?php endif; ?>

            <div class="form-actions">
                <a class="button button-secondary" href="<?= $action === 'edit' ? '?page=bom&amp;action=view&amp;id=' . (int) $form['id_bom'] : '?page=bom' ?>">Batal</a>
                <button class="button button-primary" type="submit">Simpan BOM</button>
            </div>
        </form>
    </section>

    <?php if (!$locked): ?>
    <script>
    (function () {
        var body = document.getElementById('bom-lines-body');
        var tpl = document.getElementById('bom-line-template');
        var totalEl = document.getElementById('bom-total');
        function rp(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
        function refresh() {
            var total = 0;
            body.querySelectorAll('tr.bom-line').forEach(function (tr) {
                var opt = tr.querySelector('.line-bahan').selectedOptions[0];
                var qty = parseFloat(tr.querySelector('.line-qty').value) || 0;
                var harga = opt && opt.dataset.harga ? parseFloat(opt.dataset.harga) : 0;
                tr.querySelector('.line-unit').textContent = opt && opt.dataset.satuan ? opt.dataset.satuan : '-';
                var sub = qty * harga; total += sub;
                tr.querySelector('.line-sub').textContent = rp(sub);
            });
            totalEl.textContent = rp(total);
        }
        document.getElementById('bom-add-line').addEventListener('click', function () {
            body.appendChild(tpl.content.cloneNode(true)); refresh();
        });
        body.addEventListener('change', refresh);
        body.addEventListener('input', refresh);
        body.addEventListener('click', function (e) {
            if (!e.target.classList.contains('line-remove')) return;
            var rows = body.querySelectorAll('tr.bom-line');
            if (rows.length > 1) { e.target.closest('tr').remove(); }
            else { rows[0].querySelector('.line-bahan').value = ''; rows[0].querySelector('.line-qty').value = ''; }
            refresh();
        });
        refresh();
    })();
    </script>
    <?php endif; ?>
<?php endif; ?>
