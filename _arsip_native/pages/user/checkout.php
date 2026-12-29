<?php
require __DIR__ . '/../../includes/app.php';

// Pastikan autoloader PHPMailer dimuat
$autoloadPath = __DIR__ . '/../../vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
}

// Fallback konfigurasi SMTP jika belum didefinisikan di app.php
if (!defined('SMTP_EMAIL')) define('SMTP_EMAIL', getenv('SMTP_EMAIL') ?: 'igmaiyoda10@gmail.com');
if (!defined('SMTP_PASS'))  define('SMTP_PASS',  getenv('SMTP_PASS')  ?: 'dxbc nbro xitz eyhs');

// Ambil token Fonnte dari config_wa.php
$waConfigFile = __DIR__ . '/../../includes/config_wa.php';
$waConfig = file_exists($waConfigFile) ? require $waConfigFile : ['fonnte_token' => getenv('FONNTE_TOKEN') ?: ''];
$fonnteToken = $waConfig['fonnte_token'] ?? '';

$konserId  = (int) ($_GET['konser'] ?? 0);
$ticketCat = (int) ($_GET['ticket_category'] ?? 0);

if (empty($_SESSION['user_id'])) {
    go("../login.php?konser=$konserId");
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

function formatTanggalIndo(?string $dateStr): string
{
    if (!$dateStr) return '-';
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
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

function isValidIndoMobile(string $cleanDigits): bool
{
    // Nomor HP Indonesia setelah awalan 0/+62 harus diawali angka 8 dan panjang 9-13 digit
    return (bool) preg_match('/^8[0-9]{8,12}$/', $cleanDigits);
}

function maskPhone(string $phone): string
{
    $digits = cleanNoTelp($phone);
    if (strlen($digits) < 6) return '+62' . $digits;
    return '+62' . substr($digits, 0, 3) . '****' . substr($digits, -3);
}

function maskEmail(string $email): string
{
    $parts = explode('@', $email);
    if (count($parts) !== 2) return $email;
    $name = $parts[0];
    $domain = $parts[1];
    $len = strlen($name);
    if ($len <= 2) return $name[0] . '***@' . $domain;
    return substr($name, 0, 2) . str_repeat('*', max(2, $len - 3)) . substr($name, -1) . '@' . $domain;
}

/**
 * Kirim OTP via WhatsApp Fonnte
 */
function kirimOtpWa(string $noTelpFull, string $otp, string $token): array
{
    if (empty($token)) {
        return ['success' => false, 'message' => 'Token Fonnte belum diatur.'];
    }

    $target = ltrim($noTelpFull, '+');
    $pesan  = "Kode OTP KanvasSuara Anda: {$otp}. Berlaku 5 menit. JANGAN bagikan kode ini kepada siapa pun.";

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL            => 'https://api.fonnte.com/send',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => [
            'target'      => $target,
            'message'     => $pesan,
            'countryCode' => '62',
        ],
        CURLOPT_HTTPHEADER     => ['Authorization: ' . $token],
    ]);

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($curl);
    curl_close($curl);

    if ($curlErr) {
        return ['success' => false, 'message' => 'Koneksi gateway WA gagal: ' . $curlErr];
    }

    $json = json_decode((string) $response, true);
    if ($httpCode !== 200 || (isset($json['status']) && $json['status'] === false)) {
        $reason = $json['reason'] ?? 'Gateway menolak permintaan.';
        return ['success' => false, 'message' => $reason];
    }

    return ['success' => true, 'message' => 'OTP dikirim via WhatsApp.'];
}

/**
 * Kirim OTP via Email (PHPMailer SMTP Gmail)
 */
