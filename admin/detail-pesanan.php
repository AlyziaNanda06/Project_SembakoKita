
<?php
session_start();
require_once "../koneksi.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

$pesanKonfirmasi = "";
$errorKonfirmasi = "";


$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    exit("ID pesanan tidak valid. <a href='pesanan.php'>Kembali</a>");
}

// Proses konfirmasi pembayaran oleh admin
if ($_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["aksi"] ?? "") === "konfirmasi_pembayaran") {

    $token = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["admin_csrf_token"]) ||
        !hash_equals($_SESSION["admin_csrf_token"], $token)
    ) {
        $errorKonfirmasi = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } else {
        mysqli_begin_transaction($conn);

        try {
            // Kunci pesanan dan pembayaran selama proses konfirmasi
            $stmtCek = mysqli_prepare(
    $conn,
    "SELECT
        o.payment_status,
        o.grand_total,
        p.amount,
        p.id AS payment_id,
        p.method,
        p.status AS payment_record_status,
        p.proof_image
     FROM orders o
     INNER JOIN payments p ON p.order_id = o.id
     WHERE o.id = ?
     ORDER BY p.id DESC
     LIMIT 1
     FOR UPDATE"
);
            mysqli_stmt_bind_param($stmtCek, "i", $id);
            mysqli_stmt_execute($stmtCek);

            $resultCek = mysqli_stmt_get_result($stmtCek);
            $dataCek = mysqli_fetch_assoc($resultCek);

            mysqli_stmt_close($stmtCek);

            if (!$dataCek) {
                throw new Exception("Data pembayaran tidak ditemukan.");
            }

            if ($dataCek["payment_status"] === "sudah_bayar" ||
                $dataCek["payment_record_status"] === "success") {
                throw new Exception("Pembayaran sudah dikonfirmasi sebelumnya.");
            }

            if ($dataCek["payment_record_status"] !== "pending") {
                throw new Exception("Status pembayaran tidak dapat dikonfirmasi.");
            }
         // Pastikan nominal pembayaran sesuai dengan total pesanan
$totalPesanan = (float)$dataCek["grand_total"];
$totalPembayaran = (float)$dataCek["amount"];

if (abs($totalPesanan - $totalPembayaran) > 0.01) {
    throw new Exception(
        "Nominal pembayaran tidak sesuai dengan total pesanan."
    );
}

// Transfer bank wajib memiliki bukti pembayaran
if (strpos($dataCek["method"], "bank_") === 0) {

    if (empty($dataCek["proof_image"])) {
        throw new Exception("Bukti transfer belum tersedia.");
    }

    $namaBukti = basename($dataCek["proof_image"]);
    $lokasiBukti = "../uploads/bukti-pembayaran/" . $namaBukti;

    if (!is_file($lokasiBukti)) {
        throw new Exception("File bukti transfer tidak ditemukan.");
    }

} elseif ($dataCek["method"] === "cod") {

    // Konfirmasi COD hanya setelah pembayaran benar-benar diterima.

} else {
    throw new Exception("Metode pembayaran tidak dikenali.");
}

// Transfer bank wajib memiliki bukti pembayaran
if (strpos($dataCek["method"], "bank_") === 0) {

    if (empty($dataCek["proof_image"])) {
        throw new Exception("Bukti transfer belum tersedia.");
    }

    $namaBukti = basename($dataCek["proof_image"]);
    $lokasiBukti = "../uploads/bukti-pembayaran/" . $namaBukti;

    if (!is_file($lokasiBukti)) {
        throw new Exception("File bukti transfer tidak ditemukan.");
    }

} elseif ($dataCek["method"] === "cod") {

    // Konfirmasi COD hanya setelah uang diterima admin.

} else {
    throw new Exception("Metode pembayaran tidak dikenali.");
}
            // Ubah status pembayaran menjadi berhasil
            $stmtUpdatePayment = mysqli_prepare(
                $conn,
                "UPDATE payments
                 SET status = 'success', paid_at = NOW()
                 WHERE id = ?
                 AND order_id = ?
                 AND status = 'pending'"
            );

            mysqli_stmt_bind_param(
                $stmtUpdatePayment,
                "ii",
                $dataCek["payment_id"],
                $id
            );

            if (!mysqli_stmt_execute($stmtUpdatePayment) ||
                mysqli_stmt_affected_rows($stmtUpdatePayment) !== 1) {
                throw new Exception("Gagal memperbarui data pembayaran.");
            }

            mysqli_stmt_close($stmtUpdatePayment);

            // Sinkronkan status pembayaran pada pesanan
            $stmtUpdateOrder = mysqli_prepare(
                $conn,
                "UPDATE orders
                 SET payment_status = 'sudah_bayar'
                 WHERE id = ?"
            );

            mysqli_stmt_bind_param($stmtUpdateOrder, "i", $id);

            if (!mysqli_stmt_execute($stmtUpdateOrder)) {
                throw new Exception("Gagal memperbarui status pesanan.");
            }

            mysqli_stmt_close($stmtUpdateOrder);

            mysqli_commit($conn);

            $pesanKonfirmasi = "Pembayaran berhasil dikonfirmasi.";

        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $errorKonfirmasi = $e->getMessage();
        }
    }
}


