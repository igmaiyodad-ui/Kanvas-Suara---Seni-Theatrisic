<?php
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$parsedUrl  = parse_url($requestUri);
$path       = ltrim($parsedUrl['path'] ?? '', '/');

if ($path === '') {
    $path = 'index.php';
}

// Coba di folder pages/
$filePath = __DIR__ . '/../pages/' . $path;
if (file_exists($filePath) && pathinfo($filePath, PATHINFO_EXTENSION) === 'php') {
    require $filePath;
    exit;
}

// Coba di root proyek
$rootFilePath = __DIR__ . '/../' . $path;
if (file_exists($rootFilePath) && pathinfo($rootFilePath, PATHINFO_EXTENSION) === 'php') {
    require $rootFilePath;
    exit;
}

http_response_code(404);
echo "Halaman tidak ditemukan.";