<?php
require __DIR__ . '/../../includes/app.php';

// Pastikan user sudah login
if (empty($_SESSION['user_id'])) {
    $konserRedirect = (int) ($_GET['konser'] ?? 0);
    go($konserRedirect ? "../login.php?konser=$konserRedirect" : '../login.php');
}

$userId = (int) $_SESSION['user_id'];
$user = q('SELECT id, nama, email, no_telp, role FROM users WHERE id = ? AND status = 1 LIMIT 1', $userId)->fetch_assoc();
if (!$user) {
    go('../logout.php');
}

$BIAYA_LAYANAN = 2000;

function formatTanggalIndo(?string $dateStr): string
{
    if (!$dateStr) return '-';
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function generateVaNumber(string $prefix, string $seed): string
{
    $digits = preg_replace('/\D/', '', hash('sha256', $seed));
    return $prefix . substr($digits, 0, 8);
}

function generateQrisRef(string $seed): string
{
    return 'QRIS-' . strtoupper(substr(hash('sha256', $seed), 0, 12));
}

/**
 * Membuat sesi pesanan BARU setiap kali user klik "Lanjut Pembayaran".
 * Pesanan pending lama milik user otomatis dibatalkan & expired agar kode pembayaran selalu berubah.
 */
function mulaiPesananBaru(int $userId, int $konserId, int $jenisTiketId, string $noTelp, float $biayaLayanan): ?int
{
    global $conn;

    // Validasi konser
    $stmt = $conn->prepare("SELECT id, nama FROM konser WHERE id = ? AND status = 1 LIMIT 1");
    $stmt->bind_param("i", $konserId);
    $stmt->execute();
    $konser = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$konser) return null;

    // Validasi tiket
    $stmt = $conn->prepare("SELECT id, harga, tersisa FROM jenis_tiket WHERE id = ? AND konser_id = ? LIMIT 1");
    $stmt->bind_param("ii", $jenisTiketId, $konserId);
    $stmt->execute();
    $tiket = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$tiket || (int) $tiket['tersisa'] <= 0) return null;

    // Update no_telp user
    if ($noTelp !== '') {
        q('UPDATE users SET no_telp = ? WHERE id = ?', $noTelp, $userId);
        $_SESSION['no_telp'] = $noTelp;
    }

    $hargaSatuan = (float) $tiket['harga'];
    $jumlah = 1;
    $subtotal = $hargaSatuan * $jumlah;
    $biaya = $hargaSatuan > 0 ? $biayaLayanan : 0;
    $total = $subtotal + $biaya;

    $conn->begin_transaction();
    try {
        // Batalkan / expired semua pesanan pending lama milik user agar kode selalu baru
        $stmtOld = $conn->prepare(
            "UPDATE pembayaran pb
             JOIN pesanan p ON p.id = pb.pesanan_id
             SET pb.status_pembayaran = 3, p.status_pesanan = 4
             WHERE p.user_id = ? AND p.status_pesanan = 2 AND pb.status_pembayaran = 0"
        );
        $stmtOld->bind_param("i", $userId);
        $stmtOld->execute();
        $stmtOld->close();

        // Kode pesanan & transaksi baru acak
        $kodePesanan = 'KS-' . date('Ymd-His') . '-' . random_int(100, 999);
        $transaksiId = 'TX-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));

        $stmt = $conn->prepare(
            "INSERT INTO pesanan (user_id, kode_pesanan, total_harga, created_at, status_pesanan)
             VALUES (?, ?, ?, NOW(), 2)"
        );
        $stmt->bind_param("isd", $userId, $kodePesanan, $total);
        $stmt->execute();
        $pesananId = (int) $conn->insert_id;
        $stmt->close();

        $stmt = $conn->prepare(
            "INSERT INTO detail_pesanan (pesanan_id, jenis_tiket_id, jumlah, harga_satuan, subtotal)
             VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("iiidd", $pesananId, $jenisTiketId, $jumlah, $hargaSatuan, $subtotal);
        $stmt->execute();
        $stmt->close();

        $metodeDefault = 'QRIS';
        $stmt = $conn->prepare(
            "INSERT INTO pembayaran (pesanan_id, metode, status_pembayaran, transaksi_id)
             VALUES (?, ?, 0, ?)"
        );
        $stmt->bind_param("iss", $pesananId, $metodeDefault, $transaksiId);
        $stmt->execute();
        $stmt->close();

        $conn->commit();
        return $pesananId;
    } catch (Throwable $e) {
        $conn->rollback();
        return null;
    }
}

