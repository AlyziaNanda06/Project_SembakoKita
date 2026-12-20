<?php
session_name("SEMBAKOKITA_ADMIN");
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

function tanggalValid($tanggal) {
    $date = DateTime::createFromFormat("!Y-m-d", $tanggal);
    return $date && $date->format("Y-m-d") === $tanggal;
}

function tanggalIndonesia($tanggal) {
    $bulan = [
        1 => "Januari", "Februari", "Maret", "April",
        "Mei", "Juni", "Juli", "Agustus",
        "September", "Oktober", "November", "Desember"
    ];

    $timestamp = strtotime($tanggal);

    return date("j", $timestamp) . " " .
        $bulan[(int)date("n", $timestamp)] . " " .
        date("Y", $timestamp);
}

// FILTER TANGGAL
$tanggalMulai = $_GET["mulai"] ?? date("Y-m-01");
$tanggalAkhir = $_GET["akhir"] ?? date("Y-m-d");

if (!tanggalValid($tanggalMulai) || !tanggalValid($tanggalAkhir)) {
    exit("Format tanggal tidak valid.");
}

if ($tanggalMulai > $tanggalAkhir) {
    exit("Tanggal mulai tidak boleh melewati tanggal akhir.");
}

// RINGKASAN PENJUALAN
$sqlRingkasan = "
    SELECT
        COUNT(*) AS total_pesanan,
        COALESCE(SUM(status = 'selesai'), 0) AS pesanan_selesai,
        COALESCE(SUM(status = 'pending'), 0) AS pesanan_pending,
        COALESCE(SUM(
            CASE WHEN status = 'selesai'
            THEN COALESCE(grand_total, 0)
            ELSE 0 END
        ), 0) AS total_pendapatan
    FROM orders
    WHERE created_at >= ?
      AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
";

$stmtRingkasan = mysqli_prepare($conn, $sqlRingkasan);

mysqli_stmt_bind_param(
    $stmtRingkasan,
    "ss",
    $tanggalMulai,
    $tanggalAkhir
);

mysqli_stmt_execute($stmtRingkasan);

$resultRingkasan = mysqli_stmt_get_result($stmtRingkasan);
$ringkasan = mysqli_fetch_assoc($resultRingkasan);

mysqli_stmt_close($stmtRingkasan);

// DAFTAR TRANSAKSI
$sqlPesanan = "
    SELECT
        id,
        invoice_number,
        user_id,
        total_price,
        shipping_cost,
        grand_total,
        status,
        payment_status,
        created_at
    FROM orders
    WHERE created_at >= ?
      AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
    ORDER BY created_at DESC, id DESC
";

$stmtPesanan = mysqli_prepare($conn, $sqlPesanan);

mysqli_stmt_bind_param(
    $stmtPesanan,
    "ss",
    $tanggalMulai,
    $tanggalAkhir
);

mysqli_stmt_execute($stmtPesanan);

$resultPesanan = mysqli_stmt_get_result($stmtPesanan);
$totalBaris = mysqli_num_rows($resultPesanan);