function kirimOtpEmail(string $toEmail, string $otp, string $namaTujuan = ''): array
{
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Alamat email tidak valid.'];
    }
    if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
        return ['success' => false, 'message' => 'Library PHPMailer belum terpasang (jalankan composer install).'];
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_EMAIL;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = (int) (getenv('SMTP_PORT') ?: 465);
        $mail->Timeout    = 10;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(SMTP_EMAIL, 'KanvasSuara');
        $mail->addAddress($toEmail, $namaTujuan ?: 'Pemesan');
        $mail->isHTML(true);
        $mail->Subject = 'Kode OTP Verifikasi - KanvasSuara';

        $safeOtp = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
        $mail->Body = "
            <div style='font-family:Arial,sans-serif;background:#0F0F11;color:#ffffff;padding:24px;border-radius:12px;'>
                <h2 style='color:#dc2626;margin-top:0;'>Verifikasi OTP KanvasSuara</h2>
                <p style='font-size:14px;color:#d1d5db;'>Gunakan kode OTP berikut untuk melanjutkan pembayaran tiket Anda:</p>
                <div style='font-size:28px;font-weight:bold;letter-spacing:6px;color:#ffffff;background:#16161a;padding:14px 20px;border-radius:8px;display:inline-block;margin:10px 0;border:1px solid #dc2626;'>
                    {$safeOtp}
                </div>
                <p style='font-size:12px;color:#9ca3af;'>Kode ini berlaku selama 5 menit. Jangan berikan kode ini kepada siapa pun.</p>
            </div>
        ";
        $mail->AltBody = "Kode OTP KanvasSuara Anda: {$otp}. Berlaku 5 menit.";

        $mail->send();
        return ['success' => true, 'message' => 'OTP dikirim via Email.'];
    } catch (\Throwable $e) {
        error_log('PHPMailer Error: ' . $mail->ErrorInfo);
        return ['success' => false, 'message' => 'Gagal kirim email: ' . ($mail->ErrorInfo ?: $e->getMessage())];
    }
}

// =========================================================
// HANDLER AJAX OTP (send_otp & verify_otp)
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    try {
        cek_csrf();
        $action = $_POST['action'];

        // 1. Kirim OTP
        if ($action === 'send_otp') {
            $noTelpRaw   = trim($_POST['no_telp'] ?? '');
            $noTelpClean = cleanNoTelp($noTelpRaw);
            $emailInput  = trim($_POST['email'] ?? '');
            $namaInput   = trim($_POST['nama'] ?? '');

            if (!isValidIndoMobile($noTelpClean)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Nomor WhatsApp tidak valid. Harus diawali angka 8 setelah +62 (contoh: 81234567890 / 087723278078).'
                ]);
                exit;
            }

            if (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['success' => false, 'message' => 'Alamat email tidak valid.']);
                exit;
            }

            // Cooldown 30 detik
            if (!empty($_SESSION['checkout_otp']['last_sent']) && (time() - (int) $_SESSION['checkout_otp']['last_sent']) < 30) {
                $wait = 30 - (time() - (int) $_SESSION['checkout_otp']['last_sent']);
                echo json_encode(['success' => false, 'message' => "Tunggu {$wait} detik sebelum meminta kode OTP baru."]);
                exit;
            }

            $noTelpFull = '+62' . $noTelpClean;
            $otp        = (string) random_int(100000, 999999);

            // Coba kirim via WhatsApp dan Email
            $waRes    = kirimOtpWa($noTelpFull, $otp, $fonnteToken);
            $emailRes = kirimOtpEmail($emailInput, $otp, $namaInput);

            if (!$waRes['success'] && !$emailRes['success']) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Gagal mengirim OTP. WA: ' . $waRes['message'] . ' | Email: ' . $emailRes['message']
                ]);
                exit;
            }

            // Simpan OTP di sesi
            $_SESSION['checkout_otp'] = [
                'code'      => $otp,
                'phone'     => $noTelpFull,
                'email'     => $emailInput,
                'expires'   => time() + 300,
                'last_sent' => time(),
                'attempts'  => 0,
            ];

            // Simpan nomor WA & nama terbaru ke tabel users
            $stmtUp = $conn->prepare('UPDATE users SET no_telp = ?, nama = ? WHERE id = ?');
            $stmtUp->bind_param('ssi', $noTelpFull, $namaInput, $userId);
            $stmtUp->execute();
            $stmtUp->close();
            $_SESSION['nama'] = $namaInput;

            // Susun pesan status pengiriman
            $sentTo = [];
            if ($waRes['success']) $sentTo[] = 'WhatsApp ' . maskPhone($noTelpFull);
            if ($emailRes['success']) $sentTo[] = 'Email ' . maskEmail($emailInput);

            $msg = 'Kode OTP telah dikirim ke ' . implode(' & ', $sentTo) . '.';
            if (!$waRes['success'] && $emailRes['success']) {
                $msg = 'Gateway WA sedang tidak aktif, kode OTP dikirim ke Email ' . maskEmail($emailInput) . '.';
            }

            echo json_encode([
                'success'      => true,
                'message'      => $msg,
                'maskedPhone'  => maskPhone($noTelpFull),
                'maskedEmail'  => $emailRes['success'] ? maskEmail($emailInput) : null,
                'wa_success'   => $waRes['success'],
                'email_success'=> $emailRes['success'],
            ]);
            exit;
        }

        // 2. Verifikasi OTP
        if ($action === 'verify_otp') {
            $otpInput    = preg_replace('/\D+/', '', trim($_POST['otp'] ?? ''));
            $noTelpClean = cleanNoTelp($_POST['no_telp'] ?? '');
            $noTelpFull  = '+62' . $noTelpClean;

            $saved = $_SESSION['checkout_otp'] ?? null;

            if (!$saved) {
                echo json_encode(['success' => false, 'message' => 'Sesi OTP tidak ditemukan. Silakan kirim ulang OTP.']);
                exit;
            }

            if (time() > (int) $saved['expires']) {
                unset($_SESSION['checkout_otp']);
                echo json_encode(['success' => false, 'message' => 'Kode OTP sudah kedaluwarsa. Silakan kirim ulang.']);
                exit;
            }

            if ($saved['phone'] !== $noTelpFull) {
                echo json_encode(['success' => false, 'message' => 'Nomor WhatsApp berubah. Silakan minta OTP baru.']);
                exit;
            }

            if ((int) $saved['attempts'] >= 5) {
                unset($_SESSION['checkout_otp']);
                echo json_encode(['success' => false, 'message' => 'Terlalu banyak percobaan salah. Minta OTP baru.']);
                exit;
            }

            if (strlen($otpInput) !== 6 || !hash_equals($saved['code'], $otpInput)) {
                $_SESSION['checkout_otp']['attempts'] = (int) $saved['attempts'] + 1;
                echo json_encode(['success' => false, 'message' => 'Kode OTP salah. Periksa kembali 6 digit kode Anda.']);
                exit;
            }

            // OTP Valid
            unset($_SESSION['checkout_otp']);

            $namaInput  = trim($_POST['nama'] ?? '');
            $emailInput = trim($_POST['email'] ?? '');

            $query = http_build_query([
                'konser'          => $konserId,
                'ticket_category' => $ticketCat,
                'nama'            => $namaInput,
                'email'           => $emailInput,
                'no_telp'         => $noTelpFull,
            ]);

            echo json_encode([
                'success'  => true,
                'redirect' => './pembayaran.php?' . $query
            ]);
            exit;
        }

        echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenal.']);
        exit;
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()]);
        exit;
    }
}

