<?php
$pdo = getPDO();
$flash = flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $uid = (int) ($user['id_user'] ?? 0);
        if ($uid <= 0) {
            throw new RuntimeException('Pengguna aktif belum diatur di database.');
        }
        $noPerintah = trim($_POST['no_perintah'] ?? '');
        $hasil = $_POST['hasil'] ?? '';
        $qtyLolos = (int) ($_POST['qty_lolos'] ?? 0);
        $qtyTidakLolos = (int) ($_POST['qty_tidak_lolos'] ?? 0);
        $catatan = trim($_POST['catatan'] ?? '');

        if ($noPerintah === '' || !in_array($hasil, ['Sesuai', 'Tidak Sesuai'], true)) {
            throw new RuntimeException('Perintah produksi dan hasil QC wajib dipilih dengan benar.');
        }
        if ($qtyLolos < 0 || $qtyTidakLolos < 0 || ($qtyLolos + $qtyTidakLolos) <= 0) {
            throw new RuntimeException('Jumlah hasil QC harus lebih dari nol dan tidak boleh negatif.');
        }

        $pdo->beginTransaction();
        $stmtOrder = $pdo->prepare("SELECT qty_rencana, status_produksi FROM perintah_produksi WHERE no_perintah = :prd FOR UPDATE");
        $stmtOrder->execute([':prd' => $noPerintah]);
        $order = $stmtOrder->fetch();
        if (!$order || $order['status_produksi'] !== 'Berjalan') {
            throw new RuntimeException('QC hanya dapat dicatat untuk perintah produksi yang sedang Berjalan.');
        }
        if (($qtyLolos + $qtyTidakLolos) > (int) $order['qty_rencana']) {
            throw new RuntimeException('Total hasil QC tidak boleh melebihi Qty Rencana Produksi.');
        }
        if ($hasil === 'Sesuai' && $qtyLolos <= 0) {
            throw new RuntimeException('Hasil Sesuai harus memiliki jumlah produk lolos lebih dari nol.');
        }

        $stmt = $pdo->prepare("
            INSERT INTO pemeriksaan_mutu (no_perintah, tanggal_periksa, hasil, qty_lolos, qty_tidak_lolos, catatan, id_user_qc)
            VALUES (:prd, CURDATE(), :hasil, :lolos, :gagal, :cat, :uid)
        ");
        $stmt->execute([
            ':prd' => $noPerintah,
            ':hasil' => $hasil,
            ':lolos' => $qtyLolos,
            ':gagal' => $qtyTidakLolos,
            ':cat' => $catatan ?: null,
            ':uid' => $uid
        ]);

        // Perbarui status secara eksplisit agar alur tetap berjalan pada database
        // yang tidak menjalankan trigger. Jika trigger tersedia, nilainya tetap sama.
        if ($hasil === 'Sesuai') {
            $pdo->prepare("
                UPDATE perintah_produksi
                SET status_produksi = 'Pemeriksaan Mutu',
                    status_persetujuan = 'Menunggu'
                WHERE no_perintah = :prd
            ")->execute([':prd' => $noPerintah]);
        } else {
            $pdo->prepare("
                UPDATE perintah_produksi
                SET status_produksi = 'Produksi Ulang'
                WHERE no_perintah = :prd
            ")->execute([':prd' => $noPerintah]);
        }

        $pdo->commit();
        flash("Hasil pemeriksaan mutu untuk {$noPerintah} berhasil disimpan.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($e->getMessage(), 'error');
    }
    header('Location: index.php?page=pemeriksaan-mutu');
    exit;
}

$runningOrders = $pdo->query("
    SELECT pp.no_perintah, pp.qty_rencana, j.nama_produk
    FROM perintah_produksi pp
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    WHERE pp.status_produksi = 'Berjalan'
    ORDER BY pp.no_perintah DESC
")->fetchAll();

$qcList = $pdo->query("
    SELECT pm.*, j.nama_produk
    FROM pemeriksaan_mutu pm
    JOIN perintah_produksi pp ON pp.no_perintah = pm.no_perintah
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    ORDER BY pm.tanggal_periksa DESC, pm.id_pemeriksaan DESC
")->fetchAll();
?>

<div class="welcome-row">
    <div>
        <p class="eyebrow">SIA MBR / MODUL PR-2 (QC)</p>
        <h1>Pemeriksaan Mutu (Quality Control)</h1>
        <p class="muted">Pencatatan hasil inspeksi produksi yang sedang berjalan sebelum diajukan ke Manajer Produksi.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>

<section class="panel master-form-panel">
    <div class="panel-heading">
        <div>
            <h2>Input Hasil Pemeriksaan Mutu</h2>
            <p>Hanya perintah produksi berstatus "Berjalan" yang dapat diperiksa. Hasil "Tidak Sesuai" otomatis memicu status Produksi Ulang.</p>
        </div>
    </div>
    <form method="post">
        <?= csrfField() ?>
        <div class="form-grid">
            <label class="form-field">
                <span>Perintah Produksi (Status Berjalan)</span>
                <select name="no_perintah" class="form-control" required>
                    <option value="">-- Pilih Perintah Produksi --</option>
                    <?php foreach ($runningOrders as $o): ?>
                        <option value="<?= h($o['no_perintah']) ?>"><?= h($o['no_perintah'] . ' - ' . $o['nama_produk'] . ' (Target: ' . $o['qty_rencana'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="form-field">
                <span>Keputusan Mutu</span>
                <select name="hasil" class="form-control" required>
                    <option value="Sesuai">Sesuai (Lolos QC)</option>
                    <option value="Tidak Sesuai">Tidak Sesuai (Perlu Produksi Ulang)</option>
                </select>
            </label>
            <label class="form-field">
                <span>Qty Lolos Mutu</span>
                <input type="number" name="qty_lolos" class="form-control" min="0" value="0" required>
            </label>
            <label class="form-field">
                <span>Qty Tidak Lolos (Reject)</span>
                <input type="number" name="qty_tidak_lolos" class="form-control" min="0" value="0" required>
            </label>
            <label class="form-field" style="grid-column: 1 / -1;">
                <span>Catatan Pemeriksaan QC</span>
                <input type="text" name="catatan" class="form-control" placeholder="Keterangan kadar air, tekstur, kemasan, dll.">
            </label>
        </div>
        <div class="form-actions">
            <button type="submit" class="button button-primary">Simpan Hasil QC</button>
        </div>
    </form>
</section>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>Riwayat Pemeriksaan Mutu</h2>
            <p>Data hasil inspeksi yang tercatat di database.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Tanggal</th>
                    <th>No. Perintah</th>
                    <th>Produk</th>
                    <th>Hasil</th>
                    <th>Qty Lolos</th>
                    <th>Qty Reject</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$qcList): ?>
                    <tr><td colspan="8" class="empty-cell">Belum ada riwayat pemeriksaan mutu.</td></tr>
                <?php endif; ?>
                <?php foreach ($qcList as $q): ?>
                    <tr>
                        <td>#<?= (int) $q['id_pemeriksaan'] ?></td>
                        <td><?= h($q['tanggal_periksa']) ?></td>
                        <td class="table-strong"><?= h($q['no_perintah']) ?></td>
                        <td><?= h($q['nama_produk']) ?></td>
                        <td>
                            <span class="status-pill <?= $q['hasil'] === 'Sesuai' ? 'status-green' : 'status-amber' ?>"><?= h($q['hasil']) ?></span>
                        </td>
                        <td><?= number_format((int) $q['qty_lolos'], 0, ',', '.') ?></td>
                        <td><?= number_format((int) $q['qty_tidak_lolos'], 0, ',', '.') ?></td>
                        <td><?= h($q['catatan'] ?: '-') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
