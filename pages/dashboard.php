<?php
// Dashboard ringkasan siklus produksi.
$databaseError = null;
$counts = [
    'active_orders' => 0,
    'pending_material' => 0,
    'quality_stage' => 0,
    'low_stock' => 0,
];
$latestOrders = [];
$pendingActions = [];
$lowStockItems = [];
$pendingMaterialCount = 0;

try {
    $pdo = getPDO();

    // Semua angka di bawah berasal dari tabel dan kolom pada db_produksi.sql.
    $counts['active_orders'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM perintah_produksi WHERE status_produksi <> 'Selesai'"
    )->fetchColumn();

    $counts['pending_material'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM permintaan_bahan WHERE status_pb = 'Diajukan'"
    )->fetchColumn();
    $pendingMaterialCount = $counts['pending_material'];

    $counts['quality_stage'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM perintah_produksi WHERE status_produksi = 'Pemeriksaan Mutu'"
    )->fetchColumn();

    $counts['low_stock'] = (int) $pdo->query(
        'SELECT COUNT(*) FROM v_stok_menipis'
    )->fetchColumn();

    $latestOrders = $pdo->query(
        "SELECT pp.no_perintah, bj.nama_produk, pp.qty_rencana, pp.tanggal, pp.status_produksi
         FROM perintah_produksi AS pp
         INNER JOIN barang_jadi AS bj ON bj.id_barang = pp.id_barang
         ORDER BY pp.tanggal DESC, pp.no_perintah DESC
         LIMIT 5"
    )->fetchAll();

    $pendingRequests = $pdo->query(
        "SELECT pb.no_pb, pb.tanggal, pb.no_perintah
         FROM permintaan_bahan AS pb
         WHERE pb.status_pb = 'Diajukan'
         ORDER BY pb.tanggal DESC, pb.no_pb DESC
         LIMIT 3"
    )->fetchAll();

    foreach ($pendingRequests as $request) {
        $pendingActions[] = [
            'date' => date('d M Y', strtotime($request['tanggal'])),
            'title' => 'Permintaan bahan menunggu diproses',
            'detail' => $request['no_pb'] . ' · Perintah ' . $request['no_perintah'],
        ];
    }

    $lowStockItems = $pdo->query(
        'SELECT id_bahan, nama_bahan, stok_saat_ini, stok_minimum, satuan
         FROM v_stok_menipis
         ORDER BY kekurangan DESC
         LIMIT 3'
    )->fetchAll();

    foreach ($lowStockItems as $item) {
        $pendingActions[] = [
            'date' => 'Perlu diperhatikan',
            'title' => 'Stok bahan di bawah batas minimum',
            'detail' => $item['nama_bahan'] . ': ' . $item['stok_saat_ini'] . ' ' . $item['satuan']
                . ' (minimum ' . $item['stok_minimum'] . ' ' . $item['satuan'] . ')',
        ];
    }

    $qualityOrders = $pdo->query(
        "SELECT no_perintah, tanggal FROM perintah_produksi
         WHERE status_produksi = 'Pemeriksaan Mutu'
         ORDER BY tanggal DESC
         LIMIT 2"
    )->fetchAll();

    foreach ($qualityOrders as $order) {
        $pendingActions[] = [
            'date' => date('d M Y', strtotime($order['tanggal'])),
            'title' => 'Perintah berada pada tahap pemeriksaan mutu',
            'detail' => $order['no_perintah'],
        ];
    }

    $pendingActions = array_slice($pendingActions, 0, 5);
} catch (PDOException $exception) {
    // Detail kesalahan hanya ditampilkan di lingkungan lokal untuk membantu debugging.
    $databaseError = $exception->getMessage();
}


$summaryCards = [
    ['label' => 'Perintah Belum Selesai', 'value' => $counts['active_orders'], 'icon' => '▣', 'tone' => 'teal', 'note' => 'Status selain Selesai'],
    ['label' => 'Permintaan Bahan Diajukan', 'value' => $counts['pending_material'], 'icon' => '◷', 'tone' => 'blue', 'note' => 'Menunggu diproses gudang'],
    ['label' => 'Tahap Pemeriksaan Mutu', 'value' => $counts['quality_stage'], 'icon' => '✓', 'tone' => 'green', 'note' => 'Perintah berstatus Pemeriksaan Mutu'],
    ['label' => 'Bahan di Bawah Stok Minimum', 'value' => $counts['low_stock'], 'icon' => '⚠', 'tone' => 'amber', 'note' => 'Perlu perhatian persediaan'],
];

$productionSteps = [
    ['code' => 'PR-1', 'title' => 'Keluarkan bahan', 'status' => 'Permintaan bahan'],
    ['code' => 'PR-2', 'title' => 'Produksi & mutu', 'status' => 'Pemeriksaan hasil'],
    ['code' => 'PR-3', 'title' => 'Terima barang jadi', 'status' => 'Persediaan produk'],
    ['code' => 'PR-4', 'title' => 'Catat biaya', 'status' => 'BB · TKL · BOP'],
    ['code' => 'PR-5', 'title' => 'Hitung HPP', 'status' => 'Harga pokok produk'],
];

