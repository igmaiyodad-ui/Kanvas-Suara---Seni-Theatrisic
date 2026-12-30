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

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'] ?? '';
    if ($action == 'confirm_paid') {
        $pid = (int)$_POST['pesanan_id'];
        $conn->query("UPDATE pembayaran SET status_pembayaran=1, paid_at=NOW() WHERE pesanan_id=$pid");
        $conn->query("UPDATE pesanan SET status_pesanan=3 WHERE id=$pid");
        $q = $conn->query("SELECT dp.jenis_tiket_id, dp.jumlah FROM detail_pesanan dp WHERE dp.pesanan_id = $pid");
        while ($r = $q->fetch_assoc()) {
            $jtid = (int)$r['jenis_tiket_id'];
            $jml  = (int)$r['jumlah'];
            $conn->query("UPDATE jenis_tiket SET tersisa = GREATEST(0, tersisa - $jml) WHERE id=$jtid");
        }
        $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Konfirmasi pembayaran', 'Pesanan ID: $pid', NOW())");
        $toast = ['type' => 'success', 'msg' => 'Pembayaran berhasil dikonfirmasi!'];
    } elseif ($action == 'cancel_order') {
        $pid = (int)$_POST['pesanan_id'];
        $conn->query("UPDATE pembayaran SET status_pembayaran=2 WHERE pesanan_id=$pid");
        $conn->query("UPDATE pesanan SET status_pesanan=4 WHERE id=$pid");
        $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Batalkan pesanan', 'Pesanan ID: $pid', NOW())");
        $toast = ['type' => 'success', 'msg' => 'Pesanan dibatalkan.'];
    }
}

$sum_total   = (int)($conn->query("SELECT COUNT(*) t FROM pesanan")->fetch_assoc()['t'] ?? 0);
$sum_lunas   = (int)($conn->query("SELECT COUNT(*) t FROM pembayaran WHERE status_pembayaran=1")->fetch_assoc()['t'] ?? 0);
$sum_pending = (int)($conn->query("SELECT COUNT(*) t FROM pembayaran WHERE status_pembayaran=0")->fetch_assoc()['t'] ?? 0);
$sum_revenue = (float)($conn->query("SELECT COALESCE(SUM(total_harga),0) t FROM pesanan WHERE status_pesanan=3")->fetch_assoc()['t'] ?? 0);

$c_lunas   = (int)($conn->query("SELECT COUNT(*) t FROM pembayaran WHERE status_pembayaran=1")->fetch_assoc()['t'] ?? 0);
$c_pending = (int)($conn->query("SELECT COUNT(*) t FROM pembayaran WHERE status_pembayaran=0")->fetch_assoc()['t'] ?? 0);
$c_gagal   = (int)($conn->query("SELECT COUNT(*) t FROM pembayaran WHERE status_pembayaran IN (2,3)")->fetch_assoc()['t'] ?? 0);

$jenis_labels = [];
$jenis_data   = [];
$q = $conn->query("SELECT jt.nama_jenis, COALESCE(SUM(dp.jumlah),0) t FROM jenis_tiket jt LEFT JOIN detail_pesanan dp ON dp.jenis_tiket_id = jt.id LEFT JOIN pesanan p ON p.id = dp.pesanan_id AND p.status_pesanan = 3 GROUP BY jt.id ORDER BY t DESC LIMIT 6");
while ($r = $q->fetch_assoc()) { $jenis_labels[] = $r['nama_jenis']; $jenis_data[] = (int)$r['t']; }

