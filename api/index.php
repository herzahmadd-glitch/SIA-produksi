<?php
$path = basename(parse_url($_SERVER["REQUEST_URI"] ?? "/", PHP_URL_PATH));
if ($path === "login.php") { require __DIR__ . "/login.php"; exit; }
if ($path === "logout.php") { require __DIR__ . "/logout.php"; exit; }

/**
 * Front controller SIA MBR.
 * Setiap menu di sidebar dimuat dari pages/<nama-menu>.php.
 * Halaman yang belum dibuat otomatis memakai pages/placeholder.php.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

// 1. Proses Logout
if (($_GET['action'] ?? '') === 'logout' || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['post_action'] ?? '') === 'logout')) {
    header('Location: logout.php');
    exit;
}

// 2. Wajib Login
$user = requireLogin();
$role = $user['peran'];

$page = $_GET['page'] ?? 'dashboard';
if (!is_string($page) || !array_key_exists($page, MENUS)) {
    $page = 'dashboard';
}
$activePage = $page;
$pageTitle = MENUS[$page]['label'];

// Badge sidebar
$pendingMaterialCount = 0;
try {
    $pendingMaterialCount = (int) getPDO()->query("SELECT COUNT(*) FROM permintaan_bahan WHERE status_pb = 'Diajukan'")->fetchColumn();
} catch (PDOException $e) {
}

$pageFile = __DIR__ . '/../pages/' . $page . '.php';
if (!is_file($pageFile)) {
    $pageFile = __DIR__ . '/../pages/placeholder.php';
}

ob_start();          // agar halaman boleh memanggil header('Location: ...') kapan saja
require $pageFile;
$pageContent = ob_get_clean();

// Siapkan pesan sambutan sekali tampil setelah login
$welcomeLoginMsg = '';
if (!empty($_SESSION['just_logged_in'])) {
    unset($_SESSION['just_logged_in']);
    $welcomeLoginMsg = 'Selamat datang kembali, ' . $user['nama_lengkap'] . ' (' . $user['peran'] . ').';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#07575b">
    <title><?= h($pageTitle) ?> | SIA MBR</title>
    <link rel="stylesheet" href="assets/css/style.css?v=8">
    <link rel="icon" type="image/svg+xml" href="assets/img/muliaflow-logo.svg">
</head>
<body data-welcome-msg="<?= h($welcomeLoginMsg) ?>">
<?php require __DIR__ . '/../includes/sidebar.php'; ?>
<div class="app-main">
    <?php require __DIR__ . '/../includes/header.php'; ?>
    <main class="page-content">
        <?= $pageContent ?>
    </main>
</div>

<?php require __DIR__ . '/../includes/modal.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const welcomeMsg = document.body.dataset.welcomeMsg;
    if (welcomeMsg && typeof showMfModal === 'function') {
        showMfModal({
            type: 'success',
            title: 'Berhasil masuk!',
            message: welcomeMsg,
            confirmText: 'Mulai Bekerja'
        });
    }
});
</script>
</body>
</html>