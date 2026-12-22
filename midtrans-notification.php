
<?php

header('Content-Type: application/json');

require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/midtrans-config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function responseMidtrans($code, $message)
{
    http_response_code($code);
    echo json_encode(['message' => $message]);
    exit;
}

try {
    // Membaca notifikasi dari Midtrans
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (!is_array($data)) {
        responseMidtrans(400, 'Invalid notification');
    }

    $orderId = $data['order_id'] ?? '';
    $statusCode = $data['status_code'] ?? '';
    $grossAmount = $data['gross_amount'] ?? '';
    $signature = $data['signature_key'] ?? '';

    if (
        $orderId === '' ||
        $statusCode === '' ||
        $grossAmount === '' ||
        $signature === ''
    ) {
        responseMidtrans(400, 'Incomplete notification');
    }

    // Verifikasi signature Midtrans
    $expectedSignature = hash(
        'sha512',
        $orderId .
        $statusCode .
        $grossAmount .
        \Midtrans\Config::$serverKey
    );

    if (!hash_equals($expectedSignature, $signature)) {
        responseMidtrans(403, 'Invalid signature');
    }

    // Cari pesanan
    $stmt = mysqli_prepare($conn, "
        SELECT
            o.id,
            o.grand_total,
            p.id AS payment_id,
            p.status AS payment_status
        FROM orders o
        INNER JOIN payments p ON p.order_id = o.id
        WHERE o.invoice_number = ?
          AND LOWER(p.method) = 'midtrans'
        ORDER BY p.id DESC
        LIMIT 1
    ");

    mysqli_stmt_bind_param($stmt, "s", $orderId);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $order = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$order) {
        responseMidtrans(404, 'Order not found');
    }

    // Cocokkan nominal pembayaran
    if (abs((float)$grossAmount - (float)$order['grand_total']) > 0.01) {
        responseMidtrans(400, 'Payment amount mismatch');
    }

    $transactionStatus = $data['transaction_status'] ?? '';
    $fraudStatus = $data['fraud_status'] ?? '';

    if (
        $transactionStatus === 'settlement' ||
        (
            $transactionStatus === 'capture' &&
            $fraudStatus === 'accept'
        )
    ) {
        $newStatus = 'success';
    } elseif (
        in_array($transactionStatus, ['deny', 'expire', 'cancel'], true)
    ) {
        $newStatus = 'failed';
    } else {
        $newStatus = 'pending';
    }

    mysqli_begin_transaction($conn);

    // Kunci data pembayaran
    $stmt = mysqli_prepare($conn, "
        SELECT status
        FROM payments
        WHERE id = ?
        FOR UPDATE
    ");

    mysqli_stmt_bind_param($stmt, "i", $order['payment_id']);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $current = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$current) {
        throw new Exception('Payment not found');
    }

    // Jangan menurunkan status pembayaran yang sudah berhasil
    if ($current['status'] !== 'success') {

        $stmt = mysqli_prepare($conn, "
            UPDATE payments
            SET status = ?
            WHERE id = ?
        ");

        mysqli_stmt_bind_param(
            $stmt,
            "si",
            $newStatus,
            $order['payment_id']
        );

        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if ($newStatus === 'success') {
            $stmt = mysqli_prepare($conn, "
                UPDATE orders
                SET payment_status = 'sudah_bayar'
                WHERE id = ?
            ");

            mysqli_stmt_bind_param($stmt, "i", $order['id']);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    mysqli_commit($conn);

    responseMidtrans(200, 'Notification processed');

} catch (Throwable $e) {

    if (isset($conn) && $conn->ping()) {
        try {
            mysqli_rollback($conn);
        } catch (Throwable $ignored) {
        }
    }

    error_log('Midtrans Notification Error: ' . $e->getMessage());

    responseMidtrans(500, 'Internal server error');
}
