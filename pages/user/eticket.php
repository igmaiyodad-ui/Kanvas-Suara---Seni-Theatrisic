<?php
require __DIR__ . '/../../includes/app.php';

if (empty($_SESSION['user_id'])) {
    go('../login.php');
}

$userId = (int) $_SESSION['user_id'];
$role   = (int) ($_SESSION['role'] ?? 1);
$kode   = trim($_GET['kode'] ?? '');
$etId   = (int) ($_GET['id'] ?? 0);

function formatTanggalIndo(?string $dateStr): string
{
    if (!$dateStr) return '-';
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function getInitials(string $nama): string
{
    $parts = preg_split('/\s+/', trim($nama));
    if (count($parts) >= 2) {
        return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return strtoupper(mb_substr($nama, 0, 2));
}

// Ambil data user login
$stmtU = $conn->prepare('SELECT id, nama, email, role FROM users WHERE id = ? AND status = 1 LIMIT 1');
$stmtU->bind_param('i', $userId);
$stmtU->execute();
$user = $stmtU->get_result()->fetch_assoc();
$stmtU->close();

if (!$user) {
    go('../logout.php');
}

// Query E-Ticket berdasarkan kode_unik atau id
$sql = 'SELECT et.*,
               ps.kode_pesanan, ps.total_harga, ps.created_at, ps.status_pesanan, ps.user_id,
               u.nama AS nama_pemesan, u.email AS email_pemesan, u.no_telp,
               k.nama AS nama_konser, k.tanggal, k.lokasi AS lokasi_konser, k.alamat, k.kategori, k.poster,
               MIN(jt.nama_jenis) AS nama_jenis,
               MIN(jt.lokasi) AS lokasi_tiket,
               SUM(dp.jumlah) AS total_jumlah
        FROM e_ticket et
        JOIN pesanan ps ON ps.id = et.pesanan_id
        JOIN users u ON u.id = ps.user_id
        JOIN detail_pesanan dp ON dp.pesanan_id = ps.id
        JOIN jenis_tiket jt ON jt.id = dp.jenis_tiket_id
        JOIN konser k ON k.id = jt.konser_id
        WHERE ';

$params = [];
$types  = '';

if ($kode !== '') {
    $sql .= 'et.kode_unik = ?';
    $params[] = $kode;
    $types .= 's';
} elseif ($etId > 0) {
    $sql .= 'et.id = ?';
    $params[] = $etId;
    $types .= 'i';
} else {
    go($role === 1 ? './tiket.php' : ($role === 3 ? '../admin/dashboard.php' : '../panitia/dashboard.php'));
}

// User biasa hanya boleh melihat tiket miliknya sendiri
if ($role === 1) {
    $sql .= ' AND ps.user_id = ?';
    $params[] = $userId;
    $types .= 'i';
}

$sql .= ' GROUP BY et.id LIMIT 1';

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$ticket = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ticket) {
    go($role === 1 ? './tiket.php' : ($role === 3 ? '../admin/dashboard.php' : '../panitia/dashboard.php'));
}

$kodeUnik    = $ticket['kode_unik'];
$qrUrl       = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . urlencode($kodeUnik);
$statusEt    = (int) $ticket['status_e_ticket']; // 1 = belum dipakai, 2 = sudah dipakai
$statusAktif = ((int) $ticket['status'] === 1 && (int) $ticket['status_pesanan'] === 3);
$lokasiVenue = $ticket['lokasi_konser'] ?: ($ticket['lokasi_tiket'] ?: ($ticket['alamat'] ?: 'Lokasi Venue'));
$noTelpMask  = $ticket['no_telp'] ?: '-';

$dashboardUrl = $role === 3 ? '../admin/dashboard.php' : ($role === 2 ? '../panitia/dashboard.php' : './dashboard.php');
$backUrl      = $role === 1 ? './tiket.php' : $dashboardUrl;
$initials     = getInitials($user['nama']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>E-Ticket <?= e($kodeUnik) ?> - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="../../assets/js/tailwind.config.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        @media print {
            nav, footer, .no-print { display: none !important; }
            body {
                background: #0F0F11 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            main { padding: 0 !important; max-width: 100% !important; }
        }
    </style>
</head>
<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex flex-col justify-between">

    <!-- NAVBAR (Konsisten dengan pages/user/*) -->
    <nav class="border-b border-gray-900 bg-[#0F0F11]/90 backdrop-blur-md sticky top-0 z-50 no-print">
        <div class="flex items-center justify-between h-16 sm:h-20 px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
            <a href="../../index.php" class="flex items-center gap-2.5 group">
                <img src="../../assets/img/logo.png" alt="Logo KanvasSuara"
                    class="object-contain w-7 h-7 sm:w-8 sm:h-8 transition duration-300 group-hover:scale-105">
                <span class="text-xs sm:text-lg font-bold tracking-widest text-white transition group-hover:text-gray-200">
                    KANVAS<span class="text-brand-primary">SUARA</span>
                </span>
            </a>

            <!-- Desktop Menu -->
            <div class="hidden md:flex items-center gap-6 text-xs font-semibold text-gray-400">
                <a href="<?= e($dashboardUrl) ?>" class="transition hover:text-white">Dashboard</a>
                <a href="./tiket.php" class="transition hover:text-white whitespace-nowrap">Tiket &amp; Riwayat</a>
                <a href="./konser.php" class="transition hover:text-white whitespace-nowrap">Jelajah Konser</a>
                <a href="./profile.php" class="w-8 h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[10px] font-bold">
                    <?= e($initials) ?>
                </a>
            </div>

            <!-- Mobile Menu Button -->
            <div class="flex items-center gap-2 md:hidden">
                <a href="./profile.php" class="w-8 h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[10px] font-bold">
                    <?= e($initials) ?>
                </a>
                <button type="button" onclick="document.getElementById('userMobileMenu').classList.toggle('hidden')"
                    aria-label="Menu"
                    class="w-9 h-9 rounded-xl bg-white/5 border border-white/10 flex items-center justify-center text-gray-300">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
            </div>
        </div>

        <!-- Mobile Dropdown -->
        <div id="userMobileMenu" class="hidden md:hidden border-t border-gray-900 bg-[#121215] px-4 py-3 space-y-1">
            <a href="<?= e($dashboardUrl) ?>" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Dashboard</a>
            <a href="./tiket.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Tiket &amp; Riwayat</a>
            <a href="./konser.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Jelajah Konser</a>
            <a href="./profile.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Profil Saya</a>
            <a href="../logout.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-red-400 hover:bg-red-500/10">Keluar</a>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <main class="flex flex-col justify-center flex-grow w-full max-w-xl px-4 py-8 sm:py-12 mx-auto space-y-6 sm:space-y-8">
        
        <!-- HEADER STATUS -->
        <div class="space-y-2 text-center">
            <?php if ($statusEt === 2): ?>
                <div class="flex items-center justify-center w-12 h-12 mx-auto mb-3 text-amber-400 border rounded-full bg-amber-500/10 border-amber-500/30">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor" class="w-6 h-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                </div>
                <h1 class="text-lg sm:text-xl font-extrabold tracking-tight text-amber-400">Tiket Sudah Digunakan</h1>
                <p class="text-xs text-brand-muted">E-Ticket ini telah di-scan / check-in di lokasi acara.</p>
            <?php else: ?>
                <div class="flex items-center justify-center w-12 h-12 mx-auto mb-3 text-green-500 border rounded-full bg-green-500/10 border-green-500/30">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-6 h-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                    </svg>
                </div>
                <h1 class="text-lg sm:text-xl font-extrabold tracking-tight">E-Ticket Resmi Anda</h1>
                <p class="text-xs text-brand-muted">Tunjukkan QR Code di bawah ini kepada petugas di gerbang masuk acara.</p>
            <?php endif; ?>
        </div>

        <!-- KARTU E-TICKET -->
        <div class="bg-[#16161a] border border-gray-900 rounded-3xl overflow-hidden shadow-2xl relative">
            
            <div class="p-5 sm:p-8 space-y-5 sm:space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                    <div class="space-y-1">
                        <span class="inline-block bg-brand-primary/10 text-brand-primary border border-brand-primary/20 text-[9px] px-2.5 py-0.5 rounded font-bold uppercase tracking-wider">
                            <?= e(ucfirst($ticket['kategori'] ?: 'Event')) ?> - <?= e($ticket['nama_jenis']) ?>
                        </span>
                        <h2 class="text-base sm:text-lg font-bold tracking-tight mt-1.5"><?= e($ticket['nama_konser']) ?></h2>
                        <?php if ((int) $ticket['total_jumlah'] > 1): ?>
                            <p class="text-[11px] text-brand-muted"><?= (int) $ticket['total_jumlah'] ?> Tiket</p>
                        <?php endif; ?>
                    </div>
                    <div class="text-left sm:text-right">
                        <p class="text-[10px] text-brand-muted uppercase font-medium">Invoice No.</p>
                        <p class="font-mono text-xs font-bold tracking-wide text-white break-all"><?= e($ticket['kode_pesanan']) ?></p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-4 text-xs border-t border-gray-900">
                    <div>
                        <p class="text-[10px] text-brand-muted uppercase font-medium mb-0.5">Nama Pemesan</p>
                        <p class="font-bold text-white"><?= e($ticket['nama_pemesan']) ?></p>
                    </div>
                    <div>
                        <p class="text-[10px] text-brand-muted uppercase font-medium mb-0.5">No. WhatsApp / Email</p>
                        <p class="font-mono text-white break-all"><?= e($noTelpMask) ?></p>
                    </div>
                    <div>
                        <p class="text-[10px] text-brand-muted uppercase font-medium mb-0.5">Tanggal &amp; Waktu</p>
                        <p class="font-bold text-white"><?= e(formatTanggalIndo($ticket['tanggal'])) ?></p>
                    </div>
                    <div>
                        <p class="text-[10px] text-brand-muted uppercase font-medium mb-0.5">Lokasi Venue</p>
                        <p class="font-bold text-white"><?= e($lokasiVenue) ?></p>
                    </div>
                </div>
            </div>

            <!-- GARIS SOBEKAN TIKET -->
            <div class="flex items-center justify-between px-6 my-1">
                <div class="w-4 h-8 bg-[#0F0F11] rounded-r-full -ml-6 border-r border-y border-gray-900"></div>
                <div class="w-full mx-2 border-t-2 border-gray-900 border-dashed"></div>
                <div class="w-4 h-8 bg-[#0F0F11] rounded-l-full -mr-6 border-l border-y border-gray-900"></div>
            </div>

            <!-- AREA QR CODE -->
            <div class="p-5 sm:p-8 bg-[#0F0F11]/40 flex flex-col items-center justify-center space-y-4">
                <div class="p-4 bg-white shadow-inner rounded-2xl shadow-black/20">
                    <img src="<?= e($qrUrl) ?>" alt="QR Code <?= e($kodeUnik) ?>" class="w-36 h-36 sm:w-40 sm:h-40">
                </div>
                <div class="text-center">
                    <p class="text-[10px] font-mono tracking-widest text-gray-500 uppercase">Kode Unik Ticket</p>
                    <p class="text-xs sm:text-sm font-mono font-black text-brand-primary mt-0.5 tracking-wider"><?= e($kodeUnik) ?></p>
                </div>
                <?php if (!$statusAktif && $statusEt === 1): ?>
                    <span class="text-[10px] text-red-400 bg-red-500/10 border border-red-500/20 px-3 py-1 rounded-full font-bold">
                        Tiket Tidak Aktif
                    </span>
                <?php endif; ?>
            </div>
            
        </div>

        <!-- TOMBOL AKSI -->
        <div class="flex flex-col gap-3 sm:flex-row no-print">
            <button type="button" onclick="window.print()" class="flex-1 bg-white hover:bg-gray-100 text-black font-bold py-3.5 rounded-xl text-xs tracking-wide uppercase transition shadow-md">
                Cetak / Simpan PDF
            </button>
            <a href="<?= e($backUrl) ?>" class="flex-1 text-center bg-[#16161a] border border-gray-800 hover:bg-[#1f1f24] text-white font-bold py-3.5 rounded-xl text-xs tracking-wide uppercase transition">
                <?= $role === 1 ? 'Kembali ke Tiket Saya' : 'Kembali ke Dashboard' ?>
            </a>
        </div>

    </main>

    <!-- FOOTER -->
    <footer class="border-t border-gray-900 bg-[#0F0F11] py-6 sm:py-8 text-center text-[10px] sm:text-xs text-brand-muted no-print">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

</body>
</html>