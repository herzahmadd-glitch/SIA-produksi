<?php
$pdo = getPDO();
$flash = flash();

function generateNoPB(PDO $pdo): string {
    $prefix = 'PB-' . date('Ym') . '-';
    $stmt = $pdo->prepare("SELECT no_pb FROM permintaan_bahan WHERE no_pb LIKE :prefix ORDER BY no_pb DESC LIMIT 1");
    $stmt->execute([':prefix' => $prefix . '%']);
    $last = $stmt->fetchColumn();
    $num = $last ? ((int) substr($last, -4)) + 1 : 1;
    return $prefix . str_pad((string) $num, 4, '0', STR_PAD_LEFT);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? '';
        $uid = (int) ($user['id_user'] ?? 0);
        if ($uid <= 0) {
            throw new RuntimeException('Pengguna aktif belum diatur di database.');
        }

        if ($action === 'create_pb') {
            $noPerintah = trim($_POST['no_perintah'] ?? '');
            if ($noPerintah === '') {
                throw new RuntimeException('Pilih perintah produksi terlebih dahulu.');
            }

            $pdo->beginTransaction();

            // Ambil qty_rencana & id_bom langsung dari perintah produksi secara otomatis
            $stmtPrd = $pdo->prepare("SELECT id_bom, qty_rencana, status_produksi FROM perintah_produksi WHERE no_perintah = :prd FOR UPDATE");
            $stmtPrd->execute([':prd' => $noPerintah]);
            $prd = $stmtPrd->fetch();
            if (!$prd) {
                throw new RuntimeException('Perintah produksi tidak ditemukan.');
            }
            if (!in_array($prd['status_produksi'], ['Direncanakan', 'Produksi Ulang'], true)) {
                throw new RuntimeException('Permintaan bahan hanya dapat dibuat untuk perintah baru atau produksi ulang.');
            }
            $cekPending = $pdo->prepare("SELECT 1 FROM permintaan_bahan WHERE no_perintah = :prd AND status_pb = 'Diajukan' LIMIT 1");
            $cekPending->execute([':prd' => $noPerintah]);
            if ($cekPending->fetchColumn()) {
                throw new RuntimeException('Masih ada permintaan bahan yang menunggu pengeluaran gudang untuk perintah ini.');
            }

            // Jika form mengirim pengali manual > 1 gunakan itu, jika tidak otomatis pakai qty_rencana
            $inputBatch = (float) ($_POST['jumlah_batch'] ?? 0);
            $batchMultiplier = $inputBatch > 0 ? $inputBatch : max(1, (float) $prd['qty_rencana']);

            $noPb = generateNoPB($pdo);
            $stmt = $pdo->prepare("INSERT INTO permintaan_bahan (no_pb, tanggal, no_perintah, id_user_produksi) VALUES (:pb, CURDATE(), :prd, :uid)");
            $stmt->execute([':pb' => $noPb, ':prd' => $noPerintah, ':uid' => $uid]);

            $bomItems = $pdo->prepare("
                SELECT db.id_bahan, db.qty_per_batch
                FROM detail_bom db
                WHERE db.id_bom = :bom
            ");
            $bomItems->execute([':bom' => $prd['id_bom']]);
            $items = $bomItems->fetchAll();
            if (!$items) {
                throw new RuntimeException('BOM pada perintah produksi ini belum memiliki rincian bahan.');
            }

            $insDet = $pdo->prepare("INSERT INTO detail_permintaan_bahan (no_pb, id_bahan, qty_diminta) VALUES (:pb, :bhn, :qty)");
            foreach ($items as $item) {
                $qtyDiminta = round((float) $item['qty_per_batch'] * $batchMultiplier, 2);
                $insDet->execute([':pb' => $noPb, ':bhn' => $item['id_bahan'], ':qty' => $qtyDiminta]);
            }
            $pdo->commit();
            flash("Permintaan bahan {$noPb} berhasil dibuat otomatis sesuai Qty Rencana Produksi ({$batchMultiplier} batch).");

        } elseif ($action === 'keluarkan_gudang') {
            $noPb = trim($_POST['no_pb'] ?? '');
            if ($noPb === '') {
                throw new RuntimeException('Nomor permintaan bahan tidak ditemukan.');
            }
            $pdo->beginTransaction();

            $stmtPB = $pdo->prepare("SELECT no_perintah, status_pb FROM permintaan_bahan WHERE no_pb = :pb FOR UPDATE");
            $stmtPB->execute([':pb' => $noPb]);
            $pbHeader = $stmtPB->fetch();
            if (!$pbHeader) {
                throw new RuntimeException('Dokumen permintaan bahan tidak ditemukan.');
            }
            if ($pbHeader['status_pb'] !== 'Diajukan') {
                throw new RuntimeException('Permintaan bahan ini sudah diproses. Stok tidak diubah kembali.');
            }

            $stmtOrder = $pdo->prepare("SELECT status_produksi FROM perintah_produksi WHERE no_perintah = :prd FOR UPDATE");
            $stmtOrder->execute([':prd' => $pbHeader['no_perintah']]);
            $statusOrder = $stmtOrder->fetchColumn();
            if (!in_array($statusOrder, ['Direncanakan', 'Produksi Ulang'], true)) {
                throw new RuntimeException('Perintah produksi tidak lagi berada pada tahap yang dapat menerima pengeluaran bahan.');
            }

            $stmtDet = $pdo->prepare("
                SELECT d.id_bahan, d.qty_diminta, b.*
                FROM detail_permintaan_bahan d
                JOIN bahan_baku b ON b.id_bahan = d.id_bahan
                WHERE d.no_pb = :pb
                FOR UPDATE
            ");
            $stmtDet->execute([':pb' => $noPb]);
            $detItems = $stmtDet->fetchAll();

            if (!$detItems) {
                throw new RuntimeException('Rincian permintaan bahan tidak ditemukan.');
            }

            $updStok = $pdo->prepare("UPDATE bahan_baku SET stok_saat_ini = stok_saat_ini - :qty WHERE id_bahan = :bhn AND stok_saat_ini >= :qty");
            $insMutasi = $pdo->prepare("
                INSERT INTO mutasi_stok (tanggal, jenis_item, id_item, jenis_mutasi, qty, no_referensi, id_user, nilai_mutasi)
                VALUES (NOW(), 'Bahan', :bhn, 'Keluar', :qty, :ref, :uid, :nilai)
            ");

            $peringatanStok = [];

            foreach ($detItems as $item) {
                $qtyKeluar = (float) $item['qty_diminta'];
                $stokAda   = (float) ($item['stok_saat_ini'] ?? 0);
                $stokMin   = (float) ($item['stok_minimum'] ?? 0);

                if ($stokAda < $qtyKeluar) {
                    throw new RuntimeException("Stok {$item['nama_bahan']} tidak mencukupi (tersedia: {$stokAda}, diminta: {$qtyKeluar}).");
                }

                // 1. Potong stok bahan baku
                $updStok->execute([':qty' => $qtyKeluar, ':bhn' => $item['id_bahan']]);
                if ($updStok->rowCount() !== 1) {
                    throw new RuntimeException("Stok {$item['nama_bahan']} berubah atau tidak mencukupi. Transaksi dibatalkan.");
                }
                $sisaStok = $stokAda - $qtyKeluar;

                // 2. Cek otomatis jika sisa stok menyentuh / di bawah stok minimum
                if ($sisaStok <= $stokMin) {
                    $peringatanStok[] = "{$item['nama_bahan']} (sisa {$sisaStok}, min {$stokMin})";
                }

                // 3. Catat ke kartu stok / mutasi_stok. Status dokumen yang dikunci
                // di awal transaksi mencegah pemotongan stok dan mutasi ganda.
                $harga = (float) ($item['harga_rata_rata'] ?? 0);
                $nilaiMutasi = round($qtyKeluar * $harga, 2);
                $insMutasi->execute([
                    ':bhn'   => $item['id_bahan'],
                    ':qty'   => $qtyKeluar,
                    ':ref'   => $noPb,
                    ':uid'   => $uid,
                    ':nilai' => $nilaiMutasi
                ]);
            }

            $pdo->prepare("UPDATE detail_permintaan_bahan SET qty_dikeluarkan = qty_diminta WHERE no_pb = :pb")
                ->execute([':pb' => $noPb]);

            $updPb = $pdo->prepare("UPDATE permintaan_bahan SET status_pb = 'Dikeluarkan', id_user_gudang = :uid WHERE no_pb = :pb AND status_pb = 'Diajukan'");
            $updPb->execute([':uid' => $uid, ':pb' => $noPb]);
            if ($updPb->rowCount() !== 1) {
                throw new RuntimeException('Status permintaan bahan berubah. Transaksi dibatalkan.');
            }

            // Pengeluaran bahan adalah pemicu produksi mulai berjalan.
            $updOrder = $pdo->prepare("
                UPDATE perintah_produksi
                SET status_produksi = 'Berjalan'
                WHERE no_perintah = :prd AND status_produksi IN ('Direncanakan', 'Produksi Ulang')
            ");
            $updOrder->execute([':prd' => $pbHeader['no_perintah']]);
            if ($updOrder->rowCount() !== 1) {
                throw new RuntimeException('Status perintah produksi gagal diperbarui. Transaksi dibatalkan.');
            }

            $pdo->commit();

            if ($peringatanStok) {
                flash("Bahan {$noPb} dikeluarkan. PERINGATAN STOK MENIPIS: " . implode(', ', $peringatanStok) . "!", 'error');
            } else {
                flash("Bahan untuk {$noPb} berhasil dikeluarkan gudang, stok berkurang & kartu mutasi tercatat.");
            }

        } elseif ($action === 'tolak_pb') {
            $noPb = $_POST['no_pb'] ?? '';
            $stmt = $pdo->prepare("UPDATE permintaan_bahan SET status_pb = 'Ditolak', id_user_gudang = :uid WHERE no_pb = :pb");
            $stmt->execute([':uid' => $uid, ':pb' => $noPb]);
            flash("Permintaan bahan {$noPb} ditolak.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($e->getMessage(), 'error');
    }
    header('Location: index.php?page=permintaan-bahan');
    exit;
}

$activeOrders = $pdo->query("
    SELECT pp.no_perintah, pp.qty_rencana, j.nama_produk
    FROM perintah_produksi pp
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    WHERE pp.status_produksi IN ('Direncanakan', 'Produksi Ulang')
      AND NOT EXISTS (
          SELECT 1 FROM permintaan_bahan pb2
          WHERE pb2.no_perintah = pp.no_perintah AND pb2.status_pb = 'Diajukan'
      )
    ORDER BY pp.no_perintah DESC
")->fetchAll();

$pbList = $pdo->query("
    SELECT pb.*, j.nama_produk
    FROM permintaan_bahan pb
    JOIN perintah_produksi pp ON pp.no_perintah = pb.no_perintah
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    ORDER BY pb.tanggal DESC, pb.no_pb DESC
")->fetchAll();

$detailStmt = $pdo->query("
    SELECT d.*, b.nama_bahan, b.satuan, b.stok_saat_ini
    FROM detail_permintaan_bahan d
    JOIN bahan_baku b ON b.id_bahan = d.id_bahan
");
$detailsByPb = [];
foreach ($detailStmt->fetchAll() as $d) {
    $detailsByPb[$d['no_pb']][] = $d;
}
?>

<div class="welcome-row">
    <div>
        <p class="eyebrow">SIA MBR / MODUL PR-1</p>
        <h1>Permintaan & Pengeluaran Bahan Baku</h1>
        <p class="muted">Pengajuan bahan otomatis berdasarkan BOM & Qty Rencana Produksi, serta deteksi stok minimum.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>

<section class="panel master-form-panel">
    <div class="panel-heading">
        <div>
            <h2>Buat Permintaan Bahan Baru</h2>
            <p>Sistem otomatis menghitung kebutuhan bahan dari BOM sesuai Qty Rencana Produksi.</p>
        </div>
    </div>
    <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create_pb">
        <div class="form-grid">
            <label class="form-field">
                <span>No. Perintah Produksi Aktif</span>
                <select name="no_perintah" class="form-control" required>
                    <option value="">-- Pilih Perintah Produksi --</option>
                    <?php foreach ($activeOrders as $o): ?>
                        <option value="<?= h($o['no_perintah']) ?>"><?= h($o['no_perintah'] . ' - ' . $o['nama_produk'] . ' (Qty: ' . $o['qty_rencana'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="form-field">
                <span>Pengali Batch BOM (Opsional - kosongkan untuk otomatis sesuai Qty)</span>
                <input type="number" name="jumlah_batch" class="form-control" step="0.5" min="0" placeholder="Otomatis ikut Qty Perintah Produksi">
            </label>
        </div>
        <div class="form-actions">
            <button type="submit" class="button button-primary">+ Ajukan Permintaan Bahan</button>
        </div>
    </form>
</section>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>Daftar Dokumen Permintaan Bahan</h2>
            <p>Klik "Keluarkan Bahan" (peran Gudang) untuk memotong stok bahan baku dan mencatat kartu mutasi.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>No. PB</th>
                    <th>Tanggal</th>
                    <th>No. Perintah</th>
                    <th>Produk</th>
                    <th>Rincian Bahan Diminta</th>
                    <th>Status</th>
                    <th>Aksi Gudang</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$pbList): ?>
                    <tr><td colspan="7" class="empty-cell">Belum ada dokumen permintaan bahan.</td></tr>
                <?php endif; ?>
                <?php foreach ($pbList as $pb): ?>
                    <tr>
                        <td class="table-strong"><?= h($pb['no_pb']) ?></td>
                        <td><?= h($pb['tanggal']) ?></td>
                        <td><?= h($pb['no_perintah']) ?></td>
                        <td><?= h($pb['nama_produk']) ?></td>
                        <td>
                            <?php foreach ($detailsByPb[$pb['no_pb']] ?? [] as $item): ?>
                                <div>• <?= h($item['nama_bahan']) ?>: <strong><?= formatQuantity($item['qty_diminta']) ?> <?= h($item['satuan']) ?></strong> <small class="muted">(Stok: <?= formatQuantity($item['stok_saat_ini']) ?>)</small></div>
                            <?php endforeach; ?>
                        </td>
                        <td>
                            <?php $cls = $pb['status_pb'] === 'Dikeluarkan' ? 'status-green' : ($pb['status_pb'] === 'Ditolak' ? 'status-amber' : 'status-blue'); ?>
                            <span class="status-pill <?= $cls ?>"><?= h($pb['status_pb']) ?></span>
                        </td>
                        <td>
                            <?php if ($pb['status_pb'] === 'Diajukan'): ?>
                                <div class="row-actions">
                                    <form method="post" class="inline-form">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="keluarkan_gudang">
                                        <input type="hidden" name="no_pb" value="<?= h($pb['no_pb']) ?>">
                                        <button type="submit" class="table-action">Keluarkan Bahan</button>
                                    </form>
                                    <form method="post" class="inline-form">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="tolak_pb">
                                        <input type="hidden" name="no_pb" value="<?= h($pb['no_pb']) ?>">
                                        <button type="submit" class="button button-danger" style="min-height:28px;padding:4px 8px;font-size:10px;">Tolak</button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <span class="muted">Selesai diproses</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>