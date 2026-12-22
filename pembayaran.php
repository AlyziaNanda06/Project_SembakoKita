<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name("SEMBAKOKITA_USER");
    session_start();
}

require_once __DIR__ . "/koneksi.php";

// Pastikan pelanggan sudah login
if (empty($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// CSRF token   
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Helper
function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function rupiah($value) {
    return "Rp " . number_format((float)$value, 0, ",", ".");
}

$userId = (int)$_SESSION['user_id'];
$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$orderId || $orderId < 1) {
    exit("Pesanan tidak valid.");
}

// Ambil pesanan milik pelanggan
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, invoice_number, grand_total, payment_status
     FROM orders
     WHERE id = ? AND user_id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "ii", $orderId, $userId);
mysqli_stmt_execute($stmt);

$order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$order) {
    exit("Pesanan tidak ditemukan.");
}

if ($order['payment_status'] === 'sudah_bayar') {
    exit("Pesanan ini sudah dibayar.");
}

// Ambil pembayaran sebelumnya
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, method, proof_image, status
     FROM payments
     WHERE order_id = ?
     ORDER BY id DESC
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $orderId);
mysqli_stmt_execute($stmt);

$payment = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$error = "";
$success = "";

$banks = [
    "bca" => "BCA",
    "bri" => "BRI",
    "bni" => "BNI",
    "btn" => "BTN",
    "mandiri" => "Mandiri",
    "bsi" => "BSI",
    "seabank" => "SeaBank"
];

$selectedMethod = "";
$selectedBank = "";

if ($payment) {
    if (strpos($payment['method'], 'bank_') === 0) {
        $selectedMethod = "transfer_bank";
        $selectedBank = substr($payment['method'], 5);
    } elseif ($payment['method'] === 'cod') {
        $selectedMethod = "cod";
    }
}