// =========================================================
// AMBIL DATA PENGGUNA, KONSER, TIKET
// =========================================================
$user = db_one('SELECT id, nama, email, no_telp, role FROM users WHERE id = ? AND status = 1 LIMIT 1', $userId);
if (!$user) go('../logout.php');

$k = db_one('SELECT * FROM konser WHERE id = ? AND status = 1 LIMIT 1', $konserId);
if (!$k) go('./konser.php');

if ($ticketCat <= 0) {
    go("./detail-konser.php?id=$konserId");
}

$tiket = db_one('SELECT * FROM jenis_tiket WHERE id = ? AND konser_id = ? LIMIT 1', $ticketCat, $konserId);
if (!$tiket || (int) $tiket['tersisa'] <= 0) {
    go("./detail-konser.php?id=$konserId");
}

$poster = $k['poster'] ?: 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?q=80&w=1074&auto=format&fit=crop';
if (!preg_match('#^(https?:|/|\.\./)#', $poster)) {
    $poster = '../../' . ltrim($poster, '/');
}

$BIAYA_LAYANAN = 2000;
$hargaSatuan   = (float) $tiket['harga'];
$subtotal      = $hargaSatuan;
$biayaLayanan  = $hargaSatuan > 0 ? $BIAYA_LAYANAN : 0;
$totalBayar    = $subtotal + $biayaLayanan;

$rupiah = fn($n) => (float) $n > 0 ? 'IDR ' . number_format((float) $n, 0, ',', '.') : 'Gratis';

$noTelpClean = cleanNoTelp($user['no_telp'] ?? '');
if (!isValidIndoMobile($noTelpClean)) {
    $noTelpClean = '';
}
$noTelpFull  = $noTelpClean !== '' ? '+62' . $noTelpClean : '';