// Ambil informasi pesanan dan pelanggan
$stmt = mysqli_prepare(
    $conn,
    "SELECT
        o.id,
        o.user_id,
        o.receiver_name,
        o.receiver_phone,
        o.shipping_address,
        o.invoice_number,
        o.total_price,
        o.shipping_cost,
        o.grand_total,
        o.status,
        o.payment_status,
        o.created_at,
        u.name AS customer_name,
        u.email AS customer_email
     FROM orders o
     LEFT JOIN users u ON u.id = o.user_id
     WHERE o.id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$pesanan = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$pesanan) {
    exit("Pesanan tidak ditemukan. <a href='pesanan.php'>Kembali</a>");
}

// Ambil produk dalam pesanan
$stmtItem = mysqli_prepare(
    $conn,
    "SELECT
        oi.id,
        oi.product_id,
        oi.quantity,
        oi.price,
        oi.subtotal,
        p.name AS product_name,
        p.sku AS product_sku
     FROM order_items oi
     LEFT JOIN products p ON p.id = oi.product_id
     WHERE oi.order_id = ?
     ORDER BY oi.id ASC"
);

mysqli_stmt_bind_param($stmtItem, "i", $id);
mysqli_stmt_execute($stmtItem);
$resultItem = mysqli_stmt_get_result($stmtItem);

// Ambil informasi pembayaran terbaru
$stmtPayment = mysqli_prepare(
    $conn,
    "SELECT
        id,
        method,
        amount,
        proof_image,
        status,
        paid_at
     FROM payments
     WHERE order_id = ?
     ORDER BY id DESC
     LIMIT 1"
);

mysqli_stmt_bind_param($stmtPayment, "i", $id);
mysqli_stmt_execute($stmtPayment);
$resultPayment = mysqli_stmt_get_result($stmtPayment);
$pembayaran = mysqli_fetch_assoc($resultPayment);
mysqli_stmt_close($stmtPayment);

// Periksa apakah pembayaran boleh dikonfirmasi
$bolehKonfirmasi = false;

if (
    $pembayaran &&
    $pesanan["payment_status"] !== "sudah_bayar" &&
    $pembayaran["status"] === "pending" &&
    abs(
        (float)$pembayaran["amount"] -
        (float)$pesanan["grand_total"]
    ) <= 0.01
) {
    if ($pembayaran["method"] === "cod") {
        $bolehKonfirmasi = true;
    } elseif (
        strpos($pembayaran["method"], "bank_") === 0 &&
        !empty($pembayaran["proof_image"])
    ) {
        $namaBuktiCek = basename($pembayaran["proof_image"]);
        $lokasiBuktiCek = "../uploads/bukti-pembayaran/" . $namaBuktiCek;

        $bolehKonfirmasi = is_file($lokasiBuktiCek);
    }
}


