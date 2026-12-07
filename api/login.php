<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (currentUser() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $namaLengkap = trim((string) ($_POST['nama_lengkap'] ?? ''));
        $password    = (string) ($_POST['password'] ?? '');

        if ($namaLengkap === '' || $password === '') {$error = 'Nama lengkap dan password wajib diisi.';
        } else {
            $stmt = getPDO()->prepare('SELECT id_user, nama_lengkap, peran, password, status_aktif FROM pengguna WHERE LOWER(nama_lengkap) = LOWER(:nama) LIMIT 1');
            $stmt->execute([':nama' =>$namaLengkap]);
            $user =$stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                if ((int) ($user['status_aktif'] ?? 1) !== 1) {$error = 'Akun Anda tidak aktif. Hubungi administrator.';
                } else {
                    $dbPass = (string) ($user['password'] ?? '');
                    if ($dbPass !== '' && (password_verify($password,$dbPass) || hash_equals($dbPass,$password))) {
                        $uid = (int)$user['id_user'];
                        $_SESSION['sia_user_id'] =$uid;
                        $_SESSION['sia_user_profile'] = [
                            'id_user'      => $uid,
                            'nama_lengkap' => $user['nama_lengkap'],
                            'peran'        => $user['peran'],
                            'ready'        => true,
                        ];
                        $_SESSION['just_logged_in'] = true;
                        setAuthCookie($uid);
                        header('Location: index.php');
                        exit;
                    }
                    $error = 'Nama lengkap atau password salah.';
                }
            } else {
                $error = 'Nama lengkap atau password salah.';
            }
        }
    } catch (Throwable $e) {
        $error =$e->getMessage();
    }
}

$availableUsers = [];
try {
    $availableUsers = getPDO()->query('SELECT nama_lengkap, peran FROM pengguna WHERE status_aktif = 1 ORDER BY id_user')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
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
        body.login-page {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f1f5f9;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            padding: 16px;
        }
        .login-card {
            background: #ffffff;
            width: 100%;
            max-width: 410px;
            padding: 34px 30px;
            border-radius: 14px;
            box-shadow: 0 10px 28px rgba(7, 87, 91, 0.08);
            border: 1px solid #e2e8f0;
        }
        .login-brand {
            text-align: center;
            margin-bottom: 24px;
        }
        .login-brand img {
            width: 50px;
            height: 50px;
            margin-bottom: 8px;
        }
        .login-brand h1 {
            margin: 0;
            font-size: 22px;
            color: #07575b;
            font-weight: 700;
        }
        .login-brand p {
            margin: 4px 0 0;
            font-size: 13px;
            color: #64748b;
        }
        .form-group {
            margin-bottom: 14px;
        }
        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #334155;
            margin-bottom: 6px;
        }
        .form-group input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
            box-sizing: border-box;
        }
        .form-group input:focus {
            outline: none;
            border-color: #07575b;
            box-shadow: 0 0 0 3px rgba(7, 87, 91, 0.12);
        }
        .btn-login {
            width: 100%;
            padding: 11px;
            background: #07575b;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 6px;
        }
        .btn-login:hover {
            background: #054245;
        }
        .btn-login:disabled {
            opacity: 0.7;
            cursor: wait;
        }
        .alert-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 16px;
            text-align: center;
        }
        .quick-users {
            margin-top: 22px;
            padding-top: 16px;
            border-top: 1px solid #e2e8f0;
        }
        .quick-users-title {
            font-size: 12px;
            font-weight: 600;
            color: #64748b;
            margin: 0 0 10px;
            text-align: center;
        }
        .quick-user-list {
            display: grid;
            gap: 6px;
        }
        .quick-user-btn {
            display: flex;
            justify-content: space-between;
            align-items: center;
            width: 100%;
            padding: 8px 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 12.5px;
            color: #1e293b;
            cursor: pointer;
            text-align: left;
            transition: all 0.15s;
        }
        .quick-user-btn:hover {
            background: #f0fdfa;
            border-color: #07575b;
        }
        .quick-user-role {
            font-size: 11px;
            color: #07575b;
            font-weight: 600;
            background: #ccfbf1;
            padding: 2px 8px;
            border-radius: 99px;
        }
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

        <form method="POST" action="login.php" id="loginForm" onsubmit="setLoadingLogin()">
            <?= csrfField() ?>
            <div class="form-group">
                <label for="nama_lengkap">Nama Lengkap</label>
                <input type="text" id="nama_lengkap" name="nama_lengkap" value="<?= h($_POST['nama_lengkap'] ?? '') ?>" placeholder="Contoh: Citra Lestari" required autofocus>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Masukkan password" required>
            </div>
            <button type="submit" class="btn-login" id="btnLogin">Masuk</button>
        </form>

        <?php if ($availableUsers): ?>
            <div class="quick-users">
                <p class="quick-users-title">Klik akun untuk masuk otomatis (Password: 123)</p>
                <div class="quick-user-list">
                    <?php foreach ($availableUsers as$u): ?>
                        <button type="button" class="quick-user-btn" onclick="fillLogin('<?= h($u['nama_lengkap']) ?>', '123')">
                            <span><strong><?= h($u['nama_lengkap']) ?></strong></span>
                            <span class="quick-user-role"><?= h($u['peran']) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function setLoadingLogin() {
            const btn = document.getElementById('btnLogin');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Memproses...';
            }
        }
        function fillLogin(nama, pass) {
            document.getElementById('nama_lengkap').value = nama;
            document.getElementById('password').value = pass;
            setLoadingLogin();
            document.getElementById('loginForm').submit();
        }
    </script>
</body>
</html>