$tanggalCetak = date("d-m-Y H:i");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Laporan Penjualan | Sembako-Kita</title>

    <link rel="stylesheet" href="admin.css">

    <style>
        * {
            box-sizing: border-box;
        }

        /* INTRO */
        .report-intro {
            margin-bottom: 24px;
        }

        .report-intro h1 {
            margin: 0 0 7px;
            color: #263B3B;
            font-size: 27px;
            font-weight: 800;
        }

        .report-intro p {
            margin: 0;
            color: #71817F;
            line-height: 1.6;
        }

        /* FILTER */
        .report-filter {
            display: flex;
            align-items: end;
            flex-wrap: wrap;
            gap: 14px;
        }

        .report-field {
            display: flex;
            flex-direction: column;
            gap: 7px;
            flex: 1;
            min-width: 180px;
        }

        .report-field label {
            color: #365F59;
            font-size: 13px;
            font-weight: 800;
        }

        .report-field input {
            width: 100%;
            min-height: 43px;
            padding: 10px 12px;
            border: 1px solid #DCE7E5;
            border-radius: 9px;
            font-family: inherit;
            color: #365F59;
        }

        .report-field input:focus {
            outline: 2px solid #B9E8E4;
            border-color: #359FA0;
        }

        .report-actions {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 9px;
        }

        .report-actions button,
        .report-actions a {
            min-height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 16px;
            border: none;
            border-radius: 9px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
            cursor: pointer;
            transition: .2s;
        }

        .btn-report {
            background: #359FA0;
            color: white;
        }

        .btn-report:hover {
            background: #287F80;
        }

        .btn-reset {
            background: #EDF3F2;
            color: #536663;
        }

        .btn-print {
            background: #FFF0C5;
            color: #8C641F;
        }

        /* RINGKASAN */
        .report-summary {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .report-stat {
            position: relative;
            overflow: hidden;
            padding: 21px;
            background: white;
            border-radius: 14px;
            box-shadow: 0 4px 18px rgba(0,0,0,.04);
            border-left: 4px solid #359FA0;
        }

        .report-stat:nth-child(2) {
            border-left-color: #36A66A;
        }

        .report-stat:nth-child(3) {
            border-left-color: #FFB84D;
        }

        .report-stat:nth-child(4) {
            border-left-color: #FF8C52;
        }

        .report-stat p {
            margin: 0 0 12px;
            color: #71817F;
            font-size: 13px;
            font-weight: 700;
        }

        .report-stat strong {
            display: block;
            color: #263B3B;
            font-size: 25px;
            font-weight: 900;
            overflow-wrap: anywhere;
        }

        .report-stat:nth-child(4) strong {
            color: #359FA0;
            font-size: 21px;
        }

        /* DOKUMEN LAPORAN */
        .report-document {
            background: white;
            padding: 27px;
            border-radius: 15px;
            box-shadow: 0 4px 18px rgba(0,0,0,.04);
        }

        .report-document-header {
            display: flex;
            align-items: center;
            gap: 16px;
            padding-bottom: 20px;
            border-bottom: 3px solid #359FA0;
        }

        .report-logo {
            width: 58px;
            height: 58px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 13px;
            background: #E5F5F3;
            color: #359FA0;
            font-size: 23px;
            font-weight: 900;
        }

        .report-brand h2 {
            margin: 0;
            color: #359FA0;
            font-size: 23px;
            font-weight: 900;
            letter-spacing: .5px;
        }

        .report-brand p {
            margin: 5px 0 0;
            color: #71817F;
            font-size: 12px;
        }

        .report-document-title {
            margin: 25px 0 5px;
            text-align: center;
            color: #263B3B;
            font-size: 21px;
            font-weight: 900;
            text-transform: uppercase;
        }

        .report-period {
            margin: 0 0 25px;
            text-align: center;
            color: #71817F;
            font-size: 13px;
        }

        .report-section-title {
            margin: 24px 0 13px;
            color: #365F59;
            font-size: 15px;
            font-weight: 900;
        }

        /* RINGKASAN DI DALAM DOKUMEN */
        .report-document .report-summary {
            margin-bottom: 24px;
        }

        /* TABEL */
        .report-table-wrap {
            width: 100%;
            overflow-x: auto;
            border: 1px solid #E5ECEA;
            border-radius: 10px;
        }

        .report-table {
            width: 100%;
            min-width: 1050px;
            border-collapse: collapse;
            font-size: 12px;
        }

        .report-table th {
            padding: 14px 11px;
            background: #EAF6F4;
            color: #365F59;
            text-align: left;
            font-weight: 900;
            white-space: nowrap;
            border-bottom: 1px solid #D8E8E5;
        }

        .report-table td {
            padding: 13px 11px;
            color: #536663;
            border-bottom: 1px solid #EDF1F0;
            vertical-align: middle;
        }

        .report-table tbody tr:hover {
            background: #F8FCFB;
        }

        .report-table tbody tr:last-child td {
            border-bottom: none;
        }

        .report-table .center {
            text-align: center;
        }

        .report-table .money {
            text-align: right;
            white-space: nowrap;
        }

        .invoice-number {
            color: #359FA0;
            font-weight: 800;
            white-space: nowrap;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            background: #E5F3F2;
            color: #187D79;
            font-size: 11px;
            font-weight: 800;
            white-space: nowrap;
        }

        .status-pending {
            background: #FFF3D8;
            color: #A56B17;
        }

        .status-batal {
            background: #FCE8E8;
            color: #B42318;
        }

        .status-payment {
            background: #EAF2FF;
            color: #3565A0;
        }

        .report-empty {
            padding: 30px !important;
            text-align: center;
            color: #71817F !important;
        }

        /* FOOTER */
        .report-document-footer {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin-top: 22px;
            padding-top: 13px;
            border-top: 1px solid #E5ECEA;
            color: #71817F;
            font-size: 11px;
        }

        .report-signature {
            display: flex;
            justify-content: flex-end;
            margin-top: 30px;
        }

        .report-signature-box {
            width: 220px;
            text-align: center;
            color: #536663;
            font-size: 12px;
        }

        .signature-space {
            height: 65px;
        }

        .print-only {
            display: none;
        }

        /* RESPONSIVE */
        @media (max-width: 1100px) {
            .report-summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 650px) {
            .report-intro h1 {
                font-size: 23px;
            }

            .report-summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .report-stat {
                padding: 15px;
            }

            .report-stat strong {
                font-size: 21px;
            }

            .report-stat:nth-child(4) strong {
                font-size: 17px;
            }

            .report-filter {
                align-items: stretch;
            }

            .report-field {
                min-width: 100%;
            }

            .report-actions {
                width: 100%;
            }

            .report-actions button,
            .report-actions a {
                flex: 1;
            }

            .report-document {
                padding: 17px;
            }

            .report-brand h2 {
                font-size: 19px;
            }

            .report-document-title {
                font-size: 18px;
            }

            .report-document-footer {
                flex-direction: column;
            }
        }
/* =====================================
   PENYESUAIAN WARNA FONT LAPORAN
===================================== */

.admin-content {
    background: #F1F8F5 !important;
    background-image: none !important;
    color: #263D3A !important;
}

/* Judul utama */
.report-intro h1 {
    color: #174E43 !important;
}

/* Judul filter */
.report-filter-section h2 {
    color: #174E43 !important;
}

/* Keterangan */
.report-intro p,
.report-filter-section p {
    color: #667A73 !important;
}

/* Label tanggal */
.report-field label {
    color: #365F59 !important;
}

/* Input tanggal */
.report-field input {
    color: #263D3A !important;
}

/* Ringkasan statistik */
.report-stat p {
    color: #71817F !important;
}

.report-stat strong {
    color: #174E43 !important;
}

/* Judul dokumen laporan */
.report-brand h2 {
    color: #238B83 !important;
}

.report-brand p {
    color: #667A73 !important;
}

.report-document-title {
    color: #174E43 !important;
}

.report-period {
    color: #667A73 !important;
}

.report-section-title {
    color: #174E43 !important;
}

/* Tabel transaksi */
.report-table th {
    color: #365F59 !important;
}

.report-table td {
    color: #405D55 !important;
}

.invoice-number {
    color: #238B83 !important;
}

/* Footer dan tanda tangan */
.report-document-footer,
.report-signature-box {
    color: #71817F !important;
}
        /* CETAK PDF */
        @page {
            size: A4 landscape;
            margin: 12mm;
        }

        @media print {
            html,
            body {
                width: 100%;
                margin: 0 !important;
                padding: 0 !important;
                background: white !important;
                color: #263B3B !important;
                font-size: 10px;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .no-print,
            .sidebar {
                display: none !important;
            }

            .admin-layout {
                display: block !important;
                min-height: auto !important;
            }

            .admin-content {
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            /* Sembunyikan ringkasan luar dokumen */
            .admin-content > .report-summary {
                display: none !important;
            }

            .report-summary {
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 7px;
                margin-bottom: 15px;
            }

            .report-stat {
                padding: 10px;
                box-shadow: none;
                border: 1px solid #DCE5E5;
                border-left: 3px solid #359FA0;
                border-radius: 0;
            }

            .report-stat p {
                font-size: 9px;
                margin-bottom: 5px;
            }

            .report-stat strong,
            .report-stat:nth-child(4) strong {
                font-size: 14px;
            }

            .report-document {
                padding: 0;
                border: 0;
                border-radius: 0;
                box-shadow: none;
            }

            .report-document-header {
                padding-bottom: 10px;
            }

            .report-logo {
                width: 43px;
                height: 43px;
                font-size: 18px;
            }

            .report-brand h2 {
                font-size: 19px;
            }

            .report-document-title {
                margin-top: 15px;
                font-size: 16px;
            }

            .report-period {
                margin-bottom: 12px;
                font-size: 10px;
            }

            .report-section-title {
                margin: 13px 0 7px;
                font-size: 11px;
            }

            .report-table-wrap {
                overflow: visible;
                border-radius: 0;
                border: none;
            }

            .report-table {
                min-width: 0;
                width: 100%;
                font-size: 9px;
            }

            .report-table th {
                padding: 7px 5px;
                background: #EAF6F4 !important;
                color: #263B3B !important;
                border: 1px solid #B9CECA;
            }

            .report-table td {
                padding: 6px 5px;
                border: 1px solid #DCE5E5;
                color: #263B3B !important;
            }

            .report-table tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            .status {
                padding: 3px 5px;
                font-size: 8px;
                border: 1px solid #DCE5E5;
                background: white !important;
                color: #263B3B !important;
            }

            .report-document-footer {
                margin-top: 12px;
                padding-top: 7px;
                font-size: 9px;
            }

            .report-signature {
                margin-top: 15px;
                break-inside: avoid;
            }

            .signature-space {
                height: 45px;
            }

            .print-only {
                display: block;
            }
        }
        /* SAMAKAN SIDEBAR LAPORAN DENGAN DASHBOARD */
.admin-layout > .sidebar {
    background: linear-gradient(160deg, #174E43, #103B34) !important;
    color: #ffffff !important;
}

.sidebar {
    background: linear-gradient(160deg, #174E43, #103B34) !important;
}

.sidebar-brand {
    padding: 12px !important;
    margin-bottom: 38px !important;
}

.brand-info h2 {
    color: #ffffff !important;
}

.brand-info span {
    color: #B8DCCE !important;
    background: transparent !important;
}

.menu-title {
    color: #91BCAF !important;
}

.sidebar-menu a {
    color: #D5E9E1 !important;
    background: transparent !important;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,.09) !important;
    color: #ffffff !important;
}

.sidebar-menu a.active {
    background: #286F5D !important;
    color: #ffffff !important;
    box-shadow: inset 3px 0 #B9E6C9 !important;
}

.sidebar-bottom a {
    color: #FFE0D5 !important;
    background: rgba(255,255,255,.13) !important;
    border: 1px solid rgba(255,255,255,.18) !important;
}

.sidebar-bottom a:hover {
    background: rgba(255,255,255,.19) !important;
    color: #ffffff !important;
}
    </style>
</head>

<body>

<div class="admin-layout">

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
        <a href="pesanan.php">🛍️ Kelola Pesanan</a>
        <a href="pelanggan.php">👥 Data Pelanggan</a>
        <a href="laporan.php" class="active">📊 Laporan Penjualan</a>
        <a href="../index.php">🌐 Lihat Website</a>
    </nav>

    <div class="sidebar-bottom">
        <a href="logout.php">🚪 Logout</a>
    </div>

</aside>

    <!-- KONTEN UTAMA -->
    <main class="admin-content">

        <div class="report-intro no-print">
            <h1>📊 Laporan Penjualan</h1>
            <p>
                Pantau transaksi, ringkasan pendapatan, dan aktivitas
                penjualan Sembako-Kita.
            </p>
        </div>

        <!-- FILTER TANGGAL -->
        <section class="admin-panel report-filter-section no-print">

            <h2>🔎 Filter Laporan</h2>

            <p>
                Pilih rentang tanggal untuk menampilkan laporan penjualan.
            </p>

            <form method="GET" class="report-filter">

                <div class="report-field">
                    <label for="mulai">Tanggal Mulai</label>
                    <input
                        type="date"
                        id="mulai"
                        name="mulai"
                        value="<?= e($tanggalMulai) ?>"
                        required
                    >
                </div>

                <div class="report-field">
                    <label for="akhir">Tanggal Akhir</label>
                    <input
                        type="date"
                        id="akhir"
                        name="akhir"
                        value="<?= e($tanggalAkhir) ?>"
                        required
                    >
                </div>

                <div class="report-actions">
                    <button type="submit" class="btn-report">
                        Tampilkan
                    </button>

                    <a href="laporan.php" class="btn-reset">
                        Reset
                    </a>

                    <button
                        type="button"
                        class="btn-print"
                        onclick="window.print()"
                    >
                        🖨 Cetak PDF
                    </button>
                </div>

            </form>

        </section>

        <!-- RINGKASAN UTAMA -->
        <section class="report-summary">

            <div class="report-stat">
                <p>Total Pesanan</p>
                <strong>
                    <?= number_format((int)$ringkasan["total_pesanan"], 0, ",", ".") ?>
                </strong>
            </div>

            <div class="report-stat">
                <p>Pesanan Selesai</p>
                <strong>
                    <?= number_format((int)$ringkasan["pesanan_selesai"], 0, ",", ".") ?>
                </strong>
            </div>

            <div class="report-stat">
                <p>Pesanan Pending</p>
                <strong>
                    <?= number_format((int)$ringkasan["pesanan_pending"], 0, ",", ".") ?>
                </strong>
            </div>

            <div class="report-stat">
                <p>Pendapatan Pesanan Selesai</p>
                <strong>
                    <?= rupiah($ringkasan["total_pendapatan"]) ?>
                </strong>
            </div>

        </section>

        <!-- DOKUMEN LAPORAN -->
        <section class="report-document">

            <div class="report-document-header">

                <div class="report-logo">SK</div>

                <div class="report-brand">
                    <h2>SEMBAKO-KITA</h2>
                    <p>Laporan administrasi penjualan dan transaksi</p>
                </div>

            </div>

            <h2 class="report-document-title">
                Laporan Penjualan
            </h2>

            <p class="report-period">
                Periode
                <strong><?= e(tanggalIndonesia($tanggalMulai)) ?></strong>
                sampai
                <strong><?= e(tanggalIndonesia($tanggalAkhir)) ?></strong>
            </p>

            <h3 class="report-section-title">
                A. Ringkasan Penjualan
            </h3>

            <div class="report-summary">

                <div class="report-stat">
                    <p>Total Pesanan</p>
                    <strong>
                        <?= number_format((int)$ringkasan["total_pesanan"], 0, ",", ".") ?>
                    </strong>
                </div>

                <div class="report-stat">
                    <p>Pesanan Selesai</p>
                    <strong>
                        <?= number_format((int)$ringkasan["pesanan_selesai"], 0, ",", ".") ?>
                    </strong>
                </div>

                <div class="report-stat">
                    <p>Pesanan Pending</p>
                    <strong>
                        <?= number_format((int)$ringkasan["pesanan_pending"], 0, ",", ".") ?>
                    </strong>
                </div>

                <div class="report-stat">
                    <p>Pendapatan Pesanan Selesai</p>
                    <strong>
                        <?= rupiah($ringkasan["total_pendapatan"]) ?>
                    </strong>
                </div>

            </div>

            <h3 class="report-section-title">
                B. Rincian Transaksi
            </h3>

            <div class="report-table-wrap">

                <table class="report-table">

                    <thead>
                        <tr>
                            <th class="center">No.</th>
                            <th>Nomor Invoice</th>
                            <th class="center">ID Pelanggan</th>
                            <th>Tanggal Pesanan</th>
                            <th class="money">Total Produk</th>
                            <th class="money">Ongkir</th>
                            <th class="money">Total Bayar</th>
                            <th>Status Pesanan</th>
                            <th>Status Pembayaran</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($totalBaris > 0): ?>

                        <?php $no = 1; ?>

                        <?php while ($row = mysqli_fetch_assoc($resultPesanan)): ?>

                            <?php
                            $status = (string)($row["status"] ?? "");
                            $pembayaran = (string)($row["payment_status"] ?? "");

                            $kelasStatus = "";

                            if ($status === "pending") {
                                $kelasStatus = "status-pending";
                            } elseif (
                                in_array($status, ["dibatalkan", "batal"], true)
                            ) {
                                $kelasStatus = "status-batal";
                            }
                            ?>

                            <tr>

                                <td class="center"><?= $no++ ?></td>

                                <td>
                                    <span class="invoice-number">
                                        <?= e($row["invoice_number"] ?: "ORD-" . $row["id"]) ?>
                                    </span>
                                </td>

                                <td class="center">
                                    <?= $row["user_id"] !== null
                                        ? (int)$row["user_id"]
                                        : "-" ?>
                                </td>

                                <td>
                                    <?= e(date(
                                        "d-m-Y H:i",
                                        strtotime($row["created_at"])
                                    )) ?>
                                </td>

                                <td class="money">
                                    <?= rupiah($row["total_price"]) ?>
                                </td>

                                <td class="money">
                                    <?= rupiah($row["shipping_cost"]) ?>
                                </td>

                                <td class="money">
                                    <strong>
                                        <?= rupiah($row["grand_total"]) ?>
                                    </strong>
                                </td>

                                <td>
                                    <span class="status <?= e($kelasStatus) ?>">
                                        <?= e(ucfirst(str_replace("_", " ", $status))) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="status status-payment">
                                        <?= e(ucfirst(str_replace("_", " ", $pembayaran))) ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="report-empty">
                                Belum ada transaksi pada periode laporan ini.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="report-document-footer">
                <span>Dokumen laporan internal Sembako-Kita</span>

                <span>
                    Dicetak pada <?= e($tanggalCetak) ?> |
                    <?= $totalBaris ?> transaksi
                </span>
            </div>

            <div class="report-signature">

                <div class="report-signature-box">

                    <p>
                        Mengetahui,<br>
                        Admin Sembako-Kita
                    </p>

                    <div class="signature-space"></div>

                    <strong>( ____________________ )</strong>

                </div>

            </div>

        </section>

    </main>

</div>

<?php
mysqli_stmt_close($stmtPesanan);
?>

</body>
</html>
