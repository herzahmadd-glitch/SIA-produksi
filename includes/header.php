<?php
// Ambil daftar notifikasi dengan cache session 60 detik agar pindah halaman instan
$headerNotifs = [];
if (
    isset($_SESSION['header_notifs'], $_SESSION['header_notifs_time']) &&
    (time() - $_SESSION['header_notifs_time'] < 60) &&
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
) {
    $headerNotifs = $_SESSION['header_notifs'];
} else {
    try {
        $pdoHeader = getPDO();

        // 1. Permintaan bahan yang menunggu diproses gudang
        $pbRows = $pdoHeader->query("SELECT no_pb, no_perintah, tanggal FROM permintaan_bahan WHERE status_pb = 'Diajukan' ORDER BY tanggal DESC LIMIT 3")->fetchAll();
        foreach ($pbRows as $r) {
            $headerNotifs[] = [
                'tone'  => 'amber',
                'title' => 'Permintaan bahan menunggu diproses',
                'desc'  => $r['no_pb'] . ' · Perintah ' . $r['no_perintah'],
                'link'  => '?page=permintaan-bahan'
            ];
        }

        // 2. Bahan baku di bawah stok minimum
        $stokRows = $pdoHeader->query("SELECT nama_bahan, stok_saat_ini, stok_minimum, satuan FROM v_stok_menipis ORDER BY kekurangan DESC LIMIT 3")->fetchAll();
        foreach ($stokRows as $s) {
            $headerNotifs[] = [
                'tone'  => 'red',
                'title' => 'Stok bahan baku menipis',
                'desc'  => $s['nama_bahan'] . ': sisa ' . formatQuantity($s['stok_saat_ini']) . ' ' . $s['satuan'] . ' (min ' . formatQuantity($s['stok_minimum']) . ')',
                'link'  => '?page=master-bahan&tab=bahan-baku'
            ];
        }

        // 3. Perintah produksi dalam tahap pemeriksaan mutu
        $qcRows = $pdoHeader->query("SELECT no_perintah FROM perintah_produksi WHERE status_produksi = 'Pemeriksaan Mutu' LIMIT 2")->fetchAll();
        foreach ($qcRows as $q) {
            $headerNotifs[] = [
                'tone'  => 'blue',
                'title' => 'Menunggu pemeriksaan mutu (QC)',
                'desc'  => 'Perintah produksi ' . $q['no_perintah'],
                'link'  => '?page=pemeriksaan-mutu'
            ];
        }

        $_SESSION['header_notifs'] = $headerNotifs;
        $_SESSION['header_notifs_time'] = time();
    } catch (Throwable $e) {
    }
}
$notifTotal = count($headerNotifs);
?>

