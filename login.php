<?php
require_once 'config/init.php';
if (isLoggedIn()) {
    $roleMap = ['admin' => 'pages/admin/dashboard.php', 'masyarakat' => 'pages/masyarakat/dashboard.php', 'polisi' => 'pages/polisi/dashboard.php', 'pimpinan' => 'pages/pimpinan/dashboard.php'];
    if (isset($roleMap[$_SESSION['role']])) {
        redirect(BASE_URL . $roleMap[$_SESSION['role']]);
    } else {
        session_unset();
        session_destroy();
    }
}

$error = '';
$flash = getFlash();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Username dan password tidak boleh kosong.';
    } else {
        $db = getDB();
        $roles = [
            'admin'      => ['table' => 'admin',        'idCol' => 'id_admin',    'dest' => 'pages/admin/dashboard.php'],
            'polisi'     => ['table' => 'polisi_hutan', 'idCol' => 'id_polisi',   'dest' => 'pages/polisi/dashboard.php'],
            'pimpinan'   => ['table' => 'pimpinan',     'idCol' => 'id_pimpinan', 'dest' => 'pages/pimpinan/dashboard.php'],
            'masyarakat' => ['table' => 'masyarakat',   'idCol' => 'id_user',     'dest' => 'pages/masyarakat/dashboard.php'],
        ];

        $authenticated = false;
        foreach ($roles as $roleKey => $conf) {
            $stmt = $db->prepare("SELECT * FROM {$conf['table']} WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['user_id']  = $user[$conf['idCol']];
                $_SESSION['role']     = $roleKey;
                $_SESSION['username'] = $user['username'];
                $_SESSION['nama']     = $user['nama'];
                $_SESSION['foto']     = $user['foto'] ?? null;
                setRememberMe($user[$conf['idCol']], $roleKey, $user['username'], $user['password']);
                $authenticated = true;
                redirect(BASE_URL . $conf['dest']);
            }
        }

        if (!$authenticated) {
            $error = 'Username atau password salah.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>Masuk — SIKAWAS | Sistem Informasi Pelaporan Kejahatan Lingkungan di Kawasan Hutan</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#1a7a3f">
    <link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+3:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/auth.css?v=<?= filemtime(ROOT_PATH . 'assets/css/auth.css') ?>">
</head>

<body>

    <!-- Red top accent -->
    <div class="auth-top-strip"></div>

    <!-- Government header -->
    <div class="auth-govt-header">
        <div class="header-inner">
            <div class="garuda-badge"><span>🌿</span></div>
            <div class="header-text">
                <h1>Sistem Informasi Pelaporan Kejahatan Lingkungan</h1>
                <p>Kawasan Hutan — Kesatuan Pengelolaan Hutan Mekongga Selatan</p>
            </div>
        </div>
    </div>

    <!-- Main login body -->
    <div class="auth-body-wrap">
        <div style="width:100%;max-width:460px">
            <!-- Breadcrumb info -->
            <p style="font-size:11px;color:#7F8C8D;margin-bottom:10px;text-align:center">
                <i class="fas fa-home"></i> &nbsp;<a href="index.php" style="color:#1A3A6B;text-decoration:none">Beranda</a>
                &nbsp;/&nbsp; Masuk ke Sistem
            </p>

            <div class="auth-card">
                <div class="auth-card-header">
                    <h2><i class="fas fa-lock" style="margin-right:8px"></i>Autentikasi Pengguna</h2>
                    <p>Masukkan kredensial Anda untuk mengakses sistem</p>
                </div>

                <div class="auth-card-body">
                    <?php if ($flash): ?>
                        <div class="auth-alert auth-alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>">
                            <i class="fas <?= $flash['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle' ?>"></i> <?= $flash['message'] ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($error): ?>
                        <div class="auth-alert auth-alert-danger">
                            <i class="fas fa-exclamation-triangle"></i> <?= $error ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" autocomplete="off">
                        <!-- Username -->
                        <div class="form-group">
                            <label class="form-label" for="username">Username</label>
                            <div class="input-group">
                                <i class="fas fa-user input-icon"></i>
                                <input type="text" id="username" name="username" class="form-control"
                                    placeholder="Masukkan username"
                                    value="<?= sanitize($_POST['username'] ?? '') ?>" required autocomplete="username">
                            </div>
                        </div>

                        <!-- Password -->
                        <div class="form-group">
                            <label class="form-label" for="password">Password</label>
                            <div class="input-group">
                                <i class="fas fa-lock input-icon"></i>
                                <input type="password" id="password" name="password" class="form-control"
                                    placeholder="Masukkan password" required autocomplete="current-password">
                                <button type="button" class="toggle-pw" onclick="togglePw()">
                                    <i class="fas fa-eye" id="eyeIcon"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn-auth">
                            <i class="fas fa-sign-in-alt"></i> &nbsp;MASUK KE SISTEM
                        </button>

                        <div style="text-align:center;margin-top:14px;padding-top:12px;border-top:1px dashed #e2e8f0">
                            <a href="javascript:void(0)" onclick="SikawasOffline.promptInstall()" style="font-size:12px;color:#1a7a3f;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:6px">
                                <i class="fas fa-mobile-alt"></i> 📲 Pasang Aplikasi di HP (Bisa Offline)
                            </a>
                        </div>
                    </form>
                </div>

                <div class="auth-card-footer">
                    Belum memiliki akun? &nbsp;<a href="register.php">Daftar sebagai Masyarakat</a>
                    &nbsp;&nbsp;|&nbsp;&nbsp;
                    <a href="index.php"><i class="fas fa-home"></i> Beranda</a>
                </div>
            </div>

            <!-- Info Box -->
            <div style="margin-top:14px;padding:10px 14px;background:#EBF5FF;border:1px solid #AED6F1;border-radius:3px;font-size:11.5px;color:#1A5276">
                <i class="fas fa-info-circle"></i>
                <strong>Informasi:</strong> Sistem ini hanya dapat diakses oleh pengguna yang telah terdaftar.
                Jika mengalami masalah login, hubungi Administrator sistem.
            </div>
        </div>
    </div>

    <!-- Bottom bar -->
    <div class="auth-footer-bar">
        &copy; <?= date('Y') ?> SIKAWAS — Sistem Informasi Pelaporan Kejahatan Lingkungan di Kawasan Hutan
        &nbsp;|&nbsp; Kesatuan Pengelolaan Hutan Mekongga Selatan
    </div>

    <script>
        function togglePw() {
            const pw = document.getElementById('password');
            const ic = document.getElementById('eyeIcon');
            pw.type = pw.type === 'password' ? 'text' : 'password';
            ic.className = pw.type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
        }
    </script>
    <script src="assets/js/offline-engine.js"></script>
</body>

</html>