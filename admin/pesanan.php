<?php
session_name("SEMBAKOKITA_ADMIN");
session_start();

require_once __DIR__ . "/../koneksi.php";

// Cek login admin
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

// Token CSRF
if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

// Fungsi bantuan
function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

// Mengambil pilihan ENUM dari database
function ambilPilihanEnum($conn, $kolom) {
    $kolomDiizinkan = ["status", "payment_status"];

    if (!in_array($kolom, $kolomDiizinkan, true)) {
        return [];
    }

    $result = mysqli_query(
        $conn,
        "SHOW COLUMNS FROM orders LIKE '$kolom'"
    );

    if (!$result || mysqli_num_rows($result) === 0) {
        return [];
    }

    $data = mysqli_fetch_assoc($result);
    $tipe = $data["Type"] ?? "";

    if (preg_match("/^enum\((.*)\)$/i", $tipe, $matches)) {
        return str_getcsv($matches[1], ",", "'");
    }

    return [];
}

$statusPilihan = ambilPilihanEnum($conn, "status");
$pembayaranPilihan = ambilPilihanEnum($conn, "payment_status");

// Notifikasi
$pesan = $_SESSION["pesanan_pesan"] ?? "";
$error = $_SESSION["pesanan_error"] ?? "";

unset(
    $_SESSION["pesanan_pesan"],
    $_SESSION["pesanan_error"]
);

// PROSES PERUBAHAN STATUS PESANAN
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["admin_csrf_token"], $token)) {

        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";

    } else {

        $id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);
        $jenis = $_POST["jenis"] ?? "";
        $nilai = $_POST["nilai"] ?? "";

        if (!$id || $id < 1) {

            $error = "ID pesanan tidak valid.";

        } elseif ($jenis !== "status") {

            $error = "Jenis perubahan tidak valid.";

        } elseif (!in_array($nilai, $statusPilihan, true)) {

            $error = "Pilihan status tidak valid.";

        } else {

            mysqli_begin_transaction($conn);

            try {

                // Ambil dan kunci data pesanan
                $stmtCek = mysqli_prepare(
                    $conn,
                    "SELECT status, payment_status
                     FROM orders
                     WHERE id = ?
                     FOR UPDATE"
                );

                if (!$stmtCek) {
                    throw new Exception("Gagal memeriksa data pesanan.");
                }

                mysqli_stmt_bind_param($stmtCek, "i", $id);
                mysqli_stmt_execute($stmtCek);

                $resultCek = mysqli_stmt_get_result($stmtCek);
                $dataCek = mysqli_fetch_assoc($resultCek);

                mysqli_stmt_close($stmtCek);

                if (!$dataCek) {
                    throw new Exception("Pesanan tidak ditemukan.");
                }

                $statusLama = $dataCek["status"];
                $statusBayar = $dataCek["payment_status"];

                // Aturan perubahan status
                $transisi = [
                    "pending" => ["diproses"],
                    "diproses" => ["dikirim"],
                    "dikirim" => ["selesai"],
                    "selesai" => []
                ];

                if ($nilai === $statusLama) {
                    throw new Exception(
                        "Status pesanan tidak mengalami perubahan."
                    );
                }

                if (
                    !isset($transisi[$statusLama]) ||
                    !in_array($nilai, $transisi[$statusLama], true)
                ) {
                    throw new Exception(
                        "Perubahan status pesanan tidak diperbolehkan."
                    );
                }

                // Pembayaran harus dikonfirmasi sebelum pesanan diproses
                if (
                    $statusLama === "pending" &&
                    $statusBayar !== "sudah_bayar"
                ) {
                    throw new Exception(
                        "Pesanan belum dapat diproses karena pembayaran belum dikonfirmasi."
                    );
                }

                // Update status pesanan
                $stmtUpdate = mysqli_prepare(
                    $conn,
                    "UPDATE orders SET status = ? WHERE id = ?"
                );

                if (!$stmtUpdate) {
                    throw new Exception("Gagal menyiapkan perubahan status.");
                }

                mysqli_stmt_bind_param(
                    $stmtUpdate,
                    "si",
                    $nilai,
                    $id
                );

                if (
                    !mysqli_stmt_execute($stmtUpdate) ||
                    mysqli_stmt_affected_rows($stmtUpdate) !== 1
                ) {
                    mysqli_stmt_close($stmtUpdate);
                    throw new Exception("Gagal memperbarui status pesanan.");
                }

                mysqli_stmt_close($stmtUpdate);

                mysqli_commit($conn);

                $pesan = "Status pesanan berhasil diperbarui.";

            } catch (Throwable $exception) {

                mysqli_rollback($conn);
                $error = $exception->getMessage();

            }
        }
    }
}

