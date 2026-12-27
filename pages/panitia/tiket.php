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
$last_scan = null;

// =========================================================
// HANDLE CHECK-IN
// =========================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && ($_POST['action'] ?? '') === 'checkin') {
    $kode = $conn->real_escape_string(trim($_POST['kode_unik'] ?? ''));

    if ($kode === '') {
        $toast = ['type' => 'error', 'msg' => 'Kode tiket tidak boleh kosong.'];
    } else {
        $q = $conn->query("
            SELECT et.id, et.kode_unik, et.status_e_ticket, et.pesanan_id,
                   p.kode_pesanan, p.status_pesanan,
                   pb.status_pembayaran,
                   u.nama AS pembeli, u.email,
                   k.nama AS nama_event,
                   GROUP_CONCAT(CONCAT(jt.nama_jenis, ' x', dp.jumlah) SEPARATOR ', ') AS items
            FROM e_ticket et
            JOIN pesanan p ON p.id = et.pesanan_id
            JOIN konser k ON k.id = (SELECT konser_id FROM jenis_tiket WHERE id = (
                SELECT jenis_tiket_id FROM detail_pesanan WHERE pesanan_id = p.id LIMIT 1
            ) LIMIT 1)
            LEFT JOIN pembayaran pb ON pb.pesanan_id = p.id
            LEFT JOIN users u ON u.id = p.user_id
            LEFT JOIN detail_pesanan dp ON dp.pesanan_id = p.id
            LEFT JOIN jenis_tiket jt ON jt.id = dp.jenis_tiket_id
            WHERE et.kode_unik = '$kode'
            GROUP BY et.id
            LIMIT 1
        ");

        if (!$q || $q->num_rows === 0) {
            $toast = ['type' => 'error', 'msg' => "❌ Kode tiket tidak ditemukan: $kode"];
        } else {
            $row = $q->fetch_assoc();
            $last_scan = $row;

            if ($row['status_pembayaran'] != 1) {
                $toast = ['type' => 'error', 'msg' => "⚠️ Pembayaran belum lunas untuk pesanan {$row['kode_pesanan']}."];
            } elseif ($row['status_e_ticket'] == 2) {
                $toast = ['type' => 'error', 'msg' => "🔁 Tiket sudah pernah check-in ({$row['pembeli']})."];
            } else {
                $et_id = (int)$row['id'];
                $conn->query("UPDATE e_ticket SET status_e_ticket = 2 WHERE id = $et_id");
                $conn->query("INSERT INTO check_in_log (e_ticket_id, waktu_check_in, panitia_id) VALUES ($et_id, NOW(), $uid)");
                $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Check-in tiket', '{$row['kode_pesanan']}', NOW())");
                $toast = ['type' => 'success', 'msg' => "✅ Check-in berhasil: {$row['pembeli']} ({$row['kode_pesanan']})."];
            }
        }
    }
}

// =========================================================
// STATISTIK CHECK-IN
// =========================================================
$stat_today    = (int)($conn->query("SELECT COUNT(*) t FROM check_in_log WHERE DATE(waktu_check_in) = CURDATE()")->fetch_assoc()['t'] ?? 0);
$stat_total    = (int)($conn->query("SELECT COUNT(*) t FROM check_in_log")->fetch_assoc()['t'] ?? 0);
$stat_ticket   = (int)($conn->query("SELECT COUNT(*) t FROM e_ticket")->fetch_assoc()['t'] ?? 0);
$stat_sisa     = (int)($conn->query("SELECT COUNT(*) t FROM e_ticket WHERE status_e_ticket = 1")->fetch_assoc()['t'] ?? 0);

