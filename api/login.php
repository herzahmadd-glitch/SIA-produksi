<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (currentUser() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';
$availableRoles = [];

try {
    $availableRoles = getPDO()->query("
        SELECT peran
        FROM pengguna
        WHERE status_aktif = 1
        GROUP BY peran
        ORDER BY CASE peran
            WHEN 'Manajer Produksi' THEN 1
            WHEN 'Staff Produksi' THEN 2
            WHEN 'Staff Gudang' THEN 3
            WHEN 'Staff QC' THEN 4
            WHEN 'Staff Akuntansi' THEN 5
            ELSE 6
        END, peran
    ")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $error = 'Daftar role tidak dapat dimuat. Periksa koneksi database.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $role = trim((string) ($_POST['role_login'] ?? ''));

        if ($role === '') {
            throw new RuntimeException('Pilih role terlebih dahulu.');
        }

        $stmt = getPDO()->prepare("
            SELECT id_user, nama_lengkap, peran
            FROM pengguna
            WHERE status_aktif = 1 AND peran = :peran
            ORDER BY id_user
            LIMIT 1
        ");
        $stmt->execute([':peran' => $role]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            throw new RuntimeException('Tidak ada akun aktif untuk role tersebut.');
        }

        // Mode akses cepat untuk demo/pengujian. Setiap role masuk memakai akun aktif pertama.
        session_regenerate_id(true);
        $uid = (int) $user['id_user'];
        $_SESSION['sia_user_id'] = $uid;
        $_SESSION['sia_user_profile'] = [
            'id_user' => $uid,
            'nama_lengkap' => $user['nama_lengkap'],
            'peran' => $user['peran'],
            'ready' => true,
        ];
        $_SESSION['just_logged_in'] = true;
        setAuthCookie($uid);
        header('Location: index.php');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#07575b">
    <title>Login | SIA MBR</title>
    <link rel="stylesheet" href="assets/css/style.css?v=9">
    <link rel="icon" type="image/svg+xml" href="assets/img/muliaflow-logo.svg">
    <style>
        * { box-sizing: border-box; }
        body.login-page {
            margin: 0; min-height: 100vh; display: flex; align-items: center;
            justify-content: center; background: #f1f5f9; padding: 18px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        .login-card {
            width: 100%; max-width: 460px; padding: 32px 28px; background: #fff;
            border: 1px solid #e2e8f0; border-radius: 16px;
            box-shadow: 0 10px 28px rgba(7,87,91,.08);
        }
        .login-brand { text-align: center; margin-bottom: 26px; }
        .login-brand img { width: 52px; height: 52px; margin-bottom: 8px; }
        .login-brand h1 { margin: 0; font-size: 23px; color: #07575b; }
        .login-brand p { margin: 5px 0 0; font-size: 13px; color: #64748b; }
        .section-title { margin: 0 0 13px; text-align: center; color: #334155; font-size: 14px; font-weight: 650; }
        .role-list { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .role-button {
            min-height: 62px; padding: 12px; display: flex; align-items: center;
            justify-content: space-between; gap: 8px; border: 1px solid #cbd5e1;
            border-radius: 10px; background: #fff; color: #0f172a;
            font-size: 13px; font-weight: 650; text-align: left; cursor: pointer;
        }
        .role-button:hover { border-color: #07575b; background: #f0fdfa; color: #07575b; }
        .role-button:active { transform: scale(.99); }
        .role-arrow { color: #07575b; font-size: 18px; }
        .alert-error {
            margin-bottom: 14px; padding: 10px 12px; border-radius: 8px;
            border: 1px solid #fecaca; background: #fef2f2; color: #b91c1c;
            text-align: center; font-size: 13px;
        }
        .login-note { margin: 18px 0 0; text-align: center; color: #94a3b8; font-size: 11px; }
        @media (max-width: 360px) { .role-list { grid-template-columns: 1fr; } }
    </style>
</head>
<body class="login-page">
    <div class="login-card">
        <div class="login-brand">
            <img src="assets/img/muliaflow-logo.svg" alt="Logo SIA MBR">
            <h1>SIA MBR</h1>
            <p>Sistem Informasi Akuntansi · Siklus Produksi</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert-error"><?= h($error) ?></div>
        <?php endif; ?>

        <p class="section-title">Pilih role untuk masuk otomatis</p>
        <?php if ($availableRoles): ?>
            <form method="POST" action="login.php" class="role-list">
                <?= csrfField() ?>
                <?php foreach ($availableRoles as $role): ?>
                    <button type="submit" class="role-button" name="role_login" value="<?= h($role) ?>">
                        <span><?= h($role) ?></span>
                        <span class="role-arrow">›</span>
                    </button>
                <?php endforeach; ?>
            </form>
        <?php else: ?>
            <div class="alert-error">Belum ada role aktif di tabel pengguna.</div>
        <?php endif; ?>

    </div>

    <script>
        // Tombol role mengirim form POST dengan token CSRF.
    </script></body>
</html>