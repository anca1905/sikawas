<?php
require_once '../../config/init.php';
requireLogin('masyarakat');
$db  = getDB();
$uid = $_SESSION['user_id'];

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
                $insH = $db->prepare("INSERT INTO jenis_kawasan_hutan (nama_hutan, lokasi_hutan, keterangan) VALUES (?, ?, 'Ditambahkan manual oleh masyarakat')");
                $insH->execute([$hutan_manual, $lokasi ?: 'Kawasan Hutan']);
                $id_hutan = (int)$db->lastInsertId();
            }
        }
    } else {
        $id_hutan = (int)$id_hutan_raw;
    }

    // Validasi file bukti foto jika diunggah
    $fotoPath = null;
    if (isset($_FILES['bukti_foto']) && $_FILES['bukti_foto']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['bukti_foto']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Terjadi kesalahan saat mengunggah file bukti foto.';
        } else {
            $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $fileExt     = strtolower(pathinfo($_FILES['bukti_foto']['name'] ?? '', PATHINFO_EXTENSION));
            $checkImg    = @getimagesize($_FILES['bukti_foto']['tmp_name']);

            if (!in_array($fileExt, $allowedExts) || $checkImg === false) {
                $error = 'File bukti harus berupa foto/gambar asli (JPG, PNG, GIF, WEBP). File selain foto seperti dokumen PDF tidak dapat diunggah!';
            } elseif ($_FILES['bukti_foto']['size'] > 5 * 1024 * 1024) {
                $error = 'Ukuran file foto maksimal 5 MB.';
            } else {
                $fotoPath = uploadFoto($_FILES['bukti_foto'], 'uploads');
                if (!$fotoPath) {
                    $error = 'Gagal menyimpan file foto. Pastikan format gambar valid.';
                }
            }
        }
    }

    $lat = ($latitude !== '') ? (float)$latitude : null;
    $lng = ($longitude !== '') ? (float)$longitude : null;

    if (!$tanggal || !$lokasi || !$deskripsi || !$id_jenis || !$id_hutan) {
        $error = 'Semua field wajib harus diisi. Pastikan jenis kejahatan telah dipilih dan kawasan hutan telah dipilih atau diketik manual.';
    } elseif ($lat === null || $lng === null) {
        $error = 'Titik lokasi pada peta wajib ditentukan di dalam wilayah Kabupaten Kolaka.';
    } elseif ($lat < -4.65 || $lat > -3.60 || $lng < 121.10 || $lng > 121.85) {
        $error = 'Laporan tidak dapat dikirim: Lokasi yang Anda tentukan berada di luar wilayah Kabupaten Kolaka. Sistem pelaporan ini khusus dibatasi hanya untuk wilayah Kabupaten Kolaka.';
    }

    if (empty($error)) {
        $tanggalLapor = $tanggal . ' ' . date('H:i:s');
        $db->prepare("INSERT INTO pengaduan (tanggal_kejadian,lokasi,latitude,longitude,deskripsi,bukti_foto,status,id_user,id_jenis,id_hutan,tanggal_lapor) VALUES (?,?,?,?,?,?,?,?,?,?,?)")->execute([$tanggal, $lokasi, $latitude, $longitude, $deskripsi, $fotoPath, 'Baru', $uid, $id_jenis, $id_hutan, $tanggalLapor]);
        setFlash('success', 'Laporan berhasil dikirim! Kami akan segera memverifikasi laporan Anda.');
        redirect(BASE_URL . 'pages/masyarakat/riwayat_laporan.php');
    }
}

