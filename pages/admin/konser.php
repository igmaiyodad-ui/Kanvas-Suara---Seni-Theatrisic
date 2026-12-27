<?php
require __DIR__ . '/../../includes/app.php';

if (empty($_SESSION['user_id']) || (int) ($_SESSION['role'] ?? 0) !== 3) {
    go('../login.php');
}

$toast = null;
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    cek_csrf();

    $action = $_POST['action'] ?? '';
    $uid = (int) $_SESSION['user_id'];
    $created_by = $_SESSION['nama'] ?? 'Admin KanvasSuara';

    try {
        if ($action == 'add') {
            $nama      = trim($_POST['nama'] ?? '');
            $kategori  = trim($_POST['kategori'] ?? '');
            $tanggal   = trim($_POST['tanggal'] ?? '');
            $lokasi    = trim($_POST['lokasi'] ?? '');
            $alamat    = trim($_POST['alamat'] ?? '');
            $latitude  = trim($_POST['latitude'] ?? '');
            $longitude = trim($_POST['longitude'] ?? '');
            $deskripsi = trim($_POST['deskripsi'] ?? '');
            $poster    = trim($_POST['poster'] ?? '');

            $stmt = $conn->prepare(
                "INSERT INTO konser (nama, kategori, tanggal, lokasi, alamat, latitude, longitude, deskripsi, poster, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)"
            );
            $stmt->bind_param(
                "ssssssssss",
                $nama, $kategori, $tanggal, $lokasi, $alamat, $latitude, $longitude, $deskripsi, $poster, $created_by
            );
            $stmt->execute();
            $new_id = $conn->insert_id;
            $stmt->close();

            if (!empty($_POST['jenis_tiket_default']) && !empty($_POST['batas_tiket'])) {
                $jt_nama  = trim($_POST['jenis_tiket_default']);
                $jt_kuota = (int) $_POST['batas_tiket'];
                if ($jt_nama !== '' && $jt_kuota > 0) {
                    $stmtTiket = $conn->prepare(
                        "INSERT INTO jenis_tiket (konser_id, nama_jenis, lokasi, harga, kuota, tersisa)
                         VALUES (?, ?, ?, 0, ?, ?)"
                    );
                    $stmtTiket->bind_param("issii", $new_id, $jt_nama, $lokasi, $jt_kuota, $jt_kuota);
                    $stmtTiket->execute();
                    $stmtTiket->close();
                }
            }

            $aksiLog = 'Menambah event baru';
            $stmtLog = $conn->prepare(
                "INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES (?, ?, ?, NOW())"
            );
            $stmtLog->bind_param("iss", $uid, $aksiLog, $nama);
            $stmtLog->execute();
            $stmtLog->close();

            $toast = ['type' => 'success', 'msg' => "Event '$nama' berhasil ditambahkan!"];

        } elseif ($action == 'edit') {
            $id        = (int) ($_POST['id'] ?? 0);
            $nama      = trim($_POST['nama'] ?? '');
            $kategori  = trim($_POST['kategori'] ?? '');
            $tanggal   = trim($_POST['tanggal'] ?? '');
            $lokasi    = trim($_POST['lokasi'] ?? '');
            $alamat    = trim($_POST['alamat'] ?? '');
            $latitude  = trim($_POST['latitude'] ?? '');
            $longitude = trim($_POST['longitude'] ?? '');
            $deskripsi = trim($_POST['deskripsi'] ?? '');
            $poster    = trim($_POST['poster'] ?? '');
            $status    = (int) ($_POST['status'] ?? 1);

            $stmt = $conn->prepare(
                "UPDATE konser
                 SET nama = ?, kategori = ?, tanggal = ?, lokasi = ?, alamat = ?,
                     latitude = ?, longitude = ?, deskripsi = ?, poster = ?, status = ?
                 WHERE id = ?"
            );
            $stmt->bind_param(
                "sssssssssii",
                $nama, $kategori, $tanggal, $lokasi, $alamat, $latitude, $longitude, $deskripsi, $poster, $status, $id
            );
            $stmt->execute();
            $stmt->close();

            $aksiLog = 'Mengedit event';
            $stmtLog = $conn->prepare(
                "INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES (?, ?, ?, NOW())"
            );
            $stmtLog->bind_param("iss", $uid, $aksiLog, $nama);
            $stmtLog->execute();
            $stmtLog->close();

            $toast = ['type' => 'success', 'msg' => 'Event berhasil diperbarui!'];

        } elseif ($action == 'delete') {
            $id = (int) ($_POST['id'] ?? 0);

            $stmt = $conn->prepare("DELETE FROM konser WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();

            $target = 'ID: ' . $id;
            $aksiLog = 'Menghapus event';
            $stmtLog = $conn->prepare(
                "INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES (?, ?, ?, NOW())"
            );
            $stmtLog->bind_param("iss", $uid, $aksiLog, $target);
            $stmtLog->execute();
            $stmtLog->close();

            $toast = ['type' => 'success', 'msg' => 'Event berhasil dihapus!'];
        }
    } catch (Throwable $e) {
        $toast = ['type' => 'error', 'msg' => 'Gagal: ' . $e->getMessage()];
    }
}