<header class="topbar" style="background: #07575b; color: #ffffff; border-bottom: 1px solid rgba(255,255,255,0.12); position: relative;">
    <div class="topbar-left">
        <button class="mobile-menu-button" type="button" aria-label="Buka menu" style="color: #ffffff;" onclick="document.body.classList.toggle('sidebar-open')">☰</button>
        <span class="topbar-context" style="color: rgba(255,255,255,0.85);">Sistem Informasi Akuntansi · Siklus Produksi</span>
    </div>

    <div class="topbar-user" style="display: flex; align-items: center; gap: 14px; position: relative;">
        <!-- Tombol Lonceng Notifikasi -->
        <div style="position: relative;">
            <button id="notifBellBtn" class="icon-button" type="button" aria-label="Notifikasi" onclick="toggleNotifDropdown(event)" style="position: relative; background: rgba(255,255,255,0.14); color: #ffffff; border: none; width: 36px; height: 36px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; cursor: pointer;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                </svg>
                <?php if ($notifTotal > 0): ?>
                    <span style="position: absolute; top: -2px; right: -2px; min-width: 17px; height: 17px; padding: 0 4px; background: #f59e0b; color: #1e293b; font-size: 10px; font-weight: 800; border-radius: 99px; display: flex; align-items: center; justify-content: center; border: 2px solid #07575b;">
                        <?= $notifTotal ?>
                    </span>
                <?php endif; ?>
            </button>

            <!-- Dropdown Panel Notifikasi -->
            <div id="notifDropdown" style="display: none; position: absolute; right: 0; top: 46px; width: 320px; background: #ffffff; color: #1e293b; border-radius: 14px; box-shadow: 0 16px 36px rgba(15, 23, 42, 0.18); border: 1px solid #e2e8f0; z-index: 9998; overflow: hidden;">
                <div style="padding: 13px 16px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between;">
                    <strong style="font-size: 13px; color: #07575b;">Notifikasi Sistem</strong>
                    <span style="background: #fef3c7; color: #92400e; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 99px;"><?= $notifTotal ?> Baru</span>
                </div>
                <div style="max-height: 290px; overflow-y: auto;">
                    <?php if ($notifTotal === 0): ?>
                        <div style="padding: 24px 16px; text-align: center; color: #64748b; font-size: 12.5px;">
                            Tidak ada notifikasi tertunda saat ini.
                        </div>
                    <?php else: ?>
                        <?php foreach ($headerNotifs as $n): ?>
                            <?php $dotColor = $n['tone'] === 'red' ? '#ef4444' : ($n['tone'] === 'amber' ? '#f59e0b' : '#0284c7'); ?>
                            <a href="<?= h($n['link']) ?>" style="display: flex; align-items: flex-start; gap: 10px; padding: 12px 16px; border-bottom: 1px solid #f1f5f9; text-decoration: none; color: inherit; transition: background 0.15s;" onmouseover="this.style.background='#f0fdfa'" onmouseout="this.style.background='#ffffff'">
                                <span style="width: 8px; height: 8px; border-radius: 50%; background: <?= $dotColor ?>; margin-top: 5px; flex-shrink: 0;"></span>
                                <div style="line-height: 1.35;">
                                    <strong style="display: block; font-size: 12.5px; color: #1e293b;"><?= h($n['title']) ?></strong>
                                    <small style="display: block; font-size: 11.5px; color: #64748b; margin-top: 2px;"><?= h($n['desc']) ?></small>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <a href="?page=dashboard" style="display: block; text-align: center; padding: 10px; background: #f8fafc; color: #07575b; font-size: 12px; font-weight: 700; text-decoration: none; border-top: 1px solid #e2e8f0;">
                    Lihat Semua di Dashboard →
                </a>
            </div>
        </div>

        <!-- Profil & Peran User -->
        <div style="display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,0.1); padding: 4px 12px 4px 6px; border-radius: 99px;">
            <div class="user-avatar" style="width: 28px; height: 28px; border-radius: 50%; background: #ffffff; color: #07575b; font-size: 11px; font-weight: 700; display: flex; align-items: center; justify-content: center;">
                <?= h(initials($user['nama_lengkap'])) ?>
            </div>
            <div class="user-info" style="line-height: 1.2;">
                <strong style="display: block; color: #ffffff; font-size: 12.5px;"><?= h($user['peran']) ?></strong>
                <small style="color: rgba(255,255,255,0.75); font-size: 11px;"><?= h($user['nama_lengkap']) ?></small>
            </div>
        </div>
    </div>
</header>

<script>
function toggleNotifDropdown(e) {
    if (e) e.stopPropagation();
    const box = document.getElementById('notifDropdown');
    if (!box) return;
    box.style.display = (box.style.display === 'block') ? 'none' : 'block';
}
document.addEventListener('click', function(e) {
    const box = document.getElementById('notifDropdown');
    const btn = document.getElementById('notifBellBtn');
    if (box && btn && !box.contains(e.target) && !btn.contains(e.target)) {
        box.style.display = 'none';
    }
});
</script>