$jenisList = $db->query("SELECT * FROM jenis_kejahatan ORDER BY nama_jenis")->fetchAll();
$hutanList = $db->query("SELECT * FROM jenis_kawasan_hutan ORDER BY nama_hutan")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>Buat Laporan — SIKAWAS</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#1a7a3f">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
    <style>
        .laporan-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        @media (max-width: 768px) {
            .laporan-grid {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }

        .photo-upload-area {
            border: 2px dashed var(--border);
            border-radius: 10px;
            padding: 36px 20px;
            text-align: center;
            transition: all .3s;
            cursor: pointer;
            background: #fafbfc;
        }

        .photo-upload-area:hover,
        .photo-upload-area.drag {
            border-color: #1a7a3f;
            background: #f0fdf4;
        }

        .photo-upload-area i {
            font-size: 44px;
            color: #cbd5e1;
            margin-bottom: 10px;
            display: block;
        }

        .photo-upload-area.has-file i {
            color: #1a7a3f;
        }

        .toggle-btn {
            font-size: 11px;
            padding: 3px 8px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #475569;
            cursor: pointer;
            transition: all .2s;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .toggle-btn:hover, .toggle-btn.active {
            background: #e0f2fe;
            border-color: #0284c7;
            color: #0369a1;
        }

        .map-search-toolbar {
            padding: 10px 12px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }

        .map-coords-bar {
            padding: 10px 12px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            border-bottom-left-radius: 10px;
            border-bottom-right-radius: 10px;
        }
    </style>
</head>

<body>
    <div class="app-layout">
        <?php include ROOT_PATH . 'includes/sidebar_masyarakat.php'; ?>
        <div class="main-content">
            <div class="topbar">
                <div class="topbar-left">
                    <button class="hamburger" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
                    <div class="topbar-title">
                        <h1>Buat Laporan Baru</h1>
                        <p>Laporkan kejahatan lingkungan yang Anda temukan</p>
                    </div>
                </div>
                <div class="topbar-actions" style="display:flex;align-items:center;gap:8px">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="SikawasOffline.openOfflineReportsModal()" style="display:inline-flex;align-items:center;gap:6px" title="Lihat antrean laporan offline">
                        <i class="fas fa-inbox"></i> <span>Draft Offline</span>
                        <span class="offline-count-badge" style="display:none;background:#f59e0b;color:#fff;border-radius:10px;padding:1px 6px;font-size:10px;font-weight:700">0</span>
                    </button>
                    <a href="riwayat_laporan.php" class="btn btn-secondary btn-sm"><i class="fas fa-history"></i> <span>Riwayat</span></a>
                </div>
            </div>
            <div class="page-body">
                <?php if ($error): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= $error ?></div><?php endif; ?>
                <div class="alert alert-warning" style="background:#fffbeb;border-color:#fde68a;color:#92400e;display:flex;align-items:flex-start;gap:10px;margin-bottom:14px">
                    <i class="fas fa-exclamation-triangle" style="font-size:16px;margin-top:2px;flex-shrink:0"></i>
                    <div><strong>Pencegahan Laporan Ganda:</strong> Sebelum mengirim, pastikan informasi di lokasi Anda belum pernah dilaporkan sebelumnya. Anda dapat memeriksa <a href="../../index.php#laporan-kejadian" target="_blank" style="color:#b45309;font-weight:700;text-decoration:underline">Daftar Laporan yang Telah Masuk (Foto, Lokasi, Tanggal)</a> agar tidak membuat laporan berulang.</div>
                </div>
                <!-- Banner Mode Offline -->
                <div id="offlineNoticeBanner" class="alert alert-warning" style="display:none;background:#fffbeb;border-color:#fde68a;color:#92400e;align-items:flex-start;gap:10px;margin-bottom:14px">
                    <i class="fas fa-plane-slash" style="font-size:18px;margin-top:2px;flex-shrink:0"></i>
                    <div>
                        <strong>Mode Offline Aktif (Di Luar Jangkauan Sinyal):</strong>
                        Anda tetap dapat mengisi formulir dan melampirkan foto laporan. Sistem akan menyimpannya secara aman di memori perangkat ini dan <strong>otomatis mengirimkannya ke database</strong> segera setelah perangkat Anda kembali mendapatkan koneksi internet.
                    </div>
                </div>

                <div class="alert alert-info"><i class="fas fa-info-circle"></i> Isi formulir di bawah ini dengan lengkap dan akurat. Laporan Anda akan diverifikasi oleh Admin sebelum ditindaklanjuti.</div>

                <form method="POST" enctype="multipart/form-data" id="formBuatLaporan" data-user-id="<?= $uid ?>" onsubmit="return handleLaporanSubmit(event)">
                    <div class="laporan-grid">
                        <!-- Kiri: Informasi Laporan -->
                        <div>
                            <div class="card" style="margin-bottom:16px">
                                <div class="card-header">
                                    <h3><i class="fas fa-info-circle" style="color:#1a7a3f;margin-right:8px"></i>Informasi Laporan</h3>
                                </div>
                                <div class="card-body">
                                    
                                    <!-- Jenis Kejahatan -->
                                    <div class="form-group">
                                        <label class="form-label">Jenis Kejahatan <span class="required">*</span></label>
                                        <div class="input-group" id="groupSelectJenis"><i class="fas fa-tag input-icon"></i>
                                            <select name="id_jenis" id="selectJenis" class="form-select" style="padding-left:38px" required>
                                                <option value="">-- Pilih Jenis Kejahatan --</option>
                                                <?php foreach ($jenisList as $j): ?>
                                                    <option value="<?= $j['id_jenis'] ?>" <?= (($_POST['id_jenis'] ?? '') == $j['id_jenis']) ? 'selected' : '' ?>><?= sanitize($j['nama_jenis']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <!-- Kawasan Hutan (Pilih / Ketik Manual) -->
                                    <div class="form-group">
                                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                                            <label class="form-label" style="margin-bottom:0">Kawasan Hutan <span class="required">*</span></label>
                                            <button type="button" class="toggle-btn" id="btnToggleHutan" onclick="toggleManualHutan()">
                                                <i class="fas fa-pen"></i> <span>Ketik Manual</span>
                                            </button>
                                        </div>
                                        <div class="input-group" id="groupSelectHutan"><i class="fas fa-map input-icon"></i>
                                            <select name="id_hutan" id="selectHutan" class="form-select" style="padding-left:38px" onchange="onHutanChange(this)">
                                                <option value="">-- Pilih Kawasan Hutan --</option>
                                                <?php foreach ($hutanList as $h): ?>
                                                    <option value="<?= $h['id_hutan'] ?>" <?= (($_POST['id_hutan'] ?? '') == $h['id_hutan']) ? 'selected' : '' ?>><?= sanitize($h['nama_hutan']) ?> — <?= sanitize($h['lokasi_hutan']) ?></option>
                                                <?php endforeach; ?>
                                                <option value="manual" <?= (($_POST['id_hutan'] ?? '') === 'manual') ? 'selected' : '' ?>>✍️ Ketik Manual (Kawasan Lainnya)...</option>
                                            </select>
                                        </div>
                                        <div id="containerHutanManual" style="display:<?= (!empty($_POST['hutan_manual']) || ($_POST['id_hutan'] ?? '') === 'manual') ? 'block' : 'none' ?>;margin-top:8px">
                                            <div class="input-group"><i class="fas fa-tree input-icon"></i>
                                                <input type="text" name="hutan_manual" id="hutan_manual" class="form-control" style="padding-left:38px" placeholder="Ketik nama kawasan hutan baru..." value="<?= sanitize($_POST['hutan_manual'] ?? '') ?>">
                                            </div>
                                            <div class="form-hint" style="color:#1a7a3f;font-size:11px;margin-top:4px"><i class="fas fa-check-circle"></i> Mode input manual aktif untuk kawasan hutan.</div>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label">Tanggal Laporan <span class="required">*</span></label>
                                        <div class="input-group"><i class="fas fa-calendar input-icon"></i>
                                            <input type="date" name="tanggal_lapor" class="form-control" required max="<?= date('Y-m-d') ?>" value="<?= sanitize($_POST['tanggal_lapor'] ?? date('Y-m-d')) ?>">
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label">Lokasi (Detail Alamat) <span class="required">*</span></label>
                                        <div class="input-group"><i class="fas fa-map-marker-alt input-icon" style="top:12px;transform:none"></i>
                                            <textarea name="lokasi" id="textareaLokasi" class="form-control" rows="3" style="padding-left:38px" placeholder="cth: Blok C Sektor 3, dekat sungai..." required><?= sanitize($_POST['lokasi'] ?? '') ?></textarea>
                                        </div>
                                        <div class="form-hint">Otomatis terisi ketika memilih titik di peta, atau ketik detail alamat secara langsung.</div>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label">Deskripsi Laporan <span class="required">*</span></label>
                                        <textarea name="deskripsi" class="form-control" rows="5" placeholder="Ceritakan secara detail informasi laporan Anda..." required><?= sanitize($_POST['deskripsi'] ?? '') ?></textarea>
                                        <div class="form-hint">Semakin detail deskripsi, semakin mudah bagi petugas untuk menindaklanjuti.</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Kanan: Peta, Bukti Foto, Komitmen -->
                        <div>
                            <div class="card" style="margin-bottom:16px">
                                <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px">
                                    <h3><i class="fas fa-map-marked-alt" style="color:#1a7a3f;margin-right:8px"></i>Peta Lokasi</h3>
                                    <span class="badge" style="background:#e0f2fe;color:#0369a1;font-weight:700;font-size:11px;padding:4px 8px;border-radius:4px"><i class="fas fa-shield-alt"></i> Khusus Wilayah Kab. Kolaka</span>
                                </div>
                                <div class="card-body" style="padding:0">
                                    
                                    <!-- Info pembatasan wilayah Kolaka -->
                                    <div style="font-size:11.5px;color:#0369a1;background:#eff6ff;padding:8px 12px;border-bottom:1px solid #dbeafe;display:flex;align-items:center;gap:6px">
                                        <i class="fas fa-info-circle" style="flex-shrink:0"></i>
                                        <span>Laporan hanya dapat dikirim jika lokasi berada di dalam <strong>wilayah Kabupaten Kolaka</strong>. Titik di luar Kolaka tidak diizinkan.</span>
                                    </div>

                                    <!-- Search & Current Location Toolbar -->
                                    <div class="map-search-toolbar">
                                        <div style="flex:1;min-width:180px;position:relative">
                                            <input type="text" id="mapSearchInput" class="form-control" style="padding-left:32px;font-size:12px;height:34px" placeholder="Cari tempat di Kolaka (cth: Pomalaa, Wolo)..." onkeydown="if(event.key==='Enter'){event.preventDefault();cariLokasi();}">
                                            <i class="fas fa-search" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:12px"></i>
                                        </div>
                                        <button type="button" class="btn btn-primary btn-sm" onclick="cariLokasi()" style="height:34px;padding:0 12px;font-size:12px">
                                            <i class="fas fa-search"></i> Cari
                                        </button>
                                        <button type="button" class="btn btn-success btn-sm" onclick="gunakanLokasiSaatIni()" style="height:34px;padding:0 12px;font-size:12px;background:#059669;border-color:#059669;white-space:nowrap" title="Deteksi GPS perangkat">
                                            <i class="fas fa-crosshairs"></i> Gunakan Lokasi Saat Ini
                                        </button>
                                    </div>

                                    <!-- Status / feedback message -->
                                    <div id="searchStatus" style="display:none;padding:8px 12px;font-size:12px;background:#f0fdf4;border-bottom:1px solid #bbf7d0"></div>

                                    <!-- Peta Leaflet -->
                                    <div id="map" style="height: 290px; width: 100%; z-index: 1;"></div>

                                    <!-- Koordinat Terisi Otomatis -->
                                    <div class="map-coords-bar">
                                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                                            <span style="font-size:11px;font-weight:700;color:#334155"><i class="fas fa-crosshairs" style="color:#1a7a3f"></i> Koordinat Titik Lokasi</span>
                                            <button type="button" class="toggle-btn" id="btnToggleKoordinat" onclick="toggleManualKoordinat()">
                                                <i class="fas fa-pen"></i> <span>Edit Manual</span>
                                            </button>
                                        </div>
                                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:6px">
                                            <div>
                                                <label class="form-label" style="font-size:11px;font-weight:600;color:#475569;margin-bottom:3px">
                                                    <i class="fas fa-map-pin" style="color:#ef4444"></i> Latitude
                                                </label>
                                                <input type="text" name="latitude" id="latitude" class="form-control" readonly placeholder="-4.xxxxxx" style="background:#fff;font-weight:600;font-size:12px" value="<?= sanitize($_POST['latitude'] ?? '') ?>" onchange="onManualKoordinatChange()">
                                            </div>
                                            <div>
                                                <label class="form-label" style="font-size:11px;font-weight:600;color:#475569;margin-bottom:3px">
                                                    <i class="fas fa-map-pin" style="color:#ef4444"></i> Longitude
                                                </label>
                                                <input type="text" name="longitude" id="longitude" class="form-control" readonly placeholder="121.xxxxxx" style="background:#fff;font-weight:600;font-size:12px" value="<?= sanitize($_POST['longitude'] ?? '') ?>" onchange="onManualKoordinatChange()">
                                            </div>
                                        </div>
                                        <div style="font-size:11px;color:#64748b;display:flex;align-items:center;gap:6px">
                                            <i class="fas fa-info-circle" style="color:#0284c7"></i> Klik area peta (kotak garis hijau), gunakan tombol <strong>Gunakan Lokasi Saat Ini</strong>, atau tekan <strong>Edit Manual</strong> jika sinyal GPS terhalang.
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card" style="margin-bottom:16px">
                                <div class="card-header">
                                    <h3><i class="fas fa-camera" style="color:#1a7a3f;margin-right:8px"></i>Bukti Foto</h3>
                                    <span style="font-size:11px;color:#64748b">Opsional</span>
                                </div>
                                <div class="card-body">
                                    <div class="photo-upload-area" id="uploadArea" onclick="document.getElementById('fotoInput').click()">
                                        <i class="fas fa-cloud-upload-alt" id="uploadIcon"></i>
                                        <p style="font-size:14px;font-weight:600;color:#374151;margin-bottom:4px" id="uploadText">Klik untuk unggah foto</p>
                                        <p style="font-size:12px;color:#94a3b8">JPG, PNG, GIF, WEBP • Maks 5 MB</p>
                                        <input type="file" name="bukti_foto" id="fotoInput" accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp" style="display:none" onchange="previewFoto(this)">
                                    </div>
                                    <img id="previewImg" style="display:none;width:100%;border-radius:10px;margin-top:14px;border:2px solid #e2e8f0;max-height:280px;object-fit:cover">
                                    <button type="button" id="removeBtn" style="display:none;margin-top:8px;width:100%" class="btn btn-secondary btn-sm" onclick="removeFoto()"><i class="fas fa-times"></i> Hapus Foto</button>
                                    <div class="alert alert-warning" style="margin-top:14px;font-size:12px"><i class="fas fa-exclamation-triangle"></i> Khusus file foto/gambar (JPG, PNG, GIF, WEBP). File selain foto seperti PDF tidak dapat diunggah.</div>
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-header">
                                    <h3><i class="fas fa-shield-alt" style="color:#1a7a3f;margin-right:8px"></i>Komitmen Pelapor</h3>
                                </div>
                                <div class="card-body">
                                    <div style="display:flex;align-items:flex-start;gap:12px;padding:14px;background:#f0fdf4;border-radius:8px;border:1px solid #bbf7d0">
                                        <input type="checkbox" id="komitmen" required style="margin-top:3px;accent-color:#1a7a3f;width:16px;height:16px;flex-shrink:0">
                                        <label for="komitmen" style="font-size:13px;color:#1e293b;cursor:pointer;line-height:1.6">Saya menyatakan bahwa informasi yang saya laporkan adalah <strong>benar dan akurat</strong> sesuai dengan yang saya temukan atau saksikan secara langsung.</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div style="display:flex;gap:12px;justify-content:flex-end;margin-top:16px">
                        <a href="dashboard.php" class="btn btn-secondary"><i class="fas fa-times"></i> Batal</a>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Kirim Laporan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        // Simpan cache Base64 foto segera saat dipilih (anti NotReadableError / content:// URI kadaluarsa di Android)
        window._cachedOfflineFoto = null;

        function getNormalizedImageName(file) {
            const allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            const rawName = (file && file.name) ? file.name : 'foto_laporan.jpg';
            const parts = rawName.split('.');
            const ext = parts.length > 1 ? parts.pop().toLowerCase() : '';
            if (allowedExts.includes(ext)) return rawName;
            const mimeMap = {
                'image/png': 'png',
                'image/gif': 'gif',
                'image/webp': 'webp'
            };
            const fallbackExt = mimeMap[(file && file.type) ? file.type.toLowerCase() : ''] || 'jpg';
            return rawName.replace(/[^a-zA-Z0-9_-]/g, '_') + '.' + fallbackExt;
        }

        // Preview Foto Upload
        function previewFoto(input) {
            const file = input.files[0];
            if (!file) return;

            const allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            const ext = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
            const mime = (file.type || '').toLowerCase();
            const isImage = (mime.startsWith('image/') || (!mime && allowedExts.includes(ext)) || allowedExts.includes(ext)) && !mime.includes('pdf');

            if (!isImage) {
                alert('File yang dipilih bukan foto! Hanya file gambar (JPG, JPEG, PNG, GIF, WEBP) yang diperbolehkan. Dokumen seperti PDF tidak dapat diunggah.');
                removeFoto();
                return;
            }

            if (file.size > 5 * 1024 * 1024) {
                alert('Ukuran file foto maksimal 5 MB.');
                removeFoto();
                return;
            }

            const reader = new FileReader();
            reader.onload = e => {
                const dataUrl = e.target.result;
                window._cachedOfflineFoto = {
                    base64: dataUrl,
                    name: getNormalizedImageName(file),
                    type: file.type || 'image/jpeg'
                };
                document.getElementById('previewImg').src = dataUrl;
                document.getElementById('previewImg').style.display = 'block';
                document.getElementById('removeBtn').style.display = 'block';
                document.getElementById('uploadArea').style.border = '2px dashed #1a7a3f';
                document.getElementById('uploadIcon').style.color = '#1a7a3f';
                document.getElementById('uploadText').textContent = file.name;
            };
            reader.onerror = () => {
                alert('Gagal membaca file foto dari perangkat. Silakan pilih ulang foto dari galeri atau kamera.');
                removeFoto();
            };
            reader.readAsDataURL(file);
        }

        function removeFoto() {
            window._cachedOfflineFoto = null;
            document.getElementById('fotoInput').value = '';
            document.getElementById('previewImg').removeAttribute('src');
            document.getElementById('previewImg').style.display = 'none';
            document.getElementById('removeBtn').style.display = 'none';
            document.getElementById('uploadArea').style.border = '2px dashed #e2e8f0';
            document.getElementById('uploadIcon').style.color = '#cbd5e1';
            document.getElementById('uploadText').textContent = 'Klik untuk unggah foto';
        }

        const uploadArea = document.getElementById('uploadArea');
        uploadArea.addEventListener('dragover', e => {
            e.preventDefault();
            uploadArea.classList.add('drag');
        });
        uploadArea.addEventListener('dragleave', () => uploadArea.classList.remove('drag'));
        uploadArea.addEventListener('drop', e => {
            e.preventDefault();
            uploadArea.classList.remove('drag');
            const f = e.dataTransfer.files[0];
            if (f) {
                const allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                const ext = f.name.split('.').pop().toLowerCase();
                if (!f.type.startsWith('image/') || !allowedExts.includes(ext)) {
                    alert('Hanya file foto/gambar (JPG, PNG, GIF, WEBP) yang diperbolehkan! File dokumen seperti PDF tidak dapat diunggah.');
                    return;
                }
                const dt = new DataTransfer();
                dt.items.add(f);
                document.getElementById('fotoInput').files = dt.files;
                previewFoto(document.getElementById('fotoInput'));
            }
        });



        // Toggle Manual Input Kawasan Hutan
        function toggleManualHutan() {
            const sel = document.getElementById('selectHutan');
            const container = document.getElementById('containerHutanManual');
            const input = document.getElementById('hutan_manual');
            const btn = document.getElementById('btnToggleHutan');

            if (container.style.display === 'none') {
                container.style.display = 'block';
                sel.value = 'manual';
                btn.classList.add('active');
                btn.innerHTML = '<i class="fas fa-list"></i> <span>Pilih dari Daftar</span>';
                input.focus();
            } else {
                container.style.display = 'none';
                if (sel.value === 'manual') sel.value = '';
                btn.classList.remove('active');
                btn.innerHTML = '<i class="fas fa-pen"></i> <span>Ketik Manual</span>';
                input.value = '';
            }
        }

        function onHutanChange(sel) {
            const container = document.getElementById('containerHutanManual');
            const input = document.getElementById('hutan_manual');
            const btn = document.getElementById('btnToggleHutan');

            if (sel.value === 'manual') {
                container.style.display = 'block';
                btn.classList.add('active');
                btn.innerHTML = '<i class="fas fa-list"></i> <span>Pilih dari Daftar</span>';
                input.focus();
            } else {
                container.style.display = 'none';
                btn.classList.remove('active');
                btn.innerHTML = '<i class="fas fa-pen"></i> <span>Ketik Manual</span>';
                input.value = '';
            }
        }

        // Batas Koordinat Wilayah Kabupaten Kolaka (Sulawesi Tenggara)
        const KOLAKA_BOUNDS = {
            minLat: -4.65,
            maxLat: -3.60,
            minLng: 121.10,
            maxLng: 121.85
        };

        function isInsideKolaka(lat, lng) {
            return lat >= KOLAKA_BOUNDS.minLat && lat <= KOLAKA_BOUNDS.maxLat &&
                   lng >= KOLAKA_BOUNDS.minLng && lng <= KOLAKA_BOUNDS.maxLng;
        }

        // Inisialisasi Peta Leaflet Berpusat di Kabupaten Kolaka
        const defaultLat = -4.0500;
        const defaultLng = 121.6100;
        let map = null;
        let marker = null;

        if (typeof L !== 'undefined') {
            map = L.map('map', {
                maxBounds: [
                    [-5.10, 120.60],
                    [-3.20, 122.30]
                ],
                minZoom: 8
            }).setView([defaultLat, defaultLng], 10);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '© OpenStreetMap'
            }).addTo(map);

            // Garis batas area diperbolehkan (Kabupaten Kolaka)
            const kolakaArea = L.rectangle([
                [-4.65, 121.10],
                [-3.60, 121.85]
            ], {
                color: '#1a7a3f',
                weight: 2,
                dashArray: '5, 5',
                fillColor: '#1a7a3f',
                fillOpacity: 0.05
            }).addTo(map);
            kolakaArea.bindTooltip('Batas Wilayah Pelaporan: Kab. Kolaka', { sticky: true });

            // Klik pada Peta untuk menandai titik kejadian
            map.on('click', function(e) {
                setTitikKejadian(e.latlng.lat, e.latlng.lng);
            });
        } else {
            const mapEl = document.getElementById('map');
            if (mapEl) {
                mapEl.innerHTML = '<div style="height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:20px;text-align:center;background:#f8fafc;color:#475569"><i class="fas fa-satellite-dish" style="font-size:32px;color:#1a7a3f;margin-bottom:10px"></i><strong>Mode Peta Offline</strong><span style="font-size:12px;margin-top:4px">Gambar peta tidak dimuat tanpa internet, namun tombol <b>Gunakan Lokasi Saat Ini (GPS)</b> di atas tetap berfungsi mengunci koordinat satelit HP Anda.</span></div>';
            }
        }

        function setTitikKejadian(lat, lng, zoomLevel = null) {
            const statusEl = document.getElementById('searchStatus');

            // Cek apakah koordinat berada di dalam Kabupaten Kolaka
            if (!isInsideKolaka(lat, lng)) {
                statusEl.style.display = 'block';
                statusEl.style.background = '#fef2f2';
                statusEl.style.borderColor = '#fecaca';
                statusEl.innerHTML = `<span style="color:#dc2626"><i class="fas fa-ban"></i> <strong>Lokasi Ditolak:</strong> Koordinat (${lat.toFixed(6)}, ${lng.toFixed(6)}) berada <strong>di luar wilayah Kabupaten Kolaka</strong>. Sistem ini hanya menerima laporan untuk wilayah Kab. Kolaka.</span>`;

                alert('Peringatan: Titik lokasi yang Anda pilih berada di luar wilayah Kabupaten Kolaka!\n\nSistem pelaporan ini khusus dibatasi hanya untuk wilayah Kabupaten Kolaka. Silakan klik titik di dalam batas wilayah Kab. Kolaka.');

                document.getElementById('latitude').value = '';
                document.getElementById('longitude').value = '';
                if (marker && map) {
                    map.removeLayer(marker);
                    marker = null;
                }
                return false;
            }

            document.getElementById('latitude').value = lat.toFixed(6);
            document.getElementById('longitude').value = lng.toFixed(6);

            // Simpan koordinat valid Kolaka ke localStorage sebagai cadangan saat sinyal GPS hilang
            try {
                localStorage.setItem('sikawas_last_gps', JSON.stringify({
                    lat: lat,
                    lng: lng,
                    savedAt: Date.now()
                }));
            } catch (e) {}

            if (map && typeof L !== 'undefined') {
                if (marker) {
                    marker.setLatLng([lat, lng]);
                } else {
                    marker = L.marker([lat, lng]).addTo(map);
                }

                marker.bindPopup(`<b>Titik Laporan (Kab. Kolaka)</b><br>Lat: ${lat.toFixed(6)}<br>Lng: ${lng.toFixed(6)}`).openPopup();

                if (zoomLevel) {
                    map.flyTo([lat, lng], zoomLevel, { duration: 1.2 });
                }
            }

            statusEl.style.display = 'block';
            statusEl.style.background = '#f0fdf4';
            statusEl.style.borderColor = '#bbf7d0';
            statusEl.innerHTML = `<span style="color:#15803d"><i class="fas fa-check-circle"></i> Titik lokasi valid di Kabupaten Kolaka: <strong>${lat.toFixed(6)}, ${lng.toFixed(6)}</strong></span>`;

            // Reverse geocoding untuk update textarea lokasi jika belum diisi atau terisi otomatis
            fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}`)
                .then(r => r.json())
                .then(data => {
                    if (data && data.display_name) {
                        const txtLokasi = document.getElementById('textareaLokasi');
                        if (txtLokasi && (!txtLokasi.value.trim() || txtLokasi.dataset.autoFilled === 'true')) {
                            txtLokasi.value = data.display_name;
                            txtLokasi.dataset.autoFilled = 'true';
                        }
                    }
                })
                .catch(err => console.log('Geocoding:', err));

            return true;
        }

        // Fitur Cari Lokasi di Wilayah Kolaka
        function cariLokasi() {
            let query = document.getElementById('mapSearchInput').value.trim();
            if (!query) {
                alert('Silakan ketik nama tempat atau daerah di Kabupaten Kolaka.');
                return;
            }

            const statusEl = document.getElementById('searchStatus');
            statusEl.style.display = 'block';
            statusEl.style.background = '#eff6ff';
            statusEl.style.borderColor = '#bfdbfe';
            statusEl.innerHTML = `<span style="color:#1d4ed8"><i class="fas fa-spinner fa-spin"></i> Mencari lokasi "<strong>${query}</strong>" di wilayah Kolaka...</span>`;

            const searchQuery = query.toLowerCase().includes('kolaka') ? query : `${query}, Kolaka`;
            fetch(`https://nominatim.openstreetmap.org/search?format=json&countrycodes=id&viewbox=121.10,-3.60,121.85,-4.65&bounded=0&q=${encodeURIComponent(searchQuery)}`)
                .then(r => r.json())
                .then(data => {
                    if (data && data.length > 0) {
                        const target = data.find(item => isInsideKolaka(parseFloat(item.lat), parseFloat(item.lon))) || data[0];
                        const lat = parseFloat(target.lat);
                        const lon = parseFloat(target.lon);

                        if (!isInsideKolaka(lat, lon)) {
                            statusEl.style.background = '#fef2f2';
                            statusEl.style.borderColor = '#fecaca';
                            statusEl.innerHTML = `<span style="color:#dc2626"><i class="fas fa-ban"></i> Hasil pencarian "<strong>${target.display_name.split(',')[0]}</strong>" berada di luar wilayah Kabupaten Kolaka. Harap cari daerah di dalam wilayah Kab. Kolaka.</span>`;
                            return;
                        }

                        if (map) map.flyTo([lat, lon], 14, { duration: 1.5 });
                        setTitikKejadian(lat, lon);
                    } else {
                        statusEl.style.background = '#fef2f2';
                        statusEl.style.borderColor = '#fecaca';
                        statusEl.innerHTML = `<span style="color:#dc2626"><i class="fas fa-exclamation-circle"></i> Lokasi "<strong>${query}</strong>" tidak ditemukan di wilayah Kolaka. Coba periksa ejaan atau nama desa/kecamatan terdekat.</span>`;
                    }
                })
                .catch(err => {
                    console.error('Search error:', err);
                    statusEl.style.background = '#fef2f2';
                    statusEl.style.borderColor = '#fecaca';
                    statusEl.innerHTML = `<span style="color:#dc2626"><i class="fas fa-exclamation-triangle"></i> Terjadi kesalahan saat mencari lokasi. Silakan klik langsung pada peta.</span>`;
                });
        }

        // Toggle Edit Koordinat Manual
        function toggleManualKoordinat(forceEnable = null) {
            const latInput = document.getElementById('latitude');
            const lngInput = document.getElementById('longitude');
            const btn = document.getElementById('btnToggleKoordinat');
            const shouldEnable = (forceEnable !== null) ? forceEnable : latInput.readOnly;

            if (shouldEnable) {
                latInput.readOnly = false;
                lngInput.readOnly = false;
                latInput.style.background = '#fffbeb';
                lngInput.style.background = '#fffbeb';
                btn.classList.add('active');
                btn.innerHTML = '<i class="fas fa-lock"></i> <span>Kunci Input</span>';
                latInput.focus();
            } else {
                latInput.readOnly = true;
                lngInput.readOnly = true;
                latInput.style.background = '#fff';
                lngInput.style.background = '#fff';
                btn.classList.remove('active');
                btn.innerHTML = '<i class="fas fa-pen"></i> <span>Edit Manual</span>';
            }
        }

        function onManualKoordinatChange() {
            const lat = parseFloat(document.getElementById('latitude').value);
            const lng = parseFloat(document.getElementById('longitude').value);
            if (!isNaN(lat) && !isNaN(lng)) {
                setTitikKejadian(lat, lng, 14);
            }
        }

        function pakaiLokasiTerakhir() {
            try {
                const raw = localStorage.getItem('sikawas_last_gps');
                if (!raw) return false;
                const saved = JSON.parse(raw);
                if (saved && typeof saved.lat === 'number' && typeof saved.lng === 'number' && isInsideKolaka(saved.lat, saved.lng)) {
                    setTitikKejadian(saved.lat, saved.lng, 15);
                    return true;
                }
            } catch (e) {}
            return false;
        }

        // Fitur Gunakan Lokasi Saat Ini (GPS Geolocation dengan 3 Tahap Anti-Timeout)
        function gunakanLokasiSaatIni() {
            if (!navigator.geolocation) {
                alert('Browser Anda tidak mendukung fitur deteksi lokasi (Geolocation).');
                return;
            }

            const statusEl = document.getElementById('searchStatus');
            statusEl.style.display = 'block';
            statusEl.style.background = '#eff6ff';
            statusEl.style.borderColor = '#bfdbfe';
            statusEl.innerHTML = `<span style="color:#1d4ed8"><i class="fas fa-spinner fa-spin"></i> Mencari sinyal satelit GPS perangkat Anda... (Mohon tunggu)</span>`;

            function handleSuccess(pos) {
                const lat = pos.coords.latitude;
                const lng = pos.coords.longitude;

                if (!isInsideKolaka(lat, lng)) {
                    statusEl.style.background = '#fef2f2';
                    statusEl.style.borderColor = '#fecaca';
                    statusEl.innerHTML = `<span style="color:#dc2626"><i class="fas fa-ban"></i> <strong>Lokasi GPS Di Luar Wilayah:</strong> Koordinat perangkat Anda (${lat.toFixed(4)}, ${lng.toFixed(4)}) terdeteksi di luar wilayah Kabupaten Kolaka. Sistem pelaporan ini khusus untuk Kabupaten Kolaka.</span>`;
                    alert('Lokasi GPS Anda saat ini terdeteksi di luar wilayah Kabupaten Kolaka. Laporan hanya dapat dibuat untuk wilayah Kabupaten Kolaka. Silakan pilih titik lokasi secara manual pada peta.');
                    return;
                }

                setTitikKejadian(lat, lng, 16);
            }

            function showFinalError(err) {
                let errMsg = 'Tidak dapat mengambil sinyal GPS secara otomatis.';
                if (err.code === err.PERMISSION_DENIED) {
                    errMsg = 'Izin akses lokasi ditolak oleh browser. Mohon aktifkan GPS & izin lokasi di pengaturan HP.';
                } else if (err.code === err.POSITION_UNAVAILABLE) {
                    errMsg = 'Sinyal satelit GPS tidak terjangkau (kemungkinan berada di dalam ruangan atau tertutup kanopi lebat).';
                } else if (err.code === err.TIMEOUT) {
                    errMsg = 'Sinyal GPS satelit lambat/habis waktu (sering terjadi di dalam ruangan atau Mode Pesawat).';
                }

                let extraActions = `
                    <div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:6px">
                        <button type="button" onclick="gunakanLokasiSaatIni()" style="background:#1d4ed8;color:#fff;border:none;padding:5px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer">
                            <i class="fas fa-redo"></i> Coba Lagi
                        </button>
                        <button type="button" onclick="toggleManualKoordinat(true)" style="background:#f59e0b;color:#fff;border:none;padding:5px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer">
                            <i class="fas fa-pen"></i> Isi Koordinat Manual
                        </button>
                `;

                try {
                    const raw = localStorage.getItem('sikawas_last_gps');
                    if (raw) {
                        const saved = JSON.parse(raw);
                        if (saved && isInsideKolaka(saved.lat, saved.lng)) {
                            extraActions += `
                                <button type="button" onclick="pakaiLokasiTerakhir()" style="background:#059669;color:#fff;border:none;padding:5px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer">
                                    <i class="fas fa-history"></i> Pakai Lokasi Terakhir (${saved.lat.toFixed(4)}, ${saved.lng.toFixed(4)})
                                </button>
                            `;
                        }
                    }
                } catch (e) {}

                extraActions += `</div>
                    <div style="margin-top:6px;font-size:11px;color:#7f1d1d">
                        Tips: Di luar ruangan tunggu sebentar agar GPS satelit mengunci, atau ketuk langsung kotak garis putus-putus hijau pada peta di bawah.
                    </div>`;

                statusEl.style.background = '#fef2f2';
                statusEl.style.borderColor = '#fecaca';
                statusEl.innerHTML = `<span style="color:#dc2626"><i class="fas fa-exclamation-triangle"></i> ${errMsg}</span>${extraActions}`;
            }

            // Tahap 1: Akurasi tinggi + boleh gunakan cache GPS 2 menit terakhir (timeout 20 detik)
            navigator.geolocation.getCurrentPosition(
                handleSuccess,
                function(err) {
                    if (err.code === err.PERMISSION_DENIED) {
                        showFinalError(err);
                        return;
                    }
                    // Tahap 2: Fallback otomatis ke mode standar / cache GPS perangkat hingga 15 menit terakhir
                    statusEl.innerHTML = `<span style="color:#1d4ed8"><i class="fas fa-spinner fa-spin"></i> Sinyal satelit lemah, mencoba ambil lokasi cadangan perangkat...</span>`;
                    navigator.geolocation.getCurrentPosition(
                        handleSuccess,
                        function(err2) {
                            showFinalError(err2);
                        },
                        { enableHighAccuracy: false, timeout: 15000, maximumAge: 900000 }
                    );
                },
                { enableHighAccuracy: true, timeout: 20000, maximumAge: 120000 }
            );
        }

        // Pre-warm GPS diam-diam saat halaman dibuka agar koordinat terakhir siap di memori HP
        document.addEventListener('DOMContentLoaded', () => {
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    (pos) => {
                        const lat = pos.coords.latitude;
                        const lng = pos.coords.longitude;
                        if (isInsideKolaka(lat, lng)) {
                            try {
                                localStorage.setItem('sikawas_last_gps', JSON.stringify({
                                    lat: lat,
                                    lng: lng,
                                    savedAt: Date.now()
                                }));
                            } catch (e) {}
                        }
                    },
                    () => {},
                    { enableHighAccuracy: false, timeout: 8000, maximumAge: 600000 }
                );
            }
        });

        // Validasi Form Submit untuk Pembatasan Wilayah Kolaka
        function validateLokasiKolaka(e) {
            const lat = parseFloat(document.getElementById('latitude').value);
            const lng = parseFloat(document.getElementById('longitude').value);

            if (isNaN(lat) || isNaN(lng)) {
                e.preventDefault();
                alert('Titik lokasi pada peta wajib ditentukan!\n\nSilakan klik titik lokasi pada peta di dalam batas wilayah Kabupaten Kolaka.');
                document.getElementById('map').scrollIntoView({ behavior: 'smooth' });
                return false;
            }

            if (!isInsideKolaka(lat, lng)) {
                e.preventDefault();
                alert('Laporan tidak dapat dikirim!\n\nTitik lokasi yang Anda pilih berada di luar wilayah Kabupaten Kolaka. Sistem pelaporan ini khusus dibatasi hanya untuk wilayah Kabupaten Kolaka.');
                document.getElementById('map').scrollIntoView({ behavior: 'smooth' });
                return false;
            }

            return true;
        }

        // Cek jika sudah ada koordinat yang terisi (misal saat validasi form gagal / kembali)
        const initLat = parseFloat(document.getElementById('latitude').value);
        const initLng = parseFloat(document.getElementById('longitude').value);
        if (!isNaN(initLat) && !isNaN(initLng)) {
            setTitikKejadian(initLat, initLng, 14);
        }

        // Deteksi status koneksi untuk menampilkan banner offline di halaman
        function checkOfflineBanner() {
            const banner = document.getElementById('offlineNoticeBanner');
            if (banner) {
                banner.style.display = navigator.onLine ? 'none' : 'flex';
            }
        }
        window.addEventListener('online', checkOfflineBanner);
        window.addEventListener('offline', checkOfflineBanner);
        document.addEventListener('DOMContentLoaded', checkOfflineBanner);

        // Submit Handler yang mendukung Mode Offline
        async function handleLaporanSubmit(e) {
            // Jalankan validasi koordinat Kolaka
            if (!validateLokasiKolaka(e)) {
                return false;
            }

            // Jika sedang ONLINE, submit normal via POST ke PHP
            if (navigator.onLine) {
                return true;
            }

            // JIKA SEDANG OFFLINE (DI DALAM HUTAN TANPA SINYAL):
            e.preventDefault();

            const form = document.getElementById('formBuatLaporan');
            const submitBtn = form.querySelector('button[type="submit"]');
            const originalBtnHtml = submitBtn.innerHTML;

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan ke HP...';

            try {
                const userId = form.getAttribute('data-user-id') || '<?= $uid ?>';

                const selectJenis = document.getElementById('selectJenis');
                const namaJenis = selectJenis.options[selectJenis.selectedIndex]?.text || '';

                const selectHutan = document.getElementById('selectHutan');
                const namaHutan = selectHutan.options[selectHutan.selectedIndex]?.text || '';
                const hutanManual = document.getElementById('hutan_manual')?.value.trim() || '';

                const fotoInput = document.getElementById('fotoInput');
                const fotoFile = (fotoInput && fotoInput.files.length > 0) ? fotoInput.files[0] : null;
                const previewImgEl = document.getElementById('previewImg');

                let fotoBase64 = null;
                let fotoName = null;
                let fotoType = null;

                if (window._cachedOfflineFoto && window._cachedOfflineFoto.base64) {
                    fotoBase64 = window._cachedOfflineFoto.base64;
                    fotoName = window._cachedOfflineFoto.name;
                    fotoType = window._cachedOfflineFoto.type;
                } else if (previewImgEl && previewImgEl.src && previewImgEl.src.startsWith('data:image/')) {
                    fotoBase64 = previewImgEl.src;
                    fotoName = getNormalizedImageName(fotoFile);
                    fotoType = (fotoFile && fotoFile.type) ? fotoFile.type : 'image/jpeg';
                } else if (fotoFile) {
                    fotoName = getNormalizedImageName(fotoFile);
                    fotoType = fotoFile.type || 'image/jpeg';
                    try {
                        fotoBase64 = await new Promise((resolve, reject) => {
                            const reader = new FileReader();
                            reader.onload = () => resolve(reader.result);
                            reader.onerror = () => reject(new Error('Gagal membaca file foto'));
                            reader.readAsDataURL(fotoFile);
                        });
                    } catch (readErr) {
                        // Fallback terakhir: salin gambar dari previewImg lewat canvas jika ada
                        if (previewImgEl && previewImgEl.complete && previewImgEl.naturalWidth > 0) {
                            const canvas = document.createElement('canvas');
                            canvas.width = previewImgEl.naturalWidth;
                            canvas.height = previewImgEl.naturalHeight;
                            const ctx = canvas.getContext('2d');
                            ctx.drawImage(previewImgEl, 0, 0);
                            fotoBase64 = canvas.toDataURL('image/jpeg', 0.9);
                            fotoType = 'image/jpeg';
                            fotoName = fotoName.replace(/\.[^.]+$/, '.jpg');
                        } else {
                            throw readErr;
                        }
                    }
                }

                const offlineData = {
                    id_user: userId,
                    tanggal_lapor: form.elements['tanggal_lapor'].value,
                    id_jenis: form.elements['id_jenis'].value,
                    nama_jenis: namaJenis,
                    id_hutan: form.elements['id_hutan'].value,
                    hutan_manual: hutanManual,
                    nama_hutan: namaHutan,
                    lokasi: form.elements['lokasi'].value,
                    latitude: form.elements['latitude'].value,
                    longitude: form.elements['longitude'].value,
                    deskripsi: form.elements['deskripsi'].value,
                    foto_base64: fotoBase64,
                    foto_name: fotoName,
                    foto_type: fotoType
                };

                await SikawasOffline.saveReport(offlineData);

                // Tampilkan Modal Sukses Tersimpan Offline
                showModalOfflineSaved();

                // Reset Form
                form.reset();
                removeFoto();
                document.getElementById('latitude').value = '';
                document.getElementById('longitude').value = '';
                if (marker && map) {
                    map.removeLayer(marker);
                    marker = null;
                }

            } catch (err) {
                console.error('Error simpan offline:', err);
                alert('Terjadi kesalahan saat menyimpan laporan offline: ' + err.message);
            } finally {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnHtml;
            }

            return false;
        }

        // Modal konfirmasi saat laporan tersimpan offline di memori HP
        function showModalOfflineSaved() {
            let modal = document.getElementById('modalSavedOffline');
            if (!modal) {
                modal = document.createElement('div');
                modal.id = 'modalSavedOffline';
                modal.style.cssText = `
                    position: fixed;
                    top: 0; left: 0; right: 0; bottom: 0;
                    background: rgba(15, 23, 42, 0.7);
                    backdrop-filter: blur(4px);
                    z-index: 9999999;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 16px;
                `;
                document.body.appendChild(modal);
            }

            modal.innerHTML = `
                <div style="background:#ffffff;border-radius:18px;max-width:440px;width:100%;padding:28px 24px;text-align:center;box-shadow:0 25px 50px -12px rgba(0,0,0,0.25)">
                    <div style="width:70px;height:70px;background:#dcfce7;color:#16a34a;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:32px;margin-bottom:16px">
                        <i class="fas fa-check"></i>
                    </div>
                    <span style="background:#fef3c7;color:#92400e;font-size:11.5px;font-weight:700;padding:3px 10px;border-radius:20px;display:inline-block;margin-bottom:8px">
                        <i class="fas fa-save"></i> TERSIMPAN DI HP (OFFLINE)
                    </span>
                    <h3 style="margin:0 0 10px 0;font-size:18px;color:#0f172a">Laporan Berhasil Diamankan!</h3>
                    <p style="font-size:13.5px;color:#64748b;line-height:1.55;margin-bottom:20px">
                        Karena saat ini perangkat Anda berada di luar jangkauan sinyal internet, laporan dan foto bukti telah disimpan dengan aman di memori HP Anda.
                        <br><br>
                        <strong>Kapan laporan dikirim?</strong><br>
                        Begitu Anda kembali mendapatkan koneksi internet (4G/Wi-Fi), sistem SIKAWAS akan <strong>otomatis mengirimkannya</strong> ke server database tanpa Anda perlu mengetik ulang!
                    </p>
                    <div style="display:flex;flex-direction:column;gap:8px">
                        <button onclick="document.getElementById('modalSavedOffline').style.display='none';SikawasOffline.openOfflineReportsModal()" style="background:#1a7a3f;color:#fff;border:none;padding:11px 16px;border-radius:10px;font-size:13.5px;font-weight:600;cursor:pointer">
                            <i class="fas fa-folder-open"></i> Lihat Antrean Laporan Offline
                        </button>
                        <button onclick="document.getElementById('modalSavedOffline').style.display='none'" style="background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;padding:10px 16px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer">
                            Tutup & Buat Laporan Lain
                        </button>
                    </div>
                </div>
            `;
            modal.style.display = 'flex';
        }
    </script>

    <?php include ROOT_PATH . 'includes/mobile_nav.php'; ?>
</body>

</html>