$konser_list = $conn->query("SELECT * FROM konser ORDER BY tanggal DESC");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Event - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af' } } } } }</script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- LEAFLET CSS & JS (Gratis & Tanpa API Key) -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .glow-hover { transition: all 0.3s ease; }
        .glow-hover:hover { transform: translateY(-3px); box-shadow: 0 15px 40px -15px rgba(220, 38, 38, 0.4); }
        @keyframes slideIn { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        @keyframes pulseLive { 0%,100% { opacity: 1; } 50% { opacity: 0.5; } }
        .toast-in { animation: slideIn 0.4s ease-out; }
        .modal-in { animation: fadeIn 0.25s ease-out; }
        .live-dot { animation: pulseLive 1.5s infinite; }
        .custom-scroll::-webkit-scrollbar { width: 6px; }
        .custom-scroll::-webkit-scrollbar-track { background: transparent; }
        .custom-scroll::-webkit-scrollbar-thumb { background: rgba(220, 38, 38, 0.3); border-radius: 10px; }
        .custom-scroll::-webkit-scrollbar-thumb:hover { background: rgba(220, 38, 38, 0.5); }
        @keyframes logoutScale { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        .logout-modal-in { animation: logoutScale 0.22s ease-out; }

        select.custom-select {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%239ca3af' stroke-width='2'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.75rem center;
            background-size: 0.9rem;
        }

        /* Modifikasi UI Map Leaflet agar serasi dengan Dark Mode */
        .leaflet-container { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background: #0a0a0c !important; 
            z-index: 10;
        }
        
        /* TRIK CSS FILTER UNTUK PETA OSM GRATIS JADI DARK MODE */
        .leaflet-tile {
            filter: invert(100%) hue-rotate(180deg) brightness(95%) contrast(90%);
        }

        .leaflet-control-zoom a {
            background-color: #16161a !important;
            color: #9ca3af !important;
            border-color: rgba(255,255,255,0.1) !important;
        }
        .leaflet-control-zoom a:hover {
            color: #ffffff !important;
            background-color: #2a2a35 !important;
        }
        
        /* Custom Marker (Dot Merah) */
        .custom-red-dot {
            background-color: #dc2626;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            border: 3px solid #16161a;
            box-shadow: 0 0 10px rgba(220,38,38,0.8);
            position: relative;
            z-index: 999 !important;
        }

        .pac-container {
            background-color: #16161a;
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 0.75rem;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5);
            font-family: 'Plus Jakarta Sans', sans-serif;
            margin-top: 5px;
            color: white;
            z-index: 9999 !important;
        }
    </style>
</head>

<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex overflow-x-hidden">

    <aside class="hidden lg:flex flex-col w-64 bg-[#0F0F11]/95 backdrop-blur-xl border-r border-white/5 min-h-screen fixed left-0 top-0 z-40">
        <div class="h-20 px-6 border-b border-white/5 flex items-center">
            <div class="border-l-2 border-red-500 pl-3">
                <p class="text-[9px] text-gray-500 uppercase tracking-widest">Panel</p>
                <p class="text-sm font-extrabold tracking-wider text-white">ADMIN</p>
            </div>
        </div>
        <nav class="flex-grow p-4 space-y-1.5">
            <a href="dashboard.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012-2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg> Dashboard
            </a>
            <a href="konser.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold transition bg-gradient-to-r from-red-600/20 to-red-800/10 text-red-400 rounded-xl border border-red-500/20">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4"></path></svg> Kelola Event
            </a>
            <a href="landing-page.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg> Edit Landing Page
            </a>
            <a href="users.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path></svg> Kelola Panitia
            </a>
            <a href="log.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg> Log Aktivitas
            </a>
        </nav>
        <div class="p-4 border-t border-white/5">
            <a href="#" onclick="openLogoutModal(event)" class="flex items-center justify-center gap-2 bg-red-950/20 border border-red-900/30 hover:bg-red-900/30 text-red-400 py-3 rounded-xl text-xs font-bold transition w-full">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg> Log Out
            </a>
        </div>
    </aside>

    <div class="flex flex-col flex-grow min-h-screen lg:pl-64">
        <header class="h-20 border-b border-white/5 bg-[#0F0F11]/80 backdrop-blur-xl sticky top-0 z-30 flex items-center justify-between px-6 lg:px-8">
            <div class="flex items-center gap-3 lg:hidden">
                <div class="border-l-2 border-red-500 pl-2">
                    <p class="text-[8px] text-gray-500 uppercase tracking-widest">Panel</p>
                    <p class="text-xs font-extrabold text-white">ADMIN</p>
                </div>
            </div>
            <div class="hidden lg:block">
                <h2 class="text-sm font-bold text-gray-400">Pusat Kendali Utama <span class="text-white">Administrator</span></h2>
            </div>
            <div class="flex items-center gap-2 text-[10px] text-gray-500 bg-white/5 border border-white/10 px-3 py-1.5 rounded-full">
                <span class="w-1.5 h-1.5 rounded-full bg-red-400"></span><?= $konser_list->num_rows ?> Event
            </div>
        </header>

        <main class="flex-grow p-6 lg:p-8 space-y-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-extrabold tracking-tight">Kelola Event</h1>
                    <p class="mt-1 text-xs text-brand-muted">Buat dan kelola pertunjukan yang akan ditampilkan di landing page.</p>
                </div>
                <button onclick="openModal('add')" class="inline-flex items-center gap-2 px-5 py-3 text-xs font-extrabold text-white transition shadow-lg bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 rounded-xl shadow-red-900/30 hover:-translate-y-0.5 transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg> Buat Event Baru
                </button>
            </div>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                <?php if ($konser_list->num_rows > 0): ?>
                    <?php while ($k = $konser_list->fetch_assoc()):
                        if ($k['status'] == 1) {
                            $badge_class = 'bg-red-950/80 border-red-500/30 text-red-400';
                            $badge_text = 'Coming Soon';
                        } elseif ($k['status'] == 3) {
                            $badge_class = 'bg-red-600/90 border-red-400/50 text-white';
                            $badge_text = 'LIVE';
                        } else {
                            $badge_class = 'bg-green-950/80 border-green-500/30 text-green-400';
                            $badge_text = 'Selesai';
                        }
                        ?>
                        <div class="bg-[#16161a] border border-white/5 rounded-2xl overflow-hidden flex flex-col glow-hover">
                            <div class="relative aspect-video bg-gray-950 overflow-hidden group">
                                <img src="<?= htmlspecialchars($k['poster']) ?>" class="object-cover w-full h-full transition-transform duration-500 group-hover:scale-105" onerror="this.src='https://via.placeholder.com/600x400/0a0a0b/666?text=No+Image'">
                                <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent"></div>
                                <div class="absolute top-3 right-3 <?= $badge_class ?> text-[9px] px-2.5 py-1 rounded-lg font-bold uppercase tracking-wider border backdrop-blur-sm flex items-center gap-1.5">
                                    <?php if ($k['status'] == 3): ?><span class="w-1.5 h-1.5 rounded-full bg-white live-dot"></span><?php endif; ?>
                                    <?= $badge_text ?>
                                </div>
                                <div class="absolute bottom-3 left-3"><span class="bg-red-500/90 backdrop-blur-sm text-white text-[9px] px-2.5 py-1 rounded-lg font-bold uppercase tracking-wider"><?= htmlspecialchars($k['kategori']) ?></span></div>
                            </div>
                            <div class="p-5 flex flex-col flex-grow space-y-3">
                                <h4 class="text-base font-bold text-white line-clamp-2"><?= htmlspecialchars($k['nama']) ?></h4>
                                <p class="text-xs text-brand-muted line-clamp-2 flex-grow"><?= htmlspecialchars($k['deskripsi']) ?></p>

                                <div class="space-y-1.5 pt-2">
                                    <div class="flex items-center gap-2 text-[10px] text-gray-500">
                                        <svg class="w-3.5 h-3.5 flex-shrink-0 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                        <span><?= date('d M Y', strtotime($k['tanggal'])) ?></span>
                                    </div>
                                    <div class="flex items-center gap-2 text-[10px] text-gray-500">
                                        <svg class="w-3.5 h-3.5 flex-shrink-0 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                        <span class="truncate"><?= !empty($k['lokasi']) ? htmlspecialchars($k['lokasi']) : 'Lokasi belum ditentukan' ?></span>
                                    </div>
                                </div>

                                <div class="flex items-center justify-end gap-2 pt-3 border-t border-white/5">
                                    <button onclick='openModal("edit", <?= json_encode($k, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="bg-white/5 hover:bg-white/10 border border-white/10 text-white text-[10px] font-bold px-3 py-1.5 rounded-lg transition">Edit</button>
                                    <form method="POST" onsubmit="return confirm('Yakin hapus event ini?')" class="inline">
                                        <input type="hidden" name="csrf" value="<?= csrf() ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                                        <button type="submit" class="bg-red-950/30 hover:bg-red-900/40 border border-red-900/40 text-red-400 text-[10px] font-bold px-3 py-1.5 rounded-lg transition">Hapus</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="col-span-full text-center py-16 text-sm text-brand-muted bg-[#16161a] border border-white/5 rounded-2xl">Belum ada event. Klik "Buat Event Baru" untuk memulai.</div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- MODAL EVENT -->
    <div id="eventModal" class="fixed inset-0 z-50 items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
        <div class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-3xl relative shadow-2xl shadow-red-900/20 modal-in overflow-hidden max-h-[92vh] flex flex-col">

            <div class="relative px-6 py-5 border-b border-white/5 bg-gradient-to-r from-red-950/30 via-red-950/10 to-transparent flex items-center gap-4 flex-shrink-0">
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-red-500 to-red-800 flex items-center justify-center shadow-lg shadow-red-900/50 flex-shrink-0">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4"></path></svg>
                </div>
                <div class="flex-grow">
                    <h3 id="modalTitle" class="text-sm font-extrabold tracking-wider uppercase">Tambah Event Baru</h3>
                    <p class="text-[10px] text-gray-500 mt-0.5">Lengkapi informasi pertunjukan di bawah ini</p>
                </div>
                <button onclick="closeModal()" class="text-gray-500 hover:text-white w-9 h-9 rounded-xl hover:bg-white/5 transition flex items-center justify-center flex-shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>

            <form method="POST" id="eventForm" class="flex-grow overflow-y-auto custom-scroll" onsubmit="return handleSubmit(this)">
                <input type="hidden" name="csrf" value="<?= csrf() ?>">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="formId" value="">

                <div class="p-6 space-y-6">

                    <!-- SECTION 1: INFORMASI DASAR -->
                    <div class="space-y-4">
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] font-bold text-red-400 uppercase tracking-wider">01. Informasi Dasar</span>
                            <div class="flex-grow h-px bg-gradient-to-r from-red-500/30 to-transparent"></div>
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Nama Event <span class="text-red-500">*</span></label>
                            <div class="relative group">
                                <div class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path></svg></div>
                                <input type="text" name="nama" id="formNama" required placeholder="Contoh: Pentas Teater Ronggeng" class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-4 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Kategori</label>
                                <div class="relative group">
                                    <div class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition pointer-events-none z-10">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path></svg>
                                    </div>
                                    <select name="kategori" id="formKategori" class="custom-select w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-10 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none cursor-pointer transition">
                                        <option value="teater">🎭 Teater</option>
                                        <option value="tari">💃 Tari</option>
                                        <option value="seni rupa">🎨 Seni Rupa</option>
                                        <option value="psm">🎤 PSM (Paduan Suara Mahasiswa)</option>
                                        <option value="musik">🎸 Musik / Band</option>
                                        <option value="organisasi">🏛️ Organisasi</option>
                                    </select>
                                </div>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Tanggal Acara</label>
                                <input type="date" name="tanggal" id="formTanggal" required class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition">
                            </div>
                            <div class="space-y-1.5" id="statusField" style="display:none">
                                <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Status</label>
                                <div class="relative group">
                                    <select name="status" id="formStatus" class="custom-select w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 pr-10 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none cursor-pointer transition">
                                        <option value="1">🟡 Coming Soon</option>
                                        <option value="3">🔴 Live Now</option>
                                        <option value="2">🟢 Selesai</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- LOKASI MAP (LEAFLET + OSM STANDAR 100% GRATIS) -->
                        <div class="space-y-3 pt-3 border-t border-white/5">
                            <div class="flex items-center justify-between ml-1">
                                <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider flex items-center gap-1.5">
                                    Lokasi Acara <span class="text-red-500">*</span>
                                </label>
                                <label class="text-[10px] text-gray-500 hover:text-white cursor-pointer transition flex items-center gap-1.5">
                                    <input type="checkbox" id="manualLocationToggle" onchange="toggleManualMode()" class="w-3 h-3 accent-red-500 rounded cursor-pointer"> Input Manual Saja
                                </label>
                            </div>

                            <!-- Area Pencarian & Peta Leaflet -->
                            <div id="mapUIWrapper" class="space-y-3">
                                <!-- Search Input Custom -->
                                <div class="relative group">
                                    <div class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                                    </div>
                                    <input type="text" id="mapSearchInput" placeholder="Ketik nama tempat/kota dan tekan Enter..." autocomplete="off"
                                        onkeypress="if(event.key === 'Enter') { event.preventDefault(); searchLocation(); }"
                                        class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-20 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition">
                                    <button type="button" onclick="searchLocation()" class="absolute inset-y-1.5 right-1.5 bg-white/5 hover:bg-white/10 text-gray-300 border border-white/10 text-[10px] font-bold px-3 rounded-lg transition">Cari</button>
                                    
                                    <!-- Dropdown Hasil Pencarian -->
                                    <ul id="mapSearchResults" class="absolute z-[9999] w-full mt-2 bg-[#16161a] border border-white/10 rounded-xl max-h-48 overflow-y-auto hidden shadow-2xl custom-scroll divide-y divide-white/5"></ul>
                                </div>

                                <!-- KOTAK PETA & KOORDINAT -->
                                <div class="border border-white/10 rounded-2xl bg-[#0F0F11] overflow-hidden shadow-lg shadow-black/50 flex flex-col relative z-10">
                                    <!-- Map Area -->
                                    <div class="relative w-full h-48 bg-[#0a0a0c]">
                                        <div id="leafletMapContainer" class="absolute inset-0 z-10"></div>
                                        <div id="mapOverlay" class="absolute inset-0 z-20 bg-black/40 flex flex-col items-center justify-center pointer-events-none transition-opacity duration-300">
                                            <svg class="w-6 h-6 text-white/50 mb-2 animate-bounce" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                            <p class="text-[10px] text-white/50">Cari lokasi atau klik pada peta</p>
                                        </div>
                                    </div>
                                    
                                    <!-- Baris Koordinat -->
                                    <div class="px-4 py-2.5 bg-white/5 border-t border-white/10 flex items-center justify-between">
                                        <div class="flex items-center gap-5 text-[10px] font-mono">
                                            <div class="flex items-center gap-2">
                                                <span class="text-gray-500">LAT:</span>
                                                <input type="text" name="latitude" id="formLat" class="bg-transparent border-none text-red-300 w-24 outline-none placeholder-gray-700" readonly placeholder="0.0000000">
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <span class="text-gray-500">LNG:</span>
                                                <input type="text" name="longitude" id="formLng" class="bg-transparent border-none text-red-300 w-24 outline-none placeholder-gray-700" readonly placeholder="0.0000000">
                                            </div>
                                        </div>
                                        <div class="text-[9px] text-gray-500 flex items-center gap-1.5 uppercase tracking-wider">
                                            <span class="w-1.5 h-1.5 bg-red-500 rounded-full"></span> Peta Aktif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Input Nama Tempat & Alamat (Final) -->
                            <div class="space-y-2 mt-2 relative z-0">
                                <input type="text" name="lokasi" id="formLokasi" required placeholder="Nama Tempat Utama (Contoh: Gedung Kesenian Jakarta)" class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs font-semibold focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition placeholder-gray-600">
                                <textarea name="alamat" id="formAlamat" placeholder="Alamat lengkap lokasi acara..." class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition resize-none h-16 text-gray-400"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- SECTION 1.5: INFO TIKET AWAL -->
                    <div class="space-y-4" id="ticketInfoSection">
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] font-bold text-red-400 uppercase tracking-wider">02. Info Tiket Awal</span>
                            <div class="flex-grow h-px bg-gradient-to-r from-red-500/30 to-transparent"></div>
                            <span class="text-[9px] text-gray-500 italic">Opsional</span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Jenis Tiket</label>
                                <div class="relative group">
                                    <div class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 transition pointer-events-none z-10">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"></path></svg>
                                    </div>
                                    <select name="jenis_tiket_default" id="formJenisTiket" class="custom-select w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-10 py-3 text-xs outline-none cursor-pointer">
                                        <option value="">— Pilih Jenis —</option>
                                        <option value="VIP">💎 VIP</option>
                                        <option value="Reguler">🎫 Reguler</option>
                                        <option value="Festival">🎪 Festival</option>
                                        <option value="Free Entry">🆓 Free Entry</option>
                                    </select>
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Batas Kuota</label>
                                <input type="number" name="batas_tiket" id="formBatasTiket" min="0" placeholder="Contoh: 100" class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs outline-none">
                            </div>
                        </div>
                    </div>

                    <!-- SECTION 2: MEDIA & DESKRIPSI -->
                    <div class="space-y-4">
                        <div class="flex items-center gap-2">
                            <span id="sectionNumber" class="text-[10px] font-bold text-red-400 uppercase tracking-wider">03. Media & Deskripsi</span>
                            <div class="flex-grow h-px bg-gradient-to-r from-red-500/30 to-transparent"></div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-5 gap-5">
                            <div class="md:col-span-2 space-y-3">
                                <div class="space-y-1.5">
                                    <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">URL Poster</label>
                                    <div class="relative group">
                                        <div class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg></div>
                                        <input type="text" name="poster" id="formPoster" oninput="previewPoster()" placeholder="https://..." class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-4 py-3 text-xs outline-none">
                                    </div>
                                </div>
                                <div id="posterPreview" class="hidden aspect-video rounded-xl overflow-hidden border border-white/10 bg-black/50">
                                    <img id="posterImg" src="" class="w-full h-full object-cover">
                                </div>
                                <div id="posterPlaceholder" class="aspect-video rounded-xl border border-dashed border-white/10 bg-black/20 flex flex-col items-center justify-center gap-2 text-gray-600">
                                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                    <span class="text-[10px]">Preview Poster</span>
                                </div>
                            </div>

                            <div class="md:col-span-3 space-y-1.5">
                                <div class="flex items-center justify-between ml-1">
                                    <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Deskripsi Event <span class="text-red-500">*</span></label>
                                    <span id="charCount" class="text-[10px] text-gray-600">0 / 500</span>
                                </div>
                                <textarea name="deskripsi" id="formDeskripsi" required maxlength="500" oninput="countChar()" placeholder="Tulis sinopsis, tema, atau detail..." class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs outline-none resize-none h-[248px]"></textarea>
                            </div>
                        </div>
                    </div>

                </div>
            </form>

            <div class="px-6 py-4 border-t border-white/5 bg-[#16161a] flex-shrink-0 flex items-center justify-between gap-3">
                <p class="text-[10px] text-gray-500 hidden sm:block">Field bertanda <span class="text-red-500">*</span> wajib diisi</p>
                <div class="flex gap-3 ml-auto">
                    <button type="button" onclick="closeModal()" class="bg-white/5 hover:bg-white/10 border border-white/10 text-white text-xs font-bold px-5 py-3 rounded-xl transition">Batal</button>
                    <button type="submit" form="eventForm" id="submitBtn" class="px-6 py-3 text-xs font-extrabold text-white transition bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 rounded-xl shadow-lg shadow-red-900/30 flex items-center gap-2">
                        <svg id="btnIcon" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <span id="btnText">Simpan Event</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL LOGOUT -->
    <div id="logoutModal" onclick="if(event.target===this) closeLogoutModal()" class="fixed inset-0 z-[100] items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
        <div class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-sm relative shadow-2xl shadow-red-900/30 overflow-hidden logout-modal-in">
            <div class="p-7 text-center space-y-5">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-gradient-to-br from-red-500/20 to-red-800/20 border border-red-500/30 flex items-center justify-center">
                    <svg class="w-7 h-7 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                </div>
                <div class="space-y-2">
                    <h3 class="text-lg font-extrabold tracking-tight">Keluar dari Akun?</h3>
                    <p class="text-xs text-brand-muted leading-relaxed">Anda akan keluar dari sesi saat ini dan harus login kembali untuk mengakses dashboard.</p>
                </div>
                <div class="flex gap-3 pt-1">
                    <button type="button" onclick="closeLogoutModal()" class="flex-1 bg-white/5 hover:bg-white/10 border border-white/10 text-white text-xs font-bold py-3.5 rounded-xl transition">Batal</button>
                    <a href="../logout.php" class="flex-1 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-xs font-extrabold py-3.5 rounded-xl transition shadow-lg shadow-red-900/30 flex items-center justify-center gap-2">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg> Ya, Keluar
                    </a>
                </div>
            </div>
        </div>
    </div>

    <?php if ($toast): ?>
        <div id="toast" class="toast-in fixed top-6 right-6 z-[100] max-w-sm">
            <div class="bg-[#16161a] border <?= $toast['type'] == 'success' ? 'border-emerald-500/30' : 'border-red-500/30' ?> rounded-2xl p-4 shadow-2xl flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0 <?= $toast['type'] == 'success' ? 'bg-emerald-500/10' : 'bg-red-500/10' ?>">
                    <?php if ($toast['type'] == 'success'): ?><svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <?php else: ?><svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg><?php endif; ?>
                </div>
                <div class="flex-grow pt-0.5">
                    <p class="text-[10px] font-bold uppercase tracking-wider <?= $toast['type'] == 'success' ? 'text-emerald-400' : 'text-red-400' ?>"><?= $toast['type'] == 'success' ? 'Berhasil' : 'Gagal' ?></p>
                    <p class="text-xs text-white mt-0.5"><?= htmlspecialchars($toast['msg']) ?></p>
                </div>
                <button onclick="document.getElementById('toast').remove()" class="text-gray-500 hover:text-white">&times;</button>
            </div>
        </div>
    <?php endif; ?>

    <script>
        // --- LOGIKA LEAFLET + NOMINATIM API (GRATIS) ---
        let map = null;
        let mapMarker = null;

        function initLeafletMap() {
            if (!map) {
                map = L.map('leafletMapContainer', { zoomControl: true }).setView([-2.548926, 118.0148634], 5);
                
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '© OpenStreetMap contributors'
                }).addTo(map);

                map.on('click', function(e) {
                    setMapLocation(e.latlng.lat, e.latlng.lng);
                    reverseGeocode(e.latlng.lat, e.latlng.lng);
                });
            }
        }

        function setMapLocation(lat, lng, title = '') {
            if (!map) initLeafletMap();
            
            document.getElementById('mapOverlay').classList.add('opacity-0');

            if (mapMarker) map.removeLayer(mapMarker);
            
            const customIcon = L.divIcon({
                className: 'custom-div-icon',
                html: "<div class='custom-red-dot'></div>",
                iconSize: [16, 16],
                iconAnchor: [8, 8]
            });

            if (lat && lng) {
                mapMarker = L.marker([lat, lng], {icon: customIcon}).addTo(map);
                map.setView([lat, lng], 15);
                
                document.getElementById('formLat').value = lat;
                document.getElementById('formLng').value = lng;
            }
        }

        function searchLocation() {
            const query = document.getElementById('mapSearchInput').value;
            const resList = document.getElementById('mapSearchResults');
            if(!query) return;

            resList.innerHTML = '<li class="px-4 py-3 text-xs text-gray-400">Mencari lokasi...</li>';
            resList.classList.remove('hidden');

            fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(query)}&countrycodes=id`)
                .then(res => res.json())
                .then(data => {
                    resList.innerHTML = '';
                    if(data.length === 0) {
                        resList.innerHTML = '<li class="px-4 py-3 text-xs text-gray-500">Lokasi tidak ditemukan.</li>';
                    } else {
                        data.forEach(item => {
                            const li = document.createElement('li');
                            li.className = 'px-4 py-3 text-xs hover:bg-white/5 cursor-pointer transition';
                            
                            const title = item.name || item.display_name.split(',')[0];
                            li.innerHTML = `
                                <div class="font-bold text-white mb-0.5">${title}</div>
                                <div class="text-[10px] text-gray-500 truncate">${item.display_name}</div>
                            `;
                            
                            li.onclick = () => {
                                document.getElementById('formLokasi').value = title;
                                document.getElementById('formAlamat').value = item.display_name;
                                document.getElementById('mapSearchInput').value = title;
                                
                                setMapLocation(item.lat, item.lon, title);
                                resList.classList.add('hidden');
                            };
                            resList.appendChild(li);
                        });
                    }
                }).catch(() => {
                    resList.innerHTML = '<li class="px-4 py-3 text-xs text-red-500">Kesalahan jaringan.</li>';
                });
        }

        function reverseGeocode(lat, lng) {
            fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}`)
                .then(res => res.json())
                .then(data => {
                    if (data && data.display_name) {
                        document.getElementById('formAlamat').value = data.display_name;
                        if (!document.getElementById('formLokasi').value) {
                             document.getElementById('formLokasi').value = data.name || 'Lokasi Terpilih';
                        }
                    }
                });
        }

        document.addEventListener('click', function(e) {
            const searchContainer = document.getElementById('mapUIWrapper');
            if (searchContainer && !searchContainer.contains(e.target)) {
                const results = document.getElementById('mapSearchResults');
                if(results) results.classList.add('hidden');
            }
        });

        function toggleManualMode() {
            const isManual = document.getElementById('manualLocationToggle').checked;
            const mapUIWrapper = document.getElementById('mapUIWrapper');
            
            if (isManual) {
                mapUIWrapper.classList.add('hidden');
                document.getElementById('formLokasi').value = '';
                document.getElementById('formAlamat').value = '';
                document.getElementById('formLat').value = '';
                document.getElementById('formLng').value = '';
            } else {
                mapUIWrapper.classList.remove('hidden');
                setTimeout(() => { if(map) map.invalidateSize(); }, 250);
            }
        }

        // --- LOGIKA MODAL FORM ---
        function openModal(mode, data = null) {
            const modal = document.getElementById('eventModal');
            document.getElementById('modalTitle').textContent = mode === 'add' ? 'Tambah Event Baru' : 'Edit Event';
            document.getElementById('formAction').value = mode;
            document.getElementById('statusField').style.display = mode === 'edit' ? 'block' : 'none';
            document.getElementById('ticketInfoSection').style.display = mode === 'add' ? 'block' : 'none';
            document.getElementById('sectionNumber').textContent = mode === 'add' ? '03. Media & Deskripsi' : '02. Media & Deskripsi';
            document.getElementById('posterPreview').classList.add('hidden');
            document.getElementById('posterPlaceholder').classList.remove('hidden');
            
            document.getElementById('mapSearchInput').value = '';
            document.getElementById('mapOverlay').classList.remove('opacity-0');

            if (mode === 'edit' && data) {
                document.getElementById('formId').value = data.id;
                document.getElementById('formNama').value = data.nama;
                document.getElementById('formKategori').value = data.kategori;
                document.getElementById('formTanggal').value = data.tanggal;
                document.getElementById('formDeskripsi').value = data.deskripsi;
                document.getElementById('formStatus').value = data.status;
                document.getElementById('formPoster').value = data.poster || '';
                
                document.getElementById('formLokasi').value = data.lokasi || '';
                document.getElementById('formAlamat').value = data.alamat || '';
                document.getElementById('formLat').value = data.latitude || '';
                document.getElementById('formLng').value = data.longitude || '';

                if(data.latitude && data.longitude) {
                    document.getElementById('manualLocationToggle').checked = false;
                    toggleManualMode();
                    
                    setTimeout(() => { 
                        initLeafletMap();
                        map.invalidateSize();
                        setMapLocation(data.latitude, data.longitude, data.lokasi); 
                    }, 300);
                } else {
                    document.getElementById('manualLocationToggle').checked = true;
                    toggleManualMode();
                }

                if (data.poster) previewPoster();
                countChar();
            } else {
                document.querySelector('#eventForm').reset();
                document.getElementById('posterPreview').classList.add('hidden');
                document.getElementById('posterPlaceholder').classList.remove('hidden');
                document.getElementById('charCount').textContent = '0 / 500';
                
                document.getElementById('manualLocationToggle').checked = false;
                toggleManualMode();
                
                setTimeout(() => {
                    initLeafletMap();
                    if(map) {
                        map.invalidateSize();
                        map.setView([-2.548926, 118.0148634], 5);
                        if(mapMarker) map.removeLayer(mapMarker);
                    }
                }, 300);
            }
            
            modal.classList.remove('hidden'); 
            modal.classList.add('flex');
        }

        function closeModal() { document.getElementById('eventModal').classList.add('hidden'); document.getElementById('eventModal').classList.remove('flex'); }

        function previewPoster() {
            const url = document.getElementById('formPoster').value;
            const img = document.getElementById('posterImg');
            if (url && url.startsWith('http')) {
                img.src = url;
                document.getElementById('posterPreview').classList.remove('hidden');
                document.getElementById('posterPlaceholder').classList.add('hidden');
            } else {
                document.getElementById('posterPreview').classList.add('hidden');
                document.getElementById('posterPlaceholder').classList.remove('hidden');
            }
        }

        function countChar() {
            const len = document.getElementById('formDeskripsi').value.length;
            document.getElementById('charCount').textContent = len + ' / 500';
            document.getElementById('charCount').className = 'text-[10px] ' + (len > 450 ? 'text-red-500' : 'text-gray-600');
        }

        function handleSubmit(form) {
            document.getElementById('submitBtn').disabled = true;
            document.getElementById('btnText').textContent = 'Menyimpan...';
            return true;
        }

        // MODAL LOGOUT
        function openLogoutModal(e) {
            if (e) e.preventDefault();
            const m = document.getElementById('logoutModal');
            m.classList.remove('hidden');
            m.classList.add('flex');
        }
        function closeLogoutModal() {
            const m = document.getElementById('logoutModal');
            m.classList.add('hidden');
            m.classList.remove('flex');
        }
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLogoutModal(); });

        setTimeout(() => { const t = document.getElementById('toast'); if (t) t.remove(); }, 4000);
    </script>
</body>
</html>