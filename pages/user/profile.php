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

function cleanNoTelp(?string $raw): string
{
    $digits = preg_replace('/\D+/', '', (string) $raw);
    $digits = preg_replace('/^62/', '', $digits);
    $digits = ltrim($digits, '0');
    return $digits;
}

function hasSequentialPattern(string $password): bool
{
    $len = strlen($password);
    if ($len < 3) return false;

    for ($i = 0; $i <= $len - 3; $i++) {
        $a = ord(strtolower($password[$i]));
        $b = ord(strtolower($password[$i + 1]));
        $c = ord(strtolower($password[$i + 2]));

        if (($b === $a + 1 && $c === $b + 1) || ($b === $a - 1 && $c === $b - 1)) {
            $isAlpha = ($a >= 97 && $a <= 122 && $c >= 97 && $c <= 122);
            $isDigit = ($a >= 48 && $a <= 57 && $c >= 48 && $c <= 57);
            if ($isAlpha || $isDigit) return true;
        }
    }
    return false;
}

function evaluatePasswordStrength(string $password): array
{
    if ($password === '') {
        return ['score' => 0, 'level' => 'empty', 'label' => 'Belum diisi'];
    }

    $len = strlen($password);
    $hasLower = (bool) preg_match('/[a-z]/', $password);
    $hasUpper = (bool) preg_match('/[A-Z]/', $password);
    $hasNumber = (bool) preg_match('/[0-9]/', $password);
    $hasRepeat = (bool) preg_match('/(.)\1{2,}/', $password);
    $hasSeq = hasSequentialPattern($password);

    if ($len < 8) {
        return ['score' => min(40, max(15, $len * 5)), 'level' => 'weak', 'label' => 'Mudah'];
    }

    $score = 40;
    if ($len >= 12) $score += 15;
    if ($len >= 16) $score += 10;

    if ($hasLower) $score += 10;
    if ($hasUpper) $score += 15;
    if ($hasNumber) $score += 15;

    if ($hasRepeat) $score -= 20;
    if ($hasSeq) $score -= 15;

    $score = max(0, min(100, $score));

    $isStrong = $hasLower && $hasUpper && $hasNumber && !$hasRepeat && !$hasSeq;

    if ($isStrong && $score >= 80) {
        return ['score' => 100, 'level' => 'strong', 'label' => 'Sulit'];
    }

    if ($score >= 50) {
        return ['score' => $score, 'level' => 'medium', 'label' => 'Sedang'];
    }

    return ['score' => $score, 'level' => 'weak', 'label' => 'Mudah'];
}

$success = '';
$error   = '';
$errorField = '';

$activeTab = (($_GET['tab'] ?? 'biodata') === 'keamanan') ? 'keamanan' : 'biodata';

