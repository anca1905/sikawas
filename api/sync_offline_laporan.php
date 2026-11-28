<?php
// Endpoint API Sinkronisasi Laporan Offline SIKAWAS
require_once __DIR__ . '/../config/init.php';

header('Content-Type: application/json; charset=utf-8');

// Hanya izinkan metode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Metode request tidak diizinkan.'
    ]);
    exit;
}

$db = getDB();

// Tentukan user ID pelapor
$uid = 0;
if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'masyarakat') {
    $uid = (int)$_SESSION['user_id'];
} elseif (!empty($_POST['id_user'])) {
    // Fallback jika session expired saat di dalam hutan: verifikasi id_user di database
    $checkUser = $db->prepare("SELECT id_user FROM masyarakat WHERE id_user = ? LIMIT 1");
    $checkUser->execute([(int)$_POST['id_user']]);
    $validUid = $checkUser->fetchColumn();
    if ($validUid) {
        $uid = (int)$validUid;
    }
}

if (!$uid) {
    echo json_encode([
        'success' => false,
        'message' => 'Autentikasi gagal: Anda harus login sebagai masyarakat terlebih dahulu.'
    ]);
    exit;
}

// Ambil dan bersihkan data POST
$tanggal   = sanitize($_POST['tanggal_lapor'] ?? $_POST['tanggal_kejadian'] ?? date('Y-m-d'));
if (!$tanggal) $tanggal = date('Y-m-d');
$lokasi    = sanitize($_POST['lokasi'] ?? '');
$latitude  = sanitize($_POST['latitude'] ?? '');
$longitude = sanitize($_POST['longitude'] ?? '');
$deskripsi = sanitize($_POST['deskripsi'] ?? '');

$id_jenis     = (int)($_POST['id_jenis'] ?? 0);
$id_hutan_raw = $_POST['id_hutan'] ?? '';
$hutan_manual = trim($_POST['hutan_manual'] ?? '');

// Handle Kawasan Hutan (Pilihan atau Ketik Manual)
$id_hutan = 0;
if ($id_hutan_raw === 'manual' || (!empty($hutan_manual) && empty($id_hutan_raw))) {
    if (!empty($hutan_manual)) {
        $stmtHutan = $db->prepare("SELECT id_hutan FROM jenis_kawasan_hutan WHERE LOWER(TRIM(nama_hutan)) = LOWER(?) LIMIT 1");
        $stmtHutan->execute([$hutan_manual]);
        $existingHutan = $stmtHutan->fetchColumn();
        if ($existingHutan) {
            $id_hutan = (int)$existingHutan;
        } else {
            $insH = $db->prepare("INSERT INTO jenis_kawasan_hutan (nama_hutan, lokasi_hutan, keterangan) VALUES (?, ?, 'Ditambahkan otomatis dari laporan offline masyarakat')");
            $insH->execute([$hutan_manual, $lokasi ?: 'Kawasan Hutan']);
            $id_hutan = (int)$db->lastInsertId();
        }
    }
} else {
    $id_hutan = (int)$id_hutan_raw;
}

// Handle Bukti Foto
$fotoPath = null;
if (isset($_FILES['bukti_foto']) && $_FILES['bukti_foto']['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($_FILES['bukti_foto']['error'] === UPLOAD_ERR_OK) {
        $fotoPath = uploadFoto($_FILES['bukti_foto'], 'uploads');
    }
}

// Validasi Kelengkapan Field
$error = '';
$lat = ($latitude !== '') ? (float)$latitude : null;
$lng = ($longitude !== '') ? (float)$longitude : null;

if (!$tanggal || !$lokasi || !$deskripsi || !$id_jenis || !$id_hutan) {
    $error = 'Semua field wajib harus diisi.';
} elseif ($lat === null || $lng === null) {
    $error = 'Titik lokasi koordinat wajib ditentukan.';
} elseif ($lat < -4.65 || $lat > -3.60 || $lng < 121.10 || $lng > 121.85) {
    $error = 'Titik lokasi koordinat berada di luar wilayah Kabupaten Kolaka.';
}

if (!empty($error)) {
    echo json_encode([
        'success' => false,
        'message' => $error
    ]);
    exit;
}

try {
    $tanggalLapor = $tanggal . ' ' . date('H:i:s');
    $stmt = $db->prepare("INSERT INTO pengaduan (tanggal_kejadian, lokasi, latitude, longitude, deskripsi, bukti_foto, status, id_user, id_jenis, id_hutan, tanggal_lapor) VALUES (?, ?, ?, ?, ?, ?, 'Baru', ?, ?, ?, ?)");
    $stmt->execute([$tanggal, $lokasi, $latitude, $longitude, $deskripsi, $fotoPath, $uid, $id_jenis, $id_hutan, $tanggalLapor]);
    $newId = $db->lastInsertId();

    echo json_encode([
        'success'    => true,
        'message'    => 'Laporan berhasil disimpan ke database.',
        'id_laporan' => $newId
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Gagal menyimpan ke database: ' . $e->getMessage()
    ]);
}
