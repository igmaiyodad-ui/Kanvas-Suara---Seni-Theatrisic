<?php
<<<<<<< HEAD
require __DIR__ . '/../includes/app.php';
=======
session_start();
require_once __DIR__ . '/../auth/google-config.php';

// KONEKSI DATABASE (SUPABASE / POSTGRESQL)
$db_host = getenv('DB_HOST') ?: 'aws-1-ap-southeast-1.pooler.supabase.com';
$db_user = getenv('DB_USER') ?: 'postgres.lklxwtthqahgraaxkxgr';
$db_pass = getenv('DB_PASS') ?: '';
$db_name = getenv('DB_NAME') ?: 'postgres';
$db_port = (int)(getenv('DB_PORT') ?: 5432);

try {
    $dsn = "pgsql:host=$db_host;port=$db_port;dbname=$db_name;sslmode=require";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ]);
} catch (PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}
>>>>>>> 79e5d509cd6218493cd51fd451934977df78b927

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['konser'])) {
    $_SESSION['tujuan_konser'] = (int) $_GET['konser'];
}
if (!empty($_SESSION['user_id'])) arahkan();

$daftar = ['google' => 'Login Google gagal, silakan coba lagi.', 'nonaktif' => 'Akun Anda dinonaktifkan.'];
$error = $daftar[$_GET['error'] ?? ''] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $u = q('SELECT * FROM users WHERE email = ?', trim($_POST['email']))->fetch_assoc();
    if (!$u || !password_verify($_POST['password'], $u['password'] ?? '')) {
        $error = 'Email atau kata sandi salah. Jika mendaftar dengan Google, pakai tombol Google.';
    } elseif ((int) $u['status'] !== 1) {
        $error = $daftar['nonaktif'];
    } else {
<<<<<<< HEAD
        isi_sesi($u);
        if (isset($_POST['remember'])) ingat($u['id']);
        arahkan();
=======
        unset($_SESSION['tujuan_konser']);
    }
}

function arahkan($role) {
    if ($role == 3) {
        $url = "admin/dashboard.php";
    } elseif ($role == 2) {
        $url = "panitia/dashboard.php";
    } elseif (!empty($_SESSION['tujuan_konser'])) {
        $url = "detail-konser.php?id=" . $_SESSION['tujuan_konser'];
        unset($_SESSION['tujuan_konser']);
    } else {
        $url = "user/dashboard.php";
    }
    header("Location: $url");
    exit;
}

function masuk($row) {
    session_regenerate_id(true);
    $_SESSION['user_id'] = $row['id'];
    $_SESSION['nama'] = $row['nama'];
    $_SESSION['role'] = $row['role'];
    arahkan($row['role']);
}

if (isset($_SESSION['user_id'])) {
    arahkan($_SESSION['role'] ?? 1);
}

// Login otomatis dari "Ingat perangkat ini"
if (isset($_COOKIE['remember_user'])) {
    $hash = hash('sha256', $_COOKIE['remember_user']);
    $stmt = $pdo->prepare("SELECT id, nama, role FROM users WHERE remember_token = :token LIMIT 1");
    $stmt->execute([':token' => $hash]);
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        masuk($row);
    }
}

