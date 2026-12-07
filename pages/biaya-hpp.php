<?php
$pdo = getPDO();
$flash = flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? '';
        $uid = (int) ($user['id_user'] ?? 0);
        if ($uid <= 0) {
            throw new RuntimeException('Pengguna aktif belum diatur di database.');
        }

        if ($action === 'catat_biaya') {
            $noPerintah = trim($_POST['no_perintah'] ?? '');
            $jenisBiaya = $_POST['jenis_biaya'] ?? '';
            $jumlah = (float) ($_POST['jumlah_biaya'] ?? 0);
            $ket = trim($_POST['keterangan'] ?? '');

            if (!in_array($jenisBiaya, ['TKL', 'BOP'], true)) {
                throw new RuntimeException('Biaya bahan baku (BB) dihitung otomatis dari pengeluaran gudang. Catat hanya TKL atau BOP.');
            }
            if ($noPerintah === '' || $jumlah <= 0) {
                throw new RuntimeException('Pilih perintah produksi dan masukkan biaya lebih dari nol.');
            }
            $cekPerintah = $pdo->prepare("SELECT status_produksi FROM perintah_produksi WHERE no_perintah = :prd");
            $cekPerintah->execute([':prd' => $noPerintah]);
            if ($cekPerintah->fetchColumn() !== 'Disetujui') {
                throw new RuntimeException('Biaya hanya dapat dicatat untuk perintah produksi yang telah disetujui Manajer.');
            }

            $stmt = $pdo->prepare("
                INSERT INTO biaya_produksi (no_perintah, jenis_biaya, keterangan, jumlah_biaya, tanggal_catat, id_user_akuntansi)
                VALUES (:prd, :jenis, :ket, :jml, CURDATE(), :uid)
            ");
            $stmt->execute([
                ':prd' => $noPerintah,
                ':jenis' => $jenisBiaya,
                ':ket' => $ket ?: null,
                ':jml' => $jumlah,
                ':uid' => $uid
            ]);
            flash("Biaya {$jenisBiaya} untuk {$noPerintah} berhasil dicatat.");
        } elseif ($action === 'hitung_hpp') {
            $noPerintah = trim($_POST['no_perintah'] ?? '');
            if ($noPerintah === '') {
                throw new RuntimeException('Pilih nomor perintah produksi terlebih dahulu.');
            }

            $pdo->beginTransaction();

            $stmtPp = $pdo->prepare("SELECT status_produksi, id_barang FROM perintah_produksi WHERE no_perintah = :prd FOR UPDATE");
            $stmtPp->execute([':prd' => $noPerintah]);
            $pp = $stmtPp->fetch();

            if (!$pp || $pp['status_produksi'] !== 'Disetujui') {
                throw new RuntimeException('HPP hanya dapat dihitung untuk produksi yang disetujui.');
            }

            $stmtCekHpp = $pdo->prepare("SELECT 1 FROM hpp_produksi WHERE no_perintah = :prd");
            $stmtCekHpp->execute([':prd' => $noPerintah]);
            if ($stmtCekHpp->fetchColumn()) {
                throw new RuntimeException('HPP untuk perintah ini sudah pernah dihitung.');
            }

            $stmtQty = $pdo->prepare("SELECT COALESCE(SUM(qty_diterima), 0) FROM penerimaan_barang_jadi WHERE no_perintah = :prd AND status_persetujuan = 'Disetujui'");
            $stmtQty->execute([':prd' => $noPerintah]);
            $qty = (int) $stmtQty->fetchColumn();

            $stmtPendingPbj = $pdo->prepare("SELECT COUNT(*) FROM penerimaan_barang_jadi WHERE no_perintah = :prd AND status_persetujuan = 'Menunggu'");
            $stmtPendingPbj->execute([':prd' => $noPerintah]);
            if ((int) $stmtPendingPbj->fetchColumn() > 0) {
                throw new RuntimeException('Masih ada dokumen PBJ yang menunggu persetujuan Manajer.');
            }

            $stmtQcQty = $pdo->prepare("
                SELECT qty_lolos FROM pemeriksaan_mutu
                WHERE no_perintah = :prd
                ORDER BY id_pemeriksaan DESC LIMIT 1
            ");
            $stmtQcQty->execute([':prd' => $noPerintah]);
            $qtyLolosQc = (int) $stmtQcQty->fetchColumn();

            if ($qty <= 0 || $qtyLolosQc <= 0) {
                throw new RuntimeException('Belum ada penerimaan barang jadi dan hasil QC yang disetujui.');
            }
            if ($qty !== $qtyLolosQc) {
                throw new RuntimeException("HPP belum dapat dihitung. Total PBJ disetujui ({$qty}) harus sama dengan jumlah lolos QC ({$qtyLolosQc}).");
            }

            $stmtBiaya = $pdo->prepare("
                SELECT
                    COALESCE(SUM(CASE WHEN jenis_biaya = 'TKL' THEN jumlah_biaya ELSE 0 END), 0) AS total_tkl,
                    COALESCE(SUM(CASE WHEN jenis_biaya = 'BOP' THEN jumlah_biaya ELSE 0 END), 0) AS total_bop,
                    COUNT(DISTINCT jenis_biaya) AS jumlah_jenis
                FROM biaya_produksi
                WHERE no_perintah = :prd AND jenis_biaya IN ('TKL','BOP')
            ");
            $stmtBiaya->execute([':prd' => $noPerintah]);
            $biaya = $stmtBiaya->fetch();

            if ((int) ($biaya['jumlah_jenis'] ?? 0) < 2) {
                throw new RuntimeException('Catat komponen biaya TKL dan BOP secara lengkap sebelum menghitung HPP.');
            }

            // BB berasal dari nilai mutasi bahan baku yang benar-benar dikeluarkan gudang.
            $stmtBb = $pdo->prepare("
                SELECT COALESCE(SUM(m.nilai_mutasi), 0)
                FROM permintaan_bahan pb
                JOIN mutasi_stok m ON m.no_referensi = pb.no_pb
                WHERE pb.no_perintah = :prd
                  AND pb.status_pb = 'Dikeluarkan'
                  AND m.jenis_item = 'Bahan'
                  AND m.jenis_mutasi = 'Keluar'
            ");
            $stmtBb->execute([':prd' => $noPerintah]);
            $totalBb = (float) $stmtBb->fetchColumn();
            if ($totalBb <= 0) {
                throw new RuntimeException('Biaya BB belum tersedia. Pastikan gudang sudah mengeluarkan bahan dan harga rata-rata bahan sudah terisi.');
            }

            $totalTkl = (float) $biaya['total_tkl'];
            $totalBop = (float) $biaya['total_bop'];
            $totalHpp = $totalBb + $totalTkl + $totalBop;
            $hppUnit  = round($totalHpp / $qty, 2);

            $pdo->prepare("
                INSERT INTO hpp_produksi (no_perintah, total_bb, total_tkl, total_bop, total_hpp, qty_jadi, hpp_per_unit, tanggal_hitung, status_persediaan, id_user_akuntansi)
                VALUES (:prd, :bb, :tkl, :bop, :total, :qty, :unit, CURDATE(), 'Sudah Dipindah', :uid)
            ")->execute([
                ':prd' => $noPerintah,
                ':bb' => $totalBb,
                ':tkl' => $totalTkl,
                ':bop' => $totalBop,
                ':total' => $totalHpp,
                ':qty' => $qty,
                ':unit' => $hppUnit,
                ':uid' => $uid
            ]);

            $pdo->prepare("UPDATE barang_jadi SET hpp_per_unit = :unit WHERE id_barang = :brg")
                ->execute([':unit' => $hppUnit, ':brg' => $pp['id_barang']]);

            $pdo->prepare("
                UPDATE mutasi_stok m
                JOIN penerimaan_barang_jadi p ON p.no_pbj = m.no_referensi
                SET m.nilai_mutasi = ROUND(m.qty * :total / :qty, 2)
                WHERE p.no_perintah = :prd AND p.status_persetujuan = 'Disetujui' AND m.jenis_item = 'Barang Jadi' AND m.jenis_mutasi = 'Masuk'
            ")->execute([':total' => $totalHpp, ':qty' => $qty, ':prd' => $noPerintah]);

            $pdo->prepare("UPDATE perintah_produksi SET status_produksi = 'Selesai' WHERE no_perintah = :prd")
                ->execute([':prd' => $noPerintah]);

            $pdo->commit();
            flash("Perhitungan HPP untuk {$noPerintah} selesai! Status produksi menjadi Selesai.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($e->getMessage(), 'error');
    }
    header('Location: index.php?page=biaya-hpp');
    exit;
}

$approvedOrders = $pdo->query("
    SELECT pp.no_perintah, j.nama_produk,
           COALESCE((SELECT SUM(m.nilai_mutasi) FROM permintaan_bahan pb JOIN mutasi_stok m ON m.no_referensi = pb.no_pb WHERE pb.no_perintah = pp.no_perintah AND pb.status_pb = 'Dikeluarkan'), 0) AS estimasi_bb
    FROM perintah_produksi pp
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    WHERE pp.status_produksi = 'Disetujui'
    ORDER BY pp.no_perintah DESC
")->fetchAll();

$biayaList = $pdo->query("SELECT * FROM biaya_produksi ORDER BY tanggal_catat DESC, id_biaya DESC")->fetchAll();
$hppList = $pdo->query("
    SELECT h.*, j.nama_produk
    FROM hpp_produksi h
    JOIN perintah_produksi pp ON pp.no_perintah = h.no_perintah
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    ORDER BY h.tanggal_hitung DESC, h.id_hpp DESC
")->fetchAll();
?>

<div class="welcome-row">
    <div>
        <p class="eyebrow">SIA MBR / MODUL PR-4 & PR-5 (AKUNTANSI)</p>
        <h1>Biaya Produksi & Perhitungan HPP</h1>
        <p class="muted">Pencatatan biaya BB, TKL, BOP oleh Staff Akuntansi dan kalkulasi Harga Pokok Produksi akhir.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>

<div class="dashboard-top-grid" style="grid-template-columns: 1.2fr 0.8fr;">
    <section class="panel master-form-panel" style="margin-bottom:0;">
        <div class="panel-heading">
            <div>
                <h2>1. Catat Biaya Produksi (PR-4)</h2>
                <p>Biaya BB dihitung otomatis dari bahan yang dikeluarkan gudang. Akuntansi hanya mencatat TKL dan BOP.</p>
            </div>
        </div>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="catat_biaya">
            <div class="form-grid">
                <label class="form-field">
                    <span>No. Perintah Produksi (Disetujui)</span>
                    <select name="no_perintah" class="form-control" required>
                        <option value="">-- Pilih Perintah Produksi --</option>
                        <?php foreach ($approvedOrders as $o): ?>
                            <option value="<?= h($o['no_perintah']) ?>"><?= h($o['no_perintah'] . ' - ' . $o['nama_produk'] . ' (Ref BB Keluar: ' . formatRupiah($o['estimasi_bb']) . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field">
                    <span>Jenis Biaya</span>
                    <select name="jenis_biaya" class="form-control" required>
                        <option value="TKL">TKL - Tenaga Kerja Langsung</option>
                        <option value="BOP">BOP - Biaya Overhead Pabrik</option>
                    </select>
                </label>
                <label class="form-field">
                    <span>Jumlah Biaya (Rp)</span>
                    <input type="number" name="jumlah_biaya" class="form-control" min="0" step="100" required>
                </label>
                <label class="form-field">
                    <span>Keterangan</span>
                    <input type="text" name="keterangan" class="form-control" placeholder="Misal: Pembebanan TKL Shift 1">
                </label>
            </div>
            <div class="form-actions">
                <button type="submit" class="button button-primary">+ Simpan Biaya</button>
            </div>
        </form>
    </section>

    <section class="panel master-form-panel" style="margin-bottom:0;">
        <div class="panel-heading">
            <div>
                <h2>2. Hitung HPP Akhir (PR-5)</h2>
                <p>Syarat: BB otomatis dari mutasi bahan, TKL dan BOP sudah dicatat, serta PBJ sudah disetujui.</p>
            </div>
        </div>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="hitung_hpp">
            <label class="form-field">
                <span>Pilih Perintah Produksi</span>
                <select name="no_perintah" class="form-control" required>
                    <option value="">-- Pilih Perintah Produksi --</option>
                    <?php foreach ($approvedOrders as $o): ?>
                        <option value="<?= h($o['no_perintah']) ?>"><?= h($o['no_perintah'] . ' - ' . $o['nama_produk']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <p class="form-help">Menjalankan proses ini akan memperbarui nilai persediaan barang jadi, HPP per unit, dan mengunci perintah produksi menjadi <strong>Selesai</strong>.</p>
            <div class="form-actions">
                <button type="submit" class="button button-primary">Proses Hitung HPP</button>
            </div>
        </form>
    </section>
</div>

<section class="panel table-panel" style="margin-top:17px;">
    <div class="panel-heading">
        <div>
            <h2>Hasil Perhitungan Harga Pokok Produksi (HPP)</h2>
        </div>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>No. Perintah</th>
                    <th>Produk</th>
                    <th>Total BB</th>
                    <th>Total TKL</th>
                    <th>Total BOP</th>
                    <th>Total HPP</th>
                    <th>Qty Jadi</th>
                    <th>HPP / Unit</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$hppList): ?>
                    <tr><td colspan="8" class="empty-cell">Belum ada perhitungan HPP.</td></tr>
                <?php endif; ?>
                <?php foreach ($hppList as $h): ?>
                    <tr>
                        <td class="table-strong"><?= h($h['no_perintah']) ?></td>
                        <td><?= h($h['nama_produk']) ?></td>
                        <td><?= formatRupiah($h['total_bb']) ?></td>
                        <td><?= formatRupiah($h['total_tkl']) ?></td>
                        <td><?= formatRupiah($h['total_bop']) ?></td>
                        <td class="table-strong"><?= formatRupiah($h['total_hpp']) ?></td>
                        <td><?= number_format((int) $h['qty_jadi'], 0, ',', '.') ?></td>
                        <td class="stock-ok"><?= formatRupiah($h['hpp_per_unit']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>Rincian Pencatatan Biaya Produksi</h2>
        </div>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>No. Perintah</th>
                    <th>Jenis Biaya</th>
                    <th>Keterangan</th>
                    <th>Jumlah Biaya</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$biayaList): ?>
                    <tr><td colspan="5" class="empty-cell">Belum ada catatan biaya produksi.</td></tr>
                <?php endif; ?>
                <?php foreach ($biayaList as $b): ?>
                    <tr>
                        <td><?= h($b['tanggal_catat']) ?></td>
                        <td class="table-strong"><?= h($b['no_perintah']) ?></td>
                        <td><span class="status-pill status-blue"><?= h($b['jenis_biaya']) ?></span></td>
                        <td><?= h($b['keterangan'] ?: '-') ?></td>
                        <td><?= formatRupiah($b['jumlah_biaya']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>