<?php
// Modul Perintah Produksi (PR-2)
$pdo = getPDO();
$flash = flash();

// Ambil daftar barang jadi aktif & BOM aktif
$products = $pdo->query("
    SELECT id_barang, nama_produk, varian, satuan
    FROM barang_jadi
    WHERE status_aktif = 1
    ORDER BY nama_produk ASC
")->fetchAll();

$boms = [];
try {
    $boms = $pdo->query("
        SELECT id_bom, id_barang, versi, status_aktif
        FROM bom
        WHERE status_aktif = 1
        ORDER BY id_bom DESC
    ")->fetchAll();
} catch (PDOException $e) {
}

// Generate nomor otomatis PRD-YYYYMM-XXXX
$prefix = 'PRD-' . date('Ym') . '-';
$lastNo = $pdo->query("SELECT no_perintah FROM perintah_produksi WHERE no_perintah LIKE '{$prefix}%' ORDER BY no_perintah DESC LIMIT 1")->fetchColumn();
$nextSeq = $lastNo ? ((int) substr($lastNo, -4) + 1) : 1;
$autoNoPerintah = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

// Proses Simpan Perintah Produksi Baru / Pengajuan Persetujuan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? 'create_pp';

        if ($action === 'create_pp') {
            $idBarang   = trim($_POST['id_barang'] ?? '');
            $idBom      = trim($_POST['id_bom'] ?? '');
            $qtyRencana = (int) ($_POST['qty_rencana'] ?? 0);
            $tglMulai   = trim($_POST['tanggal_mulai'] ?? '');
            $tglSelesai = trim($_POST['tanggal_selesai'] ?? '');
            $uid        = (int) ($user['id_user'] ?? 0);

            if ($idBarang === '') {
                throw new RuntimeException('Pilih produk jadi terlebih dahulu.');
            }
            if ($qtyRencana <= 0) {
                throw new RuntimeException('Qty rencana produksi harus lebih dari 0.');
            }
            if ($uid <= 0) {
                throw new RuntimeException('ID pengguna produksi tidak ditemukan. Silakan login ulang.');
            }
            $mulaiDate = DateTime::createFromFormat('Y-m-d', $tglMulai);
            $selesaiDate = DateTime::createFromFormat('Y-m-d', $tglSelesai);
            if (!$mulaiDate || $mulaiDate->format('Y-m-d') !== $tglMulai ||
                !$selesaiDate || $selesaiDate->format('Y-m-d') !== $tglSelesai) {
                throw new RuntimeException('Tanggal mulai dan selesai harus diisi dengan benar.');
            }
            if ($tglSelesai < $tglMulai) {
                throw new RuntimeException('Tanggal selesai rencana tidak boleh lebih awal dari tanggal mulai.');
            }

            // Validasi & sinkronisasi pasangan (id_bom, id_barang) untuk memenuhi constraint fk_pp_bom_barang
            if ($idBom !== '') {
                $cekBom = $pdo->prepare("SELECT id_bom FROM bom WHERE id_bom = :bom AND id_barang = :brg AND status_aktif = 1 LIMIT 1");
                $cekBom->execute([':bom' => $idBom, ':brg' => $idBarang]);
                if (!$cekBom->fetchColumn()) {
                    throw new RuntimeException('Versi BOM yang dipilih tidak sesuai dengan Produk Jadi tersebut.');
                }
            } else {
                $autoBom = $pdo->prepare("SELECT id_bom FROM bom WHERE id_barang = :brg AND status_aktif = 1 LIMIT 1");
                $autoBom->execute([':brg' => $idBarang]);
                $idBom = (string) $autoBom->fetchColumn();

                if ($idBom === '') {
                    throw new RuntimeException('Produk ini belum memiliki BOM aktif. Buat atau aktifkan BOM terlebih dahulu di menu BOM.');
                }
            }

            $stmt = $pdo->prepare("
                INSERT INTO perintah_produksi
                (no_perintah, tanggal, id_barang, id_bom, qty_rencana, tgl_mulai, tgl_selesai_rencana, status_produksi, status_persetujuan, id_user_produksi)
                VALUES (:no, CURDATE(), :brg, :bom, :qty, :mulai, :selesai, 'Direncanakan', 'Belum Diajukan', :uid)
            ");
            $stmt->execute([
                ':no'      => $autoNoPerintah,
                ':brg'     => $idBarang,
                ':bom'     => $idBom,
                ':qty'     => $qtyRencana,
                ':mulai'   => $tglMulai,
                ':selesai' => $tglSelesai,
                ':uid'     => $uid,
            ]);

            flash("Perintah produksi {$autoNoPerintah} berhasil disimpan.");
        } elseif ($action === 'ajukan_persetujuan') {
            $noPerintah = trim($_POST['no_perintah'] ?? '');
            if ($noPerintah === '') {
                throw new RuntimeException('Nomor perintah produksi tidak ditemukan.');
            }

            $pdo->prepare("
                UPDATE perintah_produksi
                SET status_persetujuan = 'Menunggu'
                WHERE no_perintah = :no
            ")->execute([':no' => $noPerintah]);

            flash("Perintah produksi {$noPerintah} berhasil diajukan ke Manajer Produksi.");
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'error');
    }

    header('Location: index.php?page=perintah-produksi');
    exit;
}

// Ambil daftar perintah produksi untuk tabel
$orders = $pdo->query("
    SELECT pp.*, pp.tgl_mulai AS tanggal_mulai, pp.tgl_selesai_rencana AS tanggal_selesai,
           j.nama_produk, j.satuan, b.versi
    FROM perintah_produksi pp
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    LEFT JOIN bom b ON b.id_bom = pp.id_bom
    ORDER BY pp.tanggal DESC, pp.no_perintah DESC
")->fetchAll();

$statusClasses = [
    'Direncanakan'     => 'status-blue',
    'Berjalan'         => 'status-blue',
    'Pemeriksaan Mutu' => 'status-amber',
    'Produksi Ulang'   => 'status-amber',
    'Disetujui'        => 'status-green',
    'Selesai'          => 'status-green',
];
?>

<div class="welcome-row">
    <div>
        <p class="eyebrow">SIA MBR / MODUL PR-2</p>
        <h1>Perintah Produksi</h1>
        <p class="muted">Perencanaan jadwal produksi, pelaksanaan, dan pengajuan persetujuan ke Manajer Produksi.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>

<section class="panel master-form-panel">
    <div class="panel-heading">
        <div>
            <h2>Buat Perintah Produksi Baru</h2>
            <p>Pastikan BOM aktif sudah tersedia untuk produk yang dipilih.</p>
        </div>
        <span class="soft-label">No. Otomatis: <?= h($autoNoPerintah) ?></span>
    </div>

    <form method="post" action="index.php?page=perintah-produksi">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create_pp">

        <div class="form-grid">
            <label class="form-field">
                <span>Produk Jadi *</span>
                <select name="id_barang" id="ppProdukSelect" class="form-control" required>
                    <option value="">-- Pilih Produk --</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= h($p['id_barang']) ?>">
                            <?= h($p['nama_produk']) ?> <?= $p['varian'] ? '(' . h($p['varian']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="form-field">
                <span>Versi BOM Aktif *</span>
                <select name="id_bom" id="ppBomSelect" class="form-control" required>
                    <option value="">-- Pilih BOM --</option>
                    <?php foreach ($boms as $b): ?>
                        <option value="<?= h($b['id_bom']) ?>" data-barang="<?= h($b['id_barang']) ?>">
                            <?= h($b['id_bom'] . ' — ' . ($b['versi'] ?? 'Aktif')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="form-field">
                <span>Qty Rencana Produksi *</span>
                <input type="number" name="qty_rencana" class="form-control" min="1" step="1" required placeholder="Contoh: 100">
            </label>

            <label class="form-field">
                <span>Tanggal Mulai Rencana *</span>
                <input type="date" name="tanggal_mulai" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </label>

            <label class="form-field">
                <span>Tanggal Selesai Rencana *</span>
                <input type="date" name="tanggal_selesai" class="form-control" value="<?= date('Y-m-d', strtotime('+2 days')) ?>" required>
            </label>
        </div>

        <div class="form-actions">
            <button type="submit" class="button button-primary">+ Simpan Perintah Produksi</button>
        </div>
    </form>
</section>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>Daftar Perintah Produksi</h2>
            <p>Alur status: Direncanakan → Berjalan → Pemeriksaan Mutu → Ajukan Persetujuan → Disetujui → Selesai.</p>
        </div>
    </div>

    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>No. Perintah</th>
                    <th>Tanggal</th>
                    <th>Produk (BOM)</th>
                    <th>Qty Rencana</th>
                    <th>Jadwal</th>
                    <th>Status Produksi</th>
                    <th>Persetujuan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$orders): ?>
                    <tr><td colspan="8" class="empty-cell">Belum ada data perintah produksi.</td></tr>
                <?php endif; ?>
                <?php foreach ($orders as $o): ?>
                    <?php
                        $stClass = $statusClasses[$o['status_produksi']] ?? 'status-blue';
                        $persetujuan = $o['status_persetujuan'] ?? 'Belum Diajukan';
                        $apClass = ($persetujuan === 'Disetujui') ? 'status-green' : (($persetujuan === 'Menunggu') ? 'status-amber' : 'status-blue');
                    ?>
                    <tr>
                        <td class="table-strong"><?= h($o['no_perintah']) ?></td>
                        <td><?= h($o['tanggal']) ?></td>
                        <td class="table-strong">
                            <?= h($o['nama_produk']) ?>
                            <small class="muted">(<?= h($o['versi'] ?: $o['id_bom']) ?>)</small>
                        </td>
                        <td><?= number_format((int) $o['qty_rencana'], 0, ',', '.') ?> <?= h($o['satuan']) ?></td>
                        <td><?= h($o['tanggal_mulai']) ?> s/d <?= h($o['tanggal_selesai']) ?></td>
                        <td><span class="status-pill <?= $stClass ?>"><?= h($o['status_produksi']) ?></span></td>
                        <td><span class="status-pill <?= $apClass ?>"><?= h($persetujuan) ?></span></td>
                        <td>
                            <?php if ($persetujuan === 'Belum Diajukan'): ?>
                                <form method="post" class="inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="ajukan_persetujuan">
                                    <input type="hidden" name="no_perintah" value="<?= h($o['no_perintah']) ?>">
                                    <button type="submit" class="table-action">Ajukan Persetujuan</button>
                                </form>
                            <?php else: ?>
                                <span class="muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const prodSelect = document.getElementById('ppProdukSelect');
    const bomSelect  = document.getElementById('ppBomSelect');
    if (!prodSelect || !bomSelect) return;

    function syncBomWithProduct() {
        const selectedProd = prodSelect.value;
        let firstMatch = '';

        Array.from(bomSelect.options).forEach(function(opt) {
            if (!opt.value) return;
            const isMatch = (opt.dataset.barang === selectedProd);
            opt.hidden = !isMatch;
            opt.disabled = !isMatch;
            if (isMatch && !firstMatch) {
                firstMatch = opt.value;
            }
        });

        bomSelect.value = firstMatch;
    }

    prodSelect.addEventListener('change', syncBomWithProduct);
    syncBomWithProduct();
});
</script>