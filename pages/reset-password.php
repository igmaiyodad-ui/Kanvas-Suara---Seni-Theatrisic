<?php
require __DIR__ . '/../includes/app.php';
$email = $_SESSION['reset_email'] ?? null;
if (!$email || ($_SESSION['allow_reset'] ?? 0) < time()) go('forgot-password.php');
$error = '';

/**
 * Cek pola berurutan (misal abc, 123, cba, 321).
 */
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

/**
 * Evaluasi kekuatan password di sisi server (minimal 8 karakter).
 */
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
        return ['score' => min(40, $len * 5), 'level' => 'weak', 'label' => 'Mudah'];
    }

    $score = 40;
    if ($len >= 16) {
        $score += 25;
    } elseif ($len >= 12) {
        $score += 15;
    }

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

/**
 * Validasi server-side.
 */
function validatePassword(string $password, string $confirmPassword): ?string
{
    $strength = evaluatePasswordStrength($password);

    if (strlen($password) < 8) {
        return 'Kata sandi minimal 8 karakter.';
    }
    if (strlen($password) > 128) {
        return 'Kata sandi maksimal 128 karakter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        return 'Harus mengandung huruf kecil.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Harus mengandung huruf besar.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Harus mengandung angka.';
    }
    if (preg_match('/(.)\1{2,}/', $password)) {
        return 'Tidak boleh ada karakter identik berturut-turut.';
    }
    if (hasSequentialPattern($password)) {
        return 'Tidak boleh ada urutan seperti abc atau 123.';
    }
    if ($strength['level'] !== 'strong') {
        return 'Kata sandi harus mencapai tingkat Sulit.';
    }
    if ($password !== $confirmPassword) {
        return 'Konfirmasi kata sandi tidak cocok.';
    }

    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $validationError = validatePassword($password, $confirmPassword);

    if ($validationError !== null) {
        $error = $validationError;
    } else {
        q('UPDATE users SET password = ?, remember_token = NULL WHERE email = ?',
          password_hash($password, PASSWORD_DEFAULT), $email);
        unset($_SESSION['reset_email'], $_SESSION['allow_reset']);
        go('login.php?reset=1');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - KanvasSuara</title>
    <link href="../dist/output.css" rel="stylesheet">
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
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: radial-gradient(circle at top right, #1a0a0a, #0a0a0b 60%);
        }
        #strength-bar {
            transition: width 0.3s ease, background-color 0.3s ease;
        }
    </style>
</head>
<body class="text-white font-sans antialiased min-h-screen flex flex-col justify-between overflow-x-hidden">
    <!-- Header -->
    <header class="flex items-center justify-between w-full px-6 py-5 mx-auto max-w-6xl relative z-10">
        <a href="../index.php" class="flex items-center gap-3 group">
            <span class="text-base font-bold tracking-widest text-white transition group-hover:text-brand-primary">
                KANVAS<span class="text-brand-primary">SUARA</span>
            </span>
        </a>

        <!-- Tautan Kanan Atas menuju forgot-password.php -->
        <a href="forgot-password.php" class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-400 hover:text-white transition-colors duration-200">
            <span>&larr;</span>
            <span>Kembali ke Login</span>
        </a>
    </header>

    <!-- Main Content -->
    <main class="w-full max-w-md px-4 py-4 mx-auto relative z-10 flex-grow flex flex-col justify-center">
        <div class="bg-[#141416]/80 backdrop-blur-xl border border-gray-800/50 rounded-3xl p-8 space-y-5 shadow-2xl relative overflow-hidden">
            <!-- Aksen Cahaya Latar Kartu -->
            <div class="absolute w-40 h-40 rounded-full pointer-events-none -top-10 -right-10 bg-red-600/20 blur-[80px]"></div>

            <!-- Judul -->
            <div class="space-y-1.5 relative z-10 text-center">
                <h1 class="text-2xl font-bold tracking-tight">Atur Ulang Kata Sandi</h1>
                <p class="text-xs text-brand-muted">
                    Masukkan kata sandi baru untuk akun <strong><?= e($email) ?></strong>.
                </p>
            </div>

            <!-- Pesan Error Server -->
            <?php if ($error): ?>
                <div class="p-3 text-xs text-red-400 border border-red-500/20 bg-red-500/10 rounded-xl relative z-10">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <!-- Form -->
            <form id="reset-form" action="reset-password.php" method="POST" class="space-y-4 relative z-10">
                <input type="hidden" name="csrf" value="<?= csrf() ?>">
                
                <!-- Kolom Kata Sandi Baru -->
                <div class="space-y-1.5">
                    <label for="password" class="text-[10px] font-semibold uppercase tracking-wider text-brand-muted">
                        Kata Sandi Baru
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-500 text-sm pointer-events-none">🔒</span>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            required
                            minlength="8"
                            maxlength="128"
                            autocomplete="new-password"
                            placeholder="Minimal 8 karakter"
                            class="w-full bg-[#0a0a0b]/50 border border-gray-800 focus:border-red-500 focus:ring-1 focus:ring-red-500/20 rounded-xl pl-10 pr-11 py-3 text-sm text-white placeholder-gray-600 outline-none transition duration-200"
                        >
                        <button
                            type="button"
                            id="toggle-password"
                            aria-label="Tampilkan kata sandi"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-500 hover:text-gray-300 focus:outline-none transition-colors duration-150"
                        >
                            <svg id="eye-closed-password" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                            <svg id="eye-open-password" class="w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </button>
                    </div>
                    
                    <!-- Indikator Kekuatan Password (Tersembunyi saat kosong, muncul saat diketik) -->
                    <div id="password-strength-meter" class="space-y-1.5 pt-1 hidden">
                        <div class="flex items-center justify-between text-[10px]">
                            <span class="text-gray-500">Kekuatan Kata Sandi:</span>
                            <span id="strength-label" class="font-bold text-gray-500">Belum diisi</span>
                        </div>
                        <div class="w-full bg-gray-800 rounded-full h-1.5 overflow-hidden">
                            <div id="strength-bar" class="h-1.5 rounded-full" style="width: 0%; background-color: #374151;"></div>
                        </div>
                        <p id="strength-hint" class="text-[10px] text-gray-500 leading-relaxed">
                            Minimal 8 karakter, huruf besar, kecil, dan angka.
                        </p>
                    </div>
                </div>

                <!-- Kolom Konfirmasi Kata Sandi -->
                <div class="space-y-1.5">
                    <label for="confirm_password" class="text-[10px] font-semibold uppercase tracking-wider text-brand-muted">
                        Konfirmasi Kata Sandi
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-500 text-sm pointer-events-none">🔒</span>
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            required
                            minlength="8"
                            maxlength="128"
                            autocomplete="new-password"
                            placeholder="Ulangi kata sandi baru"
                            class="w-full bg-[#0a0a0b]/50 border border-gray-800 focus:border-red-500 focus:ring-1 focus:ring-red-500/20 rounded-xl pl-10 pr-11 py-3 text-sm text-white placeholder-gray-600 outline-none transition duration-200"
                        >
                        <button
                            type="button"
                            id="toggle-confirm-password"
                            aria-label="Tampilkan konfirmasi kata sandi"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-500 hover:text-gray-300 focus:outline-none transition-colors duration-150"
                        >
                            <svg id="eye-closed-confirm" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                            <svg id="eye-open-confirm" class="w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </button>
                    </div>
                    <p id="match-hint" class="text-[10px] text-gray-500 hidden"></p>
                </div>

                <button
                    id="submit-btn"
                    type="submit"
                    class="w-full bg-gradient-to-r from-red-600 to-red-700 hover:from-red-500 hover:to-red-600 text-white font-bold py-3.5 px-4 rounded-xl text-sm tracking-wide transition duration-200 shadow-lg shadow-red-900/30 mt-2 disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    Simpan Kata Sandi Baru
                </button>
                <p id="submit-hint" class="text-[10px] text-center text-gray-500 hidden">
                    Kata sandi harus mencapai tingkat Sulit sebelum disimpan.
                </p>
            </form>
        </div>
    </main>

    <!-- Footer -->
    <footer class="py-5 text-center text-[10px] text-gray-600 relative z-10">
        <p>&copy; <?= date("Y") ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('reset-form');
        const passwordInput = document.getElementById('password');
        const confirmInput = document.getElementById('confirm_password');
        const strengthMeter = document.getElementById('password-strength-meter');
        const strengthBar = document.getElementById('strength-bar');
        const strengthLabel = document.getElementById('strength-label');
        const strengthHint = document.getElementById('strength-hint');
        const matchHint = document.getElementById('match-hint');
        const submitBtn = document.getElementById('submit-btn');
        const submitHint = document.getElementById('submit-hint');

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
                    hint: 'Minimal 8 karakter, huruf besar, kecil, dan angka.'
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
                    hint: 'Minimal 8 karakter dengan huruf besar, kecil, dan angka.'
                };
            }

            let score = 40;
            if (len >= 16) score += 25;
            else if (len >= 12) score += 15;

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
                    hint: 'Lengkapi huruf besar, huruf kecil, dan angka.'
                };
            }

            return {
                score: score,
                level: 'weak',
                label: 'Mudah',
                color: '#ef4444',
                hint: 'Minimal 8 karakter dengan huruf besar, kecil, dan angka.'
            };
        }

        function setupPasswordToggle(inputEl, buttonEl, eyeClosedId, eyeOpenId) {
            const eyeClosed = document.getElementById(eyeClosedId);
            const eyeOpen = document.getElementById(eyeOpenId);

            buttonEl.addEventListener('click', function () {
                const isPassword = inputEl.type === 'password';
                inputEl.type = isPassword ? 'text' : 'password';
                buttonEl.setAttribute('aria-label', isPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
                eyeClosed.classList.toggle('hidden', isPassword);
                eyeOpen.classList.toggle('hidden', !isPassword);
                inputEl.focus();
            });
        }

        setupPasswordToggle(passwordInput, document.getElementById('toggle-password'), 'eye-closed-password', 'eye-open-password');
        setupPasswordToggle(confirmInput, document.getElementById('toggle-confirm-password'), 'eye-closed-confirm', 'eye-open-confirm');

        function updateUI() {
            const hasValue = passwordInput.value.length > 0;

            // Tampilkan indikator kekuatan hanya ketika password sudah diketik
            if (!hasValue) {
                strengthMeter.classList.add('hidden');
                strengthBar.style.width = '0%';
                strengthBar.style.backgroundColor = '#374151';
                strengthLabel.textContent = 'Belum diisi';
                strengthLabel.style.color = '#6b7280';
                strengthHint.textContent = 'Minimal 8 karakter, huruf besar, kecil, dan angka.';
                strengthHint.style.color = '#6b7280';
            } else {
                strengthMeter.classList.remove('hidden');
                const result = evaluatePasswordStrength(passwordInput.value);
                strengthBar.style.width = result.score + '%';
                strengthBar.style.backgroundColor = result.color;
                strengthLabel.textContent = result.label;
                strengthLabel.style.color = result.color;
                strengthHint.textContent = result.hint;
                strengthHint.style.color = result.color;
            }

            if (!confirmInput.value) {
                matchHint.classList.add('hidden');
            } else {
                matchHint.classList.remove('hidden');
                if (passwordInput.value === confirmInput.value) {
                    matchHint.textContent = 'Konfirmasi kata sandi cocok.';
                    matchHint.style.color = '#10b981';
                } else {
                    matchHint.textContent = 'Konfirmasi kata sandi belum cocok.';
                    matchHint.style.color = '#ef4444';
                }
            }

            const result = evaluatePasswordStrength(passwordInput.value);
            const isStrong = result.level === 'strong';
            const isMatch = passwordInput.value !== '' && passwordInput.value === confirmInput.value;

            submitBtn.disabled = !(isStrong && isMatch);
            submitHint.classList.toggle('hidden', isStrong && isMatch);
        }

        passwordInput.addEventListener('input', updateUI);
        confirmInput.addEventListener('input', updateUI);

        form.addEventListener('submit', function (event) {
            const result = evaluatePasswordStrength(passwordInput.value);
            if (result.level !== 'strong') {
                event.preventDefault();
                passwordInput.focus();
            }
        });

        updateUI();
    });
    </script>
</body>
</html> 