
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
mysqli_stmt_bind_param($stmtRingkasan, "ss", $tanggalMulai, $tanggalAkhir);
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
mysqli_stmt_bind_param($stmtPesanan, "ss", $tanggalMulai, $tanggalAkhir);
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

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="admin.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: "Nunito Sans", Arial, sans-serif !important;
            color: #24433D;
            background: #F3F8F5;
        }

        /* INTRO */
        .report-intro {
            margin-bottom: 24px;
        }

        .report-intro h1 {
            margin: 0 0 7px;
            color: #174D46;
            font-size: 27px;
            font-weight: 900;
        }

        .report-intro p {
            margin: 0;
            color: #48665E;
            line-height: 1.6;
        }

        /* FILTER LAPORAN */
.report-filter-section {
    padding: 24px 26px !important;
    margin-bottom: 25px;
    background: #FFFFFF !important;
    border: 1px solid #E3EEE8 !important;
    border-radius: 18px !important;
    box-shadow: 0 5px 18px rgba(24, 74, 54, .05);
}

.filter-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    margin-bottom: 22px;
}

.filter-heading-icon {
    width: 44px;
    height: 44px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: #E2F2E8;
    font-size: 20px;
}

.filter-heading h2 {
    margin: 0 0 4px;
    color: #174B3B;
    font-size: 17px;
    font-weight: 900;
}

.filter-heading p {
    margin: 0;
    color: #82948A;
    font-size: 12px;
    line-height: 1.5;
}

.report-filter {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
    align-items: end;
    gap: 15px;
}

.report-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
}

.report-field label {
    color: #38594A;
    font-size: 12px;
    font-weight: 800;
}

.report-field input {
    width: 100%;
    min-height: 44px;
    padding: 0 13px;
    border: 1px solid #DCE9E1;
    border-radius: 10px;
    background: #FAFCFA;
    color: #315344;
    font-family: inherit;
    font-size: 13px;
    outline: none;
    transition: .2s ease;
}

.report-field input:focus {
    border-color: #359F80;
    background: #FFFFFF;
    box-shadow: 0 0 0 3px rgba(53,159,128,.10);
}

.report-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.report-actions button,
.report-actions a {
    min-height: 44px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 15px;
    border-radius: 10px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition: .2s ease;
}

.btn-report {
    background: #25866A;
    color: #FFFFFF;
    border: 1px solid #25866A !important;
}

.btn-report:hover {
    background: #176B53;
    transform: translateY(-1px);
}

.btn-reset {
    background: #F1F5F2;
    color: #64776C;
    border: 1px solid #E0E9E2 !important;
}

.btn-reset:hover {
    background: #E5EEE7;
}

.btn-print {
    background: #FFF0D2;
    color: #96651D;
    border: 1px solid #F0DDAF !important;
}

.btn-print:hover {
    background: #FFE5AE;
    transform: translateY(-1px);
}

/* RESPONSIVE FILTER */
@media (max-width: 1100px) {
    .report-filter {
        grid-template-columns: 1fr 1fr;
    }

    .report-actions {
        grid-column: 1 / -1;
    }
}

@media (max-width: 600px) {
    .report-filter-section {
        padding: 19px !important;
    }

    .report-filter {
        grid-template-columns: 1fr;
    }

    .report-actions {
        grid-column: auto;
    }

    .report-actions button,
    .report-actions a {
        flex: 1;
    }
}

        /* RINGKASAN PENJUALAN */
.report-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 25px;
}

.report-stat {
    position: relative;
    overflow: hidden;
    padding: 21px 20px;
    border-radius: 16px;
    box-shadow: 0 4px 14px rgba(30, 70, 50, .04);
    transition: .2s ease;
}

.report-stat:nth-child(1) {
    background: #DDF3E4 !important;
}

.report-stat:nth-child(2) {
    background: #E2EBFA !important;
}

.report-stat:nth-child(3) {
    background: #FFF0D2 !important;
}

.report-stat:nth-child(4) {
    background: #F0E8FA !important;
}

.report-stat:hover {
    transform: translateY(-3px);
}

.report-stat p {
    margin: 0 0 12px;
    color: #718780;
    font-size: 12px;
    font-weight: 800;
}

.report-stat strong {
    display: block;
    color: #26764A;
    font-size: 25px;
    font-weight: 900;
    overflow-wrap: anywhere;
}

.report-stat:nth-child(2) strong {
    color: #5275A5;
}

.report-stat:nth-child(3) strong {
    color: #A97520;
}

.report-stat:nth-child(4) strong {
    color: #8056A8;
    font-size: 21px;
}

