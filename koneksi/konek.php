// KONEKSI DATABASE
mysqli_report(MYSQLI_REPORT_OFF); // Supaya tidak melempar Fatal Exception

$db_host = getenv('DB_HOST') ?: '127.0.0.1';
$db_user = getenv('DB_USER') ?: 'root';
$db_pass = getenv('DB_PASS') ?: '';
$db_name = getenv('DB_NAME') ?: 'tiketing_konser';
$db_port = (int)(getenv('DB_PORT') ?: 3306);

$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

$result = null;
$db_error = null;

if ($conn->connect_error) {
    $db_error = "Koneksi database gagal: " . $conn->connect_error;
} else {
    $result = $conn->query("SELECT * FROM konser WHERE status = 1 ORDER BY tanggal ASC");
    if (!$result) {
        $db_error = "Query gagal: " . $conn->error;
    }
}