<?php
session_start();

// Hapus cookie "remember_user"
if (isset($_COOKIE['remember_user'])) {
    setcookie('remember_user', '', time() - 3600, "/");
}

session_unset();
session_destroy();

header("Location: login.php");
exit;
?>