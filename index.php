<?php
require __DIR__ . '/includes/app.php';

// LOGOUT
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    $uid = $_SESSION['user_id'] ?? null;
    if ($uid) {
        q('UPDATE users SET remember_token = NULL WHERE id = ?', (int) $uid);
    }

    if (isset($_COOKIE['remember_user'])) {
        setcookie('remember_user', '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }

    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p["path"], $p["domain"], $p["secure"], $p["httponly"]);
    }
    session_destroy();

<<<<<<< HEAD
    go('index.php');
}

// Ambil daftar konser aktif
$result = $conn->query("SELECT * FROM konser WHERE status = 1 ORDER BY tanggal ASC");
$events = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

// Ambil event untuk Spotlight (prioritaskan ID 1 atau event pertama)
$spotlight = null;
foreach ($events as $ev) {
    if ((int) $ev['id'] === 1) {
        $spotlight = $ev;
        break;
    }
=======
// KONEKSI DATABASE (SUPABASE / POSTGRESQL)
$db_host = getenv('DB_HOST') ?: 'aws-1-ap-southeast-1.pooler.supabase.com';
$db_user = getenv('DB_USER') ?: 'postgres.lklxwtthqahgraaxkxgr';
$db_pass = getenv('DB_PASS') ?: '';
$db_name = getenv('DB_NAME') ?: 'postgres';
$db_port = (int)(getenv('DB_PORT') ?: 5432);

$events = [];
$db_error = null;

try {
    $dsn = "pgsql:host=$db_host;port=$db_port;dbname=$db_name;sslmode=require";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5, // Agar health check tidak hang
    ]);

    $stmt = $pdo->query("SELECT * FROM konser WHERE status = 1 ORDER BY tanggal ASC");
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $db_error = "Koneksi database gagal: " . $e->getMessage();
>>>>>>> 79e5d509cd6218493cd51fd451934977df78b927
}
if (!$spotlight && !empty($events)) {
    $spotlight = $events[0];
}

$spotlightId = $spotlight ? (int) $spotlight['id'] : 1;
$isLoggedIn  = !empty($_SESSION['user_id']);
$detailUrlSpotlight = $isLoggedIn
    ? 'pages/user/detail-konser.php?id=' . $spotlightId
    : 'pages/login.php?konser=' . $spotlightId;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KanvasSuara - Platform Tiket Pertunjukan Seni</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af' } } } }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .hidden-event { display: none !important; }
        .via-brand-dark {
            --tw-gradient-to: rgb(127 29 29 / 0);
            --tw-gradient-stops: var(--tw-gradient-from), rgb(127 29 29 / 0.35), var(--tw-gradient-to);
        }
    </style>
