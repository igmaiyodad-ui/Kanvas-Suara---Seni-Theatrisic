<?php
require __DIR__ . '/../includes/app.php';
$email = $_SESSION['reset_email'] ?? null;
if (!$email) go('forgot-password.php');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $r = q('SELECT id, token FROM password_resets WHERE email = ? AND attempts < 5 AND created_at > NOW() - INTERVAL 5 MINUTE', $email)->fetch_assoc();
    if ($r && password_verify($_POST['otp'] ?? '', $r['token'])) {
        q('DELETE FROM password_resets WHERE email = ?', $email);
        unset($_SESSION['otp_waktu']);
        $_SESSION['allow_reset'] = time() + 600;
        go('reset-password.php');   // lanjut ke sandi baru
    }
    if ($r) q('UPDATE password_resets SET attempts = attempts + 1, created_at = created_at WHERE id = ?', $r['id']);
    $error = 'Kode verifikasi salah atau sudah kedaluwarsa. Silakan coba lagi.';
}

$lewat   = time() - ($_SESSION['otp_waktu'] ?? 0);
$tunggu  = max(0, 60 - $lewat);
$berlaku = max(0, 300 - $lewat);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Kode - KanvasSuara</title>
    <link href="../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af' } } } } }</script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: radial-gradient(circle at top right, #1a0a0a, #0a0a0b 60%); }
        @keyframes pulse-slow { 0%, 100% { opacity: 0.3; transform: scale(1); } 50% { opacity: 0.6; transform: scale(1.05); } }
        .animate-pulse-slow { animation: pulse-slow 8s infinite; }
    </style>
</head>
<body class="text-white font-sans antialiased min-h-screen flex flex-col justify-between overflow-x-hidden relative">
    <div class="fixed top-0 right-0 w-[500px] h-[500px] bg-red-600/10 rounded-full blur-[120px] pointer-events-none animate-pulse-slow z-0"></div>
    <div class="fixed bottom-0 left-0 w-[400px] h-[400px] bg-red-900/10 rounded-full blur-[100px] pointer-events-none z-0"></div>

    <header class="flex items-center justify-between w-full px-6 py-6 mx-auto max-w-7xl relative z-10">
        <a href="../index.php" class="flex items-center gap-3 group">
            <span class="text-base font-bold tracking-widest text-white transition group-hover:text-brand-primary">KANVAS<span class="text-brand-primary">SUARA</span></span>
        </a>
    </header>

    <main class="w-full max-w-md px-4 py-8 mx-auto relative z-10 flex-grow flex flex-col justify-center">
        <div class="bg-[#141416]/80 backdrop-blur-xl border border-gray-800/50 rounded-3xl p-8 space-y-6 shadow-2xl relative overflow-hidden">
            <div class="absolute w-40 h-40 rounded-full pointer-events-none -top-10 -right-10 bg-red-600/20 blur-[80px]"></div>
            <div class="space-y-2 relative z-10 text-center">
                <div class="flex justify-center mb-4">
                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-red-500 to-red-800 flex items-center justify-center shadow-lg shadow-red-900/50">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                    </div>
                </div>
                <h1 class="text-2xl font-bold tracking-tight">Verifikasi Email</h1>
                <p class="text-xs text-brand-muted">Masukkan 6 digit kode verifikasi yang telah dikirim ke <strong class="text-white"><?= e($email) ?></strong>.</p>
            </div>
            <?php if ($error): ?>
                <div class="p-3 text-xs text-red-400 border border-red-500/20 bg-red-500/10 rounded-xl relative z-10 text-center"><?= e($error) ?></div>
            <?php endif; ?>

            <form action="verify-otp.php" method="POST" class="space-y-4 relative z-10">
                <input type="hidden" name="csrf" value="<?= csrf() ?>">
                <div class="space-y-1.5">
                    <label for="otp" class="text-[10px] font-semibold uppercase tracking-wider text-brand-muted text-center block">Kode Verifikasi (6 Digit)</label>
                    <input type="text" id="otp" name="otp" required maxlength="6" pattern="\d{6}" inputmode="numeric" autocomplete="one-time-code" placeholder="______" autofocus class="w-full bg-[#0a0a0b]/50 border border-gray-800 focus:border-red-500 focus:ring-1 focus:ring-red-500/20 rounded-xl px-4 py-4 text-center text-2xl tracking-[0.5em] font-bold text-white placeholder-gray-600 outline-none transition duration-200">
                </div>
                <p class="text-[11px] text-center text-brand-muted">Kode berlaku <span id="berlaku" class="font-bold text-white"></span></p>
                <button type="submit" class="w-full bg-gradient-to-r from-red-600 to-red-700 hover:from-red-500 hover:to-red-600 text-white font-bold py-3.5 px-4 rounded-xl text-sm tracking-wide transition duration-200 shadow-lg shadow-red-900/30 mt-2">Verifikasi Kode</button>
            </form>

            <form action="forgot-password.php" method="POST" class="text-xs text-center text-brand-muted relative z-10">
                <input type="hidden" name="csrf" value="<?= csrf() ?>">
                <input type="hidden" name="email" value="<?= e($email) ?>">
                Tidak menerima kode?
                <button type="submit" id="ulang" class="ml-1 font-semibold text-red-500 hover:text-red-400 transition disabled:text-gray-500 disabled:cursor-not-allowed">Kirim Ulang</button>
            </form>
            <p class="text-xs text-center text-brand-muted relative z-10">Salah email? <a href="forgot-password.php" class="ml-1 font-semibold text-red-500 hover:text-red-400 transition">Kembali</a></p>
        </div>
    </main>

    <footer class="py-6 text-center text-[10px] text-gray-600 relative z-10">
        <p>&copy; <?= date("Y") ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <script>
        const akhirTunggu  = Date.now() + <?= (int) $tunggu ?> * 1000;
        const akhirBerlaku = Date.now() + <?= (int) $berlaku ?> * 1000;
        const sisa = akhir => Math.max(0, Math.ceil((akhir - Date.now()) / 1000));

        function hitung() {
            const t = sisa(akhirTunggu), b = sisa(akhirBerlaku);
            const tombol = document.getElementById('ulang');
            tombol.disabled = t > 0;
            tombol.textContent = t > 0 ? `Kirim Ulang (${t} detik)` : 'Kirim Ulang';
            document.getElementById('berlaku').textContent = b > 0
                ? `${Math.floor(b / 60)}:${String(b % 60).padStart(2, '0')}`
                : 'sudah habis, kirim ulang kode';
        }
        hitung();
        setInterval(hitung, 1000);

        // Kirim otomatis setelah 6 angka
        const otp = document.getElementById('otp');
        let terkirim = false;
        otp.addEventListener('input', () => {
            otp.value = otp.value.replace(/\D/g, '').slice(0, 6);
            if (otp.value.length === 6 && !terkirim) {
                terkirim = true;
                otp.readOnly = true;
                otp.form.requestSubmit();
            }
        });
    </script>
</body>
</html>