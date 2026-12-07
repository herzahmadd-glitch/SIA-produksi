<?php
// Modul Penerimaan Barang Jadi (PR-3)
$pdo = getPDO();
$flash = flash();
$uid = (int) ($user['id_user'] ?? 0);

// Hanya hasil produksi yang telah lolos QC dan disetujui Manajer yang dapat diterima.
$orders = $pdo->query("
    SELECT pp.no_perintah, pp.id_barang, pp.qty_rencana, j.nama_produk, j.satuan,
           pm.qty_lolos,
           COALESCE((
               SELECT SUM(p2.qty_diterima)
               FROM penerimaan_barang_jadi p2
               WHERE p2.no_perintah = pp.no_perintah
                 AND p2.status_persetujuan IN ('Menunggu','Disetujui')
           ), 0) AS qty_sudah_diajukan
    FROM perintah_produksi pp
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    JOIN (
        SELECT no_perintah, MAX(id_pemeriksaan) AS id_pemeriksaan
        FROM pemeriksaan_mutu
        GROUP BY no_perintah
    ) last_qc ON last_qc.no_perintah = pp.no_perintah
    JOIN pemeriksaan_mutu pm ON pm.id_pemeriksaan = last_qc.id_pemeriksaan
    WHERE pp.status_produksi = 'Disetujui'
      AND pp.status_persetujuan = 'Disetujui'
      AND pm.hasil = 'Sesuai'
    ORDER BY pp.no_perintah DESC
")->fetchAll();

// Generate nomor PBJ-YYYYMM-XXXX
$prefix = 'PBJ-' . date('Ym') . '-';
$lastNo = $pdo->query("SELECT no_pbj FROM penerimaan_barang_jadi WHERE no_pbj LIKE '{$prefix}%' ORDER BY no_pbj DESC LIMIT 1")->fetchColumn();
$nextSeq = $lastNo ? ((int) substr($lastNo, -4) + 1) : 1;
$autoNoPbj = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        if ($uid <= 0) {
            throw new RuntimeException('Pengguna gudang tidak valid. Silakan login ulang.');
        }

        $noPerintah = trim($_POST['no_perintah'] ?? '');
        $qtyDiterima = (int) ($_POST['qty_diterima'] ?? 0);

        if ($noPerintah === '') {
            throw new RuntimeException('Pilih nomor perintah produksi terlebih dahulu.');
        }
        if ($qtyDiterima <= 0) {
            throw new RuntimeException('Qty barang jadi yang diterima harus lebih dari 0.');
        }

        $pdo->beginTransaction();

        $stmtOrd = $pdo->prepare("
            SELECT id_barang, status_produksi, status_persetujuan
            FROM perintah_produksi
            WHERE no_perintah = :no
            FOR UPDATE
        ");
        $stmtOrd->execute([':no' => $noPerintah]);
        $order = $stmtOrd->fetch();

        if (!$order) {
            throw new RuntimeException('Data perintah produksi tidak ditemukan.');
        }
        if ($order['status_produksi'] !== 'Disetujui' || $order['status_persetujuan'] !== 'Disetujui') {
            throw new RuntimeException('Penerimaan hanya dapat dibuat setelah hasil QC disetujui Manajer.');
        }

        $stmtQc = $pdo->prepare("
            SELECT hasil, qty_lolos
            FROM pemeriksaan_mutu
            WHERE no_perintah = :no
            ORDER BY id_pemeriksaan DESC
            LIMIT 1
        ");
        $stmtQc->execute([':no' => $noPerintah]);
        $qc = $stmtQc->fetch();
        if (!$qc || $qc['hasil'] !== 'Sesuai' || (int) $qc['qty_lolos'] <= 0) {
            throw new RuntimeException('Belum ada hasil QC terakhir yang sesuai dan memiliki jumlah lolos.');
        }

        $stmtUsed = $pdo->prepare("
            SELECT COALESCE(SUM(qty_diterima), 0)
            FROM penerimaan_barang_jadi
            WHERE no_perintah = :no
              AND status_persetujuan IN ('Menunggu','Disetujui')
        ");
        $stmtUsed->execute([':no' => $noPerintah]);
        $qtySudahDiajukan = (int) $stmtUsed->fetchColumn();
        $qtyTersedia = (int) $qc['qty_lolos'] - $qtySudahDiajukan;

        if ($qtyDiterima > $qtyTersedia) {
            throw new RuntimeException("Qty melebihi hasil QC yang masih tersedia. Sisa yang dapat diterima: {$qtyTersedia}.");
        }

        $pdo->prepare("
            INSERT INTO penerimaan_barang_jadi
                (no_pbj, tanggal, no_perintah, id_barang, qty_diterima, id_user_gudang, status_persetujuan)
            VALUES (:pbj, CURDATE(), :prd, :brg, :qty, :uid, 'Menunggu')
        ")->execute([
            ':pbj' => $autoNoPbj,
            ':prd' => $noPerintah,
            ':brg' => $order['id_barang'],
            ':qty' => $qtyDiterima,
            ':uid' => $uid
        ]);

        $pdo->commit();
        flash("Dokumen Penerimaan Barang Jadi {$autoNoPbj} berhasil dibuat dan menunggu persetujuan Manajer.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($e->getMessage(), 'error');
    }
    header('Location: index.php?page=penerimaan-barang-jadi');
    exit;
}

$receipts = $pdo->query("
    SELECT p.*, j.nama_produk, j.satuan
    FROM penerimaan_barang_jadi p
    JOIN barang_jadi j ON j.id_barang = p.id_barang
    ORDER BY p.tanggal DESC, p.no_pbj DESC
")->fetchAll();
?>

<div class="welcome-row">
    <div>
        <p class="eyebrow">SIA MBR / MODUL PR-3</p>
        <h1>Penerimaan Barang Jadi</h1>
        <p class="muted">Pencatatan hasil produksi yang telah lolos QC dan disetujui Manajer sebelum masuk stok gudang.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>

<section class="panel master-form-panel">
    <div class="panel-heading">
        <div>
            <h2>Buat Dokumen Penerimaan Barang Jadi (PBJ)</h2>
            <p>Qty penerimaan tidak boleh melebihi jumlah lolos QC yang belum pernah diajukan atau diterima.</p>
        </div>
    </div>
    <form method="post">
        <?= csrfField() ?>
        <div class="form-grid">
            <label class="form-field">
                <span>No. PBJ</span>
                <input type="text" class="form-control" value="<?= h($autoNoPbj) ?>" readonly>
            </label>
            <label class="form-field">
                <span>No. Perintah Produksi *</span>
                <select name="no_perintah" class="form-control" required>
                    <option value="">-- Pilih Perintah Produksi --</option>
                    <?php foreach ($orders as $o): ?>
                        <?php $sisa = max(0, (int) $o['qty_lolos'] - (int) $o['qty_sudah_diajukan']); ?>
                        <?php if ($sisa > 0): ?>
                            <option value="<?= h($o['no_perintah']) ?>"><?= h($o['no_perintah'] . ' - ' . $o['nama_produk'] . ' (Sisa QC: ' . $sisa . ' ' . $o['satuan'] . ')') ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="form-field">
                <span>Qty Barang Jadi Diterima *</span>
                <input type="number" name="qty_diterima" class="form-control" min="1" step="1" required placeholder="0">
            </label>
        </div>
        <div class="form-actions">
            <button type="submit" class="button button-primary">Simpan Penerimaan Barang</button>
        </div>
    </form>
</section>

<section class="panel table-panel">
    <div class="panel-heading"><div><h2>Daftar Dokumen Penerimaan Barang Jadi</h2></div></div>
    <div class="table-wrap">
        <table class="master-table">
            <thead><tr><th>No. PBJ</th><th>Tanggal</th><th>No. Perintah</th><th>Produk Jadi</th><th>Qty Diterima</th><th>Status Persetujuan</th></tr></thead>
            <tbody>
                <?php if (!$receipts): ?><tr><td colspan="6" class="empty-cell">Belum ada dokumen penerimaan barang jadi.</td></tr><?php endif; ?>
                <?php foreach ($receipts as $r): ?>
                    <tr>
                        <td class="table-strong"><?= h($r['no_pbj']) ?></td>
                        <td><?= h($r['tanggal']) ?></td>
                        <td><?= h($r['no_perintah']) ?></td>
                        <td class="table-strong"><?= h($r['nama_produk']) ?></td>
                        <td class="stock-ok">+ <?= number_format((int) $r['qty_diterima'], 0, ',', '.') ?> <?= h($r['satuan']) ?></td>
                        <td><span class="status-pill <?= $r['status_persetujuan'] === 'Disetujui' ? 'status-green' : ($r['status_persetujuan'] === 'Ditolak' ? 'status-amber' : 'status-blue') ?>"><?= h($r['status_persetujuan']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
