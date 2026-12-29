<?php
session_start();
require_once __DIR__ . '/../auth/google-config.php'; 

$host = "localhost";
$username = "root";
$password = "";
$database = "tiketing_konser";

$conn = new mysqli($host, $username, $password, $database);
$error = '';
$success = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $nama = $conn->real_escape_string($_POST['name']);
    $email = $conn->real_escape_string($_POST['email']);
    $pass = $_POST['password'];

    $cek_email = $conn->query("SELECT id FROM users WHERE email = '$email'");
    if ($cek_email->num_rows > 0) {
        $error = "Email sudah terdaftar. Silakan gunakan email lain atau login.";
    } else {
        $hashed_password = password_hash($pass, PASSWORD_DEFAULT);
        $insert = "INSERT INTO users (nama, email, password, role) VALUES ('$nama', '$email', '$hashed_password', 1)";
        
        if ($conn->query($insert) === TRUE) {
            $success = "Pendaftaran berhasil! Mengarahkan ke halaman login...";
            header("refresh:2;url=login.php");
        } else {
            $error = "Terjadi kesalahan: " . $conn->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun Baru - KanvasSuara</title>
    <link href="../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: { 
                extend: { 
                    colors: { 
                        brand: { primary: '#dc2626', muted: '#9ca3af', dark: '#0a0a0b', card: '#141416' } 
                    } 
                } 
            }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    
    <style> 
        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background: radial-gradient(circle at top right, #1a0a0a, #0a0a0b 60%);
        } 
        @keyframes pulse-slow {
            0%, 100% { opacity: 0.3; transform: scale(1); }
            50% { opacity: 0.6; transform: scale(1.05); }
        }
        .animate-pulse-slow { animation: pulse-slow 8s infinite; }
    </style>
</head>
<body class="text-white font-sans antialiased min-h-screen flex flex-col justify-between overflow-x-hidden relative">

    <!-- Ornamen Background -->
    <div class="fixed top-0 right-0 w-[500px] h-[500px] bg-red-600/10 rounded-full blur-[120px] pointer-events-none animate-pulse-slow z-0"></div>
    <div class="fixed bottom-0 left-0 w-[400px] h-[400px] bg-red-900/10 rounded-full blur-[100px] pointer-events-none z-0"></div>

    <header class="flex items-center justify-between w-full px-6 py-6 mx-auto max-w-7xl relative z-10">
        <a href="../index.php" class="flex items-center gap-3 group">
            <span class="text-base font-bold tracking-widest text-white transition group-hover:text-brand-primary">KANVAS<span class="text-brand-primary">SUARA</span></span>
        </a>
        <a href="../index.php" class="flex items-center gap-1 text-xs text-gray-400 transition hover:text-white">
            <span>←</span> Kembali ke Beranda
        </a>
    </header>

    <main class="w-full max-w-md px-4 py-8 mx-auto relative z-10 flex-grow flex flex-col justify-center">
        <div class="bg-[#141416]/70 backdrop-blur-2xl border border-white/5 rounded-3xl p-8 space-y-6 shadow-[0_0_50px_-12px_rgba(220,38,38,0.2)] relative overflow-hidden">
            
            <div class="flex justify-center mb-2">
                <div class="w-12 h-12 rounded-full bg-gradient-to-br from-red-500 to-red-800 flex items-center justify-center shadow-lg shadow-red-900/50">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path></svg>
                </div>
            </div>

            <div class="space-y-2 text-center">
                <h1 class="text-2xl font-bold tracking-tight">Buat Akun Baru</h1>
                <p class="text-xs text-brand-muted">Daftarkan dirimu untuk memesan tiket pertunjukan seni favoritmu di KanvasSuara.</p>
            </div>

            <?php if($error): ?>
                <div class="p-3 text-xs text-red-400 border border-red-500/20 bg-red-500/10 rounded-xl relative z-10"><?= $error ?></div>
            <?php endif; ?>
            <?php if($success): ?>
                <div class="p-3 text-xs text-green-400 border border-green-500/20 bg-green-500/10 rounded-xl relative z-10"><?= $success ?></div>
            <?php endif; ?>

            <form action="register.php" method="POST" class="space-y-4 relative z-10">
                <div class="space-y-1.5">
                    <label for="name" class="text-[10px] font-semibold uppercase tracking-wider text-brand-muted">Nama Lengkap</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-500 text-sm pointer-events-none">👤</span>
                        <input type="text" id="name" name="name" required placeholder="Ananda Budi" 
                            class="w-full bg-black/40 border border-white/10 focus:border-red-500 focus:ring-1 focus:ring-red-500/30 rounded-xl pl-10 pr-4 py-3 text-sm text-white placeholder-gray-600 outline-none transition duration-300">
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label for="email" class="text-[10px] font-semibold uppercase tracking-wider text-brand-muted">Alamat Email</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-500 text-sm pointer-events-none">✉️</span>
                        <input type="email" id="email" name="email" required placeholder="nama@mahasiswa.ac.id" 
                            class="w-full bg-black/40 border border-white/10 focus:border-red-500 focus:ring-1 focus:ring-red-500/30 rounded-xl pl-10 pr-4 py-3 text-sm text-white placeholder-gray-600 outline-none transition duration-300">
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- INPUT PASSWORD + TOMBOL LIHAT PASSWORD -->
                <!-- ========================================================= -->
                <div class="space-y-1.5">
                    <label for="password" class="text-[10px] font-semibold uppercase tracking-wider text-brand-muted">Kata Sandi</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-500 text-sm pointer-events-none">🔒</span>
                        <input type="password" id="password" name="password" required minlength="8" placeholder="Buat kata sandi minimal 8 karakter" 
                            class="w-full bg-black/40 border border-white/10 focus:border-red-500 focus:ring-1 focus:ring-red-500/30 rounded-xl pl-10 pr-12 py-3 text-sm text-white placeholder-gray-600 outline-none transition duration-300">
                        <!-- TOMBOL LIHAT PASSWORD -->
                        <button type="button" onclick="togglePassword('password', this)"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-500 hover:text-red-500 transition-colors duration-200 focus:outline-none"
                            aria-label="Tampilkan kata sandi" tabindex="-1">
                            <svg class="w-5 h-5 eye-open" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                            <svg class="w-5 h-5 eye-closed hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                            </svg>
                        </button>
                    </div>
                </div>
                <!-- ========================================================= -->

                <!-- ========================================================= -->
                <!-- Kotak Centang Syarat & Ketentuan -->
                <!-- ========================================================= -->
                <div class="pt-2">
                    <label class="flex items-start gap-3 cursor-pointer select-none group">
                        <div class="relative flex items-center justify-center mt-0.5">
                            <input type="checkbox" required class="peer appearance-none w-5 h-5 border border-gray-700 rounded bg-black/40 checked:bg-red-600 checked:border-red-600 transition-all duration-200 cursor-pointer">
                            <svg class="absolute w-3 h-3 text-white pointer-events-none opacity-0 peer-checked:opacity-100 transition-opacity duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                        </div>
                        <span class="text-[11px] text-brand-muted leading-relaxed group-hover:text-gray-300 transition">
                            Saya menyetujui <a href="#" class="text-red-500 hover:text-red-400 transition font-semibold">Syarat & Ketentuan</a> serta kebijakan privasi tiket KanvasSuara.
                        </span>
                    </label>
                </div>
                <!-- ========================================================= -->

                <button type="submit" class="w-full bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white font-bold py-3.5 px-4 rounded-xl text-sm tracking-wide transition-all duration-300 shadow-lg shadow-red-900/40 hover:shadow-red-900/60 transform hover:-translate-y-0.5 mt-2">
                    Daftar Akun Baru
                </button>
            </form>

            <div class="relative flex items-center py-2">
                <div class="flex-grow border-t border-white/5"></div>
                <span class="flex-shrink mx-4 text-[10px] text-gray-600 uppercase font-bold tracking-wider">Atau</span>
                <div class="flex-grow border-t border-white/5"></div>
            </div>

            <!-- Tombol Google Register -->
            <div id="buttonDiv" class="w-full flex justify-center relative z-10"></div>

            <p class="text-xs text-center text-brand-muted">
                Sudah punya akun? <a href="login.php" class="ml-1 font-semibold text-red-500 hover:text-red-400 transition">Masuk di sini</a>
            </p>
        </div>
    </main>

    <footer class="py-6 text-center text-[10px] text-gray-600 relative z-10">
        <p>&copy; <?= date("Y") ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <script>
        // =========================================================
        // TOGGLE LIHAT / SEMBUNYIKAN PASSWORD
        // =========================================================
        function togglePassword(inputId, btn) {
            const input = document.getElementById(inputId);
            const open = btn.querySelector('.eye-open');
            const closed = btn.querySelector('.eye-closed');
            if (input.type === 'password') {
                input.type = 'text';
                open.classList.add('hidden');
                closed.classList.remove('hidden');
                btn.setAttribute('aria-label', 'Sembunyikan kata sandi');
            } else {
                input.type = 'password';
                open.classList.remove('hidden');
                closed.classList.add('hidden');
                btn.setAttribute('aria-label', 'Tampilkan kata sandi');
            }
        }

        function handleCredentialResponse(response) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '../auth/google-auth.php'; 

            const hiddenField = document.createElement('input');
            hiddenField.type = 'hidden';
            hiddenField.name = 'credential';
            hiddenField.value = response.credential;

            form.appendChild(hiddenField);
            document.body.appendChild(form);
            form.submit();
        }

        window.onload = function () {
            google.accounts.id.initialize({
                client_id: "<?= GOOGLE_CLIENT_ID ?>", 
                callback: handleCredentialResponse
            });
            
            google.accounts.id.renderButton(
                document.getElementById("buttonDiv"),
                { 
                    theme: "filled_black", 
                    size: "large", 
                    width: "100%", 
                    text: "signup_with", 
                    shape: "pill" 
                }
            );
        };
    </script>
</body>
</html>
<?php $conn->close(); ?>