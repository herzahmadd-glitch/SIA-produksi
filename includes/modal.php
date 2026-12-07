<?php
// Komponen Modal Dialog Global (Sesuai Desain Figma SIA MBR)
$flashData = function_exists('flash') ? flash() : null;
$flashType = '';
$flashTitle = '';
$flashMsg = '';

if ($flashData) {
    $isErr = ($flashData['type'] ?? '') === 'error' || ($flashData['type'] ?? '') === 'danger';
    $flashType  = $isErr ? 'error' : 'success';
    $flashTitle = $isErr ? 'Gagal!' : 'Berhasil!';
    $flashMsg   = (string) ($flashData['message'] ?? '');
}
?>
<div id="mfGlobalModal" class="mf-modal-overlay" aria-hidden="true"
     data-flash-type="<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?>"
     data-flash-title="<?= htmlspecialchars($flashTitle, ENT_QUOTES, 'UTF-8') ?>"
     data-flash-msg="<?= htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8') ?>"
     onclick="if(event.target === this && window._mfModalBackdropClose) closeMfModal()">
    <div class="mf-modal-card" role="dialog" aria-modal="true" aria-labelledby="mfModalTitle">
        <div id="mfModalIcon" class="mf-modal-icon"></div>
        <h3 id="mfModalTitle" class="mf-modal-title"></h3>
        <p id="mfModalDesc" class="mf-modal-desc"></p>
        <div id="mfModalActions" class="mf-modal-actions"></div>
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
        max-width: 345px;
        border-radius: 16px;
        padding: 28px 24px 24px;
        text-align: center;
        box-shadow: 0 20px 35px rgba(15, 23, 42, 0.16);
        animation: mfModalPop 0.16s ease-out;
        font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    @keyframes mfModalPop {
        from { opacity: 0; transform: scale(0.94); }
        to { opacity: 1; transform: scale(1); }
    }
    .mf-modal-icon {
        width: 52px;
        height: 52px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 14px;
    }
    .mf-modal-title {
        margin: 0 0 6px;
        font-size: 16px;
        font-weight: 700;
    }
    .mf-modal-desc {
        margin: 0 0 22px;
        font-size: 13px;
        color: #64748b;
        line-height: 1.45;
    }
    .mf-modal-actions {
        display: grid;
        gap: 10px;
    }
    .mf-modal-actions.cols-1 {
        grid-template-columns: 1fr;
    }
    .mf-modal-actions.cols-2 {
        grid-template-columns: 1fr 1fr;
    }
    .mf-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 10px 14px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        border: 1px solid transparent;
        transition: filter 0.15s, background 0.15s;
    }
    .mf-btn:hover {
        filter: brightness(0.94);
    }
    .mf-btn-outline {
        background: #ffffff;
        color: #334155;
        border-color: #cbd5e1;
    }
    .mf-btn-outline:hover {
        background: #f8fafc;
        filter: none;
    }
</style>

