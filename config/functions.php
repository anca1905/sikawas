<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('AUTH_SECRET_KEY', 'sikawas_secret_key_kolaka_2026_secure');

function setRememberMe($userId, $role, $username, $passwordHash)
{
    $expiry = time() + (86400 * 365); // 1 tahun
    $signature = hash_hmac('sha256', $userId . '|' . $role . '|' . $expiry . '|' . $passwordHash, AUTH_SECRET_KEY);
    $payload = base64_encode(json_encode([
        'id'        => $userId,
        'role'      => $role,
        'username'  => $username,
        'expiry'    => $expiry,
        'signature' => $signature
    ]));

    setcookie('sikawas_remember', $payload, [
        'expires'  => $expiry,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

function clearRememberMe()
{
    setcookie('sikawas_remember', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

function checkRememberMe()
{
    if (empty($_COOKIE['sikawas_remember'])) {
        return false;
    }

    try {
        $raw = base64_decode($_COOKIE['sikawas_remember']);
        if (!$raw) return false;
        
        $data = json_decode($raw, true);
        if (!$data || empty($data['id']) || empty($data['role']) || empty($data['expiry']) || empty($data['signature'])) {
            return false;
        }

        if (time() > $data['expiry']) {
            clearRememberMe();
            return false;
        }

        $roles = [
            'admin'      => ['table' => 'admin',        'idCol' => 'id_admin'],
            'polisi'     => ['table' => 'polisi_hutan', 'idCol' => 'id_polisi'],
            'pimpinan'   => ['table' => 'pimpinan',     'idCol' => 'id_pimpinan'],
            'masyarakat' => ['table' => 'masyarakat',   'idCol' => 'id_user'],
        ];

        $roleKey = $data['role'];
        if (!isset($roles[$roleKey])) {
            return false;
        }

        $conf = $roles[$roleKey];
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM {$conf['table']} WHERE {$conf['idCol']} = ? LIMIT 1");
        $stmt->execute([(int)$data['id']]);
        $user = $stmt->fetch();

        if (!$user) {
            clearRememberMe();
            return false;
        }

        $expectedSig = hash_hmac('sha256', $user[$conf['idCol']] . '|' . $roleKey . '|' . $data['expiry'] . '|' . $user['password'], AUTH_SECRET_KEY);
        if (!hash_equals($expectedSig, $data['signature'])) {
            clearRememberMe();
            return false;
        }

        // Pulihkan session secara otomatis
        $_SESSION['user_id']  = $user[$conf['idCol']];
        $_SESSION['role']     = $roleKey;
        $_SESSION['username'] = $user['username'];
        $_SESSION['nama']     = $user['nama'];
        $_SESSION['foto']     = $user['foto'] ?? null;

        return true;
    } catch (Exception $e) {
        return false;
    }
}

function isLoggedIn()
{
    if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
        return true;
    }
    return checkRememberMe();
}

function requireLogin($role = null)
{
    if (!isLoggedIn()) {
        redirect(BASE_URL . 'login.php');
    }
    if ($role && $_SESSION['role'] !== $role) {
        $redirectMap = [
            'admin'   => BASE_URL . 'pages/admin/dashboard.php',
            'masyarakat' => BASE_URL . 'pages/masyarakat/dashboard.php',
            'polisi'  => BASE_URL . 'pages/polisi/dashboard.php',
            'pimpinan' => BASE_URL . 'pages/pimpinan/dashboard.php',
        ];
        $dest = $redirectMap[$_SESSION['role']] ?? BASE_URL . 'login.php';
        redirect($dest);
    }
}

function redirect($url)
{
    header("Location: $url");
    exit;
}

function sanitize($data)
{
    return htmlspecialchars(strip_tags(trim($data ?? '')));
}

function formatTanggal($date)
{
    if (!$date) return '-';
    $months = [
        '',
        'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember'
    ];
    $parts = explode('-', $date);
    if (count($parts) < 3) return $date;
    return (int)$parts[2] . ' ' . $months[(int)$parts[1]] . ' ' . $parts[0];
}

function getStatusBadge($status)
{
    $map = [
        'Baru'        => ['class' => 'badge-new',       'icon' => 'fa-clock'],
        'Diverifikasi' => ['class' => 'badge-verified',  'icon' => 'fa-check-circle'],
        'Diproses'    => ['class' => 'badge-process',   'icon' => 'fa-spinner'],
        'Selesai'     => ['class' => 'badge-done',      'icon' => 'fa-check-double'],
        'Ditolak'     => ['class' => 'badge-rejected',  'icon' => 'fa-times-circle'],
    ];
    $info = $map[$status] ?? ['class' => 'badge-new', 'icon' => 'fa-question'];
    return '<span class="badge ' . $info['class'] . '"><i class="fas ' . $info['icon'] . '"></i> ' . $status . '</span>';
}

function uploadFoto($file, $subfolder = 'uploads')
{
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) return null;
    $allowedExts  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/pjpeg', 'image/png', 'image/gif', 'image/webp'];

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts)) return null;

    // Validasi apakah benar-benar file gambar asli (bukan dokumen/PDF yang diganti ekstensi)
    $checkImg = @getimagesize($file['tmp_name']);
    if ($checkImg === false) return null;

    if (!empty($file['type']) && $file['type'] !== 'application/octet-stream' && !in_array(strtolower($file['type']), $allowedTypes)) {
        // Fallback: jika browser mengirim mime type non-standar tapi getimagesize valid
        $detectedMime = $checkImg['mime'] ?? '';
        if (!in_array(strtolower($detectedMime), $allowedTypes)) return null;
    }
    if ($file['size'] > 5 * 1024 * 1024) return null; // 5MB

    $filename = uniqid('foto_') . '.' . $ext;
    $uploadDir = ROOT_PATH . $subfolder . '/';
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0775, true);
    $moved = false;
    if (is_uploaded_file($file['tmp_name'])) {
        $moved = @move_uploaded_file($file['tmp_name'], $uploadDir . $filename);
    } elseif (php_sapi_name() === 'cli' && file_exists($file['tmp_name'])) {
        $moved = @copy($file['tmp_name'], $uploadDir . $filename) && @unlink($file['tmp_name']);
    }

    if ($moved) {
        return $subfolder . '/' . $filename;
    }
    return null;
}

