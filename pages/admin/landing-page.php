<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 3) {
    header("Location: ../login.php");
    exit;
}
$host = "localhost";
$username = "root";
$password = "";
$database = "tiketing_konser";
$conn = new mysqli($host, $username, $password, $database);

$msg = '';
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $uid = $_SESSION['user_id'];
    $fields = ['landing_nama_kiri', 'landing_nama_kanan', 'landing_tagline', 'landing_deskripsi', 'landing_profil_judul', 'landing_profil_isi', 'landing_badge_1', 'landing_badge_2'];
    foreach ($fields as $key) {
        if (isset($_POST[$key])) {
            $value = $conn->real_escape_string($_POST[$key]);
            $conn->query("INSERT INTO pengaturan (kunci, nilai) VALUES ('$key', '$value') ON DUPLICATE KEY UPDATE nilai = '$value'");
        }
    }
    $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Memperbarui konfigurasi landing page', 'Landing Page', NOW())");
    $msg = "Landing page berhasil diperbarui!";
}

$settings = [];
$q = $conn->query("SELECT kunci, nilai FROM pengaturan");
while ($row = $q->fetch_assoc())
    $settings[$row['kunci']] = $row['nilai'];
$s = fn($key, $default = '') => htmlspecialchars($settings[$key] ?? $default);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Landing Page - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af' } } } } }</script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        @keyframes logoutScale {
            from { opacity: 0; transform: scale(0.95); }
            to   { opacity: 1; transform: scale(1); }
        }
        .logout-modal-in { animation: logoutScale 0.22s ease-out; }
    </style>
</head>