<script>
(function() {
    const PRESETS = {
        save_confirm: {
            iconBg: '#e0f2fe', iconColor: '#0284c7', titleColor: '#0369a1', btnBg: '#0284c7',
            svg: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>'
        },
        success: {
            iconBg: '#ccfbf1', iconColor: '#0f766e', titleColor: '#0f766e', btnBg: '#0f766e',
            svg: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>'
        },
        error: {
            iconBg: '#fee2e2', iconColor: '#dc2626', titleColor: '#dc2626', btnBg: '#dc2626',
            svg: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>'
        },
        warning: {
            iconBg: '#fef3c7', iconColor: '#d97706', titleColor: '#b45309', btnBg: '#d97706',
            svg: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>'
        },
        delete_confirm: {
            iconBg: '#fee2e2', iconColor: '#dc2626', titleColor: '#dc2626', btnBg: '#dc2626',
            svg: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>'
        },
        unsaved: {
            iconBg: '#fef3c7', iconColor: '#d97706', titleColor: '#b45309', btnBg: '#d97706',
            svg: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>'
        },
        info: {
            iconBg: '#e0f2fe', iconColor: '#0284c7', titleColor: '#0369a1', btnBg: '#0284c7',
            svg: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
        },
        logout: {
            iconBg: '#f1f5f9', iconColor: '#475569', titleColor: '#1e293b', btnBg: '#334155',
            svg: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>'
        }
    };

    window.showMfModal = function(opts) {
        const type = opts.type || 'info';
        const p = PRESETS[type] || PRESETS.info;
        const overlay = document.getElementById('mfGlobalModal');
        const iconEl = document.getElementById('mfModalIcon');
        const titleEl = document.getElementById('mfModalTitle');
        const descEl = document.getElementById('mfModalDesc');
        const actionsEl = document.getElementById('mfModalActions');

        if (!overlay) return;

        iconEl.style.background = p.iconBg;
        iconEl.style.color = p.iconColor;
        iconEl.innerHTML = p.svg;

        titleEl.style.color = p.titleColor;
        titleEl.textContent = opts.title || '';
        descEl.textContent = opts.message || '';

        actionsEl.innerHTML = '';
        const hasCancel = Boolean(opts.cancelText);
        actionsEl.className = 'mf-modal-actions ' + (hasCancel ? 'cols-2' : 'cols-1');

        const confirmBtn = document.createElement(opts.confirmHref ? 'a' : 'button');
        confirmBtn.className = 'mf-btn';
        confirmBtn.style.background = p.btnBg;
        confirmBtn.style.color = '#ffffff';
        confirmBtn.textContent = opts.confirmText || 'Mengerti';
        if (opts.confirmHref) {
            confirmBtn.href = opts.confirmHref;
        } else {
            confirmBtn.type = 'button';
            confirmBtn.onclick = function() {
                closeMfModal();
                if (typeof opts.onConfirm === 'function') opts.onConfirm();
            };
        }
        actionsEl.appendChild(confirmBtn);

        if (hasCancel) {
            const cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 'mf-btn mf-btn-outline';
            cancelBtn.textContent = opts.cancelText;
            cancelBtn.onclick = function() {
                closeMfModal();
                if (typeof opts.onCancel === 'function') opts.onCancel();
            };
            actionsEl.appendChild(cancelBtn);
        }

        window._mfModalBackdropClose = opts.backdropClose !== false;
        overlay.classList.add('is-open');
    };

    window.closeMfModal = function() {
        const overlay = document.getElementById('mfGlobalModal');
        if (overlay) overlay.classList.remove('is-open');
    };

    window.openLogoutModal = function(e) {
        if (e) e.preventDefault();
        showMfModal({
            type: 'logout',
            title: 'Keluar dari akun?',
            message: 'Anda perlu masuk lagi untuk membuka aplikasi',
            confirmText: 'Keluar',
            confirmHref: 'logout.php',
            cancelText: 'Batal'
        });
    };

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeMfModal();
    });

    document.addEventListener('DOMContentLoaded', function() {
        const overlay = document.getElementById('mfGlobalModal');

        // 1. Tampilkan flash message PHP jika ada (dibaca dari atribut data-*)
        if (overlay && overlay.dataset.flashMsg) {
            showMfModal({
                type: overlay.dataset.flashType || 'success',
                title: overlay.dataset.flashTitle || 'Berhasil!',
                message: overlay.dataset.flashMsg,
                confirmText: 'Mengerti'
            });
        }

        // 2. Tangkap banner alert bawaan halaman (Sukses / Error / Stok Kurang)
        const alertEl = document.querySelector('.alert, .alert-success, .alert-danger, .alert-error');
        if (alertEl && alertEl.textContent.trim() !== '') {
            const msg = alertEl.textContent.trim();
            const lower = msg.toLowerCase();
            const isStokError = lower.includes('stok') || lower.includes('mencukupi');
            const isError = isStokError || lower.includes('gagal') || lower.includes('error') || alertEl.className.includes('danger') || alertEl.className.includes('error');

            alertEl.style.display = 'none';

            showMfModal({
                type: isStokError ? 'warning' : (isError ? 'error' : 'success'),
                title: isStokError ? 'Qty melebihi stok' : (isError ? 'Gagal!' : 'Berhasil!'),
                message: msg,
                confirmText: isStokError ? 'Perbaiki Jumlah' : 'Mengerti'
            });
        }

        // 3. Validasi kolom wajib & konfirmasi simpan / hapus pada form
        let isFormDirty = false;
        let activeEditForm = null;

        document.querySelectorAll('form').forEach(function(form) {
            form.setAttribute('novalidate', 'true');

            const method = (form.getAttribute('method') || 'get').toLowerCase();
            const postAction = form.querySelector('input[name="post_action"]');
            const isDeleteForm = postAction && postAction.value.startsWith('delete_');

            if (method === 'post' && !isDeleteForm) {
                activeEditForm = form;
                form.addEventListener('input', function() { isFormDirty = true; });
                form.addEventListener('change', function() { isFormDirty = true; });
                form.addEventListener('submit', function() { isFormDirty = false; });
            }

            const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
            const btnText = submitBtn ? (submitBtn.textContent || submitBtn.value || '').toLowerCase() : '';

            form.addEventListener('submit', function(e) {
                if (form.dataset.confirmed === 'true') return;

                // Cek kolom wajib kosong
                const requiredFields = form.querySelectorAll('[required]');
                for (const field of requiredFields) {
                    if (!field.value || field.value.trim() === '') {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        showMfModal({
                            type: 'warning',
                            title: 'Data belum lengkap',
                            message: 'Isi semua kolom wajib terlebih dahulu sebelum menyimpan.',
                            confirmText: 'Lengkapi Data',
                            onConfirm: function() { field.focus(); }
                        });
                        return;
                    }
                }

                // Konfirmasi Hapus
                if (btnText.includes('hapus')) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    showMfModal({
                        type: 'delete_confirm',
                        title: 'Hapus data ini?',
                        message: 'Data yang dihapus tidak dapat dikembalikan.',
                        confirmText: 'Hapus',
                        cancelText: 'Batal',
                        onConfirm: function() {
                            form.dataset.confirmed = 'true';
                            form.submit();
                        }
                    });
                    return;
                }

                // Konfirmasi Simpan Permintaan
                if (btnText.includes('ajukan permintaan') || btnText.includes('simpan permintaan')) {
                    e.preventDefault();
                    showMfModal({
                        type: 'save_confirm',
                        title: 'Simpan permintaan?',
                        message: 'Pastikan bahan dan jumlah sudah benar.',
                        confirmText: 'Simpan',
                        cancelText: 'Batal',
                        onConfirm: function() {
                            form.dataset.confirmed = 'true';
                            form.submit();
                        }
                    });
                }
            }, true);
        });

        // 4. Tangkap klik link Hapus
        document.querySelectorAll('a[href]').forEach(function(link) {
            if (link.textContent.trim().toLowerCase().includes('hapus')) {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    const targetUrl = link.href;
                    showMfModal({
                        type: 'delete_confirm',
                        title: 'Hapus data ini?',
                        message: 'Data yang dihapus tidak dapat dikembalikan.',
                        confirmText: 'Hapus',
                        cancelText: 'Batal',
                        onConfirm: function() { window.location.href = targetUrl; }
                    });
                });
            }
        });

        // 5. Peringatan perubahan belum disimpan saat pindah halaman
        if (activeEditForm) {
            document.querySelectorAll('a[href]').forEach(function(link) {
                const href = link.getAttribute('href');
                if (!href || href.startsWith('#') || link.hasAttribute('onclick')) return;

                link.addEventListener('click', function(e) {
                    if (!isFormDirty) return;
                    e.preventDefault();
                    const targetUrl = link.href;

                    showMfModal({
                        type: 'unsaved',
                        title: 'Perubahan belum disimpan',
                        message: 'Keluar sekarang akan menghapus perubahan baru.',
                        confirmText: 'Simpan',
                        cancelText: 'Keluar',
                        onConfirm: function() {
                            const submitBtn = activeEditForm.querySelector('button[type="submit"], input[type="submit"]');
                            if (submitBtn) submitBtn.click();
                            else activeEditForm.submit();
                        },
                        onCancel: function() {
                            isFormDirty = false;
                            window.location.href = targetUrl;
                        }
                    });
                });
            });
        }
    });
})();
</script>