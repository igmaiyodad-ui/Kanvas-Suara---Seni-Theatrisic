<?php
// Hanya boleh dibuka dari localhost
$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Akses ditolak. File tes hanya dapat dibuka dari localhost.');
}

// Muat app.php jika ada
$appFile = __DIR__ . '/../includes/app.php';
if (file_exists($appFile)) {
    require_once $appFile;
}

// Muat autoloader Composer dari root proyek
$autoloadFile = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($autoloadFile)) {
    exit('File vendor/autoload.php tidak ditemukan. Jalankan "composer install" terlebih dahulu.');
}
require_once $autoloadFile;

// Muat .env Laravel jika ada
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile) && class_exists(\Dotenv\Dotenv::class)) {
    try {
        \Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();
    } catch (\Throwable $e) {
        // Abaikan jika sudah dimuat
    }
}

function h($val): string
{
    if (function_exists('e')) {
        return e($val);
    }
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

// Ambil kredensial email/password dari konstanta app.php atau env SMTP / MAIL
$smtpEmail = defined('SMTP_EMAIL')
    ? SMTP_EMAIL
    : ($_ENV['SMTP_EMAIL'] ?? getenv('SMTP_EMAIL') ?: ($_ENV['MAIL_USERNAME'] ?? getenv('MAIL_USERNAME') ?: ''));

$smtpPass = defined('SMTP_PASS')
    ? SMTP_PASS
    : ($_ENV['SMTP_PASS'] ?? getenv('SMTP_PASS') ?: ($_ENV['MAIL_PASSWORD'] ?? getenv('MAIL_PASSWORD') ?: ''));

// PENTING: Paksa ke Gmail, jangan pakai MAIL_HOST=127.0.0.1 / MAIL_PORT=2525 dari .env Laravel
$smtpHost = $_ENV['SMTP_HOST'] ?? getenv('SMTP_HOST') ?: 'smtp.gmail.com';
$smtpPort = (int) ($_ENV['SMTP_PORT'] ?? getenv('SMTP_PORT') ?: 465);

if ($smtpHost === '' || $smtpHost === '127.0.0.1' || $smtpHost === 'localhost') {
    $smtpHost = 'smtp.gmail.com';
}
if ($smtpPort <= 0 || $smtpPort === 2525 || $smtpPort === 1025) {
    $smtpPort = 465;
}

if ($smtpEmail === '' || $smtpPass === '') {
    exit('Konfigurasi SMTP_EMAIL / SMTP_PASS belum diatur di includes/app.php atau .env.');
}

// Bersihkan spasi pada App Password Gmail (harus 16 karakter tanpa spasi)
$smtpPassClean = preg_replace('/\s+/', '', (string) $smtpPass);

$m = new \PHPMailer\PHPMailer\PHPMailer(true);

try {
    $m->SMTPDebug = 2;
    $m->Debugoutput = 'html';
    $m->Timeout = 15;

    $m->isSMTP();
    $m->Host       = $smtpHost;
    $m->SMTPAuth   = true;
    $m->Username   = $smtpEmail;
    $m->Password   = $smtpPassClean;
    $m->Port       = $smtpPort;
    $m->SMTPSecure = ($smtpPort === 587)
        ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS
        : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;

    $m->CharSet = 'UTF-8';
    $m->setFrom($smtpEmail, 'KanvasSuara');
    $m->addAddress($smtpEmail, 'Admin KanvasSuara');
    $m->addReplyTo($smtpEmail, 'KanvasSuara');

    $m->isHTML(true);
    $m->Subject = 'Tes Email KanvasSuara';
    $m->Body = '
        <div style="font-family:Arial,sans-serif;background:#0F0F11;color:#fff;padding:20px;border-radius:10px;">
            <h3 style="color:#dc2626;margin-top:0;">Tes Email Berhasil</h3>
            <p>Kalau email ini masuk, pengiriman OTP melalui SMTP sudah dapat digunakan.</p>
            <p style="color:#9ca3af;font-size:12px;">Host: ' . h($smtpHost) . ' | Port: ' . $smtpPort . '</p>
        </div>
    ';
    $m->AltBody = 'Kalau email ini masuk, pengiriman OTP sudah bisa.';

    $m->send();
    echo '<h3 style="color:green;">BERHASIL — Email terkirim ke ' . h($smtpEmail) . '</h3>';
} catch (\Throwable $ex) {
    echo '<h3 style="color:red;">GAGAL: ' . h($m->ErrorInfo ?: $ex->getMessage()) . '</h3>';
}