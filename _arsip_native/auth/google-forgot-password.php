<?php
require __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../koneksi/konek.php';
cek_csrf();
$g = verifikasi_google($_POST['credential'] ?? '');
if (!$g) go('../pages/forgot-password.php?error=google');
if (!q('SELECT id FROM users WHERE email = ? AND status = 1', $g['email'])->num_rows) {
    go('../pages/forgot-password.php?error=not_registered');
}
$_SESSION['reset_email'] = $g['email'];
$_SESSION['allow_reset'] = time() + 600;
go('../pages/reset-password.php');