// KONEKSI DATABASE
mysqli_report(MYSQLI_REPORT_OFF); // Supaya tidak melempar Fatal Exception

$db_host = getenv('DB_HOST') ?: 'aws-1-ap-southeast-1.pooler.supabase.com';
$db_user = getenv('DB_USER') ?: 'postgres.lklxwtthqahgraaxkxgr';
$db_pass = getenv('DB_PASS') ?: 'Igmaida113344';
$db_name = getenv('DB_NAME') ?: 'postgres';
$db_port = (int)(getenv('DB_PORT') ?: 5432);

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