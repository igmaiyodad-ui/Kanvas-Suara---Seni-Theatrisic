<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 2) {
    header("Location: ../login.php");
    exit;
}
$host = "localhost";
$username = "root";
$password = "";
$database = "tiketing_konser";
$conn = new mysqli($host, $username, $password, $database);
if ($conn->connect_error) die("Koneksi gagal: " . $conn->connect_error);

$uid = $_SESSION['user_id'];
$toast = null;

// Daftar opsi jenis tiket (edit array ini untuk menambah/mengurangi pilihan dropdown)
$jenis_tiket_opsi = ['VIP', 'Reguler', 'Presale', 'Early Bird', 'Festival', 'Gratis'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'] ?? '';
    if ($action == 'add_ticket') {
        $konser_id   = (int)$_POST['konser_id'];
        $nama_jenis  = $_POST['nama_jenis'] ?? '';
        $harga       = (float)$_POST['harga'];
        $kuota       = (int)$_POST['kuota'];

        if (!in_array($nama_jenis, $jenis_tiket_opsi, true)) {
            $toast = ['type' => 'error', 'msg' => 'Jenis tiket tidak valid!'];
        } else {
            $nama_jenis = $conn->real_escape_string($nama_jenis);
            $sql = "INSERT INTO jenis_tiket (konser_id, nama_jenis, harga, kuota, tersisa) VALUES ($konser_id, '$nama_jenis', $harga, $kuota, $kuota)";
            if ($conn->query($sql)) {
                $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Menambah jenis tiket', '$nama_jenis', NOW())");
                $toast = ['type' => 'success', 'msg' => "Jenis tiket '$nama_jenis' berhasil ditambahkan!"];
            } else {
                $toast = ['type' => 'error', 'msg' => 'Gagal: ' . $conn->error];
            }
        }
    } elseif ($action == 'edit_ticket') {
        $id          = (int)$_POST['id'];
        $nama_jenis  = $_POST['nama_jenis'] ?? '';
        $harga       = (float)$_POST['harga'];
        $kuota       = (int)$_POST['kuota'];

        if (!in_array($nama_jenis, $jenis_tiket_opsi, true)) {
            $toast = ['type' => 'error', 'msg' => 'Jenis tiket tidak valid!'];
        } else {
            $nama_jenis = $conn->real_escape_string($nama_jenis);
            $old = $conn->query("SELECT kuota, tersisa FROM jenis_tiket WHERE id=$id")->fetch_assoc();
            $terjual = ($old['kuota'] ?? 0) - ($old['tersisa'] ?? 0);
            $tersisa_baru = max(0, $kuota - $terjual);
            $conn->query("UPDATE jenis_tiket SET nama_jenis='$nama_jenis', harga=$harga, kuota=$kuota, tersisa=$tersisa_baru WHERE id=$id");
            $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Mengedit jenis tiket', '$nama_jenis', NOW())");
            $toast = ['type' => 'success', 'msg' => 'Jenis tiket berhasil diperbarui!'];
        }
    } elseif ($action == 'delete_ticket') {
        $id = (int)$_POST['id'];
        $cek = $conn->query("SELECT nama_jenis FROM jenis_tiket WHERE id=$id")->fetch_assoc();
        if ($cek) {
            $conn->query("DELETE FROM jenis_tiket WHERE id=$id");
            $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Menghapus jenis tiket', '{$cek['nama_jenis']}', NOW())");
            $toast = ['type' => 'success', 'msg' => "Jenis tiket '{$cek['nama_jenis']}' berhasil dihapus!"];
        }
    } elseif ($action == 'update_status') {
        $konser_id = (int)$_POST['konser_id'];
        $status    = (int)$_POST['status'];
        $conn->query("UPDATE konser SET status=$status WHERE id=$konser_id");
        $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Mengubah status event', 'ID: $konser_id', NOW())");
        $toast = ['type' => 'success', 'msg' => 'Status event berhasil diperbarui!'];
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
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }

        .event-card {
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .event-card:hover {
            border-color: rgba(220, 38, 38, 0.25);
            box-shadow: 0 25px 60px -20px rgba(220, 38, 38, 0.25);
        }

        .ticket-card {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        .ticket-card::before {
            content: '';
            position: absolute;
            left: 0; top: 0; bottom: 0;
            width: 3px;
            background: linear-gradient(180deg, #dc2626, #7f1d1d);
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        .ticket-card:hover::before {
            opacity: 1;
        }
        .ticket-card:hover {
            border-color: rgba(220, 38, 38, 0.2);
            transform: translateY(-2px);
            box-shadow: 0 12px 30px -15px rgba(220, 38, 38, 0.3);
        }

        @keyframes slideIn { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        @keyframes logoutScale { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        @keyframes shimmer {
            0% { background-position: -1000px 0; }
            100% { background-position: 1000px 0; }
        }
        .toast-in { animation: slideIn 0.4s ease-out; }
        .modal-in { animation: fadeIn 0.25s ease-out; }
        .logout-modal-in { animation: logoutScale 0.22s ease-out; }

        .custom-scroll::-webkit-scrollbar { width: 6px; }
        .custom-scroll::-webkit-scrollbar-track { background: transparent; }
        .custom-scroll::-webkit-scrollbar-thumb { background: rgba(220,38,38,0.3); border-radius: 10px; }
        .custom-scroll::-webkit-scrollbar-thumb:hover { background: rgba(220,38,38,0.5); }

        /* Custom select arrow */
        select.status-select {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%23f87171' stroke-width='2.5'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.75rem center;
            background-size: 0.9rem;
            padding-right: 2.25rem;
        }
        select.status-select option { background: #16161a; color: #fff; }

        /* Progress bar animated shimmer */
        .progress-bar {
            position: relative;
            overflow: hidden;
        }
        .progress-bar::after {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.15), transparent);
            animation: shimmer 2.5s infinite;
        }
        .progress-bar.full::after { display: none; }

        /* Stats pill */
        .stat-pill {
            background: rgba(15, 15, 17, 0.6);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255,255,255,0.06);
            transition: all 0.25s ease;
        }
        .stat-pill:hover {
            border-color: rgba(220, 38, 38, 0.3);
            background: rgba(15, 15, 17, 0.85);
        }
    </style>
</head>

<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex overflow-x-hidden">

    <!-- SIDEBAR -->
    <aside class="hidden lg:flex flex-col w-64 bg-[#0F0F11]/95 backdrop-blur-xl border-r border-white/5 min-h-screen fixed left-0 top-0 z-40">
        <div class="h-20 px-6 border-b border-white/5 flex items-center">
            <div class="border-l-2 border-red-500 pl-3">
                <p class="text-[9px] text-gray-500 uppercase tracking-widest">Panel</p>
                <p class="text-sm font-extrabold tracking-wider text-white">PANITIA</p>
            </div>
        </div>
        <nav class="flex-grow p-4 space-y-1.5">
            <a href="dashboard.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                Dashboard
            </a>
            <a href="konser.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold transition bg-gradient-to-r from-red-600/20 to-red-800/10 text-red-400 rounded-xl border border-red-500/20">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4"></path></svg>
                Edit Event
            </a>
            <a href="pembayaran.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                Transaksi
            </a>
            <a href="tiket.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                Scan Tiket
            </a>
        </nav>
        <div class="p-4 border-t border-white/5">
            <a href="#" onclick="openLogoutModal(event)" class="flex items-center justify-center gap-2 bg-red-950/20 border border-red-900/30 hover:bg-red-900/30 text-red-400 py-3 rounded-xl text-xs font-bold transition w-full">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                Log Out
            </a>
        </div>
    </aside>

    <div class="flex flex-col flex-grow min-h-screen lg:pl-64">

        <!-- HEADER -->
        <header class="h-20 border-b border-white/5 bg-[#0F0F11]/80 backdrop-blur-xl sticky top-0 z-30 flex items-center justify-between px-6 lg:px-8">
            <div class="flex items-center gap-3 lg:hidden">
                <div class="border-l-2 border-red-500 pl-2">
                    <p class="text-[8px] text-gray-500 uppercase tracking-widest">Panel</p>
                    <p class="text-xs font-extrabold text-white">PANITIA</p>
                </div>
            </div>
            <div class="hidden lg:block">
                <h2 class="text-sm font-bold text-gray-400">Pusat Kendali Operasional <span class="text-white"><?= htmlspecialchars($_SESSION['nama']) ?></span></h2>
            </div>
            <div class="flex items-center gap-2 text-[10px] text-gray-500 bg-white/5 border border-white/10 px-3 py-1.5 rounded-full">
                <span class="w-1.5 h-1.5 rounded-full bg-red-400 animate-pulse"></span>
                <?= $konser_list->num_rows ?> Event Aktif
            </div>
        </header>

        <main class="flex-grow p-6 lg:p-8 space-y-8 max-w-7xl w-full mx-auto">

            <!-- PAGE HEADING -->
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="w-2 h-2 rounded-full bg-red-500 animate-ping"></span>
                        <span class="text-[10px] tracking-widest text-red-400 font-bold uppercase">Manajemen Event</span>
                    </div>
                    <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight">Kelola Event & Tiket</h1>
                    <p class="mt-1 text-xs text-brand-muted">Kelola jenis tiket, kuota, dan harga untuk setiap event yang tersedia.</p>
                </div>
            </div>

            <?php if ($konser_list->num_rows > 0): ?>
                <?php $event_idx = 0; ?>
                <?php while ($k = $konser_list->fetch_assoc()): $event_idx++; ?>
                    <?php
                    $kid = (int)$k['id'];
                    $q_tiket = $conn->query("SELECT * FROM jenis_tiket WHERE konser_id = $kid ORDER BY harga DESC");
                    $tiket_arr = [];
                    $total_kuota = 0;
                    $total_terjual = 0;
                    while ($t = $q_tiket->fetch_assoc()) {
                        $tiket_arr[] = $t;
                        $total_kuota += (int)$t['kuota'];
                        $total_terjual += (int)($t['kuota'] - $t['tersisa']);
                    }
                    $persen_total = $total_kuota > 0 ? round(($total_terjual / $total_kuota) * 100) : 0;
                    ?>

                    <div class="event-card bg-[#16161a] border border-white/5 rounded-3xl overflow-hidden">

                        <!-- EVENT HEADER -->
                        <div class="relative">
                            <!-- Background poster blur -->
                            <div class="absolute inset-0 overflow-hidden opacity-20">
                                <img src="<?= htmlspecialchars($k['poster'] ?: '') ?>" class="w-full h-full object-cover blur-2xl scale-110" onerror="this.style.display='none'">
                                <div class="absolute inset-0 bg-gradient-to-b from-transparent via-[#16161a]/60 to-[#16161a]"></div>
                            </div>

                            <div class="relative p-6 lg:p-7 flex flex-col md:flex-row gap-6">
                                <!-- Poster -->
                                <div class="relative w-full md:w-52 h-40 md:h-40 shrink-0 rounded-2xl overflow-hidden bg-gray-950 shadow-2xl ring-1 ring-white/10">
                                    <img src="<?= htmlspecialchars($k['poster'] ?: 'https://via.placeholder.com/600x400/0a0a0b/666?text=No+Image') ?>"
                                         class="object-cover w-full h-full transition duration-700 hover:scale-105"
                                         onerror="this.src='https://via.placeholder.com/600x400/0a0a0b/666?text=No+Image'">
                                    <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>

                                    <!-- Nomor urut -->
                                    <div class="absolute top-3 left-3 w-8 h-8 rounded-lg bg-black/60 backdrop-blur-sm border border-white/10 flex items-center justify-center">
                                        <span class="text-[10px] font-extrabold text-white">#<?= $event_idx ?></span>
                                    </div>
                                </div>

                                <!-- Info -->
                                <div class="flex-grow min-w-0 space-y-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex items-center gap-1 bg-red-500 text-white text-[9px] px-2.5 py-1 rounded-md font-extrabold uppercase tracking-widest shadow-lg shadow-red-900/30">
                                            <span class="w-1 h-1 rounded-full bg-white"></span>
                                            <?= htmlspecialchars($k['kategori']) ?>
                                        </span>
                                        <?php if ($k['status'] == 1): ?>
                                            <span class="inline-flex items-center gap-1 bg-amber-500/10 text-amber-400 border border-amber-500/25 text-[9px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span>
                                                Coming Soon
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1 bg-green-500/10 text-green-400 border border-green-500/25 text-[9px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">
                                                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                                                Selesai
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <h3 class="text-lg md:text-xl font-extrabold tracking-tight leading-tight">
                                        <?= htmlspecialchars($k['nama']) ?>
                                    </h3>

                                    <p class="text-[11px] text-gray-500 line-clamp-2 leading-relaxed">
                                        <?= htmlspecialchars($k['deskripsi']) ?>
                                    </p>

                                    <!-- Meta info -->
                                    <div class="flex flex-wrap gap-x-5 gap-y-2 pt-1">
                                        <div class="flex items-center gap-1.5 text-[10px] text-gray-400">
                                            <svg class="w-3.5 h-3.5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                            <span class="font-semibold"><?= date('d M Y', strtotime($k['tanggal'])) ?></span>
                                        </div>
                                        <div class="flex items-center gap-1.5 text-[10px] text-gray-400">
                                            <svg class="w-3.5 h-3.5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                            <span class="font-semibold truncate"><?= htmlspecialchars($k['lokasi'] ?: 'Belum ditentukan') ?></span>
                                        </div>
                                    </div>
                                </div>

                                <!-- STATUS DROPDOWN -->
                                <div class="shrink-0 w-full md:w-48">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="konser_id" value="<?= $k['id'] ?>">
                                        <label class="block mb-1.5 text-[9px] font-bold text-gray-500 uppercase tracking-widest">Status Penjualan</label>
                                        <select name="status" onchange="this.form.submit()"
                                            class="status-select w-full bg-[#0F0F11] border border-white/10 hover:border-red-500/40 rounded-xl pl-4 py-2.5 text-[11px] font-bold focus:border-red-500 focus:ring-1 focus:ring-red-500/20 outline-none cursor-pointer transition">
                                            <option value="1" <?= $k['status'] == 1 ? 'selected' : '' ?>>Coming Soon</option>
                                            <option value="2" <?= $k['status'] == 2 ? 'selected' : '' ?>>Selesai</option>
                                        </select>
                                    </form>
                                </div>
                            </div>

                            <!-- STAT PILLS BAR -->
                            <?php if (count($tiket_arr) > 0): ?>
                                <div class="relative px-6 lg:px-7 pb-6 flex flex-wrap gap-2.5">
                                    <div class="stat-pill flex items-center gap-2.5 px-3.5 py-2 rounded-xl">
                                        <div class="w-7 h-7 rounded-lg bg-red-500/15 flex items-center justify-center">
                                            <svg class="w-3.5 h-3.5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"></path></svg>
                                        </div>
                                        <div>
                                            <p class="text-[9px] text-gray-500 font-bold uppercase tracking-wider">Jenis Tiket</p>
                                            <p class="text-xs font-extrabold"><?= count($tiket_arr) ?> Varian</p>
                                        </div>
                                    </div>

                                    <div class="stat-pill flex items-center gap-2.5 px-3.5 py-2 rounded-xl">
                                        <div class="w-7 h-7 rounded-lg bg-emerald-500/15 flex items-center justify-center">
                                            <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                        </div>
                                        <div>
                                            <p class="text-[9px] text-gray-500 font-bold uppercase tracking-wider">Terjual</p>
                                            <p class="text-xs font-extrabold text-emerald-400"><?= number_format($total_terjual) ?></p>
                                        </div>
                                    </div>

                                    <div class="stat-pill flex items-center gap-2.5 px-3.5 py-2 rounded-xl">
                                        <div class="w-7 h-7 rounded-lg bg-amber-500/15 flex items-center justify-center">
                                            <svg class="w-3.5 h-3.5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                        </div>
                                        <div>
                                            <p class="text-[9px] text-gray-500 font-bold uppercase tracking-wider">Sisa Kuota</p>
                                            <p class="text-xs font-extrabold text-amber-400"><?= number_format($total_kuota - $total_terjual) ?></p>
                                        </div>
                                    </div>

                                    <div class="stat-pill flex items-center gap-2.5 px-3.5 py-2 rounded-xl">
                                        <div class="w-7 h-7 rounded-lg bg-blue-500/15 flex items-center justify-center">
                                            <svg class="w-3.5 h-3.5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                                        </div>
                                        <div>
                                            <p class="text-[9px] text-gray-500 font-bold uppercase tracking-wider">Progress</p>
                                            <p class="text-xs font-extrabold text-blue-400"><?= $persen_total ?>%</p>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- DIVIDER -->
                        <div class="h-px bg-gradient-to-r from-transparent via-white/10 to-transparent"></div>

                        <!-- TIKET LIST SECTION -->
                        <div class="p-6 lg:p-7">

                            <!-- Section header -->
                            <div class="flex items-center justify-between mb-5 flex-wrap gap-3">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-red-500/20 to-red-800/10 border border-red-500/25 flex items-center justify-center">
                                        <svg class="w-5 h-5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"></path></svg>
                                    </div>
                                    <div>
                                        <h4 class="text-sm font-extrabold tracking-tight">Jenis Tiket</h4>
                                        <p class="text-[10px] text-gray-500 mt-0.5"><?= count($tiket_arr) ?> jenis tiket terdaftar</p>
                                    </div>
                                </div>

                                <!-- TOMBOL TAMBAH TIKET -->
                                <button onclick='openTicketModal(<?= $kid ?>)'
                                    class="group inline-flex items-center gap-2 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-[11px] font-extrabold px-4 py-2.5 rounded-xl transition-all duration-300 shadow-lg shadow-red-900/30 hover:shadow-red-900/50 hover:-translate-y-0.5 transform">
                                    <svg class="w-3.5 h-3.5 transition-transform group-hover:rotate-90 duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path></svg>
                                    Tambah Tiket
                                </button>
                            </div>

                            <?php if (count($tiket_arr) > 0): ?>
                                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                                    <?php foreach ($tiket_arr as $t):
                                        $terjual_t = (int)($t['kuota'] - $t['tersisa']);
                                        $persen_t = $t['kuota'] > 0 ? round(($terjual_t / $t['kuota']) * 100) : 0;
                                        $is_penuh = $persen_t >= 100;
                                    ?>
                                        <div class="ticket-card bg-[#0F0F11] rounded-2xl border border-white/5 p-4">

                                            <!-- Header -->
                                            <div class="flex items-start justify-between gap-3 mb-3">
                                                <div class="flex items-start gap-3 min-w-0 flex-grow">
                                                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-red-500/15 to-red-800/5 border border-red-500/25 flex items-center justify-center shrink-0">
                                                        <svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"></path></svg>
                                                    </div>
                                                    <div class="min-w-0 flex-grow">
                                                        <p class="text-sm font-extrabold truncate leading-tight"><?= htmlspecialchars($t['nama_jenis']) ?></p>
                                                    </div>
                                                </div>

                                                <!-- Status badge -->
                                                <?php if ($is_penuh): ?>
                                                    <span class="shrink-0 inline-flex items-center gap-1 bg-red-500/10 text-red-400 border border-red-500/25 text-[9px] font-bold px-2 py-1 rounded-md uppercase tracking-wider">
                                                        Sold Out
                                                    </span>
                                                <?php elseif ($persen_t >= 75): ?>
                                                    <span class="shrink-0 inline-flex items-center gap-1 bg-amber-500/10 text-amber-400 border border-amber-500/25 text-[9px] font-bold px-2 py-1 rounded-md uppercase tracking-wider">
                                                        Terbatas
                                                    </span>
                                                <?php endif; ?>
                                            </div>

                                            <!-- Harga -->
                                            <div class="mb-3">
                                                <p class="text-[9px] text-gray-500 font-bold uppercase tracking-wider mb-0.5">Harga</p>
                                                <p class="text-lg font-black text-white">
                                                    <?= $t['harga'] > 0 ? 'Rp ' . number_format($t['harga'], 0, ',', '.') : 'Gratis' ?>
                                                </p>
                                            </div>

                                            <!-- Progress -->
                                            <div class="mb-3">
                                                <div class="flex items-center justify-between mb-1.5">
                                                    <span class="text-[10px] text-gray-500 font-bold">
                                                        <span class="text-white"><?= $terjual_t ?></span> / <?= $t['kuota'] ?> tiket
                                                    </span>
                                                    <span class="text-[10px] font-extrabold <?= $is_penuh ? 'text-red-400' : ($persen_t >= 75 ? 'text-amber-400' : 'text-emerald-400') ?>"><?= $persen_t ?>%</span>
                                                </div>
                                                <div class="w-full bg-gray-800/80 rounded-full h-1.5 overflow-hidden">
                                                    <div class="progress-bar h-1.5 rounded-full bg-gradient-to-r from-red-500 via-red-600 to-red-800 <?= $is_penuh ? 'full' : '' ?> transition-all duration-700"
                                                         style="width:<?= $persen_t ?>%"></div>
                                                </div>
                                            </div>

                                            <!-- Actions -->
                                            <div class="flex items-center gap-2 pt-3 border-t border-white/5">
                                                <button onclick='editTicket(<?= json_encode($t) ?>)'
                                                    class="flex-1 inline-flex items-center justify-center gap-1.5 bg-white/5 hover:bg-white/10 border border-white/10 hover:border-white/20 text-white text-[10px] font-bold py-2.5 rounded-lg transition-all duration-200">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                                    Edit
                                                </button>
                                                <form method="POST" onsubmit="return confirm('Hapus jenis tiket ini?')" class="flex-1">
                                                    <input type="hidden" name="action" value="delete_ticket">
                                                    <input type="hidden" name="id" value="<?= $t['id'] ?>">
                                                    <button type="submit"
                                                        class="w-full inline-flex items-center justify-center gap-1.5 bg-red-950/30 hover:bg-red-900/50 border border-red-900/40 hover:border-red-700/60 text-red-400 text-[10px] font-bold py-2.5 rounded-lg transition-all duration-200">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                        Hapus
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <!-- EMPTY STATE -->
                                <div class="p-10 md:p-12 text-center bg-gradient-to-b from-black/20 to-transparent border border-dashed border-white/10 rounded-2xl">
                                    <div class="w-16 h-16 mx-auto mb-4 rounded-2xl bg-gradient-to-br from-red-500/10 to-red-800/5 border border-red-500/20 flex items-center justify-center">
                                        <svg class="w-7 h-7 text-red-400/60" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"></path></svg>
                                    </div>
                                    <h5 class="text-sm font-bold text-white mb-1">Belum Ada Jenis Tiket</h5>
                                    <p class="text-[11px] text-gray-500 mb-5 max-w-xs mx-auto">Tambahkan jenis tiket untuk memulai penjualan pada event ini.</p>
                                    <button onclick='openTicketModal(<?= $kid ?>)'
                                        class="inline-flex items-center gap-2 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-[11px] font-extrabold px-5 py-2.5 rounded-xl transition shadow-lg shadow-red-900/30 hover:-translate-y-0.5 transform">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path></svg>
                                        Tambah Jenis Tiket
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="text-center py-20 bg-[#16161a] border border-dashed border-white/10 rounded-3xl">
                    <div class="w-16 h-16 mx-auto mb-4 rounded-2xl bg-white/5 flex items-center justify-center">
                        <svg class="w-7 h-7 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4"></path></svg>
                    </div>
                    <h3 class="text-sm font-bold text-white mb-1">Belum Ada Event</h3>
                    <p class="text-[11px] text-gray-500">Admin belum membuat event apapun saat ini.</p>
                </div>
            <?php endif; ?>
        </main>

        <footer class="border-t border-white/5 bg-[#0F0F11] py-6 text-center text-[10px] text-brand-muted mt-auto">
            <p>&copy; <?= date('Y') ?> KANVASSUARA Panitia. Hak Cipta Dilindungi.</p>
        </footer>
    </div>

    <!-- MODAL TIKET -->
    <div id="ticketModal" class="fixed inset-0 z-[200] hidden items-center justify-center p-4 bg-black/80 backdrop-blur-md">
        <div class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-md relative shadow-2xl shadow-red-900/20 modal-in overflow-hidden max-h-[90vh] flex flex-col">

            <!-- Modal Header -->
            <div class="px-6 py-5 border-b border-white/5 bg-gradient-to-r from-red-950/30 via-red-950/10 to-transparent flex items-center gap-4 shrink-0">
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-red-500 to-red-800 flex items-center justify-center shadow-lg shadow-red-900/50 shrink-0">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"></path></svg>
                </div>
                <div class="flex-grow">
                    <h3 id="ticketModalTitle" class="text-sm font-extrabold uppercase tracking-wider">Tambah Jenis Tiket</h3>
                    <p class="text-[10px] text-gray-500 mt-0.5">Lengkapi informasi jenis tiket di bawah ini</p>
                </div>
                <button onclick="closeTicketModal()" class="text-gray-500 hover:text-white w-9 h-9 rounded-xl hover:bg-white/5 transition flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>

            <!-- Modal Body -->
            <form method="POST" class="flex-grow overflow-y-auto custom-scroll">
                <input type="hidden" name="action" id="ticketAction" value="add_ticket">
                <input type="hidden" name="id" id="ticketId" value="">
                <input type="hidden" name="konser_id" id="ticketKonserId" value="">

                <div class="p-6 space-y-5">
                    <!-- DROPDOWN JENIS TIKET -->
                    <div class="space-y-1.5">
                        <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Jenis Tiket <span class="text-red-500">*</span></label>
                        <div class="relative group">
                            <div class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition pointer-events-none">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path></svg>
                            </div>
                            <select name="nama_jenis" id="ticketNama" required
                                class="status-select w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition cursor-pointer">
                                <option value="" disabled selected>Pilih jenis tiket</option>
                                <?php foreach ($jenis_tiket_opsi as $opsi): ?>
                                    <option value="<?= htmlspecialchars($opsi) ?>"><?= htmlspecialchars($opsi) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Harga (Rp) <span class="text-red-500">*</span></label>
                            <div class="relative group">
                                <div class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                </div>
                                <input type="number" name="harga" id="ticketHarga" required min="0" step="1000" placeholder="150000"
                                    class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-4 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition">
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Kuota <span class="text-red-500">*</span></label>
                            <div class="relative group">
                                <div class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                </div>
                                <input type="number" name="kuota" id="ticketKuota" required min="1" placeholder="100"
                                    class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-4 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-4 border-t border-white/5 bg-[#16161a] flex gap-3 shrink-0">
                    <button type="button" onclick="closeTicketModal()"
                        class="flex-1 bg-white/5 hover:bg-white/10 border border-white/10 text-white text-xs font-bold py-3.5 rounded-xl transition">Batal</button>
                    <button type="submit"
                        class="flex-1 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-xs font-extrabold py-3.5 rounded-xl transition shadow-lg shadow-red-900/30">
                        Simpan Jenis Tiket
                    </button>
                </div>
            </form>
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
                    <a href="../logout.php" class="flex-1 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-xs font-extrabold py-3.5 rounded-xl transition shadow-lg shadow-red-900/30 flex items-center justify-center gap-2">Ya, Keluar</a>
                </div>
            </div>
        </div>
    </div>

    <!-- TOAST -->
    <?php if ($toast): ?>
        <div id="toast" class="toast-in fixed top-6 right-6 z-[100] max-w-sm">
            <div class="bg-[#16161a] border <?= $toast['type'] == 'success' ? 'border-emerald-500/30' : 'border-red-500/30' ?> rounded-2xl p-4 shadow-2xl flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0 <?= $toast['type'] == 'success' ? 'bg-emerald-500/10' : 'bg-red-500/10' ?>">
                    <svg class="w-4 h-4 <?= $toast['type'] == 'success' ? 'text-emerald-400' : 'text-red-400' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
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
        function openTicketModal(konserId) {
            document.getElementById('ticketModalTitle').textContent = 'Tambah Jenis Tiket';
            document.getElementById('ticketAction').value = 'add_ticket';
            document.getElementById('ticketId').value = '';
            document.getElementById('ticketKonserId').value = konserId;
            document.getElementById('ticketNama').value = '';
            document.getElementById('ticketHarga').value = '';
            document.getElementById('ticketKuota').value = '';
            document.getElementById('ticketModal').classList.remove('hidden');
            document.getElementById('ticketModal').classList.add('flex');
        }
        function editTicket(t) {
            document.getElementById('ticketModalTitle').textContent = 'Edit Jenis Tiket';
            document.getElementById('ticketAction').value = 'edit_ticket';
            document.getElementById('ticketId').value = t.id;
            document.getElementById('ticketKonserId').value = t.konser_id;
            document.getElementById('ticketNama').value = t.nama_jenis;
            document.getElementById('ticketHarga').value = parseInt(t.harga);
            document.getElementById('ticketKuota').value = t.kuota;
            document.getElementById('ticketModal').classList.remove('hidden');
            document.getElementById('ticketModal').classList.add('flex');
        }
        function closeTicketModal() {
            document.getElementById('ticketModal').classList.add('hidden');
            document.getElementById('ticketModal').classList.remove('flex');
        }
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
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') { closeTicketModal(); closeLogoutModal(); }
        });
        setTimeout(() => { const t = document.getElementById('toast'); if (t) t.remove(); }, 4000);
    </script>
</body>

</html>
<?php $conn->close(); ?>