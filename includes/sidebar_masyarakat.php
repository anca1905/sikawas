<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$nama = $_SESSION['nama'] ?? 'Pengguna';
$fotoUser = getAuthUserFoto();
?>
<div class="sidebar">
    <div class="sidebar-brand">
        <div class="brand-top">
            <div class="brand-logo"><span>🌿</span></div>
            <div>
                <h2>SIKAWAS</h2>
                <p>Sistem Informasi Pelaporan Kejahatan Lingkungan</p>
            </div>
        </div>
    </div>

    <a href="<?= BASE_URL ?>pages/masyarakat/profil.php" class="sidebar-user" style="text-decoration:none;cursor:pointer" title="Kelola Profil Saya">
        <div class="user-avatar">
            <?php if (!empty($fotoUser)): ?>
                <img src="<?= BASE_URL . sanitize($fotoUser) ?>" alt="Foto Profil">
            <?php else: ?>
                <?= strtoupper(substr($nama, 0, 1)) ?>
            <?php endif; ?>
        </div>
        <div class="user-info">
            <div class="user-name"><?= sanitize($nama) ?></div>
            <div class="user-role"><i class="fas fa-users"></i> Masyarakat</div>
        </div>
    </a>

    <nav class="sidebar-nav">
        <div class="nav-section-title">Menu</div>
        <a href="<?= BASE_URL ?>pages/masyarakat/dashboard.php" class="nav-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
            <i class="fas fa-th-large"></i> Beranda
        </a>
        <a href="<?= BASE_URL ?>pages/masyarakat/buat_laporan.php" class="nav-item <?= $currentPage === 'buat_laporan.php' ? 'active' : '' ?>">
            <i class="fas fa-plus-circle"></i> Buat Laporan Baru
        </a>
        <a href="<?= BASE_URL ?>pages/masyarakat/riwayat_laporan.php" class="nav-item <?= $currentPage === 'riwayat_laporan.php' ? 'active' : '' ?>">
            <i class="fas fa-history"></i> Riwayat Laporan
        </a>
        <a href="javascript:void(0)" onclick="SikawasOffline.openOfflineReportsModal()" class="nav-item">
            <i class="fas fa-inbox"></i> Draft Offline
            <span class="offline-count-badge" style="display:none;background:#f59e0b;color:#fff;border-radius:10px;padding:2px 7px;font-size:10px;font-weight:700;margin-left:auto">0</span>
        </a>
        <a href="<?= BASE_URL ?>pages/masyarakat/profil.php" class="nav-item <?= $currentPage === 'profil.php' ? 'active' : '' ?>">
            <i class="fas fa-user"></i> Profil Saya
        </a>

        <div class="nav-section-title">Sistem</div>
        <a href="javascript:void(0)" onclick="SikawasOffline.promptInstall()" class="nav-item" style="color:#10b981">
            <i class="fas fa-download"></i> Pasang Aplikasi
        </a>
        <a href="<?= BASE_URL ?>logout.php" class="nav-item logout">
            <i class="fas fa-sign-out-alt"></i> Keluar Sistem
        </a>
    </nav>

    <div style="padding:10px 14px;background:rgba(0,0,0,0.2);border-top:1px solid rgba(255,255,255,0.07);font-size:10px;color:rgba(255,255,255,0.3);text-align:center">
        SIKAWAS &copy; <?= date('Y') ?>
    </div>
</div>