@media (max-width: 1000px) {
    .report-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 500px) {
    .report-summary {
        grid-template-columns: 1fr;
    }
}

        /* DOKUMEN LAPORAN */
        .report-document {
            width: 100%;
            min-width: 0;
            padding: 27px;
            background: #FFFFFF;
            border-radius: 15px;
            box-shadow: 0 4px 18px rgba(0,0,0,.04);
        }

        .report-document-header {
            display: flex;
            align-items: center;
            gap: 16px;
            padding-bottom: 20px;
            border-bottom: 3px solid #258F83;
        }

        .report-logo {
            width: 58px;
            height: 58px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 13px;
            background: #E9F5D8;
            color: #258F83;
            font-size: 23px;
            font-weight: 900;
        }

        .report-brand h2 {
            margin: 0;
            color: #258F83;
            font-size: 23px;
            font-weight: 900;
            letter-spacing: .5px;
        }

        .report-brand p {
            margin: 5px 0 0;
            color: #637C74;
            font-size: 12px;
        }

        .report-document-title {
            margin: 25px 0 5px;
            text-align: center;
            color: #174D46;
            font-size: 21px;
            font-weight: 900;
            text-transform: uppercase;
        }

        .report-period {
            margin: 0 0 25px;
            text-align: center;
            color: #637C74;
            font-size: 13px;
        }

        .report-section-title {
            margin: 24px 0 13px;
            color: #24433D;
            font-size: 15px;
            font-weight: 900;
        }

        .report-document .report-summary {
            margin-bottom: 24px;
        }

        /* TABEL */
        .report-table-wrap {
            width: 100%;
            max-width: 100%;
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
            background: #EAF6F1;
            color: #54736A;
            text-align: left;
            font-weight: 900;
            white-space: nowrap;
            border-bottom: 1px solid #D8E8E1;
        }

        .report-table td {
            padding: 13px 11px;
            color: #35584F;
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
            color: #258F83;
            font-weight: 800;
            white-space: nowrap;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            background: #E5F3ED;
            color: #187D68;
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
            color: #718780 !important;
        }

        /* FOOTER */
        .report-document-footer {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin-top: 22px;
            padding-top: 13px;
            border-top: 1px solid #E5ECEA;
            color: #718780;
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
            color: #35584F;
            font-size: 12px;
        }

        .signature-space {
            height: 65px;
        }

        .print-only {
            display: none;
        }

        
/* ==============================
   SIDEBAR - SAMA DENGAN DASHBOARD
============================== */

.admin-layout {
    display: block !important;
    width: 100% !important;
    min-height: 100vh;
    margin: 0;
    padding: 0;
}

.sidebar {
    width: 255px !important;
    min-width: 255px !important;
    height: 100vh !important;
    position: fixed !important;
    left: 0;
    top: 0;
    bottom: 0;
    background: #103B34 !important;
    background-image: none !important;
    color: white !important;
    padding: 28px 17px !important;
    display: flex !important;
    flex-direction: column !important;
    box-shadow: 7px 0 25px rgba(15,65,57,.13);
    z-index: 100 !important;
    overflow-y: auto;
    box-sizing: border-box;
}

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
    min-width: 46px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    background: #E9F5D8 !important;
    border-radius: 14px !important;
    font-size: 23px !important;
    flex-shrink: 0 !important;
}

.sidebar .brand-info h2 {
    margin: 0 !important;
    color: #FFFFFF !important;
    font-size: 18px !important;
    font-weight: 900 !important;
    line-height: 1.2 !important;
}

.sidebar .brand-info span {
    display: inline-block !important;
    margin-top: 4px !important;
    padding: 0 !important;
    border: none !important;
    background: transparent !important;
    color: #B8DCCE !important;
    font-size: 9px !important;
    font-weight: 800 !important;
    letter-spacing: 1.7px !important;
}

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
    border-radius: 11px !important;
    color: #D5E9E1 !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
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

/* LOGOUT TEPAT DI BAWAH KEMBALI KE TOKO */
.sidebar-bottom {
    margin-top: 4px !important;
    padding: 0 !important;
    width: 100% !important;
    background: transparent !important;
}

.sidebar-bottom .logout-link {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-start !important;
    gap: 12px !important;
    width: 100% !important;
    box-sizing: border-box !important;
    padding: 13px 14px !important;
    margin: 0 !important;
    border-radius: 11px !important;
    color: #FFE0D5 !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
    text-align: left !important;
    background: transparent !important;
    border: none !important;
    transition: .2s ease !important;
}

.sidebar-bottom .logout-link:hover {
    background: rgba(255,255,255,.09) !important;
    color: white !important;
}

/* KONTEN UTAMA */
.admin-content {
    display: block !important;
    position: relative !important;
    margin-left: 255px !important;
    width: calc(100% - 255px) !important;
    max-width: calc(100% - 255px) !important;
    min-width: 0 !important;
    min-height: 100vh;
    padding: 30px !important;
    box-sizing: border-box !important;
    overflow-x: hidden;
    background: #F3F8F5 !important;
    color: #24433D !important;
}

