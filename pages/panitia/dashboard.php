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
if ($conn->connect_error) die("Koneksi database gagal: " . $conn->connect_error);

$uid = $_SESSION['user_id'];
$nama_panitia = $_SESSION['nama'] ?? 'Panitia';

$stmt = $conn->prepare("SELECT nama, email, sie FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $uid);
$stmt->execute();
$userData = $stmt->get_result()->fetch_assoc();
$stmt->close();

$initial = strtoupper(substr($userData['nama'] ?? 'PN', 0, 2));
$divisi  = $userData['sie'] ?? 'Umum';

$total_terjual = (int)($conn->query("SELECT COALESCE(SUM(dp.jumlah),0) t FROM detail_pesanan dp JOIN pesanan p ON p.id=dp.pesanan_id JOIN pembayaran pb ON pb.pesanan_id=p.id WHERE pb.status_pembayaran=1")->fetch_assoc()['t'] ?? 0);
$total_pendapatan = (float)($conn->query("SELECT COALESCE(SUM(p.total_harga),0) t FROM pesanan p JOIN pembayaran pb ON pb.pesanan_id=p.id WHERE pb.status_pembayaran=1")->fetch_assoc()['t'] ?? 0);
$total_pending = (int)($conn->query("SELECT COUNT(*) t FROM pembayaran WHERE status_pembayaran=0")->fetch_assoc()['t'] ?? 0);
$total_checkin = (int)($conn->query("SELECT COUNT(*) t FROM check_in_log WHERE DATE(waktu_check_in)=CURDATE()")->fetch_assoc()['t'] ?? 0);

$labels_mingguan = [];
$data_mingguan   = [];
for ($i = 6; $i >= 0; $i--) {
    $tgl = date('Y-m-d', strtotime("-$i days"));
    $labels_mingguan[] = date('D', strtotime($tgl));
    $stmt = $conn->prepare("SELECT COALESCE(SUM(dp.jumlah),0) t FROM detail_pesanan dp JOIN pesanan p ON p.id = dp.pesanan_id WHERE DATE(p.created_at) = ?");
    $stmt->bind_param("s", $tgl);
    $stmt->execute();
    $data_mingguan[] = (int)($stmt->get_result()->fetch_assoc()['t'] ?? 0);
    $stmt->close();
}

$labels_jenis = [];
$data_jenis   = [];
$q = $conn->query("SELECT jt.nama_jenis, COALESCE(SUM(dp.jumlah),0) t FROM jenis_tiket jt LEFT JOIN detail_pesanan dp ON dp.jenis_tiket_id = jt.id GROUP BY jt.id ORDER BY t DESC LIMIT 5");
while ($r = $q->fetch_assoc()) { $labels_jenis[] = $r['nama_jenis']; $data_jenis[] = (int)$r['t']; }

$q_recent = $conn->query("SELECT p.kode_pesanan, p.total_harga, p.created_at, p.status_pesanan, pb.status_pembayaran, pb.metode, u.nama AS pembeli FROM pesanan p JOIN users u ON u.id = p.user_id LEFT JOIN pembayaran pb ON pb.pesanan_id = p.id ORDER BY p.created_at DESC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Panitia - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af' } } } } }</script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .glow-hover { transition: all 0.3s ease; }
        .glow-hover:hover { transform: translateY(-2px); box-shadow: 0 10px 40px -10px rgba(220, 38, 38, 0.3); }
        @keyframes logoutScale { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        .logout-modal-in { animation: logoutScale 0.22s ease-out; }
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
            <a href="dashboard.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold transition bg-gradient-to-r from-red-600/20 to-red-800/10 text-red-400 rounded-xl border border-red-500/20">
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
        <header class="h-20 border-b border-white/5 bg-[#0F0F11]/80 backdrop-blur-xl sticky top-0 z-30 flex items-center justify-between px-6 lg:px-8">
            <div class="flex items-center gap-3 lg:hidden">
                <div class="border-l-2 border-red-500 pl-2"><p class="text-[8px] text-gray-500 uppercase tracking-widest">Panel</p><p class="text-xs font-extrabold text-white">PANITIA</p></div>
            </div>
            <div class="hidden lg:block"><h2 class="text-sm font-bold text-gray-400">Pusat Kendali Operasional <span class="text-white"><?= htmlspecialchars($nama_panitia) ?></span></h2></div>
            <div class="flex items-center gap-3">
                <div class="hidden sm:flex items-center gap-2 text-[10px] text-gray-500 bg-white/5 border border-white/10 px-3 py-1.5 rounded-full">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    Sistem Online
                </div>
            </div>
        </header>

        <main class="flex-grow p-6 lg:p-8 space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-extrabold tracking-tight">Halo, <?= htmlspecialchars(explode(' ', $nama_panitia)[0]) ?>! 👋</h1>
                    <p class="mt-1 text-xs text-brand-muted">Selamat datang kembali. Divisi: <span class="text-red-400 font-bold"><?= htmlspecialchars($divisi) ?></span></p>
                </div>
                <span class="hidden md:inline-flex items-center gap-2 text-[10px] font-semibold text-gray-400">📅 <?= date('l, d F Y') ?></span>
            </div>

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-5 space-y-3 relative overflow-hidden glow-hover">
                    <div class="absolute -top-10 -right-10 w-24 h-24 bg-red-600/10 rounded-full blur-2xl"></div>
                    <div class="w-10 h-10 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center justify-center">
                        <svg class="w-5 h-5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"></path></svg>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Tiket Terjual</p>
                    <h3 class="text-2xl font-black"><?= number_format($total_terjual) ?></h3>
                </div>
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-5 space-y-3 relative overflow-hidden glow-hover">
                    <div class="absolute -top-10 -right-10 w-24 h-24 bg-emerald-600/10 rounded-full blur-2xl"></div>
                    <div class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center">
                        <svg class="w-5 h-5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Pendapatan</p>
                    <h3 class="text-2xl font-black">Rp <?= number_format($total_pendapatan / 1000000, 1) ?>jt</h3>
                </div>
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-5 space-y-3 relative overflow-hidden glow-hover">
                    <div class="absolute -top-10 -right-10 w-24 h-24 bg-amber-600/10 rounded-full blur-2xl"></div>
                    <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center">
                        <svg class="w-5 h-5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Pending</p>
                    <h3 class="text-2xl font-black text-amber-400"><?= number_format($total_pending) ?></h3>
                </div>
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-5 space-y-3 relative overflow-hidden glow-hover">
                    <div class="absolute -top-10 -right-10 w-24 h-24 bg-blue-600/10 rounded-full blur-2xl"></div>
                    <div class="w-10 h-10 rounded-xl bg-blue-500/10 border border-blue-500/20 flex items-center justify-center">
                        <svg class="w-5 h-5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Check-in Hari Ini</p>
                    <h3 class="text-2xl font-black text-blue-400"><?= number_format($total_checkin) ?></h3>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-6 lg:col-span-2 space-y-4">
                    <div class="flex items-center justify-between">
                        <div><h3 class="text-sm font-bold">Tren Penjualan</h3><p class="text-[10px] text-gray-500 mt-0.5">7 hari terakhir</p></div>
                        <span class="text-[10px] bg-red-500/10 text-red-400 border border-red-500/20 font-bold px-3 py-1 rounded-full">Mingguan</span>
                    </div>
                    <div class="relative h-[260px] w-full"><canvas id="chartPenjualan"></canvas></div>
                </div>
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-6 space-y-4 flex flex-col justify-between">
                    <div><h3 class="text-sm font-bold">Komposisi Jenis Tiket</h3><p class="text-[10px] text-gray-500 mt-0.5">Distribusi tiket terjual</p></div>
                    <div class="relative h-[180px] w-full flex justify-center"><canvas id="chartJenis"></canvas></div>
                    <div class="flex flex-wrap justify-center gap-3 text-[10px] text-gray-400 font-medium pt-3 border-t border-white/5">
                        <?php foreach ($labels_jenis as $i => $lb): ?>
                            <span class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full" style="background-color: <?= ['#dc2626','#a855f7','#f59e0b','#3b82f6','#22c55e'][$i % 5] ?>"></span>
                                <?= htmlspecialchars(substr($lb, 0, 14)) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="bg-[#16161a] border border-white/5 rounded-2xl p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <div><h3 class="text-sm font-bold">Transaksi Terbaru</h3><p class="text-[10px] text-gray-500 mt-0.5">5 transaksi terakhir</p></div>
                    <a href="pembayaran.php" class="text-[10px] text-red-500 hover:text-red-400 font-bold transition flex items-center gap-1">
                        Lihat Semua
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path></svg>
                    </a>
                </div>
                <div class="space-y-2">
                    <?php if ($q_recent && $q_recent->num_rows > 0): ?>
                        <?php while ($tx = $q_recent->fetch_assoc()): ?>
                            <div class="flex items-center justify-between p-3.5 bg-black/30 rounded-xl border border-white/5 hover:border-red-500/20 transition">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-red-500/10 border border-red-500/20 flex items-center justify-center"><span class="w-1.5 h-1.5 rounded-full bg-red-500"></span></div>
                                    <div>
                                        <p class="text-xs font-semibold font-mono"><?= htmlspecialchars($tx['kode_pesanan']) ?></p>
                                        <p class="text-[10px] text-gray-500 mt-0.5">
                                            <?= htmlspecialchars($tx['pembeli']) ?> • Rp <?= number_format($tx['total_harga'], 0, ',', '.') ?>
                                            <?php if ($tx['status_pembayaran'] == 1): ?>
                                                <span class="text-emerald-400 font-bold ml-1">LUNAS</span>
                                            <?php elseif ($tx['status_pembayaran'] === null || $tx['status_pembayaran'] == 0): ?>
                                                <span class="text-amber-400 font-bold ml-1">PENDING</span>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                                <span class="text-[10px] text-gray-500"><?= date('d M, H:i', strtotime($tx['created_at'])) ?></span>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="text-center py-8 text-xs text-brand-muted bg-black/20 rounded-xl border border-white/5">Belum ada transaksi.</div>
                    <?php endif; ?>
                </div>
            </div>
        </main>

        <footer class="border-t border-white/5 bg-[#0F0F11] py-6 text-center text-[10px] text-brand-muted mt-auto">
            <p>&copy; <?= date('Y') ?> KANVASSUARA Panitia. Hak Cipta Dilindungi.</p>
        </footer>
    </div>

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

    <script>
        const ctxP = document.getElementById('chartPenjualan').getContext('2d');
        const grad = ctxP.createLinearGradient(0, 0, 0, 260);
        grad.addColorStop(0, 'rgba(220,38,38,0.3)'); grad.addColorStop(1, 'rgba(220,38,38,0)');
        new Chart(ctxP, {
            type: 'line',
            data: { labels: <?= json_encode($labels_mingguan) ?>, datasets: [{ label: 'Tiket', data: <?= json_encode($data_mingguan) ?>, borderColor: '#dc2626', backgroundColor: grad, borderWidth: 2.5, fill: true, tension: 0.4, pointBackgroundColor: '#dc2626', pointBorderColor: '#0F0F11', pointBorderWidth: 2, pointRadius: 5 }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#6b7280', font: { size: 10 }, precision: 0 } }, x: { grid: { display: false }, ticks: { color: '#6b7280', font: { size: 10 } } } } }
        });
        const ctxJ = document.getElementById('chartJenis').getContext('2d');
        new Chart(ctxJ, {
            type: 'doughnut',
            data: { labels: <?= json_encode($labels_jenis) ?>, datasets: [{ data: <?= json_encode($data_jenis) ?>, backgroundColor: ['#dc2626','#a855f7','#f59e0b','#3b82f6','#22c55e'], borderWidth: 0, hoverOffset: 8 }] },
            options: { responsive: true, maintainAspectRatio: false, cutout: '72%', plugins: { legend: { display: false } } }
        });
        function openLogoutModal(e) { if (e) e.preventDefault(); const m = document.getElementById('logoutModal'); m.classList.remove('hidden'); m.classList.add('flex'); }
        function closeLogoutModal() { const m = document.getElementById('logoutModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLogoutModal(); });
    </script>
</body>

</html>
<?php $conn->close(); ?>