$user = db_one('SELECT id, nama, email, no_telp, password, role, sie FROM users WHERE id = ? AND status = 1 LIMIT 1', $userId);
if (!$user) {
    go('../logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Update Biodata
    if ($action === 'update_profile') {
        $activeTab = 'biodata';

        $nama        = trim($_POST['nama'] ?? '');
        $noTelpRaw   = trim($_POST['no_telp'] ?? '');
        $noTelpClean = cleanNoTelp($noTelpRaw);
        $noTelpFinal = $noTelpClean !== '' ? '+62' . $noTelpClean : '';

        if ($nama === '') {
            $error = 'Nama lengkap wajib diisi.';
            $errorField = 'nama';
        } else {
            $stmt = $conn->prepare('UPDATE users SET nama = ?, no_telp = ? WHERE id = ?');
            $stmt->bind_param('ssi', $nama, $noTelpFinal, $userId);
            $stmt->execute();
            $stmt->close();

            $_SESSION['nama'] = $nama;
            $success = 'Data profil berhasil diperbarui.';
            $user['nama']    = $nama;
            $user['no_telp'] = $noTelpFinal;
        }
    }

    // 2. Ubah Kata Sandi
    if ($action === 'change_password') {
        $activeTab = 'keamanan';

        $oldPass     = $_POST['old_password'] ?? '';
        $newPass     = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        $strength = evaluatePasswordStrength($newPass);

        if ($oldPass === '') {
            $error = 'Kata sandi lama wajib diisi.';
            $errorField = 'old_password';
        } elseif (!password_verify($oldPass, $user['password'] ?? '')) {
            $error = 'Kata sandi lama tidak sesuai. Silakan sesuaikan terlebih dahulu.';
            $errorField = 'old_password';
        } elseif (strlen($newPass) < 8) {
            $error = 'Kata sandi baru minimal 8 karakter.';
            $errorField = 'new_password';
        } elseif (!preg_match('/[a-z]/', $newPass)) {
            $error = 'Kata sandi baru harus mengandung huruf kecil.';
            $errorField = 'new_password';
        } elseif (!preg_match('/[A-Z]/', $newPass)) {
            $error = 'Kata sandi baru harus mengandung huruf besar.';
            $errorField = 'new_password';
        } elseif (!preg_match('/[0-9]/', $newPass)) {
            $error = 'Kata sandi baru harus mengandung angka.';
            $errorField = 'new_password';
        } elseif (preg_match('/(.)\1{2,}/', $newPass)) {
            $error = 'Kata sandi tidak boleh berisi 3 karakter identik berturut-turut.';
            $errorField = 'new_password';
        } elseif (hasSequentialPattern($newPass)) {
            $error = 'Kata sandi tidak boleh mengandung urutan seperti abc atau 123.';
            $errorField = 'new_password';
        } elseif ($strength['level'] !== 'strong') {
            $error = 'Kata sandi baru harus mencapai tingkat Sulit.';
            $errorField = 'new_password';
        } elseif ($newPass === $oldPass) {
            $error = 'Kata sandi baru tidak boleh sama dengan kata sandi lama.';
            $errorField = 'new_password';
        } elseif ($newPass !== $confirmPass) {
            $error = 'Ulangi kata sandi baru tidak cocok. Silakan sesuaikan terlebih dahulu.';
            $errorField = 'confirm_password';
        } else {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare('UPDATE users SET password = ?, remember_token = NULL WHERE id = ?');
            $stmt->bind_param('si', $hash, $userId);
            $stmt->execute();
            $stmt->close();

            $success = 'Kata sandi berhasil diperbarui.';
        }
    }
}

$initials    = getInitials($user['nama']);
$noTelpClean = cleanNoTelp($user['no_telp'] ?? '');

$tabActiveClass   = 'bg-brand-primary/15 text-brand-primary border border-brand-primary/30 shadow-lg shadow-brand-primary/5';
$tabInactiveClass = 'bg-[#16161a]/80 border border-white/[0.05] text-gray-400 hover:text-white hover:border-white/10';
$inputBaseClass   = 'w-full bg-[#0F0F11] border border-white/10 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl px-4 py-3 text-xs sm:text-sm text-white placeholder-gray-600 outline-none transition duration-200';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="../../assets/js/tailwind.config.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        @media (max-width: 768px) {
            input, select, textarea { font-size: 16px !important; }
        }
        @keyframes logoutScale {
            from { opacity: 0; transform: scale(0.95); }
            to   { opacity: 1; transform: scale(1); }
        }
        .logout-modal-in { animation: logoutScale 0.22s ease-out; }
        #strength-bar { transition: width 0.35s cubic-bezier(0.4, 0, 0.2, 1), background-color 0.35s ease; }

        @keyframes toastIn {
            from { opacity: 0; transform: translate(-50%, -16px) scale(0.97); }
            to   { opacity: 1; transform: translate(-50%, 0) scale(1); }
        }
        .toast-pop { animation: toastIn 0.25s cubic-bezier(0.16, 1, 0.3, 1); }
    </style>