<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex overflow-x-hidden">

    <aside
        class="hidden lg:flex flex-col w-64 bg-[#0F0F11]/95 backdrop-blur-xl border-r border-white/5 min-h-screen fixed left-0 top-0 z-40">
        <div class="h-20 px-6 border-b border-white/5 flex items-center">
            <div class="border-l-2 border-red-500 pl-3">
                <p class="text-[9px] text-gray-500 uppercase tracking-widest">landing page</p>
                <p class="text-sm font-extrabold tracking-wider text-white">ADMIN</p>
            </div>
        </div>
        <nav class="flex-grow p-4 space-y-1.5">
            <a href="dashboard.php"
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl"><svg
                    class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                    </path>
                </svg>Dashboard</a>
            <a href="konser.php"
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl"><svg
                    class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4"></path>
                </svg>Kelola Event</a>
            <a href="landing-page.php"
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold transition bg-gradient-to-r from-red-600/20 to-red-800/10 text-red-400 rounded-xl border border-red-500/20"><svg
                    class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z">
                    </path>
                </svg>Edit Landing Page</a>
            <a href="users.php"
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl"><svg
                    class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z">
                    </path>
                </svg>Kelola Panitia</a>
            <a href="log.php"
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl"><svg
                    class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                    </path>
                </svg>Log Aktivitas</a>
        </nav>
        <div class="p-4 border-t border-white/5">
            <a href="#" onclick="openLogoutModal(event)"
                class="flex items-center justify-center gap-2 bg-red-950/20 border border-red-900/30 hover:bg-red-900/30 text-red-400 py-3 rounded-xl text-xs font-bold transition w-full">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1">
                    </path>
                </svg>
                Log Out
            </a>
        </div>
    </aside>

    <div class="flex flex-col flex-grow min-h-screen lg:pl-64">
        <header
            class="h-20 border-b border-white/5 bg-[#0F0F11]/80 backdrop-blur-xl sticky top-0 z-30 flex items-center justify-between px-6 lg:px-8">
            <div class="flex items-center gap-3 lg:hidden">
                <div class="border-l-2 border-red-500 pl-2">
                    <p class="text-[8px] text-gray-500 uppercase tracking-widest">Panel</p>
                    <p class="text-xs font-extrabold text-white">ADMIN</p>
                </div>
            </div>
            <div class="hidden lg:block">
                <h2 class="text-sm font-bold text-gray-400">Pusat Kendali Utama <span
                        class="text-white">Administrator</span></h2>
            </div>
        </header>

        <main class="flex-grow p-6 lg:p-8 space-y-6">
            <?php if ($msg): ?>
                <div
                    class="p-4 text-xs rounded-xl border text-green-400 border-green-500/20 bg-green-500/10 flex items-center gap-3">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <?= $msg ?>
                </div>
            <?php endif; ?>

            <div>
                <h1 class="text-2xl font-extrabold tracking-tight">Edit Konten Landing Page</h1>
                <p class="mt-1 text-xs text-brand-muted">Kelola teks, tagline hero, spotlight utama, dan informasi
                    profil.</p>
            </div>

            <form method="POST" class="max-w-4xl space-y-6">
                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-6 space-y-5">
                    <div class="flex items-center gap-3 pb-4 border-b border-white/5">
                        <div
                            class="w-9 h-9 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center justify-center">
                            <svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z">
                                </path>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-bold">Header & Hero Section</h3>
                            <p class="text-[10px] text-gray-500">Bagian paling atas yang dilihat pengunjung</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Nama Platform
                                (Kiri)</label>
                            <input type="text" name="landing_nama_kiri" value="<?= $s('landing_nama_kiri', 'KANVAS') ?>"
                                class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500/20 transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Nama Platform
                                (Kanan - Aksen)</label>
                            <input type="text" name="landing_nama_kanan"
                                value="<?= $s('landing_nama_kanan', 'SUARA') ?>"
                                class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-red-500 transition">
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Tagline
                            Utama</label>
                        <input type="text" name="landing_tagline" value="<?= $s('landing_tagline') ?>"
                            class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-red-500 transition">
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Deskripsi
                            Singkat</label>
                        <textarea name="landing_deskripsi" rows="3"
                            class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-red-500 resize-none transition"><?= $s('landing_deskripsi') ?></textarea>
                    </div>
                </div>

                <div class="bg-[#16161a] border border-white/5 rounded-2xl p-6 space-y-5">
                    <div class="flex items-center gap-3 pb-4 border-b border-white/5">
                        <div
                            class="w-9 h-9 rounded-xl bg-purple-500/10 border border-purple-500/20 flex items-center justify-center">
                            <svg class="w-4 h-4 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4"></path>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-bold">Profil UKM (Footer)</h3>
                            <p class="text-[10px] text-gray-500">Informasi tentang organisasi</p>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Judul
                            Section</label>
                        <input type="text" name="landing_profil_judul" value="<?= $s('landing_profil_judul') ?>"
                            class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-red-500 transition">
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Isi
                            Deskripsi</label>
                        <textarea name="landing_profil_isi" rows="4"
                            class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-red-500 resize-none transition"><?= $s('landing_profil_isi') ?></textarea>
                    </div>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Badge Statistik
                                1</label>
                            <input type="text" name="landing_badge_1" value="<?= $s('landing_badge_1') ?>"
                                class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-red-500 transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Badge Statistik
                                2</label>
                            <input type="text" name="landing_badge_2" value="<?= $s('landing_badge_2') ?>"
                                class="w-full bg-[#0F0F11] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-red-500 transition">
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3">
                    <button type="reset"
                        class="bg-white/5 hover:bg-white/10 border border-white/10 text-white text-xs font-bold px-6 py-3.5 rounded-xl transition">Reset</button>
                    <button type="submit"
                        class="bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-xs font-extrabold px-6 py-3.5 rounded-xl transition shadow-lg shadow-red-900/30">
                        Perbarui Landing Page
                    </button>
                </div>
            </form>
        </main>

        <footer class="border-t border-white/5 bg-[#0F0F11] py-6 text-center text-[10px] text-brand-muted mt-auto">
            <p>&copy; <?= date('Y') ?> KANVASSUARA Admin. Hak Cipta Dilindungi.</p>
        </footer>
    </div>

    <!-- MODAL KONFIRMASI LOGOUT -->
    <div id="logoutModal" onclick="if(event.target===this) closeLogoutModal()"
         class="fixed inset-0 z-[100] items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
        <div class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-sm relative shadow-2xl shadow-red-900/30 overflow-hidden logout-modal-in">
            <div class="p-7 text-center space-y-5">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-gradient-to-br from-red-500/20 to-red-800/20 border border-red-500/30 flex items-center justify-center">
                    <svg class="w-7 h-7 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                    </svg>
                </div>
                <div class="space-y-2">
                    <h3 class="text-lg font-extrabold tracking-tight">Keluar dari Akun?</h3>
                    <p class="text-xs text-brand-muted leading-relaxed">Anda akan keluar dari sesi saat ini dan harus login kembali untuk mengakses dashboard.</p>
                </div>
                <div class="flex gap-3 pt-1">
                    <button type="button" onclick="closeLogoutModal()"
                        class="flex-1 bg-white/5 hover:bg-white/10 border border-white/10 text-white text-xs font-bold py-3.5 rounded-xl transition">Batal</button>
                    <a href="../logout.php"
                        class="flex-1 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-xs font-extrabold py-3.5 rounded-xl transition shadow-lg shadow-red-900/30 flex items-center justify-center gap-2">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                        </svg>
                        Ya, Keluar
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openLogoutModal(e) {
            if (e) e.preventDefault();
            const m = document.getElementById('logoutModal');
            m.classList.remove('hidden');
            m.classList.add('flex');
        }
        function closeLogoutModal() {
            const m = document.getElementById('logoutModal');
            m.classList.add('hidden');
            m.classList.remove('flex');
        }
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLogoutModal(); });
    </script>
</body>

</html>
<?php $conn->close(); ?>