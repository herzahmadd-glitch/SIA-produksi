<?php
// Persetujuan akhir hasil QC dan penerimaan barang jadi.
$pdo = getPDO();
$flash = flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $uid = (int) ($user['id_user'] ?? 0);
        if ($uid <= 0) {
            throw new RuntimeException('Pengguna aktif tidak valid. Silakan login ulang.');
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'approve_pp' || $action === 'reject_pp') {
            $noPerintah = trim($_POST['no_perintah'] ?? '');
            if ($noPerintah === '') {
                throw new RuntimeException('Nomor perintah produksi tidak ditemukan.');
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT status_produksi, status_persetujuan FROM perintah_produksi WHERE no_perintah = :no FOR UPDATE");
            $stmt->execute([':no' => $noPerintah]);
            $order = $stmt->fetch();

            if (!$order) {
                throw new RuntimeException('Perintah produksi tidak ditemukan.');
            }
            if ($order['status_produksi'] !== 'Pemeriksaan Mutu' || $order['status_persetujuan'] !== 'Menunggu') {
                throw new RuntimeException('Perintah hanya dapat diputuskan setelah QC selesai dan status persetujuan Menunggu.');
            }

            if ($action === 'approve_pp') {
                // Trigger database akan mengubah status_produksi menjadi Disetujui.
                $upd = $pdo->prepare("
                    UPDATE perintah_produksi
                    SET status_produksi = 'Disetujui',
                        status_persetujuan = 'Disetujui',
                        id_user_penyetuju = :uid,
                        tgl_persetujuan = NOW(),
                        catatan_persetujuan = NULL
                    WHERE no_perintah = :no AND status_persetujuan = 'Menunggu'
                ");
                $upd->execute([':uid' => $uid, ':no' => $noPerintah]);
                if ($upd->rowCount() !== 1) {
                    throw new RuntimeException('Persetujuan tidak tersimpan. Muat ulang halaman.');
                }
                $pesan = "Hasil QC perintah {$noPerintah} disetujui.";
            } else {
                $upd = $pdo->prepare("
                    UPDATE perintah_produksi
                    SET status_persetujuan = 'Ditolak',
                        status_produksi = 'Produksi Ulang',
                        id_user_penyetuju = :uid,
                        tgl_persetujuan = NOW(),
                        catatan_persetujuan = 'Hasil QC ditolak; perlu produksi ulang'
                    WHERE no_perintah = :no AND status_persetujuan = 'Menunggu'
                ");
                $upd->execute([':uid' => $uid, ':no' => $noPerintah]);
                if ($upd->rowCount() !== 1) {
                    throw new RuntimeException('Penolakan tidak tersimpan. Muat ulang halaman.');
                }
                $pesan = "Hasil QC perintah {$noPerintah} ditolak dan dikembalikan ke Produksi Ulang.";
            }

            $pdo->commit();
            flash($pesan);
        } elseif ($action === 'approve_pbj' || $action === 'reject_pbj') {
            $noPbj = trim($_POST['no_pbj'] ?? '');
            if ($noPbj === '') {
                throw new RuntimeException('Nomor PBJ tidak ditemukan.');
            }
            $keputusan = ($action === 'approve_pbj') ? 'Disetujui' : 'Ditolak';

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT * FROM penerimaan_barang_jadi WHERE no_pbj = :no FOR UPDATE");
            $stmt->execute([':no' => $noPbj]);
            $pbj = $stmt->fetch();

            if (!$pbj) {
                throw new RuntimeException('Dokumen penerimaan barang jadi tidak ditemukan.');
            }
            if ($pbj['status_persetujuan'] !== 'Menunggu') {
                throw new RuntimeException('Dokumen ini sudah diproses. Stok tidak diubah kembali.');
            }

            $upd = $pdo->prepare("
                UPDATE penerimaan_barang_jadi
                SET status_persetujuan = :st, id_user_penyetuju = :uid, tgl_persetujuan = NOW()
                WHERE no_pbj = :no AND status_persetujuan = 'Menunggu'
            ");
            $upd->execute([':st' => $keputusan, ':uid' => $uid, ':no' => $noPbj]);
            if ($upd->rowCount() !== 1) {
                throw new RuntimeException('Status PBJ berubah. Muat ulang halaman.');
            }

            if ($keputusan === 'Disetujui') {
                $stok = $pdo->prepare("UPDATE barang_jadi SET stok_saat_ini = stok_saat_ini + :qty WHERE id_barang = :brg");
                $stok->execute([':qty' => $pbj['qty_diterima'], ':brg' => $pbj['id_barang']]);
                if ($stok->rowCount() !== 1) {
                    throw new RuntimeException('Stok barang jadi gagal diperbarui.');
                }

                $pdo->prepare("
                    INSERT INTO mutasi_stok (tanggal, jenis_item, id_item, jenis_mutasi, qty, no_referensi, id_user, nilai_mutasi)
                    VALUES (NOW(), 'Barang Jadi', :item, 'Masuk', :qty, :ref, :uid, NULL)
                ")->execute([
                    ':item' => $pbj['id_barang'],
                    ':qty' => $pbj['qty_diterima'],
                    ':ref' => $noPbj,
                    ':uid' => $uid
                ]);
            }

            $pdo->commit();
            flash("Penerimaan barang jadi {$noPbj} berhasil {$keputusan}.");
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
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

$pendingOrders = $pdo->query("
    SELECT pp.*, j.nama_produk, j.satuan
    FROM perintah_produksi pp
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    WHERE pp.status_produksi = 'Pemeriksaan Mutu'
      AND pp.status_persetujuan = 'Menunggu'
    ORDER BY pp.tanggal ASC, pp.no_perintah ASC
")->fetchAll();

$pendingPbj = $pdo->query("
    SELECT p.*, j.nama_produk, j.satuan
    FROM penerimaan_barang_jadi p
    JOIN barang_jadi j ON j.id_barang = p.id_barang
    WHERE p.status_persetujuan = 'Menunggu'
    ORDER BY p.tanggal ASC, p.no_pbj ASC
")->fetchAll();
?>

<div class="welcome-row">
    <div>
        <p class="eyebrow">SIA MBR / OTORISASI MANAJER PRODUKSI</p>
        <h1>Persetujuan Transaksi Produksi</h1>
        <p class="muted">Persetujuan akhir hasil QC dan validasi penerimaan barang jadi ke gudang.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>1. Persetujuan Hasil QC</h2>
            <p>Hanya perintah yang sudah melewati pemeriksaan mutu dan diajukan QC yang dapat diputuskan.</p>
        </div>
        <span class="notification-count"><?= count($pendingOrders) ?></span>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead><tr><th>No. Perintah</th><th>Tanggal</th><th>Produk Jadi</th><th>Qty Rencana</th><th>Status</th><th>Aksi Manajer</th></tr></thead>
            <tbody>
                <?php if (!$pendingOrders): ?><tr><td colspan="6" class="empty-cell">Tidak ada hasil QC yang menunggu persetujuan.</td></tr><?php endif; ?>
                <?php foreach ($pendingOrders as $o): ?>
                    <tr>
                        <td class="table-strong"><?= h($o['no_perintah']) ?></td>
                        <td><?= h($o['tanggal']) ?></td>
                        <td class="table-strong"><?= h($o['nama_produk']) ?></td>
                        <td><?= number_format((int) $o['qty_rencana'], 0, ',', '.') ?> <?= h($o['satuan']) ?></td>
                        <td><span class="status-pill status-amber">Menunggu Persetujuan QC</span></td>
                        <td><div class="row-actions">
                            <form method="post" class="inline-form"><?= csrfField() ?><input type="hidden" name="action" value="approve_pp"><input type="hidden" name="no_perintah" value="<?= h($o['no_perintah']) ?>"><button type="submit" class="button button-primary" style="min-height:30px;padding:0 12px;">Setujui</button></form>
                            <form method="post" class="inline-form"><?= csrfField() ?><input type="hidden" name="action" value="reject_pp"><input type="hidden" name="no_perintah" value="<?= h($o['no_perintah']) ?>"><button type="submit" class="button button-danger" style="min-height:30px;padding:0 12px;">Tolak</button></form>
                        </div></td>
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
            <p>Persetujuan PBJ menambah stok barang jadi dan mencatat mutasi masuk tepat satu kali.</p>
        </div>
        <span class="notification-count"><?= count($pendingPbj) ?></span>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead><tr><th>No. PBJ</th><th>Tanggal</th><th>No. Perintah</th><th>Produk Jadi</th><th>Qty Diterima</th><th>Status</th><th>Aksi Manajer</th></tr></thead>
            <tbody>
                <?php if (!$pendingPbj): ?><tr><td colspan="7" class="empty-cell">Tidak ada PBJ yang menunggu persetujuan.</td></tr><?php endif; ?>
                <?php foreach ($pendingPbj as $p): ?>
                    <tr>
                        <td class="table-strong"><?= h($p['no_pbj']) ?></td>
                        <td><?= h($p['tanggal']) ?></td>
                        <td><?= h($p['no_perintah']) ?></td>
                        <td class="table-strong"><?= h($p['nama_produk']) ?></td>
                        <td class="stock-ok">+ <?= number_format((int) $p['qty_diterima'], 0, ',', '.') ?> <?= h($p['satuan']) ?></td>
                        <td><span class="status-pill status-amber"><?= h($p['status_persetujuan']) ?></span></td>
                        <td><div class="row-actions">
                            <form method="post" class="inline-form"><?= csrfField() ?><input type="hidden" name="action" value="approve_pbj"><input type="hidden" name="no_pbj" value="<?= h($p['no_pbj']) ?>"><button type="submit" class="button button-primary" style="min-height:30px;padding:0 12px;">Setujui &amp; Masuk Stok</button></form>
                            <form method="post" class="inline-form"><?= csrfField() ?><input type="hidden" name="action" value="reject_pbj"><input type="hidden" name="no_pbj" value="<?= h($p['no_pbj']) ?>"><button type="submit" class="button button-danger" style="min-height:30px;padding:0 12px;">Tolak</button></form>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
