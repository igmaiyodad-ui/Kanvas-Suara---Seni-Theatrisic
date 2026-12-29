<?php
require __DIR__ . '/../../includes/app.php';

if (empty($_SESSION['user_id'])) {
    go('../login.php');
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

function getInitials(string $nama): string
{
    $parts = preg_split('/\s+/', trim($nama));
    if (count($parts) >= 2) {
        return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return strtoupper(mb_substr($nama, 0, 2));
}

$success = '';
$error = '';

// Ambil data user terbaru
$user = db_one('SELECT id, nama, email, no_telp, password, role, sie FROM users WHERE id = ? AND status = 1 LIMIT 1', $userId);
if (!$user) {
    go('../logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $action = $_POST['action'] ?? '';

    // Aksi 1: Update Biodata
    if ($action === 'update_profile') {
        $nama = trim($_POST['nama'] ?? '');
        $no_telp = trim($_POST['no_telp'] ?? '');

        if ($nama === '') {
            $error = 'Nama lengkap wajib diisi.';
        } else {
            q('UPDATE users SET nama = ?, no_telp = ? WHERE id = ?', $nama, $no_telp, $userId);
            $_SESSION['nama'] = $nama;
            $success = 'Data profil berhasil diperbarui.';
            $user['nama'] = $nama;
            $user['no_telp'] = $no_telp;
        }
    }

    // Aksi 2: Ubah Kata Sandi
    if ($action === 'change_password') {
        $old_pass = $_POST['old_password'] ?? '';
        $new_pass = $_POST['new_password'] ?? '';
        $confirm_pass = $_POST['confirm_password'] ?? '';

        if (!password_verify($old_pass, $user['password'] ?? '')) {
            $error = 'Kata sandi lama tidak sesuai.';
        } elseif (strlen($new_pass) < 8) {
            $error = 'Kata sandi baru minimal 8 karakter.';
        } elseif ($new_pass !== $confirm_pass) {
            $error = 'Ulangi kata sandi baru tidak cocok.';
        } else {
            $hash = password_hash($new_pass, PASSWORD_DEFAULT);
            q('UPDATE users SET password = ?, remember_token = NULL WHERE id = ?', $hash, $userId);
            $success = 'Kata sandi berhasil diperbarui.';
        }
    }
}

$initials = getInitials($user['nama']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - KanvasSuara</title>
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
                <a href="./dashboard.php" class="transition hover:text-white">Dashboard</a>
                <a href="./tiket.php" class="transition hover:text-white whitespace-nowrap">Tiket & Riwayat</a>
                <a href="./konser.php" class="transition hover:text-white whitespace-nowrap">Jelajah Konser</a>
                <a href="./profile.php" class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[9px] sm:text-[10px] font-bold flex-shrink-0">
                    <?= e($initials) ?>
                </a>
            </div>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <main class="flex-grow w-full px-4 py-8 mx-auto sm:py-10 max-w-7xl sm:px-6 lg:px-8">
        
        <div class="grid grid-cols-1 gap-8 lg:grid-cols-4">
            
            <!-- SIDEBAR KIRI -->
            <div class="space-y-6 lg:col-span-1">
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-6 text-center space-y-4 relative overflow-hidden">
                    <div class="absolute w-24 h-24 rounded-full pointer-events-none -right-10 -top-10 bg-brand-primary/10 blur-2xl"></div>
                    
                    <div class="relative inline-block">
                        <div class="flex items-center justify-center w-20 h-20 mx-auto text-2xl font-bold border-2 rounded-full bg-brand-primary/20 border-brand-primary text-brand-primary">
                            <?= e($initials) ?>
                        </div>
                    </div>
                    
                    <div class="space-y-1">
                        <h2 class="text-base font-bold"><?= e($user['nama']) ?></h2>
                        <p class="text-xs text-brand-muted break-all"><?= e($user['email']) ?></p>
                    </div>

                    <div class="inline-flex items-center bg-brand-primary/10 text-brand-primary border border-brand-primary/25 text-[8px] px-3 py-1 rounded-full font-bold uppercase tracking-wider">
                        Member Aktif
                    </div>
                </div>

                <!-- Menu Navigasi Profil -->
                <div class="flex gap-2 px-4 -mx-4 overflow-x-auto lg:flex-col no-scrollbar lg:mx-0 lg:px-0">
                    <a href="#biodata" class="shrink-0 lg:shrink text-center lg:text-left bg-brand-primary/10 text-brand-primary border border-brand-primary/20 lg:border-transparent lg:hover:bg-brand-primary/10 px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2">
                        <span>Detail Akun</span>
                    </a>
                    <a href="#keamanan" class="shrink-0 lg:shrink text-center lg:text-left bg-[#16161a] border border-gray-900 text-gray-400 hover:text-white px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2">
                        <span>Keamanan & Sandi</span>
                    </a>
                    <a href="../logout.php" class="shrink-0 lg:shrink text-center lg:text-left bg-[#16161a] border border-gray-900 text-red-400 hover:bg-red-500/10 hover:border-red-500/30 px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2">
                        <span>Keluar Akun</span>
                    </a>
                </div>
            </div>

            <!-- FORMULIR UTAMA -->
            <div class="space-y-8 lg:col-span-3">
                
                <?php if ($success): ?>
                    <div class="p-4 text-xs text-green-400 border border-green-500/25 bg-green-500/10 rounded-2xl">
                        <?= e($success) ?>
                    </div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="p-4 text-xs text-red-400 border border-red-500/25 bg-red-500/10 rounded-2xl">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <!-- SEKSI DETAIL AKUN -->
                <div id="biodata" class="bg-[#16161a] border border-gray-900 rounded-3xl p-6 sm:p-8 space-y-6">
                    <div class="pb-4 border-b border-gray-900">
                        <h3 class="text-sm font-bold tracking-wider uppercase">Detail Akun & Data Diri</h3>
                        <p class="mt-1 text-xs text-brand-muted">Pastikan data Anda sesuai dengan kartu identitas resmi untuk mempermudah proses verifikasi tiket masuk.</p>
                    </div>

                    <form method="POST" action="./profile.php#biodata" class="space-y-4">
                        <input type="hidden" name="csrf" value="<?= csrf() ?>">
                        <input type="hidden" name="action" value="update_profile">

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="space-y-2">
                                <label for="nama" class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Nama Lengkap</label>
                                <input type="text" id="nama" name="nama" value="<?= e($user['nama']) ?>" required class="w-full bg-[#0F0F11] border border-gray-800 focus:border-brand-primary rounded-xl px-4 py-3 text-xs outline-none transition text-white">
                            </div>
                            <div class="space-y-2">
                                <label for="no_telp" class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Nomor Telepon</label>
                                <input type="tel" id="no_telp" name="no_telp" value="<?= e($user['no_telp'] ?? '') ?>" placeholder="0812xxxxxxxx" class="w-full bg-[#0F0F11] border border-gray-800 focus:border-brand-primary rounded-xl px-4 py-3 text-xs outline-none transition text-white">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="space-y-2">
                                <label class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Alamat Email</label>
                                <input type="email" value="<?= e($user['email']) ?>" class="w-full bg-[#0F0F11] border border-gray-800 rounded-xl px-4 py-3 text-xs outline-none text-gray-400 cursor-not-allowed" readonly>
                                <p class="text-[10px] text-brand-muted">Hubungi CS untuk mengubah alamat email terdaftar.</p>
                            </div>
                            <div class="space-y-2">
                                <label class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Peran Akun</label>
                                <input type="text" value="<?= $role === 1 ? 'Pengunjung / User' : ($role === 2 ? 'Panitia' : 'Admin') ?>" class="w-full bg-[#0F0F11] border border-gray-800 rounded-xl px-4 py-3 text-xs outline-none text-gray-400 cursor-not-allowed" readonly>
                            </div>
                        </div>

                        <div class="flex justify-end pt-4">
                            <button type="submit" class="w-full px-6 py-3 text-xs font-bold tracking-wider text-white uppercase transition sm:w-auto bg-brand-primary hover:bg-opacity-95 rounded-xl">
                                Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>

                <!-- SEKSI KEAMANAN -->
                <div id="keamanan" class="bg-[#16161a] border border-gray-900 rounded-3xl p-6 sm:p-8 space-y-6">
                    <div class="pb-4 border-b border-gray-900">
                        <h3 class="text-sm font-bold tracking-wider uppercase">Ubah Kata Sandi</h3>
                        <p class="mt-1 text-xs text-brand-muted">Gunakan minimal 8 karakter agar akun tetap aman dari akses tidak sah.</p>
                    </div>

                    <form method="POST" action="./profile.php#keamanan" class="space-y-4">
                        <input type="hidden" name="csrf" value="<?= csrf() ?>">
                        <input type="hidden" name="action" value="change_password">

                        <div class="space-y-2">
                            <label for="old_password" class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Kata Sandi Lama</label>
                            <input type="password" id="old_password" name="old_password" required placeholder="••••••••" class="w-full bg-[#0F0F11] border border-gray-800 focus:border-brand-primary rounded-xl px-4 py-3 text-xs outline-none transition text-white placeholder-gray-600">
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="space-y-2">
                                <label for="new_password" class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Kata Sandi Baru</label>
                                <input type="password" id="new_password" name="new_password" required minlength="8" placeholder="Minimal 8 karakter" class="w-full bg-[#0F0F11] border border-gray-800 focus:border-brand-primary rounded-xl px-4 py-3 text-xs outline-none transition text-white placeholder-gray-600">
                            </div>
                            <div class="space-y-2">
                                <label for="confirm_password" class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Ulangi Kata Sandi Baru</label>
                                <input type="password" id="confirm_password" name="confirm_password" required minlength="8" placeholder="Ulangi kata sandi baru" class="w-full bg-[#0F0F11] border border-gray-800 focus:border-brand-primary rounded-xl px-4 py-3 text-xs outline-none transition text-white placeholder-gray-600">
                            </div>
                        </div>

                        <div class="flex justify-end pt-4">
                            <button type="submit" class="w-full sm:w-auto bg-[#0F0F11] border border-gray-800 hover:border-brand-primary/40 text-white font-semibold px-6 py-3 rounded-xl text-xs uppercase tracking-wider transition">
                                Perbarui Sandi
                            </button>
                        </div>
                    </form>
                </div>

            </div>

        </div>

    </main>

    <!-- FOOTER -->
    <footer class="border-t border-gray-900 bg-[#0F0F11] py-8 text-center text-[10px] sm:text-xs text-brand-muted">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

</body>
</html>