function uploadFotoProfil($file, $role = 'user', $userId = 0, $oldFoto = null)
{
    if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'error' => 'Tidak ada file yang dipilih untuk diunggah.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Gagal mengunggah file foto (Kode: ' . $file['error'] . ').'];
    }
    if ($file['size'] > 5 * 1024 * 1024) { // 5MB limit
        return ['success' => false, 'error' => 'Ukuran file foto maksimal 5 MB.'];
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($ext, $allowedExts)) {
        return ['success' => false, 'error' => 'Format file tidak didukung. Harap unggah foto berekstensi JPG, JPEG, PNG, WEBP, atau GIF.'];
    }

    // Validasi apakah benar file gambar
    $checkImg = @getimagesize($file['tmp_name']);
    if ($checkImg === false) {
        return ['success' => false, 'error' => 'File yang diunggah bukan file gambar yang valid.'];
    }

    $uploadDir = ROOT_PATH . 'uploads/profil/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }
    @chmod($uploadDir, 0777);

    $cleanRole = preg_replace('/[^a-z0-9_-]/i', '', $role);
    $filename = 'profil_' . $cleanRole . '_' . (int)$userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $targetPath = $uploadDir . $filename;

    $moved = false;
    if (is_uploaded_file($file['tmp_name'])) {
        $moved = @move_uploaded_file($file['tmp_name'], $targetPath);
    } elseif (php_sapi_name() === 'cli' && file_exists($file['tmp_name'])) {
        $moved = @copy($file['tmp_name'], $targetPath) && @unlink($file['tmp_name']);
    }

    if ($moved) {
        @chmod($targetPath, 0666);
        // Hapus file foto lama jika ada
        if (!empty($oldFoto)) {
            hapusFotoProfil($oldFoto);
        }
        $relativePath = 'uploads/profil/' . $filename;
        $_SESSION['foto'] = $relativePath;
        return ['success' => true, 'path' => $relativePath];
    }

    return ['success' => false, 'error' => 'Gagal menyimpan file foto profil ke server. Pastikan folder uploads/profil memiliki izin tulis (write permission).'];
}

