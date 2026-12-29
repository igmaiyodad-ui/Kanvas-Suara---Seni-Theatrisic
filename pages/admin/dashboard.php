<?php
require __DIR__ . '/../../includes/app.php';

if (empty($_SESSION['user_id']) || (int) ($_SESSION['role'] ?? 0) !== 3) {
    go('../login.php');
}

// Semua query menggunakan koneksi terpusat $conn / q() dari koneksi/konek.php

$q_tiket = $conn->query("SELECT COUNT(*) as total FROM e_ticket");
$total_tiket = $q_tiket->fetch_assoc()['total'] ?? 0;

$q_panitia = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 2");
$total_panitia = $q_panitia->fetch_assoc()['total'] ?? 0;

$q_event = $conn->query("SELECT COUNT(*) as total FROM konser WHERE status = 1");
$total_event = $q_event->fetch_assoc()['total'] ?? 0;

$q_log = $conn->query("SELECT COUNT(*) as total FROM log_aktivitas WHERE DATE(waktu) = CURDATE()");
$total_log = $q_log->fetch_assoc()['total'] ?? 0;

$labels_mingguan = [];
$data_mingguan = [];
for ($i = 6; $i >= 0; $i--) {
    $tanggal = date('Y-m-d', strtotime("-$i days"));
    $labels_mingguan[] = date('D', strtotime($tanggal));
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM pesanan WHERE DATE(created_at) = ?");
    $stmt->bind_param("s", $tanggal);
    $stmt->execute();
    $data_mingguan[] = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
}

$labels_kategori = [];
$data_kategori = [];
$q_kategori = $conn->query("SELECT k.nama, COUNT(dt.id) as total FROM konser k LEFT JOIN jenis_tiket jt ON jt.konser_id = k.id LEFT JOIN detail_pesanan dt ON dt.jenis_tiket_id = jt.id GROUP BY k.id ORDER BY total DESC LIMIT 4");
while ($row = $q_kategori->fetch_assoc()) {
    $labels_kategori[] = $row['nama'];
    $data_kategori[] = (int) $row['total'];
}

