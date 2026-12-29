<?php
require __DIR__ . '/../../includes/app.php';

$id = (int) ($_GET['id'] ?? 0);

if (empty($_SESSION['user_id'])) {
    go("../login.php?konser=$id");
}

$role = (int) ($_SESSION['role'] ?? 1);
if ($role === 3) go('../admin/dashboard.php');
if ($role === 2) go('../panitia/dashboard.php');

$userId = (int) $_SESSION['user_id'];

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

function getInitials(string $nama): string
{
    $parts = preg_split('/\s+/', trim($nama));
    if (count($parts) >= 2) {
        return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return strtoupper(mb_substr($nama, 0, 2));
}

$user = db_one('SELECT id, nama, email, no_telp, role FROM users WHERE id = ? AND status = 1 LIMIT 1', $userId);
if (!$user) go('../logout.php');

$k = db_one('SELECT * FROM konser WHERE id = ? AND status = 1 LIMIT 1', $id);
if (!$k) go('./konser.php');

$resTiket = q('SELECT * FROM jenis_tiket WHERE konser_id = ? ORDER BY harga ASC', $id);
$tiket = $resTiket instanceof mysqli_result ? $resTiket->fetch_all(MYSQLI_ASSOC) : [];

$poster = $k['poster'] ?: 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?q=80&w=1074&auto=format&fit=crop';
if (!preg_match('#^(https?:|/|\.\./)#', $poster)) {
    $poster = '../../' . ltrim($poster, '/');
}

$rupiah = fn($h) => (float) $h > 0 ? 'IDR ' . number_format((float) $h, 0, ',', '.') : 'Gratis';
$tersedia = array_values(array_filter($tiket, fn($t) => (int) $t['tersisa'] > 0));
$pertama = $tersedia[0] ?? null;
$sisa = array_sum(array_column($tiket, 'tersisa'));

$lineup = [
    ['Senja & Cerita', 'Indie Pop', 'photo-1534528741775-53994a69daeb'],
    ['Gema Distorsi', 'Alternative Rock', 'photo-1507003211169-0a1dd7228f2d'],
    ['Nusantara Beat', 'Folk/Ethnic', 'photo-1501196354995-cbb51c65aaea'],
    ['Amerta', 'Dream Pop', 'photo-1544005313-94ddf0286df2'],
];

$initials = getInitials($user['nama']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($k['nama']) ?> - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="../../assets/js/tailwind.config.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .pilih:has(input:checked) { border: 2px solid #dc2626; }
        .pilih:has(input:checked) .bulat { border: 2px solid #dc2626; }
        .pilih:has(input:checked) .bulat::after {
            content: '';
            width: 8px;
            height: 8px;
            border-radius: 99px;
            background: #dc2626;
        }
    </style>
</head>
<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex flex-col justify-between pb-24 md:pb-0">

    <!-- NAVBAR -->
    <nav class="border-b border-gray-900 bg-[#0F0F11]/90 backdrop-blur-md sticky top-0 z-50">
        <div class="flex items-center justify-between h-16 sm:h-20 px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
            <a href="../../index.php" class="flex items-center gap-2.5">
                <img src="../../assets/img/logo.png" alt="Logo KanvasSuara" class="object-contain w-7 h-7 sm:w-8 sm:h-8">
                <span class="text-xs sm:text-lg font-bold tracking-widest text-white">KANVAS<span class="text-brand-primary">SUARA</span></span>
            </a>
            <div class="hidden md:flex items-center gap-6 text-xs font-semibold text-gray-400">
                <a href="./dashboard.php" class="transition hover:text-white">Dashboard</a>
                <a href="./tiket.php" class="transition hover:text-white whitespace-nowrap">Tiket & Riwayat</a>
                <a href="./konser.php" class="transition hover:text-white whitespace-nowrap">Jelajah Konser</a>
                <a href="./profile.php" class="w-8 h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[10px] font-bold"><?= e($initials) ?></a>
            </div>
            <div class="flex items-center gap-2 md:hidden">
                <a href="./profile.php" class="w-8 h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[10px] font-bold"><?= e($initials) ?></a>
                <button type="button" onclick="document.getElementById('userMobileMenu').classList.toggle('hidden')" class="w-9 h-9 rounded-xl bg-white/5 border border-white/10 flex items-center justify-center text-gray-300">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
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

    <!-- STEP PROGRESS: 1 DETAIL -> 2 DATA PEMESAN -> 3 PEMBAYARAN -->
    <div class="w-full max-w-6xl px-4 pt-6 sm:pt-8 mx-auto">
        <div class="flex items-center justify-between max-w-xl pb-2 mx-auto text-[10px] sm:text-xs font-bold tracking-wider uppercase text-gray-500">
            <div class="flex items-center gap-1.5 sm:gap-2 text-white">
                <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-brand-primary flex items-center justify-center text-[9px] sm:text-[10px] text-white shadow-lg shadow-brand-primary/20">1</span>
                <span>Detail</span>
            </div>
            <div class="flex-grow h-0.5 bg-gray-800 mx-2 sm:mx-4"></div>
            <div class="flex items-center gap-1.5 sm:gap-2 text-gray-500">
                <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-white/5 border border-gray-800 flex items-center justify-center text-[9px] sm:text-[10px]">2</span>
                <span>Data Pemesan</span>
            </div>
            <div class="flex-grow h-0.5 bg-gray-800 mx-2 sm:mx-4"></div>
            <div class="flex items-center gap-1.5 sm:gap-2 text-gray-500">
                <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-white/5 border border-gray-800 flex items-center justify-center text-[9px] sm:text-[10px]">3</span>
                <span>Pembayaran</span>
            </div>
        </div>
    </div>

    <!-- FORM KE STEP 2: CHECKOUT / DATA PEMESAN -->
    <form action="./checkout.php" method="GET" class="flex-grow w-full px-4 py-6 mx-auto space-y-8 max-w-7xl sm:px-6 lg:px-8">
        <input type="hidden" name="konser" value="<?= $id ?>">

        <!-- HERO POSTER -->
        <div class="relative h-[180px] sm:h-[240px] md:h-[380px] rounded-2xl sm:rounded-3xl overflow-hidden shadow-2xl border border-gray-900">
            <img src="<?= e($poster) ?>" alt="<?= e($k['nama']) ?>" class="object-cover w-full h-full">
            <div class="absolute inset-0 bg-gradient-to-t from-[#0F0F11] via-[#0F0F11]/40 to-transparent"></div>
            <div class="absolute z-20 max-w-2xl space-y-2 bottom-4 left-4 sm:bottom-5 sm:left-5 md:bottom-8 md:left-8 right-4">
                <span class="bg-brand-primary text-white text-[8px] md:text-[10px] font-bold px-2.5 py-0.5 rounded-full uppercase tracking-wider shadow">
                    <?= e(ucfirst($k['kategori'] ?: 'Event')) ?>
                </span>
                <h1 class="text-lg sm:text-xl md:text-3xl font-extrabold leading-tight tracking-tight text-white"><?= e($k['nama']) ?></h1>
            </div>
        </div>

        <div class="grid items-start grid-cols-1 gap-6 sm:gap-8 lg:grid-cols-3">
            <!-- KIRI: DESKRIPSI & LINEUP -->
            <div class="order-2 space-y-6 sm:space-y-8 lg:col-span-2 lg:order-1">
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-5 sm:p-6 space-y-3">
                    <h2 class="text-xs font-bold tracking-wider uppercase text-brand-primary">Deskripsi Konser</h2>
                    <p class="text-xs leading-relaxed text-brand-muted"><?= nl2br(e($k['deskripsi'])) ?></p>
                </div>

                <div class="space-y-4">
                    <h2 class="text-xs font-bold tracking-wider text-white uppercase">Line-Up Pengisi Acara</h2>
                    <div class="grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-4">
                        <?php foreach ($lineup as [$nama, $genre, $foto]): ?>
                            <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-4 text-center space-y-2">
                                <div class="w-12 h-12 mx-auto overflow-hidden border border-gray-800 rounded-full">
                                    <img src="https://images.unsplash.com/<?= e($foto) ?>?q=80&w=200&auto=format&fit=crop" alt="<?= e($nama) ?>" class="object-cover w-full h-full">
                                </div>
                                <div>
                                    <p class="text-xs font-bold truncate"><?= e($nama) ?></p>
                                    <p class="text-[9px] text-brand-muted"><?= e($genre) ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- KANAN: PILIH KATEGORI TIKET + LOKASI -->
            <div class="order-1 space-y-5 sm:space-y-6 lg:order-2">
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xs font-bold tracking-wider text-white uppercase">1. Pilih Kategori Tiket</h2>
                        <span class="text-[9px] text-brand-primary font-bold animate-pulse">Sisa <?= (int) $sisa ?> Tiket</span>
                    </div>
                    <div class="space-y-2.5">
                        <?php if (!empty($tiket)): ?>
                            <?php foreach ($tiket as $t): ?>
                                <?php $habis = (int) $t['tersisa'] <= 0; ?>
                                <label class="pilih relative bg-[#16161a] border border-gray-900 hover:border-gray-800 rounded-2xl p-4 flex justify-between items-center cursor-pointer transition <?= $habis ? 'opacity-50 cursor-not-allowed' : '' ?>">
                                    <input type="radio" name="ticket_category" value="<?= (int) $t['id'] ?>"
                                        data-harga="<?= e($rupiah($t['harga'])) ?>" class="hidden"
                                        <?= $habis ? 'disabled' : '' ?>
                                        <?= $pertama && $t['id'] == $pertama['id'] ? 'checked' : '' ?> required>
                                    <div class="space-y-1">
                                        <p class="text-xs font-bold text-white"><?= e($t['nama_jenis']) ?></p>
                                        <p class="text-[9px] text-brand-muted"><?= $habis ? 'Tiket habis' : e($t['lokasi']) ?></p>
                                        <p class="text-xs font-extrabold text-brand-primary mt-0.5"><?= e($rupiah($t['harga'])) ?></p>
                                    </div>
                                    <div class="bulat flex items-center justify-center w-4 h-4 border border-gray-700 rounded-full"></div>
                                </label>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-4 text-xs text-brand-muted text-center">
                                Belum ada kategori tiket untuk konser ini.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Detail Lokasi -->
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-5 space-y-3">
                    <h2 class="text-xs font-bold tracking-wider text-white uppercase">Detail Lokasi</h2>
                    <div class="space-y-2 text-[10px] text-brand-muted">
                        <p class="font-bold text-white"><?= e(formatTanggalIndo($k['tanggal'])) ?></p>
                        <p><?= e($k['alamat'] ?: ($k['lokasi'] ?: ($tiket[0]['lokasi'] ?? 'Lokasi menyusul'))) ?></p>
                    </div>
                </div>

                <!-- Tombol Desktop -->
                <div class="hidden pt-2 md:block">
                    <button type="submit" <?= $pertama ? '' : 'disabled' ?>
                        class="w-full text-center bg-brand-primary hover:bg-opacity-95 text-white font-bold py-3.5 rounded-xl text-xs tracking-wider uppercase transition shadow-lg shadow-brand-primary/15 disabled:opacity-40 disabled:cursor-not-allowed">
                        Lanjut ke Data Pemesan &rarr;
                    </button>
                </div>
            </div>
        </div>

        <!-- BAR BAWAH MOBILE -->
        <div class="md:hidden fixed bottom-0 inset-x-0 bg-[#16161a]/95 backdrop-blur-md border-t border-gray-800 p-3.5 sm:p-4 z-50 flex items-center justify-between gap-4">
            <div class="space-y-0.5">
                <span class="text-[9px] uppercase tracking-wider text-gray-400">Harga Tiket</span>
                <p id="total" class="text-sm font-black leading-none text-brand-primary">
                    <?= $pertama ? e($rupiah($pertama['harga'])) : '-' ?>
                </p>
            </div>
            <button type="submit" <?= $pertama ? '' : 'disabled' ?>
                class="flex-grow max-w-[200px] bg-brand-primary text-white text-xs font-bold py-3.5 px-4 rounded-xl text-center uppercase tracking-wider shadow-lg transition disabled:opacity-40 disabled:cursor-not-allowed">
                Lanjut &rarr;
            </button>
        </div>
    </form>

    <footer class="border-t border-gray-900 bg-[#0F0F11] py-6 sm:py-8 text-center text-[10px] sm:text-xs text-brand-muted">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <script>
        const totalEl = document.getElementById('total');
        document.querySelectorAll('[data-harga]').forEach(r => {
            r.addEventListener('change', () => {
                if (totalEl) totalEl.textContent = r.dataset.harga;
            });
        });
    </script>
</body>
</html>