// Pencarian pesanan
$cari = trim($_GET["cari"] ?? "");

// Statistik pesanan
$statistik = [
    "total" => 0,
    "pending" => 0,
    "diproses" => 0,
    "selesai" => 0
];

$sqlStatistik = "
    SELECT
        COUNT(*) AS total,
        SUM(status = 'pending') AS pending,
        SUM(status = 'diproses') AS diproses,
        SUM(status = 'selesai') AS selesai
    FROM orders
";

$resultStatistik = mysqli_query($conn, $sqlStatistik);

if ($resultStatistik) {
    $statistik = array_merge(
        $statistik,
        mysqli_fetch_assoc($resultStatistik) ?: []
    );
}

// Ambil data pesanan dan pembayaran terbaru
$sql = "
    SELECT
        o.id,
        o.user_id,
        o.invoice_number,
        o.receiver_name,
        o.receiver_phone,
        o.shipping_address,
        o.total_price,
        o.shipping_cost,
        o.grand_total,
        o.status,
        o.payment_status,
        o.created_at,
        p.method AS payment_method
    FROM orders o
    LEFT JOIN payments p
        ON p.id = (
            SELECT MAX(p2.id)
            FROM payments p2
            WHERE p2.order_id = o.id
        )
";

if ($cari !== "") {
    $sql .= "
        WHERE o.invoice_number LIKE ?
        OR CAST(o.id AS CHAR) LIKE ?
    ";
}

$sql .= " ORDER BY o.created_at DESC, o.id DESC";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Gagal menyiapkan pencarian pesanan.");
}

if ($cari !== "") {
    $kataCari = "%" . $cari . "%";
    mysqli_stmt_bind_param($stmt, "ss", $kataCari, $kataCari);
}

mysqli_stmt_execute($stmt);
$resultPesanan = mysqli_stmt_get_result($stmt);

$totalDitemukan = mysqli_num_rows($resultPesanan);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Kelola Pesanan | SembakoKita</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: 'Nunito Sans', sans-serif !important;
    background: #F1F8F6;
    color: #263D3A;
}
.layout {
    display: flex;
    flex-direction: row;
    align-items: stretch;
    min-height: 100vh;
}

a {
    text-decoration: none;
}



/* SIDEBAR */
.sidebar {
    width: 255px !important;
    min-width: 255px !important;
    flex: 0 0 255px !important;
    min-height: 100vh !important;
    height: auto !important;
    position: relative !important;
    top: auto !important;
    left: auto !important;
    z-index: 10;
    background: #103B34 !important;
    color: white !important;
    padding: 28px 17px !important;
    display: flex !important;
    flex-direction: column !important;
    box-shadow: none !important;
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
    font-weight: 800 !important;
    letter-spacing: 1.7px !important;
    color: #B8DCCE !important;
    background: transparent !important;
    padding: 0 !important;
    border: none !important;
    border-radius: 0 !important;
    box-shadow: none !important;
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

/* LOGOUT TEPAT DI BAWAH KEMBALI KE TOKO */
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

/* KONTEN UTAMA */
.main {
    flex: 1 1 0;
    width: auto;
    min-width: 0;
    margin-left: 0 !important;
    padding: 30px 35px;
    min-height: 100vh;
    background: #F1F8F6;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 28px;
}

.topbar small {
    color: #7D9691;
    font-size: 13px;
}

.admin-label {
    background: white;
    padding: 10px 16px;
    border-radius: 30px;
    color: #187D79;
    font-size: 13px;
    font-weight: 800;
    box-shadow: 0 3px 12px rgba(35,90,80,.05);
}

.page-heading {
    margin-bottom: 25px;
}

.page-heading h1 {
    margin: 0 0 7px;
    font-size: 29px;
    font-weight: 900;
}

.page-heading p {
    margin: 0;
    color: #81938F;
    font-size: 14px;
}

/* STATISTIK */
.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 17px;
    box-shadow: 0 5px 20px rgba(35,90,80,.05);
    display: flex;
    align-items: center;
    gap: 13px;
}