$input = 'w-full bg-[#0F0F11] border border-gray-800 focus:border-brand-primary rounded-xl px-4 py-3 text-xs sm:text-sm outline-none transition text-white placeholder-gray-600';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pemesan - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="../../assets/js/tailwind.config.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        @media (max-width: 768px) {
            input, select, textarea { font-size: 16px !important; }
        }
        @keyframes otpPop {
            from { opacity: 0; transform: scale(0.94); }
            to   { opacity: 1; transform: scale(1); }
        }
        .otp-modal-in { animation: otpPop 0.22s ease-out; }
    </style>
</head>
<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex flex-col justify-between">

    <!-- NAVBAR -->
    <nav class="border-b border-gray-900 bg-[#0F0F11]/90 backdrop-blur-md sticky top-0 z-50">
        <div class="flex items-center justify-between h-16 sm:h-20 px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
            <a href="../../index.php" class="flex items-center gap-2.5">
                <img src="../../assets/img/logo.png" alt="Logo KanvasSuara" class="object-contain w-7 h-7 sm:w-8 sm:h-8">
                <span class="text-xs sm:text-lg font-bold tracking-widest text-white">KANVAS<span class="text-brand-primary">SUARA</span></span>
            </a>
            <a href="./detail-konser.php?id=<?= $konserId ?>" class="text-[11px] sm:text-xs text-gray-400 transition hover:text-white">
                &larr; Kembali ke Detail Event
            </a>
        </div>
    </nav>

    <!-- STEP PROGRESS -->
    <div class="w-full max-w-6xl px-4 pt-6 sm:pt-8 mx-auto">
        <div class="flex items-center justify-between max-w-xl pb-2 mx-auto text-[10px] sm:text-xs font-bold tracking-wider uppercase text-gray-500">
            <a href="./detail-konser.php?id=<?= $konserId ?>" class="flex items-center gap-1.5 sm:gap-2 text-brand-primary hover:opacity-80 transition">
                <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-brand-primary/10 border border-brand-primary flex items-center justify-center text-[9px] sm:text-[10px]">1</span>
                <span>Detail</span>
            </a>
            <div class="flex-grow h-0.5 bg-brand-primary/20 mx-2 sm:mx-4"></div>
            <div class="flex items-center gap-1.5 sm:gap-2 text-white">
                <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-brand-primary flex items-center justify-center text-[9px] sm:text-[10px] text-white shadow-lg shadow-brand-primary/20">2</span>
                <span>Data Pemesan</span>
            </div>
            <div class="flex-grow h-0.5 bg-gray-800 mx-2 sm:mx-4"></div>
            <div class="flex items-center gap-1.5 sm:gap-2 text-gray-500">
                <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-white/5 border border-gray-800 flex items-center justify-center text-[9px] sm:text-[10px]">3</span>
                <span>Pembayaran</span>
            </div>
        </div>
    </div>

    <!-- MAIN CONTENT -->
    <main class="flex-grow w-full max-w-6xl px-4 py-6 sm:py-8 mx-auto">
        <form id="checkoutForm" action="./pembayaran.php" method="GET" class="grid grid-cols-1 gap-6 sm:gap-8 lg:grid-cols-3" novalidate>
            <input type="hidden" name="konser" value="<?= $konserId ?>">
            <input type="hidden" name="ticket_category" value="<?= $ticketCat ?>">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">

            <!-- KOLOM KIRI -->
            <div class="lg:col-span-2 space-y-6">
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl sm:rounded-3xl p-5 sm:p-8 space-y-6">
                    <div class="space-y-1 pb-4 border-b border-gray-900">
                        <h1 class="text-lg sm:text-xl font-extrabold tracking-tight">Data Pemesan</h1>
                        <p class="text-xs text-brand-muted">Lengkapi identitas penerima e-ticket. Pastikan data sesuai identitas resmi.</p>
                    </div>

                    <div class="space-y-4">
                        <div class="space-y-1.5">
                            <label for="nama" class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Nama Lengkap <span class="text-red-500">*</span></label>
                            <input type="text" id="nama" name="nama" value="<?= e($user['nama']) ?>" placeholder="Nama sesuai KTP" required class="<?= $input ?>">
                        </div>

                        <div class="space-y-1.5">
                            <label for="email" class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Alamat Email <span class="text-red-500">*</span></label>
                            <input type="email" id="email" name="email" value="<?= e($user['email'] ?? '') ?>" placeholder="contoh@mail.com" required class="<?= $input ?>">
                            <p class="text-[10px] text-gray-500">E-Ticket dan bukti pembayaran akan dikirim ke email ini.</p>
                        </div>

                        <div class="space-y-1.5">
                            <label for="no_telp_visual" class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Nomor WhatsApp <span class="text-red-500">*</span></label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pr-2.5 text-xs font-bold text-gray-400 border-r border-gray-800 pointer-events-none select-none">
                                    +62
                                </span>
                                <input type="tel"
                                    id="no_telp_visual"
                                    inputmode="numeric"
                                    autocomplete="tel"
                                    value="<?= e($noTelpClean) ?>"
                                    placeholder="87723278078"
                                    required
                                    class="<?= $input ?> pl-16">
                                <input type="hidden" id="no_telp" name="no_telp" value="<?= e($noTelpFull) ?>">
                            </div>
                            <p class="text-[10px] text-gray-500">
                                Cukup ketik angka setelah 0, misal <span class="text-gray-300 font-medium">08123456789</span> atau <span class="text-gray-300 font-medium">8123456789</span> (harus diawali angka 8).
                            </p>
                        </div>
                    </div>

                    <div class="p-4 rounded-2xl bg-brand-primary/5 border border-brand-primary/15 text-[11px] text-gray-300 leading-relaxed">
                        Dengan menekan tombol <strong>Lanjut ke Pembayaran</strong>, Anda akan diminta verifikasi kode OTP yang dikirim ke nomor WhatsApp dan Email terdaftar.
                    </div>
                </div>
            </div>

            <!-- KOLOM KANAN: RINGKASAN -->
            <div class="space-y-6">
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl sm:rounded-3xl p-5 sm:p-6 space-y-5 lg:sticky lg:top-24 shadow-2xl">
                    <h3 class="pb-3 text-xs font-bold tracking-wider text-white uppercase border-b border-gray-900">Ringkasan Pesanan</h3>

                    <div class="flex gap-3.5">
                        <img src="<?= e($poster) ?>" alt="<?= e($k['nama']) ?>" class="w-20 h-16 object-cover rounded-xl border border-gray-800 flex-shrink-0">
                        <div class="min-w-0 space-y-1">
                            <p class="text-xs font-bold text-white line-clamp-2"><?= e($k['nama']) ?></p>
                            <p class="text-[10px] text-brand-muted"><?= e(formatTanggalIndo($k['tanggal'])) ?></p>
                            <p class="text-[10px] text-brand-muted truncate"><?= e($k['lokasi'] ?: 'Lokasi TBA') ?></p>
                        </div>
                    </div>

                    <div class="bg-[#0F0F11] border border-gray-800 rounded-xl p-3.5 flex items-center justify-between gap-2">
                        <div>
                            <p class="text-[9px] uppercase tracking-wider text-gray-500 font-bold">Kategori Tiket</p>
                            <p class="text-xs font-bold text-white mt-0.5"><?= e($tiket['nama_jenis']) ?></p>
                            <p class="text-[10px] text-brand-muted"><?= e($tiket['lokasi']) ?></p>
                        </div>
                        <span class="text-[10px] font-bold text-brand-primary bg-brand-primary/10 border border-brand-primary/20 px-2.5 py-1 rounded-lg whitespace-nowrap">
                            <?= e($rupiah($hargaSatuan)) ?>
                        </span>
                    </div>

                    <div class="space-y-3 text-xs text-gray-300 pt-2 border-t border-gray-900">
                        <div class="flex justify-between gap-2">
                            <span>Subtotal Tiket (1x)</span>
                            <span class="font-medium text-white"><?= e($rupiah($subtotal)) ?></span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span>Biaya Layanan Web</span>
                            <span class="font-medium text-white"><?= e($rupiah($biayaLayanan)) ?></span>
                        </div>
                        <div class="flex items-center justify-between pt-3 text-xs font-extrabold text-white border-t border-gray-900">
                            <span>Total Bayar</span>
                            <span class="text-lg font-extrabold tracking-tight text-brand-primary"><?= e($rupiah($totalBayar)) ?></span>
                        </div>
                    </div>

                    <button type="submit" id="btnLanjutBayar" class="block w-full py-4 text-xs font-bold tracking-widest text-center text-white uppercase transition shadow-lg bg-brand-primary hover:bg-opacity-95 rounded-xl shadow-brand-primary/20 disabled:opacity-50 disabled:cursor-not-allowed">
                        Lanjut ke Pembayaran &rarr;
                    </button>
                </div>
            </div>
        </form>
    </main>

    <footer class="border-t border-gray-900 bg-[#0F0F11] py-6 sm:py-8 text-center text-[10px] sm:text-xs text-brand-muted">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <!-- MODAL OTP -->
    <div id="otpModal" onclick="if(event.target===this) closeOtpModal()"
         class="fixed inset-0 z-[150] items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
        <div class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-md relative shadow-2xl shadow-red-900/30 overflow-hidden otp-modal-in">
            
            <div class="p-6 pb-4 flex items-start justify-between gap-3 border-b border-white/[0.06]">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-brand-primary/15 border border-brand-primary/30 flex items-center justify-center text-brand-primary flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-extrabold tracking-tight text-white">Verifikasi OTP</h3>
                        <p class="text-[11px] text-brand-muted mt-0.5">Masukkan 6 digit kode yang dikirim ke WhatsApp / Email Anda</p>
                    </div>
                </div>
                <button type="button" onclick="closeOtpModal()" class="text-gray-500 hover:text-white w-8 h-8 rounded-xl hover:bg-white/5 flex items-center justify-center transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-6 space-y-5">
                <div class="text-center space-y-1">
                    <p class="text-xs text-gray-400">Kode OTP dikirim ke:</p>
                    <p id="otpTargetPhone" class="text-sm font-mono font-bold text-brand-primary">+62 8xx-xxxx-xxx</p>
                    <p id="otpTargetEmail" class="text-[11px] font-mono text-gray-400 hidden"></p>
                </div>

                <div class="grid grid-cols-6 gap-2 sm:gap-2.5" id="otpBoxes">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition" autocomplete="one-time-code">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition">
                </div>

                <div id="otpMessage" class="hidden p-3 rounded-xl border text-[11px] leading-relaxed text-center"></div>

                <div class="flex items-center justify-between text-xs pt-1">
                    <span class="text-gray-500">
                        Berlaku: <strong id="otpTimer" class="font-mono text-gray-300">05:00</strong>
                    </span>
                    <button type="button" id="btnResendOtp" onclick="sendOtpCode(true)" class="text-brand-primary hover:text-red-400 font-bold transition disabled:opacity-40 disabled:cursor-not-allowed" disabled>
                        Kirim Ulang OTP
                    </button>
                </div>

                <div class="flex gap-3 pt-2">
                    <button type="button" onclick="closeOtpModal()" class="flex-1 bg-white/5 hover:bg-white/10 border border-white/10 text-white text-xs font-bold py-3.5 rounded-xl transition">
                        Batal
                    </button>
                    <button type="button" id="btnVerifyOtp" onclick="verifyOtpCode()" class="flex-1 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-xs font-extrabold py-3.5 rounded-xl transition shadow-lg shadow-red-900/30 disabled:opacity-50 disabled:cursor-not-allowed">
                        Verifikasi &amp; Lanjut
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        const telpVisual = document.getElementById('no_telp_visual');
        const telpHidden = document.getElementById('no_telp');
        const csrfToken  = <?= json_encode(csrf()) ?>;

        // Bersihkan input: buang non-digit, buang 0 / 62 / +62 di depan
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

        function isValidIndoMobile(clean) {
            return /^8[0-9]{8,12}$/.test(clean);
        }

        function syncPhone() {
            const clean = sanitizePhoneInput(telpVisual.value);
            telpVisual.value = clean;
            telpHidden.value = clean ? ('+62' + clean) : '';
            return clean;
        }

        telpVisual.addEventListener('input', function () {
            const clean = sanitizePhoneInput(this.value);
            this.value = clean;
            telpHidden.value = clean ? ('+62' + clean) : '';
        });
        telpVisual.addEventListener('blur', syncPhone);

        // Submit -> buka modal OTP
        const checkoutForm = document.getElementById('checkoutForm');
        checkoutForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const cleanPhone = syncPhone();
            if (!isValidIndoMobile(cleanPhone)) {
                telpVisual.focus();
                showOtpMessage('Nomor WhatsApp tidak valid. Harus diawali angka 8 (contoh: 087723278078 / 87723278078).', 'error');
                otpModal.classList.remove('hidden');
                otpModal.classList.add('flex');
                return;
            }

            const namaVal  = document.getElementById('nama').value.trim();
            const emailVal = document.getElementById('email').value.trim();
            if (!namaVal || !emailVal) {
                showOtpMessage('Nama lengkap dan alamat email wajib diisi.', 'error');
                otpModal.classList.remove('hidden');
                otpModal.classList.add('flex');
                return;
            }

            openOtpModalAndSend();
        });

        // Logika Modal OTP
        const otpModal    = document.getElementById('otpModal');
        const otpInputs   = Array.from(document.querySelectorAll('.otp-digit'));
        const otpMsgEl    = document.getElementById('otpMessage');
        const otpTimerEl  = document.getElementById('otpTimer');
        const btnResend   = document.getElementById('btnResendOtp');
        const btnVerify   = document.getElementById('btnVerifyOtp');
        const otpTargetEl = document.getElementById('otpTargetPhone');
        const otpEmailEl  = document.getElementById('otpTargetEmail');

        let otpExpireTimer = null;
        let resendCooldownTimer = null;
        let otpRemainingSeconds = 300;
        let resendRemainingSeconds = 0;

        function showOtpMessage(msg, type = 'error') {
            if (!msg) {
                otpMsgEl.classList.add('hidden');
                return;
            }
            otpMsgEl.textContent = msg;
            otpMsgEl.classList.remove('hidden');
            if (type === 'success') {
                otpMsgEl.className = 'p-3 rounded-xl border text-[11px] leading-relaxed text-center bg-emerald-500/10 border-emerald-500/25 text-emerald-400';
            } else {
                otpMsgEl.className = 'p-3 rounded-xl border text-[11px] leading-relaxed text-center bg-red-500/10 border-red-500/25 text-red-400';
            }
        }

        function clearOtpInputs() {
            otpInputs.forEach(inp => {
                inp.value = '';
                inp.disabled = false;
            });
            otpInputs[0].focus();
        }

        function getOtpValue() {
            return otpInputs.map(inp => inp.value.trim()).join('');
        }

        otpInputs.forEach((inp, idx) => {
            inp.addEventListener('input', function () {
                this.value = this.value.replace(/\D+/g, '').slice(0, 1);
                if (this.value && idx < otpInputs.length - 1) {
                    otpInputs[idx + 1].focus();
                }
                if (getOtpValue().length === 6) {
                    btnVerify.focus();
                }
            });

            inp.addEventListener('keydown', function (e) {
                if (e.key === 'Backspace' && !this.value && idx > 0) {
                    otpInputs[idx - 1].focus();
                }
                if (e.key === 'ArrowLeft' && idx > 0) otpInputs[idx - 1].focus();
                if (e.key === 'ArrowRight' && idx < otpInputs.length - 1) otpInputs[idx + 1].focus();
            });

            inp.addEventListener('paste', function (e) {
                e.preventDefault();
                const pasted = (e.clipboardData || window.clipboardData).getData('text').replace(/\D+/g, '');
                if (!pasted) return;
                const digits = pasted.slice(0, 6).split('');
                otpInputs.forEach((box, i) => { box.value = digits[i] || ''; });
                if (digits.length === 6) btnVerify.focus();
                else otpInputs[Math.min(digits.length, 5)].focus();
            });
        });

        function openOtpModalAndSend() {
            otpModal.classList.remove('hidden');
            otpModal.classList.add('flex');
            showOtpMessage('');
            clearOtpInputs();
            sendOtpCode(false);
        }

        function closeOtpModal() {
            otpModal.classList.add('hidden');
            otpModal.classList.remove('flex');
            clearInterval(otpExpireTimer);
            clearInterval(resendCooldownTimer);
        }

        function startOtpCountdown(seconds = 300) {
            clearInterval(otpExpireTimer);
            otpRemainingSeconds = seconds;
            function render() {
                if (otpRemainingSeconds <= 0) {
                    otpTimerEl.textContent = '00:00';
                    otpTimerEl.classList.add('text-red-400');
                    clearInterval(otpExpireTimer);
                    return;
                }
                otpTimerEl.classList.remove('text-red-400');
                const m = Math.floor(otpRemainingSeconds / 60);
                const s = otpRemainingSeconds % 60;
                otpTimerEl.textContent = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
            }
            render();
            otpExpireTimer = setInterval(() => {
                if (otpRemainingSeconds > 0) {
                    otpRemainingSeconds--;
                    render();
                }
            }, 1000);
        }

        function startResendCooldown(seconds = 30) {
            clearInterval(resendCooldownTimer);
            resendRemainingSeconds = seconds;
            function render() {
                if (resendRemainingSeconds <= 0) {
                    btnResend.disabled = false;
                    btnResend.textContent = 'Kirim Ulang OTP';
                    clearInterval(resendCooldownTimer);
                    return;
                }
                btnResend.disabled = true;
                btnResend.textContent = `Kirim Ulang (${resendRemainingSeconds}s)`;
            }
            render();
            resendCooldownTimer = setInterval(() => {
                if (resendRemainingSeconds > 0) {
                    resendRemainingSeconds--;
                    render();
                }
            }, 1000);
        }

        function sendOtpCode(isResend = false) {
            const cleanPhone = syncPhone();
            const emailVal   = document.getElementById('email').value.trim();
            const namaVal    = document.getElementById('nama').value.trim();

            if (!isValidIndoMobile(cleanPhone)) {
                showOtpMessage('Nomor WhatsApp tidak valid. Harus diawali angka 8.', 'error');
                return;
            }

            btnResend.disabled = true;
            btnVerify.disabled = true;
            showOtpMessage('Mengirim kode OTP ke WhatsApp & Email...', 'success');

            const fd = new FormData();
            fd.append('action', 'send_otp');
            fd.append('csrf', csrfToken);
            fd.append('no_telp', cleanPhone);
            fd.append('email', emailVal);
            fd.append('nama', namaVal);

            fetch('./checkout.php?konser=<?= $konserId ?>&ticket_category=<?= $ticketCat ?>', {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                btnVerify.disabled = false;
                if (!data.success) {
                    showOtpMessage(data.message || 'Gagal mengirim OTP.', 'error');
                    btnResend.disabled = false;
                    btnResend.textContent = 'Kirim Ulang OTP';
                    return;
                }

                otpTargetEl.textContent = data.maskedPhone || ('+62' + cleanPhone);
                if (data.maskedEmail) {
                    otpEmailEl.textContent = 'Email: ' + data.maskedEmail;
                    otpEmailEl.classList.remove('hidden');
                } else {
                    otpEmailEl.classList.add('hidden');
                }

                showOtpMessage(data.message || 'Kode OTP berhasil dikirim.', 'success');
                clearOtpInputs();
                startOtpCountdown(300);
                startResendCooldown(30);
            })
            .catch(() => {
                btnVerify.disabled = false;
                btnResend.disabled = false;
                btnResend.textContent = 'Kirim Ulang OTP';
                showOtpMessage('Gagal terhubung ke server. Coba lagi.', 'error');
            });
        }

        function verifyOtpCode() {
            const otpVal = getOtpValue();
            if (otpVal.length !== 6) {
                showOtpMessage('Masukkan 6 digit kode OTP terlebih dahulu.', 'error');
                return;
            }

            const cleanPhone = syncPhone();
            btnVerify.disabled = true;
            btnVerify.textContent = 'Memverifikasi...';

            const fd = new FormData();
            fd.append('action', 'verify_otp');
            fd.append('csrf', csrfToken);
            fd.append('otp', otpVal);
            fd.append('no_telp', cleanPhone);
            fd.append('nama', document.getElementById('nama').value.trim());
            fd.append('email', document.getElementById('email').value.trim());

            fetch('./checkout.php?konser=<?= $konserId ?>&ticket_category=<?= $ticketCat ?>', {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                btnVerify.disabled = false;
                btnVerify.textContent = 'Verifikasi & Lanjut';

                if (!data.success) {
                    showOtpMessage(data.message || 'Kode OTP tidak valid.', 'error');
                    otpInputs.forEach(i => i.value = '');
                    otpInputs[0].focus();
                    return;
                }

                showOtpMessage('Verifikasi berhasil! Mengalihkan ke pembayaran...', 'success');
                clearInterval(otpExpireTimer);
                clearInterval(resendCooldownTimer);

                setTimeout(() => {
                    window.location.href = data.redirect;
                }, 400);
            })
            .catch(() => {
                btnVerify.disabled = false;
                btnVerify.textContent = 'Verifikasi & Lanjut';
                showOtpMessage('Kesalahan jaringan saat verifikasi OTP.', 'error');
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeOtpModal();
        });
    </script>
</body>
</html>