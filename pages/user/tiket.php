<?php
require __DIR__ . '/../../includes/app.php';

if (empty($_SESSION['user_id'])) {
    go('../login.php');
}

$role = (int) ($_SESSION['role'] ?? 1);
if ($role === 3) go('../admin/dashboard.php');
if ($role === 2) go('../panitia/dashboard.php');

$userId = (int) $_SESSION['user_id'];

/**
 * Helper query SELECT berbasis mysqli_result dari app.php
 */
function db_all(string $sql, ...$params): array
{
    $res = q($sql, ...$params);
    $rows = [];
    if ($res instanceof mysqli_result) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function db_one(string $sql, ...$params): ?array
{
    $res = q($sql, ...$params);
    if ($res instanceof mysqli_result) {
        $row = $res->fetch_assoc();
        return $row ?: null;
    }
    return null;
}

function formatTanggalIndo(?string $dateStr, bool $short = false): string
{
    if (!$dateStr) return '-';
    $bulanPanjang = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $bulanSingkat = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
    ];
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    $bulan = $short ? $bulanSingkat : $bulanPanjang;
    return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function formatRupiah($angka): string
{
    if ($angka === null || (float) $angka === 0.0) return 'Gratis';
    return 'IDR ' . number_format((float) $angka, 0, ',', '.');
}

function getInitials(string $nama): string
{
    $parts = preg_split('/\s+/', trim($nama));
    if (count($parts) >= 2) {
        return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return strtoupper(mb_substr($nama, 0, 2));
}

// 1. Data user login
$user = db_one('SELECT id, nama, email, role FROM users WHERE id = ? AND status = 1 LIMIT 1', $userId);
if (!$user) {
    go('../logout.php');
}
$initials = getInitials($user['nama']);

// 2. Ambil daftar tiket aktif
$tiketAktifList = db_all(
    'SELECT et.id AS eticket_id, et.kode_unik,
            ps.id AS pesanan_id, ps.kode_pesanan,
            k.nama AS nama_konser, k.tanggal,
            k.lokasi AS lokasi_konser, k.alamat, k.kategori,
            MIN(jt.nama_jenis) AS nama_jenis,
            MIN(COALESCE(NULLIF(jt.lokasi, ""), NULLIF(k.lokasi, ""), NULLIF(k.alamat, ""), "TBA")) AS lokasi_venue,
            u.nama AS nama_tamu
     FROM e_ticket et
     JOIN pesanan ps ON ps.id = et.pesanan_id
     JOIN users u ON u.id = ps.user_id
     JOIN detail_pesanan dp ON dp.pesanan_id = ps.id
     JOIN jenis_tiket jt ON jt.id = dp.jenis_tiket_id
     JOIN konser k ON k.id = jt.konser_id
     WHERE ps.user_id = ? AND et.status = 1 AND et.status_e_ticket = 1 AND et.status_konser = 1
     GROUP BY et.id
     ORDER BY et.id DESC',
    $userId
);

// 3. Ambil riwayat transaksi/pesanan
$riwayatList = db_all(
    'SELECT ps.id, ps.kode_pesanan, ps.total_harga, ps.created_at, ps.status_pesanan,
            k.nama AS nama_konser, k.tanggal,
            GROUP_CONCAT(CONCAT(dp.jumlah, " Tiket (", jt.nama_jenis, ")") SEPARATOR ", ") AS detail_tiket,
            (SELECT et.kode_unik FROM e_ticket et WHERE et.pesanan_id = ps.id AND et.status = 1 ORDER BY et.id DESC LIMIT 1) AS kode_unik,
            (SELECT pb.status_pembayaran FROM pembayaran pb WHERE pb.pesanan_id = ps.id ORDER BY pb.id DESC LIMIT 1) AS status_pembayaran,
            (SELECT pb.metode FROM pembayaran pb WHERE pb.pesanan_id = ps.id ORDER BY pb.id DESC LIMIT 1) AS metode
     FROM pesanan ps
     LEFT JOIN detail_pesanan dp ON dp.pesanan_id = ps.id
     LEFT JOIN jenis_tiket jt ON jt.id = dp.jenis_tiket_id
     LEFT JOIN konser k ON k.id = jt.konser_id
     WHERE ps.user_id = ?
     GROUP BY ps.id
     ORDER BY ps.id DESC',
    $userId
);

$jumlahAktif = count($tiketAktifList);
$jumlahRiwayat = count($riwayatList);
$activeTab = ($_GET['tab'] ?? 'aktif') === 'riwayat' ? 'riwayat' : 'aktif';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tiket & Transaksi - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            primary: '#dc2626',
                            muted: '#9ca3af'
                        }
                    }
                }
            }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex flex-col justify-between">

    <!-- NAVBAR -->
    <nav class="border-b border-gray-900 bg-[#0F0F11]/90 backdrop-blur-md sticky top-0 z-50">
    <div class="flex items-center justify-between h-16 sm:h-20 px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
        <a href="../../index.php" class="flex items-center gap-2.5">
            <img src="../../assets/img/logo.png" alt="Logo KanvasSuara" class="object-contain w-7 h-7 sm:w-8 sm:h-8">
            <span class="text-xs sm:text-lg font-bold tracking-widest text-white">KANVAS<span class="text-brand-primary">SUARA</span></span>
        </a>

        <!-- Desktop -->
        <div class="hidden md:flex items-center gap-6 text-xs font-semibold text-gray-400">
            <a href="./dashboard.php" class="transition hover:text-white">Dashboard</a>
            <a href="./tiket.php" class="transition hover:text-white whitespace-nowrap">Tiket & Riwayat</a>
            <a href="./konser.php" class="transition hover:text-white whitespace-nowrap">Jelajah Konser</a>
            <a href="./profile.php" class="w-8 h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[10px] font-bold">
                <?= e($initials) ?>
            </a>
        </div>

        <!-- Mobile -->
        <div class="flex items-center gap-2 md:hidden">
            <a href="./profile.php" class="w-8 h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[10px] font-bold">
                <?= e($initials) ?>
            </a>
            <button type="button" onclick="document.getElementById('userMobileMenu').classList.toggle('hidden')" aria-label="Menu" class="w-9 h-9 rounded-xl bg-white/5 border border-white/10 flex items-center justify-center text-gray-300">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
        </div>
    </div>
    <div id="userMobileMenu" class="hidden md:hidden border-t border-gray-900 bg-[#121215] px-4 py-3 space-y-1">
        <a href="./dashboard.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Dashboard</a>
        <a href="./tiket.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Tiket & Riwayat</a>
        <a href="./konser.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Jelajah Konser</a>
        <a href="./profile.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Profil Saya</a>
        <a href="../logout.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-red-400 hover:bg-red-500/10">Keluar</a>
    </div>