$error = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = $_POST['email'] ?? '';
    $stmt = $pdo->prepare("SELECT id, nama, password, role FROM users WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        $error = "Email tidak terdaftar. Silakan daftar terlebih dahulu.";
    } elseif (!password_verify($_POST['password'] ?? '', $row['password'] ?? '')) {
        $error = "Kata sandi salah. Silakan coba lagi.";
    } else {
        if (isset($_POST['remember'])) {
            $token = bin2hex(random_bytes(32));
            $hash = hash('sha256', $token);
            $up = $pdo->prepare("UPDATE users SET remember_token = :token WHERE id = :id");
            $up->execute([':token' => $hash, ':id' => $row['id']]);
            setcookie('remember_user', $token, time() + 86400 * 30, "/", "", false, true);
        } else {
            setcookie('remember_user', '', time() - 3600, "/");
        }
        masuk($row);
>>>>>>> 79e5d509cd6218493cd51fd451934977df78b927
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk ke Akun - KanvasSuara</title>
    <link href="../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { colors: { brand: { primary: '#dc2626', muted: '#9ca3af', dark: '#0a0a0b', card: '#141416' } } } } }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: radial-gradient(circle at top right, #1a0a0a, #0a0a0b 60%); }
        @keyframes pulse-slow { 0%, 100% { opacity: 0.3; transform: scale(1); } 50% { opacity: 0.6; transform: scale(1.05); } }
        .animate-pulse-slow { animation: pulse-slow 8s infinite; }
        #buttonDiv { width: 100%; display: flex; justify-content: center; }
        #buttonDiv iframe { max-width: 100% !important; margin: 0 auto !important; }
        @media (max-width: 768px) {
            input[type="email"], input[type="password"] { font-size: 16px !important; }
        }
    </style>
</head>
<body class="text-white font-sans antialiased min-h-screen flex flex-col justify-between overflow-x-hidden relative">
    <div class="fixed top-0 right-0 w-[300px] sm:w-[500px] h-[300px] sm:h-[500px] bg-red-600/10 rounded-full blur-[100px] sm:blur-[120px] pointer-events-none animate-pulse-slow z-0"></div>
    <div class="fixed bottom-0 left-0 w-[250px] sm:w-[400px] h-[250px] sm:h-[400px] bg-red-900/10 rounded-full blur-[90px] sm:blur-[100px] pointer-events-none z-0"></div>

    <header class="flex items-center justify-between w-full px-4 sm:px-6 py-4 sm:py-6 mx-auto max-w-7xl relative z-10">
        <a href="../index.php" class="flex items-center gap-3 group">
            <span class="text-sm sm:text-base font-bold tracking-widest text-white transition group-hover:text-brand-primary">KANVAS<span class="text-brand-primary">SUARA</span></span>
        </a>
        <a href="../index.php" class="flex items-center gap-1 text-[11px] sm:text-xs text-gray-400 transition hover:text-white">
            <span>&larr;</span> Kembali ke Beranda
        </a>
    </header>

    <main class="w-full max-w-md px-4 py-6 sm:py-8 mx-auto relative z-10 flex-grow flex flex-col justify-center">
        <div class="bg-[#141416]/70 backdrop-blur-2xl border border-white/5 rounded-2xl sm:rounded-3xl p-6 sm:p-8 space-y-5 sm:space-y-6 shadow-[0_0_50px_-12px_rgba(220,38,38,0.2)] relative overflow-hidden">
            <div class="flex justify-center mb-1">
                <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-gradient-to-br from-red-500 to-red-800 flex items-center justify-center shadow-lg shadow-red-900/50">
                    <svg class="w-5 h-5 sm:w-6 sm:h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                    </svg>
                </div>
            </div>
            <div class="space-y-1.5 text-center">
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight">Selamat Datang Kembali</h1>
                <p class="text-[11px] sm:text-xs text-brand-muted leading-relaxed">Masukkan akun KanvasSuara Anda untuk mulai mengeksplorasi pertunjukan seni terbaik.</p>
            </div>

            <?php if ($error): ?>
                <div class="p-3 text-xs text-red-400 border border-red-500/20 bg-red-500/10 rounded-xl relative z-10"><?= e($error) ?></div>
            <?php endif; ?>
            <?php if (isset($_GET['reset'])): ?>
                <div class="p-3 text-xs text-green-400 border border-green-500/20 bg-green-500/10 rounded-xl">Kata sandi berhasil diubah. Silakan masuk.</div>
            <?php endif; ?>

            <form action="login.php" method="POST" class="space-y-4 relative z-10">
                <input type="hidden" name="csrf" value="<?= csrf() ?>">
                <div class="space-y-1.5">
                    <label for="email" class="text-[10px] font-semibold uppercase tracking-wider text-brand-muted">Alamat Email</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-500 pointer-events-none">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
                            </svg>
                        </span>
                        <input type="email" id="email" name="email" required placeholder="nama@mahasiswa.ac.id" value="<?= e($_POST['email'] ?? '') ?>" class="w-full bg-black/40 border border-white/10 focus:border-red-500 focus:ring-1 focus:ring-red-500/30 rounded-xl pl-10 pr-4 py-3 text-sm sm:text-xs text-white placeholder-gray-600 outline-none transition duration-300">
                    </div>
                </div>
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label for="password" class="text-[10px] font-semibold uppercase tracking-wider text-brand-muted">Kata Sandi</label>
                        <a href="forgot-password.php" class="text-[10px] text-red-500 hover:text-red-400 transition font-medium">Lupa Password?</a>
                    </div>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-500 pointer-events-none">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                            </svg>
                        </span>
                        <input type="password" id="password" name="password" required placeholder="••••••••" class="w-full bg-black/40 border border-white/10 focus:border-red-500 focus:ring-1 focus:ring-red-500/30 rounded-xl pl-10 pr-12 py-3 text-sm sm:text-xs text-white placeholder-gray-600 outline-none transition duration-300">
                        <button type="button" onclick="togglePassword('password', this)" class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-500 hover:text-red-500 transition-colors duration-200 focus:outline-none" aria-label="Tampilkan kata sandi" tabindex="-1">
                            <svg class="w-5 h-5 eye-open" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                            <svg class="w-5 h-5 eye-closed hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="flex items-center justify-between pt-1">
                    <label class="flex items-center cursor-pointer group">
                        <div class="relative">
                            <input type="checkbox" name="remember" class="sr-only peer" <?= isset($_POST['remember']) ? 'checked' : '' ?>>
                            <div class="w-10 h-6 bg-gray-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-red-600 shadow-inner"></div>
                        </div>
                        <span class="ml-3 text-xs text-brand-muted group-hover:text-white transition">Ingat perangkat ini</span>
                    </label>
                </div>
                <button type="submit" class="w-full bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white font-bold py-3.5 px-4 rounded-xl text-xs sm:text-sm tracking-wide transition-all duration-300 shadow-lg shadow-red-900/40 hover:shadow-red-900/60 transform hover:-translate-y-0.5 mt-1">Masuk Sekarang</button>
            </form>

            <div class="relative flex items-center py-1">
                <div class="flex-grow border-t border-white/5"></div>
                <span class="flex-shrink mx-4 text-[10px] text-gray-600 uppercase font-bold tracking-wider">Atau</span>
                <div class="flex-grow border-t border-white/5"></div>
            </div>
            <div id="buttonDiv" class="w-full flex justify-center relative z-10"></div>
            <p class="text-xs text-center text-brand-muted">Belum terdaftar? <a href="register.php" class="ml-1 font-semibold text-red-500 hover:text-red-400 transition">Buat Akun Baru</a></p>
        </div>
    </main>

    <footer class="py-5 text-center text-[10px] text-gray-600 relative z-10">
        <p>&copy; <?= date("Y") ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <form id="googleForm" method="POST" action="../auth/google-auth.php">
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="credential">
    </form>
    <script>
        function togglePassword(inputId, btn) {
            const input = document.getElementById(inputId);
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.querySelector('.eye-open').classList.toggle('hidden', show);
            btn.querySelector('.eye-closed').classList.toggle('hidden', !show);
        }
        window.onload = function () {
            const btnDiv = document.getElementById("buttonDiv");
            const dynamicWidth = Math.min(320, Math.max(200, (btnDiv.clientWidth || 280)));

            google.accounts.id.initialize({
                client_id: "<?= GOOGLE_CLIENT_ID ?>",
                callback: r => {
                    const f = document.getElementById('googleForm');
                    f.credential.value = r.credential;
                    f.submit();
                }
            });
            google.accounts.id.renderButton(btnDiv, {
                theme: "filled_black",
                size: "large",
                width: dynamicWidth,
                text: "signin_with",
                shape: "pill"
            });

            window.addEventListener('resize', () => {
                const w = Math.min(320, Math.max(200, (btnDiv.clientWidth || 280)));
                google.accounts.id.renderButton(btnDiv, {
                    theme: "filled_black",
                    size: "large",
                    width: w,
                    text: "signin_with",
                    shape: "pill"
                });
            });
        };
    </script>
</body>
<<<<<<< HEAD
</html>
=======
</html>
<?php $pdo = null; ?>
>>>>>>> 79e5d509cd6218493cd51fd451934977df78b927
