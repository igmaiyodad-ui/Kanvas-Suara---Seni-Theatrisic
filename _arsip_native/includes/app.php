<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../auth/google-config.php';
require_once __DIR__ . '/../koneksi/konek.php';

// Konfigurasi SMTP (untuk kirim OTP asli bila memakai PHPMailer)
if (!defined('SMTP_EMAIL')) define('SMTP_EMAIL', 'igmaiyoda10@gmail.com');
if (!defined('SMTP_PASS'))  define('SMTP_PASS', 'dxbc nbro xitz eyhs');

if (!function_exists('e')) {
    function e($v) {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('go')) {
    function go($url) {
        header("Location: $url");
        exit;
    }
}

if (!function_exists('csrf')) {
    function csrf() {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
    }
}

if (!function_exists('cek_csrf')) {
    function cek_csrf() {
        if (!hash_equals(csrf(), $_POST['csrf'] ?? '')) {
            http_response_code(403);
            exit('Sesi kedaluwarsa, muat ulang halaman.');
        }
    }
}

if (!function_exists('isi_sesi')) {
    function isi_sesi($u) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $u['id'];
        $_SESSION['nama']    = $u['nama'];
        $_SESSION['email']   = $u['email'];
        $_SESSION['role']    = (int) $u['role'];
    }
}

if (!function_exists('ingat')) {
    function ingat($id) {
        $t = bin2hex(random_bytes(32));
        q('UPDATE users SET remember_token = ? WHERE id = ?', hash('sha256', $t), $id);
        setcookie('remember_user', $t, [
            'expires'  => time() + 86400 * 30,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }
}

if (!function_exists('arahkan')) {
    function arahkan($p = '') {
        if ((int) ($_SESSION['role'] ?? 0) === 3) go($p . 'admin/dashboard.php');
        if ((int) ($_SESSION['role'] ?? 0) === 2) go($p . 'panitia/dashboard.php');

        if (!empty($_SESSION['tujuan_konser'])) {
            $id = (int) $_SESSION['tujuan_konser'];
            unset($_SESSION['tujuan_konser']);
            go($p . "user/detail-konser.php?id=$id");
        }

        go($p . 'user/dashboard.php');
    }
}

if (!function_exists('verifikasi_google')) {
    function verifikasi_google($token) {
        $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($token));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10
        ]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $d = json_decode((string) $res, true);

        if ($code !== 200 || ($d['aud'] ?? '') !== GOOGLE_CLIENT_ID || ($d['email_verified'] ?? '') != 'true') {
            return null;
        }
        return $d;
    }
}

// Login otomatis dari "Ingat perangkat ini"
if (empty($_SESSION['user_id']) && !empty($_COOKIE['remember_user'])) {
    $u = q(
        'SELECT id, nama, email, role FROM users WHERE remember_token = ? AND status = 1',
        hash('sha256', $_COOKIE['remember_user'])
    )->fetch_assoc();

    if ($u) {
        isi_sesi($u);
    }
}