// =========================================================
// RIWAYAT CHECK-IN HARI INI
// =========================================================
$q_riwayat = $conn->query("
    SELECT cl.waktu_check_in, et.kode_unik, p.kode_pesanan, u.nama AS pembeli, pan.nama AS panitia
    FROM check_in_log cl
    JOIN e_ticket et ON et.id = cl.e_ticket_id
    JOIN pesanan p ON p.id = et.pesanan_id
    LEFT JOIN users u ON u.id = p.user_id
    LEFT JOIN users pan ON pan.id = cl.panitia_id
    WHERE DATE(cl.waktu_check_in) = CURDATE()
    ORDER BY cl.waktu_check_in DESC
    LIMIT 20
");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scan Tiket - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af' } } } } }</script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        @keyframes slideIn { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        @keyframes logoutScale { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        @keyframes pulseBorder {
            0%, 100% { border-color: rgba(220,38,38,0.6); box-shadow: 0 0 0 0 rgba(220,38,38,0.4); }
            50% { border-color: rgba(220,38,38,1); box-shadow: 0 0 0 8px rgba(220,38,38,0); }
        }
        .toast-in { animation: slideIn 0.4s ease-out; }
        .modal-in { animation: fadeIn 0.25s ease-out; }
        .logout-modal-in { animation: logoutScale 0.22s ease-out; }
        .scan-line {
            position: absolute; left: 0; right: 0; height: 2px;
            background: linear-gradient(90deg, transparent, #dc2626, transparent);
            animation: scanLine 2s ease-in-out infinite;
        }
        @keyframes scanLine {
            0%   { top: 10%; }
            50%  { top: 90%; }
            100% { top: 10%; }
        }
        .scan-frame { animation: pulseBorder 2s ease-in-out infinite; }
    </style>
</head>

<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex overflow-x-hidden">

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
            <a href="konser.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4"></path></svg>
                Edit Event
            </a>
            <a href="pembayaran.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                Transaksi
            </a>
            <a href="tiket.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold transition bg-gradient-to-r from-red-600/20 to-red-800/10 text-red-400 rounded-xl border border-red-500/20">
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
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                <span id="liveCounter"><?= $stat_today ?> Check-in Hari Ini</span>
            </div>
        </header>

        <main class="flex-grow p-6 lg:p-8 space-y-6">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight">Scan Tiket Masuk</h1>
                <p class="mt-1 text-xs text-brand-muted">Scan QR code tiket pengunjung untuk check-in masuk venue.</p>
            </div>

            <!-- Statistik -->
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-5 space-y-3">
                    <div class="w-10 h-10 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center justify-center">
                        <svg class="w-5 h-5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Check-in Hari Ini</p>
                    <h3 class="text-2xl font-black text-red-400"><?= number_format($stat_today) ?></h3>
                </div>
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-5 space-y-3">
                    <div class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center">
                        <svg class="w-5 h-5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Total Check-in</p>
                    <h3 class="text-2xl font-black"><?= number_format($stat_total) ?></h3>
                </div>
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-5 space-y-3">
                    <div class="w-10 h-10 rounded-xl bg-blue-500/10 border border-blue-500/20 flex items-center justify-center">
                        <svg class="w-5 h-5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"></path></svg>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Total Tiket</p>
                    <h3 class="text-2xl font-black"><?= number_format($stat_ticket) ?></h3>
                </div>
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-5 space-y-3">
                    <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center">
                        <svg class="w-5 h-5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Belum Check-in</p>
                    <h3 class="text-2xl font-black text-amber-400"><?= number_format($stat_sisa) ?></h3>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
                <!-- Scanner Panel -->
                <div class="lg:col-span-3 bg-[#16161a] border border-white/5 rounded-2xl p-6 space-y-5">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center justify-center">
                            <svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                        </div>
                        <div>
                            <h2 class="text-sm font-bold">Kamera Scanner</h2>
                            <p class="text-[10px] text-gray-500 mt-0.5">Arahkan QR tiket ke kamera</p>
                        </div>
                    </div>

                    <div class="relative overflow-hidden bg-[#0F0F11] rounded-2xl border border-white/10 aspect-square">
                        <video id="scanVideo" class="absolute inset-0 hidden object-cover w-full h-full" playsinline muted></video>
                        <canvas id="scanCanvas" class="hidden"></canvas>

                        <!-- Placeholder -->
                        <div id="scanPlaceholder" class="absolute inset-0 flex flex-col items-center justify-center gap-3">
                            <div class="w-20 h-20 rounded-2xl bg-white/5 border border-white/10 flex items-center justify-center">
                                <svg class="w-10 h-10 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                            </div>
                            <p class="text-[11px] text-gray-500">Kamera belum aktif</p>
                        </div>

                        <!-- Overlay scan frame -->
                        <div id="scanOverlay" class="absolute inset-0 hidden pointer-events-none">
                            <div class="absolute inset-0 bg-black/40"></div>
                            <div class="scan-frame absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-56 h-56 border-2 border-red-500 rounded-3xl"></div>
                            <div class="scan-line"></div>
                            <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 -mt-24 -ml-24 w-6 h-6 border-t-4 border-l-4 border-red-500 rounded-tl-xl"></div>
                            <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 -mt-24 ml-18 w-6 h-6 border-t-4 border-r-4 border-red-500 rounded-tr-xl" style="margin-left:72px"></div>
                            <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 mt-18 -ml-24 w-6 h-6 border-b-4 border-l-4 border-red-500 rounded-bl-xl" style="margin-top:72px"></div>
                            <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 mt-18 ml-18 w-6 h-6 border-b-4 border-r-4 border-red-500 rounded-br-xl" style="margin-top:72px;margin-left:72px"></div>
                        </div>
                    </div>

                    <button id="scanBtn" onclick="startCamera()" class="w-full bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 py-3.5 rounded-xl text-xs font-extrabold transition shadow-lg shadow-red-900/30">
                        <span class="inline-flex items-center justify-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path></svg>
                            Buka Kamera
                        </span>
                    </button>

                    <!-- Manual input -->
                    <div class="pt-4 border-t border-white/5 space-y-2">
                        <label class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Input Manual Kode Tiket</label>
                        <form method="POST" class="flex gap-2">
                            <input type="hidden" name="action" value="checkin">
                            <input type="text" name="kode_unik" id="manualKode" required placeholder="KS-XXXXXXXX" autocomplete="off"
                                class="flex-grow bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs focus:border-red-500 focus:ring-1 focus:ring-red-500/20 outline-none transition font-mono">
                            <button type="submit" class="bg-white/5 hover:bg-white/10 border border-white/10 px-5 rounded-xl text-[11px] font-extrabold transition whitespace-nowrap">
                                Check-in
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Riwayat -->
                <div class="lg:col-span-2 bg-[#16161a] border border-white/5 rounded-2xl p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-sm font-bold">Riwayat Check-in Hari Ini</h2>
                            <p class="text-[10px] text-gray-500 mt-0.5">20 check-in terakhir</p>
                        </div>
                        <span class="text-[10px] bg-red-500/10 text-red-400 border border-red-500/20 font-bold px-3 py-1 rounded-full">Live</span>
                    </div>

                    <div class="space-y-2 max-h-[600px] overflow-y-auto pr-1" id="riwayatList">
                        <?php if ($q_riwayat && $q_riwayat->num_rows > 0): ?>
                            <?php while ($r = $q_riwayat->fetch_assoc()): ?>
                                <div class="flex items-center justify-between p-3 bg-black/30 rounded-xl border border-white/5 hover:border-red-500/20 transition">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <div class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center shrink-0">
                                            <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-xs font-bold truncate"><?= htmlspecialchars($r['pembeli'] ?? '-') ?></p>
                                            <p class="text-[10px] text-gray-500 font-mono truncate"><?= htmlspecialchars($r['kode_unik']) ?></p>
                                        </div>
                                    </div>
                                    <span class="text-[10px] text-gray-500 whitespace-nowrap ml-2"><?= date('H:i', strtotime($r['waktu_check_in'])) ?></span>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="text-center py-12 text-[11px] text-gray-600 bg-black/20 border border-white/5 rounded-xl">
                                Belum ada check-in hari ini.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>

        <footer class="border-t border-white/5 bg-[#0F0F11] py-6 text-center text-[10px] text-brand-muted mt-auto">
            <p>&copy; <?= date('Y') ?> KANVASSUARA Panitia. Hak Cipta Dilindungi.</p>
        </footer>
    </div>

    <!-- MODAL HASIL SCAN -->
    <div id="resultModal" onclick="if(event.target===this) closeResultModal()"
         class="fixed inset-0 z-[200] items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
        <div class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-sm relative shadow-2xl shadow-red-900/30 overflow-hidden modal-in">
            <div id="resultIconWrap" class="p-7 text-center space-y-4">
                <div id="resultIcon" class="w-20 h-20 mx-auto rounded-3xl flex items-center justify-center"></div>
                <div class="space-y-1">
                    <h3 id="resultTitle" class="text-lg font-extrabold tracking-tight"></h3>
                    <p id="resultMsg" class="text-xs text-brand-muted leading-relaxed"></p>
                </div>
                <div id="resultDetail" class="text-left space-y-2 text-xs bg-black/30 rounded-xl p-4 border border-white/5"></div>
                <button onclick="closeResultModal()" class="w-full bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-xs font-extrabold py-3.5 rounded-xl transition shadow-lg shadow-red-900/30 mt-2">
                    Tutup & Scan Lagi
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL KONFIRMASI LOGOUT -->
    <div id="logoutModal" onclick="if(event.target===this) closeLogoutModal()"
         class="fixed inset-0 z-[100] items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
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
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                        Ya, Keluar
                    </a>
                </div>
            </div>
        </div>
    </div>

    <?php if ($toast): ?>
        <div id="toast" class="toast-in fixed top-6 right-6 z-[300] max-w-sm">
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

    <!-- Auto-trigger modal hasil scan jika ada last_scan -->
    <?php if ($last_scan): ?>
        <script>
            window.__LAST_SCAN__ = <?= json_encode([
                'status' => $toast['type'] ?? 'error',
                'msg'    => $toast['msg'] ?? '',
                'pembeli'=> $last_scan['pembeli'] ?? '-',
                'kode'   => $last_scan['kode_unik'] ?? '-',
                'kode_pesanan' => $last_scan['kode_pesanan'] ?? '-',
                'event'  => $last_scan['nama_event'] ?? '-',
                'items'  => $last_scan['items'] ?? '-',
                'sudah_checkin' => ($last_scan['status_e_ticket'] == 2),
                'lunas'  => ($last_scan['status_pembayaran'] == 1),
            ]) ?>;
        </script>
    <?php endif; ?>

    <script>
        // =========================================================
        // KAMERA & SCAN QR
        // =========================================================
        let scanStream = null;
        let scanLoopId = null;
        let isProcessing = false;

        async function startCamera() {
            if (scanStream) return;
            const video = document.getElementById('scanVideo');
            const placeholder = document.getElementById('scanPlaceholder');
            const overlay = document.getElementById('scanOverlay');
            const btn = document.getElementById('scanBtn');

            try {
                scanStream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' } },
                    audio: false
                });
                video.srcObject = scanStream;
                await video.play();
                video.classList.remove('hidden');
                placeholder.classList.add('hidden');
                overlay.classList.remove('hidden');
                btn.innerHTML = '<span class="inline-flex items-center justify-center gap-2"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 10a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z"></path></svg>Tutup Kamera</span>';
                btn.onclick = stopCamera;
                isProcessing = false;
                scanLoop();
            } catch (err) {
                placeholder.innerHTML = `
                    <svg class="w-12 h-12 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    <p class="text-[10px] text-red-400 px-6 text-center mt-2">Kamera tidak dapat diakses (${err.name}).<br>Pastikan situs diakses via HTTPS dan izin kamera sudah diberikan.</p>
                `;
            }
        }

        function stopCamera() {
            if (scanLoopId) cancelAnimationFrame(scanLoopId);
            if (scanStream) { scanStream.getTracks().forEach(t => t.stop()); scanStream = null; }
            const v = document.getElementById('scanVideo');
            v.classList.add('hidden');
            document.getElementById('scanPlaceholder').classList.remove('hidden');
            document.getElementById('scanOverlay').classList.add('hidden');
            const btn = document.getElementById('scanBtn');
            btn.innerHTML = '<span class="inline-flex items-center justify-center gap-2"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path></svg>Buka Kamera</span>';
            btn.onclick = startCamera;
        }

        function scanLoop() {
            const v = document.getElementById('scanVideo');
            const c = document.getElementById('scanCanvas');
            const ctx = c.getContext('2d');

            function tick() {
                if (v.readyState === v.HAVE_ENOUGH_DATA && !isProcessing) {
                    c.width = v.videoWidth;
                    c.height = v.videoHeight;
                    ctx.drawImage(v, 0, 0, c.width, c.height);
                    const img = ctx.getImageData(0, 0, c.width, c.height);
                    const code = jsQR(img.data, img.width, img.height);
                    if (code && code.data) {
                        isProcessing = true;
                        submitCheckin(code.data.trim());
                        return;
                    }
                }
                scanLoopId = requestAnimationFrame(tick);
            }
            scanLoopId = requestAnimationFrame(tick);
        }

        function submitCheckin(kode) {
            stopCamera();
            // Beep notif (optional)
            try {
                const beep = new AudioContext();
                const osc = beep.createOscillator();
                const gain = beep.createGain();
                osc.connect(gain); gain.connect(beep.destination);
                osc.frequency.value = 880;
                gain.gain.setValueAtTime(0.15, beep.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, beep.currentTime + 0.15);
                osc.start(); osc.stop(beep.currentTime + 0.15);
            } catch (e) {}

            const f = document.createElement('form');
            f.method = 'POST';
            ['action', 'kode_unik'].forEach((n, i) => {
                const inp = document.createElement('input');
                inp.type = 'hidden'; inp.name = n;
                inp.value = i === 0 ? 'checkin' : kode;
                f.appendChild(inp);
            });
            document.body.appendChild(f);
            f.submit();
        }

        // =========================================================
        // MODAL HASIL SCAN
        // =========================================================
        function showResultModal(data) {
            const modal = document.getElementById('resultModal');
            const iconWrap = document.getElementById('resultIcon');
            const title = document.getElementById('resultTitle');
            const msg = document.getElementById('resultMsg');
            const detail = document.getElementById('resultDetail');

            let status = 'error';
            if (data.lunas && !data.sudah_checkin) status = 'success';
            else if (data.sudah_checkin) status = 'warn';

            const styles = {
                success: {
                    bg: 'bg-emerald-500/10 border border-emerald-500/30',
                    icon: '<svg class="w-10 h-10 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>',
                    title: 'Check-in Berhasil ✅',
                    titleColor: 'text-emerald-400'
                },
                warn: {
                    bg: 'bg-amber-500/10 border border-amber-500/30',
                    icon: '<svg class="w-10 h-10 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>',
                    title: 'Sudah Check-in',
                    titleColor: 'text-amber-400'
                },
                error: {
                    bg: 'bg-red-500/10 border border-red-500/30',
                    icon: '<svg class="w-10 h-10 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>',
                    title: 'Gagal',
                    titleColor: 'text-red-400'
                }
            };
            const s = styles[status];

            iconWrap.className = 'w-20 h-20 mx-auto rounded-3xl flex items-center justify-center ' + s.bg;
            iconWrap.innerHTML = s.icon;
            title.textContent = s.title;
            title.className = 'text-lg font-extrabold tracking-tight ' + s.titleColor;
            msg.textContent = data.msg || '';

            detail.innerHTML = `
                <div class="flex justify-between"><span class="text-gray-500">Pembeli</span><span class="font-bold">${data.pembeli}</span></div>
                <div class="flex justify-between"><span class="text-gray-500">Kode</span><span class="font-mono">${data.kode}</span></div>
                <div class="flex justify-between"><span class="text-gray-500">Order</span><span class="font-mono">${data.kode_pesanan}</span></div>
                <div class="flex justify-between"><span class="text-gray-500">Event</span><span class="truncate ml-2 text-right">${data.event}</span></div>
                <div class="flex justify-between"><span class="text-gray-500">Item</span><span class="text-right ml-2">${data.items}</span></div>
            `;

            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }
        function closeResultModal() {
            const m = document.getElementById('resultModal');
            m.classList.add('hidden');
            m.classList.remove('flex');
        }

        // =========================================================
        // AUTO-SHOW MODAL HASIL SCAN
        // =========================================================
        document.addEventListener('DOMContentLoaded', () => {
            if (window.__LAST_SCAN__) {
                showResultModal(window.__LAST_SCAN__);
            }
        });

        // =========================================================
        // LOGOUT MODAL
        // =========================================================
        function openLogoutModal(e) { if (e) e.preventDefault(); const m = document.getElementById('logoutModal'); m.classList.remove('hidden'); m.classList.add('flex'); }
        function closeLogoutModal() { const m = document.getElementById('logoutModal'); m.classList.add('hidden'); m.classList.remove('flex'); }

        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') { stopCamera(); closeResultModal(); closeLogoutModal(); }
            // Shortcut: Enter di input manual
        });

        setTimeout(() => { const t = document.getElementById('toast'); if (t) t.remove(); }, 5000);

        // Auto-focus input manual
        document.getElementById('manualKode')?.focus();
    </script>
</body>

</html>
<?php $conn->close(); ?>