$q_tx = $conn->query("
    SELECT p.id, p.kode_pesanan, p.total_harga, p.created_at, p.status_pesanan,
           pb.status_pembayaran, pb.metode, u.nama AS pembeli, u.email,
           GROUP_CONCAT(CONCAT(jt.nama_jenis, ' x', dp.jumlah) SEPARATOR ', ') AS items
    FROM pesanan p
    JOIN users u ON u.id = p.user_id
    LEFT JOIN pembayaran pb ON pb.pesanan_id = p.id
    LEFT JOIN detail_pesanan dp ON dp.pesanan_id = p.id
    LEFT JOIN jenis_tiket jt ON jt.id = dp.jenis_tiket_id
    GROUP BY p.id
    ORDER BY p.created_at DESC
    LIMIT 200
");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaksi & Pembayaran - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af' } } } } }</script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        @keyframes slideIn { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        @keyframes logoutScale { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        .toast-in { animation: slideIn 0.4s ease-out; }
        .modal-in { animation: fadeIn 0.25s ease-out; }
        .logout-modal-in { animation: logoutScale 0.22s ease-out; }
        .filter-chip.active { background:#dc2626; color:#fff; border-color:#dc2626; }
    </style>
</head>

<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex overflow-x-hidden">

    <aside class="hidden lg:flex flex-col w-64 bg-[#0F0F11]/95 backdrop-blur-xl border-r border-white/5 min-h-screen fixed left-0 top-0 z-40">
        <div class="h-20 px-6 border-b border-white/5 flex items-center">
            <div class="border-l-2 border-red-500 pl-3"><p class="text-[9px] text-gray-500 uppercase tracking-widest">Panel</p><p class="text-sm font-extrabold tracking-wider text-white">PANITIA</p></div>
        </div>
        <nav class="flex-grow p-4 space-y-1.5">
            <a href="dashboard.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>Dashboard</a>
            <a href="konser.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4"></path></svg>Edit Event</a>
            <a href="pembayaran.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold transition bg-gradient-to-r from-red-600/20 to-red-800/10 text-red-400 rounded-xl border border-red-500/20"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>Transaksi</a>
            <a href="tiket.php" class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>Scan Tiket</a>
        </nav>
        <div class="p-4 border-t border-white/5">
            <a href="#" onclick="openLogoutModal(event)" class="flex items-center justify-center gap-2 bg-red-950/20 border border-red-900/30 hover:bg-red-900/30 text-red-400 py-3 rounded-xl text-xs font-bold transition w-full"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>Log Out</a>
        </div>
    </aside>

    <div class="flex flex-col flex-grow min-h-screen lg:pl-64">
        <header class="h-20 border-b border-white/5 bg-[#0F0F11]/80 backdrop-blur-xl sticky top-0 z-30 flex items-center justify-between px-6 lg:px-8">
            <div class="flex items-center gap-3 lg:hidden"><div class="border-l-2 border-red-500 pl-2"><p class="text-[8px] text-gray-500 uppercase tracking-widest">Panel</p><p class="text-xs font-extrabold text-white">PANITIA</p></div></div>
            <div class="hidden lg:block"><h2 class="text-sm font-bold text-gray-400">Pusat Kendali Operasional <span class="text-white"><?= htmlspecialchars($_SESSION['nama']) ?></span></h2></div>
            <a href="tiket.php" class="flex items-center gap-2 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 px-4 py-2.5 rounded-xl text-xs font-extrabold transition shadow-lg shadow-red-900/30">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                Scan Tiket
            </a>
        </header>

        <main class="flex-grow p-6 lg:p-8 space-y-6">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight">Transaksi & Pembayaran</h1>
                <p class="mt-1 text-xs text-brand-muted">Daftar tiket terjual beserta status pembayarannya.</p>
            </div>

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="bg-[#16161a] p-5 rounded-2xl border border-white/5">
                    <div class="w-9 h-9 rounded-lg bg-red-500/10 flex items-center justify-center mb-3"><svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg></div>
                    <p class="text-2xl font-black"><?= number_format($sum_total) ?></p>
                    <p class="text-[11px] text-gray-500">Total Transaksi</p>
                </div>
                <div class="bg-[#16161a] p-5 rounded-2xl border border-white/5">
                    <div class="w-9 h-9 rounded-lg bg-emerald-500/10 flex items-center justify-center mb-3"><svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg></div>
                    <p class="text-2xl font-black"><?= number_format($sum_lunas) ?></p>
                    <p class="text-[11px] text-gray-500">Sudah Bayar</p>
                </div>
                <div class="bg-[#16161a] p-5 rounded-2xl border border-white/5">
                    <div class="w-9 h-9 rounded-lg bg-amber-500/10 flex items-center justify-center mb-3"><svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg></div>
                    <p class="text-2xl font-black text-amber-400"><?= number_format($sum_pending) ?></p>
                    <p class="text-[11px] text-gray-500">Pending</p>
                </div>
                <div class="bg-[#16161a] p-5 rounded-2xl border border-white/5">
                    <div class="w-9 h-9 rounded-lg bg-blue-500/10 flex items-center justify-center mb-3"><svg class="w-4 h-4 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg></div>
                    <p class="text-2xl font-black">Rp <?= number_format($sum_revenue / 1000000, 1) ?>jt</p>
                    <p class="text-[11px] text-gray-500">Pendapatan</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 lg:grid-cols-5">
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-6 lg:col-span-2 space-y-4">
                    <h3 class="text-sm font-bold">Status Pembayaran</h3>
                    <div class="relative h-56"><canvas id="chartStatus"></canvas></div>
                </div>
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-6 lg:col-span-3 space-y-4">
                    <h3 class="text-sm font-bold">Tiket Terjual per Jenis</h3>
                    <div class="relative h-56"><canvas id="chartJenis"></canvas></div>
                </div>
            </div>

            <div class="bg-[#16161a] p-4 rounded-2xl border border-white/5 flex flex-col md:flex-row gap-3 md:items-center">
                <div class="relative flex-grow">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    <input id="searchInput" oninput="filterTable()" type="text" placeholder="Cari nama pembeli atau kode order..." class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-10 pr-3 py-2.5 text-xs focus:border-red-500 outline-none transition">
                </div>
                <div class="flex gap-2 overflow-x-auto">
                    <button data-status="all" onclick="setFilter('all')" class="filter-chip active shrink-0 px-3 py-2 rounded-lg text-[11px] font-bold bg-[#0F0F11] border border-white/10 transition">Semua</button>
                    <button data-status="1" onclick="setFilter('1')" class="filter-chip shrink-0 px-3 py-2 rounded-lg text-[11px] font-bold bg-[#0F0F11] border border-white/10 transition">Lunas</button>
                    <button data-status="0" onclick="setFilter('0')" class="filter-chip shrink-0 px-3 py-2 rounded-lg text-[11px] font-bold bg-[#0F0F11] border border-white/10 transition">Pending</button>
                    <button data-status="2" onclick="setFilter('2')" class="filter-chip shrink-0 px-3 py-2 rounded-lg text-[11px] font-bold bg-[#0F0F11] border border-white/10 transition">Gagal/Batal</button>
                </div>
            </div>

            <div class="bg-[#16161a] border border-white/5 rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="border-b border-white/5 bg-black/20 text-[10px] font-bold text-gray-500 uppercase tracking-wider">
                                <th class="p-4">Kode Order</th>
                                <th class="p-4">Pembeli</th>
                                <th class="p-4">Item</th>
                                <th class="p-4">Total</th>
                                <th class="p-4">Tanggal</th>
                                <th class="p-4">Status</th>
                                <th class="p-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="txBody" class="text-xs text-gray-300 divide-y divide-white/5">
                            <?php if ($q_tx && $q_tx->num_rows > 0): ?>
                                <?php while ($tx = $q_tx->fetch_assoc()):
                                    $sp = $tx['status_pembayaran'];
                                    if ($sp == 1) { $badge = '<span class="bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 text-[9px] font-bold px-2.5 py-1 rounded-full uppercase">Lunas</span>'; }
                                    elseif ($sp === null || $sp == 0) { $badge = '<span class="bg-amber-500/10 text-amber-400 border border-amber-500/20 text-[9px] font-bold px-2.5 py-1 rounded-full uppercase">Pending</span>'; }
                                    else { $badge = '<span class="bg-red-500/10 text-red-400 border border-red-500/20 text-[9px] font-bold px-2.5 py-1 rounded-full uppercase">Gagal</span>'; }
                                ?>
                                    <tr class="hover:bg-white/[0.02] transition tx-row" data-status="<?= $sp === null ? 0 : $sp ?>" data-search="<?= strtolower(htmlspecialchars($tx['pembeli'] . ' ' . $tx['kode_pesanan'])) ?>">
                                        <td class="p-4 font-mono text-gray-400 whitespace-nowrap"><?= htmlspecialchars($tx['kode_pesanan']) ?></td>
                                        <td class="p-4 font-semibold whitespace-nowrap"><?= htmlspecialchars($tx['pembeli']) ?></td>
                                        <td class="p-4 text-gray-400 text-[11px] max-w-xs truncate"><?= htmlspecialchars($tx['items'] ?: '-') ?></td>
                                        <td class="p-4 font-bold whitespace-nowrap">Rp <?= number_format($tx['total_harga'], 0, ',', '.') ?></td>
                                        <td class="p-4 text-gray-500 text-[11px] whitespace-nowrap"><?= date('d M Y H:i', strtotime($tx['created_at'])) ?></td>
                                        <td class="p-4 whitespace-nowrap"><?= $badge ?></td>
                                        <td class="p-4 text-right whitespace-nowrap">
                                            <?php if ($sp == 0 || $sp === null): ?>
                                                <form method="POST" class="inline">
                                                    <input type="hidden" name="action" value="confirm_paid">
                                                    <input type="hidden" name="pesanan_id" value="<?= $tx['id'] ?>">
                                                    <button type="submit" class="bg-emerald-950/30 hover:bg-emerald-900/40 border border-emerald-900/40 text-emerald-400 text-[10px] font-bold px-3 py-1.5 rounded-lg transition">Konfirmasi</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-[10px] text-gray-600">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="7" class="p-16 text-center text-brand-muted"><p class="text-sm">Belum ada transaksi.</p></td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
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
        const ctxS = document.getElementById('chartStatus').getContext('2d');
        new Chart(ctxS, {
            type: 'doughnut',
            data: { labels: ['Lunas','Pending','Gagal'], datasets: [{ data: [<?= $c_lunas ?>,<?= $c_pending ?>,<?= $c_gagal ?>], backgroundColor: ['#22c55e','#f59e0b','#ef4444'], borderWidth: 0, hoverOffset: 6 }] },
            options: { responsive: true, maintainAspectRatio: false, cutout: '72%', plugins: { legend: { position: 'bottom', labels: { color: '#9ca3af', font: { size: 11 }, boxWidth: 10 } } } }
        });

        const ctxJ = document.getElementById('chartJenis').getContext('2d');
        new Chart(ctxJ, {
            type: 'bar',
            data: {
                labels: <?= json_encode($jenis_labels) ?>,
                datasets: [{ label: 'Terjual', data: <?= json_encode($jenis_data) ?>, backgroundColor: ['#dc2626','#a855f7','#f59e0b','#3b82f6','#22c55e','#ec4899'], borderRadius: 6, barThickness: 36 }]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { x: { grid: { display: false }, ticks: { color: '#9ca3af', font: { size: 11 } } }, y: { grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#9ca3af', font: { size: 11 }, precision: 0 } } }, plugins: { legend: { display: false } } }
        });

        let currentStatus = 'all';
        function setFilter(s) {
            currentStatus = s;
            document.querySelectorAll('.filter-chip').forEach(b => b.classList.toggle('active', b.dataset.status === s));
            filterTable();
        }
        function filterTable() {
            const q = document.getElementById('searchInput').value.toLowerCase().trim();
            document.querySelectorAll('.tx-row').forEach(r => {
                const matchS = currentStatus === 'all' || r.dataset.status === currentStatus;
                const matchQ = !q || r.dataset.search.includes(q);
                r.style.display = (matchS && matchQ) ? '' : 'none';
            });
        }

        function openLogoutModal(e) { if (e) e.preventDefault(); const m = document.getElementById('logoutModal'); m.classList.remove('hidden'); m.classList.add('flex'); }
        function closeLogoutModal() { const m = document.getElementById('logoutModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLogoutModal(); });
        setTimeout(() => { const t = document.getElementById('toast'); if (t) t.remove(); }, 4500);
    </script>
</body>

</html>
<?php $conn->close(); ?>