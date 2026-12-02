/**
 * SIKAWAS Offline-First Engine
 * Mengelola IndexedDB, PWA Service Worker, dan Sinkronisasi Otomatis saat Online
 */

const SikawasOffline = (function () {
    const DB_NAME = 'SIKAWAS_OFFLINE_DB';
    const DB_VERSION = 1;
    const STORE_NAME = 'offline_reports';

    let dbInstance = null;
    let isSyncing = false;

    // 1. Inisialisasi IndexedDB
    function getDB() {
        return new Promise((resolve, reject) => {
            if (dbInstance) return resolve(dbInstance);

            const request = indexedDB.open(DB_NAME, DB_VERSION);

            request.onupgradeneeded = function (e) {
                const db = e.target.result;
                if (!db.objectStoreNames.contains(STORE_NAME)) {
                    const store = db.createObjectStore(STORE_NAME, { keyPath: 'id' });
                    store.createIndex('created_at', 'created_at', { unique: false });
                    store.createIndex('status', 'status', { unique: false });
                }
            };

            request.onsuccess = function (e) {
                dbInstance = e.target.result;
                resolve(dbInstance);
            };

            request.onerror = function (e) {
                console.error('IndexedDB Error:', e.target.error);
                reject(e.target.error);
            };
        });
    }

    // 2. Simpan Laporan ke IndexedDB
    async function saveReport(reportData) {
        const db = await getDB();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readwrite');
            const store = tx.objectStore(STORE_NAME);

            // Tambahkan timestamp ID dan status
            const item = {
                id: 'offline_' + Date.now() + '_' + Math.random().toString(36).substr(2, 6),
                ...reportData,
                status: 'pending',
                created_at: new Date().toISOString()
            };

            const req = store.add(item);
            req.onsuccess = () => {
                updateBadgeCount();
                resolve(item);
            };
            req.onerror = (e) => reject(e.target.error);
        });
    }

    // 3. Ambil Semua Laporan Offline
    async function getAllReports() {
        const db = await getDB();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readonly');
            const store = tx.objectStore(STORE_NAME);
            const req = store.getAll();

            req.onsuccess = () => resolve(req.result || []);
            req.onerror = (e) => reject(e.target.error);
        });
    }

    // 4. Hapus Laporan setelah Berhasil Dikirim
    async function deleteReport(id) {
        const db = await getDB();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readwrite');
            const store = tx.objectStore(STORE_NAME);
            const req = store.delete(id);

            req.onsuccess = () => {
                updateBadgeCount();
                resolve(true);
            };
            req.onerror = (e) => reject(e.target.error);
        });
    }

    // 5. Hitung Jumlah Laporan Tertunda
    async function getPendingCount() {
        try {
            const list = await getAllReports();
            return list.length;
        } catch (e) {
            return 0;
        }
    }

    // 6. Sinkronisasi Semua Laporan Offline ke Server
    async function syncAllReports(isUserTriggered = false) {
        if (!navigator.onLine) {
            if (isUserTriggered) {
                showToast('Anda masih berada di luar jangkauan sinyal (Offline). Laporan tetap aman tersimpan.', 'warning');
            }
            return;
        }

        if (isSyncing) return;
        isSyncing = true;

        const reports = await getAllReports();
        if (reports.length === 0) {
            isSyncing = false;
            if (isUserTriggered) {
                showToast('Tidak ada antrean laporan offline.', 'info');
            }
            return;
        }

        showToast(`Mengirim ${reports.length} laporan offline ke server...`, 'info', 4000);

        let successCount = 0;
        let failCount = 0;

        for (const r of reports) {
            try {
                const formData = new FormData();
                formData.append('id_offline', r.id);
                formData.append('tanggal_lapor', r.tanggal_lapor || '');
                formData.append('id_jenis', r.id_jenis || 0);
                formData.append('id_hutan', r.id_hutan || 0);
                formData.append('hutan_manual', r.hutan_manual || '');
                formData.append('lokasi', r.lokasi || '');
                formData.append('latitude', r.latitude || '');
                formData.append('longitude', r.longitude || '');
                formData.append('deskripsi', r.deskripsi || '');
                formData.append('id_user', r.id_user || '');

                // Konversi foto base64 / blob ke File jika ada
                if (r.foto_blob) {
                    formData.append('bukti_foto', r.foto_blob, r.foto_name || 'bukti_offline.jpg');
                } else if (r.foto_base64) {
                    // Konversi Base64 ke Blob
                    const blob = base64ToBlob(r.foto_base64, r.foto_type || 'image/jpeg');
                    formData.append('bukti_foto', blob, r.foto_name || 'bukti_offline.jpg');
                }

                const response = await fetch('/api/sync_offline_laporan.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    await deleteReport(r.id);
                    successCount++;
                } else {
                    console.error('Gagal sinkron laporan ID ' + r.id + ':', result.message);
                    failCount++;
                }
            } catch (err) {
                console.error('Error saat sinkronisasi laporan ID ' + r.id + ':', err);
                failCount++;
            }
        }

        isSyncing = false;
        await updateBadgeCount();

        if (successCount > 0) {
            showToast(`✅ ${successCount} laporan offline berhasil disinkronkan ke database server!`, 'success', 6000);
            // Jika modal sedang terbuka, refresh isinya tanpa memaksa buka modal
            const modalEl = document.getElementById('modalOfflineReports');
            if (modalEl && modalEl.style.display === 'flex') {
                renderOfflineReportsModal();
            }
            // Jika berada di halaman riwayat, reload untuk tampilkan data terbaru
            if (window.location.pathname.includes('riwayat_laporan.php')) {
                setTimeout(() => window.location.reload(), 1500);
            }
        }

        if (failCount > 0) {
            showToast(`⚠️ Ada ${failCount} laporan yang belum berhasil disinkronkan. Akan dicoba ulang saat sinyal stabil.`, 'warning', 6000);
        }
    }

    // Helper: Base64 ke Blob
    function base64ToBlob(base64Data, contentType) {
        contentType = contentType || '';
        const sliceSize = 1024;
        const byteCharacters = atob(base64Data.split(',')[1] || base64Data);
        const byteArrays = [];

        for (let offset = 0; offset < byteCharacters.length; offset += sliceSize) {
            const slice = byteCharacters.slice(offset, offset + sliceSize);
            const byteNumbers = new Array(slice.length);
            for (let i = 0; i < slice.length; i++) {
                byteNumbers[i] = slice.charCodeAt(i);
            }
            const byteArray = new Uint8Array(byteNumbers);
            byteArrays.push(byteArray);
        }

        return new Blob(byteArrays, { type: contentType });
    }

    // 7. Update UI Badge Laporan Offline
    async function updateBadgeCount() {
        const count = await getPendingCount();
        const badges = document.querySelectorAll('.offline-count-badge');
        badges.forEach(b => {
            b.textContent = count;
            b.style.display = count > 0 ? 'inline-flex' : 'none';
        });

        const syncBtns = document.querySelectorAll('.btn-sync-offline');
        syncBtns.forEach(btn => {
            btn.style.display = count > 0 ? 'inline-flex' : 'none';
        });
    }

    // 8. Toast Notifikasi Mengambang
    function showToast(message, type = 'info', duration = 4000) {
        let container = document.getElementById('sikawasToastContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'sikawasToastContainer';
            container.style.cssText = `
                position: fixed;
                bottom: 75px;
                right: 20px;
                z-index: 999999;
                display: flex;
                flex-direction: column;
                gap: 10px;
                max-width: 90vw;
                width: 380px;
                pointer-events: none;
            `;
            document.body.appendChild(container);
        }

        const colors = {
            success: { bg: '#10b981', text: '#ffffff', icon: 'fa-check-circle' },
            warning: { bg: '#f59e0b', text: '#ffffff', icon: 'fa-exclamation-triangle' },
            danger: { bg: '#ef4444', text: '#ffffff', icon: 'fa-times-circle' },
            info: { bg: '#1a7a3f', text: '#ffffff', icon: 'fa-info-circle' }
        };

        const theme = colors[type] || colors.info;

        const toast = document.createElement('div');
        toast.style.cssText = `
            background: ${theme.bg};
            color: ${theme.text};
            padding: 12px 16px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.18);
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 13.5px;
            font-weight: 500;
            pointer-events: auto;
            transition: all 0.3s ease;
            opacity: 0;
            transform: translateY(15px);
        `;
        toast.innerHTML = `
            <i class="fas ${theme.icon}" style="font-size:18px;flex-shrink:0"></i>
            <div style="flex:1;line-height:1.4">${message}</div>
            <button style="background:none;border:none;color:#fff;cursor:pointer;font-size:16px;opacity:0.8" onclick="this.parentElement.remove()">×</button>
        `;

        container.appendChild(toast);
        requestAnimationFrame(() => {
            toast.style.opacity = '1';
            toast.style.transform = 'translateY(0)';
        });

        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(10px)';
            setTimeout(() => toast.remove(), 300);
        }, duration);
    }

    // 9. Status Bar Sinyal (Online / Offline)
    function setupNetworkIndicator() {
        const statusBar = document.createElement('div');
        statusBar.id = 'sikawasNetworkStatus';
        statusBar.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 999998;
            padding: 6px 14px;
            font-size: 12px;
            font-weight: 600;
            display: none;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.15);
            transition: background 0.3s ease;
        `;
        document.body.prepend(statusBar);

        function updateStatus() {
            if (navigator.onLine) {
                statusBar.style.background = '#10b981';
                statusBar.style.color = '#ffffff';
                statusBar.innerHTML = '<i class="fas fa-wifi"></i> Sinyal Internet Terhubung (Online)';
                statusBar.style.display = 'flex';

                // Sembunyikan setelah 3 detik jika online
                setTimeout(() => {
                    if (navigator.onLine) statusBar.style.display = 'none';
                }, 3000);

                // Picu sinkronisasi otomatis
                syncAllReports();
            } else {
                statusBar.style.background = '#d97706';
                statusBar.style.color = '#ffffff';
                statusBar.innerHTML = '<i class="fas fa-plane-slash"></i> <strong>Mode Offline:</strong> Anda di area tanpa sinyal. Laporan akan tersimpan aman di HP.';
                statusBar.style.display = 'flex';
                showToast('📡 Anda memasuki area tanpa sinyal (Offline Mode Aktif).', 'warning', 5000);
            }
        }

        window.addEventListener('online', () => {
            updateStatus();
            showToast('📶 Sinyal kembali terhubung! Memulai sinkronisasi otomatis...', 'success', 4000);
        });

        window.addEventListener('offline', updateStatus);

        // Cek status awal
        if (!navigator.onLine) {
            updateStatus();
        }
    }

    // 10. Modal untuk Melihat Antrean Laporan Offline
    async function renderOfflineReportsModal() {
        let modal = document.getElementById('modalOfflineReports');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'modalOfflineReports';
            modal.style.cssText = `
                position: fixed;
                top: 0; left: 0; right: 0; bottom: 0;
                background: rgba(15, 23, 42, 0.65);
                backdrop-filter: blur(4px);
                z-index: 999999;
                display: none;
                align-items: center;
                justify-content: center;
                padding: 16px;
            `;
            document.body.appendChild(modal);
        }

        const reports = await getAllReports();

        let listHtml = '';
        if (reports.length === 0) {
            listHtml = `
                <div style="text-align:center;padding:32px 16px;color:#64748b">
                    <i class="fas fa-check-circle" style="font-size:42px;color:#10b981;margin-bottom:12px;display:block"></i>
                    <strong style="font-size:15px;color:#1e293b;display:block">Tidak Ada Laporan Menunggu</strong>
                    Semua laporan Anda telah berhasil terkirim ke server database.
                </div>
            `;
        } else {
            listHtml = reports.map((r, idx) => `
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px;margin-bottom:10px;position:relative">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;margin-bottom:6px">
                        <div>
                            <span style="background:#fef3c7;color:#92400e;font-size:11px;font-weight:700;padding:2px 8px;border-radius:6px;display:inline-block">
                                <i class="fas fa-clock"></i> Tersimpan di HP (Offline)
                            </span>
                            <h4 style="margin:6px 0 2px 0;font-size:14px;color:#0f172a">${r.nama_jenis || 'Kejahatan Hutan'}</h4>
                        </div>
                        <button onclick="SikawasOffline.deleteSingleReport('${r.id}')" style="background:#fee2e2;border:none;color:#dc2626;padding:4px 8px;border-radius:6px;cursor:pointer;font-size:11px" title="Hapus Draft">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                    <div style="font-size:12px;color:#64748b;line-height:1.5">
                        <div><i class="fas fa-tree"></i> <strong>Hutan:</strong> ${r.nama_hutan || r.hutan_manual || '-'}</div>
                        <div><i class="fas fa-map-marker-alt"></i> <strong>Lokasi:</strong> ${r.lokasi || '-'} (${r.latitude || '0'}, ${r.longitude || '0'})</div>
                        <div><i class="fas fa-calendar"></i> <strong>Waktu Lapor:</strong> ${r.tanggal_lapor || '-'}</div>
                    </div>
                </div>
            `).join('');
        }

        modal.innerHTML = `
            <div style="background:#ffffff;border-radius:16px;max-width:500px;width:100%;max-height:85vh;display:flex;flex-direction:column;box-shadow:0 20px 25px -5px rgba(0,0,0,0.2);overflow:hidden">
                <div style="padding:16px 20px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;background:#f8fafc">
                    <h3 style="margin:0;font-size:16px;color:#0f172a;display:flex;align-items:center;gap:8px">
                        <i class="fas fa-folder-open" style="color:#1a7a3f"></i> Draft Laporan Offline
                    </h3>
                    <button onclick="document.getElementById('modalOfflineReports').style.display='none'" style="background:none;border:none;font-size:20px;cursor:pointer;color:#64748b">&times;</button>
                </div>
                <div style="padding:16px 20px;overflow-y:auto;flex:1">
                    <div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;padding:10px 12px;border-radius:8px;font-size:12px;margin-bottom:14px;line-height:1.4">
                        <i class="fas fa-info-circle"></i> Laporan di bawah ini tersimpan aman di memori perangkat Anda saat berada di hutan. Ketika HP Anda terhubung kembali ke internet, sistem akan otomatis mengirimkannya ke database.
                    </div>
                    ${listHtml}
                </div>
                <div style="padding:14px 20px;border-top:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;background:#f8fafc">
                    <button onclick="document.getElementById('modalOfflineReports').style.display='none'" style="background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;padding:8px 16px;border-radius:8px;font-size:13px;cursor:pointer;font-weight:600">
                        Tutup
                    </button>
                    ${reports.length > 0 ? `
                        <button onclick="SikawasOffline.syncAllReports(true)" style="background:#1a7a3f;color:#fff;border:none;padding:8px 18px;border-radius:8px;font-size:13px;cursor:pointer;font-weight:600;display:flex;align-items:center;gap:6px">
                            <i class="fas fa-sync-alt"></i> Kirim Semua Sekarang
                        </button>
                    ` : ''}
                </div>
            </div>
        `;

        modal.style.display = 'flex';
    }

    async function deleteSingleReport(id) {
        if (confirm('Yakin ingin menghapus draf laporan offline ini?')) {
            await deleteReport(id);
            renderOfflineReportsModal();
            showToast('Draf laporan berhasil dihapus.', 'info');
        }
    }

    // 11. PWA Installation Handler & Interactive Guide
    let deferredInstallPrompt = null;
    const isAppStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

    function setupInstallPrompt() {
        // Jika sudah berjalan dalam mode aplikasi ter-install, tidak perlu tampilkan banner
        if (isAppStandalone) {
            console.log('[PWA] Berjalan dalam mode standalone (Aplikasi Ter-install).');
            return;
        }

        // Tangkap event sebelum install browser
        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            deferredInstallPrompt = e;
            console.log('[PWA] beforeinstallprompt terdeteksi.');
            showInstallBanner();
            document.querySelectorAll('.btn-install-pwa').forEach(el => el.style.display = 'inline-flex');
        });

        // Event saat aplikasi sukses terpasang
        window.addEventListener('appinstalled', () => {
            deferredInstallPrompt = null;
            hideInstallBanner();
            showToast('🎉 Aplikasi SIKAWAS berhasil dipasang di layar utama HP Anda!', 'success', 6000);
        });

        // Tampilkan banner di awal jika belum ditutup di sesi ini
        setTimeout(() => {
            if (!sessionStorage.getItem('sikawas_install_dismissed')) {
                showInstallBanner();
            }
        }, 2000);
    }

    function showInstallBanner() {
        if (isAppStandalone || sessionStorage.getItem('sikawas_install_dismissed')) return;

        let banner = document.getElementById('pwaInstallFloatingBanner');
        if (!banner) {
            banner = document.createElement('div');
            banner.id = 'pwaInstallFloatingBanner';
            banner.style.cssText = `
                position: fixed;
                bottom: 80px;
                left: 14px;
                right: 14px;
                max-width: 480px;
                margin: 0 auto;
                background: linear-gradient(135deg, #064e3b 0%, #1a7a3f 100%);
                color: #ffffff;
                padding: 12px 14px;
                border-radius: 14px;
                box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.3), 0 8px 10px -6px rgba(0, 0, 0, 0.2);
                z-index: 999980;
                display: flex;
                align-items: center;
                gap: 12px;
                animation: slideUpPwa 0.4s ease;
                border: 1px solid rgba(255, 255, 255, 0.2);
            `;

            banner.innerHTML = `
                <div style="width:42px;height:42px;border-radius:10px;background:#ffffff;display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0;box-shadow:0 2px 6px rgba(0,0,0,0.2)">
                    🌿
                </div>
                <div style="flex:1;min-width:0">
                    <div style="font-weight:700;font-size:13.5px;color:#ffffff;line-height:1.2;margin-bottom:2px">Pasang Aplikasi SIKAWAS</div>
                    <div style="font-size:11.5px;color:#d1fae5;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">Buka instan di HP & bisa lapor tanpa sinyal</div>
                </div>
                <button onclick="SikawasOffline.promptInstall()" style="background:#f59e0b;color:#1e293b;border:none;padding:8px 14px;border-radius:8px;font-weight:700;font-size:12px;cursor:pointer;white-space:nowrap;box-shadow:0 2px 6px rgba(0,0,0,0.15)">
                    <i class="fas fa-download"></i> Install
                </button>
                <button onclick="SikawasOffline.dismissInstallBanner()" style="background:none;border:none;color:#ffffff;opacity:0.75;font-size:18px;cursor:pointer;padding:4px;line-height:1" title="Tutup">
                    ✕
                </button>
            `;

            // Tambahkan CSS animasi jika belum ada
            if (!document.getElementById('pwaKeyframeStyle')) {
                const style = document.createElement('style');
                style.id = 'pwaKeyframeStyle';
                style.textContent = `
                    @keyframes slideUpPwa {
                        from { transform: translateY(50px); opacity: 0; }
                        to { transform: translateY(0); opacity: 1; }
                    }
                `;
                document.head.appendChild(style);
            }

            document.body.appendChild(banner);
        }
    }

    function hideInstallBanner() {
        const banner = document.getElementById('pwaInstallFloatingBanner');
        if (banner) {
            banner.style.transition = 'all 0.3s ease';
            banner.style.opacity = '0';
            banner.style.transform = 'translateY(30px)';
            setTimeout(() => banner.remove(), 300);
        }
    }

    function dismissInstallBanner() {
        sessionStorage.setItem('sikawas_install_dismissed', '1');
        hideInstallBanner();
    }

    // Memicu prompt instalasi asli browser atau menampilkan panduan interaktif
    async function promptInstall() {
        if (deferredInstallPrompt) {
            deferredInstallPrompt.prompt();
            const choice = await deferredInstallPrompt.userChoice;
            if (choice.outcome === 'accepted') {
                console.log('[PWA] Pengguna menyetujui instalasi.');
                hideInstallBanner();
            }
            deferredInstallPrompt = null;
        } else {
            showInstallGuideModal();
        }
    }

    // Modal Panduan Lengkap Instalasi di Android & iPhone (iOS)
    function showInstallGuideModal() {
        let modal = document.getElementById('modalPwaInstallGuide');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'modalPwaInstallGuide';
            modal.style.cssText = `
                position: fixed;
                top: 0; left: 0; right: 0; bottom: 0;
                background: rgba(15, 23, 42, 0.75);
                backdrop-filter: blur(4px);
                z-index: 9999999;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 16px;
            `;
            document.body.appendChild(modal);
        }

        const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;

        modal.innerHTML = `
            <div style="background:#ffffff;border-radius:18px;max-width:440px;width:100%;overflow:hidden;box-shadow:0 25px 50px -12px rgba(0,0,0,0.3);animation:fadeIn 0.3s ease">
                <div style="background:linear-gradient(135deg,#064e3b,#1a7a3f);color:#fff;padding:20px;text-align:center">
                    <div style="width:58px;height:58px;background:#ffffff;border-radius:14px;margin:0 auto 10px;display:flex;align-items:center;justify-content:center;font-size:30px;box-shadow:0 4px 10px rgba(0,0,0,0.15)">
                        🌿
                    </div>
                    <h3 style="margin:0 0 4px 0;font-size:18px;font-weight:700">Pasang Aplikasi SIKAWAS</h3>
                    <p style="margin:0;font-size:12.5px;color:#d1fae5">Aplikasi akan terpasang di layar utama HP Anda</p>
                </div>

                <div style="padding:20px;max-height:60vh;overflow-y:auto">
                    ${isIOS ? `
                        <!-- Panduan iOS (iPhone / iPad) -->
                        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px;margin-bottom:12px">
                            <strong style="color:#0f172a;font-size:13px;display:block;margin-bottom:8px">
                                <i class="fab fa-apple" style="font-size:16px;color:#334155;margin-right:4px"></i> Petunjuk untuk Pengguna iPhone (Safari):
                            </strong>
                            <ol style="margin:0;padding-left:20px;font-size:12.5px;color:#475569;line-height:1.7">
                                <li>Buka website ini di browser <strong>Safari</strong>.</li>
                                <li>Ketuk tombol <strong>Bagikan (Share)</strong> <i class="fas fa-share-square" style="color:#0284c7"></i> (ikon kotak dengan panah ke atas di bagian bawah layar).</li>
                                <li>Gulir ke bawah, lalu ketuk pilihan <strong>"Tambah ke Layar Utama" (Add to Home Screen)</strong> <i class="fas fa-plus-square" style="color:#10b981"></i>.</li>
                                <li>Ketuk <strong>"Tambah" (Add)</strong> di pojok kanan atas. Selesai!</li>
                            </ol>
                        </div>
                    ` : `
                        <!-- Panduan Android / Chrome -->
                        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px;margin-bottom:12px">
                            <strong style="color:#0f172a;font-size:13px;display:block;margin-bottom:8px">
                                <i class="fab fa-android" style="font-size:16px;color:#10b981;margin-right:4px"></i> Petunjuk untuk Pengguna Android (Chrome):
                            </strong>
                            <ol style="margin:0;padding-left:20px;font-size:12.5px;color:#475569;line-height:1.7">
                                <li>Ketuk tombol <strong>titik tiga (⋮)</strong> di pojok kanan atas browser Google Chrome.</li>
                                <li>Pilih menu <strong>"Install aplikasi"</strong> atau <strong>"Tambahkan ke Layar Utama"</strong>.</li>
                                <li>Ketuk <strong>"Install"</strong> pada jendela konfirmasi.</li>
                                <li>Ikon SIKAWAS akan langsung muncul di menu dan layar depan HP Anda persis seperti aplikasi APK biasa!</li>
                            </ol>
                        </div>
                    `}

                    <div style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;padding:12px;font-size:12px;color:#065f46;line-height:1.5">
                        <i class="fas fa-check-circle" style="color:#059669;margin-right:4px"></i>
                        <strong>Keuntungan Memasang Aplikasi:</strong><br>
                        • Sekali login, Anda <strong>tidak perlu login lagi</strong> setiap kali membuka aplikasi.<br>
                        • Formulir dan GPS dapat dibuka dan digunakan walau <strong>tidak ada jaringan internet</strong> di tengah hutan.
                    </div>
                </div>

                <div style="padding:14px 20px;border-top:1px solid #e2e8f0;background:#f8fafc;display:flex;justify-content:flex-end">
                    <button onclick="document.getElementById('modalPwaInstallGuide').style.display='none'" style="background:#1a7a3f;color:#fff;border:none;padding:9px 18px;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer">
                        Mengerti, Tutup
                    </button>
                </div>
            </div>
        `;

        modal.style.display = 'flex';
    }

    // Inisialisasi awal saat script dimuat
    document.addEventListener('DOMContentLoaded', () => {
        setupNetworkIndicator();
        updateBadgeCount();
        setupInstallPrompt();

        // Daftarkan Service Worker & paksa update jika ada versi baru
        if ('serviceWorker' in navigator) {
            const hadController = !!navigator.serviceWorker.controller;
            let refreshing = false;
            navigator.serviceWorker.addEventListener('controllerchange', () => {
                if (hadController && !refreshing) {
                    refreshing = true;
                    window.location.reload();
                }
            });

            navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' })
                .then(reg => {
                    console.log('[PWA] Service Worker aktif:', reg.scope);
                    reg.update().catch(() => {});
                })
                .catch(err => console.warn('[PWA] Service Worker gagal didaftarkan:', err));

            navigator.serviceWorker.ready.then(reg => {
                if (navigator.onLine && window.location.pathname.includes('/pages/masyarakat/') && reg.active) {
                    reg.active.postMessage({ type: 'WARM_MASYARAKAT_CACHE' });
                }
            });
        }

        // Cek sinkronisasi otomatis jika saat awal load sudah ada internet
        if (navigator.onLine) {
            setTimeout(() => syncAllReports(), 1500);
        }
    });

    return {
        saveReport,
        getAllReports,
        deleteReport,
        deleteSingleReport,
        getPendingCount,
        syncAllReports,
        updateBadgeCount,
        showToast,
        openOfflineReportsModal: renderOfflineReportsModal,
        promptInstall,
        showInstallGuideModal,
        dismissInstallBanner
    };
})();
