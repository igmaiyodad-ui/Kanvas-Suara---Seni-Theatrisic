<?php
// File ini aman di-push ke GitHub karena tidak menyimpan token asli.
// Token diambil dari:
// 1. Environment Variable Vercel: FONNTE_TOKEN
// 2. File lokal yang di-gitignore: config_wa.local.php (untuk XAMPP)

$token = getenv('FONNTE_TOKEN');

if (!$token && file_exists(__DIR__ . '/config_wa.local.php')) {
    $local = require __DIR__ . '/config_wa.local.php';
    $token = $local['fonnte_token'] ?? '';
}

return [
    'fonnte_token' => $token ?: ''
];