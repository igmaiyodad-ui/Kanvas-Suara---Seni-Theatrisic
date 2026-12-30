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

$view_mode   = $_GET['mode'] ?? 'date';
$filter_date = $_GET['tanggal'] ?? date('Y-m-d');

if (!in_array($view_mode, ['all', 'date'])) {
    $view_mode = 'date';
}

if ($view_mode === 'all') {
    $stmt = $conn->prepare("
        SELECT l.*, u.nama AS user_nama, u.role AS user_role
        FROM log_aktivitas l
        LEFT JOIN users u ON u.id = l.user_id
        ORDER BY l.waktu DESC
        LIMIT 500
    ");
    $stmt->execute();
    $logs = $stmt->get_result();
} else {
    $stmt = $conn->prepare("
        SELECT l.*, u.nama AS user_nama, u.role AS user_role
        FROM log_aktivitas l
        LEFT JOIN users u ON u.id = l.user_id
        WHERE DATE(l.waktu) = ?
        ORDER BY l.waktu DESC
        LIMIT 500
    ");
    $stmt->bind_param("s", $filter_date);
    $stmt->execute();
    $logs = $stmt->get_result();
}

$total_rows = $logs->num_rows;

$role_labels = [
    1 => ['label' => 'User',    'color' => 'bg-blue-500/10 text-blue-400 border-blue-500/20'],
    2 => ['label' => 'Panitia', 'color' => 'bg-red-500/10 text-red-400 border-red-500/20'],
    3 => ['label' => 'Admin',   'color' => 'bg-purple-500/10 text-purple-400 border-purple-500/20']
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Aktivitas - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af' } } } } }</script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        .date-input {
            color-scheme: dark;
        }
        .date-input::-webkit-calendar-picker-indicator {
            cursor: pointer;
            opacity: 0.6;
            transition: opacity .2s ease;
            filter: invert(48%) sepia(79%) saturate(2476%) hue-rotate(346deg) brightness(97%) contrast(101%);
        }
        .date-input::-webkit-calendar-picker-indicator:hover {
            opacity: 1;
        }
        .date-input::-webkit-datetime-edit-fields-wrapper {
            padding: 0;
        }
        .date-input::-webkit-datetime-edit-text {
            color: #6b7280;
            padding: 0 2px;
        }
        .date-input::-webkit-datetime-edit-day-field:focus,
        .date-input::-webkit-datetime-edit-month-field:focus,
        .date-input::-webkit-datetime-edit-year-field:focus {
            background-color: rgba(220, 38, 38, 0.25);
            color: white;
            outline: none;
            border-radius: 4px;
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
                <p class="text-[9px] text-gray-500 uppercase tracking-widest">LOG</p>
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
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold text-gray-400 transition hover:bg-white/5 hover:text-white rounded-xl"><svg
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
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold transition bg-gradient-to-r from-red-600/20 to-red-800/10 text-red-400 rounded-xl border border-red-500/20"><svg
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
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-2xl font-extrabold tracking-tight">Log Aktivitas</h1>
                    <p class="mt-1 text-xs text-brand-muted">Rekam jejak aktivitas pengguna, admin, dan panitia.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">

                    <div class="flex items-center bg-[#16161a] border border-white/10 rounded-xl p-1">
                        <a href="log.php?mode=all"
                           class="px-4 py-2 text-xs font-bold rounded-lg transition
                                  <?= $view_mode === 'all'
                                      ? 'bg-gradient-to-r from-red-600 to-red-800 text-white shadow-lg shadow-red-900/30'
                                      : 'text-gray-400 hover:text-white' ?>">
                            Semua
                        </a>
                        <a href="log.php?mode=date&tanggal=<?= htmlspecialchars($filter_date) ?>"
                           class="px-4 py-2 text-xs font-bold rounded-lg transition
                                  <?= $view_mode === 'date'
                                      ? 'bg-gradient-to-r from-red-600 to-red-800 text-white shadow-lg shadow-red-900/30'
                                      : 'text-gray-400 hover:text-white' ?>">
                            Per Tanggal
                        </a>
                    </div>

                    <?php if ($view_mode === 'date'): ?>
                        <form method="GET" id="dateForm">
                            <input type="hidden" name="mode" value="date">

                            <div class="relative group">
                                <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-500 group-focus-within:text-red-500 transition pointer-events-none">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                    </svg>
                                </span>

                                <input type="date" name="tanggal"
                                    id="tanggal"
                                    value="<?= htmlspecialchars($filter_date) ?>"
                                    onchange="document.getElementById('dateForm').submit();"
                                    class="date-input bg-[#16161a] border border-white/10 hover:border-white/20 focus:border-red-500 focus:ring-1 focus:ring-red-500/30 rounded-xl pl-10 pr-3 py-2.5 text-xs font-semibold text-white outline-none transition duration-200 cursor-pointer">
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="flex items-center justify-between text-[11px] text-brand-muted">
                <p>
                    Menampilkan
                    <span class="font-bold text-white"><?= $total_rows ?></span>
                    log
                    <?php if ($view_mode === 'all'): ?>
                        <span class="text-gray-500">(semua waktu, maks. 500 terbaru)</span>
                    <?php else: ?>
                        pada tanggal
                        <span class="font-bold text-white"><?= date('d M Y', strtotime($filter_date)) ?></span>
                    <?php endif; ?>
                </p>
            </div>

            <div class="bg-[#16161a] border border-white/5 rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr
                                class="border-b border-white/5 bg-black/20 text-[10px] font-bold text-gray-500 uppercase tracking-wider">
                                <th class="p-4">Waktu</th>
                                <th class="p-4">Pengguna</th>
                                <th class="p-4">Role</th>
                                <th class="p-4">Aktivitas</th>
                                <th class="p-4">Target</th>
                            </tr>
                        </thead>
                        <tbody class="text-xs text-gray-300 divide-y divide-white/5">
                            <?php if ($logs->num_rows > 0): ?>
                                <?php while ($log = $logs->fetch_assoc()):
                                    $role_info = $role_labels[$log['user_role'] ?? 1] ?? $role_labels[1];
                                    ?>
                                    <tr class="transition hover:bg-white/[0.02]">
                                        <td class="p-4 font-mono text-gray-500 text-[11px] whitespace-nowrap">
                                            <?= date('d M Y, H:i', strtotime($log['waktu'])) ?></td>
                                        <td class="p-4 font-bold text-white">
                                            <?= htmlspecialchars($log['user_nama'] ?? 'System') ?></td>
                                        <td class="p-4"><span
                                                class="px-2.5 py-1 border <?= $role_info['color'] ?> text-[9px] font-bold rounded-lg uppercase"><?= $role_info['label'] ?></span>
                                        </td>
                                        <td class="p-4"><?= htmlspecialchars($log['aksi'] ?? '-') ?></td>
                                        <td class="p-4 text-gray-400"><?= htmlspecialchars($log['target'] ?? '-') ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="p-16 text-center text-brand-muted">
                                        <svg class="w-12 h-12 mx-auto mb-3 text-gray-700" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                            </path>
                                        </svg>
                                        <?php if ($view_mode === 'all'): ?>
                                            Belum ada aktivitas tercatat sama sekali.
                                        <?php else: ?>
                                            Tidak ada aktivitas pada tanggal <strong
                                                class="text-white"><?= date('d M Y', strtotime($filter_date)) ?></strong>.
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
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