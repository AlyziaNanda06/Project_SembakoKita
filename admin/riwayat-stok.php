
<?php
session_name("SEMBAKOKITA_ADMIN");
session_start();

require_once __DIR__ . '/../koneksi.php';

// Keamanan login admin
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Filter pencarian
$cari = trim($_GET['cari'] ?? '');
$jenis = $_GET['jenis'] ?? '';
$tanggalAwal = $_GET['tanggal_awal'] ?? '';
$tanggalAkhir = $_GET['tanggal_akhir'] ?? '';

if (!in_array($jenis, ['', 'IN', 'OUT'], true)) {
    $jenis = '';
}

// Validasi tanggal
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalAwal) ||
    !strtotime($tanggalAwal)) {
    $tanggalAwal = '';
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalAkhir) ||
    !strtotime($tanggalAkhir)) {
    $tanggalAkhir = '';
}

if ($tanggalAwal && $tanggalAkhir && $tanggalAwal > $tanggalAkhir) {
    $tanggalAkhir = '';
}

// Susun kondisi pencarian
$where = [];

if ($cari !== '') {
    $keyword = mysqli_real_escape_string($conn, $cari);
    $where[] = "(p.name LIKE '%$keyword%' OR sh.description LIKE '%$keyword%')";
}

if ($jenis !== '') {
    $where[] = "sh.type = '" . mysqli_real_escape_string($conn, $jenis) . "'";
}

if ($tanggalAwal !== '') {
    $where[] = "sh.created_at >= '" . mysqli_real_escape_string($conn, $tanggalAwal) . " 00:00:00'";
}

if ($tanggalAkhir !== '') {
    $where[] = "sh.created_at <= '" . mysqli_real_escape_string($conn, $tanggalAkhir) . " 23:59:59'";
}

$whereSQL = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';


// PAGINATION
$batas = 10;
$halaman = max(1, (int)($_GET['halaman'] ?? 1));

// Hitung seluruh data sesuai filter
$sqlCount = "SELECT COUNT(*) AS total
             FROM stock_histories sh
             LEFT JOIN products p ON p.id = sh.product_id
             $whereSQL";

$resultCount = mysqli_query($conn, $sqlCount);

if (!$resultCount) {
    die("Gagal menghitung riwayat stok: " . mysqli_error($conn));
}

$totalBaris = (int)mysqli_fetch_assoc($resultCount)['total'];

$totalHalaman = max(1, (int)ceil($totalBaris / $batas));

if ($halaman > $totalHalaman) {
    $halaman = $totalHalaman;
}

$offset = ($halaman - 1) * $batas;

// Ambil riwayat stok sesuai halaman
$sql = "SELECT
            sh.id,
            sh.product_id,
            p.name AS nama_produk,
            sh.type,
            sh.quantity,
            sh.description,
            sh.created_at
        FROM stock_histories sh
        LEFT JOIN products p ON p.id = sh.product_id
        $whereSQL
        ORDER BY sh.created_at DESC, sh.id DESC
        LIMIT $batas OFFSET $offset";

$result = mysqli_query($conn, $sql);

if (!$result) {
    die("Gagal mengambil riwayat stok: " . mysqli_error($conn));
}

// Statistik mengikuti hasil filter
$sqlStatistik = "SELECT
    COALESCE(SUM(CASE WHEN sh.type = 'IN' THEN sh.quantity ELSE 0 END), 0) AS total_masuk,
    COALESCE(SUM(CASE WHEN sh.type = 'OUT' THEN sh.quantity ELSE 0 END), 0) AS total_keluar,
    COUNT(*) AS total_transaksi
    FROM stock_histories sh
    LEFT JOIN products p ON p.id = sh.product_id
    $whereSQL";

$resultStatistik = mysqli_query($conn, $sqlStatistik);
$statistik = mysqli_fetch_assoc($resultStatistik);

$totalMasuk = (int)$statistik['total_masuk'];
$totalKeluar = (int)$statistik['total_keluar'];
$totalTransaksi = (int)$statistik['total_transaksi'];

