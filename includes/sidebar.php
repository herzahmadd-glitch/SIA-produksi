<?php
// Sidebar dipakai bersama oleh seluruh halaman.
$sidebarIcons = [
    'dashboard' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>',
    'master-bahan' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>',
    'bom' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
    'perintah-produksi' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M9 14l2 2 4-4"/></svg>',
    'permintaan-bahan' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><polyline points="9 15 12 12 15 15"/></svg>',
    'pemeriksaan-mutu' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>',
    'penerimaan-barang' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>',
    'persetujuan' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="9 12 11 14 15 10"/></svg>',
    'biaya-hpp' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2"/><line x1="8" y1="6" x2="16" y2="6"/><line x1="16" y1="14" x2="16" y2="18"/><path d="M16 10h.01"/><path d="M12 10h.01"/><path d="M8 10h.01"/><path d="M12 14h.01"/><path d="M8 14h.01"/><path d="M12 18h.01"/><path d="M8 18h.01"/></svg>',
    'laporan' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>'
];
?>
<aside class="sidebar">
    <a class="brand" href="index.php" style="display: flex; align-items: center; gap: 10px; text-decoration: none; padding: 18px 20px;">
        <div style="width: 34px; height: 34px; border-radius: 8px; background: rgba(255,255,255,0.16); display: flex; align-items: center; justify-content: center; color: #fff;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 20a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8l-7 5V8l-7 5V4a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/>
            </svg>
        </div>
        <div style="line-height: 1.2;">
            <strong style="display: block; color: #ffffff; font-size: 16px; letter-spacing: 0.3px;">SIA MBR</strong>
            <small style="color: rgba(255,255,255,0.72); font-size: 11px;">Siklus Produksi</small>
        </div>
    </a>

    <p class="sidebar-section-label">MENU</p>
    <nav class="sidebar-nav" aria-label="Navigasi utama">
        <?php foreach (MENUS as $key => $menu): ?>
            <a class="nav-link <?= $activePage === $key ? 'active' : '' ?>" href="?page=<?= urlencode($key) ?>">
                <span class="nav-icon" style="display: inline-flex; align-items: center; justify-content: center;">
                    <?= $sidebarIcons[$key] ?? h($menu['icon']) ?>
                </span>
                <span><?= h($menu['label']) ?></span>
                <?php if ($key === 'permintaan-bahan' && $pendingMaterialCount > 0): ?>
                    <span class="nav-badge"><?= (int) $pendingMaterialCount ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <a class="logout-link" href="logout.php" onclick="openLogoutModal(event)">
        <span class="nav-icon" style="display: inline-flex; align-items: center; justify-content: center;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        </span> Keluar
    </a>
</aside>

<!-- Modal Konfirmasi Keluar (Sesuai Desain Figma) -->
<div id="logoutModal" class="mf-modal-overlay" aria-hidden="true" onclick="if(event.target === this) closeLogoutModal()">
    <div class="mf-modal-card" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle">
        <div class="mf-modal-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#475569" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                <polyline points="16 17 21 12 16 7"/>
                <line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
        </div>
        <h3 id="logoutModalTitle" class="mf-modal-title">Keluar dari akun?</h3>
        <p class="mf-modal-desc">Anda perlu masuk lagi untuk membuka aplikasi</p>
        <div class="mf-modal-actions">
            <a href="logout.php" class="mf-btn-confirm">Keluar</a>
            <button type="button" class="mf-btn-cancel" onclick="closeLogoutModal()">Batal</button>
        </div>
    </div>
</div>

<style>
    .mf-modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.45);
        backdrop-filter: blur(2px);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 9999;
        padding: 16px;
    }
    .mf-modal-overlay.is-open {
        display: flex;
    }
    .mf-modal-card {
        background: #ffffff;
        width: 100%;
        max-width: 340px;
        border-radius: 16px;
        padding: 28px 24px 24px;
        text-align: center;
        box-shadow: 0 20px 35px rgba(15, 23, 42, 0.15);
        animation: mfModalPop 0.16s ease-out;
    }
    @keyframes mfModalPop {
        from { opacity: 0; transform: scale(0.95); }
        to { opacity: 1; transform: scale(1); }
    }
    .mf-modal-icon {
        width: 52px;
        height: 52px;
        border-radius: 50%;
        background: #f1f5f9;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 14px;
    }
    .mf-modal-title {
        margin: 0 0 6px;
        font-size: 16px;
        font-weight: 700;
        color: #1e293b;
    }
    .mf-modal-desc {
        margin: 0 0 22px;
        font-size: 13px;
        color: #64748b;
        line-height: 1.45;
    }
    .mf-modal-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }
    .mf-btn-confirm {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 10px 14px;
        background: #334155;
        color: #ffffff;
        text-decoration: none;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        transition: background 0.15s;
    }
    .mf-btn-confirm:hover {
        background: #1e293b;
    }
    .mf-btn-cancel {
        padding: 10px 14px;
        background: #ffffff;
        color: #334155;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        transition: background 0.15s;
    }
    .mf-btn-cancel:hover {
        background: #f8fafc;
    }
</style>

<script>
    function openLogoutModal(e) {
        if (e) e.preventDefault();
        const modal = document.getElementById('logoutModal');
        if (modal) modal.classList.add('is-open');
    }
    function closeLogoutModal() {
        const modal = document.getElementById('logoutModal');
        if (modal) modal.classList.remove('is-open');
    }
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeLogoutModal();
    });
</script>