$statusClasses = [
    'Direncanakan' => 'status-blue',
    'Berjalan' => 'status-blue',
    'Pemeriksaan Mutu' => 'status-amber',
    'Produksi Ulang' => 'status-amber',
    'Disetujui' => 'status-green',
    'Selesai' => 'status-green',
];

?>
            <section class="welcome-row">
    <div class="welcome-brand">
        <img src="assets/img/muliaflow-logo.svg" alt="Logo MuliaFlow" class="welcome-logo">
        <div>
            <p class="eyebrow">SISTEM INFORMASI AKUNTANSI SIKLUS PRODUKSI</p>
            <h1>Selamat datang, <?= h($user["nama_lengkap"]) ?></h1>
            <p class="muted">Ringkasan aktivitas produksi berdasarkan data MySQL.</p>
        </div>
    </div>
    <a class="button button-primary" href="?page=perintah-produksi">+ Buat Perintah Produksi</a>
</section>

            <?php if ($databaseError !== null): ?>
                <section class="panel" style="padding:16px; margin-bottom:16px; border-color:#e9c5c5;">
                    <strong style="color:#9c3434;">Koneksi database belum berhasil.</strong>
                    <p class="muted" style="margin-bottom:6px;">Periksa apakah MySQL aktif dan konfigurasi di <code>config/database.php</code> sudah sesuai.</p>
                    <small><?= htmlspecialchars($databaseError) ?></small>
                </section>
            <?php endif; ?>

            <section class="dashboard-top-grid">
                <div class="summary-grid">
                    <?php foreach ($summaryCards as $card): ?>
                        <article class="summary-card">
                            <div class="summary-icon <?= htmlspecialchars($card['tone']) ?>"><?= htmlspecialchars($card['icon']) ?></div>
                            <div class="summary-copy">
                                <p><?= htmlspecialchars($card['label']) ?></p>
                                <strong><?= number_format((int) $card['value'], 0, ',', '.') ?></strong>
                                <small><?= htmlspecialchars($card['note']) ?></small>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <aside class="panel action-panel">
                    <div class="panel-heading">
                        <div>
                            <h2>Perlu Tindakan</h2>
                            <p class="muted">Diambil dari permintaan, stok, dan status produksi</p>
                        </div>
                        <span class="notification-count"><?= count($pendingActions) ?></span>
                    </div>
                    <div class="action-list">
                        <?php if (count($pendingActions) === 0): ?>
                            <div class="action-item"><div><strong>Tidak ada tindakan tertunda.</strong><p>Belum ada permintaan diajukan atau stok di bawah minimum.</p></div></div>
                        <?php else: ?>
                            <?php foreach ($pendingActions as $action): ?>
                                <div class="action-item">
                                    <span class="action-dot"></span>
                                    <div>
                                        <small><?= htmlspecialchars($action['date']) ?></small>
                                        <strong><?= htmlspecialchars($action['title']) ?></strong>
                                        <p><?= htmlspecialchars($action['detail']) ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </aside>
            </section>

            <section class="panel workflow-panel">
                <div class="panel-heading">
                    <div>
                        <h2>Alur Produksi</h2>
                        <p class="muted">Tahapan utama PR-1 sampai PR-5 sesuai rancangan database</p>
                    </div>
                    <span class="soft-label">5 Tahapan</span>
                </div>
                <div class="workflow-grid">
                    <?php foreach ($productionSteps as $step): ?>
                        <div class="workflow-step">
                            <span class="step-code"><?= htmlspecialchars($step['code']) ?></span>
                            <strong><?= htmlspecialchars($step['title']) ?></strong>
                            <small><?= htmlspecialchars($step['status']) ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel table-panel">
                <div class="panel-heading">
                    <div>
                        <h2>Perintah Produksi Terbaru</h2>
                        <p class="muted">Data diambil dari tabel perintah_produksi dan barang_jadi</p>
                    </div>
                    <a class="text-link" href="?page=perintah-produksi">Lihat semua <span aria-hidden="true">→</span></a>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>No. Perintah</th>
                                <th>Produk</th>
                                <th>Qty Rencana</th>
                                <th>Tanggal</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($latestOrders) === 0): ?>
                                <tr><td colspan="5" style="text-align:center; padding:24px;">Belum ada data perintah produksi di database.</td></tr>
                            <?php else: ?>
                                <?php foreach ($latestOrders as $order): ?>
                                    <?php $statusClass = $statusClasses[$order['status_produksi']] ?? 'status-blue'; ?>
                                    <tr>
                                        <td class="table-strong"><?= htmlspecialchars($order['no_perintah']) ?></td>
                                        <td><?= htmlspecialchars($order['nama_produk']) ?></td>
                                        <td><?= number_format((int) $order['qty_rencana'], 0, ',', '.') ?></td>
                                        <td><?= htmlspecialchars(date('d M Y', strtotime($order['tanggal']))) ?></td>
                                        <td><span class="status-pill <?= htmlspecialchars($statusClass) ?>"><?= htmlspecialchars($order['status_produksi']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <p class="demo-notice"><strong>Catatan:</strong> angka ringkasan dan daftar tindakan sudah membaca database MySQL. Alur lima tahap merupakan informasi navigasi proses, bukan status transaksi yang dihitung otomatis.</p>
