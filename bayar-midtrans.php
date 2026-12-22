
<?php
session_name("SEMBAKOKITA_USER");
session_start();

require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/midtrans-config.php';

// Pastikan pelanggan sudah login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];
$orderId = (int) ($_GET['id'] ?? 0);

if ($orderId <= 0) {
    die("ID pesanan tidak valid.");
}

// Ambil pesanan milik pelanggan yang sedang login
$stmt = mysqli_prepare($conn, "
    SELECT id, invoice_number, grand_total, payment_status,
           receiver_name, receiver_phone
    FROM orders
    WHERE id = ? AND user_id = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmt, "ii", $orderId, $userId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$order = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$order) {
    die("Pesanan tidak ditemukan.");
}

// Pastikan pesanan menggunakan Midtrans
$stmt = mysqli_prepare($conn, "
    SELECT id, method, status, redirect_url
    FROM payments
    WHERE order_id = ?
    ORDER BY id DESC
    LIMIT 1
");

mysqli_stmt_bind_param($stmt, "i", $orderId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$payment = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$payment || strtolower($payment['method']) !== 'midtrans') {
    die("Metode pembayaran bukan Midtrans.");
}

if ($order['payment_status'] === 'sudah_bayar' ||
    $payment['status'] === 'success') {
    die("Pesanan ini sudah dibayar.");
}

if ((float) $order['grand_total'] <= 0) {
    die("Total pembayaran tidak valid.");
}

// Gunakan URL pembayaran yang sudah dibuat jika tersedia
if (!empty($payment['redirect_url'])) {
    header("Location: " . $payment['redirect_url']);
    exit;
}

try {
    $params = [
    'transaction_details' => [
        'order_id' => $order['invoice_number'],
        'gross_amount' => (int) round($order['grand_total'])
    ],
    'customer_details' => [
        'first_name' => $order['receiver_name'],
        'phone' => $order['receiver_phone']
    ],
    'callbacks' => [
        'finish' => 'http://localhost/sembako-kita/checkout-berhasil.php?id=' . $orderId
    ]
];

    // Buat transaksi Snap
    $transaction = \Midtrans\Snap::createTransaction($params);

    $snapToken = $transaction->token;
    $redirectUrl = $transaction->redirect_url;

    if (empty($snapToken) || empty($redirectUrl)) {
        throw new Exception("Midtrans tidak mengembalikan URL pembayaran.");
    }

    // Simpan Snap Token dan URL pembayaran
    $stmt = mysqli_prepare($conn, "
        UPDATE payments
        SET snap_token = ?, redirect_url = ?
        WHERE id = ?
    ");

    mysqli_stmt_bind_param(
        $stmt,
        "ssi",
        $snapToken,
        $redirectUrl,
        $payment['id']
    );

    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    // Arahkan pelanggan ke halaman pembayaran Midtrans
    header("Location: " . $redirectUrl);
    exit;

} catch (Exception $e) {
    error_log("Midtrans Error: " . $e->getMessage());

    echo "Gagal membuat pembayaran Midtrans. ";
    echo "Silakan kembali ke halaman pesanan dan coba lagi.";
    echo '<br><a href="checkout-berhasil.php?id=' .
         (int) $orderId . '">Kembali ke Pesanan</a>';
}
