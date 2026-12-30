<?php
require __DIR__ . '/../includes/app.php';
$error = '';

// Mengembalikan '' jika berhasil, atau pesan error
function kirim_otp($email, $otp) {
    if (SMTP_EMAIL === '' || SMTP_PASS === '') return 'SMTP_EMAIL / SMTP_PASS di app.php masih kosong.';
    require_once __DIR__ . '/../vendor/autoload.php';
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $m->isSMTP();
        $m->Host = 'smtp.gmail.com';
        $m->SMTPAuth = true;
        $m->Username = SMTP_EMAIL;
        $m->Password = SMTP_PASS;
        $m->SMTPSecure = 'tls';
        $m->Port = 587;
        $m->setFrom(SMTP_EMAIL, 'KanvasSuara');
        $m->addAddress($email);
        $m->Subject = 'Kode Reset Password KanvasSuara';
        $m->Body = "Kode verifikasi Anda: $otp (berlaku 5 menit). Jangan bagikan kepada siapa pun.";
        $m->send();
        return '';
    } catch (Exception $ex) {
        return $m->ErrorInfo;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $email = trim($_POST['email']);
    unset($_SESSION['allow_reset']);

    $ada  = q('SELECT id FROM users WHERE email = ? AND status = 1', $email)->num_rows;
    $baru = q('SELECT id FROM password_resets WHERE email = ? AND created_at > NOW() - INTERVAL 60 SECOND', $email)->num_rows;

    if (!$ada) {
        $error = 'Email tidak terdaftar.';
    } elseif (!$baru) {
        $otp = sprintf('%06d', random_int(0, 999999));
        q('DELETE FROM password_resets WHERE email = ?', $email);
        q('INSERT INTO password_resets (email, token) VALUES (?, ?)', $email, password_hash($otp, PASSWORD_DEFAULT));
        $gagal = kirim_otp($email, $otp);
        if ($gagal) {
            q('DELETE FROM password_resets WHERE email = ?', $email);
            $error = 'Gagal mengirim: ' . $gagal;
        } else {
            $_SESSION['otp_waktu'] = time();
        }
    }

    if (!$error) {
        $_SESSION['reset_email'] = $email;
        go('verify-otp.php');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password - KanvasSuara</title>
    <link href="../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af' } } } } }</script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style> body { font-family: 'Plus Jakarta Sans', sans-serif; background: radial-gradient(circle at top right, #1a0a0a, #0a0a0b 60%); } </style>
</head>
<body class="text-white font-sans antialiased min-h-screen flex flex-col justify-between overflow-x-hidden">
    <header class="flex items-center justify-between w-full px-6 py-6 mx-auto max-w-7xl relative z-10">
        <a href="../index.php" class="flex items-center gap-3 group">
            <span class="text-base font-bold tracking-widest text-white transition group-hover:text-brand-primary">KANVAS<span class="text-brand-primary">SUARA</span></span>
        </a>
        <a href="login.php" class="flex items-center gap-1 text-xs text-gray-400 transition hover:text-white"><span>←</span> Kembali ke Login</a>
    </header>

    <main class="w-full max-w-md px-4 py-8 mx-auto relative z-10 flex-grow flex flex-col justify-center">
        <div class="bg-[#141416]/80 backdrop-blur-xl border border-gray-800/50 rounded-3xl p-8 space-y-6 shadow-2xl relative overflow-hidden">
            <div class="absolute w-40 h-40 rounded-full pointer-events-none -top-10 -right-10 bg-red-600/20 blur-[80px]"></div>
            <div class="space-y-2 relative z-10 text-center">
                <h1 class="text-2xl font-bold tracking-tight">Lupa Password?</h1>
                <p class="text-xs text-brand-muted">Masukkan email akun Anda untuk menerima kode OTP.</p>
            </div>
            <?php if ($error): ?>
                <div class="p-3 text-xs text-red-400 border border-red-500/20 bg-red-500/10 rounded-xl relative z-10"><?= e($error) ?></div>
            <?php endif; ?>
            <form action="forgot-password.php" method="POST" class="space-y-4 relative z-10">
                <input type="hidden" name="csrf" value="<?= csrf() ?>">
                <div class="space-y-1.5">
                    <label for="email" class="text-[10px] font-semibold uppercase tracking-wider text-brand-muted">Alamat Email</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-500 text-sm pointer-events-none">✉️</span>
                        <input type="email" id="email" name="email" required placeholder="nama@mahasiswa.ac.id" class="w-full bg-[#0a0a0b]/50 border border-gray-800 focus:border-red-500 focus:ring-1 focus:ring-red-500/20 rounded-xl pl-10 pr-4 py-3 text-sm text-white placeholder-gray-600 outline-none transition duration-200">
                    </div>
                </div>
                <button type="submit" class="w-full bg-[#0a0a0b] border border-gray-700 hover:bg-gray-900 text-white font-bold py-3.5 px-4 rounded-xl text-sm tracking-wide transition duration-200 mt-2">Kirim Kode Verifikasi</button>
            </form>
        </div>
    </main>

    <footer class="py-6 text-center text-[10px] text-gray-600 relative z-10">
        <p>&copy; <?= date("Y") ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>
</body>
</html>