</nav>

    <!-- MAIN CONTENT -->
    <main class="flex-grow w-full max-w-4xl px-4 py-10 mx-auto space-y-8 sm:px-6 lg:px-8">
        
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div class="space-y-1">
                <h1 class="text-xl font-extrabold tracking-tight">Kotak Tiket & Transaksi</h1>
                <p class="text-xs text-brand-muted">Akses tiket aktif Anda atau pantau status pembayaran yang lalu di satu tempat.</p>
            </div>
            
            <div class="bg-[#16161a] p-1 rounded-xl border border-gray-900 flex self-start sm:self-center">
                <button onclick="switchTab('aktif')" id="btn-aktif" class="px-4 py-2 text-xs font-bold transition rounded-lg <?= $activeTab === 'aktif' ? 'text-white bg-brand-primary' : 'text-gray-400 hover:text-white' ?>">
                    Tiket Aktif (<?= $jumlahAktif ?>)
                </button>
                <button onclick="switchTab('riwayat')" id="btn-riwayat" class="px-4 py-2 text-xs font-bold transition rounded-lg <?= $activeTab === 'riwayat' ? 'text-white bg-brand-primary' : 'text-gray-400 hover:text-white' ?>">
                    Riwayat Transaksi (<?= $jumlahRiwayat ?>)
                </button>
            </div>
        </div>

        <!-- PANEL TIKET AKTIF -->
        <div id="panel-aktif" class="<?= $activeTab === 'aktif' ? '' : 'hidden' ?> space-y-6">
            <?php if (!empty($tiketAktifList)): ?>
                <?php foreach ($tiketAktifList as $t): ?>
                    <?php
                    $kodeUnik = $t['kode_unik'] ?: ('KS-' . $t['kode_pesanan']);
                    $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=' . urlencode($kodeUnik);
                    ?>
                    <div class="bg-[#16161a] border border-gray-900 rounded-3xl overflow-hidden shadow-xl flex flex-col md:flex-row items-stretch">
                        <div class="flex-grow p-6 space-y-4 md:p-8">
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="bg-brand-primary/10 text-brand-primary border border-brand-primary/25 text-[9px] px-2.5 py-0.5 rounded font-bold uppercase tracking-wider">
                                    <?= e($t['kategori'] ?: 'Festival') ?> - <?= e($t['nama_jenis'] ?: 'Reguler') ?>
                                </span>
                                <span class="bg-green-500/10 text-green-500 border border-green-500/20 text-[9px] px-2.5 py-0.5 rounded font-bold uppercase tracking-wider">
                                    Masa Aktif
                                </span>
                            </div>
                            <div class="space-y-1">
                                <h2 class="text-lg font-bold tracking-tight"><?= e($t['nama_konser']) ?></h2>
                                <p class="text-xs text-brand-muted">
                                    Diselenggarakan pada tanggal <?= e(formatTanggalIndo($t['tanggal'])) ?>
                                </p>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-4 text-xs text-gray-400 border-t border-gray-900">
                                <div>
                                    <p class="text-[9px] text-brand-muted uppercase font-semibold">Nama Tamu</p>
                                    <p class="font-bold text-white mt-0.5"><?= e($t['nama_tamu']) ?></p>
                                </div>
                                <div>
                                    <p class="text-[9px] text-brand-muted uppercase font-semibold">Lokasi Venue</p>
                                    <p class="font-bold text-white mt-0.5"><?= e($t['lokasi_venue']) ?></p>
                                </div>
                            </div>
                        </div>

                        <!-- Pembatas Sobekan Tiket -->
                        <div class="flex items-center justify-between px-6 bg-transparent select-none md:flex-col md:px-0 md:py-4">
                            <div class="hidden md:block w-8 h-4 bg-[#0F0F11] rounded-b-full border-b border-x border-gray-900 -mt-4"></div>
                            <div class="md:hidden w-4 h-8 bg-[#0F0F11] rounded-r-full border-r border-y border-gray-900 -ml-6"></div>
                            
                            <div class="flex items-center justify-center flex-grow w-full mx-3 md:mx-0 md:my-3">
                                <svg class="w-full md:w-[2px] h-[2px] md:h-full min-h-[12px]" xmlns="http://www.w3.org/2000/svg">
                                    <line x1="0" y1="0" x2="100%" y2="100%" stroke="#1F2937" stroke-width="2" stroke-dasharray="5,5"/>
                                </svg>
                            </div>
                            
                            <div class="hidden md:block w-8 h-4 bg-[#0F0F11] rounded-t-full border-t border-x border-gray-900 -mb-4"></div>
                            <div class="md:hidden w-4 h-8 bg-[#0F0F11] rounded-l-full border-l border-y border-gray-900 -mr-6"></div>
                        </div>

                        <!-- QR Code & Tombol -->
                        <div class="p-6 md:p-8 bg-[#0F0F11]/30 flex flex-col items-center justify-center min-w-[220px] space-y-3">
                            <div class="p-2 bg-white rounded-xl">
                                <img src="<?= e($qrUrl) ?>" alt="QR Code <?= e($kodeUnik) ?>" class="w-24 h-24">
                            </div>
                            <a href="./eticket.php?kode=<?= urlencode($kodeUnik) ?>" class="w-full text-center bg-[#0F0F11] hover:bg-[#16161a] border border-gray-800 hover:border-brand-primary/40 text-white font-bold py-2.5 rounded-xl text-[10px] tracking-wider uppercase transition">
                                Buka E-Ticket &rarr;
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="bg-[#16161a] border border-gray-900 rounded-3xl p-10 text-center space-y-3">
                    <p class="text-sm font-bold text-gray-300">Belum ada tiket aktif</p>
                    <p class="text-xs text-brand-muted max-w-sm mx-auto">Tiket yang sudah lunas dan aktif akan tampil di sini beserta QR Code untuk check-in.</p>
                    <div class="pt-2">
                        <a href="./konser.php" class="inline-block bg-brand-primary hover:bg-opacity-95 text-white font-bold py-2.5 px-6 rounded-xl text-xs uppercase tracking-wider transition">
                            Jelajahi Konser &rarr;
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- PANEL RIWAYAT TRANSAKSI -->
        <div id="panel-riwayat" class="<?= $activeTab === 'riwayat' ? '' : 'hidden' ?> space-y-4">
            <?php if (!empty($riwayatList)): ?>
                <?php foreach ($riwayatList as $r): ?>
                    <?php
                    $statusPesanan = (int) $r['status_pesanan'];
                    $statusBayar = $r['status_pembayaran'] !== null ? (int) $r['status_pembayaran'] : null;

                    $badgeText = 'Menunggu';
                    $badgeClass = 'bg-yellow-500/10 text-yellow-400 border-yellow-500/20';
                    $judulClass = 'text-white';
                    $hargaClass = 'text-white';

                    if ($statusPesanan === 3 || $statusBayar === 1) {
                        $badgeText = 'Berhasil';
                        $badgeClass = 'bg-green-500/10 text-green-500 border-green-500/20';
                    } elseif ($statusPesanan === 4 || $statusBayar === 2 || $statusBayar === 3) {
                        $badgeText = ($statusBayar === 3) ? 'Kedaluwarsa' : 'Batal';
                        $badgeClass = 'bg-red-500/10 text-red-500 border-red-500/20';
                        $judulClass = 'text-gray-400';
                        $hargaClass = 'text-gray-500';
                    } elseif ($statusPesanan === 2 || $statusPesanan === 1) {
                        $badgeText = 'Menunggu';
                        $badgeClass = 'bg-yellow-500/10 text-yellow-400 border-yellow-500/20';
                    }
                    ?>
                    <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-5 md:p-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                        <div class="space-y-2">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="<?= $badgeClass ?> border text-[9px] px-2.5 py-0.5 rounded font-bold uppercase tracking-wider">
                                    <?= e($badgeText) ?>
                                </span>
                                <span class="text-[10px] font-mono text-gray-500"><?= e($r['kode_pesanan']) ?></span>
                            </div>
                            <div>
                                <h3 class="text-sm font-bold tracking-tight <?= $judulClass ?>">
                                    <?= e($r['nama_konser'] ?: 'Pesanan Konser') ?>
                                </h3>
                                <p class="text-[11px] text-brand-muted mt-0.5">
                                    <?= e(formatTanggalIndo($r['tanggal'], true)) ?>
                                    <?php if (!empty($r['detail_tiket'])): ?>
                                        &bull; <?= e($r['detail_tiket']) ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center justify-between w-full gap-6 pt-3 border-t border-gray-900 md:justify-end md:w-auto md:pt-0 md:border-t-0">
                            <div class="text-left md:text-right">
                                <p class="text-[9px] text-brand-muted uppercase font-semibold">Total Bayar</p>
                                <p class="text-sm font-extrabold <?= $hargaClass ?> mt-0.5">
                                    <?= e(formatRupiah($r['total_harga'])) ?>
                                </p>
                            </div>

                            <?php if ($statusPesanan === 3 || $statusBayar === 1): ?>
                                <?php if (!empty($r['kode_unik'])): ?>
                                    <a href="./eticket.php?kode=<?= urlencode($r['kode_unik']) ?>" class="bg-[#0F0F11] border border-gray-800 hover:border-brand-primary/40 text-white font-semibold py-2 px-4 rounded-xl text-xs transition whitespace-nowrap">
                                        E-Ticket &rarr;
                                    </a>
                                <?php else: ?>
                                    <span class="px-4 py-2 text-xs font-semibold text-gray-400 bg-[#0F0F11] border border-gray-800 rounded-xl whitespace-nowrap">
                                        Lunas
                                    </span>
                                <?php endif; ?>
                            <?php elseif ($statusPesanan === 2 || $statusPesanan === 1): ?>
                                <a href="../pembayaran.php?id=<?= (int) $r['id'] ?>" class="bg-brand-primary hover:bg-opacity-95 text-white font-bold py-2 px-4 rounded-xl text-xs transition whitespace-nowrap">
                                    Bayar &rarr;
                                </a>
                            <?php else: ?>
                                <button disabled class="px-4 py-2 text-xs font-semibold text-gray-600 bg-transparent border border-gray-900 cursor-not-allowed opacity-50 rounded-xl whitespace-nowrap">
                                    <?= $badgeText === 'Kedaluwarsa' ? 'Expired' : 'Batal' ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-8 text-center space-y-2">
                    <p class="text-sm font-semibold text-gray-300">Belum ada riwayat transaksi</p>
                    <p class="text-xs text-brand-muted">Semua transaksi tiket yang pernah Anda buat akan tercatat di sini.</p>
                </div>
            <?php endif; ?>
        </div>

    </main>

    <!-- FOOTER -->
    <footer class="border-t border-gray-900 bg-[#0F0F11] py-8 text-center text-[10px] sm:text-xs text-brand-muted">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <script>
        function switchTab(tab) {
            const panelAktif = document.getElementById('panel-aktif');
            const panelRiwayat = document.getElementById('panel-riwayat');
            const btnAktif = document.getElementById('btn-aktif');
            const btnRiwayat = document.getElementById('btn-riwayat');

            if (tab === 'aktif') {
                panelAktif.classList.remove('hidden');
                panelRiwayat.classList.add('hidden');
                btnAktif.className = "px-4 py-2 rounded-lg text-xs font-bold transition bg-brand-primary text-white";
                btnRiwayat.className = "px-4 py-2 rounded-lg text-xs font-bold transition text-gray-400 hover:text-white";
            } else {
                panelAktif.classList.add('hidden');
                panelRiwayat.classList.remove('hidden');
                btnAktif.className = "px-4 py-2 rounded-lg text-xs font-bold transition text-gray-400 hover:text-white";
                btnRiwayat.className = "px-4 py-2 rounded-lg text-xs font-bold transition bg-brand-primary text-white";
            }
        }
    </script>

</body>
</html>