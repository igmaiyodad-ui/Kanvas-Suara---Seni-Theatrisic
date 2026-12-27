<?php
require __DIR__ . '/../includes/app.php';
require __DIR__ . '/../vendor/autoload.php';

// Hanya boleh dibuka dari komputer sendiri
if (!in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'])) exit;

$m = new PHPMailer\PHPMailer\PHPMailer(true);
try {
    $m->SMTPDebug = 2;
    $m->Debugoutput = 'html';
    $m->isSMTP();
    $m->Host = 'smtp.gmail.com';
    $m->SMTPAuth = true;
    $m->Username = SMTP_EMAIL;
    $m->Password = SMTP_PASS;
    $m->SMTPSecure = 'tls';
    $m->Port = 587;
    $m->setFrom(SMTP_EMAIL, 'KanvasSuara');
    $m->addAddress(SMTP_EMAIL);
    $m->Subject = 'Tes Email KanvasSuara';
    $m->Body = 'Kalau email ini masuk, pengiriman OTP sudah bisa.';
    $m->send();
    echo '<h3>BERHASIL</h3>';
} catch (Exception $ex) {
    echo '<h3>GAGAL: ' . e($m->ErrorInfo) . '</h3>';
}