</head>
<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex flex-col justify-between">

    <div>
        <!-- NAVBAR -->
        <nav class="sticky top-0 z-50 border-b border-gray-900 bg-[#0F0F11]/90 backdrop-blur-md">
            <div class="flex items-center justify-between h-20 px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
                <a href="index.php" class="flex items-center gap-3 group">
                    <span class="text-sm font-bold tracking-widest text-white transition sm:text-lg group-hover:text-gray-200">
                        KANVAS<span class="text-brand-primary">SUARA</span>
                    </span>
                </a>
                <div class="flex items-center gap-3 sm:gap-4">
                    <?php if ($isLoggedIn): ?>
                        <span class="text-xs font-semibold text-gray-300">
                            Halo, <span class="text-brand-primary"><?= e($_SESSION['nama'] ?? 'User') ?></span>
                        </span>
                        <?php if ((int) ($_SESSION['role'] ?? 1) === 3): ?>
                            <a href="pages/admin/dashboard.php" class="px-4 py-2.5 text-xs font-bold text-white bg-white/10 hover:bg-white/15 rounded-xl transition">Dashboard</a>
                        <?php elseif ((int) ($_SESSION['role'] ?? 1) === 2): ?>
                            <a href="pages/panitia/dashboard.php" class="px-4 py-2.5 text-xs font-bold text-white bg-white/10 hover:bg-white/15 rounded-xl transition">Dashboard</a>
                        <?php else: ?>
                            <a href="pages/user/dashboard.php" class="px-4 py-2.5 text-xs font-bold text-white bg-white/10 hover:bg-white/15 rounded-xl transition">Dashboard</a>
                        <?php endif; ?>
                        <a href="index.php?action=logout" class="px-4 py-2.5 text-xs font-bold text-red-400 transition border border-red-500/30 bg-red-500/10 hover:bg-red-500/20 rounded-xl">Keluar</a>
                    <?php else: ?>
                        <a href="pages/login.php" class="text-xs font-bold text-gray-400 transition hover:text-white px-3 sm:px-4 py-2.5">Masuk</a>
                        <a href="pages/register.php" class="px-4 py-2.5 text-xs font-bold text-white transition rounded-xl bg-brand-primary hover:bg-opacity-95 shadow-lg shadow-brand-primary/10">Registrasi</a>
                    <?php endif; ?>
                </div>
            </div>
        </nav>

        <main class="px-4 py-10 mx-auto space-y-16 max-w-7xl sm:px-6 lg:px-8">

            <!-- SPOTLIGHT -->
            <section class="space-y-4">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-brand-primary animate-ping"></span>
                    <span class="text-[10px] tracking-widest text-brand-primary font-bold uppercase">Spotlight Utama Pekan Ini</span>
                </div>

                <div class="relative flex flex-col justify-end w-full p-6 overflow-hidden border border-gray-900 rounded-3xl bg-gradient-to-br from-brand-primary/30 via-brand-dark to-black min-h-[350px] md:min-h-[420px] md:p-10 lg:p-12 shadow-2xl group">
                    <div class="absolute inset-0 transition duration-700 ease-out bg-center bg-cover select-none opacity-40 mix-blend-luminosity group-hover:scale-105"
                         style="background-image: url('<?= e($spotlight['poster'] ?? 'https://images.unsplash.com/photo-1465847899084-d164df4dedc6?q=80&w=1200&auto=format&fit=crop') ?>');"></div>
                    <div class="absolute inset-0 bg-gradient-to-t from-[#0F0F11] via-[#0F0F11]/60 to-transparent"></div>

                    <div class="relative z-10 max-w-2xl space-y-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="bg-brand-primary text-white text-[9px] px-2.5 py-0.5 rounded font-extrabold uppercase tracking-widest shadow-md">MEGA CONCERT</span>
                            <span class="px-2.5 py-0.5 text-[9px] font-bold border rounded bg-amber-500/10 text-amber-400 border-amber-500/25">Tiket Presale Segera Habis!</span>
                        </div>
                        <h2 class="text-3xl font-extrabold leading-tight tracking-tight text-white md:text-5xl">
                            <?= e($spotlight['nama'] ?? 'Simfoni Distorsi Kontemporer: Gema Suara Mahasiswa') ?>
                        </h2>
                        <p class="max-w-xl text-xs leading-relaxed md:text-sm text-brand-muted">
                            <?= e($spotlight['deskripsi'] ?? 'Kolaborasi epik pertunjukan musik distorsi modern berpadu aransemen orkestra megah. Menghadirkan bintang tamu band nasional ternama yang dikurasi langsung oleh divisi musik KanvasSuara.') ?>
                        </p>
                        <div class="flex flex-col gap-4 pt-2 sm:flex-row sm:items-center md:gap-8">
                            <div class="flex gap-4 text-xs font-medium text-white">
                                <span class="flex items-center gap-1">
                                    📅 <?= e($spotlight ? date('d M Y', strtotime($spotlight['tanggal'])) : '15 Nov 2026') ?>
                                </span>
                                <span>
                                    📍 <?= e($spotlight['lokasi'] ?? 'Selasar Budaya Hall') ?>
                                </span>
                            </div>
                            <a href="<?= e($detailUrlSpotlight) ?>" class="inline-flex items-center justify-center bg-brand-primary hover:bg-opacity-95 text-white text-xs font-extrabold px-6 py-3.5 rounded-xl transition transform hover:-translate-y-0.5 duration-200 shadow-lg shadow-brand-primary/20">
                                <?= $isLoggedIn ? 'Amankan Tiket Sekarang →' : 'Login untuk Pesan Tiket →' ?>
                            </a>
                        </div>
                    </div>
                </div>
            </section>

            <!-- EVENT LAINNYA -->
            <section class="space-y-6">
                <div class="flex items-center justify-between pb-4 border-b border-gray-900">
                    <h3 class="text-lg font-bold tracking-wide">Temukan Pertunjukan Seni Lainnya</h3>
                </div>

                <div id="event-container" class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
<<<<<<< HEAD
                    <?php if (!empty($events)): ?>
                        <?php foreach ($events as $event): ?>
                            <?php
                            $detailUrl = $isLoggedIn
                                ? 'pages/user/detail-konser.php?id=' . (int) $event['id']
                                : 'pages/login.php?konser=' . (int) $event['id'];
                            ?>
                            <div class="event-card bg-[#16161a] border border-gray-900 hover:border-brand-primary/35 rounded-2xl p-5 transition duration-300 flex flex-col justify-between space-y-4 group">
                                <div class="space-y-3">
                                    <div class="relative overflow-hidden border aspect-video rounded-xl bg-gray-950 border-gray-800">
                                        <img src="<?= !empty($event['poster']) ? e($event['poster']) : 'https://images.unsplash.com/photo-1507676184212-d03ab07a01bf?q=80&w=600&auto=format&fit=crop' ?>"
                                             alt="<?= e($event['nama']) ?>"
                                             class="object-cover w-full h-full transition duration-500 group-hover:scale-105">
                                        <div class="absolute inset-0 bg-gradient-to-t from-black/50 to-transparent"></div>
                                    </div>
                                    <div class="flex gap-2">
                                        <span class="px-2 py-0.5 text-[9px] font-bold tracking-wider text-gray-300 uppercase bg-gray-800 border border-gray-700 rounded">Acara Terdaftar</span>
                                        <span class="px-2 py-0.5 text-[9px] font-bold rounded bg-brand-primary/10 text-brand-primary">
                                            <?= date("d M Y", strtotime($event['tanggal'])) ?>
                                        </span>
                                    </div>
                                    <h4 class="text-base font-bold tracking-tight text-white transition group-hover:text-brand-primary">
                                        <?= e($event['nama']) ?>
                                    </h4>
                                    <p class="text-xs line-clamp-2 text-brand-muted">
                                        <?= e($event['deskripsi']) ?>
                                    </p>
