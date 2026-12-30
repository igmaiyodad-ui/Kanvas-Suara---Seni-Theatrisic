<?php
require __DIR__ . '/../../includes/app.php';

$id = (int) ($_GET['id'] ?? 0);

// Jika belum login, arahkan ke halaman login sambil menyimpan tujuan konser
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

// Ambil data user login (termasuk no_telp)
$user = db_one('SELECT id, nama, email, no_telp, role FROM users WHERE id = ? AND status = 1 LIMIT 1', $userId);
if (!$user) {
    go('../logout.php');
}

// Ambil data konser aktif sesuai ID
$k = db_one('SELECT * FROM konser WHERE id = ? AND status = 1 LIMIT 1', $id);
if (!$k) {
    go('./konser.php');
}

// Ambil daftar jenis tiket untuk konser ini
$resTiket = q('SELECT * FROM jenis_tiket WHERE konser_id = ? ORDER BY harga ASC', $id);
$tiket = $resTiket instanceof mysqli_result ? $resTiket->fetch_all(MYSQLI_ASSOC) : [];

// Poster fallback & normalisasi path lokal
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

$input = 'w-full bg-[#0F0F11] border border-gray-800 focus:border-brand-primary rounded-xl px-4 py-2.5 text-xs outline-none transition text-white placeholder-gray-600';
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
        .pilih:has(input:checked) { border: 2px solid #dc2626; }
        .pilih:has(input:checked) .bulat { border: 2px solid #dc2626; }
        .pilih:has(input:checked) .bulat::after { content: ''; width: 8px; height: 8px; border-radius: 99px; background: #dc2626; }
    </style>
</head>
<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex flex-col justify-between pb-24 md:pb-0">
    <!-- NAVBAR -->
    <nav class="border-b border-gray-900 bg-[#0F0F11]/90 backdrop-blur-md sticky top-0 z-50">
        <div class="flex items-center justify-between h-20 px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
            <div class="flex items-center gap-3">
                <a href="../../index.php" class="flex items-center gap-3 group">
                    <img src="../../assets/img/logo.png" alt="Logo KanvasSuara" class="object-contain w-8 h-8 transition duration-300 group-hover:scale-105">
                    <span class="text-sm font-bold tracking-widest text-white transition sm:text-lg group-hover:text-gray-200">
                        KANVAS<span class="text-brand-primary">SUARA</span>
                    </span>
                </a>
            </div>
            <div class="flex items-center gap-3 sm:gap-6 text-[10px] sm:text-xs font-semibold text-gray-400">
                <a href="./dashboard.php" class="transition hover:text-white">Dashboard</a>
                <a href="./tiket.php" class="transition hover:text-white whitespace-nowrap">Tiket & Riwayat</a>
                <a href="./konser.php" class="transition hover:text-white whitespace-nowrap">Jelajah Konser</a>
                <a href="./profile.php" class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[9px] sm:text-[10px] font-bold flex-shrink-0">
                    <?= e($initials) ?>
                </a>
            </div>
        </div>
    </nav>

    <!-- FORM PEMESANAN -->
    <form action="../pembayaran.php" method="GET" class="flex-grow w-full px-4 py-6 mx-auto space-y-8 max-w-7xl sm:px-6 lg:px-8">
        <input type="hidden" name="konser" value="<?= $id ?>">
        
        <!-- HERO POSTER -->
        <div class="relative h-[200px] md:h-[380px] rounded-3xl overflow-hidden shadow-2xl border border-gray-900">
            <img src="<?= e($poster) ?>" alt="<?= e($k['nama']) ?>" class="object-cover w-full h-full">
            <div class="absolute inset-0 bg-gradient-to-t from-[#0F0F11] via-[#0F0F11]/40 to-transparent"></div>
            <div class="absolute z-20 max-w-2xl space-y-2 bottom-5 left-5 md:bottom-8 md:left-8 right-5">
                <span class="bg-brand-primary text-white text-[8px] md:text-[10px] font-bold px-2.5 py-0.5 rounded-full uppercase tracking-wider shadow">
                    <?= e(ucfirst($k['kategori'] ?: 'Event')) ?>
                </span>
                <h1 class="text-xl font-extrabold leading-tight tracking-tight text-white md:text-3xl"><?= e($k['nama']) ?></h1>
            </div>
        </div>

        <div class="grid items-start grid-cols-1 gap-8 lg:grid-cols-3">
            <!-- KOLOM KIRI: DESKRIPSI & LINEUP -->
            <div class="order-2 space-y-8 lg:col-span-2 lg:order-1">
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-6 space-y-3">
                    <h2 class="text-xs font-bold tracking-wider uppercase text-brand-primary">Deskripsi Konser</h2>
                    <p class="text-xs leading-relaxed text-brand-muted"><?= nl2br(e($k['deskripsi'])) ?></p>
                </div>
                
                <div class="space-y-4">
                    <h2 class="text-xs font-bold tracking-wider text-white uppercase">Line-Up Pengisi Acara</h2>
                    <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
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

            <!-- KOLOM KANAN: PILIH TIKET, IDENTITAS, LOKASI -->
            <div class="order-1 space-y-6 lg:order-2">
                <!-- 1. Kategori Tiket -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xs font-bold tracking-wider text-white uppercase">1. Kategori Tiket</h2>
                        <span class="text-[9px] text-brand-primary font-bold animate-pulse">Sisa <?= (int) $sisa ?> Tiket</span>
                    </div>
                    <div class="space-y-2.5">
                        <?php if (!empty($tiket)): ?>
                            <?php foreach ($tiket as $t): ?>
                                <?php $habis = (int) $t['tersisa'] <= 0; ?>
                                <label class="pilih relative bg-[#16161a] border border-gray-900 hover:border-gray-800 rounded-2xl p-4 flex justify-between items-center cursor-pointer transition <?= $habis ? 'opacity-50 cursor-not-allowed' : '' ?>">
                                    <input type="radio" name="ticket_category" value="<?= (int) $t['id'] ?>" data-harga="<?= e($rupiah($t['harga'])) ?>" class="hidden" <?= $habis ? 'disabled' : '' ?> <?= $pertama && $t['id'] == $pertama['id'] ? 'checked' : '' ?> required>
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

                <!-- 2. Identitas Pengunjung -->
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-5 space-y-4">
                    <div>
                        <h2 class="text-xs font-bold tracking-wider text-white uppercase">2. Identitas Pengunjung</h2>
                        <p class="text-[9px] text-brand-muted">Isi data dasar untuk pengiriman e-ticket instan.</p>
                    </div>
                    <div class="space-y-3">
                        <div class="space-y-1">
                            <label for="nama" class="text-[9px] font-bold uppercase tracking-wider text-brand-muted">Nama Lengkap</label>
                            <input type="text" id="nama" name="nama" value="<?= e($user['nama']) ?>" placeholder="Nama sesuai KTP" required class="<?= $input ?>">
                        </div>
                        <div class="space-y-1">
                            <label for="email" class="text-[9px] font-bold uppercase tracking-wider text-brand-muted">Alamat Email</label>
                            <input type="email" id="email" name="email" value="<?= e($user['email'] ?? '') ?>" placeholder="contoh@mail.com" required class="<?= $input ?>">
                        </div>
                        <div class="space-y-1">
                            <label for="no_telp" class="text-[9px] font-bold uppercase tracking-wider text-brand-muted">Nomor WhatsApp</label>
                            <input type="tel" id="no_telp" name="no_telp" value="<?= e($user['no_telp'] ?? '') ?>" placeholder="0812xxxxxxxx" required class="<?= $input ?>">
                        </div>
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
                    <button type="submit" <?= $pertama ? '' : 'disabled' ?> class="w-full text-center bg-brand-primary hover:bg-opacity-95 text-white font-bold py-3.5 rounded-xl text-xs tracking-wider uppercase transition shadow-lg shadow-brand-primary/15 disabled:opacity-40 disabled:cursor-not-allowed">
                        Lanjutkan Pembayaran &rarr;
                    </button>
                </div>
            </div>
        </div>

        <!-- BAR BAWAH MOBILE -->
        <div class="md:hidden fixed bottom-0 inset-x-0 bg-[#16161a]/95 backdrop-blur-md border-t border-gray-800 p-4 z-50 flex items-center justify-between gap-4">
            <div class="space-y-0.5">
                <span class="text-[9px] uppercase tracking-wider text-gray-400">Total</span>
                <p id="total" class="text-sm font-black leading-none text-brand-primary">
                    <?= $pertama ? e($rupiah($pertama['harga'])) : '-' ?>
                </p>
            </div>
            <button type="submit" <?= $pertama ? '' : 'disabled' ?> class="flex-grow max-w-[200px] bg-brand-primary text-white text-xs font-bold py-3.5 px-4 rounded-xl text-center uppercase tracking-wider shadow-lg transition disabled:opacity-40 disabled:cursor-not-allowed">
                Bayar Sekarang
            </button>
        </div>
    </form>

    <footer class="border-t border-gray-900 bg-[#0F0F11] py-8 text-center text-[10px] sm:text-xs text-brand-muted">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <script>
        document.querySelectorAll('[data-harga]').forEach(r => {
            r.addEventListener('change', () => {
                document.getElementById('total').textContent = r.dataset.harga;
            });
        });
    </script>
</body>
</html>