// Nama metode pembayaran
$metodePembayaran = "-";

if ($pembayaran) {
    $metode = $pembayaran["method"];

    if ($metode === "cod") {
        $metodePembayaran = "COD (Bayar di Tempat)";
    } elseif (strpos($metode, "bank_") === 0) {
        $namaBank = strtoupper(substr($metode, 5));
        $metodePembayaran = "Transfer Bank " . $namaBank;
    } else {
        $metodePembayaran = ucfirst($metode);
    }
}

// Status pembayaran
$statusPembayaran = "-";

if ($pembayaran) {
    $statusPembayaran = ucfirst($pembayaran["status"]);
}

// Lokasi bukti pembayaran
$namaFileBukti = "";

if ($pembayaran && !empty($pembayaran["proof_image"])) {
    $namaFileBukti = basename($pembayaran["proof_image"]);
    $pathBukti = "../uploads/bukti-pembayaran/" . $namaFileBukti;
    $fileBuktiTersedia = is_file($pathBukti);
} else {
    $fileBuktiTersedia = false;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pesanan - Sembako-Kita</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f7f7;
            color: #263b3b;
        }

        header {
            background: #359fa0;
            color: white;
            padding: 18px 5%;
        }

        header a {
            color: white;
            text-decoration: none;
        }

        main {
            max-width: 1050px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .card {
            background: white;
            padding: 24px;
            border-radius: 12px;
            margin-bottom: 20px;
            box-shadow: 0 3px 12px #00000008;
        }

        h1 {
            margin-top: 0;
        }

        h2 {
            font-size: 19px;
            margin-top: 0;
        }

        .info {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .info p {
            margin: 8px 0;
            overflow-wrap: anywhere;
        }

        .label {
            color: #718181;
            font-size: 13px;
        }

        .value {
            font-weight: bold;
            margin-top: 5px;
            overflow-wrap: anywhere;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 600px;
            border-collapse: collapse;
        }

        th, td {
            text-align: left;
            padding: 13px 10px;
            border-bottom: 1px solid #edf0f0;
        }

        th {
            background: #f8fbfb;
        }

        .number {
            text-align: right;
            white-space: nowrap;
        }

        .total {
            max-width: 400px;
            margin: 20px 0 0 auto;
        }

        .total p {
            display: flex;
            justify-content: space-between;
            gap: 15px;
        }

        .grand {
            font-size: 20px;
            color: #258b8c;
            font-weight: bold;
            border-top: 1px solid #ddd;
            padding-top: 15px;
        }

        .btn {
            display: inline-block;
            padding: 11px 16px;
            border-radius: 7px;
            background: #359fa0;
            color: white;
            text-decoration: none;
        }

        .muted {
            color: #718181;
        }

        .status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            background: #fff0c5;
            color: #8a6415;
            font-size: 13px;
            font-weight: bold;
        }

        .proof {
            max-width: 400px;
            width: 100%;
            height: auto;
            display: block;
            margin-top: 12px;
            border-radius: 10px;
            border: 1px solid #e5eeee;
        }

        .address {
            line-height: 1.6;
            white-space: pre-line;
        }

        @media (max-width: 600px) {
            .info {
                grid-template-columns: 1fr;
            }

            main {
                padding: 0 12px;
            }

            .card {
                padding: 17px;
            }
        }
    </style>
</head>

<body>

<header>
    <strong>Admin Sembako-Kita</strong>
    <span style="float:right">
        <a href="pesanan.php">Kembali ke Pesanan</a>
    </span>
</header>

<main>
    <h1>Detail Pesanan</h1>
    <p class="muted">Informasi lengkap transaksi pelanggan.</p>

<?php if ($pesanKonfirmasi !== ""): ?>
    <div style="padding:14px; margin-bottom:18px; border-radius:8px; background:#e1f5e8; color:#24653b;">
        <?= e($pesanKonfirmasi) ?>
    </div>
<?php endif; ?>

<?php if ($errorKonfirmasi !== ""): ?>
    <div style="padding:14px; margin-bottom:18px; border-radius:8px; background:#fde8e7; color:#9b2929;">
        <?= e($errorKonfirmasi) ?>
    </div>
<?php endif; ?>


    <!-- INFORMASI PESANAN -->
    <section class="card">
        <h2>Informasi Pesanan</h2>

        <div class="info">
            <div>
                <p class="label">Nomor Invoice</p>
                <div class="value">
                    <?= e($pesanan["invoice_number"] ?: "ORD-" . $pesanan["id"]) ?>
                </div>
            </div>

            <div>
                <p class="label">Tanggal Pesanan</p>
                <div class="value"><?= e($pesanan["created_at"]) ?></div>
            </div>

            <div>
                <p class="label">Nama Pelanggan</p>
                <div class="value">
                    <?= e($pesanan["customer_name"] ?: "Pelanggan #" . $pesanan["user_id"]) ?>
                </div>
            </div>

            <div>
                <p class="label">Email Pelanggan</p>
                <div class="value">
                    <?= e($pesanan["customer_email"] ?: "-") ?>
                </div>
            </div>

            <div>
                <p class="label">Status Pesanan</p>
                <div class="value"><?= e(ucfirst($pesanan["status"])) ?></div>
            </div>

            <div>
                <p class="label">Status Pembayaran</p>
                <div class="value">
                    <?= e(ucfirst(str_replace("_", " ", $pesanan["payment_status"]))) ?>
                </div>
            </div>
        </div>
    </section>

    <!-- INFORMASI PENERIMA -->
    <section class="card">
        <h2>Informasi Penerima</h2>

        <div class="info">
            <div>
                <p class="label">Nama Penerima</p>
                <div class="value">
                    <?= e($pesanan["receiver_name"] ?: "-") ?>
                </div>
            </div>

            <div>
                <p class="label">Nomor Telepon</p>
                <div class="value">
                    <?= e($pesanan["receiver_phone"] ?: "-") ?>
                </div>
            </div>

            <div>
                <p class="label">Alamat Pengiriman</p>
                <div class="value address">
                    <?= e($pesanan["shipping_address"] ?: "-") ?>
                </div>
            </div>
        </div>
    </section>

    <!-- INFORMASI PEMBAYARAN -->
    <section class="card">
        <h2>Informasi Pembayaran</h2>

        <?php if ($pembayaran): ?>

            <div class="info">
                <div>
                    <p class="label">Metode Pembayaran</p>
                    <div class="value">
                        <?= e($metodePembayaran) ?>
                    </div>
                </div>

                <div>
                    <p class="label">Jumlah Pembayaran</p>
                    <div class="value">
                        <?= rupiah($pembayaran["amount"]) ?>
                    </div>
                </div>

                <div>
                    <p class="label">Status Pembayaran</p>
                    <div class="value">
                        <span class="status">
                            <?= e($statusPembayaran) ?>
                        </span>
                    </div>
                </div>

                <div>
                    <p class="label">Tanggal Pembayaran</p>
                    <div class="value">
                        <?= e($pembayaran["paid_at"] ?: "Belum dibayar") ?>
                    </div>
                </div>
            </div>

            <div style="margin-top: 22px;">
                <p class="label">Bukti Pembayaran</p>

                <?php if ($fileBuktiTersedia): ?>
                    <a
                        href="<?= e($pathBukti) ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <img
                            src="<?= e($pathBukti) ?>"
                            alt="Bukti pembayaran pelanggan"
                            class="proof"
                        >
                    </a>
                    <p class="muted">
                        Klik gambar untuk melihat ukuran penuh.
                    </p>

                <?php elseif ($pembayaran["method"] === "cod"): ?>
                    <p class="muted">
                        Tidak memerlukan bukti transfer karena pelanggan memilih COD.
                    </p>

                <?php else: ?>
                    <p class="muted">
                        Belum ada bukti pembayaran yang diunggah.
                    </p>
                <?php endif; ?>
            </div>

        <?php else: ?>

            <p class="muted">
                Belum ada informasi pembayaran untuk pesanan ini.
            </p>

        <?php endif; ?>
    </section>

    <!-- KONFIRMASI PEMBAYARAN -->
    <?php if ($pembayaran): ?>
        <section class="card">
            <h2>Konfirmasi Pembayaran</h2>

            <?php if ($pesanan["payment_status"] === "sudah_bayar"): ?>

                <p style="color:#21834a; font-weight:bold;">
                    Pembayaran sudah dikonfirmasi.
                </p>

            <?php elseif ($pembayaran["status"] === "pending"): ?>

                <?php if ($pembayaran["method"] === "cod"): ?>

                    <p class="muted">
                        Pelanggan memilih metode COD. Pastikan uang sebesar
                        <?= rupiah($pembayaran["amount"]) ?>
                        sudah benar-benar diterima sebelum melakukan konfirmasi.
                    </p>

                <?php elseif (strpos($pembayaran["method"], "bank_") === 0): ?>

                    <p class="muted">
                        Periksa bukti transfer pelanggan dan pastikan
                        dana benar-benar sudah masuk ke rekening toko.
                    </p>

                <?php endif; ?>

                <?php if ($bolehKonfirmasi): ?>

                    <form method="POST"
                          action="detail-pesanan.php?id=<?= (int)$id ?>"
                          onsubmit="return confirm('Pastikan pembayaran benar-benar sudah diterima. Konfirmasi pembayaran ini?');">

                        <input
                            type="hidden"
                            name="aksi"
                            value="konfirmasi_pembayaran"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION["admin_csrf_token"]) ?>"
                        >

                        <button
                            type="submit"
                            class="btn"
                            style="border:0; cursor:pointer;"
                        >
                            Konfirmasi Pembayaran
                        </button>
                    </form>

                <?php else: ?>

                    <p class="muted">
                        Belum dapat dikonfirmasi karena bukti pembayaran
                        belum tersedia atau tidak ditemukan.
                    </p>

                <?php endif; ?>

            <?php else: ?>

                <p class="muted">
                    Pembayaran tidak dalam status yang dapat dikonfirmasi.
                </p>

            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- BARANG YANG DIPESAN -->
    <section class="card">
        <h2>Barang yang Dipesan</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th>Kode Produk</th>
                        <th class="number">Harga</th>
                        <th class="number">Jumlah</th>
                        <th class="number">Subtotal</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (mysqli_num_rows($resultItem) > 0): ?>
                    <?php while ($item = mysqli_fetch_assoc($resultItem)): ?>
                        <tr>
                            <td>
                                <?= e($item["product_name"] ?: "Produk #" . $item["product_id"]) ?>
                            </td>
                            <td><?= e($item["product_sku"] ?: "-") ?></td>
                            <td class="number"><?= rupiah($item["price"]) ?></td>
                            <td class="number"><?= (int)$item["quantity"] ?></td>
                            <td class="number"><?= rupiah($item["subtotal"]) ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="muted">
                            Belum ada rincian barang pada pesanan ini.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="total">
            <p>
                <span>Total Produk</span>
                <strong><?= rupiah($pesanan["total_price"]) ?></strong>
            </p>

            <p>
                <span>Ongkos Kirim</span>
                <strong><?= rupiah($pesanan["shipping_cost"]) ?></strong>
            </p>

            <p class="grand">
                <span>Total Pembayaran</span>
                <span><?= rupiah($pesanan["grand_total"]) ?></span>
            </p>
        </div>
    </section>

    <a href="pesanan.php" class="btn">← Kembali ke Daftar Pesanan</a>
</main>

</body>
</html>

<?php
mysqli_stmt_close($stmtItem);
?>