// Proses penyimpanan metode pembayaran
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $method = $_POST['method'] ?? '';
    $bank = $_POST['bank'] ?? '';

    $selectedMethod = $method;
    $selectedBank = $bank;

    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            $csrf
        )
    ) {
        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";

    } elseif (
        $payment &&
        $payment['status'] === 'success'
    ) {
        $error = "Pembayaran sudah diverifikasi oleh admin.";

    } elseif (
        !in_array($method, ['transfer_bank', 'cod'], true)
    ) {
        $error = "Pilih metode pembayaran terlebih dahulu.";

    } else {
        $savedFile = "";

        if ($method === 'transfer_bank') {

            if (!isset($banks[$bank])) {
                $error = "Pilih bank yang tersedia.";

            } elseif (
                !isset($_FILES['proof_image']) ||
                $_FILES['proof_image']['error'] !== UPLOAD_ERR_OK
            ) {
                $error = "Unggah bukti pembayaran terlebih dahulu.";

            } else {
                $file = $_FILES['proof_image'];

                if ($file['size'] > 3 * 1024 * 1024) {
                    $error = "Ukuran file maksimal 3 MB.";

                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($file['tmp_name']);

                    $allowedTypes = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp'
                    ];

                    if (!isset($allowedTypes[$mime])) {
                        $error = "Format file harus JPG, PNG, atau WEBP.";

                    } else {
                        $uploadDir = __DIR__ . "/uploads/bukti-pembayaran/";

                        if (
                            !is_dir($uploadDir) &&
                            !mkdir($uploadDir, 0755, true)
                        ) {
                            $error = "Folder upload gagal dibuat.";

                        } else {
                            $fileName = bin2hex(random_bytes(16))
                                . "." . $allowedTypes[$mime];

                            $targetPath = $uploadDir . $fileName;

                            if (
                                move_uploaded_file(
                                    $file['tmp_name'],
                                    $targetPath
                                )
                            ) {
                                $savedFile =
                                    "uploads/bukti-pembayaran/" . $fileName;

                            } else {
                                $error = "Bukti pembayaran gagal diunggah.";
                            }
                        }
                    }
                }
            }
        }

        // Simpan data pembayaran
        if ($error === '') {
            $paymentMethod = ($method === 'cod')
                ? 'cod'
                : 'bank_' . $bank;

            $proofImage = ($method === 'cod') ? '' : $savedFile;
            $amount = (float)$order['grand_total'];

            $oldFileAfterSave = '';

            mysqli_begin_transaction($conn);

            try {
                // Kunci pesanan dan periksa status terbaru
                $stmtLockOrder = mysqli_prepare(
                    $conn,
                    "SELECT payment_status
                     FROM orders
                     WHERE id = ? AND user_id = ?
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param(
                    $stmtLockOrder,
                    "ii",
                    $orderId,
                    $userId
                );

                mysqli_stmt_execute($stmtLockOrder);

                $lockedOrder = mysqli_fetch_assoc(
                    mysqli_stmt_get_result($stmtLockOrder)
                );

                mysqli_stmt_close($stmtLockOrder);

                if (!$lockedOrder) {
                    throw new Exception("Pesanan tidak ditemukan.");
                }

                if ($lockedOrder['payment_status'] === 'sudah_bayar') {
                    throw new Exception(
                        "Pesanan sudah dibayar dan tidak dapat diubah."
                    );
                }

                // Kunci pembayaran terbaru
                $stmtLockPayment = mysqli_prepare(
                    $conn,
                    "SELECT id, status, proof_image
                     FROM payments
                     WHERE order_id = ?
                     ORDER BY id DESC
                     LIMIT 1
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param(
                    $stmtLockPayment,
                    "i",
                    $orderId
                );

                mysqli_stmt_execute($stmtLockPayment);

                $lockedPayment = mysqli_fetch_assoc(
                    mysqli_stmt_get_result($stmtLockPayment)
                );

                mysqli_stmt_close($stmtLockPayment);

                if (
                    $lockedPayment &&
                    $lockedPayment['status'] === 'success'
                ) {
                    throw new Exception(
                        "Pembayaran sudah diverifikasi oleh admin."
                    );
                }

                if ($lockedPayment) {
                    if ($lockedPayment['status'] !== 'pending') {
                        throw new Exception(
                            "Status pembayaran tidak dapat diubah."
                        );
                    }

                    $paymentId = (int)$lockedPayment['id'];

                    $oldFileAfterSave =
                        $lockedPayment['proof_image'] ?? '';

                    $stmtSave = mysqli_prepare(
                        $conn,
                        "UPDATE payments
                         SET method = ?,
                             amount = ?,
                             proof_image = ?,
                             status = 'pending',
                             paid_at = NULL
                         WHERE id = ?
                           AND order_id = ?
                           AND status = 'pending'"
                    );

                    mysqli_stmt_bind_param(
                        $stmtSave,
                        "sdsii",
                        $paymentMethod,
                        $amount,
                        $proofImage,
                        $paymentId,
                        $orderId
                    );

                    if (
                        !mysqli_stmt_execute($stmtSave) ||
                        mysqli_stmt_affected_rows($stmtSave) !== 1
                    ) {
                        throw new Exception(
                            "Data pembayaran gagal diperbarui."
                        );
                    }

                    mysqli_stmt_close($stmtSave);

                } else {
                    $stmtSave = mysqli_prepare(
                        $conn,
                        "INSERT INTO payments
                         (order_id, method, amount, proof_image, status)
                         VALUES (?, ?, ?, ?, 'pending')"
                    );

                    mysqli_stmt_bind_param(
                        $stmtSave,
                        "isds",
                        $orderId,
                        $paymentMethod,
                        $amount,
                        $proofImage
                    );

                    if (!mysqli_stmt_execute($stmtSave)) {
                        throw new Exception(
                            "Data pembayaran gagal disimpan."
                        );
                    }

                    mysqli_stmt_close($stmtSave);
                }

                mysqli_commit($conn);

                // Hapus bukti lama setelah transaksi berhasil
                if (
                    $oldFileAfterSave !== '' &&
                    $oldFileAfterSave !== $proofImage &&
                    strpos(
                        $oldFileAfterSave,
                        'uploads/bukti-pembayaran/'
                    ) === 0
                ) {
                    $oldPath = __DIR__ . "/" . $oldFileAfterSave;

                    if (is_file($oldPath)) {
                        unlink($oldPath);
                    }
                }

                $success = ($method === 'cod')
                    ? "Metode COD berhasil dipilih. Pembayaran dilakukan saat pesanan diterima."
                    : "Bukti pembayaran berhasil dikirim. Menunggu verifikasi admin.";

            } catch (Throwable $ex) {
                mysqli_rollback($conn);

                // Hapus file baru jika penyimpanan gagal
                if ($savedFile !== '') {
                    $newPath = __DIR__ . "/" . $savedFile;

                    if (is_file($newPath)) {
                        unlink($newPath);
                    }
                }

                $error = $ex->getMessage();
            }

            // Muat ulang data pembayaran
            if ($error === '') {
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id, method, proof_image, status
                     FROM payments
                     WHERE order_id = ?
                     ORDER BY id DESC
                     LIMIT 1"
                );

                mysqli_stmt_bind_param($stmt, "i", $orderId);
                mysqli_stmt_execute($stmt);

                $payment = mysqli_fetch_assoc(
                    mysqli_stmt_get_result($stmt)
                );

                mysqli_stmt_close($stmt);

                $selectedMethod = $method;
                $selectedBank = $bank;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pembayaran - Sembako-Kita</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f7f9f9;
            color: #333;
        }

        header {
            background: #359FA0;
            color: white;
            padding: 18px 7%;
            font-size: 22px;
            font-weight: bold;
        }

        .container {
            width: 90%;
            max-width: 750px;
            margin: 35px auto;
        }

        .card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.06);
            margin-bottom: 20px;
        }

        h2, h3 {
            color: #187D79;
            margin-top: 0;
        }

        .order-info {
            line-height: 1.9;
        }

        .method-option {
            display: block;
            border: 1px solid #ddd;
            border-radius: 9px;
            padding: 16px;
            margin: 12px 0;
            cursor: pointer;
        }

        .method-option:has(input:checked) {
            border-color: #359FA0;
            background: #f0fbfa;
        }

        .method-option input {
            margin-right: 9px;
        }

        .bank-list {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin: 15px 0;
        }

        .bank-option {
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 13px;
            cursor: pointer;
        }

        .bank-option:has(input:checked) {
            border-color: #359FA0;
            background: #f0fbfa;
        }

        .bank-option input {
            margin-right: 6px;
        }

        .section {
            display: none;
            margin-top: 18px;
        }

        .section.active {
            display: block;
        }

        .info {
            background: #fff0c5;
            padding: 14px;
            border-radius: 8px;
            line-height: 1.6;
            margin-top: 15px;
        }

        .upload-label {
            display: block;
            margin: 18px 0 8px;
            font-weight: bold;
        }

        input[type="file"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
        }

        .hint {
            color: #666;
            font-size: 13px;
            line-height: 1.6;
        }

        .btn {
            width: 100%;
            border: none;
            border-radius: 8px;
            padding: 14px;
            background: #359FA0;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 18px;
        }

        .btn:hover {
            background: #187D79;
        }

        .message {
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .error {
            background: #ffe5e5;
            color: #a40000;
        }

        .success {
            background: #e2f5e9;
            color: #176b39;
        }

        .status {
            font-weight: bold;
            color: #b7791f;
        }

        .proof {
            max-width: 220px;
            display: block;
            margin-top: 12px;
            border-radius: 8px;
        }

        .back {
            display: inline-block;
            color: #359FA0;
            text-decoration: none;
            margin-top: 15px;
        }

        @media(max-width: 550px) {
            .bank-list {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<header>Sembako-Kita</header>

<div class="container">

    <h2>Pembayaran</h2>

    <?php if ($error): ?>
        <div class="message error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="message success">
            <?= e($success) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <h3>Detail Pesanan</h3>

        <div class="order-info">
            <div>
                Nomor Invoice:
                <strong><?= e($order['invoice_number']) ?></strong>
            </div>

            <div>
                Total Pembayaran:
                <strong><?= rupiah($order['grand_total']) ?></strong>
            </div>

            <div>
                Status Pembayaran:
                <strong class="status">
                    <?= e($payment['status'] ?? 'Belum dibayar') ?>
                </strong>
            </div>
        </div>
    </div>

    <div class="card">
        <h3>Metode Pembayaran</h3>

        <form method="POST" enctype="multipart/form-data">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <label class="method-option">
                <input
                    type="radio"
                    name="method"
                    value="transfer_bank"
                    <?= $selectedMethod === 'transfer_bank' ? 'checked' : '' ?>
                    required
                >

                <strong>Transfer Bank</strong>
            </label>

            <div id="bankSection" class="section">

                <p>Pilih bank tujuan transfer:</p>

                <div class="bank-list">
                    <?php foreach ($banks as $key => $name): ?>
                        <label class="bank-option">

                            <input
                                type="radio"
                                name="bank"
                                value="<?= e($key) ?>"
                                <?= $selectedBank === $key ? 'checked' : '' ?>
                            >

                            <?= e($name) ?>

                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="info">
                    <strong>Informasi Rekening</strong>

                    <p>
                        Informasi rekening tujuan belum tersedia.
                        Silakan hubungi pengelola toko untuk mendapatkan
                        informasi rekening sebelum melakukan transfer.
                    </p>
                </div>

                <label class="upload-label" for="proof_image">
                    Unggah Bukti Pembayaran
                </label>

                <input
                    type="file"
                    id="proof_image"
                    name="proof_image"
                    accept=".jpg,.jpeg,.png,.webp"
                >

                <p class="hint">
                    Format JPG, PNG, atau WEBP. Maksimal 3 MB.
                </p>

            </div>

            <label class="method-option">

                <input
                    type="radio"
                    name="method"
                    value="cod"
                    <?= $selectedMethod === 'cod' ? 'checked' : '' ?>
                >

                <strong>COD (Bayar di Tempat)</strong>

                <p class="hint">
                    Pembayaran dilakukan ketika pesanan diterima.
                </p>

            </label>

            <button type="submit" class="btn">
                Konfirmasi Metode Pembayaran
            </button>

        </form>

        <?php if ($payment && !empty($payment['proof_image'])): ?>

            <hr>

            <h3>Bukti Pembayaran</h3>

            <p>
                Status:
                <strong class="status">
                    <?= e($payment['status']) ?>
                </strong>
            </p>

            <img
                class="proof"
                src="<?= e($payment['proof_image']) ?>"
                alt="Bukti pembayaran"
            >

        <?php endif; ?>

    </div>

    <a href="riwayat-pesanan.php" class="back">
        ← Lihat Riwayat Pesanan
    </a>

</div>

<script>
const methodInputs = document.querySelectorAll('input[name="method"]');
const bankSection = document.getElementById('bankSection');
const bankInputs = document.querySelectorAll('input[name="bank"]');
const proofInput = document.getElementById('proof_image');

function updatePaymentForm() {
    const selected = document.querySelector(
        'input[name="method"]:checked'
    );

    const isTransfer = selected && selected.value === 'transfer_bank';

    bankSection.classList.toggle('active', isTransfer);

    bankInputs.forEach(input => {
        input.required = isTransfer;
    });

    proofInput.required = isTransfer;
    proofInput.disabled = !isTransfer;
}

methodInputs.forEach(input => {
    input.addEventListener('change', updatePaymentForm);
});

updatePaymentForm();
</script>

</body>
</html>
