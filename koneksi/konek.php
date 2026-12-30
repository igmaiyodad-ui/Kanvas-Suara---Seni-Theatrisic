// KONEKSI DATABASE (SUPABASE / POSTGRESQL)
$db_host = getenv('DB_HOST') ?: 'aws-1-ap-southeast-1.pooler.supabase.com';
$db_user = getenv('DB_USER') ?: 'postgres.lklxwtthqahgraaxkxgr';
$db_pass = getenv('DB_PASS') ?: 'Igmaida113344';
$db_name = getenv('DB_NAME') ?: 'postgres';
$db_port = (int)(getenv('DB_PORT') ?: 5432);

$events = [];
$db_error = null;

try {
    $dsn = "pgsql:host=$db_host;port=$db_port;dbname=$db_name;sslmode=require";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5, // Agar health check tidak hang
    ]);

    $stmt = $pdo->query("SELECT * FROM konser WHERE status = 1 ORDER BY tanggal ASC");
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $db_error = "Koneksi database gagal: " . $e->getMessage();
}