.stat-icon {
    width: 49px;
    height: 49px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 14px;
    font-size: 22px;
    flex-shrink: 0;
}

.icon-purple { background: #EFEDFF; }
.icon-orange { background: #FFF0E8; }
.icon-blue { background: #E7F2FF; }
.icon-green { background: #E2F7ED; }

.stat-card p {
    margin: 0 0 4px;
    color: #8A9B97;
    font-size: 12px;
    font-weight: 700;
}

.stat-card strong {
    font-size: 25px;
    font-weight: 900;
}

/* PANEL */
.card {
    background: white;
    padding: 24px;
    border-radius: 18px;
    box-shadow: 0 5px 20px rgba(35,90,80,.05);
    margin-bottom: 22px;
}

.card-heading {
    margin-bottom: 18px;
}

.card-heading h2 {
    margin: 0 0 5px;
    font-size: 18px;
    font-weight: 900;
}

.card-heading p {
    margin: 0;
    color: #8A9B97;
    font-size: 12px;
}

/* PENCARIAN */
.search-form {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

input[type="text"] {
    flex: 1;
    min-width: 200px;
    padding: 12px 14px;
    border: 1px solid #DCE9E5;
    border-radius: 10px;
    outline: none;
    font-family: inherit;
    font-size: 13px;
    background: #FBFDFC;
}

input[type="text"]:focus {
    border-color: #25AFA5;
    box-shadow: 0 0 0 3px rgba(37,175,165,.12);
}

/* TOMBOL */
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    border: none;
    padding: 10px 14px;
    border-radius: 9px;
    background: #25AFA5;
    color: white;
    font-family: inherit;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s;
    white-space: nowrap;
}

.btn:hover {
    transform: translateY(-2px);
    filter: brightness(.96);
}

.btn-search { background: #25AFA5; }
.btn-secondary { background: #EDF1F0; color: #60716D; }
.btn-detail { background: #8B83E8; }
.btn-save { background: #25AFA5; padding: 9px 12px; }

/* NOTIFIKASI */
.alert {
    padding: 13px 17px;
    border-radius: 11px;
    margin-bottom: 18px;
    font-size: 13px;
    font-weight: 700;
    background: #E3F7EB;
    color: #23734B;
    border: 1px solid #C7EBD6;
}

.alert-error {
    background: #FFF0ED;
    color: #A63329;
    border: 1px solid #F7D5CE;
}

/* TABEL */
.table-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 18px;
}

.table-heading h2 {
    margin: 0;
    font-size: 18px;
    font-weight: 900;
}

.total-label {
    background: #E5F7F3;
    color: #187D79;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 900;
    white-space: nowrap;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
    border-radius: 10px;
}

table {
    width: 100%;
    min-width: 1450px;
    border-collapse: collapse;
}

th {
    padding: 13px 12px;
    background: #F1F8F6;
    color: #69817B;
    font-size: 11px;
    font-weight: 900;
    text-align: left;
    white-space: nowrap;
}

td {
    padding: 14px 12px;
    border-bottom: 1px solid #EDF2F0;
    font-size: 12px;
    vertical-align: middle;
}

tbody tr:hover {
    background: #FAFCFB;
}

.invoice {
    color: #187D79;
    font-weight: 900;
}

.receiver-name {
    font-weight: 900;
    color: #304943;
}

.receiver-phone {
    display: inline-block;
    margin-top: 4px;
    color: #94A39F;
    font-size: 11px;
}

.total-payment {
    color: #187D79;
    font-weight: 900;
}

.status-form {
    margin: 0;
    display: flex;
    gap: 7px;
    align-items: center;
}

select {
    width: 135px;
    padding: 9px 10px;
    border: 1px solid #DCE9E5;
    border-radius: 9px;
    background: #FBFDFC;
    color: #425A55;
    font-family: inherit;
    font-size: 11px;
    outline: none;
}

select:focus {
    border-color: #25AFA5;
}

.order-status,
.payment-paid,
.payment-pending {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 800;
    white-space: nowrap;
}

.order-status {
    background: #E5F3F2;
    color: #187D79;
}

.payment-paid {
    background: #E3F6ED;
    color: #216B48;
}

.payment-pending {
    background: #FFF0D8;
    color: #A56B17;
}

.empty {
    text-align: center;
    padding: 35px 15px;
    color: #91A19D;
}

.empty-icon {
    display: block;
    font-size: 30px;
    margin-bottom: 8px;
}


@media (max-width: 1150px) {
    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 700px) {
    .sidebar {
    width: 100% !important;
    min-width: 0 !important;
    min-height: auto !important;
    height: auto !important;
    flex: none !important;
}

    .menu-title,
    .sidebar-bottom {
        display: none;
    }

    .sidebar-menu {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 6px;
    }

    .sidebar-menu a {
        justify-content: center;
        text-align: center;
        padding: 11px 4px;
        font-size: 11px;
        gap: 5px;
    }

    .main {
    width: 100%;
    min-height: auto;
    padding: 20px 13px;
}
    .stats {
        gap: 10px;
    }

    .stat-card {
        padding: 13px;
        gap: 9px;
    }

    .stat-icon {
        width: 39px;
        height: 39px;
        font-size: 18px;
    }

    .stat-card strong {
        font-size: 21px;
    }

    .stat-card p {
        font-size: 10px;
    }

    .page-heading h1 {
        font-size: 24px;
    }

    .card {
        padding: 17px;
    }

    .topbar {
        align-items: flex-start;
    }

    .admin-label {
        font-size: 11px;
    }

    .search-form {
        flex-direction: column;
    }

    .search-form input,
    .search-form .btn {
        width: 100%;
    }

    .status-form {
        align-items: flex-start;
    }
}

@media (max-width: 400px) {
    .sidebar-menu {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
/* KONSISTENSI WARNA KONTEN ADMIN */
.main {
    color: #263D3A !important;
}

.page-heading h1,
.card-heading h2,
.table-heading h2 {
    color: #174E43 !important;
    font-weight: 900 !important;
}

.page-heading p,
.card-heading p {
    color: #667A73 !important;
}

.stat-card strong {
    color: #174E43 !important;
}
/* HEADER KELOLA PESANAN */
.order-header {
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

.order-eyebrow {
    display: block;
    color: #C8EBDD;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.8px;
    margin-bottom: 7px;
}

.order-header h1 {
    color: #FFF !important;
    font-size: 27px;
    font-weight: 900;
    margin: 0 0 5px;
}

.order-header p {
    color: #E0F4E9 !important;
    font-size: 13px;
    margin: 0;
}

.order-header-icon {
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

/* WARNA KARTU STATISTIK PESANAN */
.main .stats .stat-card:nth-child(1) {
    background: linear-gradient(120deg, #DDF3E4, #F2FAF3) !important;
    border: 1px solid #BFE2CA !important;
}

.main .stats .stat-card:nth-child(2) {
    background: linear-gradient(120deg, #FFF0D2, #FFFAEF) !important;
    border: 1px solid #F0D9A9 !important;
}

.main .stats .stat-card:nth-child(3) {
    background: linear-gradient(120deg, #E2EBFA, #F5F8FF) !important;
    border: 1px solid #C9D8F0 !important;
}

.main .stats .stat-card:nth-child(4) {
    background: linear-gradient(120deg, #F0E8FA, #FAF6FF) !important;
    border: 1px solid #DFD0F0 !important;
}

/* IKON STATISTIK */
.main .stats .stat-card:nth-child(1) .stat-icon {
    background: #C5E9D0 !important;
}

.main .stats .stat-card:nth-child(2) .stat-icon {
    background: #F8DFAF !important;
}

.main .stats .stat-card:nth-child(3) .stat-icon {
    background: #CFDDF5 !important;
}

.main .stats .stat-card:nth-child(4) .stat-icon {
    background: #E2D2F2 !important;
}

/* ANGKA STATISTIK */
.main .stats .stat-card:nth-child(1) h2 {
    color: #26764A !important;
}

.main .stats .stat-card:nth-child(2) h2 {
    color: #A97520 !important;
}

.main .stats .stat-card:nth-child(3) h2 {
    color: #5275A5 !important;
}

.main .stats .stat-card:nth-child(4) h2 {
    color: #8056A8 !important;
}

.main .stats .stat-card {
    transition: .2s ease;
}

.main .stats .stat-card:hover {
    transform: translateY(-3px);
}

@media (max-width: 600px) {
    .order-header {
        padding: 21px 19px;
    }

    .order-header h1 {
        font-size: 22px;
    }

    .order-header-icon {
        width: 48px;
        height: 48px;
        font-size: 23px;
    }
}


</style>
</head>
</body>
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

        <a href="dashboard.php">
            ▦ Dashboard
        </a>

        <a href="produk.php">
            📦 Kelola Produk
        </a>

        <a href="riwayat-stok.php">
            📋 Riwayat Stok
        </a>

        <a href="kategori.php">
            🏷️ Kelola Kategori
        </a>

        <a href="pesanan.php" class="active">
            🛍️ Kelola Pesanan
        </a>

        <a href="pelanggan.php">
            👥 Data Pelanggan
        </a>

        <a href="laporan.php">
            📊 Laporan Penjualan
        </a>

        <a href="../index.php">
            🛒 Kembali ke Toko
        </a>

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

<!-- KONTEN UTAMA -->
<main class="main">

    <header class="order-header">
    <div>
        <span class="order-eyebrow">MANAJEMEN TOKO SEMBAKOKITA</span>
        <h1>Kelola Pesanan 🛍️</h1>
        <p>Lihat rincian transaksi dan kelola status pesanan pelanggan.</p>
    </div>
    <div class="order-header-icon">🛍️</div>
</header>

    <?php if ($pesan !== ""): ?>
        <div class="alert">
            ✓ <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="alert alert-error">
            ⚠ <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <section class="stats">

        <div class="stat-card">
            <div class="stat-icon icon-purple">🛍️</div>
            <div>
                <p>Total Pesanan</p>
                <strong><?= (int)$statistik["total"] ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-orange">⏳</div>
            <div>
                <p>Menunggu</p>
                <strong><?= (int)$statistik["pending"] ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-blue">📦</div>
            <div>
                <p>Diproses</p>
                <strong><?= (int)$statistik["diproses"] ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-green">✓</div>
            <div>
                <p>Selesai</p>
                <strong><?= (int)$statistik["selesai"] ?></strong>
            </div>
        </div>

    </section>

    <!-- PENCARIAN -->
    <section class="card">

        <div class="card-heading">
            <h2>🔎 Cari Pesanan</h2>
            <p>Temukan pesanan berdasarkan nomor invoice atau ID pesanan.</p>
        </div>

        <form method="GET" class="search-form">

            <input
                type="text"
                name="cari"
                placeholder="Masukkan nomor invoice atau ID pesanan..."
                value="<?= e($cari) ?>"
            >

            <button type="submit" class="btn btn-search">
                Cari Pesanan
            </button>

            <a href="pesanan.php" class="btn btn-secondary">
                Reset
            </a>

        </form>

    </section>

    <!-- DAFTAR PESANAN -->
    <section class="card">

        <div class="table-heading">
            <h2>Daftar Pesanan</h2>

            <span class="total-label">
                <?= $totalDitemukan ?> Data Ditemukan
            </span>
        </div>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Invoice</th>
                        <th>Penerima</th>
                        <th>ID Pelanggan</th>
                        <th>Total Produk</th>
                        <th>Ongkir</th>
                        <th>Total Bayar</th>
                        <th>Metode Pembayaran</th>
                        <th>Tanggal</th>
                        <th>Status Pesanan</th>
                        <th>Status Pembayaran</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($totalDitemukan > 0): ?>

                    <?php while ($row = mysqli_fetch_assoc($resultPesanan)): ?>

                        <?php
                        $metode = $row["payment_method"] ?? "";

                        if ($metode === "cod") {
                            $namaMetode = "COD";
                        } elseif (strpos($metode, "bank_") === 0) {
                            $namaMetode = "Transfer " . strtoupper(substr($metode, 5));
                        } else {
                            $namaMetode = $metode !== ""
                                ? $metode
                                : "Belum dipilih";
                        }

                        $sudahBayar = $row["payment_status"] === "sudah_bayar";

                        $statusSekarang = $row["status"];
                        $pilihanTersedia = [$statusSekarang];

                        if ($statusSekarang === "pending" && $sudahBayar) {
                            $pilihanTersedia[] = "diproses";
                        } elseif ($statusSekarang === "diproses") {
                            $pilihanTersedia[] = "dikirim";
                        } elseif ($statusSekarang === "dikirim") {
                            $pilihanTersedia[] = "selesai";
                        }
                        ?>

                        <tr>

                            <td>
                                #<?= (int)$row["id"] ?>
                            </td>

                            <td>
                                <span class="invoice">
                                    <?= e($row["invoice_number"] ?: "ORD-" . $row["id"]) ?>
                                </span>
                            </td>

                            <td>
                                <span class="receiver-name">
                                    <?= e($row["receiver_name"] ?: "-") ?>
                                </span>
                                <br>
                                <span class="receiver-phone">
                                    <?= e($row["receiver_phone"] ?: "-") ?>
                                </span>
                            </td>

                            <td>
                                <?= $row["user_id"] !== null
                                    ? (int)$row["user_id"]
                                    : "-" ?>
                            </td>

                            <td>
                                <?= rupiah($row["total_price"]) ?>
                            </td>

                            <td>
                                <?= rupiah($row["shipping_cost"]) ?>
                            </td>

                            <td>
                                <span class="total-payment">
                                    <?= rupiah($row["grand_total"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($namaMetode) ?>
                            </td>

                            <td>
                                <?= e($row["created_at"]) ?>
                            </td>

                            <!-- STATUS PESANAN -->
                            <td>

                                <?php if (count($pilihanTersedia) > 1): ?>

                                    <form method="POST" class="status-form">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION["admin_csrf_token"]) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int)$row["id"] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="jenis"
                                            value="status"
                                        >

                                        <select name="nilai" aria-label="Status pesanan">

                                            <?php foreach ($pilihanTersedia as $pilihan): ?>

                                                <option
                                                    value="<?= e($pilihan) ?>"
                                                    <?= $statusSekarang === $pilihan ? "selected" : "" ?>
                                                >
                                                    <?= e(ucfirst(str_replace("_", " ", $pilihan))) ?>
                                                </option>

                                            <?php endforeach; ?>

                                        </select>

                                        <button type="submit" class="btn btn-save">
                                            Simpan
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span class="order-status">
                                        <?= e(ucfirst(str_replace("_", " ", $statusSekarang))) ?>
                                    </span>

                                <?php endif; ?>

                            </td>

                            <!-- STATUS PEMBAYARAN -->
                            <td>

                                <span class="<?= $sudahBayar ? "payment-paid" : "payment-pending" ?>">
                                    <?= $sudahBayar ? "Sudah Bayar" : "Belum Bayar" ?>
                                </span>

                            </td>

                            <!-- DETAIL -->
                            <td>

                                <a
                                    class="btn btn-detail"
                                    href="detail-pesanan.php?id=<?= (int)$row["id"] ?>"
                                >
                                    Detail
                                </a>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="12">
                            <div class="empty">
                                <span class="empty-icon">🛍️</span>
                                Belum ada pesanan atau pesanan tidak ditemukan.
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</div>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
?>