</head>
<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex flex-col justify-between selection:bg-brand-primary/30 selection:text-white">

    <!-- TOAST NOTIFIKASI (DI BAWAH NAVBAR, HILANG OTOMATIS 3 DETIK) -->
    <div id="toastContainer" class="fixed top-20 sm:top-24 left-1/2 -translate-x-1/2 z-[150] w-[calc(100%-2rem)] max-w-sm pointer-events-none"></div>

    <!-- NAVBAR -->
    <nav class="border-b border-white/[0.06] bg-[#0F0F11]/90 backdrop-blur-xl sticky top-0 z-50">
        <div class="flex items-center justify-between h-16 sm:h-20 px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
            <a href="../../index.php" class="flex items-center gap-2.5 group">
                <img src="../../assets/img/logo.png" alt="Logo KanvasSuara"
                    class="object-contain w-7 h-7 sm:w-8 sm:h-8 transition duration-300 group-hover:scale-105">
                <span class="text-xs sm:text-lg font-bold tracking-widest text-white transition group-hover:text-gray-200">
                    KANVAS<span class="text-brand-primary">SUARA</span>
                </span>
            </a>

            <!-- Desktop Menu -->
            <div class="hidden md:flex items-center gap-6 text-xs font-semibold text-gray-400">
                <a href="./dashboard.php" class="transition hover:text-white">Dashboard</a>
                <a href="./tiket.php" class="transition hover:text-white whitespace-nowrap">Tiket &amp; Riwayat</a>
                <a href="./konser.php" class="transition hover:text-white whitespace-nowrap">Jelajah Konser</a>
                <a href="./profile.php" class="w-8 h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[10px] font-bold shadow-md shadow-brand-primary/10">
                    <?= e($initials) ?>
                </a>
            </div>

            <!-- Mobile Menu -->
            <div class="flex items-center gap-2 md:hidden">
                <a href="./profile.php" class="w-8 h-8 rounded-full bg-brand-primary/20 border border-brand-primary flex items-center justify-center text-brand-primary text-[10px] font-bold">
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

        <!-- Mobile Dropdown -->
        <div id="userMobileMenu" class="hidden md:hidden border-t border-white/[0.06] bg-[#121215] px-4 py-3 space-y-1">
            <a href="./dashboard.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Dashboard</a>
            <a href="./tiket.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Tiket &amp; Riwayat</a>
            <a href="./konser.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold text-gray-300 hover:bg-white/5">Jelajah Konser</a>
            <a href="./profile.php" class="block px-3 py-2.5 rounded-xl text-xs font-bold bg-brand-primary/10 text-brand-primary">Profil Saya</a>
            <button type="button" onclick="openLogoutModal(event)" class="w-full text-left block px-3 py-2.5 rounded-xl text-xs font-bold text-red-400 hover:bg-red-500/10">
                Keluar
            </button>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <main class="flex-grow w-full px-4 py-6 sm:py-10 mx-auto max-w-7xl sm:px-6 lg:px-8">
        
        <div class="grid grid-cols-1 gap-6 sm:gap-8 lg:grid-cols-12">
            
            <!-- SIDEBAR KIRI (4 kolom di grid 12) -->
            <div class="space-y-5 lg:col-span-4 xl:col-span-3">
                <div class="bg-[#16161a]/95 border border-white/[0.06] rounded-3xl p-6 text-center space-y-4 relative overflow-hidden shadow-xl">
                    <div class="absolute w-28 h-28 rounded-full pointer-events-none -right-10 -top-10 bg-brand-primary/15 blur-3xl"></div>
                    
                    <div class="relative inline-block">
                        <div class="flex items-center justify-center w-20 h-20 mx-auto text-2xl font-extrabold rounded-full bg-brand-primary/15 border-2 border-brand-primary text-brand-primary shadow-lg shadow-brand-primary/15">
                            <?= e($initials) ?>
                        </div>
                    </div>
                    
                    <div class="space-y-1 relative z-10">
                        <h2 class="text-base font-bold break-words"><?= e($user['nama']) ?></h2>
                        <p class="text-xs text-brand-muted break-all"><?= e($user['email']) ?></p>
                    </div>

                    <div class="inline-flex items-center bg-brand-primary/10 text-brand-primary border border-brand-primary/25 text-[9px] px-3 py-1 rounded-full font-bold uppercase tracking-wider">
                        Member Aktif
                    </div>
                </div>

                <!-- Menu Navigasi Profil -->
                <div class="flex gap-2 px-4 -mx-4 overflow-x-auto lg:flex-col no-scrollbar lg:mx-0 lg:px-0 lg:space-y-1">
                    <button type="button"
                        id="tab-btn-biodata"
                        onclick="switchProfileTab('biodata')"
                        class="shrink-0 lg:w-full text-center lg:text-left <?= $activeTab === 'biodata' ? $tabActiveClass : $tabInactiveClass ?> px-4 py-3 rounded-xl text-xs font-bold transition flex items-center justify-center lg:justify-start gap-2.5">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                        <span>Detail Akun</span>
                    </button>
                    <button type="button"
                        id="tab-btn-keamanan"
                        onclick="switchProfileTab('keamanan')"
                        class="shrink-0 lg:w-full text-center lg:text-left <?= $activeTab === 'keamanan' ? $tabActiveClass : $tabInactiveClass ?> px-4 py-3 rounded-xl text-xs font-bold transition flex items-center justify-center lg:justify-start gap-2.5">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                        <span>Keamanan &amp; Sandi</span>
                    </button>
                    <button type="button"
                        onclick="openLogoutModal(event)"
                        class="shrink-0 lg:w-full text-center lg:text-left bg-[#16161a]/80 border border-white/[0.05] text-red-400 hover:bg-red-500/10 hover:border-red-500/30 px-4 py-3 rounded-xl text-xs font-bold transition flex items-center justify-center lg:justify-start gap-2.5">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                        <span>Keluar Akun</span>
                    </button>
                </div>
            </div>

            <!-- FORMULIR UTAMA (8/9 kolom) -->
            <div class="lg:col-span-8 xl:col-span-9">
                
                <!-- ========================================================= -->
                <!-- TAB 1: DETAIL AKUN & DATA DIRI                            -->
                <!-- ========================================================= -->
                <div id="section-biodata" class="<?= $activeTab === 'biodata' ? '' : 'hidden' ?>">
                    <div id="biodata" class="bg-[#16161a]/95 border border-white/[0.06] rounded-3xl overflow-hidden shadow-2xl">
                        <div class="p-6 sm:p-8 border-b border-white/[0.06]">
                            <h3 class="text-sm sm:text-base font-extrabold tracking-wide uppercase text-white">Detail Akun &amp; Data Diri</h3>
                            <p class="mt-1 text-xs text-brand-muted leading-relaxed">
                                Pastikan data Anda sesuai dengan kartu identitas resmi untuk mempermudah proses verifikasi tiket masuk.
                            </p>
                        </div>

                        <form method="POST" action="./profile.php?tab=biodata" class="p-6 sm:p-8 space-y-6">
                            <input type="hidden" name="csrf" value="<?= csrf() ?>">
                            <input type="hidden" name="action" value="update_profile">

                            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                <div class="space-y-2">
                                    <label for="nama" class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider">Nama Lengkap</label>
                                    <input type="text" id="nama" name="nama" value="<?= e($user['nama']) ?>" required
                                        class="<?= $inputBaseClass ?> <?= $errorField === 'nama' ? 'border-red-500/70' : '' ?>">
                                </div>

                                <div class="space-y-2">
                                    <label for="no_telp_visual" class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider">Nomor Telepon</label>
                                    <div class="relative">
                                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pr-2.5 text-xs font-bold text-gray-400 border-r border-white/10 pointer-events-none select-none">
                                            +62
                                        </span>
                                        <input type="tel" id="no_telp_visual" inputmode="numeric" value="<?= e($noTelpClean) ?>" placeholder="812xxxxxxxx"
                                            class="<?= $inputBaseClass ?> pl-16">
                                        <input type="hidden" id="no_telp" name="no_telp" value="<?= e($noTelpClean !== '' ? '+62' . $noTelpClean : '') ?>">
                                    </div>
                                    <p class="text-[10px] text-gray-500">Ketik angka setelah 0, contoh 0812xxxx atau 812xxxx.</p>
                                </div>

                                <div class="space-y-2">
                                    <label class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider">Alamat Email</label>
                                    <input type="email" value="<?= e($user['email']) ?>" readonly
                                        class="w-full bg-[#0F0F11]/50 border border-white/[0.06] rounded-xl px-4 py-3 text-xs sm:text-sm text-gray-400 cursor-not-allowed outline-none">
                                    <p class="text-[10px] text-brand-muted">Hubungi CS untuk mengubah alamat email terdaftar.</p>
                                </div>

                                <div class="space-y-2">
                                    <label class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider">Peran Akun</label>
                                    <input type="text" value="<?= $role === 1 ? 'Pengunjung / User' : ($role === 2 ? 'Panitia' : 'Admin') ?>" readonly
                                        class="w-full bg-[#0F0F11]/50 border border-white/[0.06] rounded-xl px-4 py-3 text-xs sm:text-sm text-gray-400 cursor-not-allowed outline-none">
                                </div>
                            </div>

                            <div class="pt-5 border-t border-white/[0.06] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <p class="text-[11px] text-gray-500">Perubahan nama dan nomor telepon langsung tersimpan ke akun Anda.</p>
                                <button type="submit"
                                    class="w-full sm:w-auto px-6 py-3 text-xs font-extrabold tracking-wider text-white uppercase transition bg-brand-primary hover:bg-red-500 rounded-xl shadow-lg shadow-brand-primary/20">
                                    Simpan Perubahan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- TAB 2: KEAMANAN & KATA SANDI                              -->
                <!-- ========================================================= -->
                <div id="section-keamanan" class="<?= $activeTab === 'keamanan' ? '' : 'hidden' ?>">
                    <div id="keamanan" class="bg-[#16161a]/95 border border-white/[0.06] rounded-3xl overflow-hidden shadow-2xl">
                        <div class="p-6 sm:p-8 border-b border-white/[0.06]">
                            <h3 class="text-sm sm:text-base font-extrabold tracking-wide uppercase text-white">Ubah Kata Sandi</h3>
                            <p class="mt-1 text-xs text-brand-muted leading-relaxed">
                                Kata sandi baru wajib mencapai tingkat <strong class="text-gray-200">Sulit</strong> (minimal 8 karakter, kombinasi huruf besar, huruf kecil, dan angka tanpa urutan/berulang).
                            </p>
                        </div>

                        <form method="POST" action="./profile.php?tab=keamanan" id="passwordForm" class="p-6 sm:p-8 space-y-5" novalidate>
                            <input type="hidden" name="csrf" value="<?= csrf() ?>">
                            <input type="hidden" name="action" value="change_password">

                            <!-- Kata Sandi Lama -->
                            <div class="space-y-2">
                                <label for="old_password" class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider">Kata Sandi Lama</label>
                                <div class="relative">
                                    <input type="password" id="old_password" name="old_password" required placeholder="Masukkan kata sandi saat ini"
                                        class="<?= $inputBaseClass ?> pr-11 <?= $errorField === 'old_password' ? 'border-red-500/70' : '' ?>">
                                    <button type="button" onclick="togglePass('old_password', this)" aria-label="Tampilkan kata sandi"
                                        class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-gray-500 hover:text-gray-300 transition-colors focus:outline-none" tabindex="-1">
                                        <svg class="w-5 h-5 eye-closed" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                                        </svg>
                                        <svg class="w-5 h-5 eye-open hidden" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <!-- Grid 2 Kolom: Kata Sandi Baru & Konfirmasi -->
                            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                <div class="space-y-2">
                                    <label for="new_password" class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider">Kata Sandi Baru</label>
                                    <div class="relative">
                                        <input type="password" id="new_password" name="new_password" required minlength="8" placeholder="Minimal 8 karakter"
                                            class="<?= $inputBaseClass ?> pr-11 <?= $errorField === 'new_password' ? 'border-red-500/70' : '' ?>">
                                        <button type="button" onclick="togglePass('new_password', this)" aria-label="Tampilkan kata sandi"
                                            class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-gray-500 hover:text-gray-300 transition-colors focus:outline-none" tabindex="-1">
                                            <svg class="w-5 h-5 eye-closed" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                                            </svg>
                                            <svg class="w-5 h-5 eye-open hidden" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="space-y-2">
                                    <label for="confirm_password" class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider">Ulangi Kata Sandi Baru</label>
                                    <div class="relative">
                                        <input type="password" id="confirm_password" name="confirm_password" required minlength="8" placeholder="Ulangi kata sandi baru"
                                            class="<?= $inputBaseClass ?> pr-11 <?= $errorField === 'confirm_password' ? 'border-red-500/70' : '' ?>">
                                        <button type="button" onclick="togglePass('confirm_password', this)" aria-label="Tampilkan kata sandi"
                                            class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-gray-500 hover:text-gray-300 transition-colors focus:outline-none" tabindex="-1">
                                            <svg class="w-5 h-5 eye-closed" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                                            </svg>
                                            <svg class="w-5 h-5 eye-open hidden" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            </svg>
                                        </button>
                                    </div>
                                    <p id="match-hint" class="text-[10px] text-gray-500 hidden pt-0.5"></p>
                                </div>
                            </div>

                            <!-- Panel Indikator Kekuatan Password -->
                            <div id="password-strength-meter" class="hidden bg-[#0F0F11]/90 border border-white/[0.06] rounded-2xl p-4 space-y-2">
                                <div class="flex items-center justify-between text-[11px]">
                                    <span class="text-gray-400 font-medium">Kekuatan Kata Sandi</span>
                                    <span id="strength-label" class="font-bold text-gray-400">Belum diisi</span>
                                </div>
                                <div class="w-full bg-gray-800 rounded-full h-1.5 overflow-hidden">
                                    <div id="strength-bar" class="h-1.5 rounded-full" style="width: 0%; background-color: #374151;"></div>
                                </div>
                                <p id="strength-hint" class="text-[11px] text-gray-500 leading-relaxed">
                                    Minimal 8 karakter, huruf besar, huruf kecil, dan angka tanpa urutan/berulang.
                                </p>
                            </div>

                            <!-- Footer Form -->
                            <div class="pt-5 border-t border-white/[0.06] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <p class="text-[11px] text-gray-500">
                                    Wajib mencapai tingkat <strong class="text-gray-300">Sulit</strong>, minimal 8 karakter tanpa simbol khusus.
                                </p>
                                <button type="submit" id="btnUpdatePassword"
                                    class="w-full sm:w-auto bg-brand-primary hover:bg-red-500 text-white font-extrabold px-6 py-3 rounded-xl text-xs uppercase tracking-wider transition shadow-lg shadow-brand-primary/20 disabled:opacity-40 disabled:cursor-not-allowed disabled:shadow-none"
                                    disabled>
                                    Perbarui Sandi
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <!-- FOOTER -->
    <footer class="border-t border-white/[0.06] bg-[#0F0F11] py-6 sm:py-8 text-center text-[10px] sm:text-xs text-brand-muted">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <!-- MODAL POP-UP YAKIN KELUAR -->
    <div id="logoutModal" onclick="if(event.target===this) closeLogoutModal()"
         class="fixed inset-0 z-[120] items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
        <div class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-sm relative shadow-2xl shadow-red-900/30 overflow-hidden logout-modal-in">
            <div class="p-6 sm:p-7 text-center space-y-5">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-gradient-to-br from-red-500/20 to-red-800/20 border border-red-500/30 flex items-center justify-center">
                    <svg class="w-7 h-7 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                    </svg>
                </div>
                <div class="space-y-2">
                    <h3 class="text-lg font-extrabold tracking-tight">Yakin Ingin Keluar?</h3>
                    <p class="text-xs text-brand-muted leading-relaxed">
                        Anda akan keluar dari sesi akun ini dan harus login kembali untuk mengakses tiket serta dashboard.
                    </p>
                </div>
                <div class="flex gap-3 pt-1">
                    <button type="button" onclick="closeLogoutModal()"
                        class="flex-1 bg-white/5 hover:bg-white/10 border border-white/10 text-white text-xs font-bold py-3.5 rounded-xl transition">
                        Batal
                    </button>
                    <a href="../logout.php"
                        class="flex-1 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-xs font-extrabold py-3.5 rounded-xl transition shadow-lg shadow-red-900/30 flex items-center justify-center gap-2">
                        Ya, Keluar
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // =========================================================
        // 1. TOAST NOTIFIKASI SINGKAT (Muncul lalu hilang 3 detik)
        // =========================================================
        function showToast(message, type = 'error', duration = 3000) {
            const container = document.getElementById('toastContainer');
            if (!container) return;

            const isSuccess = (type === 'success');
            const toast = document.createElement('div');
            toast.className = 'toast-pop pointer-events-auto w-full px-4 py-3.5 rounded-2xl border shadow-2xl backdrop-blur-xl flex items-center gap-3 transition-all duration-300 ' +
                (isSuccess
                    ? 'text-emerald-400 border-emerald-500/30 bg-[#101a15]/95'
                    : 'text-red-400 border-red-500/30 bg-[#1c1013]/95');

            toast.innerHTML = `
                <span class="w-2 h-2 rounded-full flex-shrink-0 ${isSuccess ? 'bg-emerald-400' : 'bg-red-500'}"></span>
                <span class="flex-grow text-xs font-medium leading-relaxed">${message}</span>
                <button type="button" class="text-gray-500 hover:text-white leading-none text-base ml-1">&times;</button>
            `;

            toast.querySelector('button').addEventListener('click', () => removeToast(toast));

            container.innerHTML = '';
            container.appendChild(toast);

            setTimeout(() => removeToast(toast), duration);
        }

        function removeToast(toast) {
            if (!toast) return;
            toast.classList.add('opacity-0', '-translate-y-3');
            setTimeout(() => {
                if (toast.parentNode) toast.parentNode.removeChild(toast);
            }, 320);
        }

        <?php if ($error): ?>
            showToast(<?= json_encode($error) ?>, 'error', 3000);
        <?php elseif ($success): ?>
            showToast(<?= json_encode($success) ?>, 'success', 3000);
        <?php endif; ?>

        // =========================================================
        // 2. TAB SWITCHING (Detail Akun <-> Keamanan & Sandi)
        // =========================================================
        function switchProfileTab(tab) {
            const secBiodata  = document.getElementById('section-biodata');
            const secKeamanan = document.getElementById('section-keamanan');
            const btnBiodata  = document.getElementById('tab-btn-biodata');
            const btnKeamanan = document.getElementById('tab-btn-keamanan');

            const activeClasses   = ['bg-brand-primary/15', 'text-brand-primary', 'border-brand-primary/30'];
            const inactiveClasses = ['bg-[#16161a]/80', 'border-white/[0.05]', 'text-gray-400', 'hover:text-white', 'hover:border-white/10'];

            function applyBtnState(btn, isActive) {
                btn.classList.remove(...activeClasses, ...inactiveClasses);
                if (isActive) {
                    btn.classList.add(...activeClasses);
                } else {
                    btn.classList.add(...inactiveClasses);
                }
            }

            if (tab === 'keamanan') {
                secBiodata.classList.add('hidden');
                secKeamanan.classList.remove('hidden');
                applyBtnState(btnBiodata, false);
                applyBtnState(btnKeamanan, true);
            } else {
                secKeamanan.classList.add('hidden');
                secBiodata.classList.remove('hidden');
                applyBtnState(btnKeamanan, false);
                applyBtnState(btnBiodata, true);
            }

            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url);
        }

        // =========================================================
        // 3. SINKRONISASI NOMOR TELEPON +62
        // =========================================================
        const telpVisual = document.getElementById('no_telp_visual');
        const telpHidden = document.getElementById('no_telp');

        function sanitizePhoneInput(raw) {
            let digits = String(raw || '').replace(/\D+/g, '');
            if (digits.startsWith('0')) {
                digits = digits.replace(/^0+/, '');
            }
            if (digits.startsWith('62')) {
                digits = digits.slice(2).replace(/^0+/, '');
            }
            return digits;
        }

        if (telpVisual && telpHidden) {
            telpVisual.addEventListener('input', function () {
                const clean = sanitizePhoneInput(this.value);
                this.value = clean;
                telpHidden.value = clean ? ('+62' + clean) : '';
            });
        }

        // =========================================================
        // 4. TOGGLE ICON MATA KATA SANDI
        // =========================================================
        function togglePass(inputId, btn) {
            const input = document.getElementById(inputId);
            if (!input) return;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            const eyeClosed = btn.querySelector('.eye-closed');
            const eyeOpen = btn.querySelector('.eye-open');
            if (eyeClosed) eyeClosed.classList.toggle('hidden', show);
            if (eyeOpen) eyeOpen.classList.toggle('hidden', !show);
            btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        }

        // =========================================================
        // 5. EVALUASI KEKUATAN PASSWORD (Wajib Sulit, tanpa simbol)
        // =========================================================
        function hasSequentialPattern(password) {
            if (password.length < 3) return false;
            for (let i = 0; i <= password.length - 3; i++) {
                const a = password[i].toLowerCase().charCodeAt(0);
                const b = password[i + 1].toLowerCase().charCodeAt(0);
                const c = password[i + 2].toLowerCase().charCodeAt(0);

                const isAsc = (b === a + 1 && c === b + 1);
                const isDesc = (b === a - 1 && c === b - 1);

                if (isAsc || isDesc) {
                    const isAlpha = (a >= 97 && a <= 122 && c >= 97 && c <= 122);
                    const isDigit = (a >= 48 && a <= 57 && c >= 48 && c <= 57);
                    if (isAlpha || isDigit) return true;
                }
            }
            return false;
        }

        function evaluatePasswordStrength(password) {
            if (!password) {
                return {
                    score: 0,
                    level: 'empty',
                    label: 'Belum diisi',
                    color: '#374151',
                    hint: 'Minimal 8 karakter, huruf besar, huruf kecil, dan angka tanpa urutan/berulang.'
                };
            }

            const len = password.length;
            const hasLower = /[a-z]/.test(password);
            const hasUpper = /[A-Z]/.test(password);
            const hasNumber = /[0-9]/.test(password);
            const hasRepeat = /(.)\1{2,}/.test(password);
            const hasSeq = hasSequentialPattern(password);

            if (len < 8) {
                return {
                    score: Math.min(40, Math.max(15, len * 5)),
                    level: 'weak',
                    label: 'Mudah',
                    color: '#ef4444',
                    hint: 'Minimal 8 karakter dengan huruf besar, huruf kecil, dan angka.'
                };
            }

            let score = 40;
            if (len >= 12) score += 15;
            if (len >= 16) score += 10;

            if (hasLower) score += 10;
            if (hasUpper) score += 15;
            if (hasNumber) score += 15;

            if (hasRepeat) score -= 20;
            if (hasSeq) score -= 15;

            score = Math.max(0, Math.min(100, score));

            const isStrong = hasLower && hasUpper && hasNumber && !hasRepeat && !hasSeq;

            if (isStrong && score >= 80) {
                return {
                    score: 100,
                    level: 'strong',
                    label: 'Sulit',
                    color: '#10b981',
                    hint: 'Kata sandi sudah mencapai tingkat Sulit.'
                };
            }

            if (score >= 50) {
                return {
                    score: score,
                    level: 'medium',
                    label: 'Sedang',
                    color: '#f59e0b',
                    hint: 'Tambah huruf besar, huruf kecil, dan angka tanpa pola berurutan.'
                };
            }

            return {
                score: score,
                level: 'weak',
                label: 'Mudah',
                color: '#ef4444',
                hint: 'Minimal 8 karakter dengan huruf besar, huruf kecil, dan angka.'
            };
        }

        // =========================================================
        // 6. VALIDASI LIVE FORM UBAH KATA SANDI
        // =========================================================
        const oldPassInput      = document.getElementById('old_password');
        const newPassInput      = document.getElementById('new_password');
        const confirmPassInput  = document.getElementById('confirm_password');
        const strengthMeter     = document.getElementById('password-strength-meter');
        const strengthBar       = document.getElementById('strength-bar');
        const strengthLabel     = document.getElementById('strength-label');
        const strengthHint      = document.getElementById('strength-hint');
        const matchHint         = document.getElementById('match-hint');
        const btnUpdatePassword = document.getElementById('btnUpdatePassword');
        const passwordForm      = document.getElementById('passwordForm');

        function updatePasswordUI() {
            if (!oldPassInput || !newPassInput || !confirmPassInput) return false;

            const oldVal     = oldPassInput.value;
            const newVal     = newPassInput.value;
            const confirmVal = confirmPassInput.value;

            if (!newVal) {
                strengthMeter.classList.add('hidden');
            } else {
                strengthMeter.classList.remove('hidden');
                const res = evaluatePasswordStrength(newVal);
                strengthBar.style.width = res.score + '%';
                strengthBar.style.backgroundColor = res.color;
                strengthLabel.textContent = res.label;
                strengthLabel.style.color = res.color;
                strengthHint.textContent = res.hint;
                strengthHint.style.color = res.color;
            }

            if (!confirmVal) {
                matchHint.classList.add('hidden');
            } else {
                matchHint.classList.remove('hidden');
                if (newVal === confirmVal) {
                    matchHint.textContent = 'Konfirmasi kata sandi cocok.';
                    matchHint.style.color = '#10b981';
                } else {
                    matchHint.textContent = 'Konfirmasi kata sandi belum cocok.';
                    matchHint.style.color = '#ef4444';
                }
            }

            const res = evaluatePasswordStrength(newVal);
            let isValid = true;

            if (!oldVal || !newVal || newVal.length < 8 || newVal === oldVal || res.level !== 'strong' || !confirmVal || newVal !== confirmVal) {
                isValid = false;
            }

            if (btnUpdatePassword) {
                btnUpdatePassword.disabled = !isValid;
            }

            return isValid;
        }

        [oldPassInput, newPassInput, confirmPassInput].forEach(inp => {
            if (inp) inp.addEventListener('input', updatePasswordUI);
        });

        if (passwordForm) {
            passwordForm.addEventListener('submit', function (e) {
                if (!updatePasswordUI()) {
                    e.preventDefault();
                    switchProfileTab('keamanan');

                    const oldVal     = oldPassInput ? oldPassInput.value : '';
                    const newVal     = newPassInput ? newPassInput.value : '';
                    const confirmVal = confirmPassInput ? confirmPassInput.value : '';
                    const res        = evaluatePasswordStrength(newVal);
                    let msg = '';

                    if (!oldVal) msg = 'Kata sandi lama wajib diisi.';
                    else if (!newVal) msg = 'Kata sandi baru wajib diisi.';
                    else if (newVal.length < 8) msg = 'Kata sandi baru minimal 8 karakter.';
                    else if (newVal === oldVal) msg = 'Kata sandi baru tidak boleh sama dengan kata sandi lama.';
                    else if (res.level !== 'strong') msg = 'Kata sandi baru harus mencapai tingkat Sulit (huruf besar, kecil, angka, tanpa urutan/berulang).';
                    else if (!confirmVal) msg = 'Ulangi kata sandi baru wajib diisi.';
                    else if (newVal !== confirmVal) msg = 'Konfirmasi kata sandi baru belum cocok. Silakan sesuaikan terlebih dahulu.';

                    showToast(msg, 'error', 3000);
                }
            });
            updatePasswordUI();
        }

        // =========================================================
        // 7. MODAL LOGOUT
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
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeLogoutModal();
        });
    </script>
</body>
</html>