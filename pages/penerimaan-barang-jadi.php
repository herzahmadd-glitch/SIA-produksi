<?php
// Modul Penerimaan Barang Jadi (PR-3)
$pdo = getPDO();
$flash = flash();

$orders = $pdo->query("
    SELECT pp.no_perintah, pp.id_barang, pp.qty_rencana, j.nama_produk, j.satuan
    FROM perintah_produksi pp
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    WHERE pp.status_produksi IN ('Berjalan', 'Pemeriksaan Mutu', 'Disetujui')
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
        $noPbj       = trim($_POST['no_pbj'] ?? $autoNoPbj);
        $noPerintah  = trim($_POST['no_perintah'] ?? '');
        $qtyDiterima = (int) ($_POST['qty_diterima'] ?? 0);

        if ($noPerintah === '') {
            throw new RuntimeException('Pilih nomor perintah produksi terlebih dahulu.');
        }
        if ($qtyDiterima <= 0) {
            throw new RuntimeException('Qty barang jadi yang diterima harus lebih dari 0.');
        }

        $stmtOrd = $pdo->prepare("SELECT id_barang FROM perintah_produksi WHERE no_perintah = :no");
        $stmtOrd->execute([':no' => $noPerintah]);
        $idBarang = $stmtOrd->fetchColumn();
        if (!$idBarang) {
            throw new RuntimeException('Data perintah produksi tidak ditemukan.');
        }

        $pdo->prepare("
            INSERT INTO penerimaan_barang_jadi (no_pbj, tanggal_terima, no_perintah, id_barang, qty_diterima, status_persetujuan)
            VALUES (:pbj, CURDATE(), :prd, :brg, :qty, 'Menunggu')
        ")->execute([
            ':pbj' => $noPbj,
            ':prd' => $noPerintah,
            ':brg' => $idBarang,
            ':qty' => $qtyDiterima
        ]);

        flash("Dokumen Penerimaan Barang Jadi {$noPbj} berhasil dibuat (menunggu persetujuan Manajer Produksi).");
    } catch (Throwable $e) {
        flash($e->getMessage(), 'error');
    }
    header('Location: index.php?page=penerimaan-barang');
    exit;
}

$receipts = $pdo->query("
    SELECT p.*, j.nama_produk, j.satuan
    FROM penerimaan_barang_jadi p
    JOIN barang_jadi j ON j.id_barang = p.id_barang
    ORDER BY p.no_pbj DESC
")->fetchAll();
?>

<div class="welcome-row">
    <div>
        <p class="eyebrow">SIA MBR / MODUL PR-3</p>
        <h1>Penerimaan Barang Jadi</h1>
        <p class="muted">Pencatatan penyerahan hasil produksi ke gudang barang jadi sebelum dihitung HPP.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>

<section class="panel master-form-panel">
    <div class="panel-heading">
        <div>
            <h2>Buat Dokumen Penerimaan Barang Jadi (PBJ)</h2>
            <p>Setelah disetujui Manajer Produksi, saldo stok barang jadi otomatis bertambah.</p>
        </div>
    </div>
    <form method="post">
        <?= csrfField() ?>
        <div class="form-grid">
            <label class="form-field">
                <span>No. PBJ</span>
                <input type="text" name="no_pbj" class="form-control" value="<?= h($autoNoPbj) ?>" readonly>
            </label>
            <label class="form-field">
                <span>No. Perintah Produksi *</span>
                <select name="no_perintah" class="form-control" required>
                    <option value="">-- Pilih Perintah Produksi --</option>
                    <?php foreach ($orders as $o): ?>
                        <option value="<?= h($o['no_perintah']) ?>"><?= h($o['no_perintah'] . ' - ' . $o['nama_produk'] . ' (Target: ' . $o['qty_rencana'] . ' ' . $o['satuan'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="form-field">
                <span>Qty Barang Jadi Diterima *</span>
                <input type="number" name="qty_diterima" class="form-control" min="1" required placeholder="0">
            </label>
        </div>
        <div class="form-actions">
            <button type="submit" class="button button-primary">Simpan Penerimaan Barang</button>
        </div>
    </form>
</section>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>Daftar Dokumen Penerimaan Barang Jadi</h2>
        </div>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>No. PBJ</th>
                    <th>Tanggal</th>
                    <th>No. Perintah</th>
                    <th>Produk Jadi</th>
                    <th>Qty Diterima</th>
                    <th>Status Persetujuan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$receipts): ?>
                    <tr><td colspan="6" class="empty-cell">Belum ada dokumen penerimaan barang jadi.</td></tr>
                <?php endif; ?>
                <?php foreach ($receipts as $r): ?>
                    <tr>
                        <td class="table-strong"><?= h($r['no_pbj']) ?></td>
                        <td><?= h($r['tanggal_terima']) ?></td>
                        <td><?= h($r['no_perintah']) ?></td>
                        <td class="table-strong"><?= h($r['nama_produk']) ?></td>
                        <td class="stock-ok">+ <?= number_format((int) $r['qty_diterima'], 0, ',', '.') ?> <?= h($r['satuan']) ?></td>
                        <td>
                            <span class="status-pill <?= $r['status_persetujuan'] === 'Disetujui' ? 'status-green' : ($r['status_persetujuan'] === 'Ditolak' ? 'status-amber' : 'status-blue') ?>">
                                <?= h($r['status_persetujuan']) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>