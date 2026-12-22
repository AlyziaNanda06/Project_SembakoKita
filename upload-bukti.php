<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name("SEMBAKOKITA_USER");
    session_start();
}

require_once __DIR__ . '/koneksi.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function kembali($pesan, $orderId) {
    $_SESSION['checkout_pesan'] = $pesan;
    header('Location: checkout-berhasil.php?id=' . (int)$orderId);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$orderId = (int)($_POST['order_id'] ?? 0);
$userId = (int)$_SESSION['user_id'];

if ($orderId <= 0) {
    header('Location: riwayat-pesanan.php');
    exit;
}

// Validasi token keamanan CSRF.
$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    kembali('Permintaan tidak valid. Silakan muat ulang halaman.', $orderId);
}

// Validasi file yang diunggah.
if (
    !isset($_FILES['bukti_transfer']) ||
    $_FILES['bukti_transfer']['error'] !== UPLOAD_ERR_OK
) {
    kembali('Silakan pilih foto bukti transfer terlebih dahulu.', $orderId);
}

$file = $_FILES['bukti_transfer'];

if ($file['size'] > 5 * 1024 * 1024) {
    kembali('Ukuran foto maksimal 5 MB.', $orderId);
}

// Periksa tipe file berdasarkan MIME.
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file['tmp_name']);

$jenisDiizinkan = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
];

if (!isset($jenisDiizinkan[$mime])) {
    kembali('Format bukti harus JPG, PNG, atau WEBP.', $orderId);
}

try {
    // Pastikan pesanan milik pelanggan dan menggunakan transfer bank.
    $stmt = $conn->prepare(
        "SELECT p.id, p.status, p.method, p.proof_image
         FROM payments p
         INNER JOIN orders o ON o.id = p.order_id
         WHERE p.order_id = ? AND o.user_id = ?
         ORDER BY p.id DESC
         LIMIT 1"
    );

    $stmt->bind_param('ii', $orderId, $userId);
    $stmt->execute();

    $payment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$payment) {
        kembali('Data pembayaran tidak ditemukan.', $orderId);
    }

    if (strpos($payment['method'], 'Transfer Bank - ') !== 0) {
        kembali('Pesanan ini bukan pembayaran transfer bank.', $orderId);
    }

    if (!in_array($payment['status'], ['pending', 'failed'], true)) {
        kembali('Pembayaran ini tidak dapat diunggah ulang.', $orderId);
    }

    // Folder penyimpanan bukti pembayaran.
    $folder = __DIR__ . '/uploads/bukti-pembayaran/';

    if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
        throw new Exception('Folder upload tidak dapat dibuat.');
    }

    // Buat nama file acak agar tidak bentrok.
    $namaFile = bin2hex(random_bytes(20)) . '.' . $jenisDiizinkan[$mime];
    $tujuan = $folder . $namaFile;

    if (!move_uploaded_file($file['tmp_name'], $tujuan)) {
        throw new Exception('File bukti transfer gagal disimpan.');
    }

    $lokasiFile = 'uploads/bukti-pembayaran/' . $namaFile;

    // Simpan lokasi bukti ke database.
    $stmt = $conn->prepare(
        "UPDATE payments
         SET proof_image = ?, status = 'pending'
         WHERE id = ?"
    );

    $stmt->bind_param('si', $lokasiFile, $payment['id']);
    $stmt->execute();
    $stmt->close();

    $_SESSION['checkout_pesan'] =
        'Bukti transfer berhasil diunggah. Silakan tunggu pemeriksaan admin.';

    header('Location: checkout-berhasil.php?id=' . $orderId);
    exit;

} catch (Throwable $e) {
    error_log('Upload bukti transfer gagal: ' . $e->getMessage());

    kembali(
        'Bukti transfer gagal diunggah. Silakan coba kembali.',
        $orderId
    );
}