=======
                    <?php if ($db_error): ?>
                        <div class="p-10 text-center border border-red-500/30 col-span-full rounded-2xl bg-red-500/10">
                            <p class="text-sm font-medium text-red-400"><?= htmlspecialchars($db_error) ?></p>
                        </div>
                    <?php elseif (!empty($events)): ?>
                        <?php foreach ($events as $event): ?>
                        <div class="event-card bg-[#16161a] border border-gray-900 hover:border-brand-primary/35 rounded-2xl p-5 transition duration-300 flex flex-col justify-between space-y-4 group">
                            <div class="space-y-3">
                                <div class="relative overflow-hidden border aspect-video rounded-xl bg-gray-950 border-gray-800">
                                    <img src="<?= !empty($event['poster']) ? htmlspecialchars($event['poster']) : 'https://images.unsplash.com/photo-1507676184212-d03ab07a01bf?q=80&w=600&auto=format&fit=crop' ?>"
                                         alt="<?= htmlspecialchars($event['nama']) ?>"
                                         class="object-cover w-full h-full transition duration-500 group-hover:scale-105">
                                    <div class="absolute inset-0 bg-gradient-to-t from-black/50 to-transparent"></div>
>>>>>>> 79e5d509cd6218493cd51fd451934977df78b927
                                </div>
                                <div class="flex items-center justify-between pt-4 border-t border-gray-900">
                                    <div>
                                        <p class="text-[9px] uppercase text-brand-muted">Status Event</p>
                                        <p class="text-xs font-bold text-brand-primary">Tersedia</p>
                                    </div>
                                    <a href="<?= e($detailUrl) ?>" class="px-4 py-2 text-xs font-bold text-white transition border border-gray-800 bg-[#0F0F11] hover:bg-gray-900 rounded-xl">
                                        Detail Event
                                    </a>
                                </div>
                            </div>
<<<<<<< HEAD
=======
                            <div class="flex items-center justify-between pt-4 border-t border-gray-900">
                                <div>
                                    <p class="text-[9px] uppercase text-brand-muted">Status Event</p>
                                    <p class="text-xs font-bold text-brand-primary">Tersedia</p>
                                </div>
                                <a href="pages/user/detail-konser.php?id=<?= (int) $event['id'] ?>" class="px-4 py-2 text-xs font-bold text-white transition border border-gray-800 bg-[#0F0F11] hover:bg-gray-900 rounded-xl">Detail Event</a>
                            </div>
                        </div>
>>>>>>> 79e5d509cd6218493cd51fd451934977df78b927
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="p-10 text-center border border-gray-800 border-dashed col-span-full rounded-2xl bg-gray-900/30">
                            <p class="text-sm font-medium text-gray-400">Belum ada jadwal pertunjukan seni yang tersedia saat ini.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </div>

    <!-- FOOTER -->
    <footer class="pt-12 pb-8 mt-auto border-t border-gray-900 text-xs bg-[#121215] text-brand-muted">
        <div class="grid grid-cols-1 gap-8 px-4 pb-10 mx-auto border-b border-gray-900 max-w-7xl sm:px-6 lg:px-8 md:grid-cols-3">
            <div class="space-y-3">
                <span class="text-xs font-bold tracking-widest text-white">KANVAS<span class="text-brand-primary">SUARA</span></span>
                <p class="leading-relaxed text-[11px] text-gray-400">Platform ekosistem pemesanan tiket pertunjukan seni mahasiswa yang mudah, aman, dan transparan.</p>
            </div>
            <div class="space-y-3 md:col-span-2">
                <h4 class="flex items-center gap-2 text-xs font-bold tracking-wider text-white uppercase">
                    <span>🎭</span> Tentang UKM Seni Theatrisic
                </h4>
                <p class="leading-relaxed text-[11px] text-gray-400">
                    UKM Seni Theatrisic adalah wadah eksplorasi kesenian mahasiswa yang berfokus pada pengembangan drama kontemporer, teater klasik, pertunjukan visual, dan aransemen musik panggung.
                </p>
                <div class="flex gap-4 pt-1 font-bold text-[10px] text-brand-primary">
                    <span>⚡ 15+ Produksi Aktif</span><span>•</span><span>👥 50+ Anggota Berbakat</span>
                </div>
            </div>
        </div>
        <div class="flex flex-col items-center justify-between gap-4 px-4 pt-8 mx-auto max-w-7xl sm:px-6 lg:px-8 sm:flex-row">
            <p class="text-gray-500 text-[10px]">&copy; <?= date("Y") ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
        </div>
    </footer>

</body>
<<<<<<< HEAD
</html>
=======
</html>
<?php $pdo = null; ?>
>>>>>>> 79e5d509cd6218493cd51fd451934977df78b927
