<?php
// Modul Persetujuan Transaksi Produksi (Manajer Produksi)
$pdo = getPDO();
$flash = flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? '';
        $uid = (int) ($user['id_user'] ?? 0);

        if ($action === 'approve_pp' || $action === 'reject_pp') {
            $noPerintah = trim($_POST['no_perintah'] ?? '');
            $statusBaru = ($action === 'approve_pp') ? 'Disetujui' : 'Direncanakan';

            $stmt = $pdo->prepare("UPDATE perintah_produksi SET status_produksi = :st WHERE no_perintah = :no");
            $stmt->execute([':st' => $statusBaru, ':no' => $noPerintah]);

            flash($action === 'approve_pp'
                ? "Perintah produksi {$noPerintah} telah disetujui."
                : "Perintah produksi {$noPerintah} dikembalikan ke status Direncanakan.");
        } elseif ($action === 'approve_pbj' || $action === 'reject_pbj') {
            $noPbj = trim($_POST['no_pbj'] ?? '');
            $keputusan = ($action === 'approve_pbj') ? 'Disetujui' : 'Ditolak';

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT * FROM penerimaan_barang_jadi WHERE no_pbj = :no FOR UPDATE");
            $stmt->execute([':no' => $noPbj]);
            $pbj = $stmt->fetch();

            if (!$pbj) {
                throw new RuntimeException('Dokumen penerimaan barang jadi tidak ditemukan.');
            }
            // Kunci status agar dokumen yang sama tidak dapat disetujui dua kali
            // dan stok barang jadi tidak bertambah berulang kali.
            if (($pbj['status_persetujuan'] ?? '') !== 'Menunggu') {
                throw new RuntimeException('Dokumen ini sudah diproses sebelumnya. Stok tidak diubah.');
            }

            $pdo->prepare("UPDATE penerimaan_barang_jadi SET status_persetujuan = :st WHERE no_pbj = :no AND status_persetujuan = 'Menunggu'")
                ->execute([':st' => $keputusan, ':no' => $noPbj]);

            if ($keputusan === 'Disetujui') {
                // Tambah stok barang jadi & catat mutasi masuk
                $pdo->prepare("UPDATE barang_jadi SET stok_saat_ini = stok_saat_ini + :qty WHERE id_barang = :brg")
                    ->execute([':qty' => $pbj['qty_diterima'], ':brg' => $pbj['id_barang']]);

                $pdo->prepare("
                    INSERT INTO mutasi_stok (tanggal, jenis_item, id_item, jenis_mutasi, qty, no_referensi)
                    VALUES (NOW(), 'Barang Jadi', :item, 'Masuk', :qty, :ref)
                ")->execute([
                    ':item' => $pbj['id_barang'],
                    ':qty'  => $pbj['qty_diterima'],
                    ':ref'  => $noPbj
                ]);
            }

            $pdo->commit();
            flash("Penerimaan barang jadi {$noPbj} berhasil {$keputusan}.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($e->getMessage(), 'error');
    }
    header('Location: index.php?page=persetujuan');
    exit;
}

