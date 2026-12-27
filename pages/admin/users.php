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

$toast = null;
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'] ?? '';
    $uid = $_SESSION['user_id'];

    if ($action == 'add') {
        $nama = $conn->real_escape_string($_POST['nama']);
        $email = $conn->real_escape_string($_POST['email']);
        $pass = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $role = (int) $_POST['role'];
        $sie = ($role == 2 && !empty($_POST['sie'])) ? $conn->real_escape_string($_POST['sie']) : NULL;

        if ($conn->query("SELECT id FROM users WHERE email = '$email'")->num_rows > 0) {
            $toast = ['type' => 'error', 'msg' => 'Email sudah terdaftar!'];
        } else {
            $sie_val = $sie ? "'$sie'" : "NULL";
            $sql = "INSERT INTO users (nama, email, password, role, sie, status) VALUES ('$nama', '$email', '$pass', $role, $sie_val, 1)";
            if ($conn->query($sql)) {
                $label = $role == 3 ? 'Admin' : "Panitia ($sie)";
                $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Menambah $label baru', '$nama', NOW())");
                $toast = ['type' => 'success', 'msg' => "$label '$nama' berhasil ditambahkan!"];
            } else {
                $toast = ['type' => 'error', 'msg' => 'Gagal: ' . $conn->error];
            }
        }
    } elseif ($action == 'toggle') {
        $id = (int) $_POST['id'];
        $cek = $conn->query("SELECT role FROM users WHERE id = $id")->fetch_assoc();
        if (!$cek) {
            $toast = ['type' => 'error', 'msg' => 'User tidak ditemukan.'];
        } elseif ($cek['role'] == 3) {
            $toast = ['type' => 'error', 'msg' => 'Akun Admin tidak bisa dinonaktifkan!'];
        } else {
            $conn->query("UPDATE users SET status = 1 - status WHERE id = $id");
            $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Mengubah status panitia', 'ID: $id', NOW())");
            $toast = ['type' => 'success', 'msg' => 'Status berhasil diubah!'];
        }
    } elseif ($action == 'delete') {
        $id = (int) $_POST['id'];
        $cek = $conn->query("SELECT role, nama FROM users WHERE id = $id")->fetch_assoc();
        if (!$cek) {
            $toast = ['type' => 'error', 'msg' => 'User tidak ditemukan.'];
        } elseif ($cek['role'] == 3) {
            $toast = ['type' => 'error', 'msg' => 'Akun Admin tidak bisa dihapus!'];
        } else {
            $conn->query("DELETE FROM users WHERE id = $id");
            $conn->query("INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES ($uid, 'Menghapus panitia', '{$cek['nama']}', NOW())");
            $toast = ['type' => 'success', 'msg' => "Panitia '{$cek['nama']}' berhasil dihapus!"];
        }
    }
}
$panitia_list = $conn->query("SELECT * FROM users WHERE role IN (2,3) ORDER BY role DESC, created_at DESC");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Panitia - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af' } } } } }</script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        .glow-hover {
            transition: all 0.3s ease;
        }

        .glow-hover:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 40px -12px rgba(220, 38, 38, 0.2);
        }

        @keyframes slideIn {
            from {
                transform: translateX(120%);
                opacity: 0;
            }

            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: scale(0.95);
            }

            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                max-height: 0;
            }

            to {
                opacity: 1;
                max-height: 200px;
            }
        }

        .toast-in {
            animation: slideIn 0.4s ease-out;
        }

        .modal-in {
            animation: fadeIn 0.25s ease-out;
        }

        .sie-in {
            animation: slideDown 0.3s ease-out;
        }

        .custom-scroll::-webkit-scrollbar {
            width: 6px;
        }

        .custom-scroll::-webkit-scrollbar-track {
            background: transparent;
        }

        .custom-scroll::-webkit-scrollbar-thumb {
            background: rgba(220, 38, 38, 0.3);
            border-radius: 10px;
        }

        .custom-scroll::-webkit-scrollbar-thumb:hover {
            background: rgba(220, 38, 38, 0.5);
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
                <p class="text-[9px] text-gray-500 uppercase tracking-widest">Panitia</p>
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
                class="flex items-center gap-3 px-4 py-3 text-xs font-bold transition bg-gradient-to-r from-red-600/20 to-red-800/10 text-red-400 rounded-xl border border-red-500/20"><svg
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
            <div
                class="flex items-center gap-2 text-[10px] text-gray-500 bg-white/5 border border-white/10 px-3 py-1.5 rounded-full">
                <span class="w-1.5 h-1.5 rounded-full bg-red-400 animate-pulse"></span><?= $panitia_list->num_rows ?>
                Akun</div>
        </header>

        <main class="flex-grow p-6 lg:p-8 space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-extrabold tracking-tight">Manajemen Panitia & Admin</h1>
                    <p class="mt-1 text-xs text-brand-muted">Kelola akun panitia dan admin yang memiliki akses ke
                        sistem.</p>
                </div>
                <button onclick="openModal()"
                    class="inline-flex items-center gap-2 px-5 py-3 text-xs font-extrabold text-white transition shadow-lg bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 rounded-xl shadow-red-900/30 hover:-translate-y-0.5 transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                    </svg>
                    Tambah Panitia
                </button>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
                <?php if ($panitia_list->num_rows > 0): ?>
                    <?php while ($p = $panitia_list->fetch_assoc()):
                        $initial = strtoupper(substr($p['nama'], 0, 2));
                        $is_admin = $p['role'] == 3;
                        $is_active = $p['status'] == 1;
                        $is_self = $p['id'] == $_SESSION['user_id'];
                        ?>
                        <div
                            class="bg-[#16161a] border border-white/5 p-6 rounded-2xl space-y-4 glow-hover <?= !$is_active ? 'opacity-60' : '' ?>">
                            <div class="flex items-start justify-between">
                                <div class="relative">
                                    <div
                                        class="flex items-center justify-center w-12 h-12 text-sm font-bold rounded-xl <?= $is_admin ? 'bg-gradient-to-br from-purple-500/20 to-purple-800/20 text-purple-400 border border-purple-500/30' : 'bg-gradient-to-br from-red-500/20 to-red-800/20 text-red-400 border border-red-500/30' ?>">
                                        <?= $initial ?></div>
                                    <?php if ($is_active): ?><span
                                            class="absolute -bottom-0.5 -right-0.5 w-3.5 h-3.5 bg-emerald-500 border-2 border-[#16161a] rounded-full"></span><?php endif; ?>
                                </div>
                                <div class="flex flex-col items-end gap-1">
                                    <?php if ($is_self): ?><span
                                            class="px-2 py-0.5 bg-blue-500/10 text-blue-400 text-[9px] font-bold rounded uppercase border border-blue-500/20">Anda</span><?php endif; ?>
                                    <span
                                        class="px-2 py-0.5 <?= $is_active ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' : 'bg-gray-500/10 text-gray-400 border-gray-500/20' ?> text-[9px] font-bold rounded uppercase border"><?= $is_active ? 'Aktif' : 'Nonaktif' ?></span>
                                </div>
                            </div>
                            <div>
                                <h3 class="text-sm font-bold <?= !$is_active ? 'text-gray-400' : '' ?>">
                                    <?= htmlspecialchars($p['nama']) ?></h3>
                                <?php if ($is_admin): ?>
                                    <p class="text-[10px] text-purple-400 font-bold mt-0.5 flex items-center gap-1">🔑 Admin</p>
                                <?php else: ?>
                                    <p class="text-[10px] text-red-400 font-bold mt-0.5 flex items-center gap-1">
                                        🎭 Panitia <?= !empty($p['sie']) ? '- ' . htmlspecialchars($p['sie']) : '' ?>
                                    </p>
                                <?php endif; ?>
                                <p class="text-[10px] text-gray-500 mt-2 truncate"><?= htmlspecialchars($p['email']) ?></p>
                            </div>
                            <?php if ($is_admin): ?>
                                <div
                                    class="w-full bg-purple-950/20 border border-purple-900/30 text-purple-400 py-2.5 rounded-xl text-[10px] font-bold text-center flex items-center justify-center gap-2">
                                    🔒 Akun Admin Dilindungi</div>
                            <?php else: ?>
                                <div class="flex gap-2 pt-1">
                                    <form method="POST" class="flex-1"><input type="hidden" name="action" value="toggle"><input
                                            type="hidden" name="id" value="<?= $p['id'] ?>"><button type="submit"
                                            class="w-full <?= $is_active ? 'bg-amber-950/20 text-amber-400 hover:bg-amber-900/40 border-amber-900/30' : 'bg-green-950/20 text-green-400 hover:bg-green-900/40 border-green-900/30' ?> border py-2 rounded-lg text-[10px] font-bold transition"><?= $is_active ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                    </form>
                                    <form method="POST" onsubmit="return confirm('Yakin hapus panitia ini?')"><input type="hidden"
                                            name="action" value="delete"><input type="hidden" name="id"
                                            value="<?= $p['id'] ?>"><button type="submit"
                                            class="bg-red-950/20 text-red-400 hover:bg-red-900/40 border border-red-900/30 py-2 px-4 rounded-lg text-[10px] font-bold transition">Hapus</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div
                        class="col-span-full text-center py-16 text-sm text-brand-muted bg-[#16161a] border border-white/5 rounded-2xl">
                        Belum ada panitia terdaftar.</div>
                <?php endif; ?>
            </div>
        </main>

        <footer class="border-t border-white/5 bg-[#0F0F11] py-6 text-center text-[10px] text-brand-muted mt-auto">
            <p>&copy; <?= date('Y') ?> KANVASSUARA Admin.</p>
        </footer>
    </div>

    <!-- MODAL REGISTRASI -->
    <div id="panitiaModal"
        class="fixed inset-0 z-50 items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
        <div
            class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-md relative shadow-2xl shadow-red-900/20 modal-in overflow-hidden max-h-[90vh] flex flex-col">

            <div
                class="relative p-6 border-b border-white/5 bg-gradient-to-br from-red-950/30 via-red-950/10 to-transparent flex items-center gap-4 flex-shrink-0">
                <div
                    class="w-12 h-12 rounded-2xl bg-gradient-to-br from-red-500 to-red-800 flex items-center justify-center shadow-lg shadow-red-900/50 flex-shrink-0">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z">
                        </path>
                    </svg>
                </div>
                <div class="flex-grow">
                    <h3 class="text-sm font-extrabold tracking-wider uppercase">Registrasi Panitia</h3>
                    <p class="text-[10px] text-gray-500 mt-0.5">Tambah akun baru untuk akses sistem</p>
                </div>
                <button onclick="closeModal()"
                    class="text-gray-500 hover:text-white w-8 h-8 rounded-lg hover:bg-white/5 transition flex items-center justify-center flex-shrink-0">&times;</button>
            </div>

            <form method="POST" id="panitiaForm" class="flex-grow overflow-y-auto custom-scroll p-6 space-y-4"
                onsubmit="return handleSubmit(this)">
                <input type="hidden" name="action" value="add">

                <div class="space-y-1.5">
                    <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Nama Lengkap <span
                            class="text-red-500">*</span></label>
                    <div class="relative group">
                        <div
                            class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                            </svg></div>
                        <input type="text" name="nama" required placeholder="Contoh: Budi Santoso"
                            class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-4 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition">
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Role / Jabatan
                        <span class="text-red-500">*</span></label>
                    <div class="relative group">
                        <div
                            class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z">
                                </path>
                            </svg></div>
                        <select name="role" id="roleSelect" required onchange="toggleSieField()"
                            class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-10 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none appearance-none cursor-pointer transition">
                            <option value="">-- Pilih Role --</option>
                            <option value="2">🎭 Panitia (OC)</option>
                            <option value="3">🔑 Admin (SC)</option>
                        </select>
                        <div
                            class="absolute inset-y-0 right-0 flex items-center pr-4 pointer-events-none text-gray-500">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 9l-7 7-7-7"></path>
                            </svg></div>
                    </div>
                </div>

                <div class="space-y-1.5 hidden" id="sieField">
                    <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Sie / Divisi <span
                            class="text-red-500">*</span></label>
                    <div class="relative group">
                        <div
                            class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4">
                                </path>
                            </svg></div>
                        <select name="sie" id="sieSelect"
                            class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-10 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none appearance-none cursor-pointer transition">
                            <option value="">-- Pilih Sie --</option>
                            <option value="Ketua Pelaksana">👑 Ketua Pelaksana</option>
                            <option value="Sekretaris">📝 Sekretaris</option>
                            <option value="Bendahara">💰 Bendahara</option>
                            <option value="Sie Acara">🎬 Sie Acara</option>
                            <option value="Sie Humas">📢 Sie Humas</option>
                            <option value="Sie Dokumentasi">📸 Sie Dokumentasi</option>
                            <option value="Sie Perlengkapan">🛠️ Sie Perlengkapan</option>
                            <option value="Sie Konsumsi">🍽️ Sie Konsumsi</option>
                            <option value="Sie Keamanan">🛡️ Sie Keamanan</option>
                            <option value="Sie Kreatif">🎨 Sie Kreatif</option>
                            <option value="Sie Sponsor">🤝 Sie Sponsor</option>
                        </select>
                        <div
                            class="absolute inset-y-0 right-0 flex items-center pr-4 pointer-events-none text-gray-500">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 9l-7 7-7-7"></path>
                            </svg></div>
                    </div>
                    <p class="text-[9px] text-gray-500 ml-1 mt-1">Pilih divisi panitia yang akan bertanggung jawab.</p>
                </div>

                <div class="space-y-1.5">
                    <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Alamat Email <span
                            class="text-red-500">*</span></label>
                    <div class="relative group">
                        <div
                            class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z">
                                </path>
                            </svg></div>
                        <input type="email" name="email" required placeholder="email@kanvassuara.com"
                            class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-4 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition">
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider ml-1">Kata Sandi <span
                            class="text-red-500">*</span></label>
                    <div class="relative group">
                        <div
                            class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 group-focus-within:text-red-500 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z">
                                </path>
                            </svg></div>
                        <input type="password" name="password" id="passwordInput" required minlength="6"
                            placeholder="Minimal 6 karakter"
                            class="w-full bg-[#0F0F11] border border-white/10 rounded-xl pl-11 pr-12 py-3 text-xs focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none transition">
                        <button type="button" onclick="togglePassword()"
                            class="absolute inset-y-0 right-0 flex items-center pr-4 text-gray-500 hover:text-red-500 transition">
                            <svg id="eyeIcon" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                </path>
                            </svg>
                        </button>
                    </div>
                    <div class="flex items-center gap-1.5 mt-2 ml-1">
                        <div id="strengthBar1" class="h-1 flex-1 rounded-full bg-white/5 transition-all duration-300">
                        </div>
                        <div id="strengthBar2" class="h-1 flex-1 rounded-full bg-white/5 transition-all duration-300">
                        </div>
                        <div id="strengthBar3" class="h-1 flex-1 rounded-full bg-white/5 transition-all duration-300">
                        </div>
                        <span id="strengthLabel"
                            class="text-[9px] font-bold uppercase tracking-wider text-gray-600 ml-1 w-16 text-right">Lemah</span>
                    </div>
                </div>
            </form>

            <div class="p-6 pt-4 border-t border-white/5 bg-[#16161a] flex-shrink-0">
                <div class="flex gap-3">
                    <button type="button" onclick="closeModal()"
                        class="flex-1 bg-white/5 hover:bg-white/10 border border-white/10 text-white text-xs font-bold py-3.5 rounded-xl transition">Batal</button>
                    <button type="submit" form="panitiaForm" id="submitBtn"
                        class="flex-1 text-xs font-extrabold text-white transition bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 rounded-xl shadow-lg shadow-red-900/30 flex items-center justify-center gap-2 disabled:opacity-50 py-3.5">
                        <svg id="btnIcon" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7">
                            </path>
                        </svg>
                        <span id="btnText">Simpan Data</span>
                    </button>
                </div>
            </div>
        </div>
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

    <!-- TOAST -->
    <?php if ($toast): ?>
        <div id="toast" class="toast-in fixed top-6 right-6 z-[100] max-w-sm">
            <div
                class="bg-[#16161a] border <?= $toast['type'] == 'success' ? 'border-emerald-500/30' : 'border-red-500/30' ?> rounded-2xl p-4 shadow-2xl flex items-start gap-3">
                <div
                    class="w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0 <?= $toast['type'] == 'success' ? 'bg-emerald-500/10' : 'bg-red-500/10' ?>">
                    <?php if ($toast['type'] == 'success'): ?><svg class="w-4 h-4 text-emerald-400" fill="none"
                            stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    <?php else: ?><svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg><?php endif; ?>
                </div>
                <div class="flex-grow pt-0.5">
                    <p
                        class="text-[10px] font-bold uppercase tracking-wider <?= $toast['type'] == 'success' ? 'text-emerald-400' : 'text-red-400' ?>">
                        <?= $toast['type'] == 'success' ? 'Berhasil' : 'Gagal' ?></p>
                    <p class="text-xs text-white mt-0.5"><?= htmlspecialchars($toast['msg']) ?></p>
                </div>
                <button onclick="document.getElementById('toast').remove()"
                    class="text-gray-500 hover:text-white">&times;</button>
            </div>
        </div>
    <?php endif; ?>

    <script>
        function openModal() {
            const m = document.getElementById('panitiaModal');
            m.classList.remove('hidden'); m.classList.add('flex');
        }
        function closeModal() {
            const m = document.getElementById('panitiaModal');
            m.classList.add('hidden'); m.classList.remove('flex');
        }

        function toggleSieField() {
            const role = document.getElementById('roleSelect').value;
            const sieField = document.getElementById('sieField');
            const sieSelect = document.getElementById('sieSelect');

            if (role === '2') {
                sieField.classList.remove('hidden');
                sieField.classList.add('sie-in');
                sieSelect.required = true;
            } else {
                sieField.classList.add('hidden');
                sieField.classList.remove('sie-in');
                sieSelect.required = false;
                sieSelect.value = '';
            }
        }

        function togglePassword() {
            const input = document.getElementById('passwordInput');
            const icon = document.getElementById('eyeIcon');
            if (input.type === 'password') {
                input.type = 'text';
                icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path>';
            } else {
                input.type = 'password';
                icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>';
            }
        }

        document.getElementById('passwordInput').addEventListener('input', function (e) {
            const val = e.target.value;
            const bars = [document.getElementById('strengthBar1'), document.getElementById('strengthBar2'), document.getElementById('strengthBar3')];
            const label = document.getElementById('strengthLabel');
            bars.forEach(b => b.className = 'h-1 flex-1 rounded-full bg-white/5 transition-all duration-300');

            let strength = 0;
            if (val.length >= 6) strength++;
            if (val.length >= 10) strength++;
            if (/[A-Z]/.test(val) && /[0-9]/.test(val)) strength++;

            if (val.length === 0) { label.textContent = ''; label.className = 'text-[9px] font-bold uppercase tracking-wider text-gray-600 ml-1 w-16 text-right'; return; }

            if (strength === 1) {
                bars[0].className = 'h-1 flex-1 rounded-full bg-red-500 transition-all duration-300';
                label.textContent = 'Lemah'; label.className = 'text-[9px] font-bold uppercase tracking-wider text-red-500 ml-1 w-16 text-right';
            } else if (strength === 2) {
                bars[0].className = 'h-1 flex-1 rounded-full bg-amber-500 transition-all duration-300';
                bars[1].className = 'h-1 flex-1 rounded-full bg-amber-500 transition-all duration-300';
                label.textContent = 'Sedang'; label.className = 'text-[9px] font-bold uppercase tracking-wider text-amber-500 ml-1 w-16 text-right';
            } else if (strength === 3) {
                bars.forEach(b => b.className = 'h-1 flex-1 rounded-full bg-emerald-500 transition-all duration-300');
                label.textContent = 'Kuat'; label.className = 'text-[9px] font-bold uppercase tracking-wider text-emerald-500 ml-1 w-16 text-right';
            }
        });

        function handleSubmit(form) {
            const btn = document.getElementById('submitBtn');
            const text = document.getElementById('btnText');
            const icon = document.getElementById('btnIcon');
            btn.disabled = true;
            icon.outerHTML = '<svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>';
            text.textContent = 'Menyimpan...';
            return true;
        }

        setTimeout(() => { const t = document.getElementById('toast'); if (t) t.remove(); }, 4000);
        document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeModal(); closeLogoutModal(); } });

        // =========================================================
        // LOGOUT MODAL
        // =========================================================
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
    </script>
</body>

</html>
<?php $conn->close(); ?>