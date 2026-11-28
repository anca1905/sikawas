<?php
require_once '../../config/init.php';
requireLogin('masyarakat');
$db  = getDB();
$uid = $_SESSION['user_id'];

// Handle Hapus Laporan oleh Pelapor
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'hapus') {
    $idHapus = (int)($_POST['id_laporan'] ?? 0);
    if ($idHapus && hapusLaporan($idHapus, $uid)) {
        setFlash('success', "Laporan #$idHapus berhasil dihapus.");
    } else {
        setFlash('danger', "Gagal menghapus laporan atau Anda tidak memiliki hak akses.");
    }
    redirect(BASE_URL . 'pages/masyarakat/riwayat_laporan.php');
}

$filterS = sanitize($_GET['status'] ?? '');
$sql = "SELECT p.*,j.nama_jenis,h.nama_hutan FROM pengaduan p JOIN jenis_kejahatan j ON p.id_jenis=j.id_jenis JOIN jenis_kawasan_hutan h ON p.id_hutan=h.id_hutan WHERE p.id_user=?";
$params = [$uid];
if ($filterS) {
    $sql .= " AND p.status=?";
    $params[] = $filterS;
}
$sql .= " ORDER BY p.tanggal_lapor DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$laporan = $stmt->fetchAll();
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>Riwayat Laporan — SIKAWAS</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#1a7a3f">
    <link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>

<body>
    <div class="app-layout">
        <?php include ROOT_PATH . 'includes/sidebar_masyarakat.php'; ?>
        <div class="main-content">
            <div class="topbar">
    <div class="topbar-left">
        <button class="hamburger" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
        <div class="topbar-title">
            <h1>Riwayat Laporan</h1>
                        <p>Semua laporan yang pernah Anda buat</p>
        </div>
    </div>
    <div class="topbar-actions" style="display:flex;align-items:center;gap:8px">
        <button type="button" class="btn btn-secondary btn-sm" onclick="SikawasOffline.openOfflineReportsModal()" style="display:inline-flex;align-items:center;gap:6px" title="Lihat antrean laporan offline">
            <i class="fas fa-inbox"></i> <span>Draft Offline</span>
            <span class="offline-count-badge" style="display:none;background:#f59e0b;color:#fff;border-radius:10px;padding:1px 6px;font-size:10px;font-weight:700">0</span>
        </button>
        <a href="buat_laporan.php" class="btn btn-primary"><i class="fas fa-plus"></i> <span>Buat Laporan</span></a>
    </div>
</div>
<div class="page-body">
                <?php if ($flash): ?><div class="alert alert-<?= $flash['type'] ?>"><i class="fas fa-info-circle"></i> <?= $flash['message'] ?></div><?php endif; ?>

                <form method="GET" class="filter-bar">
                    <div class="form-group">
                        <label class="form-label">Filter Status</label>
                        <select name="status" class="form-select" onchange="this.form.submit()">
                            <option value="">Semua Status</option>
                            <?php foreach (['Baru', 'Diverifikasi', 'Diproses', 'Selesai', 'Ditolak'] as $s): ?>
                                <option value="<?= $s ?>" <?= $filterS === $s ? 'selected' : '' ?>><?= $s ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <a href="riwayat_laporan.php" class="btn btn-secondary"><i class="fas fa-times"></i> Reset</a>
                </form>

                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-history" style="color:#1a7a3f;margin-right:8px"></i>Laporan Saya (<?= count($laporan) ?>)</h3>
                    </div>
                    <div class="table-responsive">
                        <?php if (count($laporan) > 0): ?>
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Jenis Kejahatan</th>
                                        <th>Kawasan</th>
                                        <th>Lokasi</th>
                                        <th>Tanggal Laporan</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($laporan as $i => $r): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= sanitize($r['nama_jenis']) ?></td>
                                            <td><?= sanitize($r['nama_hutan']) ?></td>
                                            <td><span style="max-width:150px;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= sanitize($r['lokasi']) ?></span></td>
                                            <td><?= formatTanggal($r['tanggal_lapor']) ?></td>
                                            <td><?= getStatusBadge($r['status']) ?></td>
                                            <td>
                                                <div style="display:flex;gap:6px">
                                                    <a href="detail_laporan.php?id=<?= $r['id_laporan'] ?>" class="btn btn-info btn-sm" title="Lihat Detail"><i class="fas fa-eye"></i> Detail</a>
                                                    <button type="button" class="btn btn-danger btn-sm" onclick="confirmDeleteLaporan(<?= $r['id_laporan'] ?>)" title="Hapus Laporan"><i class="fas fa-trash-alt"></i> Hapus</button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-icon"><i class="fas fa-inbox"></i></div>
                                <h3>Belum ada laporan</h3>
                                <p>Anda belum membuat laporan apapun.</p>
                                <a href="buat_laporan.php" class="btn btn-primary" style="margin-top:12px"><i class="fas fa-plus"></i> Buat Laporan Pertama</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <form method="POST" id="formHapusLaporan" style="display:none">
        <input type="hidden" name="action" value="hapus">
        <input type="hidden" name="id_laporan" id="inputHapusId">
    </form>
    <script>
        function confirmDeleteLaporan(id) {
            if (confirm('Apakah Anda yakin ingin menghapus laporan #' + id + ' ini?\nSemua data laporan dan bukti foto akan dihapus secara permanen.')) {
                document.getElementById('inputHapusId').value = id;
                document.getElementById('formHapusLaporan').submit();
            }
        }
    </script>

    <?php include ROOT_PATH . 'includes/mobile_nav.php'; ?>
</body>

</html>