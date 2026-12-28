<?php
// api/index.php - Entry point untuk Vercel
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$parsedUrl = parse_url($requestUri);
$path = ltrim($parsedUrl['path'] ?? '', '/');

// Jika akses root, arahkan ke index.php utama
if ($path === '') {
    $path = 'index.php';
}

// Coba cari file di folder pages/
$filePath = __DIR__ . '/../pages/' . $path;
if (file_exists($filePath) && pathinfo($filePath, PATHINFO_EXTENSION) === 'php') {
    require $filePath;
    exit;
}

// Coba cari file di root proyek
$rootFilePath = __DIR__ . '/../' . $path;
if (file_exists($rootFilePath) && pathinfo($rootFilePath, PATHINFO_EXTENSION) === 'php') {
    require $rootFilePath;
    exit;
}

// Fallback 404
http_response_code(404);
echo "Halaman tidak ditemukan.";