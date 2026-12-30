<?php
require __DIR__ . '/../../includes/app.php';

if (empty($_SESSION['user_id'])) {
    go('../login.php');
}

// Arahkan sesuai role jika bukan user biasa
$role = (int) ($_SESSION['role'] ?? 1);
if ($role === 3) go('../admin/dashboard.php');
if ($role === 2) go('../panitia/dashboard.php');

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

function timeAgoIndo(?string $datetime): string
{
    if (!$datetime) return 'Baru saja';
    $ts = strtotime($datetime);
    if (!$ts) return 'Baru saja';
    $diff = max(0, time() - $ts);
    if ($diff < 60) return 'Beberapa detik yang lalu';
    if ($diff < 3600) return floor($diff / 60) . ' Menit yang lalu';
    if ($diff < 86400) return floor($diff / 3600) . ' Jam yang lalu';
    if ($diff < 2592000) return floor($diff / 86400) . ' Hari yang lalu';
    return formatTanggalIndo($datetime);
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

function resolvePosterUrl(?string $poster): string
{
    $default = 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?q=80&w=1074&auto=format&fit=crop';
    if (!$poster) return $default;
    if (preg_match('#^(https?:|/|\.\./)#', $poster)) return $poster;
    return '../../' . ltrim($poster, '/');
}

// 1. Data user login
$user = db_one('SELECT id, nama, email, role FROM users WHERE id = ? AND status = 1 LIMIT 1', $userId);
if (!$user) {
    go('../logout.php');
}

// 2. Statistik Tiket Aktif
$rowTiketAktif = db_one(
    'SELECT COUNT(*) AS total
     FROM e_ticket et
     JOIN pesanan ps ON ps.id = et.pesanan_id
     WHERE ps.user_id = ? AND et.status = 1 AND et.status_e_ticket = 1 AND et.status_konser = 1',
    $userId
);
$totalTiketAktif = (int) ($rowTiketAktif['total'] ?? 0);

// 3. Statistik Transaksi Sukses (status_pesanan = 3 dibayar)
$rowTransaksiSukses = db_one(
    'SELECT COUNT(*) AS total FROM pesanan WHERE user_id = ? AND status_pesanan = 3',
    $userId
);
$totalTransaksiSukses = (int) ($rowTransaksiSukses['total'] ?? 0);

// 4. Statistik Menunggu Pembayaran (status_pesanan = 2 menunggu)
$rowMenunggu = db_one(
    'SELECT COUNT(*) AS total FROM pesanan WHERE user_id = ? AND status_pesanan = 2',
    $userId
);
$totalMenunggu = (int) ($rowMenunggu['total'] ?? 0);

// 5. Tiket baru dibeli
$latestTicket = db_one(
    'SELECT k.nama AS nama_konser, k.tanggal, k.lokasi, k.kategori,
            jt.nama_jenis, jt.lokasi AS lokasi_tiket,
            ps.kode_pesanan, et.kode_unik
     FROM e_ticket et
     JOIN pesanan ps ON ps.id = et.pesanan_id
     JOIN detail_pesanan dp ON dp.pesanan_id = ps.id
     JOIN jenis_tiket jt ON jt.id = dp.jenis_tiket_id
     JOIN konser k ON k.id = jt.konser_id
     WHERE ps.user_id = ? AND et.status = 1
     ORDER BY et.id DESC
     LIMIT 1',
    $userId
);

if (!$latestTicket) {
    $latestTicket = db_one(
        'SELECT k.nama AS nama_konser, k.tanggal, k.lokasi, k.kategori,
                jt.nama_jenis, jt.lokasi AS lokasi_tiket,
                ps.kode_pesanan, NULL AS kode_unik
         FROM pesanan ps
         JOIN detail_pesanan dp ON dp.pesanan_id = ps.id
         JOIN jenis_tiket jt ON jt.id = dp.jenis_tiket_id
         JOIN konser k ON k.id = jt.konser_id
         WHERE ps.user_id = ? AND ps.status_pesanan IN (2, 3)
         ORDER BY ps.id DESC
         LIMIT 1',
        $userId
    );
}

// 6. Notifikasi terbaru (maks 3)
$notifikasiList = db_all(
    'SELECT tujuan, isi, dikirim_pada
     FROM notifikasi
     WHERE user_id = ? AND status = 1
     ORDER BY COALESCE(dikirim_pada, NOW()) DESC, id DESC
     LIMIT 3',
    $userId
);

// 7. Rekomendasi konser aktif (status = 1)
$rekomendasiKonser = db_all(
    'SELECT k.id, k.nama, k.tanggal, k.lokasi, k.kategori, k.poster,
            (SELECT MIN(jt.harga) FROM jenis_tiket jt WHERE jt.konser_id = k.id) AS harga_mulai
     FROM konser k
     WHERE k.status = 1
     ORDER BY k.tanggal ASC
     LIMIT 3'
);

$initials = getInitials($user['nama']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - KanvasSuara</title>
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
        <div class="flex items-center justify-between h-20 px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
            <div class="flex items-center gap-3">
                <a href="../../index.php" class="flex items-center gap-3 group">
                    <img src="../../assets/img/logo.png" alt="Logo KanvasSuara"
                        class="object-contain w-8 h-8 transition duration-300 group-hover:scale-105">
                    <span class="text-sm font-bold tracking-widest text-white transition sm:text-lg group-hover:text-gray-200">
                        KANVAS<span class="text-brand-primary">SUARA</span>
                    </span>
                </a>
            </div>
            <div class="flex items-center gap-3 sm:gap-6 text-[10px] sm:text-xs font-semibold text-gray-400">
                <a href="./dashboard.php" class="text-white">Dashboard</a>
                <a href="./tiket.php" class="transition hover:text-white whitespace-nowrap">Tiket & Riwayat</a>
                <a href="./konser.php" class="transition hover:text-white whitespace-nowrap">Jelajah Konser</a>
                <a href="./profile.php" class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[9px] sm:text-[10px] font-bold flex-shrink-0">
                    <?= e($initials) ?>
                </a>
            </div>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <main class="flex-grow w-full px-4 py-8 mx-auto space-y-10 sm:py-10 max-w-7xl sm:px-6 lg:px-8">
        
        <!-- WELCOME HEADER -->
        <div class="flex flex-col justify-between gap-4 md:flex-row md:items-center">
            <div>
                <h1 class="text-lg font-extrabold tracking-tight sm:text-xl">Selamat Datang, <?= e($user['nama']) ?>!</h1>
                <p class="mt-1 text-xs leading-relaxed text-brand-muted">Pantau tiket aktif Anda dan temukan keseruan panggung musik berikutnya di sini.</p>
            </div>
            <a href="./konser.php" class="inline-block w-full px-6 py-3 text-xs font-bold tracking-wider text-center text-white uppercase transition shadow-lg md:w-auto bg-brand-primary hover:bg-opacity-95 rounded-xl shadow-brand-primary/10">
                Jelajahi Semua Konser &rarr;
            </a>
        </div>

        <!-- STATS CARDS -->
        <div class="grid grid-cols-1 gap-4 sm:gap-6 sm:grid-cols-2 md:grid-cols-3">
            <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-5 flex items-center gap-4">
                <div class="flex items-center justify-center flex-shrink-0 w-10 h-10 border bg-brand-primary/10 border-brand-primary/20 rounded-xl text-brand-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-3-12v.75m0 3v.75m0 3v.75m0 3V18M3 6.75A.75.75 0 0 1 3.75 6h16.5a.75.75 0 0 1 .75.75v10.5a.75.75 0 0 1-.75.75H3.75a.75.75 0 0 1-.75-.75V6.75Z" />
                    </svg>
                </div>
                <div>
                    <p class="text-[10px] text-brand-muted uppercase tracking-wider font-semibold">Tiket Aktif</p>
                    <p class="text-lg font-black mt-0.5"><?= $totalTiketAktif ?> <span class="text-xs font-normal text-gray-500">Tiket</span></p>
                </div>
            </div>
            <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-5 flex items-center gap-4">
                <div class="flex items-center justify-center flex-shrink-0 w-10 h-10 text-green-500 border bg-green-500/10 border-green-500/20 rounded-xl">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </div>
                <div>
                    <p class="text-[10px] text-brand-muted uppercase tracking-wider font-semibold">Transaksi Sukses</p>
                    <p class="text-lg font-black mt-0.5"><?= $totalTransaksiSukses ?> <span class="text-xs font-normal text-gray-500">Invoice</span></p>
                </div>
            </div>
            <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-5 flex items-center gap-4 sm:col-span-2 md:col-span-1">
                <div class="flex items-center justify-center flex-shrink-0 w-10 h-10 text-yellow-500 border bg-yellow-500/10 border-yellow-500/20 rounded-xl">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </div>
                <div>
                    <p class="text-[10px] text-brand-muted uppercase tracking-wider font-semibold">Menunggu Pembayaran</p>
                    <p class="text-lg font-black mt-0.5"><?= $totalMenunggu ?> <span class="text-xs font-normal text-gray-500">Transaksi</span></p>
                </div>
            </div>
        </div>

        <!-- TICKETS & NOTIFICATIONS -->
        <div class="grid grid-cols-1 gap-8 lg:grid-cols-3">
            
            <!-- SEKSI TIKET TERBARU -->
            <div class="space-y-4 lg:col-span-2">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-bold tracking-wider text-white uppercase sm:text-sm">Tiket Yang Baru Dibeli</h2>
                    <a href="./tiket.php" class="text-xs text-brand-primary hover:underline">Lihat Semua Tiket</a>
                </div>
                
                <?php if ($latestTicket): ?>
                    <div class="bg-[#16161a] border border-gray-900 rounded-2xl shadow-xl flex flex-col sm:flex-row items-start sm:items-center justify-between p-6 gap-4">
                        <div class="space-y-1.5 w-full sm:w-auto">
                            <span class="inline-block bg-brand-primary/10 text-brand-primary border border-brand-primary/25 text-[8px] px-2.5 py-0.5 rounded font-bold uppercase tracking-wider">
                                <?= e($latestTicket['kategori']) ?> - <?= e($latestTicket['nama_jenis']) ?>
                            </span>
                            <h3 class="text-sm font-bold tracking-tight sm:text-base"><?= e($latestTicket['nama_konser']) ?></h3>
                            <p class="text-xs text-brand-muted">
                                <?= e(formatTanggalIndo($latestTicket['tanggal'])) ?> &bull; <?= e($latestTicket['lokasi'] ?: ($latestTicket['lokasi_tiket'] ?: 'TBA')) ?>
                            </p>
                        </div>
                        
                        <div class="w-full pt-2 sm:w-auto sm:pt-0">
                            <?php if (!empty($latestTicket['kode_unik'])): ?>
                                <a href="../eticket.php?kode=<?= urlencode($latestTicket['kode_unik']) ?>" class="inline-block w-full sm:w-auto bg-[#0F0F11] border border-gray-800 hover:border-brand-primary/40 text-white font-semibold py-2.5 px-6 rounded-xl text-xs text-center transition">
                                    Lihat QR Code &rarr;
                                </a>
                            <?php else: ?>
                                <a href="./tiket.php" class="inline-block w-full sm:w-auto bg-[#0F0F11] border border-gray-800 hover:border-brand-primary/40 text-white font-semibold py-2.5 px-6 rounded-xl text-xs text-center transition">
                                    Lihat Pesanan &rarr;
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-6 text-center space-y-2">
                        <p class="text-sm font-semibold text-gray-300">Belum ada tiket aktif</p>
                        <p class="text-xs text-brand-muted">Tiket yang baru Anda beli akan muncul di sini setelah pembayaran lunas.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- SEKSI NOTIFIKASI -->
            <div class="space-y-4">
                <h2 class="text-xs font-bold tracking-wider text-white uppercase sm:text-sm">Notifikasi Terbaru</h2>
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-5 space-y-4">
                    <?php if (!empty($notifikasiList)): ?>
                        <?php foreach ($notifikasiList as $idx => $notif): ?>
                            <div class="<?= $idx > 0 ? 'pt-3 border-t border-gray-900' : '' ?> space-y-1 text-xs">
                                <p class="font-bold <?= $idx === 0 ? 'text-white' : 'text-gray-400' ?>"><?= e($notif['tujuan'] ?: 'Informasi') ?></p>
                                <p class="text-brand-muted text-[11px] leading-relaxed"><?= e($notif['isi']) ?></p>
                                <p class="text-[9px] text-gray-600 font-medium"><?= e(timeAgoIndo($notif['dikirim_pada'])) ?></p>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="space-y-1 text-xs">
                            <p class="font-bold text-gray-400">Belum ada notifikasi</p>
                            <p class="text-brand-muted text-[11px] leading-relaxed">Pemberitahuan transaksi dan tiket Anda akan tampil di sini.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <!-- RECOMMENDATIONS -->
        <div class="pt-4 space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-extrabold tracking-tight sm:text-lg">Rekomendasi Konser Untuk Anda</h2>
                    <p class="text-xs text-brand-muted mt-0.5">Jangan sampai kehabisan slot panggung terpanas bulan ini.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <?php if (!empty($rekomendasiKonser)): ?>
                    <?php foreach ($rekomendasiKonser as $i => $konser): ?>
                        <?php
                        $poster = resolvePosterUrl($konser['poster'] ?? null);
                        $colSpanClass = ($i === 2) ? 'sm:col-span-2 lg:col-span-1' : '';
                        ?>
                        <div class="bg-[#16161a] border border-gray-900 rounded-2xl overflow-hidden group shadow-lg flex flex-col justify-between <?= $colSpanClass ?>">
                            <div>
                                <div class="relative overflow-hidden h-44">
                                    <img src="<?= e($poster) ?>" alt="<?= e($konser['nama']) ?>" class="object-cover w-full h-full transition duration-500 group-hover:scale-105">
                                    <div class="absolute inset-0 bg-gradient-to-t from-[#16161a] to-transparent z-10"></div>
                                    <?php if ($i === 0): ?>
                                        <div class="absolute top-3 left-3 bg-brand-primary text-white text-[9px] font-bold px-2.5 py-1 rounded uppercase tracking-wider z-20 shadow">Hot Event</div>
                                    <?php endif; ?>
                                </div>
                                <div class="relative z-20 p-5 space-y-2">
                                    <h3 class="text-sm font-bold truncate transition group-hover:text-brand-primary"><?= e($konser['nama']) ?></h3>
                                    <p class="text-xs text-brand-muted">
                                        <?= e(formatTanggalIndo($konser['tanggal'])) ?> &bull; <?= e($konser['lokasi'] ?: 'Lokasi TBA') ?>
                                    </p>
                                </div>
                            </div>
                            <div class="px-5 pb-5">
                                <div class="flex items-center justify-between pt-3 border-t border-gray-900">
                                    <span class="text-xs font-extrabold text-brand-primary"><?= e(formatRupiah($konser['harga_mulai'] ?? 0)) ?></span>
                                    <a href="./detail-konser.php?id=<?= (int) $konser['id'] ?>" class="text-[11px] font-bold text-white hover:text-brand-primary transition">Detail &rarr;</a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-span-full bg-[#16161a] border border-gray-900 rounded-2xl p-6 text-center text-xs text-brand-muted">
                        Belum ada konser yang tersedia saat ini.
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>

    <!-- FOOTER -->
    <footer class="border-t border-gray-900 bg-[#0F0F11] py-8 text-center text-[10px] sm:text-xs text-brand-muted">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

</body>
</html>