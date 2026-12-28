<?php
require __DIR__ . '/../../includes/app.php';

// Muat konfigurasi token Fonnte
$waConfig = require __DIR__ . '/../../includes/config_wa.php';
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

function maskPhone(string $phone): string
{
    $digits = cleanNoTelp($phone);
    if (strlen($digits) < 6) return '+62' . $digits;
    return '+62' . substr($digits, 0, 3) . '****' . substr($digits, -3);
}

/**
 * Kirim OTP ke nomor WhatsApp menggunakan Fonnte API.
 * Mengembalikan array ['success' => bool, 'message' => string]
 */
function kirimOtpKeNomor(string $noTelpFull, string $otp, string $token): array
{
    if (empty($token)) {
        return [
            'success' => false,
            'message' => 'Token WhatsApp Gateway belum dikonfigurasi. Hubungi admin.'
        ];
    }

    // Format target sesuai standar Fonnte (tanpa tanda +, contoh: 6281234567890)
    $target = ltrim($noTelpFull, '+');
    $pesan  = "Kode OTP KanvasSuara Anda: {$otp}. Berlaku 5 menit. JANGAN bagikan kode ini kepada siapa pun.";

    $curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL            => 'https://api.fonnte.com/send',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING       => '',
        CURLOPT_MAXREDIRS      => 10,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_POSTFIELDS     => [
            'target'      => $target,
            'message'     => $pesan,
            'countryCode' => '62', // Opsional, untuk normalisasi nomor
        ],
        CURLOPT_HTTPHEADER     => [
            'Authorization: ' . $token
        ],
    ]);

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = curl_error($curl);

    curl_close($curl);

    if ($curlError) {
        return [
            'success' => false,
            'message' => 'Gagal terhubung ke gateway WhatsApp: ' . $curlError
        ];
    }

    $json = json_decode((string) $response, true);

    if ($httpCode !== 200 || (isset($json['status']) && $json['status'] === false)) {
        $alasan = $json['reason'] ?? 'Gagal mengirim pesan.';
        return [
            'success' => false,
            'message' => 'Gateway WhatsApp menolak permintaan: ' . $alasan
        ];
    }

    return [
        'success' => true,
        'message' => 'Kode OTP telah dikirim ke WhatsApp Anda.'
    ];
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

            if (strlen($noTelpClean) < 8) {
                echo json_encode(['success' => false, 'message' => 'Nomor WhatsApp tidak valid. Minimal 8 digit angka setelah +62.']);
                exit;
            }

            // Cooldown 30 detik untuk mencegah spam
            if (!empty($_SESSION['checkout_otp']['last_sent']) && (time() - (int) $_SESSION['checkout_otp']['last_sent']) < 30) {
                $wait = 30 - (time() - (int) $_SESSION['checkout_otp']['last_sent']);
                echo json_encode(['success' => false, 'message' => "Tunggu {$wait} detik sebelum meminta kode OTP baru."]);
                exit;
            }

            $noTelpFull = '+62' . $noTelpClean;
            $otp        = (string) random_int(100000, 999999);

            // Kirim OTP via WhatsApp Gateway
            $sendResult = kirimOtpKeNomor($noTelpFull, $otp, $fonnteToken);

            if (!$sendResult['success']) {
                echo json_encode(['success' => false, 'message' => $sendResult['message']]);
                exit;
            }

            // Simpan OTP di sesi hanya jika pengiriman berhasil
            $_SESSION['checkout_otp'] = [
                'code'      => $otp,
                'phone'     => $noTelpFull,
                'expires'   => time() + 300, // 5 menit
                'last_sent' => time(),
                'attempts'  => 0,
            ];

            // Update nomor telepon user di database
            $stmtUp = $conn->prepare('UPDATE users SET no_telp = ? WHERE id = ?');
            $stmtUp->bind_param('si', $noTelpFull, $userId);
            $stmtUp->execute();
            $stmtUp->close();

            echo json_encode([
                'success'     => true,
                'message'     => 'Kode OTP telah dikirim ke WhatsApp ' . maskPhone($noTelpFull),
                'maskedPhone' => maskPhone($noTelpFull),
            ]);
            exit;
        }

        // 2. Verifikasi OTP
        if ($action === 'verify_otp') {
            $otpInput = preg_replace('/\D+/', '', trim($_POST['otp'] ?? ''));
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
                echo json_encode(['success' => false, 'message' => 'Nomor telepon berubah. Silakan minta OTP baru.']);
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

            // OTP Valid -> hapus sesi OTP
            unset($_SESSION['checkout_otp']);

            // Siapkan parameter redirect ke pembayaran.php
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
$noTelpFull  = $noTelpClean !== '' ? '+62' . $noTelpClean : '';

$input = 'w-full bg-[#0F0F11] border border-gray-800 focus:border-brand-primary rounded-xl px-4 py-3 text-xs sm:text-sm outline-none transition text-white placeholder-gray-600';
$initials = getInitials($user['nama']);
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
        <form id="checkoutForm" action="./pembayaran.php" method="GET" class="grid grid-cols-1 gap-6 sm:gap-8 lg:grid-cols-3">
            <input type="hidden" name="konser" value="<?= $konserId ?>">
            <input type="hidden" name="ticket_category" value="<?= $ticketCat ?>">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">

            <!-- KOLOM KIRI: FORM DATA PEMESAN -->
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
                                    placeholder="812xxxxxxxx"
                                    required
                                    class="<?= $input ?> pl-16">
                                <input type="hidden" id="no_telp" name="no_telp" value="<?= e($noTelpFull) ?>">
                            </div>
                            <p class="text-[10px] text-gray-500">
                                Cukup ketik angka setelah 0, misal <span class="text-gray-300 font-medium">08123456789</span> atau <span class="text-gray-300 font-medium">8123456789</span>.
                            </p>
                        </div>
                    </div>

                    <div class="p-4 rounded-2xl bg-brand-primary/5 border border-brand-primary/15 text-[11px] text-gray-300 leading-relaxed">
                        Dengan menekan tombol <strong>Lanjut ke Pembayaran</strong>, Anda akan diminta verifikasi kode OTP yang dikirim ke nomor WhatsApp terdaftar.
                    </div>
                </div>
            </div>

            <!-- KOLOM KANAN: RINGKASAN PESANAN -->
            <div class="space-y-6">
                <div class="bg-[#16161a] border border-gray-900 rounded-2xl sm:rounded-3xl p-5 sm:p-6 space-y-5 lg:sticky lg:top-24 shadow-2xl">
                    <h3 class="pb-3 text-xs font-bold tracking-wider text-white uppercase border-b border-gray-900">Ringkasan Pesanan</h3>

                    <!-- Info Event -->
                    <div class="flex gap-3.5">
                        <img src="<?= e($poster) ?>" alt="<?= e($k['nama']) ?>" class="w-20 h-16 object-cover rounded-xl border border-gray-800 flex-shrink-0">
                        <div class="min-w-0 space-y-1">
                            <p class="text-xs font-bold text-white line-clamp-2"><?= e($k['nama']) ?></p>
                            <p class="text-[10px] text-brand-muted"><?= e(formatTanggalIndo($k['tanggal'])) ?></p>
                            <p class="text-[10px] text-brand-muted truncate"><?= e($k['lokasi'] ?: 'Lokasi TBA') ?></p>
                        </div>
                    </div>

                    <!-- Info Tiket -->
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

                    <!-- Rincian Biaya -->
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

    <!-- ========================================================= -->
    <!-- MODAL POP-UP VERIFIKASI OTP                               -->
    <!-- ========================================================= -->
    <div id="otpModal" onclick="if(event.target===this) closeOtpModal()"
         class="fixed inset-0 z-[150] items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
        <div class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-md relative shadow-2xl shadow-red-900/30 overflow-hidden otp-modal-in">
            
            <!-- Header Modal -->
            <div class="p-6 pb-4 flex items-start justify-between gap-3 border-b border-white/[0.06]">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-brand-primary/15 border border-brand-primary/30 flex items-center justify-center text-brand-primary flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-extrabold tracking-tight text-white">Verifikasi OTP</h3>
                        <p class="text-[11px] text-brand-muted mt-0.5">Masukkan 6 digit kode yang dikirim ke WhatsApp Anda</p>
                    </div>
                </div>
                <button type="button" onclick="closeOtpModal()" class="text-gray-500 hover:text-white w-8 h-8 rounded-xl hover:bg-white/5 flex items-center justify-center transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Body Modal -->
            <div class="p-6 space-y-5">
                <div class="text-center space-y-1">
                    <p class="text-xs text-gray-400">Kode OTP dikirim ke nomor WhatsApp:</p>
                    <p id="otpTargetPhone" class="text-sm font-mono font-bold text-brand-primary">+62 8xx-xxxx-xxx</p>
                </div>

                <!-- 6 Kotak Input OTP -->
                <div class="grid grid-cols-6 gap-2 sm:gap-2.5" id="otpBoxes">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition" autocomplete="one-time-code">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition">
                    <input type="text" inputmode="numeric" maxlength="1" class="otp-digit w-full h-12 sm:h-14 text-center text-lg sm:text-xl font-mono font-extrabold bg-[#0F0F11] border border-gray-800 focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20 rounded-xl text-white outline-none transition">
                </div>

                <!-- Pesan Status / Error OTP -->
                <div id="otpMessage" class="hidden p-3 rounded-xl border text-[11px] leading-relaxed text-center"></div>

                <!-- Timer & Kirim Ulang -->
                <div class="flex items-center justify-between text-xs pt-1">
                    <span class="text-gray-500">
                        Berlaku: <strong id="otpTimer" class="font-mono text-gray-300">05:00</strong>
                    </span>
                    <button type="button" id="btnResendOtp" onclick="sendOtpCode(true)" class="text-brand-primary hover:text-red-400 font-bold transition disabled:opacity-40 disabled:cursor-not-allowed" disabled>
                        Kirim Ulang OTP
                    </button>
                </div>

                <!-- Tombol Aksi -->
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
        // =========================================================
        // 1. INPUT NOMOR WHATSAPP +62 (Auto hapus 0 / 62 di depan)
        // =========================================================
        const telpVisual = document.getElementById('no_telp_visual');
        const telpHidden = document.getElementById('no_telp');
        const csrfToken  = <?= json_encode(csrf()) ?>;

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

        // =========================================================
        // 2. INTERSEP SUBMIT FORM -> BUKA POP-UP OTP
        // =========================================================
        const checkoutForm   = document.getElementById('checkoutForm');
        const btnLanjutBayar = document.getElementById('btnLanjutBayar');

        checkoutForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const cleanPhone = syncPhone();
            if (cleanPhone.length < 8) {
                telpVisual.focus();
                showOtpMessage('Nomor WhatsApp tidak valid. Masukkan minimal 8 digit angka setelah +62.', 'error');
                document.getElementById('otpModal').classList.remove('hidden');
                document.getElementById('otpModal').classList.add('flex');
                return;
            }

            const namaVal  = document.getElementById('nama').value.trim();
            const emailVal = document.getElementById('email').value.trim();
            if (!namaVal || !emailVal) {
                alert('Nama lengkap dan alamat email wajib diisi.');
                return;
            }

            openOtpModalAndSend();
        });

        // =========================================================
        // 3. LOGIKA MODAL OTP
        // =========================================================
        const otpModal    = document.getElementById('otpModal');
        const otpInputs   = Array.from(document.querySelectorAll('.otp-digit'));
        const otpMsgEl    = document.getElementById('otpMessage');
        const otpTimerEl  = document.getElementById('otpTimer');
        const btnResend   = document.getElementById('btnResendOtp');
        const btnVerify   = document.getElementById('btnVerifyOtp');
        const otpTargetEl = document.getElementById('otpTargetPhone');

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

        function setOtpInputsDisabled(disabled) {
            otpInputs.forEach(inp => inp.disabled = disabled);
        }

        // Auto pindah fokus & support paste 6 digit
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
                if (e.key === 'ArrowLeft' && idx > 0) {
                    otpInputs[idx - 1].focus();
                }
                if (e.key === 'ArrowRight' && idx < otpInputs.length - 1) {
                    otpInputs[idx + 1].focus();
                }
            });

            inp.addEventListener('paste', function (e) {
                e.preventDefault();
                const pasted = (e.clipboardData || window.clipboardData).getData('text').replace(/\D+/g, '');
                if (!pasted) return;
                const digits = pasted.slice(0, 6).split('');
                otpInputs.forEach((box, i) => {
                    box.value = digits[i] || '';
                });
                if (digits.length === 6) {
                    btnVerify.focus();
                } else {
                    otpInputs[Math.min(digits.length, 5)].focus();
                }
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
            if (cleanPhone.length < 8) {
                showOtpMessage('Nomor WhatsApp tidak valid.', 'error');
                return;
            }

            btnResend.disabled = true;
            btnVerify.disabled = true;
            showOtpMessage('Mengirim kode OTP...', 'success');

            const fd = new FormData();
            fd.append('action', 'send_otp');
            fd.append('csrf', csrfToken);
            fd.append('no_telp', cleanPhone);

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
                showOtpMessage(data.message || 'Kode OTP berhasil dikirim.', 'success');

                clearOtpInputs();
                startOtpCountdown(300);
                startResendCooldown(isResend ? 30 : 30);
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
                setOtpInputsDisabled(true);
                clearInterval(otpExpireTimer);
                clearInterval(resendCooldownTimer);

                setTimeout(() => {
                    window.location.href = data.redirect;
                }, 500);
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