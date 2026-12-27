<?php
// TAMPILKAN ERROR UNTUK DEBUGGING
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
// google-config.php ada di folder yang sama (auth/)
require_once __DIR__ . '/google-config.php';
require __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../koneksi/konek.php';

// =========================================================
// 2. AMBIL ID TOKEN DARI GOOGLE
// =========================================================
if (!isset($_POST['credential']) || empty($_POST['credential'])) {
    header("Location: ../pages/login.php?error=no_credential");
    exit;
}

$idToken = $_POST['credential'];

// =========================================================
// 3. VERIFIKASI TOKEN KE SERVER GOOGLE
// =========================================================
$verifyUrl = "https://oauth2.googleapis.com/tokeninfo?id_token=" . urlencode($idToken);

$ch = curl_init($verifyUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200 || !$response) {
    header("Location: ../pages/login.php?error=verify_failed");
    exit;
}

$payload = json_decode($response, true);

// =========================================================
// 4. VALIDASI ISI TOKEN
// =========================================================
if (
    !isset($payload['aud']) ||
    $payload['aud'] !== GOOGLE_CLIENT_ID ||
    !isset($payload['email']) ||
    !isset($payload['email_verified']) ||
    ($payload['email_verified'] !== 'true' && $payload['email_verified'] !== true)
) {
    header("Location: ../pages/login.php?error=invalid_token");
    exit;
}

$googleId = $payload['sub'];
$email    = $payload['email'];
$nama     = $payload['name'] ?? explode('@', $email)[0];

// =========================================================
// 5. CEK / BUAT USER DI DATABASE
// =========================================================

// a) Cek berdasarkan google_id
$stmt = $conn->prepare("SELECT id, nama, role FROM users WHERE google_id = ? LIMIT 1");
$stmt->bind_param("s", $googleId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();
    $stmt->close();

    $_SESSION['user_id']   = $user['id'];
    $_SESSION['nama']      = $user['nama'];
    $_SESSION['role']      = $user['role'];

    if ($_SESSION['role'] == 2) {
        header("Location: ../panitia/dashboard.php");
    } else {
        header("Location: ../pages/user/dashboard.php");
    }
    exit;
}
$stmt->close();

// b) Cek berdasarkan email (jika sudah pernah daftar manual)
$stmt = $conn->prepare("SELECT id, nama, role FROM users WHERE email = ? LIMIT 1");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();
    $stmt->close();

    $update = $conn->prepare("UPDATE users SET google_id = ? WHERE id = ?");
    $update->bind_param("si", $googleId, $user['id']);
    $update->execute();
    $update->close();

    $_SESSION['user_id']   = $user['id'];
    $_SESSION['nama']      = $user['nama'];
    $_SESSION['role']      = $user['role'];

    if ($_SESSION['role'] == 2) {
        header("Location: ../panitia/dashboard.php");
    } else {
        header("Location: ../pages/user/dashboard.php");
    }
    exit;
}
$stmt->close();

// c) User baru -> Daftarkan otomatis
$insert = $conn->prepare(
    "INSERT INTO users (nama, email, google_id, password, role, created_at)
     VALUES (?, ?, ?, NULL, 1, NOW())"
);
$insert->bind_param("sss", $nama, $email, $googleId);
$insert->execute();
$newUserId = $insert->insert_id;
$insert->close();

$_SESSION['user_id']   = $newUserId;
$_SESSION['nama']      = $nama;
$_SESSION['role']      = 1;

$conn->close();

header("Location: ../pages/user/dashboard.php");
exit;
?>