// Parameter filter untuk navigasi halaman
$queryParams = $_GET;
unset($queryParams['halaman']);

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Stok - SembakoKita</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin.css">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Nunito Sans', sans-serif;
            background: #F3F8F5;
            color: #183B32;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* KONTEN */
        .content {
            flex: 1;
            min-width: 0;
            padding: 35px 42px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 32px;
        }

        .page-label {
            color: #39836A;
            font-size: 11px;
            font-weight: 900;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .topbar h1 {
            font-size: 29px;
            font-weight: 900;
            color: #174E43;
        }

        .topbar p {
            color: #81948B;
            font-size: 13px;
            margin-top: 7px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            background: white;
            padding: 11px 17px;
            border: 1px solid #E5EEE8;
            border-radius: 14px;
            box-shadow: 0 5px 18px rgba(30,75,57,.04);
        }

        .profile-icon {
            width: 40px;
            height: 40px;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #E5F4EB;
            color: #28765B;
            border-radius: 12px;
            font-size: 19px;
        }

        .profile-info strong,
        .profile-info span {
            display: block;
        }

        .profile-info strong {
            font-size: 13px;
        }

        .profile-info span {
            color: #91A198;
            font-size: 11px;
            margin-top: 3px;
        }

        /* STATISTIK */
        .summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            padding: 23px;
            border: 1px solid #E6EEE8;
            border-radius: 17px;
            box-shadow: 0 6px 20px rgba(30,75,57,.035);
        }

        .summary-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .summary-card h3 {
            color: #82938A;
            font-size: 12px;
            font-weight: 800;
        }

        .summary-icon {
            width: 39px;
            height: 39px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            font-size: 18px;
        }

        .icon-in {
            background: #E2F5E9;
        }

        .icon-out {
            background: #FFF0E9;
        }

        .icon-total {
            background: #EAF0FB;
        }

        .summary-card strong {
            display: block;
            font-size: 29px;
            font-weight: 900;
            margin-top: 13px;
        }

        .masuk {
            color: #20966A;
        }

        .keluar {
            color: #E17B55;
        }

        .total {
            color: #5275A5;
        }

        /* TABEL DAN FILTER */
        .table-card {
            background: white;
            padding: 25px;
            border: 1px solid #E6EEE8;
            border-radius: 18px;
            box-shadow: 0 6px 22px rgba(30,75,57,.04);
        }

        .table-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .table-heading h2 {
            font-size: 18px;
            font-weight: 900;
            color: #204C3F;
        }

        .table-heading p {
            font-size: 12px;
            color: #94A39B;
            margin-top: 5px;
        }

        .result-count {
            background: #EAF5EE;
            color: #398263;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 800;
            white-space: nowrap;
        }

        .filter-form {
            display: grid;
            grid-template-columns: 1.5fr 1fr 1fr 1fr auto auto;
            gap: 10px;
            padding: 16px;
            background: #F7FAF7;
            border: 1px solid #EAF0EB;
            border-radius: 13px;
            margin-bottom: 20px;
            align-items: end;
        }

        .filter-group label {
            display: block;
            color: #61776B;
            font-size: 11px;
            font-weight: 800;
            margin-bottom: 7px;
        }

        .filter-group input,
        .filter-group select {
            width: 100%;
            height: 40px;
            border: 1px solid #DDE8E0;
            border-radius: 8px;
            padding: 0 10px;
            background: white;
            color: #345447;
            font-family: inherit;
            font-size: 12px;
            outline: none;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            border-color: #4B9A75;
            box-shadow: 0 0 0 3px rgba(75,154,117,.1);
        }

        .btn {
            height: 40px;
            border: none;
            border-radius: 8px;
            padding: 0 15px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            white-space: nowrap;
        }

        .btn-filter {
            background: #26765A;
            color: white;
        }

        .btn-filter:hover {
            background: #195B43;
        }

        .btn-reset {
            background: #E9F0EB;
            color: #527263;
        }

        .btn-reset:hover {
            background: #DCE9DF;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 780px;
        }

        th {
            padding: 14px 13px;
            background: #F1F7F2;
            color: #547365;
            text-align: left;
            font-size: 11px;
            font-weight: 900;
            letter-spacing: .3px;
            white-space: nowrap;
        }

        th:first-child {
            border-radius: 8px 0 0 8px;
        }

        th:last-child {
            border-radius: 0 8px 8px 0;
        }

        td {
            padding: 16px 13px;
            border-bottom: 1px solid #EDF2EE;
            color: #536E60;
            font-size: 12px;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #FAFCFA;
        }

        .number-cell {
            color: #9BAAA1;
            font-weight: 800;
        }

        .product-name {
            color: #245641;
            font-weight: 800;
        }

        .date-cell {
            white-space: nowrap;
            color: #81938A;
        }

        .quantity {
            font-weight: 900;
            color: #345E4B;
        }

        .badge {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 900;
            white-space: nowrap;
        }

        .badge-in {
            background: #E0F5E9;
            color: #21845C;
        }

        .badge-out {
            background: #FFF0E9;
            color: #D66F4C;
        }

        .empty-state {
            text-align: center;
            padding: 45px 15px;
            color: #91A399;
        }

        .empty-state span {
            display: block;
            font-size: 32px;
            margin-bottom: 10px;
        }

        .empty-state strong {
            display: block;
            color: #547365;
            font-size: 14px;
            margin-bottom: 5px;
        }

        footer {
            text-align: center;
            color: #98A79E;
            font-size: 11px;
            padding: 28px 0 8px;
        }

