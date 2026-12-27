<?php
$host = "localhost";
$username = "root";
$password = "";
$database = "tiketing_konser";
$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

// Daftar akun yang ingin dibuat/diperbaiki
$akun = [
    [
        'nama' => 'Admin Seni',
        'email' => 'Seni@kanvassuara.com',
        'password' => 'admin123',
        'role' => 3 // Admin
    ],
    [
        'nama' => 'Panitia Prima',
        'email' => 'panitia@kanvassuara.com',
        'password' => 'panitia123',
        'role' => 2 // Panitia
    ]
];

echo "<h2 style='font-family: sans-serif;'>Proses Perbaikan Akun</h2>";

foreach ($akun as $a) {
    $email = $conn->real_escape_string($a['email']);
    $hashed_password = password_hash($a['password'], PASSWORD_DEFAULT);
    
    // Cek apakah email sudah ada
    $cek = $conn->query("SELECT id FROM users WHERE email = '$email'");
    
    if ($cek->num_rows > 0) {
        // Jika sudah ada, update password dan role-nya
        $sql = "UPDATE users SET password = '$hashed_password', role = {$a['role']} WHERE email = '$email'";
        if ($conn->query($sql) === TRUE) {
            echo "<p style='color: green; font-family: sans-serif;'>✅ <strong>BERHASIL UPDATE:</strong> {$a['nama']} ({$email}) - Role: {$a['role']}</p>";
        } else {
            echo "<p style='color: red; font-family: sans-serif;'>❌ Gagal update {$email}: " . $conn->error . "</p>";
        }
    } else {
        // Jika belum ada, buat akun baru
        $sql = "INSERT INTO users (nama, email, password, role, created_at) VALUES ('{$a['nama']}', '$email', '$hashed_password', {$a['role']}, NOW())";
        if ($conn->query($sql) === TRUE) {
            echo "<p style='color: green; font-family: sans-serif;'>✅ <strong>BERHASIL DIBUAT:</strong> {$a['nama']} ({$email}) - Role: {$a['role']}</p>";
        } else {
            echo "<p style='color: red; font-family: sans-serif;'>❌ Gagal membuat {$email}: " . $conn->error . "</p>";
        }
    }
}

echo "<br><hr>";
echo "<h3 style='font-family: sans-serif;'>Informasi Login:</h3>";
echo "<ul style='font-family: sans-serif;'>";
echo "<li><strong>Admin:</strong> Seni@kanvassuara.com | Password: admin123</li>";
echo "<li><strong>Panitia:</strong> panitia@kanvassuara.com | Password: panitia123</li>";
echo "</ul>";
echo "<p style='color: red; font-family: sans-serif; font-weight: bold;'>⚠️ PENTING: Segera hapus file <code>fix_akun.php</code> ini setelah selesai!</p>";

$conn->close();
?>