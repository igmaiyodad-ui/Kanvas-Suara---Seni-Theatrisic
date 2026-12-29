<?php
require __DIR__ . '/../../includes/app.php';

if (empty($_SESSION['user_id'])) {
    go('../login.php');
}

$role = (int) ($_SESSION['role'] ?? 1);
if ($role === 3)
    go('../admin/dashboard.php');
if ($role === 2)
    go('../panitia/dashboard.php');

$userId = (int) $_SESSION['user_id'];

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
    if (!$dateStr)
        return '-';
    $bulanPanjang = [
        1 => 'Januari',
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
    $bulanSingkat = [
        1 => 'Jan',
        'Feb',
        'Mar',
        'Apr',
        'Mei',
        'Jun',
        'Jul',
        'Agu',
        'Sep',
        'Okt',
        'Nov',
        'Des'
    ];
    $ts = strtotime($dateStr);
    if (!$ts)
        return $dateStr;
    $bulan = $short ? $bulanSingkat : $bulanPanjang;
    return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function formatRupiah($angka): string
{
    if ($angka === null || (float) $angka === 0.0)
        return 'Gratis';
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

// 2. Ambil riwayat transaksi/pesanan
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
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Transaksi - KanvasSuara</title>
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
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
    </style>
</head>

<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex flex-col justify-between">

    <!-- NAVBAR -->
    <nav class="border-b border-gray-900 bg-[#0F0F11]/90 backdrop-blur-md sticky top-0 z-50">
        <div class="flex items-center justify-between h-16 sm:h-20 px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
            <a href="../../index.php" class="flex items-center gap-2.5">
                <img src="../../assets/img/logo.png" alt="Logo KanvasSuara"
                    class="object-contain w-7 h-7 sm:w-8 sm:h-8">
                <span class="text-xs sm:text-lg font-bold tracking-widest text-white">KANVAS<span
                        class="text-brand-primary">SUARA</span></span>
            </a>

            <!-- Desktop -->
            <div class="hidden md:flex items-center gap-6 text-xs font-semibold text-gray-400">
                <a href="./dashboard.php" class="transition hover:text-white">Dashboard</a>
                <a href="./tiket.php" class="transition hover:text-white whitespace-nowrap">Tiket & Riwayat</a>
                <a href="./konser.php" class="transition hover:text-white whitespace-nowrap">Jelajah Konser</a>
                <a href="./profile.php"
                    class="w-8 h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[10px] font-bold">
                    <?= e($initials) ?>
                </a>
            </div>

            <!-- Mobile -->
            <div class="flex items-center gap-2 md:hidden">
                <a href="./profile.php"
                    class="w-8 h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[10px] font-bold">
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
        <div id="userMobileMenu" class="hidden md:hidden border-t border-gray-900 bg-[#121215] px-4 py-3 space-y-1">
            <a href="./dashboard.php"
                class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Dashboard</a>
            <a href="./tiket.php"
                class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Tiket &
                Riwayat</a>
            <a href="./konser.php"
                class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Jelajah Konser</a>
            <a href="./profile.php"
                class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Profil Saya</a>
            <a href="../logout.php"
                class="block px-3 py-2.5 rounded-xl text-xs font-bold text-red-400 hover:bg-red-500/10">Keluar</a>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <main class="flex-grow w-full max-w-4xl px-4 py-10 mx-auto space-y-8 sm:px-6 lg:px-8">

        <div class="space-y-1">
            <h1 class="text-xl font-extrabold tracking-tight">Riwayat Transaksi</h1>
            <p class="text-xs text-brand-muted">Pantau status pembayaran, tagihan aktif, serta riwayat pembelian tiket
                Anda.</p>
        </div>

        <div class="space-y-4">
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
                    }
                    ?>
                    <div
                        class="bg-[#16161a] border border-gray-900 rounded-2xl p-5 md:p-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                        <div class="space-y-2">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span
                                    class="<?= $badgeClass ?> border text-[9px] px-2.5 py-0.5 rounded font-bold uppercase tracking-wider">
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
                        <div
                            class="flex items-center justify-between w-full gap-6 pt-3 border-t border-gray-900 md:justify-end md:w-auto md:pt-0 md:border-t-0">
                            <div class="text-left md:text-right">
                                <p class="text-[9px] text-brand-muted uppercase font-semibold">Total Bayar</p>
                                <p class="text-sm font-extrabold <?= $hargaClass ?> mt-0.5">
                                    <?= e(formatRupiah($r['total_harga'])) ?>
                                </p>
                            </div>

                            <?php if ($statusPesanan === 3 || $statusBayar === 1): ?>
                                <?php if (!empty($r['kode_unik'])): ?>
                                    <a href="../eticket.php?kode=<?= urlencode($r['kode_unik']) ?>"
                                        class="bg-[#0F0F11] border border-gray-800 hover:border-brand-primary/40 text-white font-semibold py-2 px-4 rounded-xl text-xs transition whitespace-nowrap">
                                        E-Ticket &rarr;
                                    </a>
                                <?php else: ?>
                                    <span
                                        class="px-4 py-2 text-xs font-semibold text-gray-400 bg-[#0F0F11] border border-gray-800 rounded-xl whitespace-nowrap">
                                        Lunas
                                    </span>
                                <?php endif; ?>
                            <?php elseif ($statusPesanan === 2 || $statusPesanan === 1): ?>
                                <a href="../pembayaran.php?id=<?= (int) $r['id'] ?>"
                                    class="bg-brand-primary hover:bg-opacity-95 text-white font-bold py-2 px-4 rounded-xl text-xs transition whitespace-nowrap">
                                    Bayar &rarr;
                                </a>
                            <?php else: ?>
                                <button disabled
                                    class="px-4 py-2 text-xs font-semibold text-gray-600 bg-transparent border border-gray-900 opacity-50 cursor-not-allowed rounded-xl whitespace-nowrap">
                                    Tutup
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-8 text-center space-y-3">
                    <p class="text-sm font-bold text-gray-300">Belum ada riwayat transaksi</p>
                    <p class="text-xs text-brand-muted">Semua transaksi pembelian tiket Anda akan tercatat di sini.</p>
                    <div class="pt-2">
                        <a href="./konser.php"
                            class="inline-block bg-brand-primary hover:bg-opacity-95 text-white font-bold py-2.5 px-6 rounded-xl text-xs uppercase tracking-wider transition">
                            Jelajahi Konser &rarr;
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </main>

    <!-- FOOTER -->
    <footer class="border-t border-gray-900 bg-[#0F0F11] py-8 text-center text-[10px] sm:text-xs text-brand-muted">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

</body>

</html>