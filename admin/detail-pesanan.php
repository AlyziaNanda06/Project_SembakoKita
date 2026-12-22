
<?php
session_name("SEMBAKOKITA_ADMIN");
session_start();

require_once "../koneksi.php";

// Cek login admin
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

// Token keamanan CSRF
if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

// Helper keamanan
function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Format rupiah
function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

// Format tanggal
function tanggalIndonesia($tanggal) {
    if (empty($tanggal)) {
        return "-";
    }

    return date("d-m-Y H:i", strtotime($tanggal));
}

$pesanKonfirmasi = "";
$errorKonfirmasi = "";

// Ambil ID pesanan
$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    exit("ID pesanan tidak valid. <a href='pesanan.php'>Kembali</a>");
}

// Proses konfirmasi pembayaran oleh admin
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["aksi"] ?? "") === "konfirmasi_pembayaran"
) {
    $token = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["admin_csrf_token"]) ||
        !hash_equals($_SESSION["admin_csrf_token"], $token)
    ) {
        $errorKonfirmasi = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } else {
        mysqli_begin_transaction($conn);

        try {
            // Kunci data pesanan dan pembayaran selama proses konfirmasi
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

            if (!$stmtCek) {
                throw new Exception("Gagal memeriksa data pembayaran.");
            }

            mysqli_stmt_bind_param($stmtCek, "i", $id);
            mysqli_stmt_execute($stmtCek);

            $resultCek = mysqli_stmt_get_result($stmtCek);
            $dataCek = mysqli_fetch_assoc($resultCek);

            mysqli_stmt_close($stmtCek);

            if (!$dataCek) {
                throw new Exception("Data pembayaran tidak ditemukan.");
            }

            // Periksa status pembayaran
            if (
                $dataCek["payment_status"] === "sudah_bayar" ||
                $dataCek["payment_record_status"] === "success"
            ) {
                throw new Exception("Pembayaran sudah dikonfirmasi sebelumnya.");
            }

            if ($dataCek["payment_record_status"] !== "pending") {
                throw new Exception("Status pembayaran tidak dapat dikonfirmasi.");
            }

            // Pastikan nominal pembayaran sesuai total pesanan
            $totalPesanan = (float)$dataCek["grand_total"];
            $totalPembayaran = (float)$dataCek["amount"];

            if (abs($totalPesanan - $totalPembayaran) > 0.01) {
                throw new Exception(
                    "Nominal pembayaran tidak sesuai dengan total pesanan."
                );
            }

            // Validasi metode pembayaran
            if (
                strpos($dataCek["method"], "bank_") === 0 ||
                strpos($dataCek["method"], "Transfer Bank - ") === 0
            ) {
                // Transfer bank wajib memiliki bukti pembayaran
                if (empty($dataCek["proof_image"])) {
                    throw new Exception("Bukti transfer belum tersedia.");
                }

                $namaBukti = basename($dataCek["proof_image"]);
                $lokasiBukti = "../uploads/bukti-pembayaran/" . $namaBukti;

                if (!is_file($lokasiBukti)) {
                    throw new Exception("File bukti transfer tidak ditemukan.");
                }

            } elseif (strtoupper($dataCek["method"]) === "COD") {

                // Konfirmasi COD hanya setelah uang benar-benar diterima admin.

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

            if (!$stmtUpdatePayment) {
                throw new Exception("Gagal menyiapkan pembaruan pembayaran.");
            }

            mysqli_stmt_bind_param(
                $stmtUpdatePayment,
                "ii",
                $dataCek["payment_id"],
                $id
            );

            if (
                !mysqli_stmt_execute($stmtUpdatePayment) ||
                mysqli_stmt_affected_rows($stmtUpdatePayment) !== 1
            ) {
                mysqli_stmt_close($stmtUpdatePayment);
                throw new Exception("Gagal memperbarui data pembayaran.");
            }

            mysqli_stmt_close($stmtUpdatePayment);

            // Sinkronkan status pembayaran dan status pesanan
            $stmtUpdateOrder = mysqli_prepare(
                $conn,
                "UPDATE orders
                 SET
                    payment_status = 'sudah_bayar',
                    status = CASE
                        WHEN status = 'pending' THEN 'diproses'
                        ELSE status
                    END
                 WHERE id = ?"
            );

            if (!$stmtUpdateOrder) {
                throw new Exception("Gagal menyiapkan pembaruan status pesanan.");
            }

            mysqli_stmt_bind_param($stmtUpdateOrder, "i", $id);

            if (!mysqli_stmt_execute($stmtUpdateOrder)) {
                mysqli_stmt_close($stmtUpdateOrder);
                throw new Exception("Gagal memperbarui status pesanan.");
            }

            mysqli_stmt_close($stmtUpdateOrder);

            mysqli_commit($conn);

            $pesanKonfirmasi = "Pembayaran berhasil dikonfirmasi.";

        } catch (Throwable $error) {
            mysqli_rollback($conn);
            $errorKonfirmasi = $error->getMessage();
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

if (!$stmt) {
    exit("Gagal mengambil data pesanan.");
}

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$pesanan = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$pesanan) {
    exit("Pesanan tidak ditemukan. <a href='pesanan.php'>Kembali</a>");
}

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

if (!$stmtPayment) {
    exit("Gagal mengambil data pembayaran.");
}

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
    if (strtoupper($pembayaran["method"]) === "COD") {
        $bolehKonfirmasi = true;

    } elseif (
        (
            strpos($pembayaran["method"], "bank_") === 0 ||
            strpos($pembayaran["method"], "Transfer Bank - ") === 0
        ) &&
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

    if (strtoupper($metode) === "COD") {
        $metodePembayaran = "COD (Bayar di Tempat)";

    } elseif (strpos($metode, "Transfer Bank - ") === 0) {
        $namaBank = substr($metode, strlen("Transfer Bank - "));
        $metodePembayaran = "Transfer Bank " . $namaBank;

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
$pathBukti = "";
$namaFileBukti = "";
$fileBuktiTersedia = false;

if ($pembayaran && !empty($pembayaran["proof_image"])) {
    $namaFileBukti = basename($pembayaran["proof_image"]);
    $pathBukti = "../uploads/bukti-pembayaran/" . $namaFileBukti;
    $fileBuktiTersedia = is_file($pathBukti);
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

if (!$stmtItem) {
    exit("Gagal mengambil rincian produk.");
}

mysqli_stmt_bind_param($stmtItem, "i", $id);
mysqli_stmt_execute($stmtItem);

$resultItem = mysqli_stmt_get_result($stmtItem);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Detail Pesanan - SembakoKita</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Nunito Sans', sans-serif;
            background: #F1F8F6;
            color: #263B3B;
        }

        a {
            text-decoration: none;
        }

        /* =====================================
           LAYOUT
        ===================================== */

        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* SIDEBAR */
.sidebar {
    width: 255px !important;
    min-width: 255px !important;
    flex: 0 0 255px !important;
    background: #103B34 !important;
    color: white !important;
    padding: 28px 17px !important;
    display: flex !important;
    flex-direction: column !important;
    min-height: 100vh !important;
}

/* BRAND */
.sidebar-brand {
    display: flex !important;
    align-items: center !important;
    gap: 12px !important;
    margin-bottom: 18px !important;
    padding: 8px 10px 16px !important;
    border-bottom: 1px solid rgba(255,255,255,.13) !important;
}

.brand-logo {
    width: 46px !important;
    height: 46px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    background: #E9F5D8 !important;
    border-radius: 14px !important;
    font-size: 23px !important;
    flex-shrink: 0 !important;
}

.brand-info h2 {
    margin: 0 !important;
    font-size: 18px !important;
    font-weight: 900 !important;
    color: #FFFFFF !important;
}

.brand-info span {
    display: inline-block !important;
    margin-top: 4px !important;
    font-size: 9px !important;
    letter-spacing: 1.7px !important;
    color: #B8DCCE !important;
    font-weight: 800 !important;
}

/* MENU */
.menu-title {
    color: #91BCAF !important;
    font-size: 10px !important;
    font-weight: 900 !important;
    letter-spacing: 1.5px !important;
    padding: 0 13px !important;
    margin-bottom: 13px !important;
}

.sidebar-menu {
    display: flex !important;
    flex-direction: column !important;
    gap: 6px !important;
}

.sidebar-menu a {
    display: flex !important;
    align-items: center !important;
    gap: 12px !important;
    padding: 13px 14px !important;
    margin: 0 !important;
    border-radius: 11px !important;
    color: #D5E9E1 !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
    line-height: normal !important;
    transition: .2s ease !important;
    background: transparent !important;
    box-shadow: none !important;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,.09) !important;
    color: white !important;
}

.sidebar-menu a.active {
    background: #286F5D !important;
    color: white !important;
    box-shadow: inset 3px 0 #B9E6C9 !important;
}

/* LOGOUT */
.sidebar-bottom {
    margin-top: 4px !important;
    padding: 0 !important;
    width: 100% !important;
    background: transparent !important;
}

.sidebar-bottom form {
    width: 100% !important;
    margin: 0 !important;
}

.sidebar-bottom .logout-btn {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-start !important;
    gap: 12px !important;
    width: 100% !important;
    box-sizing: border-box !important;
    padding: 13px 14px !important;
    margin: 0 !important;
    border: none !important;
    border-radius: 11px !important;
    background: transparent !important;
    color: #FFE0D5 !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-align: left !important;
    cursor: pointer;
    transform: none !important;
}

.sidebar-bottom .logout-btn:hover {
    background: rgba(255,255,255,.09) !important;
    color: white !important;
}

        /* =====================================
           MAIN CONTENT
        ===================================== */

        .main {
            flex: 1 1 0;
            width: auto;
            min-width: 0;
            padding: 32px 38px;
            min-height: 100vh;
            background: #F1F8F6;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .page-header h1 {
            margin: 0;
            font-size: 27px;
            font-weight: 900;
            color: #263B3B;
        }

        .page-header p {
            margin: 5px 0 0;
            color: #81918F;
            font-size: 14px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 11px 17px;
            border-radius: 9px;
            background: #187D79;
            color: white;
            text-decoration: none;
            font-size: 13px;
            font-weight: 800;
            transition: .2s;
            font-family: inherit;
        }

        .btn:hover {
            background: #126762;
        }

        /* =====================================
           CARD
        ===================================== */

        .card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            margin-bottom: 22px;
            box-shadow: 0 4px 18px rgba(24, 75, 70, .05);
            border: 1px solid #EAF1EF;
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 22px;
            flex-wrap: wrap;
        }

        .card-header h2 {
            margin: 0;
            font-size: 18px;
            font-weight: 900;
            color: #263B3B;
        }

        .section-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: #E7F5F2;
            color: #187D79;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }

        /* =====================================
           INFORMASI PESANAN
        ===================================== */

        .info {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .info-item {
            padding: 15px;
            background: #F8FBFA;
            border: 1px solid #EDF3F1;
            border-radius: 10px;
            min-width: 0;
        }

        .label {
            display: block;
            color: #81918F;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .value {
            color: #263B3B;
            font-size: 14px;
            font-weight: 800;
            margin-top: 5px;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            padding: 5px 11px;
            border-radius: 20px;
            background: #E7F5F2;
            color: #187D79;
            font-size: 12px;
            font-weight: 900;
        }

        .proof {
            max-width: 400px;
            width: 100%;
            height: auto;
            display: block;
            margin-top: 12px;
            border-radius: 10px;
            border: 1px solid #E5EEEE;
        }

        .address {
            line-height: 1.6;
            white-space: pre-line;
        }

        /* =====================================
           TABEL PRODUK
        ===================================== */

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
        }

        th {
            background: #F3F8F6;
            color: #718181;
            font-size: 12px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: .4px;
            padding: 15px 13px;
            text-align: left;
            white-space: nowrap;
        }

        td {
            padding: 15px 13px;
            border-bottom: 1px solid #EDF2F0;
            font-size: 13px;
            color: #455A58;
        }

        tbody tr:hover {
            background: #FAFCFB;
        }

        .number {
            text-align: right;
            white-space: nowrap;
        }

        .product-name {
            color: #263B3B;
            font-weight: 800;
        }

        .muted {
            color: #81918F;
        }

        /* =====================================
           TOTAL PEMBAYARAN
        ===================================== */

        .total {
            max-width: 420px;
            margin: 22px 0 0 auto;
            padding: 18px;
            background: #F8FBFA;
            border-radius: 12px;
        }

        .total p {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin: 10px 0;
            font-size: 14px;
            color: #718181;
        }

        .total strong {
            color: #263B3B;
        }

        .grand {
            border-top: 1px dashed #CBD9D5;
            padding-top: 17px;
            margin-top: 17px !important;
            font-size: 17px !important;
            font-weight: 900;
            color: #187D79 !important;
        }

        .grand span:last-child {
            color: #187D79;
        }

        /* =====================================
           ALERT
        ===================================== */

        .alert {
            padding: 14px;
            margin-bottom: 18px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 700;
        }

        .alert-success {
            background: #E1F5E8;
            color: #24653B;
        }

        .alert-error {
            background: #FDE8E7;
            color: #9B2929;
        }

        .payment-note {
            line-height: 1.7;
            font-size: 14px;
            margin-bottom: 18px;
        }

        /* =====================================
           RESPONSIVE
        ===================================== */

        @media (max-width: 900px) {

            .main {
                padding: 25px;
            }
        }

        @media (max-width: 700px) {
            .layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                min-width: 0;
                min-height: auto;
                flex: none;
                padding: 17px;
            }

            .sidebar-brand {
                margin-bottom: 20px;
            }

            .menu-title,
            .sidebar-bottom {
                display: none;
            }

            .sidebar-menu {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 7px;
            }

            .sidebar-menu a {
                flex-direction: column;
                justify-content: center;
                text-align: center;
                gap: 5px;
                padding: 11px 4px;
                font-size: 11px;
            }

            .main {
                margin-left: 0;
                padding: 22px 17px;
            }

            .page-header h1 {
                font-size: 23px;
            }

            .info {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .card {
                padding: 19px;
            }
        }
        /* WARNA KONTEN ADMIN */
.main {
    color: #263D3A !important;
}

.page-header h1,
.card-header h2 {
    color: #174E43 !important;
    font-weight: 900 !important;
}

.page-header p,
.label,
.muted {
    color: #667A73;
}

.value,
.product-name {
    color: #263D3A !important;
}

    </style>
</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            <div class="brand-logo">🛒</div>

            <div class="brand-info">
                <h2>SembakoKita</h2>
                <span>ADMIN PANEL</span>
            </div>
        </div>

        <div class="menu-title">MENU UTAMA</div>

        <nav class="sidebar-menu">
    <a href="dashboard.php">▦ Dashboard</a>
    <a href="produk.php">📦 Kelola Produk</a>
    <a href="riwayat-stok.php">📋 Riwayat Stok</a>
    <a href="kategori.php">🏷️ Kelola Kategori</a>
    <a href="pesanan.php" class="active">🛍️ Kelola Pesanan</a>
    <a href="pelanggan.php">👥 Data Pelanggan</a>
    <a href="laporan.php">📊 Laporan Penjualan</a>
    <a href="../index.php">🛒 Kembali ke Toko</a>
</nav>

        <div class="sidebar-bottom">
    <form action="logout.php" method="POST">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION["admin_csrf_token"]) ?>"
        >
        <button type="submit" class="logout-btn">
            🚪 Logout
        </button>
    </form>
</div>

    </aside>

    <!-- MAIN CONTENT -->
    <main class="main">

        <div class="page-header">
            <div>
                <h1>Detail Pesanan</h1>
                <p>Informasi lengkap transaksi pelanggan SembakoKita.</p>
            </div>

            <a href="pesanan.php" class="btn">
                ← Kembali ke Pesanan
            </a>
        </div>

        <!-- PESAN KONFIRMASI -->
        <?php if ($pesanKonfirmasi !== ""): ?>
            <div class="alert alert-success">
                <?= e($pesanKonfirmasi) ?>
            </div>
        <?php endif; ?>

        <?php if ($errorKonfirmasi !== ""): ?>
            <div class="alert alert-error">
                <?= e($errorKonfirmasi) ?>
            </div>
        <?php endif; ?>

        <!-- INFORMASI PESANAN -->
        <section class="card">

            <div class="card-header">
                <h2>📋 Informasi Pesanan</h2>
            </div>

            <div class="info">

                <div class="info-item">
                    <span class="label">Nomor Invoice</span>
                    <div class="value">
                        <?= e($pesanan["invoice_number"] ?: "ORD-" . $pesanan["id"]) ?>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Tanggal Pesanan</span>
                    <div class="value">
                        <?= e(tanggalIndonesia($pesanan["created_at"])) ?>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Nama Pelanggan</span>
                    <div class="value">
                        <?= e($pesanan["customer_name"] ?: "Pelanggan #" . $pesanan["user_id"]) ?>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Email Pelanggan</span>
                    <div class="value">
                        <?= e($pesanan["customer_email"] ?: "-") ?>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Nama Penerima</span>
                    <div class="value">
                        <?= e($pesanan["receiver_name"] ?: "-") ?>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Nomor Telepon Penerima</span>
                    <div class="value">
                        <?= e($pesanan["receiver_phone"] ?: "-") ?>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Alamat Pengiriman</span>
                    <div class="value address">
                        <?= nl2br(e($pesanan["shipping_address"] ?: "-")) ?>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Status Pesanan</span>
                    <div class="value">
                        <span class="status">
                            <?= e(ucfirst($pesanan["status"])) ?>
                        </span>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Status Pembayaran</span>
                    <div class="value">
                        <span class="status">
                            <?= e(ucfirst(str_replace("_", " ", $pesanan["payment_status"]))) ?>
                        </span>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Metode Pembayaran</span>
                    <div class="value">
                        <?= e($metodePembayaran) ?>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Jumlah Pembayaran</span>
                    <div class="value">
                        <?= $pembayaran ? rupiah($pembayaran["amount"]) : "-" ?>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Status Pembayaran Detail</span>
                    <div class="value">
                        <?= e($statusPembayaran) ?>
                    </div>
                </div>

                <div class="info-item">
                    <span class="label">Tanggal Pembayaran</span>
                    <div class="value">
                        <?= e(tanggalIndonesia($pembayaran["paid_at"] ?? null)) ?>
                    </div>
                </div>

            </div>
        </section>

        <!-- INFORMASI BUKTI PEMBAYARAN -->
        <section class="card">

            <div class="card-header">
                <h2>💳 Bukti Pembayaran</h2>
            </div>

            <?php if ($pembayaran): ?>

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

                <?php elseif (strtoupper($pembayaran["method"]) === "COD"): ?>

                    <p class="muted">
                        Tidak memerlukan bukti transfer karena pelanggan memilih COD.
                    </p>

                <?php else: ?>

                    <p class="muted">
                        Belum ada bukti pembayaran yang diunggah atau file tidak ditemukan.
                    </p>

                <?php endif; ?>

            <?php else: ?>

                <p class="muted">
                    Belum ada informasi pembayaran untuk pesanan ini.
                </p>

            <?php endif; ?>

        </section>

        <!-- KONFIRMASI PEMBAYARAN -->
        <?php if ($pembayaran): ?>

            <section class="card">

                <div class="card-header">
                    <h2>✓ Konfirmasi Pembayaran</h2>
                </div>

                <?php if ($pesanan["payment_status"] === "sudah_bayar"): ?>

                    <p style="color:#21834a; font-weight:bold;">
                        Pembayaran sudah dikonfirmasi.
                    </p>

                <?php elseif ($pembayaran["status"] === "pending"): ?>

                    <?php if (strtoupper($pembayaran["method"]) === "COD"): ?>

                        <p class="muted payment-note">
                            Pelanggan memilih metode COD. Pastikan uang sebesar
                            <strong><?= rupiah($pembayaran["amount"]) ?></strong>
                            sudah benar-benar diterima sebelum melakukan konfirmasi.
                        </p>

                    <?php elseif (
                        strpos($pembayaran["method"], "bank_") === 0 ||
                        strpos($pembayaran["method"], "Transfer Bank - ") === 0
                    ): ?>

                        <p class="muted payment-note">
                            Periksa bukti transfer pelanggan dan pastikan dana
                            benar-benar sudah masuk ke rekening toko.
                        </p>

                    <?php endif; ?>

                    <?php if ($bolehKonfirmasi): ?>

                        <form
                            method="POST"
                            action="detail-pesanan.php?id=<?= (int)$id ?>"
                            onsubmit="return confirm('Pastikan pembayaran benar-benar sudah diterima. Konfirmasi pembayaran ini?');"
                        >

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
                            belum tersedia, file tidak ditemukan, atau nominal
                            pembayaran tidak sesuai.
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

            <div class="card-header">
                <h2>📦 Barang yang Dipesan</h2>
            </div>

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
                                <td class="product-name">
                                    <?= e($item["product_name"] ?: "Produk #" . $item["product_id"]) ?>
                                </td>

                                <td>
                                    <?= e($item["product_sku"] ?: "-") ?>
                                </td>

                                <td class="number">
                                    <?= rupiah($item["price"]) ?>
                                </td>

                                <td class="number">
                                    <?= (int)$item["quantity"] ?>
                                </td>

                                <td class="number">
                                    <strong><?= rupiah($item["subtotal"]) ?></strong>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="muted" style="text-align:center;">
                                Belum ada rincian barang pada pesanan ini.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>
            </div>

            <!-- TOTAL PEMBAYARAN -->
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

        <a href="pesanan.php" class="btn">
            ← Kembali ke Daftar Pesanan
        </a>

    </main>

</div>

</body>
</html>

<?php
mysqli_stmt_close($stmtItem);
?>