/* RESPONSIVE */
@media (max-width: 900px) {
    .sidebar {
        position: relative !important;
        width: 100% !important;
        min-width: 0 !important;
        height: auto !important;
        min-height: auto !important;
        padding: 17px !important;
    }

    .sidebar-menu {
        display: grid !important;
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: 7px !important;
    }

    .sidebar-menu a {
        justify-content: center !important;
        text-align: center !important;
        padding: 12px 5px !important;
        font-size: 11px !important;
    }

    .menu-title,
    .sidebar-bottom {
        display: none !important;
    }

    .admin-content {
        margin-left: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        padding: 22px !important;
    }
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
                color: #263D3A !important;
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
                max-width: 100% !important;
                background: white !important;
            }

            .admin-content > .report-summary {
                display: none !important;
            }

            .report-summary {
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 7px !important;
                margin-bottom: 15px !important;
            }

            .report-stat {
                padding: 10px;
                box-shadow: none;
                border: 1px solid #DCE5E5;
                border-left: 3px solid #258F83;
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
                background: #EAF6F1 !important;
                color: #24433D !important;
                border: 1px solid #B9CECA;
            }

            .report-table td {
                padding: 6px 5px;
                border: 1px solid #DCE5E5;
                color: #24433D !important;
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
                color: #263D3A !important;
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
        /* HEADER LAPORAN PENJUALAN */
.report-header {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 27px 30px;
    margin-bottom: 27px;
    border-radius: 20px;
    background: linear-gradient(115deg, #155C49, #25866A, #55AD83);
    box-shadow: 0 8px 22px rgba(27, 78, 61, .13);
}

.report-eyebrow {
    display: block;
    color: #C8EBDD;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.8px;
    margin-bottom: 7px;
}

.report-header h1 {
    color: #FFF !important;
    font-size: 27px;
    font-weight: 900;
    margin: 0 0 5px;
}

.report-header p {
    color: #E0F4E9 !important;
    font-size: 13px;
    margin: 0;
}

.report-header-icon {
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background: rgba(255,255,255,.17);
    border: 1px solid rgba(255,255,255,.23);
    border-radius: 17px;
    font-size: 29px;
}

/* KARTU RINGKASAN LAPORAN */
.report-summary .summary-card:nth-child(1) {
    background: linear-gradient(120deg, #DDF3E4, #F2FAF3) !important;
    border: 1px solid #BFE2CA !important;
}

.report-summary .summary-card:nth-child(2) {
    background: linear-gradient(120deg, #E2EBFA, #F5F8FF) !important;
    border: 1px solid #C9D8F0 !important;
}

.report-summary .summary-card:nth-child(3) {
    background: linear-gradient(120deg, #FFF0D2, #FFFAEF) !important;
    border: 1px solid #F0D9A9 !important;
}

.report-summary .summary-card:nth-child(4) {
    background: linear-gradient(120deg, #F0E8FA, #FAF6FF) !important;
    border: 1px solid #DFD0F0 !important;
}

.report-summary .summary-card {
    transition: .2s ease;
}

.report-summary .summary-card:hover {
    transform: translateY(-3px);
}

@media (max-width: 600px) {
    .report-header {
        padding: 21px 19px;
    }

    .report-header h1 {
        font-size: 22px;
    }

    .report-header-icon {
        width: 48px;
        height: 48px;
        font-size: 23px;
    }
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
            <a href="../index.php">🛒 Kembali ke Toko</a>
        </nav>

        <div class="sidebar-bottom">
            <a href="logout.php" class="logout-link">🚪 Logout</a>
        </div>

    </aside>

    <!-- KONTEN UTAMA -->
    <main class="admin-content">

        <header class="report-header no-print">
    <div>
        <span class="report-eyebrow">MANAJEMEN TOKO SEMBAKOKITA</span>
        <h1>Laporan Penjualan 📊</h1>
        <p>Pantau transaksi, ringkasan pendapatan, dan aktivitas penjualan Sembako-Kita.</p>
    </div>
    <div class="report-header-icon">📊</div>
</header>

       <!-- FILTER TANGGAL -->
<section class="report-filter-section no-print">

    <div class="filter-heading">
        <div class="filter-heading-icon">🔎</div>

        <div>
            <h2>Filter Laporan</h2>
            <p>Pilih rentang tanggal untuk menampilkan laporan penjualan.</p>
        </div>
    </div>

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
                <strong><?= rupiah($ringkasan["total_pendapatan"]) ?></strong>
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

            <h2 class="report-document-title">Laporan Penjualan</h2>

            <p class="report-period">
                Periode
                <strong><?= e(tanggalIndonesia($tanggalMulai)) ?></strong>
                sampai
                <strong><?= e(tanggalIndonesia($tanggalAkhir)) ?></strong>
            </p>

            <h3 class="report-section-title">A. Ringkasan Penjualan</h3>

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
                    <strong><?= rupiah($ringkasan["total_pendapatan"]) ?></strong>
                </div>
            </div>

            <h3 class="report-section-title">B. Rincian Transaksi</h3>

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
                            } elseif (in_array($status, ["dibatalkan", "batal"], true)) {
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
                                    <?= $row["user_id"] !== null ? (int)$row["user_id"] : "-" ?>
                                </td>

                                <td>
                                    <?= e(date("d-m-Y H:i", strtotime($row["created_at"]))) ?>
                                </td>

                                <td class="money">
                                    <?= rupiah($row["total_price"]) ?>
                                </td>

                                <td class="money">
                                    <?= rupiah($row["shipping_cost"]) ?>
                                </td>

                                <td class="money">
                                    <strong><?= rupiah($row["grand_total"]) ?></strong>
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