/**
 * =========================================================
 * HANDLER AJAX (POST action = ...)
 * =========================================================
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        cek_csrf();
        $action = $_POST['action'];
        $pesananId = (int) ($_POST['pesanan_id'] ?? 0);

        // -----------------------------------------------------
        // 1. START WAIT: Pindah ke tampilan tunggu verifikasi
        // -----------------------------------------------------
        if ($action === 'start_wait') {
            $metodeInput = strtoupper(trim($_POST['metode'] ?? 'QRIS'));
            $mapMetode = ['QRIS' => 'QRIS', 'BCA' => 'BCA', 'MANDIRI' => 'Mandiri'];
            $metode = $mapMetode[$metodeInput] ?? 'QRIS';

            $stmt = $conn->prepare(
                "SELECT id, status_pesanan, GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(created_at, INTERVAL 15 MINUTE))) AS sisa_detik
                 FROM pesanan WHERE id = ? AND user_id = ? LIMIT 1"
            );
            $stmt->bind_param("ii", $pesananId, $userId);
            $stmt->execute();
            $p = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$p || (int) $p['status_pesanan'] !== 2) {
                echo json_encode(['success' => false, 'message' => 'Pesanan tidak valid atau sudah tidak aktif.']);
                exit;
            }
            if ((int) $p['sisa_detik'] <= 0) {
                echo json_encode(['success' => false, 'message' => 'Waktu pembayaran sudah habis (EXPIRED).']);
                exit;
            }

            // Simpan metode yang dipilih
            $stmtPay = $conn->prepare("SELECT id FROM pembayaran WHERE pesanan_id = ? ORDER BY id DESC LIMIT 1");
            $stmtPay->bind_param("i", $pesananId);
            $stmtPay->execute();
            $payRow = $stmtPay->get_result()->fetch_assoc();
            $stmtPay->close();

            if ($payRow) {
                $stmtUpd = $conn->prepare("UPDATE pembayaran SET metode = ? WHERE id = ?");
                $stmtUpd->bind_param("si", $metode, $payRow['id']);
                $stmtUpd->execute();
                $stmtUpd->close();
            }

            echo json_encode([
                'success'  => true,
                'redirect' => './pembayaran.php?id=' . $pesananId . '&waiting=1'
            ]);
            exit;
        }

        // -----------------------------------------------------
        // 2. CHECK STATUS: Polling gateway
        // -----------------------------------------------------
        if ($action === 'check_status') {
            $stmt = $conn->prepare(
                "SELECT p.id, p.kode_pesanan, p.status_pesanan,
                        GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(p.created_at, INTERVAL 15 MINUTE))) AS sisa_detik,
                        pb.status_pembayaran
                 FROM pesanan p
                 LEFT JOIN pembayaran pb ON pb.id = (SELECT id FROM pembayaran WHERE pesanan_id = p.id ORDER BY id DESC LIMIT 1)
                 WHERE p.id = ? AND p.user_id = ? LIMIT 1"
            );
            $stmt->bind_param("ii", $pesananId, $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$row) {
                echo json_encode(['status' => 'not_found']);
                exit;
            }

            $statusPesanan = (int) $row['status_pesanan'];
            $statusBayar   = $row['status_pembayaran'] !== null ? (int) $row['status_pembayaran'] : 0;
            $sisa          = (int) $row['sisa_detik'];

            // Jika sudah dibayar (3 / 1)
            if ($statusPesanan === 3 || $statusBayar === 1) {
                $stmtEt = $conn->prepare("SELECT kode_unik FROM e_ticket WHERE pesanan_id = ? AND status = 1 ORDER BY id DESC LIMIT 1");
                $stmtEt->bind_param("i", $pesananId);
                $stmtEt->execute();
                $et = $stmtEt->get_result()->fetch_assoc();
                $stmtEt->close();
                $kode = $et['kode_unik'] ?? '';
                echo json_encode([
                    'status'   => 'paid',
                    'redirect' => $kode ? ('./eticket.php?kode=' . urlencode($kode)) : './tiket.php'
                ]);
                exit;
            }

            // Jika gagal / batal / expired
            if ($statusPesanan === 4 || in_array($statusBayar, [2, 3], true)) {
                $statusLabel = ((int) $statusBayar === 2) ? 'failed' : 'expired';
                echo json_encode(['status' => $statusLabel]);
                exit;
            }

            // Masih pending: cek apakah waktu sudah habis
            if ($sisa <= 0) {
                q('UPDATE pesanan SET status_pesanan = 4 WHERE id = ? AND status_pesanan = 2', $pesananId);
                q('UPDATE pembayaran SET status_pembayaran = 3 WHERE pesanan_id = ? AND status_pembayaran = 0', $pesananId);
                echo json_encode(['status' => 'expired']);
                exit;
            }

            echo json_encode(['status' => 'pending', 'sisa' => $sisa]);
            exit;
        }

        // -----------------------------------------------------
        // 3. SIMULATE_PAID (Webhook Payment Gateway Sukses)
        // -----------------------------------------------------
        if ($action === 'simulate_paid') {
            $metodeInput = strtoupper(trim($_POST['metode'] ?? 'QRIS'));
            $mapMetode = ['QRIS' => 'QRIS', 'BCA' => 'BCA', 'MANDIRI' => 'Mandiri'];
            $metode = $mapMetode[$metodeInput] ?? 'QRIS';

            $conn->begin_transaction();
            try {
                // Lock row pesanan
                $stmtP = $conn->prepare("SELECT * FROM pesanan WHERE id = ? AND user_id = ? FOR UPDATE");
                $stmtP->bind_param("ii", $pesananId, $userId);
                $stmtP->execute();
                $pesanan = $stmtP->get_result()->fetch_assoc();
                $stmtP->close();

                if (!$pesanan) {
                    $conn->rollback();
                    echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan.']);
                    exit;
                }

                if ((int) $pesanan['status_pesanan'] === 3) {
                    $conn->rollback();
                    $stmtEt = $conn->prepare("SELECT kode_unik FROM e_ticket WHERE pesanan_id = ? AND status = 1 ORDER BY id DESC LIMIT 1");
                    $stmtEt->bind_param("i", $pesananId);
                    $stmtEt->execute();
                    $et = $stmtEt->get_result()->fetch_assoc();
                    $stmtEt->close();
                    $kode = $et['kode_unik'] ?? '';
                    echo json_encode([
                        'success'  => true,
                        'redirect' => $kode ? ('./eticket.php?kode=' . urlencode($kode)) : './tiket.php'
                    ]);
                    exit;
                }

                if ((int) $pesanan['status_pesanan'] !== 2) {
                    $conn->rollback();
                    echo json_encode(['success' => false, 'message' => 'Pesanan sudah dibatalkan atau kedaluwarsa.']);
                    exit;
                }

                // Cek detail tiket & kuota
                $stmtD = $conn->prepare(
                    "SELECT dp.jenis_tiket_id, dp.jumlah, jt.tersisa
                     FROM detail_pesanan dp
                     JOIN jenis_tiket jt ON jt.id = dp.jenis_tiket_id
                     WHERE dp.pesanan_id = ? LIMIT 1"
                );
                $stmtD->bind_param("i", $pesananId);
                $stmtD->execute();
                $detail = $stmtD->get_result()->fetch_assoc();
                $stmtD->close();

                if (!$detail || (int) $detail['tersisa'] < (int) $detail['jumlah']) {
                    $conn->rollback();
                    echo json_encode(['success' => false, 'message' => 'Kuota tiket sudah habis.']);
                    exit;
                }

                // Potong kuota
                $jumlahBeli = (int) $detail['jumlah'];
                $jenisTiketId = (int) $detail['jenis_tiket_id'];
                $stmtStok = $conn->prepare("UPDATE jenis_tiket SET tersisa = tersisa - ? WHERE id = ? AND tersisa >= ?");
                $stmtStok->bind_param("iii", $jumlahBeli, $jenisTiketId, $jumlahBeli);
                $stmtStok->execute();
                $stmtStok->close();

                // Update pesanan -> 3
                $stmtU = $conn->prepare("UPDATE pesanan SET status_pesanan = 3, updated_at = NOW() WHERE id = ?");
                $stmtU->bind_param("i", $pesananId);
                $stmtU->execute();
                $stmtU->close();

                // Update pembayaran -> 1
                $transaksiId = 'TX-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $stmtPay = $conn->prepare("SELECT id FROM pembayaran WHERE pesanan_id = ? ORDER BY id DESC LIMIT 1");
                $stmtPay->bind_param("i", $pesananId);
                $stmtPay->execute();
                $payRow = $stmtPay->get_result()->fetch_assoc();
                $stmtPay->close();

                if ($payRow) {
                    $stmtUpdPay = $conn->prepare(
                        "UPDATE pembayaran SET metode = ?, status_pembayaran = 1, transaksi_id = ?, paid_at = NOW() WHERE id = ?"
                    );
                    $stmtUpdPay->bind_param("ssi", $metode, $transaksiId, $payRow['id']);
                    $stmtUpdPay->execute();
                    $stmtUpdPay->close();
                } else {
                    $stmtInsPay = $conn->prepare(
                        "INSERT INTO pembayaran (pesanan_id, metode, status_pembayaran, transaksi_id, paid_at)
                         VALUES (?, ?, 1, ?, NOW())"
                    );
                    $stmtInsPay->bind_param("iss", $pesananId, $metode, $transaksiId);
                    $stmtInsPay->execute();
                    $stmtInsPay->close();
                }

                // Buat e_ticket
                $kodeUnik = 'KS-' . strtoupper(bin2hex(random_bytes(4)));
                $stmtEt = $conn->prepare("SELECT kode_unik FROM e_ticket WHERE pesanan_id = ? AND status = 1 ORDER BY id DESC LIMIT 1");
                $stmtEt->bind_param("i", $pesananId);
                $stmtEt->execute();
                $etRow = $stmtEt->get_result()->fetch_assoc();
                $stmtEt->close();

                if ($etRow && !empty($etRow['kode_unik'])) {
                    $kodeUnik = $etRow['kode_unik'];
                } else {
                    $filePdf = '';
                    $stmtInsEt = $conn->prepare(
                        "INSERT INTO e_ticket (pesanan_id, kode_unik, status, status_e_ticket, file_pdf, status_konser)
                         VALUES (?, ?, 1, 1, ?, 1)"
                    );
                    $stmtInsEt->bind_param("iss", $pesananId, $kodeUnik, $filePdf);
                    $stmtInsEt->execute();
                    $stmtInsEt->close();
                }

                // Notifikasi
                $tujuanNotif = 'Pembayaran Berhasil';
                $isiNotif = "Invoice {$pesanan['kode_pesanan']} telah lunas via {$metode}. E-Ticket {$kodeUnik} siap digunakan.";
                $stmtN = $conn->prepare(
                    "INSERT INTO notifikasi (user_id, tujuan, isi, status, dikirim_pada) VALUES (?, ?, ?, 1, NOW())"
                );
                $stmtN->bind_param("iss", $userId, $tujuanNotif, $isiNotif);
                $stmtN->execute();
                $stmtN->close();

                // Log aktivitas
                $aksiLog = 'Pembayaran tiket berhasil';
                $stmtL = $conn->prepare(
                    "INSERT INTO log_aktivitas (user_id, aksi, target, waktu) VALUES (?, ?, ?, NOW())"
                );
                $stmtL->bind_param("iss", $userId, $aksiLog, $pesanan['kode_pesanan']);
                $stmtL->execute();
                $stmtL->close();

                $conn->commit();

                echo json_encode([
                    'success'  => true,
                    'redirect' => './eticket.php?kode=' . urlencode($kodeUnik)
                ]);
                exit;
            } catch (Throwable $e) {
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => 'Gagal memproses pembayaran: ' . $e->getMessage()]);
                exit;
            }
        }

        // -----------------------------------------------------
        // 4. FAIL_PAYMENT / CANCEL / EXPIRE
        // -----------------------------------------------------
        if (in_array($action, ['fail_payment', 'expire_payment', 'cancel_payment'], true)) {
            $statusBayarBaru = ($action === 'fail_payment') ? 2 : 3; // 2 gagal, 3 expired/batal
            q('UPDATE pesanan SET status_pesanan = 4 WHERE id = ? AND user_id = ? AND status_pesanan = 2', $pesananId, $userId);
            q('UPDATE pembayaran SET status_pembayaran = ? WHERE pesanan_id = ? AND status_pembayaran = 0', $statusBayarBaru, $pesananId);
            echo json_encode(['success' => true]);
            exit;
        }

        echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenal.']);
        exit;
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => 'Sesi tidak valid atau terjadi kesalahan.']);
        exit;
    }
}

/**
 * =========================================================
 * GET FLOW: Checkout Baru / Ambil Pesanan
 * =========================================================
 */