/* PAGINATION */
.pagination {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-top: 22px;
    padding-top: 18px;
    border-top: 1px solid #EDF2EE;
}

.pagination-info {
    color: #82938A;
    font-size: 12px;
    font-weight: 700;
}

.pagination-buttons {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}

.page-btn {
    min-width: 35px;
    height: 35px;
    padding: 0 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #E2ECE5;
    border-radius: 8px;
    color: #527263;
    background: white;
    text-decoration: none;
    font-size: 11px;
    font-weight: 800;
    transition: .2s;
}

.page-btn:hover {
    background: #EAF5EE;
    border-color: #A8D5B8;
}

.page-btn.active {
    background: #26765A;
    border-color: #26765A;
    color: white;
}

.page-btn.disabled {
    opacity: .4;
    pointer-events: none;
}

        /* RESPONSIVE */
        @media (max-width: 1100px) {
            .content {
                padding: 28px 24px;
            }

            .filter-form {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media (max-width: 760px) {
            .layout {
                flex-direction: column;
            }

            .content {
                padding: 23px 15px;
            }

            .topbar {
                align-items: flex-start;
            }

            .topbar h1 {
                font-size: 24px;
            }

            .admin-profile {
                padding: 7px;
            }

            .profile-info {
                display: none;
            }

            .summary {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .summary-card {
                padding: 18px;
            }

            .table-card {
                padding: 16px;
            }

            .filter-form {
                grid-template-columns: 1fr 1fr;
            }

            .table-heading {
                align-items: flex-start;
            }
        }

        @media (max-width: 420px) {
            .filter-form {
                grid-template-columns: 1fr;
            }

            .table-heading {
                flex-direction: column;
            }
        }
        .heading-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.btn-export-excel {
    background: #15803d;
    color: white;
    text-decoration: none;
    border: none;
}

.btn-export-pdf {
    background: #dc2626;
    color: white;
    text-decoration: none;
    border: none;
}

.btn-export-excel:hover,
.btn-export-pdf:hover {
    opacity: 0.85;
    color: white;
}

@media (max-width: 768px) {
    .heading-actions {
        width: 100%;
    }
}

/* ==========================================
   HEADER RIWAYAT STOK
========================================== */

.stock-welcome .welcome-label {
    display: block;
    color: #359F75;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.7px;
    margin-bottom: 7px;
}

.stock-welcome h1 {
    color: #174D3D !important;
    font-size: 27px !important;
    font-weight: 900 !important;
}

.stock-welcome p {
    color: #82968B !important;
    font-size: 13px !important;
    margin-top: 6px !important;
}

/* ==========================================
   KARTU STATISTIK
========================================== */

.summary {
    display: grid !important;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px !important;
    margin-bottom: 27px !important;
}

.summary-card {
    position: relative;
    overflow: hidden;
    padding: 23px !important;
    background: #FFFFFF !important;
    border: 1px solid #E0ECE5 !important;
    border-radius: 18px !important;
    box-shadow: 0 7px 22px rgba(27, 78, 61, .06) !important;
    transition: .2s ease;
}

.summary-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 11px 25px rgba(27, 78, 61, .10) !important;
}

.summary-card h3 {
    color: #71877A !important;
    font-size: 12px !important;
    font-weight: 800 !important;
}

.summary-icon {
    width: 48px !important;
    height: 48px !important;
    border-radius: 14px !important;
    font-size: 22px !important;
}

.icon-in {
    background: #E0F3E7 !important;
}

.icon-out {
    background: #FFF0E6 !important;
}

.icon-total {
    background: #E8F0FA !important;
}

.summary-card strong {
    margin-top: 15px !important;
    font-size: 30px !important;
    font-weight: 900 !important;
}

.masuk {
    color: #258354 !important;
}

.keluar {
    color: #D77A4E !important;
}

.total {
    color: #5275A5 !important;
}

/* ==========================================
   KARTU DAFTAR RIWAYAT
========================================== */

.table-card {
    padding: 26px !important;
    background: #FFFFFF !important;
    border: 1px solid #E0ECE5 !important;
    border-radius: 20px !important;
    box-shadow: 0 8px 26px rgba(27, 78, 61, .06) !important;
}

.table-heading {
    align-items: center !important;
    margin-bottom: 23px !important;
}

.table-heading h2 {
    color: #174D3D !important;
    font-size: 19px !important;
    font-weight: 900 !important;
}

.table-heading p {
    color: #87998E !important;
    font-size: 12px !important;
    margin-top: 5px !important;
}

.heading-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 9px !important;
    flex-wrap: wrap;
}

.result-count {
    padding: 9px 13px !important;
    background: #E8F5EC !important;
    color: #347A55 !important;
    border: 1px solid #D5EBDD;
    border-radius: 10px !important;
    font-size: 11px !important;
    font-weight: 900 !important;
}

/* TOMBOL EXPORT */

.btn-export-excel,
.btn-export-pdf {
    height: 39px !important;
    padding: 0 14px !important;
    border-radius: 10px !important;
    font-size: 11px !important;
    font-weight: 900 !important;
    transition: .2s ease;
}

.btn-export-excel {
    background: #267653 !important;
    color: #FFFFFF !important;
}

.btn-export-pdf {
    background: #C85B50 !important;
    color: #FFFFFF !important;
}

.btn-export-excel:hover {
    background: #185C40 !important;
    transform: translateY(-2px);
}

.btn-export-pdf:hover {
    background: #A9433B !important;
    transform: translateY(-2px);
}

/* ==========================================
   FILTER PENCARIAN
========================================== */

.filter-form {
    display: grid !important;
    grid-template-columns: 1.5fr 1fr 1fr 1fr auto auto;
    gap: 12px !important;
    padding: 19px !important;
    margin-bottom: 23px !important;
    background: #F6FAF7 !important;
    border: 1px solid #E3EEE6 !important;
    border-radius: 15px !important;
}

.filter-group label {
    color: #456B56 !important;
    font-size: 11px !important;
    font-weight: 900 !important;
    margin-bottom: 8px !important;
}

.filter-group input,
.filter-group select {
    height: 43px !important;
    padding: 0 12px !important;
    background: #FFFFFF !important;
    border: 1px solid #DCE9E0 !important;
    border-radius: 10px !important;
    color: #345447 !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 12px !important;
    font-weight: 600;
    transition: .2s ease;
}

.filter-group input:focus,
.filter-group select:focus {
    outline: none !important;
    border-color: #359F75 !important;
    box-shadow: 0 0 0 4px rgba(53,159,117,.10) !important;
}

.btn-filter,
.btn-reset {
    height: 43px !important;
    padding: 0 17px !important;
    border-radius: 10px !important;
    font-size: 12px !important;
    font-weight: 900 !important;
    transition: .2s ease;
}

.btn-filter {
    background: #287A59 !important;
    color: #FFFFFF !important;
}

.btn-filter:hover {
    background: #195D42 !important;
    transform: translateY(-2px);
}

.btn-reset {
    background: #E7F0E9 !important;
    color: #527362 !important;
}

.btn-reset:hover {
    background: #D6E7DA !important;
}

/* ==========================================
   TABEL RIWAYAT STOK
========================================== */

.table-responsive {
    border: 1px solid #E8F0EA;
    border-radius: 13px;
    overflow-x: auto;
}

table {
    min-width: 800px !important;
    border-collapse: separate !important;
    border-spacing: 0 !important;
}

th {
    padding: 15px 14px !important;
    background: #EDF6F0 !important;
    color: #426B54 !important;
    font-size: 11px !important;
    font-weight: 900 !important;
    letter-spacing: .3px;
}

th:first-child,
th:last-child {
    border-radius: 0 !important;
}

td {
    padding: 16px 14px !important;
    color: #5D7567 !important;
    border-bottom: 1px solid #EDF2EE !important;
    font-size: 12px !important;
}

tbody tr:last-child td {
    border-bottom: none !important;
}

tbody tr:hover {
    background: #F7FBF8 !important;
}

.number-cell {
    color: #91A499 !important;
    font-weight: 900 !important;
}

.product-name {
    color: #245641 !important;
    font-weight: 900 !important;
}

.date-cell {
    color: #82958A !important;
    font-size: 11px !important;
}

.quantity {
    color: #286B49 !important;
    font-weight: 900 !important;
}

.badge {
    padding: 7px 11px !important;
    border-radius: 8px !important;
    font-size: 10px !important;
    font-weight: 900 !important;
}

.badge-in {
    background: #E2F4E8 !important;
    color: #26784D !important;
}

.badge-out {
    background: #FFF0E9 !important;
    color: #C76A4A !important;
}

/* ==========================================
   DATA KOSONG
========================================== */

.empty-state {
    padding: 55px 15px !important;
    color: #91A399 !important;
    text-align: center !important;
}

.empty-state span {
    display: block;
    margin-bottom: 12px !important;
    font-size: 38px !important;
}

.empty-state strong {
    color: #315F48 !important;
    font-size: 14px !important;
    font-weight: 900 !important;
    margin-bottom: 7px !important;
}

/* ==========================================
   PAGINATION
========================================== */

.pagination {
    margin-top: 22px !important;
    padding-top: 19px !important;
    border-top: 1px solid #E8F0EA !important;
}

.pagination-info {
    color: #82968B !important;
    font-size: 12px !important;
    font-weight: 800 !important;
}

.page-btn {
    min-width: 36px !important;
    height: 36px !important;
    border: 1px solid #DFEAE2 !important;
    border-radius: 9px !important;
    color: #527263 !important;
    font-size: 11px !important;
    transition: .2s ease;
}

.page-btn:hover {
    background: #EAF5EE !important;
    border-color: #A8D5B8 !important;
}

.page-btn.active {
    background: #286F5D !important;
    border-color: #286F5D !important;
    color: #FFFFFF !important;
}

/* FOOTER */

.content footer {
    color: #94A69B !important;
    font-size: 11px !important;
    padding: 28px 0 8px !important;
}

/* ==========================================
   RESPONSIVE
========================================== */

@media (max-width: 1100px) {
    .filter-form {
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
    }
}

@media (max-width: 760px) {
    .content {
        padding: 23px 15px !important;
    }

    .summary {
        grid-template-columns: 1fr !important;
    }

    .table-card {
        padding: 17px !important;
    }

    .table-heading {
        align-items: flex-start !important;
        flex-direction: column;
    }

    .heading-actions {
        justify-content: flex-start;
        width: 100%;
    }

    .filter-form {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    }
}

@media (max-width: 420px) {
    .filter-form {
        grid-template-columns: 1fr !important;
    }

    .heading-actions > * {
        flex: 1;
    }

    .stock-welcome h1 {
        font-size: 23px !important;
    }
}
/* HEADER RIWAYAT STOK */
.topbar {
    position: relative;
    overflow: hidden;
    padding: 27px 30px !important;
    margin-bottom: 28px !important;
    border-radius: 20px;
    background: linear-gradient(115deg, #155C49, #25866A, #55AD83);
    box-shadow: 0 8px 22px rgba(27, 78, 61, .13);
}

.topbar::after {
    content: "📦";
    position: absolute;
    right: 35px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 85px;
    opacity: .13;
}

.page-label {
    color: #C8EBDD !important;
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 1.8px;
}

.topbar h1 {
    color: #FFFFFF !important;
    font-size: 27px !important;
    font-weight: 900;
}

.topbar p {
    color: #E0F4E9 !important;
}

/* KARTU STATISTIK */
.summary-card {
    border-radius: 18px !important;
    transition: .2s ease;
}

.summary-card:hover {
    transform: translateY(-3px);
}

.summary-card:nth-child(1) {
    background: linear-gradient(120deg, #E5F5E9, #F5FBF5);
    border: 1px solid #CFE9D5;
}

.summary-card:nth-child(2) {
    background: linear-gradient(120deg, #FFF2D9, #FFFAF0);
    border: 1px solid #F3DFB7;
}

.summary-card:nth-child(3) {
    background: linear-gradient(120deg, #EAF0FB, #F7F9FF);
    border: 1px solid #D6E1F3;
}

/* IKON STATISTIK */
.icon-in {
    background: #CDEBD4 !important;
}

.icon-out {
    background: #FCE5B6 !important;
}

.icon-total {
    background: #D8E4FA !important;
}

/* RESPONSIVE */
@media (max-width: 760px) {
    .topbar {
        padding: 22px 20px !important;
    }

    .topbar h1 {
        font-size: 23px !important;
    }

    .topbar::after {
        right: 15px;
        font-size: 60px;
    }
}
/* PAKSA BACKGROUND KARTU STATISTIK */
.content .summary .summary-card:nth-child(1) {
    background: linear-gradient(120deg, #DDF3E4, #F2FAF3) !important;
    border: 1px solid #BFE2CA !important;
}

.content .summary .summary-card:nth-child(2) {
    background: linear-gradient(120deg, #FFF0D2, #FFFAEF) !important;
    border: 1px solid #F0D9A9 !important;
}

.content .summary .summary-card:nth-child(3) {
    background: linear-gradient(120deg, #E2EBFA, #F5F8FF) !important;
    border: 1px solid #C9D8F0 !important;
}

/* WARNA IKON */
.content .summary .icon-in {
    background: #C5E9D0 !important;
}

.content .summary .icon-out {
    background: #F8DFAF !important;
}

.content .summary .icon-total {
    background: #CFDDF5 !important;
}
.sidebar-bottom {
    margin-top: 4px !important;
    padding: 0 !important;
    width: 100% !important;
    background: transparent !important;
}

.sidebar-bottom a {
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
    font-size: 13px !important;
    font-weight: 700 !important;
    line-height: normal !important;
    text-align: left !important;
    transform: none !important;
}

.sidebar-bottom a:hover {
    background: rgba(255,255,255,.09) !important;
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
            <a href="riwayat-stok.php" class="active">📋 Riwayat Stok</a>
            <a href="kategori.php">🏷️ Kelola Kategori</a>
            <a href="pesanan.php">🛍️ Kelola Pesanan</a>
            <a href="pelanggan.php">👥 Data Pelanggan</a>
            <a href="laporan.php">📊 Laporan Penjualan</a>
            <a href="../index.php">🛒 Kembali ke Toko</a>
</nav>

<div class="sidebar-bottom">
    <a href="logout.php">🚪 Logout</a>
</div>

    </aside>

    <!-- KONTEN UTAMA -->
    <main class="content">

        <header class="topbar">
    <div class="stock-welcome">
        <span class="welcome-label">MANAJEMEN PERSEDIAAN</span>
        <h1>Riwayat Stok 📋</h1>
        <p>Pantau aktivitas stok masuk dan keluar produk toko.</p>
    </div>
</header>
        <!-- STATISTIK -->
        <section class="summary">

            <div class="summary-card">
                <div class="summary-top">
                    <h3>Total Stok Masuk</h3>
                    <div class="summary-icon icon-in">📥</div>
                </div>
                <strong class="masuk">
                    <?= number_format($totalMasuk, 0, ',', '.') ?>
                </strong>
            </div>

            <div class="summary-card">
                <div class="summary-top">
                    <h3>Total Stok Keluar</h3>
                    <div class="summary-icon icon-out">📤</div>
                </div>
                <strong class="keluar">
                    <?= number_format($totalKeluar, 0, ',', '.') ?>
                </strong>
            </div>

            <div class="summary-card">
                <div class="summary-top">
                    <h3>Total Transaksi</h3>
                    <div class="summary-icon icon-total">📊</div>
                </div>
                <strong class="total">
                    <?= number_format($totalTransaksi, 0, ',', '.') ?>
                </strong>
            </div>

        </section>

        <!-- TABEL RIWAYAT -->
        <section class="table-card">
<?php
$parameterExport = $_GET;
unset($parameterExport['halaman']);
$queryExport = http_build_query($parameterExport);
?>
           
<div class="table-heading">
    <div>
        <h2>Daftar Riwayat Stok</h2>
        <p>Catatan seluruh perubahan persediaan produk.</p>
    </div>

    <div class="heading-actions">

        <div class="result-count">
            <?= number_format($totalBaris, 0, ',', '.') ?> data ditemukan
        </div>

        <a
            href="export-excel.php?<?= e($queryExport) ?>"
            class="btn btn-export-excel"
        >
            📊 Export Excel
        </a>

        <a
            href="export-pdf.php?<?= e($queryExport) ?>"
            class="btn btn-export-pdf"
        >
            📄 Export PDF
        </a>

    </div>
</div>


            <!-- FILTER -->
            <form method="GET" action="riwayat-stok.php" class="filter-form">

                <div class="filter-group">
                    <label for="cari">Cari Produk</label>
                    <input
                        type="text"
                        id="cari"
                        name="cari"
                        placeholder="Nama produk atau keterangan..."
                        value="<?= e($cari) ?>"
                    >
                </div>

                <div class="filter-group">
                    <label for="jenis">Jenis Transaksi</label>
                    <select name="jenis" id="jenis">
                        <option value="">Semua Transaksi</option>
                        <option value="IN" <?= $jenis === 'IN' ? 'selected' : '' ?>>
                            Stok Masuk
                        </option>
                        <option value="OUT" <?= $jenis === 'OUT' ? 'selected' : '' ?>>
                            Stok Keluar
                        </option>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="tanggal_awal">Tanggal Awal</label>
                    <input
                        type="date"
                        id="tanggal_awal"
                        name="tanggal_awal"
                        value="<?= e($tanggalAwal) ?>"
                    >
                </div>

                <div class="filter-group">
                    <label for="tanggal_akhir">Tanggal Akhir</label>
                    <input
                        type="date"
                        id="tanggal_akhir"
                        name="tanggal_akhir"
                        value="<?= e($tanggalAkhir) ?>"
                    >
                </div>

                <button type="submit" class="btn btn-filter">
                    🔍 Cari
                </button>

                <a href="riwayat-stok.php" class="btn btn-reset">
                    ↻ Reset
                </a>

            </form>

            <!-- DATA TABEL -->
            <div class="table-responsive">

                <table>
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Tanggal</th>
                            <th>Nama Produk</th>
                            <th>Jenis Transaksi</th>
                            <th>Jumlah</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($totalBaris > 0): ?>

                        <?php $no = 1; ?>

                        <?php while ($row = mysqli_fetch_assoc($result)): ?>

                            <tr>
                                <td class="number-cell">
                                    <?= $no++ ?>
                                </td>

                                <td class="date-cell">
                                    <?= e(date('d-m-Y H:i', strtotime($row['created_at']))) ?>
                                </td>

                                <td class="product-name">
                                    <?= e($row['nama_produk'] ?? 'Produk tidak ditemukan') ?>
                                </td>

                                <td>
                                    <?php if ($row['type'] === 'IN'): ?>
                                        <span class="badge badge-in">
                                            ↑ STOK MASUK
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-out">
                                            ↓ STOK KELUAR
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td class="quantity">
                                    <?= number_format((int)$row['quantity'], 0, ',', '.') ?>
                                </td>

                                <td>
                                    <?= e($row['description']) ?>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <span>📦</span>
                                    <strong>Riwayat stok tidak ditemukan</strong>
                                    Coba ubah kata pencarian atau filter yang digunakan.
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

            <!-- PAGINATION -->
            <?php if ($totalHalaman > 1): ?>
                <div class="pagination">

                    <div class="pagination-info">
                        Halaman <?= $halaman ?> dari <?= $totalHalaman ?>
                    </div>

                    <div class="pagination-buttons">

                        <?php
                        $querySebelumnya = $queryParams;
                        $querySebelumnya['halaman'] = max(1, $halaman - 1);
                        ?>

                        <a
                            href="?<?= e(http_build_query($querySebelumnya)) ?>"
                            class="page-btn <?= $halaman <= 1 ? 'disabled' : '' ?>"
                        >
                            ← Sebelumnya
                        </a>

                        <?php for ($i = 1; $i <= $totalHalaman; $i++): ?>
                            <?php
                            $queryNomor = $queryParams;
                            $queryNomor['halaman'] = $i;
                            ?>

                            <a
                                href="?<?= e(http_build_query($queryNomor)) ?>"
                                class="page-btn <?= $halaman === $i ? 'active' : '' ?>"
                            >
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>

                        <?php
                        $queryBerikutnya = $queryParams;
                        $queryBerikutnya['halaman'] = min($totalHalaman, $halaman + 1);
                        ?>

                        <a
                            href="?<?= e(http_build_query($queryBerikutnya)) ?>"
                            class="page-btn <?= $halaman >= $totalHalaman ? 'disabled' : '' ?>"
                        >
                            Berikutnya →
                        </a>

                    </div>
                </div>
            <?php endif; ?>

        </section>

        <footer>
            © <?= date('Y') ?> SembakoKita. All Rights Reserved.
        </footer>

    </main>

</div>

</body>
</html>