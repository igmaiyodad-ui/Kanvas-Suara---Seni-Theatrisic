<?php
require __DIR__ . '/../../includes/app.php';

if (empty($_SESSION['user_id'])) {
    go('../login.php');
}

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

function formatTanggalSingkat(?string $dateStr): string
{
    if (!$dateStr) return '-';
    $bulan = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
    ];
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)];
}

function formatHargaSingkat($angka): string
{
    $num = (float) $angka;
    if ($num <= 0) return 'Gratis';
    if ($num >= 1000000) {
        return 'IDR ' . rtrim(rtrim(number_format($num / 1000000, 1, '.', ''), '0'), '.') . 'JT';
    }
    if ($num >= 1000) {
        return 'IDR ' . rtrim(rtrim(number_format($num / 1000, 1, '.', ''), '0'), '.') . 'K';
    }
    return 'IDR ' . number_format($num, 0, ',', '.');
}

function getInitials(string $nama): string
{
    $parts = preg_split('/\s+/', trim($nama));
    if (count($parts) >= 2) {
        return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return strtoupper(mb_substr($nama, 0, 2));
}

function resolvePosterUrl(?string $poster, string $fallback): string
{
    if (!$poster) return $fallback;
    if (preg_match('#^(https?:|/|\.\./)#', $poster)) return $poster;
    return '../../' . ltrim($poster, '/');
}

function normalizeKategori(?string $kategori): string
{
    $k = strtolower(trim((string) $kategori));
    $k = str_replace(['seni-rupa', 'seni_rupa', 'senirupa'], 'seni rupa', $k);
    return $k;
}

// 1. Data user login
$user = db_one('SELECT id, nama, email, role FROM users WHERE id = ? AND status = 1 LIMIT 1', $userId);
if (!$user) {
    go('../logout.php');
}
$initials = getInitials($user['nama']);

// 2. Parameter awal (opsional jika diakses lewat URL)
$q = trim($_GET['q'] ?? '');
$kategoriFilter = normalizeKategori($_GET['kategori'] ?? '');

// 3. Daftar kategori wajib + gabungan kategori unik dari database
$kategoriWajib = [
    'teater'    => 'Teater',
    'tari'      => 'Tari',
    'seni rupa' => 'Seni Rupa',
    'psm'       => 'PSM',
    'musik'     => 'Musik',
];

$kategoriRows = db_all('SELECT DISTINCT kategori FROM konser WHERE status = 1 AND kategori IS NOT NULL AND TRIM(kategori) != ""');
foreach ($kategoriRows as $row) {
    $katDb = normalizeKategori($row['kategori']);
    if ($katDb !== '' && !isset($kategoriWajib[$katDb])) {
        $kategoriWajib[$katDb] = ucwords($katDb);
    }
}

// 4. Ambil semua konser aktif untuk difilter langsung di sisi klien
$daftarKonser = db_all(
    'SELECT k.id, k.nama, k.tanggal, k.lokasi, k.alamat, k.kategori, k.poster, k.deskripsi,
            (SELECT MIN(jt.harga) FROM jenis_tiket jt WHERE jt.konser_id = k.id) AS harga_mulai
     FROM konser k
     WHERE k.status = 1
     ORDER BY k.tanggal ASC'
);

$defaultPoster = 'https://images.unsplash.com/photo-1459749411175-04bf5292ceea?q=80&w=1470&auto=format&fit=crop';
$defaultCardPoster = 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?q=80&w=1074&auto=format&fit=crop';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jelajahi Konser - KanvasSuara</title>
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
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex flex-col justify-between">

    <!-- NAV BAR -->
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

    <main class="flex-grow w-full px-4 py-6 mx-auto space-y-8 max-w-7xl sm:px-6 lg:px-8">
        
        <!-- FEATURED HERO BANNER (Dinamis mengikuti hasil filter) -->
        <div id="hero-banner" class="relative rounded-2xl md:rounded-3xl overflow-hidden h-[180px] md:h-[350px] shadow-2xl border border-gray-900 group <?= empty($daftarKonser) ? 'hidden' : '' ?>">
            <img id="hero-poster" src="<?= e(resolvePosterUrl($daftarKonser[0]['poster'] ?? null, $defaultPoster)) ?>" alt="Highlight Event" class="w-full h-full object-cover group-hover:scale-[1.01] transition duration-700">
            <div class="absolute inset-0 bg-gradient-to-t from-[#0F0F11] via-[#0F0F11]/50 to-transparent"></div>
            
            <div class="absolute bottom-4 left-4 md:bottom-8 md:left-8 right-4 space-y-1.5 md:space-y-3 z-20">
                <div class="inline-flex items-center bg-brand-primary/20 border border-brand-primary/30 text-brand-primary text-[8px] md:text-[9px] font-extrabold px-2 py-0.5 rounded-full uppercase tracking-wider">
                    Highlight Event
                </div>
                <h2 id="hero-title" class="text-base font-extrabold tracking-tight text-white md:text-3xl line-clamp-1">
                    <?= e($daftarKonser[0]['nama'] ?? '') ?>
                </h2>
                <div class="flex items-center gap-3 pt-1">
                    <span id="hero-price" class="text-[10px] md:text-xs font-bold text-gray-200">
                        <?= e(formatHargaSingkat($daftarKonser[0]['harga_mulai'] ?? 0)) ?>
                    </span>
                    <a id="hero-link" href="./detail-konser.php?id=<?= (int) ($daftarKonser[0]['id'] ?? 0) ?>" class="bg-brand-primary hover:bg-opacity-95 text-white font-bold py-1.5 px-3 md:py-2 md:px-4 rounded-lg text-[9px] md:text-[10px] tracking-wider uppercase transition">
                        Beli &rarr;
                    </a>
                </div>
            </div>
        </div>

        <!-- SEARCH & FILTER BAR (Real-time tanpa refresh) -->
        <div class="pb-5 space-y-4 border-b border-gray-900">
            <div class="relative w-full">
                <input
                    type="text"
                    id="search-input"
                    value="<?= e($q) ?>"
                    placeholder="Cari konser atau lokasi..."
                    autocomplete="off"
                    class="w-full bg-[#16161a] border border-gray-800 focus:border-brand-primary rounded-xl pl-10 pr-4 py-3 text-xs outline-none transition text-white placeholder-gray-500"
                >
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-gray-500 absolute left-3.5 top-3.5 pointer-events-none">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.637 10.636Z" />
                </svg>
            </div>

            <!-- Kategori Filter (Real-time) -->
            <div id="category-bar" class="flex items-center gap-2 px-4 pb-1 -mx-4 overflow-x-auto no-scrollbar md:mx-0 md:px-0">
                <button
                    type="button"
                    data-category=""
                    class="cat-btn px-4 py-2 text-xs font-bold transition rounded-lg shrink-0 <?= $kategoriFilter === '' ? 'bg-brand-primary text-white' : 'bg-[#16161a] border border-gray-800 text-gray-400 hover:text-white' ?>"
                >
                    Semua
                </button>
                <?php foreach ($kategoriWajib as $katValue => $katLabel): ?>
                    <button
                        type="button"
                        data-category="<?= e($katValue) ?>"
                        class="cat-btn px-4 py-2 rounded-lg text-xs font-bold transition shrink-0 <?= $kategoriFilter === $katValue ? 'bg-brand-primary text-white' : 'bg-[#16161a] border border-gray-800 text-gray-400 hover:text-white' ?>"
                    >
                        <?= e($katLabel) ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- GRID KONSER -->
        <div class="space-y-4">
            <h3 class="text-[10px] font-bold uppercase tracking-widest text-brand-primary">Event Mendatang</h3>
            
            <div id="konser-grid" class="grid grid-cols-2 gap-3 md:grid-cols-2 lg:grid-cols-3 md:gap-6">
                <?php foreach ($daftarKonser as $i => $konser): ?>
                    <?php
                    $poster = resolvePosterUrl($konser['poster'] ?? null, $defaultCardPoster);
                    $lokasiTampil = $konser['lokasi'] ?: ($konser['kategori'] ? ucfirst($konser['kategori']) : 'TBA');
                    $kategoriNorm = normalizeKategori($konser['kategori'] ?? '');
                    $searchText = strtolower($konser['nama'] . ' ' . ($konser['lokasi'] ?? '') . ' ' . ($konser['alamat'] ?? '') . ' ' . ($konser['deskripsi'] ?? '') . ' ' . $kategoriNorm);
                    ?>
                    <div
                        class="konser-card bg-[#16161a] border border-gray-900 hover:border-brand-primary/30 rounded-2xl overflow-hidden group shadow-lg flex flex-col justify-between transition-all duration-300"
                        data-kategori="<?= e($kategoriNorm) ?>"
                        data-search="<?= e($searchText) ?>"
                        data-id="<?= (int) $konser['id'] ?>"
                        data-nama="<?= e($konser['nama']) ?>"
                        data-poster="<?= e($poster) ?>"
                        data-harga="<?= e(formatHargaSingkat($konser['harga_mulai'] ?? 0)) ?>"
                    >
                        <div class="relative overflow-hidden h-28 md:h-48 shrink-0">
                            <img src="<?= e($poster) ?>" alt="<?= e($konser['nama']) ?>" class="object-cover w-full h-full transition duration-500 group-hover:scale-105">
                            <div class="absolute inset-0 bg-gradient-to-t from-[#16161a] to-transparent z-10"></div>
                            <div class="hot-badge absolute top-2 left-2 bg-brand-primary text-white text-[7px] md:text-[9px] font-bold px-2 py-0.5 rounded uppercase tracking-wider z-20 shadow <?= $i === 0 ? '' : 'hidden' ?>">Hot</div>
                        </div>
                        <div class="relative z-20 flex flex-col justify-between flex-grow gap-3 p-3 md:p-5">
                            <div class="space-y-1">
                                <h3 class="text-xs font-extrabold leading-tight transition md:text-sm group-hover:text-brand-primary line-clamp-1">
                                    <?= e($konser['nama']) ?>
                                </h3>
                                <p class="text-[9px] md:text-[10px] text-brand-muted truncate">
                                    <?= e(formatTanggalSingkat($konser['tanggal'])) ?> &bull; <?= e($lokasiTampil) ?>
                                </p>
                            </div>
                            <div class="flex flex-col gap-2 pt-2 border-t border-gray-900 md:flex-row md:justify-between md:items-center">
                                <span class="text-brand-primary text-[10px] md:text-xs font-black">
                                    <?= e(formatHargaSingkat($konser['harga_mulai'] ?? 0)) ?>
                                </span>
                                <a href="./detail-konser.php?id=<?= (int) $konser['id'] ?>" class="w-full md:w-auto text-center bg-[#0F0F11] border border-gray-800 hover:bg-brand-primary hover:border-transparent text-white font-bold py-1.5 px-2 md:px-3 rounded-lg text-[8px] md:text-[9px] uppercase tracking-wider transition">
                                    Pesan
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Empty State -->
            <div id="empty-state" class="bg-[#16161a] border border-gray-900 rounded-2xl p-8 text-center space-y-3 <?= empty($daftarKonser) ? '' : 'hidden' ?>">
                <p class="text-sm font-bold text-gray-300">Konser tidak ditemukan</p>
                <p class="text-xs text-brand-muted">Belum ada event untuk kategori ini atau coba ubah kata kunci pencarian.</p>
                <div class="pt-2">
                    <button type="button" id="reset-filter-btn" class="inline-block bg-brand-primary hover:bg-opacity-95 text-white font-bold py-2 px-5 rounded-xl text-xs uppercase tracking-wider transition">
                        Tampilkan Semua
                    </button>
                </div>
            </div>
        </div>

    </main>

    <footer class="border-t border-gray-900 bg-[#0F0F11] py-8 text-center text-[10px] sm:text-xs text-brand-muted">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('search-input');
            const categoryBtns = document.querySelectorAll('.cat-btn');
            const cards = Array.from(document.querySelectorAll('.konser-card'));
            const emptyState = document.getElementById('empty-state');
            const resetBtn = document.getElementById('reset-filter-btn');
            const heroBanner = document.getElementById('hero-banner');
            const heroPoster = document.getElementById('hero-poster');
            const heroTitle = document.getElementById('hero-title');
            const heroPrice = document.getElementById('hero-price');
            const heroLink = document.getElementById('hero-link');

            let activeCategory = <?= json_encode($kategoriFilter) ?>;

            function setActiveButtonStyle(catValue) {
                categoryBtns.forEach(btn => {
                    const isActive = btn.dataset.category === catValue;
                    if (isActive) {
                        btn.className = 'cat-btn px-4 py-2 text-xs font-bold transition rounded-lg shrink-0 bg-brand-primary text-white';
                    } else {
                        btn.className = 'cat-btn px-4 py-2 rounded-lg text-xs font-bold transition shrink-0 bg-[#16161a] border border-gray-800 text-gray-400 hover:text-white';
                    }
                });
            }

            function filterKonser() {
                const keyword = searchInput.value.trim().toLowerCase();
                let visibleCards = [];

                cards.forEach(card => {
                    const matchCategory = !activeCategory || card.dataset.kategori === activeCategory;
                    const matchSearch = !keyword || card.dataset.search.includes(keyword);

                    if (matchCategory && matchSearch) {
                        card.classList.remove('hidden');
                        visibleCards.push(card);
                    } else {
                        card.classList.add('hidden');
                    }
                });

                // Atur badge HOT hanya pada kartu pertama yang tampil
                cards.forEach(c => {
                    const badge = c.querySelector('.hot-badge');
                    if (badge) badge.classList.add('hidden');
                });
                if (visibleCards.length > 0) {
                    const firstBadge = visibleCards[0].querySelector('.hot-badge');
                    if (firstBadge) firstBadge.classList.remove('hidden');

                    // Update Hero Banner sesuai kartu pertama yang cocok
                    const first = visibleCards[0];
                    heroBanner.classList.remove('hidden');
                    heroPoster.src = first.dataset.poster;
                    heroTitle.textContent = first.dataset.nama;
                    heroPrice.textContent = first.dataset.harga;
                    heroLink.href = './detail-konser.php?id=' + encodeURIComponent(first.dataset.id);
                } else {
                    heroBanner.classList.add('hidden');
                }

                // Tampilkan / sembunyikan empty state
                emptyState.classList.toggle('hidden', visibleCards.length > 0);
            }

            // Event saat mengetik pencarian
            searchInput.addEventListener('input', filterKonser);

            // Event saat klik tombol kategori
            categoryBtns.forEach(btn => {
                btn.addEventListener('click', function () {
                    activeCategory = this.dataset.category;
                    setActiveButtonStyle(activeCategory);
                    filterKonser();
                });
            });

            // Tombol reset filter
            resetBtn.addEventListener('click', function () {
                searchInput.value = '';
                activeCategory = '';
                setActiveButtonStyle('');
                filterKonser();
            });

            // Terapkan filter awal jika URL membawa ?q= atau ?kategori=
            if (activeCategory || searchInput.value.trim() !== '') {
                setActiveButtonStyle(activeCategory);
                filterKonser();
            }
        });
    </script>

</body>
</html>