$pesananId = (int) ($_GET['id'] ?? 0);
$konserId  = (int) ($_GET['konser'] ?? 0);
$ticketCat = (int) ($_GET['ticket_category'] ?? 0);

// Jika baru datang dari checkout.php (belum ada ?id=)
if (!$pesananId && $konserId > 0 && $ticketCat > 0) {
    $telpInput = trim($_GET['no_telp'] ?? ($user['no_telp'] ?? ''));
    $newId = mulaiPesananBaru($userId, $konserId, $ticketCat, $telpInput, $BIAYA_LAYANAN);
    if ($newId) {
        go('./pembayaran.php?id=' . $newId);
    }
    go('./detail-konser.php?id=' . $konserId);
}

if ($pesananId <= 0) {
    go('./konser.php');
}

// Ambil pesanan + sisa detik langsung dari MySQL agar akurat
$stmt = $conn->prepare(
    "SELECT p.*,
            GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(p.created_at, INTERVAL 15 MINUTE))) AS sisa_detik
     FROM pesanan p
     WHERE p.id = ? AND p.user_id = ? LIMIT 1"
);
$stmt->bind_param("ii", $pesananId, $userId);
$stmt->execute();
$pesanan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pesanan) {
    go('./tiket.php');
}

// Ambil detail pesanan
$stmt = $conn->prepare(
    "SELECT dp.*, jt.nama_jenis, jt.lokasi AS lokasi_tiket, jt.harga, jt.tersisa,
            k.id AS konser_id, k.nama AS nama_konser, k.tanggal, k.lokasi AS lokasi_konser, k.alamat, k.poster
     FROM detail_pesanan dp
     JOIN jenis_tiket jt ON jt.id = dp.jenis_tiket_id
     JOIN konser k ON k.id = jt.konser_id
     WHERE dp.pesanan_id = ? LIMIT 1"
);
$stmt->bind_param("i", $pesananId);
$stmt->execute();
$detailPesanan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$detailPesanan) {
    go('./tiket.php');
}

// Pembayaran & E-Ticket
$stmt = $conn->prepare("SELECT * FROM pembayaran WHERE pesanan_id = ? ORDER BY id DESC LIMIT 1");
$stmt->bind_param("i", $pesananId);
$stmt->execute();
$pembayaran = $stmt->get_result()->fetch_assoc();
$stmt->close();

$stmt = $conn->prepare("SELECT * FROM e_ticket WHERE pesanan_id = ? AND status = 1 ORDER BY id DESC LIMIT 1");
$stmt->bind_param("i", $pesananId);
$stmt->execute();
$eticket = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Jika sudah dibayar -> langsung ke E-Ticket
if ((int) $pesanan['status_pesanan'] === 3) {
    if ($eticket && !empty($eticket['kode_unik'])) {
        go('./eticket.php?kode=' . urlencode($eticket['kode_unik']));
    }
    go('./tiket.php');
}

$sisaDetik = (int) $pesanan['sisa_detik'];
$isExpired = ($sisaDetik <= 0 || (int) $pesanan['status_pesanan'] === 4 || (int) ($pembayaran['status_pembayaran'] ?? 0) === 3);

// Tandai expired di DB jika waktu sudah habis tapi status masih 2
if ($sisaDetik <= 0 && (int) $pesanan['status_pesanan'] === 2) {
    q('UPDATE pesanan SET status_pesanan = 4 WHERE id = ?', $pesananId);
    q('UPDATE pembayaran SET status_pembayaran = 3 WHERE pesanan_id = ? AND status_pembayaran = 0', $pesananId);
    $isExpired = true;
}

$isWaiting = isset($_GET['waiting']) && $_GET['waiting'] == '1' && !$isExpired;