function hapusFotoProfil($fotoPath)
{
    if (!$fotoPath) return false;
    $fullPath = ROOT_PATH . ltrim($fotoPath, '/\\');
    $realTargetDir = realpath(ROOT_PATH . 'uploads/profil');
    $realFilePath = realpath($fullPath);
    if ($realFilePath && $realTargetDir && strpos($realFilePath, $realTargetDir) === 0 && file_exists($realFilePath)) {
        @unlink($realFilePath);
        return true;
    }
    return false;
}

function getAuthUserFoto()
{
    if (isset($_SESSION['foto']) && $_SESSION['foto'] !== null) {
        if (file_exists(ROOT_PATH . $_SESSION['foto'])) {
            return $_SESSION['foto'];
        } else {
            $_SESSION['foto'] = null;
        }
    }
    if (isLoggedIn()) {
        $db = getDB();
        $role = $_SESSION['role'];
        $uid = (int)$_SESSION['user_id'];
        $tableMap = [
            'masyarakat' => ['masyarakat', 'id_user'],
            'admin'      => ['admin', 'id_admin'],
            'polisi'     => ['polisi_hutan', 'id_polisi'],
            'pimpinan'   => ['pimpinan', 'id_pimpinan'],
        ];
        if (isset($tableMap[$role])) {
            [$table, $idCol] = $tableMap[$role];
            try {
                $stmt = $db->prepare("SELECT foto FROM $table WHERE $idCol = ?");
                $stmt->execute([$uid]);
                $foto = $stmt->fetchColumn();
                if ($foto && file_exists(ROOT_PATH . $foto)) {
                    $_SESSION['foto'] = $foto;
                    return $foto;
                } else {
                    $_SESSION['foto'] = null;
                }
            } catch (Exception $e) {
                $_SESSION['foto'] = null;
            }
        }
    }
    return null;
}

function hapusLaporan($id_laporan, $id_user = null)
{
    $db = getDB();
    $id = (int)$id_laporan;
    if (!$id) return false;

    // Ambil bukti_foto sebelum laporan dihapus
    if ($id_user !== null) {
        $stmt = $db->prepare("SELECT bukti_foto FROM pengaduan WHERE id_laporan = ? AND id_user = ?");
        $stmt->execute([$id, (int)$id_user]);
    } else {
        $stmt = $db->prepare("SELECT bukti_foto FROM pengaduan WHERE id_laporan = ?");
        $stmt->execute([$id]);
    }

    $row = $stmt->fetch();
    if (!$row) {
        return false;
    }

    // Hapus file bukti foto dari server jika ada
    if (!empty($row['bukti_foto'])) {
        $fullPath = ROOT_PATH . ltrim($row['bukti_foto'], '/\\');
        $realUploadsDir = realpath(ROOT_PATH . 'uploads');
        $realFilePath = realpath($fullPath);
        if ($realFilePath && $realUploadsDir && strpos($realFilePath, $realUploadsDir) === 0 && file_exists($realFilePath)) {
            @unlink($realFilePath);
        }
    }

    // Hapus data dari tabel pengaduan
    if ($id_user !== null) {
        $del = $db->prepare("DELETE FROM pengaduan WHERE id_laporan = ? AND id_user = ?");
        return $del->execute([$id, (int)$id_user]);
    } else {
        $del = $db->prepare("DELETE FROM pengaduan WHERE id_laporan = ?");
        return $del->execute([$id]);
    }
}

function setFlash($type, $message)
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash()
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}