// Daftar perintah produksi yang butuh persetujuan
$pendingOrders = $pdo->query("
    SELECT pp.*, j.nama_produk, j.satuan
    FROM perintah_produksi pp
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    WHERE pp.status_produksi IN ('Direncanakan', 'Pemeriksaan Mutu', 'Diajukan')
    ORDER BY pp.tanggal DESC, pp.no_perintah DESC
")->fetchAll();

// Daftar penerimaan barang jadi yang menunggu persetujuan
$pendingPbj = [];
try {
    $pendingPbj = $pdo->query("
        SELECT p.*, j.nama_produk, j.satuan
        FROM penerimaan_barang_jadi p
        JOIN barang_jadi j ON j.id_barang = p.id_barang
        WHERE p.status_persetujuan = 'Menunggu'
        ORDER BY p.no_pbj DESC
    ")->fetchAll();
} catch (PDOException $e) {
}
?>

<div class="welcome-row">
    <div>
        <p class="eyebrow">SIA MBR / OTORISASI MANAJER PRODUKSI</p>
        <h1>Persetujuan Transaksi Produksi</h1>
        <p class="muted">Validasi dan otorisasi dokumen perintah produksi serta penerimaan barang jadi ke gudang.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>1. Persetujuan Perintah Produksi</h2>
            <p>Menyetujui perintah produksi agar dapat diproses ke tahap pencatatan biaya &amp; HPP.</p>
        </div>
        <span class="notification-count"><?= count($pendingOrders) ?></span>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>No. Perintah</th>
                    <th>Tanggal</th>
                    <th>Produk Jadi</th>
                    <th>Qty Rencana</th>
                    <th>Status Saat Ini</th>
                    <th>Aksi Manajer</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$pendingOrders): ?>
                    <tr><td colspan="6" class="empty-cell">Tidak ada perintah produksi yang menunggu persetujuan.</td></tr>
                <?php endif; ?>
                <?php foreach ($pendingOrders as $o): ?>
                    <tr>
                        <td class="table-strong"><?= h($o['no_perintah']) ?></td>
                        <td><?= h($o['tanggal']) ?></td>
                        <td class="table-strong"><?= h($o['nama_produk']) ?></td>
                        <td><?= number_format((int) $o['qty_rencana'], 0, ',', '.') ?> <?= h($o['satuan']) ?></td>
                        <td><span class="status-pill status-amber"><?= h($o['status_produksi']) ?></span></td>
                        <td>
                            <div class="row-actions">
                                <form method="post" class="inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="approve_pp">
                                    <input type="hidden" name="no_perintah" value="<?= h($o['no_perintah']) ?>">
                                    <button type="submit" class="button button-primary" style="min-height:30px; padding:0 12px;">Setujui</button>
                                </form>
                                <form method="post" class="inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="reject_pp">
                                    <input type="hidden" name="no_perintah" value="<?= h($o['no_perintah']) ?>">
                                    <button type="submit" class="button button-danger" style="min-height:30px; padding:0 12px;">Tolak</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>2. Persetujuan Penerimaan Barang Jadi (PBJ)</h2>
            <p>Menyetujui PBJ akan otomatis menambah saldo stok barang jadi dan mencatat mutasi masuk.</p>
        </div>
        <span class="notification-count"><?= count($pendingPbj) ?></span>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>No. PBJ</th>
                    <th>No. Perintah</th>
                    <th>Produk Jadi</th>
                    <th>Qty Diterima</th>
                    <th>Status</th>
                    <th>Aksi Manajer</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$pendingPbj): ?>
                    <tr><td colspan="6" class="empty-cell">Tidak ada dokumen penerimaan barang jadi yang menunggu persetujuan.</td></tr>
                <?php endif; ?>
                <?php foreach ($pendingPbj as $p): ?>
                    <tr>
                        <td class="table-strong"><?= h($p['no_pbj']) ?></td>
                        <td><?= h($p['no_perintah']) ?></td>
                        <td class="table-strong"><?= h($p['nama_produk']) ?></td>
                        <td class="stock-ok">+ <?= number_format((int) $p['qty_diterima'], 0, ',', '.') ?> <?= h($p['satuan']) ?></td>
                        <td><span class="status-pill status-amber"><?= h($p['status_persetujuan']) ?></span></td>
                        <td>
                            <div class="row-actions">
                                <form method="post" class="inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="approve_pbj">
                                    <input type="hidden" name="no_pbj" value="<?= h($p['no_pbj']) ?>">
                                    <button type="submit" class="button button-primary" style="min-height:30px; padding:0 12px;">Setujui &amp; Masuk Stok</button>
                                </form>
                                <form method="post" class="inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="reject_pbj">
                                    <input type="hidden" name="no_pbj" value="<?= h($p['no_pbj']) ?>">
                                    <button type="submit" class="button button-danger" style="min-height:30px; padding:0 12px;">Tolak</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>