// Rincian Biaya
$jumlahTiket   = (int) ($detailPesanan['jumlah'] ?? 1);
$hargaSatuan   = (float) ($detailPesanan['harga_satuan'] ?? 0);
$subtotal      = (float) ($detailPesanan['subtotal'] ?? ($hargaSatuan * $jumlahTiket));
$biayaLayanan  = $hargaSatuan > 0 ? $BIAYA_LAYANAN : 0;
$totalBayar    = $subtotal + $biayaLayanan;
$transaksiId   = $pembayaran['transaksi_id'] ?? ('TX-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3))));
$konserIdAsal  = (int) ($detailPesanan['konser_id'] ?? 0);
$ticketCatAsal = (int) ($detailPesanan['jenis_tiket_id'] ?? 0);
$metodeAktif   = $pembayaran['metode'] ?? 'QRIS';
$metodeKey     = strtoupper($metodeAktif);

// Kode pembayaran dinamis (berbeda tiap pesanan/transaksi)
$vaBca     = generateVaNumber('8808', $transaksiId . '-BCA');
$vaMandiri = generateVaNumber('8900', $transaksiId . '-MANDIRI');
$qrisRef   = generateQrisRef($transaksiId . '-QRIS');
$qrisUrl   = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . urlencode($qrisRef . '|' . $totalBayar);

$rupiah = fn($n) => (float) $n > 0 ? 'IDR ' . number_format((float) $n, 0, ',', '.') : 'Gratis';
$exitRedirect = './checkout.php?konser=' . $konserIdAsal . '&ticket_category=' . $ticketCatAsal;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isWaiting ? 'Menunggu Pembayaran' : 'Pembayaran' ?> - KanvasSuara</title>
    <link href="../../dist/output.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="../../assets/js/tailwind.config.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .swal2-popup-custom {
            background: linear-gradient(135deg, rgba(22, 22, 26, 0.85) 0%, rgba(15, 15, 17, 0.95) 100%) !important;
            backdrop-filter: blur(20px) !important;
            -webkit-backdrop-filter: blur(20px) !important;
            border: 1px solid rgba(228, 63, 90, 0.25) !important;
            border-radius: 28px !important;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5), 0 0 30px rgba(228, 63, 90, 0.1) !important;
            padding: 2.5rem 1.5rem !important;
        }
        .swal2-title-custom {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            font-weight: 800 !important;
            font-size: 1.25rem !important;
            letter-spacing: -0.025em !important;
            color: #ffffff !important;
        }
        .swal2-html-custom {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            font-weight: 500 !important;
            font-size: 0.875rem !important;
            color: #9ca3af !important;
            line-height: 1.6 !important;
        }
        .swal2-confirm-custom {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            font-weight: 700 !important;
            font-size: 0.75rem !important;
            letter-spacing: 0.05em !important;
            text-transform: uppercase !important;
            padding: 1rem 2rem !important;
            border-radius: 14px !important;
            box-shadow: 0 10px 20px rgba(228, 63, 90, 0.2) !important;
            transition: all 0.2s ease-in-out !important;
        }
        .swal2-confirm-custom:hover {
            transform: translateY(-2px) !important;
            box-shadow: 0 12px 24px rgba(228, 63, 90, 0.35) !important;
        }
        @keyframes spinSlow { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
        .spinner-gateway { animation: spinSlow 1.2s linear infinite; }
    </style>
</head>
<body class="bg-[#0F0F11] text-white font-sans antialiased min-h-screen flex flex-col justify-between">

    <!-- NAVBAR -->
    <nav class="border-b border-gray-900 bg-[#0F0F11]/90 backdrop-blur-md sticky top-0 z-50">
        <div class="flex items-center justify-between h-16 sm:h-20 px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
            <a href="../../index.php" class="flex items-center gap-2.5 group">
                <img src="../../assets/img/logo.png" alt="Logo KanvasSuara"
                    class="object-contain w-7 h-7 sm:w-8 sm:h-8 transition duration-300 group-hover:scale-105">
                <span class="text-xs sm:text-lg font-bold tracking-widest text-white">
                    KANVAS<span class="text-brand-primary">SUARA</span>
                </span>
            </a>

            <?php if ($isWaiting && !$isExpired): ?>
                <button type="button" onclick="confirmExit(event)" class="text-[11px] sm:text-xs text-gray-400 hover:text-white transition">
                    &larr; Batalkan &amp; Keluar
                </button>
            <?php else: ?>
                <a href="<?= e($exitRedirect) ?>" onclick="if(!IS_EXPIRED){ confirmExit(event); }" class="text-[11px] sm:text-xs text-gray-400 transition hover:text-white">
                    &larr; Kembali ke Data Pemesan
                </a>
            <?php endif; ?>
        </div>
    </nav>

    <!-- MAIN CONTAINER -->
    <main class="w-full max-w-6xl px-4 py-6 sm:py-10 mx-auto space-y-6 sm:space-y-8">
        
        <!-- STEP PROGRESS -->
        <div class="flex items-center justify-between max-w-xl pb-2 sm:pb-4 mx-auto text-[10px] sm:text-xs font-bold tracking-wider uppercase text-gray-500">
            <div class="flex items-center gap-1.5 sm:gap-2 text-brand-primary">
                <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-brand-primary/10 border border-brand-primary flex items-center justify-center text-[9px] sm:text-[10px]">1</span>
                <span>Detail</span>
            </div>
            <div class="flex-grow h-0.5 bg-brand-primary/20 mx-2 sm:mx-4"></div>
            <div class="flex items-center gap-1.5 sm:gap-2 text-brand-primary">
                <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-brand-primary/10 border border-brand-primary flex items-center justify-center text-[9px] sm:text-[10px]">2</span>
                <span>Data Pemesan</span>
            </div>
            <div class="flex-grow h-0.5 bg-brand-primary/20 mx-2 sm:mx-4"></div>
            <div class="flex items-center gap-1.5 sm:gap-2 text-white">
                <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-brand-primary flex items-center justify-center text-[9px] sm:text-[10px] text-white shadow-lg shadow-brand-primary/20">3</span>
                <span>Pembayaran</span>
            </div>
        </div>

        <?php if ($isExpired): ?>
            <!-- ===================================================== -->
            <!-- TAMPILAN JIKA TRANSAKSI SUDAH EXPIRED / DIBATALKAN     -->
            <!-- ===================================================== -->
            <div class="max-w-lg mx-auto bg-[#16161a] border border-red-500/20 rounded-3xl p-8 text-center space-y-5 shadow-2xl">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-red-500/10 border border-red-500/25 flex items-center justify-center">
                    <svg class="w-8 h-8 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div class="space-y-1.5">
                    <h2 class="text-lg font-extrabold text-white">Pembayaran Kedaluwarsa</h2>
                    <p class="text-xs text-brand-muted leading-relaxed">
                        Waktu pembayaran 15 menit untuk pesanan <span class="font-mono text-gray-300"><?= e($pesanan['kode_pesanan']) ?></span> telah habis atau pesanan dibatalkan.
                    </p>
                </div>
                <div class="pt-2 flex flex-col sm:flex-row gap-3 justify-center">
                    <a href="./detail-konser.php?id=<?= $konserIdAsal ?>" class="px-5 py-3 rounded-xl bg-brand-primary text-white text-xs font-bold uppercase tracking-wider hover:bg-opacity-95 transition">
                        Pesan Ulang Tiket
                    </a>
                    <a href="./tiket.php" class="px-5 py-3 rounded-xl bg-white/5 border border-white/10 text-gray-300 text-xs font-bold uppercase tracking-wider hover:text-white transition">
                        Lihat Riwayat
                    </a>
                </div>
            </div>

        <?php elseif ($isWaiting): ?>
            <!-- ===================================================== -->
            <!-- TAMPILAN HALAMAN TUNGGU VERIFIKASI (PAYMENT GATEWAY)  -->
            <!-- ===================================================== -->
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                
                <!-- KIRI: STATUS & KODE PEMBAYARAN -->
                <div class="lg:col-span-2 space-y-6">
                    <div class="bg-[#16161a] border border-gray-900 rounded-3xl p-6 sm:p-8 space-y-6 relative overflow-hidden">
                        <div class="absolute -top-16 -right-16 w-48 h-48 bg-brand-primary/10 rounded-full blur-3xl pointer-events-none"></div>

                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-gray-900">
                            <div class="flex items-center gap-4">
                                <div class="w-12 h-12 rounded-2xl bg-brand-primary/10 border border-brand-primary/25 flex items-center justify-center flex-shrink-0">
                                    <svg class="w-6 h-6 text-brand-primary spinner-gateway" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-20" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                        <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                    </svg>
                                </div>
                                <div>
                                    <span class="inline-block text-[9px] font-bold uppercase tracking-widest text-amber-400 bg-amber-500/10 border border-amber-500/20 px-2.5 py-0.5 rounded-full">
                                        Menunggu Verifikasi Gateway
                                    </span>
                                    <h1 class="text-lg sm:text-xl font-extrabold tracking-tight mt-1">
                                        Selesaikan Pembayaran Anda
                                    </h1>
                                </div>
                            </div>
                            <div class="text-left sm:text-right">
                                <p class="text-[10px] uppercase tracking-wider text-gray-500 font-bold">Sisa Waktu</p>
                                <p id="countdown" class="font-mono text-xl font-black text-brand-primary">--:--</p>
                            </div>
                        </div>

                        <p class="text-xs text-brand-muted leading-relaxed">
                            Sistem sedang memantau pembayaran Anda secara otomatis (polling status). Jangan tutup halaman ini sampai pembayaran terverifikasi.
                        </p>

                        <!-- DETAIL METODE & KODE DINAMIS -->
                        <div class="bg-[#0F0F11] border border-gray-800 rounded-2xl p-5 sm:p-6 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-white">
                                    Metode: <?= e($metodeAktif) ?>
                                </span>
                                <span class="text-[10px] font-mono text-gray-500">
                                    <?= e($transaksiId) ?>
                                </span>
                            </div>

                            <?php if (strtoupper($metodeAktif) === 'QRIS'): ?>
                                <div class="flex flex-col sm:flex-row items-center gap-5 pt-2">
                                    <div class="p-3 bg-white rounded-2xl shadow-lg flex-shrink-0">
                                        <img src="<?= e($qrisUrl) ?>" alt="QRIS Payment" class="w-36 h-36 object-contain">
                                    </div>
                                    <div class="space-y-2 text-center sm:text-left">
                                        <p class="text-xs font-bold text-white">Scan QRIS dengan E-Wallet / M-Banking</p>
                                        <p class="text-[11px] text-brand-muted">GoPay, OVO, DANA, LinkAja, ShopeePay, atau Mobile Banking.</p>
                                        <div class="inline-flex items-center gap-2 bg-[#16161a] border border-gray-800 px-3 py-1.5 rounded-lg">
                                            <span class="text-[10px] text-gray-500">Ref:</span>
                                            <span class="text-xs font-mono font-bold text-brand-primary"><?= e($qrisRef) ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php elseif (strtoupper($metodeAktif) === 'BCA'): ?>
                                <div class="space-y-2">
                                    <p class="text-xs text-brand-muted">Transfer tepat sebesar <strong class="text-white"><?= e($rupiah($totalBayar)) ?></strong> ke nomor Virtual Account BCA berikut:</p>
                                    <div class="flex items-center justify-between gap-3 bg-[#16161a] border border-brand-primary/30 rounded-xl px-4 py-3">
                                        <span class="font-mono text-base sm:text-lg font-black tracking-wider text-white"><?= e($vaBca) ?></span>
                                        <button type="button" onclick="copyCode('<?= e($vaBca) ?>', this)" class="px-3 py-1.5 rounded-lg bg-brand-primary/15 border border-brand-primary/30 text-[10px] font-bold text-brand-primary hover:bg-brand-primary hover:text-white transition">
                                            Salin
                                        </button>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="space-y-2">
                                    <p class="text-xs text-brand-muted">Transfer tepat sebesar <strong class="text-white"><?= e($rupiah($totalBayar)) ?></strong> ke nomor Virtual Account Mandiri berikut:</p>
                                    <div class="flex items-center justify-between gap-3 bg-[#16161a] border border-brand-primary/30 rounded-xl px-4 py-3">
                                        <span class="font-mono text-base sm:text-lg font-black tracking-wider text-white"><?= e($vaMandiri) ?></span>
                                        <button type="button" onclick="copyCode('<?= e($vaMandiri) ?>', this)" class="px-3 py-1.5 rounded-lg bg-brand-primary/15 border border-brand-primary/30 text-[10px] font-bold text-brand-primary hover:bg-brand-primary hover:text-white transition">
                                            Salin
                                        </button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- SIMULASI WEBHOOK PAYMENT GATEWAY (DEMO LOKAL) -->
                        <div class="border border-dashed border-white/10 rounded-2xl p-5 space-y-3 bg-white/[0.02]">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Simulasi Payment Gateway (Demo)</span>
                                <span class="text-[9px] text-gray-500">Untuk Uji Sistem</span>
                            </div>
                            <p class="text-[11px] text-gray-500 leading-relaxed">
                                Di lingkungan nyata, status berubah otomatis saat bank/e-wallet mengirim webhook ke server. Gunakan tombol di bawah untuk mensimulasikan hasil pembayaran:
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                <button type="button" id="btnSimPaid" onclick="simulatePaid()" class="w-full py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-extrabold uppercase tracking-wider transition shadow-lg shadow-emerald-900/30">
                                    Simulasikan Bayar Berhasil
                                </button>
                                <button type="button" id="btnSimFail" onclick="simulateFail()" class="w-full py-3 px-4 rounded-xl bg-red-950/40 border border-red-500/30 hover:bg-red-900/40 text-red-300 text-xs font-extrabold uppercase tracking-wider transition">
                                    Simulasikan Gagal / Tolak
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                            <button type="button" onclick="checkStatusNow()" class="text-xs text-gray-400 hover:text-white underline transition">
                                Cek Status Sekarang
                            </button>
                            <button type="button" onclick="confirmExit(event)" class="text-xs text-red-400 hover:text-red-300 font-bold transition">
                                Batalkan Pesanan &amp; Keluar
                            </button>
                        </div>
                    </div>
                </div>

                <!-- KANAN: TOTAL INVOICE -->
                <div class="space-y-6">
                    <div class="bg-[#16161a] border border-gray-900 rounded-3xl p-6 space-y-5 lg:sticky lg:top-24 shadow-2xl">
                        <h3 class="pb-3 text-xs font-bold tracking-wider text-white uppercase border-b border-gray-900">Ringkasan Tagihan</h3>

                        <div class="flex gap-3.5">
                            <img src="<?= e($detailPesanan['poster'] ?: 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?q=80&w=400&auto=format&fit=crop') ?>" alt="" class="w-16 h-14 object-cover rounded-xl border border-gray-800 flex-shrink-0">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-white truncate"><?= e($detailPesanan['nama_konser']) ?></p>
                                <p class="text-[10px] text-brand-muted"><?= e($detailPesanan['nama_jenis']) ?> (<?= $jumlahTiket ?>x)</p>
                                <p class="text-[10px] text-brand-muted"><?= e(formatTanggalIndo($detailPesanan['tanggal'])) ?></p>
                            </div>
                        </div>

                        <div class="space-y-3 text-xs text-gray-300 pt-3 border-t border-gray-900">
                            <div class="flex justify-between">
                                <span>Subtotal</span>
                                <span class="text-white font-medium"><?= e($rupiah($subtotal)) ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span>Biaya Layanan</span>
                                <span class="text-white font-medium"><?= e($rupiah($biayaLayanan)) ?></span>
                            </div>
                            <div class="flex justify-between pt-3 border-t border-gray-900 text-sm font-extrabold">
                                <span>Total Bayar</span>
                                <span class="text-brand-primary"><?= e($rupiah($totalBayar)) ?></span>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

        <?php else: ?>
            <!-- ===================================================== -->
            <!-- TAMPILAN PILIH METODE PEMBAYARAN (SEBELUM WAITING)    -->
            <!-- ===================================================== -->
            <div class="grid grid-cols-1 gap-6 sm:gap-8 lg:grid-cols-3">
                
                <!-- KIRI: METODE -->
                <div class="space-y-5 sm:space-y-6 lg:col-span-2">
                    
                    <!-- QRIS -->
                    <div class="bg-[#16161a] border border-gray-900 rounded-3xl p-5 sm:p-8 space-y-5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div class="space-y-1">
                                <h2 class="text-base sm:text-lg font-extrabold tracking-tight">Metode E-Wallet / QRIS</h2>
                                <p class="text-xs text-brand-muted">Verifikasi otomatis cepat setelah pembayaran terdeteksi.</p>
                            </div>
                            <span class="self-start sm:self-auto bg-brand-primary/10 text-brand-primary border border-brand-primary/30 text-[9px] px-2.5 py-1 rounded-md font-bold uppercase tracking-wider">Rekomendasi</span>
                        </div>

                        <label id="method-qris" onclick="highlightMethod('qris')" class="flex items-center justify-between gap-3 p-4 bg-[#0F0F11] border-2 border-brand-primary rounded-2xl cursor-pointer transition">
                            <div class="flex items-center gap-3 sm:gap-4 min-w-0">
                                <div class="flex items-center justify-center w-10 h-10 text-[10px] font-extrabold text-black bg-white shadow select-none rounded-xl flex-shrink-0">QRIS</div>
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-white">QRIS (GoPay, OVO, Dana, LinkAja)</p>
                                    <p class="text-[10px] text-brand-muted mt-0.5">Dukung seluruh aplikasi bank &amp; e-wallet Indonesia</p>
                                </div>
                            </div>
                            <input type="radio" id="radio-qris" name="payment_method" value="qris" checked class="text-brand-primary focus:ring-0 bg-[#0F0F11] border-gray-700 flex-shrink-0">
                        </label>
                    </div>

                    <!-- Virtual Account -->
                    <div class="bg-[#16161a] border border-gray-900 rounded-3xl p-5 sm:p-8 space-y-4">
                        <div class="space-y-1">
                            <h2 class="text-base sm:text-lg font-extrabold tracking-tight">Virtual Account / Transfer Bank</h2>
                            <p class="text-xs text-brand-muted">Salin nomor VA dan bayar via mobile banking atau ATM terdekat.</p>
                        </div>

                        <div class="space-y-3">
                            <label id="method-bca" onclick="highlightMethod('bca')" class="flex items-center justify-between gap-3 p-4 bg-[#0F0F11] border border-gray-800 hover:border-brand-primary/50 rounded-2xl cursor-pointer transition">
                                <div class="flex items-center gap-3 sm:gap-4">
                                    <div class="w-10 h-10 bg-[#16161a] rounded-xl border border-gray-800 flex items-center justify-center text-white font-bold text-[10px] flex-shrink-0">BCA</div>
                                    <div>
                                        <p class="text-xs font-bold text-white">BCA Virtual Account</p>
                                        <p class="text-[10px] font-mono text-gray-500 mt-0.5"><?= e($vaBca) ?></p>
                                    </div>
                                </div>
                                <input type="radio" id="radio-bca" name="payment_method" value="bca" class="text-brand-primary focus:ring-0 bg-[#0F0F11] border-gray-700 flex-shrink-0">
                            </label>

                            <label id="method-mandiri" onclick="highlightMethod('mandiri')" class="flex items-center justify-between gap-3 p-4 bg-[#0F0F11] border border-gray-800 hover:border-brand-primary/50 rounded-2xl cursor-pointer transition">
                                <div class="flex items-center gap-3 sm:gap-4">
                                    <div class="w-10 h-10 bg-[#16161a] rounded-xl border border-gray-800 flex items-center justify-center text-white font-bold text-[10px] flex-shrink-0">LIVIN</div>
                                    <div>
                                        <p class="text-xs font-bold text-white">Mandiri Virtual Account</p>
                                        <p class="text-[10px] font-mono text-gray-500 mt-0.5"><?= e($vaMandiri) ?></p>
                                    </div>
                                </div>
                                <input type="radio" id="radio-mandiri" name="payment_method" value="mandiri" class="text-brand-primary focus:ring-0 bg-[#0F0F11] border-gray-700 flex-shrink-0">
                            </label>
                        </div>
                    </div>

                    <!-- INFO EVENT -->
                    <div class="bg-[#16161a] border border-gray-900 rounded-2xl p-5 flex flex-col sm:flex-row gap-4 items-start sm:items-center">
                        <img src="<?= e($detailPesanan['poster'] ?: 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?q=80&w=400&auto=format&fit=crop') ?>"
                             alt="<?= e($detailPesanan['nama_konser']) ?>"
                             class="w-full sm:w-28 h-32 sm:h-20 object-cover rounded-xl border border-gray-800 flex-shrink-0">
                        <div class="space-y-1 min-w-0">
                            <span class="inline-block bg-brand-primary/10 text-brand-primary border border-brand-primary/25 text-[9px] px-2.5 py-0.5 rounded font-bold uppercase tracking-wider">
                                <?= e($detailPesanan['nama_jenis']) ?>
                            </span>
                            <h3 class="text-sm font-bold text-white truncate"><?= e($detailPesanan['nama_konser']) ?></h3>
                            <p class="text-[11px] text-brand-muted">
                                <?= e(formatTanggalIndo($detailPesanan['tanggal'])) ?> &bull;
                                <?= e($detailPesanan['lokasi_konser'] ?: ($detailPesanan['lokasi_tiket'] ?: 'TBA')) ?>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- KANAN: TOTAL INVOICE -->
                <div class="space-y-6">
                    <div class="bg-[#16161a] border border-gray-900 rounded-3xl p-5 sm:p-6 space-y-5 sm:space-y-6 lg:sticky lg:top-24 shadow-2xl">
                        <h3 class="pb-3 text-xs font-bold tracking-wider text-white uppercase border-b border-gray-900">Total Invoice</h3>

                        <!-- Timer -->
                        <div class="bg-[#0F0F11] border border-brand-primary/10 p-3.5 rounded-xl text-center space-y-1">
                            <p class="text-[10px] text-brand-muted uppercase tracking-wider font-semibold">Selesaikan Pembayaran Dalam</p>
                            <p id="countdown" class="font-mono text-lg font-black tracking-widest text-brand-primary">--:--</p>
                        </div>

                        <!-- Rincian -->
                        <div class="space-y-3 text-xs text-gray-300">
                            <div class="flex justify-between gap-2">
                                <span>Kode Transaksi</span>
                                <span class="font-mono font-medium tracking-wider text-white text-right break-all"><?= e($transaksiId) ?></span>
                            </div>
                            <div class="flex justify-between gap-2">
                                <span>Subtotal Tiket (<?= $jumlahTiket ?>x)</span>
                                <span class="font-medium text-white"><?= e($rupiah($subtotal)) ?></span>
                            </div>
                            <div class="flex justify-between gap-2">
                                <span>Biaya Layanan Web</span>
                                <span class="font-medium text-white"><?= e($rupiah($biayaLayanan)) ?></span>
                            </div>
                            <div class="flex items-center justify-between pt-4 text-xs font-extrabold text-white border-t border-gray-900">
                                <span>Total Bayar</span>
                                <span class="text-lg font-extrabold tracking-tight text-brand-primary"><?= e($rupiah($totalBayar)) ?></span>
                            </div>
                        </div>

                        <button type="button" id="payBtn" onclick="startPaymentWait()" class="block w-full py-4 text-xs font-bold tracking-widest text-center text-white uppercase transition shadow-lg bg-brand-primary hover:bg-opacity-95 rounded-xl shadow-brand-primary/20 disabled:opacity-50 disabled:cursor-not-allowed">
                            Konfirmasi &amp; Bayar Sekarang &rarr;
                        </button>

                        <p class="text-[10px] text-center text-gray-500 leading-relaxed">
                            Anda akan diarahkan ke halaman tunggu verifikasi pembayaran.
                        </p>
                    </div>
                </div>

            </div>
        <?php endif; ?>

    </main>

    <!-- FOOTER -->
    <footer class="border-t border-gray-900 bg-[#0F0F11] py-6 sm:py-8 text-center text-[10px] sm:text-xs text-brand-muted">
        <p>&copy; <?= date('Y') ?> KANVASSUARA Platform. Hak Cipta Dilindungi.</p>
    </footer>

    <!-- ===================================================== -->
    <!-- MODAL KONFIRMASI YAKIN KELUAR DARI PEMBAYARAN         -->
    <!-- ===================================================== -->
    <div id="exitModal" onclick="if(event.target===this) closeExitModal()"
         class="fixed inset-0 z-[120] items-center justify-center hidden p-4 bg-black/80 backdrop-blur-md">
        <div class="bg-[#16161a] border border-white/10 rounded-3xl w-full max-w-sm relative shadow-2xl shadow-red-900/30 overflow-hidden">
            <div class="p-6 sm:p-7 text-center space-y-5">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-amber-500/10 border border-amber-500/30 flex items-center justify-center">
                    <svg class="w-7 h-7 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                </div>
                <div class="space-y-2">
                    <h3 class="text-lg font-extrabold tracking-tight">Yakin Ingin Keluar?</h3>
                    <p class="text-xs text-brand-muted leading-relaxed">
                        Pesanan ini masih menunggu pembayaran. Jika Anda keluar sekarang, kode pembayaran akan dibatalkan dan Anda harus memesan ulang dari awal.
                    </p>
                </div>
                <div class="flex gap-3 pt-1">
                    <button type="button" onclick="closeExitModal()" class="flex-1 bg-white/5 hover:bg-white/10 border border-white/10 text-white text-xs font-bold py-3.5 rounded-xl transition">
                        Tetap di Sini
                    </button>
                    <button type="button" onclick="leaveAndCancel()" class="flex-1 bg-gradient-to-r from-red-600 to-red-800 hover:from-red-500 hover:to-red-700 text-white text-xs font-extrabold py-3.5 rounded-xl transition shadow-lg shadow-red-900/30">
                        Ya, Keluar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- INTERACTIVE JAVASCRIPT -->
    <script>
        const CSRF_TOKEN   = <?= json_encode(csrf()) ?>;
        const PESANAN_ID   = <?= (int) $pesanan['id'] ?>;
        const IS_WAITING   = <?= $isWaiting ? 'true' : 'false' ?>;
        const IS_EXPIRED   = <?= $isExpired ? 'true' : 'false' ?>;
        const EXIT_REDIRECT = <?= json_encode($exitRedirect) ?>;
        let time = <?= (int) $sisaDetik ?>;
        let leavingIntentionally = false;
        let pollTimer = null;
        let countdownTimer = null;
        let actionInProgress = false;

        const countdownEl = document.getElementById('countdown');

        // =========================================================
        // 1. COUNTDOWN TIMER
        // =========================================================
        function renderCountdown() {
            if (!countdownEl) return;
            if (time <= 0) {
                countdownEl.textContent = "EXPIRED";
                return;
            }
            let minutes = Math.floor(time / 60);
            let seconds = time % 60;
            seconds = seconds < 10 ? '0' + seconds : seconds;
            minutes = minutes < 10 ? '0' + minutes : minutes;
            countdownEl.textContent = `${minutes}:${seconds}`;
        }

        if (!IS_EXPIRED) {
            renderCountdown();
            countdownTimer = setInterval(function () {
                if (time > 0) {
                    time--;
                    renderCountdown();
                } else {
                    clearInterval(countdownTimer);
                    renderCountdown();
                    handleLocalExpired();
                }
            }, 1000);
        }

        function handleLocalExpired() {
            if (actionInProgress || leavingIntentionally) return;
            actionInProgress = true;

            if (IS_WAITING) {
                sendAction('expire_payment', {}).then(() => {
                    leavingIntentionally = true;
                    Swal.fire({
                        title: 'Waktu Habis (EXPIRED)',
                        text: 'Batas waktu pembayaran 15 menit telah berakhir. Silakan buat pesanan baru.',
                        icon: 'error',
                        iconColor: '#ef4444',
                        confirmButtonText: 'Pesan Ulang Tiket',
                        background: 'rgba(22, 22, 26, 0.85)',
                        color: '#ffffff',
                        customClass: {
                            popup: 'swal2-popup-custom',
                            title: 'swal2-title-custom',
                            htmlContainer: 'swal2-html-custom',
                            confirmButton: 'swal2-confirm-custom bg-brand-primary text-white border-0'
                        },
                        buttonsStyling: false
                    }).then(() => {
                        window.location.href = EXIT_REDIRECT;
                    });
                });
            } else {
                Swal.fire({
                    title: 'Waktu Habis (EXPIRED)',
                    text: 'Waktu pembayaran Anda sudah habis.',
                    icon: 'error',
                    confirmButtonText: 'OK',
                    background: 'rgba(22, 22, 26, 0.85)',
                    color: '#ffffff'
                }).then(() => {
                    window.location.reload();
                });
            }
        }

        // =========================================================
        // 2. HELPER FETCH POST ACTION
        // =========================================================
        function sendAction(action, extra = {}) {
            const fd = new FormData();
            fd.append('action', action);
            fd.append('csrf', CSRF_TOKEN);
            fd.append('pesanan_id', PESANAN_ID);
            Object.keys(extra).forEach(k => fd.append(k, extra[k]));

            return fetch('./pembayaran.php', {
                method: 'POST',
                body: fd
            }).then(r => r.json());
        }

        // =========================================================
        // 3. PILIH METODE PEMBAYARAN
        // =========================================================
        function highlightMethod(selected) {
            const listMethods = ['qris', 'bca', 'mandiri'];
            listMethods.forEach(method => {
                const element = document.getElementById(`method-${method}`);
                const radio = document.getElementById(`radio-${method}`);
                if (!element || !radio) return;

                if (method === selected) {
                    element.classList.add('border-brand-primary', 'border-2');
                    element.classList.remove('border-gray-800');
                    radio.checked = true;
                } else {
                    element.classList.remove('border-brand-primary', 'border-2');
                    element.classList.add('border-gray-800');
                    radio.checked = false;
                }
            });
        }

        // =========================================================
        // 4. MULAI PEMBAYARAN -> MASUK HALAMAN TUNGGU VERIFIKASI
        // =========================================================
        function startPaymentWait() {
            if (IS_EXPIRED || actionInProgress) return;
            const selectedRadio = document.querySelector('input[name="payment_method"]:checked');
            const metode = selectedRadio ? selectedRadio.value : 'qris';
            const btn = document.getElementById('payBtn');

            actionInProgress = true;
            btn.disabled = true;
            btn.textContent = 'Mengarahkan ke Gateway...';

            sendAction('start_wait', { metode })
                .then(data => {
                    if (!data.success) {
                        actionInProgress = false;
                        btn.disabled = false;
                        btn.textContent = 'Konfirmasi & Bayar Sekarang →';
                        Swal.fire({
                            title: 'Tidak Dapat Melanjutkan',
                            text: data.message || 'Terjadi kesalahan.',
                            icon: 'error',
                            background: 'rgba(22, 22, 26, 0.85)',
                            color: '#ffffff'
                        });
                        return;
                    }
                    leavingIntentionally = true;
                    window.location.href = data.redirect;
                })
                .catch(() => {
                    actionInProgress = false;
                    btn.disabled = false;
                    btn.textContent = 'Konfirmasi & Bayar Sekarang →';
                    alert('Kesalahan jaringan.');
                });
        }

        // =========================================================
        // 5. POLLING STATUS (HALAMAN TUNGGU)
        // =========================================================
        function checkStatusNow(silent = false) {
            return sendAction('check_status', {}).then(data => {
                if (!data) return;

                if (data.status === 'paid') {
                    stopPolling();
                    leavingIntentionally = true;
                    showPaidSuccess(data.redirect);
                    return;
                }

                if (data.status === 'expired' || data.status === 'failed') {
                    stopPolling();
                    leavingIntentionally = true;
                    Swal.fire({
                        title: data.status === 'expired' ? 'Pembayaran Kedaluwarsa' : 'Pembayaran Gagal',
                        text: data.status === 'expired'
                            ? 'Waktu pembayaran telah habis.'
                            : 'Pembayaran ditolak atau dibatalkan oleh gateway.',
                        icon: 'error',
                        background: 'rgba(22, 22, 26, 0.85)',
                        color: '#ffffff',
                        confirmButtonText: 'Kembali ke Event'
                    }).then(() => {
                        window.location.href = EXIT_REDIRECT;
                    });
                    return;
                }

                if (data.status === 'pending' && typeof data.sisa === 'number') {
                    time = data.sisa;
                    renderCountdown();
                }
                if (!silent) {
                    // Opsional feedback kecil saat user klik Cek Status manual
                }
            }).catch(() => {});
        }

        function stopPolling() {
            if (pollTimer) {
                clearInterval(pollTimer);
                pollTimer = null;
            }
        }

        if (IS_WAITING && !IS_EXPIRED) {
            // Polling tiap 3 detik
            pollTimer = setInterval(() => {
                if (!leavingIntentionally && !actionInProgress) {
                    checkStatusNow(true);
                }
            }, 3000);
        }

        // =========================================================
        // 6. SIMULASI WEBHOOK PAYMENT GATEWAY
        // =========================================================
        function simulatePaid() {
            if (actionInProgress) return;
            const btn = document.getElementById('btnSimPaid');
            const btnFail = document.getElementById('btnSimFail');
            actionInProgress = true;
            if (btn) { btn.disabled = true; btn.textContent = 'Memverifikasi Webhook...'; }
            if (btnFail) btnFail.disabled = true;

            sendAction('simulate_paid', { metode: <?= json_encode(strtolower($metodeAktif)) ?> })
                .then(data => {
                    if (!data.success) {
                        actionInProgress = false;
                        if (btn) { btn.disabled = false; btn.textContent = 'Simulasikan Bayar Berhasil'; }
                        if (btnFail) btnFail.disabled = false;
                        Swal.fire({
                            title: 'Gagal Memverifikasi',
                            text: data.message || 'Terjadi kesalahan.',
                            icon: 'error',
                            background: 'rgba(22, 22, 26, 0.85)',
                            color: '#ffffff'
                        });
                        return;
                    }
                    stopPolling();
                    leavingIntentionally = true;
                    showPaidSuccess(data.redirect);
                })
                .catch(() => {
                    actionInProgress = false;
                    if (btn) { btn.disabled = false; btn.textContent = 'Simulasikan Bayar Berhasil'; }
                    if (btnFail) btnFail.disabled = false;
                    alert('Kesalahan jaringan.');
                });
        }

        function simulateFail() {
            if (actionInProgress) return;
            actionInProgress = true;

            sendAction('fail_payment', {})
                .then(() => {
                    stopPolling();
                    leavingIntentionally = true;
                    Swal.fire({
                        title: 'Pembayaran Ditolak',
                        text: 'Gateway mensimulasikan pembayaran gagal. Silakan pesan ulang jika ingin mencoba lagi.',
                        icon: 'error',
                        background: 'rgba(22, 22, 26, 0.85)',
                        color: '#ffffff',
                        confirmButtonText: 'Kembali ke Event'
                    }).then(() => {
                        window.location.href = EXIT_REDIRECT;
                    });
                })
                .catch(() => {
                    actionInProgress = false;
                });
        }

        function showPaidSuccess(redirectUrl) {
            Swal.fire({
                title: 'Pembayaran Berhasil!',
                text: 'E-Ticket Anda sukses diterbitkan dan siap digunakan untuk masuk ke lokasi acara.',
                icon: 'success',
                iconColor: '#10b981',
                showConfirmButton: true,
                confirmButtonText: 'Buka E-Ticket Saya →',
                background: 'rgba(22, 22, 26, 0.85)',
                color: '#ffffff',
                backdrop: 'rgba(15, 15, 17, 0.8) blur(12px)',
                customClass: {
                    popup: 'swal2-popup-custom',
                    title: 'swal2-title-custom',
                    htmlContainer: 'swal2-html-custom',
                    confirmButton: 'swal2-confirm-custom bg-brand-primary text-white border-0'
                },
                buttonsStyling: false,
                allowOutsideClick: false
            }).then((result) => {
                window.location.href = redirectUrl || './tiket.php';
            });
        }

        // =========================================================
        // 7. COPY KODE VA / QRIS
        // =========================================================
        function copyCode(text, btn) {
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(() => {
                    const old = btn.textContent;
                    btn.textContent = 'Tersalin';
                    setTimeout(() => btn.textContent = old, 1800);
                });
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
                const old = btn.textContent;
                btn.textContent = 'Tersalin';
                setTimeout(() => btn.textContent = old, 1800);
            }
        }

        // =========================================================
        // 8. POP-UP KONFIRMASI YAKIN KELUAR
        // =========================================================
        function confirmExit(e) {
            if (e) e.preventDefault();
            if (IS_EXPIRED || leavingIntentionally) {
                window.location.href = EXIT_REDIRECT;
                return;
            }
            const m = document.getElementById('exitModal');
            m.classList.remove('hidden');
            m.classList.add('flex');
        }

        function closeExitModal() {
            const m = document.getElementById('exitModal');
            m.classList.add('hidden');
            m.classList.remove('flex');
        }

        function leaveAndCancel() {
            leavingIntentionally = true;
            closeExitModal();
            stopPolling();

            // Batalkan pesanan di server lalu pindah halaman
            sendAction('cancel_payment', {}).finally(() => {
                window.location.href = EXIT_REDIRECT;
            });
        }

        // Intersep tombol Back browser + tutup tab
        if (!IS_EXPIRED) {
            history.pushState({ payGuard: true }, '', location.href);
            window.addEventListener('popstate', function () {
                if (!leavingIntentionally) {
                    confirmExit();
                    history.pushState({ payGuard: true }, '', location.href);
                }
            });

            window.addEventListener('beforeunload', function (e) {
                if (!leavingIntentionally && !IS_EXPIRED) {
                    e.preventDefault();
                    e.returnValue = '';
                    return '';
                }
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeExitModal();
        });
    </script>
</body>
</html>