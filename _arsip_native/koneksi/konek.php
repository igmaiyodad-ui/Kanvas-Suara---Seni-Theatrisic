<?php
// =========================================================
// KONEKSI DATABASE TERPUSAT - KanvasSuara
// =========================================================

if (!defined('DB_HOST')) define('DB_HOST', '127.0.0.1');
if (!defined('DB_USER')) define('DB_USER', 'root');
if (!defined('DB_PASS')) define('DB_PASS', '');
if (!defined('DB_NAME')) define('DB_NAME', 'tiketing_konser');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$conn->set_charset('utf8mb4');

if (!function_exists('q')) {
    /**
     * Helper query universal (SELECT / INSERT / UPDATE / DELETE)
     */
    function q($sql, ...$p) {
        global $conn;
        $s = $conn->prepare($sql);
        if ($p) {
            $s->bind_param(str_repeat('s', count($p)), ...$p);
        }
        $s->execute();
        return $s->get_result();
    }
}