$q_aktivitas = $conn->query("SELECT l.aksi, l.target, l.waktu, u.nama FROM log_aktivitas l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.waktu DESC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="../../assets/js/tailwind.config.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        @keyframes pulse-slow { 0%, 100% { opacity: 0.2; } 50% { opacity: 0.5; } }
        .animate-pulse-slow { animation: pulse-slow 8s infinite; }
        .glow-hover { transition: all 0.3s ease; }
        .glow-hover:hover { transform: translateY(-2px); box-shadow: 0 10px 40px -10px rgba(220, 38, 38, 0.3); }
        @keyframes logoutScale { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        .logout-modal-in { animation: logoutScale 0.22s ease-out; }
    </style>
</head>

<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex overflow-x-hidden">

    <!-- BACKDROP MOBILE SIDEBAR -->
    <div id="sidebarBackdrop" onclick="toggleSidebar(false)"
        class="fixed inset-0 bg-black/70 backdrop-blur-sm z-40 hidden lg:hidden"></div>

    <!-- SIDEBAR -->
    <aside id="adminSidebar"
        class="flex flex-col w-64 bg-[#0F0F11]/95 backdrop-blur-xl border-r border-white/5 min-h-screen fixed left-0 top-0 z-50 -translate-x-full lg:translate-x-0 transition-transform duration-300">
        <div class="h-20 px-6 border-b border-white/5 flex items-center justify-between">
            <div class="border-l-2 border-red-500 pl-3">
                <p class="text-[9px] text-gray-500 uppercase tracking-widest">Dashboard</p>
                <p class="text-sm font-extrabold tracking-wider text-white">ADMIN</p>
            </div>
            <button type="button" onclick="toggleSidebar(false)" class="lg:hidden w-8 h-8 rounded-lg bg-white/5 text-gray-400 hover:text-white flex items-center justify-center">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>
        <nav class="flex-grow p-4 space-y-1.5">
            <a href="dashboard.php"
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold transition bg-gradient-to-r from-red-600/20 to-red-800/10 text-red-400 rounded-xl border border-red-500/20">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                    </path>
                </svg>
                Dashboard
            </a>
            <a href="konser.php"
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4"></path>
                </svg>
                Kelola Event
            </a>
            <a href="landing-page.php"
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z">
                    </path>
                </svg>
                Edit Landing Page
            </a>
            <a href="users.php"
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z">
                    </path>
                </svg>
                Kelola Panitia
            </a>
            <a href="log.php"
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                    </path>
                </svg>
                Log Aktivitas
            </a>
        </nav>
        <div class="p-4 border-t border-white/5">
            <a href="#" onclick="openLogoutModal(event)"
                class="flex items-center justify-center gap-2 bg-red-950/20 border border-red-900/30 hover:bg-red-900/30 text-red-400 py-3 rounded-xl text-xs font-bold transition w-full">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1">
                    </path>
                </svg>
                Log Out
            </a>
        </div>
    </aside>

    <div class="flex flex-col flex-grow min-h-screen lg:pl-64">
        <header
            class="h-16 sm:h-20 border-b border-white/5 bg-[#0F0F11]/80 backdrop-blur-xl sticky top-0 z-30 flex items-center justify-between px-4 sm:px-6 lg:px-8">
            <div class="flex items-center gap-3">
                <button type="button" onclick="toggleSidebar(true)" aria-label="Buka Menu"
                    class="lg:hidden w-9 h-9 rounded-xl bg-white/5 border border-white/10 flex items-center justify-center text-gray-300">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                <div class="border-l-2 border-red-500 pl-2 lg:hidden">
                    <p class="text-[8px] text-gray-500 uppercase tracking-widest">Panel</p>
                    <p class="text-xs font-extrabold text-white">ADMIN</p>
                </div>
                <div class="hidden lg:block">
                    <h2 class="text-sm font-bold text-gray-400">Pusat Kendali Utama <span class="text-white">Administrator</span></h2>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div
                    class="hidden sm:flex items-center gap-2 text-[10px] text-gray-500 bg-white/5 border border-white/10 px-3 py-1.5 rounded-full">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    Sistem Online
                </div>
            </div>
        </header>

        <main class="flex-grow p-4 sm:p-6 lg:p-8 space-y-5 sm:space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">Ringkasan Sistem</h1>
                    <p class="mt-1 text-xs text-brand-muted">Pantau statistik event, panitia, dan penjualan tiket secara real-time.</p>
                </div>
                <span class="hidden md:inline-flex items-center gap-2 text-[10px] font-semibold text-gray-400">
                    📅 <?= date('l, d F Y') ?>
                </span>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-4 sm:p-5 space-y-3 relative overflow-hidden glow-hover">
                    <div class="absolute -top-10 -right-10 w-24 h-24 bg-red-600/10 rounded-full blur-2xl"></div>
                    <div class="flex items-center justify-between relative z-10">
                        <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center justify-center">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z">
                                </path>
                            </svg>
                        </div>
                        <span class="text-[9px] text-emerald-400 font-bold bg-emerald-500/10 px-2 py-0.5 rounded-full">Live</span>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider relative z-10">Tiket Terjual</p>
                    <h3 class="text-xl sm:text-2xl font-black text-white relative z-10"><?= number_format($total_tiket) ?></h3>
                </div>

                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-4 sm:p-5 space-y-3 relative overflow-hidden glow-hover">
                    <div class="absolute -top-10 -right-10 w-24 h-24 bg-blue-600/10 rounded-full blur-2xl"></div>
                    <div class="flex items-center justify-between relative z-10">
                        <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-blue-500/10 border border-blue-500/20 flex items-center justify-center">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z">
                                </path>
                            </svg>
                        </div>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider relative z-10">Panitia</p>
                    <h3 class="text-xl sm:text-2xl font-black text-white relative z-10"><?= number_format($total_panitia) ?></h3>
                </div>

                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-4 sm:p-5 space-y-3 relative overflow-hidden glow-hover">
                    <div class="absolute -top-10 -right-10 w-24 h-24 bg-purple-600/10 rounded-full blur-2xl"></div>
                    <div class="flex items-center justify-between relative z-10">
                        <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-purple-500/10 border border-purple-500/20 flex items-center justify-center">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4"></path>
                            </svg>
                        </div>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider relative z-10">Event Aktif</p>
                    <h3 class="text-xl sm:text-2xl font-black text-white relative z-10"><?= number_format($total_event) ?></h3>
                </div>

                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-4 sm:p-5 space-y-3 relative overflow-hidden glow-hover">
                    <div class="absolute -top-10 -right-10 w-24 h-24 bg-amber-600/10 rounded-full blur-2xl"></div>
                    <div class="flex items-center justify-between relative z-10">
                        <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                            </svg>
                        </div>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider relative z-10">Log Hari Ini</p>
                    <h3 class="text-xl sm:text-2xl font-black text-white relative z-10"><?= number_format($total_log) ?></h3>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 sm:gap-6 lg:grid-cols-3">
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-4 sm:p-6 lg:col-span-2 space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold">Grafik Penjualan Pesanan</h3>
                            <p class="text-[10px] text-gray-500 mt-0.5">Data 7 hari terakhir</p>
                        </div>
                        <span class="text-[10px] bg-red-500/10 text-red-400 border border-red-500/20 font-bold px-3 py-1 rounded-full">Mingguan</span>
                    </div>
                    <div class="relative h-[220px] sm:h-[260px] w-full">
                        <canvas id="chartPenjualan"></canvas>
                    </div>
                </div>

                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-4 sm:p-6 space-y-4 flex flex-col justify-between">
                    <div>
                        <h3 class="text-sm font-bold">Top Event Populer</h3>
                        <p class="text-[10px] text-gray-500 mt-0.5">Berdasarkan tiket terjual</p>
                    </div>
                    <div class="relative h-[180px] w-full flex justify-center">
                        <canvas id="chartKategori"></canvas>
                    </div>
                    <div class="flex flex-wrap justify-center gap-2.5 sm:gap-3 text-[10px] text-gray-400 font-medium pt-3 border-t border-white/5">
                        <?php foreach ($labels_kategori as $i => $label): ?>
                            <span class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full"
                                    style="background-color: <?= ['#dc2626', '#a855f7', '#f59e0b', '#3b82f6'][$i % 4] ?>"></span>
                                <?= htmlspecialchars(substr($label, 0, 12)) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="bg-[#16161a] border border-white/5 rounded-2xl p-4 sm:p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold">Aktivitas Terbaru</h3>
                        <p class="text-[10px] text-gray-500 mt-0.5">5 aktivitas terakhir di sistem</p>
                    </div>
                    <a href="log.php" class="text-[10px] text-red-500 hover:text-red-400 font-bold transition flex items-center gap-1">
                        Lihat Semua
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
                        </svg>
                    </a>
                </div>
                <div class="space-y-2">
                    <?php if ($q_aktivitas && $q_aktivitas->num_rows > 0): ?>
                        <?php while ($log = $q_aktivitas->fetch_assoc()): ?>
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 p-3.5 bg-black/30 rounded-xl border border-white/5 hover:border-red-500/20 transition">
                                <div class="flex items-start sm:items-center gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-red-500/10 border border-red-500/20 flex items-center justify-center flex-shrink-0">
                                        <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold break-words"><?= htmlspecialchars($log['aksi']) ?></p>
                                        <p class="text-[10px] text-gray-500 mt-0.5 break-words">
                                            <?= htmlspecialchars($log['target'] ?? '-') ?> • oleh <span class="text-gray-400 font-medium"><?= htmlspecialchars($log['nama'] ?? 'System') ?></span>
                                        </p>
                                    </div>
                                </div>
                                <span class="text-[10px] text-gray-500 self-end sm:self-auto whitespace-nowrap"><?= date('d M, H:i', strtotime($log['waktu'])) ?></span>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="text-center py-8 text-xs text-brand-muted bg-black/20 rounded-xl border border-white/5">
                            Belum ada aktivitas tercatat.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>

        <footer class="border-t border-white/5 bg-[#0F0F11] py-6 text-center text-[10px] text-brand-muted mt-auto">
            <p>&copy; <?= date('Y') ?> KANVASSUARA Admin. Hak Cipta Dilindungi.</p>
        </footer>
    </div>

    <!-- MODAL KONFIRMASI LOGOUT -->
    <div id="logoutModal" onclick="if(event.target===this) closeLogoutModal()"
        class="fixed inset-0 z-[100] items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
        <div class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-sm relative shadow-2xl shadow-red-900/30 overflow-hidden logout-modal-in">
            <div class="p-6 sm:p-7 text-center space-y-5">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-gradient-to-br from-red-500/20 to-red-800/20 border border-red-500/30 flex items-center justify-center">
                    <svg class="w-7 h-7 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                    </svg>
                </div>
                <div class="space-y-2">
                    <h3 class="text-lg font-extrabold tracking-tight">Keluar dari Akun?</h3>
                    <p class="text-xs text-brand-muted leading-relaxed">Anda akan keluar dari sesi saat ini dan harus login kembali untuk mengakses dashboard.</p>
                </div>
                <div class="flex gap-3 pt-1">
                    <button type="button" onclick="closeLogoutModal()"
                        class="flex-1 bg-white/5 hover:bg-white/10 border border-white/10 text-white text-xs font-bold py-3.5 rounded-xl transition">Batal</button>
                    <a href="../logout.php"
                        class="flex-1 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-xs font-extrabold py-3.5 rounded-xl transition shadow-lg shadow-red-900/30 flex items-center justify-center gap-2">
                        Ya, Keluar
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        function toggleSidebar(open) {
            const sidebar = document.getElementById('adminSidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            if (open) {
                sidebar.classList.remove('-translate-x-full');
                backdrop.classList.remove('hidden');
            } else {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
            }
        }

        const ctxP = document.getElementById('chartPenjualan').getContext('2d');
        const gradientP = ctxP.createLinearGradient(0, 0, 0, 260);
        gradientP.addColorStop(0, 'rgba(220, 38, 38, 0.3)');
        gradientP.addColorStop(1, 'rgba(220, 38, 38, 0)');

        new Chart(ctxP, {
            type: 'line',
            data: {
                labels: <?= json_encode($labels_mingguan) ?>,
                datasets: [{
                    label: 'Pesanan',
                    data: <?= json_encode($data_mingguan) ?>,
                    borderColor: '#dc2626',
                    backgroundColor: gradientP,
                    borderWidth: 2.5,
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#dc2626',
                    pointBorderColor: '#0F0F11',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: 'rgba(255, 255, 255, 0.05)' }, ticks: { color: '#6b7280', font: { size: 10 }, precision: 0 } },
                    x: { grid: { display: false }, ticks: { color: '#6b7280', font: { size: 10 } } }
                }
            }
        });

        const ctxK = document.getElementById('chartKategori').getContext('2d');
        new Chart(ctxK, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($labels_kategori) ?>,
                datasets: [{
                    data: <?= json_encode($data_kategori) ?>,
                    backgroundColor: ['#dc2626', '#a855f7', '#f59e0b', '#3b82f6'],
                    borderWidth: 0,
                    hoverOffset: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: { legend: { display: false } }
            }
        });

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
            if (e.key === 'Escape') {
                closeLogoutModal();
                toggleSidebar(false);
            }
        });
    </script>
</body>

</html>