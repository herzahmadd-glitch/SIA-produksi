<?php
$pdo = getPDO();

$mutasiList = $pdo->query("SELECT * FROM mutasi_stok ORDER BY tanggal DESC, id_mutasi DESC LIMIT 100")->fetchAll();
$stokMenipis = $pdo->query("SELECT * FROM v_stok_menipis ORDER BY kekurangan DESC")->fetchAll();
$hppSummary = $pdo->query("
    SELECT h.*, j.nama_produk, j.satuan
    FROM hpp_produksi h
    JOIN perintah_produksi pp ON pp.no_perintah = h.no_perintah
    JOIN barang_jadi j ON j.id_barang = pp.id_barang
    ORDER BY h.tanggal_hitung DESC
")->fetchAll();
?>

<div class="welcome-row">
    <div>
        <p class="eyebrow">SIA MBR / PELAPORAN & AUDIT TRAIL</p>
        <h1>Laporan Siklus Produksi</h1>
        <p class="muted">Kartu stok (mutasi persediaan), peringatan stok minimum, dan laporan harga pokok produksi.</p>
    </div>
    <button type="button" class="button button-secondary" onclick="window.print()">Cetak Laporan</button>
</div>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>Laporan Harga Pokok Produksi (HPP)</h2>
            <p>Rekapitulasi biaya produksi per perintah kerja yang telah selesai.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>Tanggal Hitung</th>
                    <th>No. Perintah</th>
                    <th>Produk</th>
                    <th>Biaya BB</th>
                    <th>Biaya TKL</th>
                    <th>Biaya BOP</th>
                    <th>Total HPP</th>
                    <th>Qty Jadi</th>
                    <th>HPP / Unit</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$hppSummary): ?>
                    <tr><td colspan="9" class="empty-cell">Belum ada data laporan HPP.</td></tr>
                <?php endif; ?>
                <?php foreach ($hppSummary as $row): ?>
                    <tr>
                        <td><?= h($row['tanggal_hitung']) ?></td>
                        <td class="table-strong"><?= h($row['no_perintah']) ?></td>
                        <td><?= h($row['nama_produk']) ?></td>
                        <td><?= formatRupiah($row['total_bb']) ?></td>
                        <td><?= formatRupiah($row['total_tkl']) ?></td>
                        <td><?= formatRupiah($row['total_bop']) ?></td>
                        <td class="table-strong"><?= formatRupiah($row['total_hpp']) ?></td>
                        <td><?= number_format((int) $row['qty_jadi'], 0, ',', '.') ?> <?= h($row['satuan']) ?></td>
                        <td class="stock-ok"><?= formatRupiah($row['hpp_per_unit']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>Kartu Stok / Mutasi Persediaan (mutasi_stok)</h2>
            <p>Jejak audit otomatis setiap pengeluaran bahan baku (PB) dan penerimaan barang jadi (PBJ).</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Jenis Item</th>
                    <th>Kode Item</th>
                    <th>Mutasi</th>
                    <th>Qty</th>
                    <th>No. Referensi</th>
                    <th>Nilai Mutasi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$mutasiList): ?>
                    <tr><td colspan="7" class="empty-cell">Belum ada catatan mutasi stok.</td></tr>
                <?php endif; ?>
                <?php foreach ($mutasiList as $m): ?>
                    <tr>
                        <td><?= h($m['tanggal']) ?></td>
                        <td><?= h($m['jenis_item']) ?></td>
                        <td class="table-strong"><?= h($m['id_item']) ?></td>
                        <td>
                            <span class="status-pill <?= $m['jenis_mutasi'] === 'Masuk' ? 'status-green' : 'status-amber' ?>"><?= h($m['jenis_mutasi']) ?></span>
                        </td>
                        <td><?= formatQuantity($m['qty']) ?></td>
                        <td><?= h($m['no_referensi']) ?></td>
                        <td><?= $m['nilai_mutasi'] !== null ? formatRupiah($m['nilai_mutasi']) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel table-panel">
    <div class="panel-heading">
        <div>
            <h2>Peringatan Bahan Baku di Bawah Stok Minimum (v_stok_menipis)</h2>
        </div>
    </div>
    <div class="table-wrap">
        <table class="master-table">
            <thead>
                <tr>
                    <th>Kode Bahan</th>
                    <th>Nama Bahan</th>
                    <th>Stok Saat Ini</th>
                    <th>Stok Minimum</th>
                    <th>Kekurangan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$stokMenipis): ?>
                    <tr><td colspan="5" class="empty-cell">Semua stok bahan baku dalam kondisi aman.</td></tr>
                <?php endif; ?>
                <?php foreach ($stokMenipis as $s): ?>
                    <tr>
                        <td class="table-strong"><?= h($s['id_bahan']) ?></td>
                        <td><?= h($s['nama_bahan']) ?></td>
                        <td class="stock-low"><?= formatQuantity($s['stok_saat_ini']) ?> <?= h($s['satuan']) ?></td>
                        <td><?= formatQuantity($s['stok_minimum']) ?> <?= h($s['satuan']) ?></td>
                        <td class="stock-low"><?= formatQuantity($s['kekurangan']) ?> <?= h($s['satuan']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
