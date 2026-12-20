<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_name("SEMBAKOKITA_ADMIN");
session_start();

require_once __DIR__ . '/../koneksi.php';

// Pastikan hanya admin yang dapat membuka dashboard
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}
if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

// Menghitung jumlah data
function hitungData($conn, $sql) {
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        return 0;
    }

    $data = mysqli_fetch_assoc($result);
    return (int) ($data['total'] ?? 0);
}

$totalProduk = hitungData(
    $conn,
    "SELECT COUNT(*) AS total FROM products"
);

$totalKategori = hitungData(
    $conn,
    "SELECT COUNT(*) AS total FROM categories"
);

$totalPesanan = hitungData(
    $conn,
    "SELECT COUNT(*) AS total FROM orders"
);

$pesananPending = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM orders
     WHERE status = 'pending'"
);

// Menghitung produk yang stoknya menipis
$stokMenipis = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM products
     WHERE stock BETWEEN 1 AND 5"
);

// Menghitung produk yang stoknya habis
$stokHabis = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM products
     WHERE stock <= 0"
);

// Mengambil daftar produk yang perlu segera di-restok
$queryRestok = mysqli_query(
    $conn,
    "SELECT id, name, stock
     FROM products
     WHERE stock <= 5
     ORDER BY stock ASC, name ASC"
);

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <title>Dashboard Admin - SembakoKita</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin.css">

    <style>
        :root {
    --teal: #25AFA5;
    --teal-dark: #168D86;
    --orange: #FF875C;
    --yellow: #FFD166;
    --purple: #8B83E8;
    --background: #F1F8F6;
    --dark: #263D3A;
    --muted: #405D55;
    --white: #FFFFFF;
}

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Nunito Sans', sans-serif;
            background: var(--background);
            color: var(--dark);
        }

        a {
            text-decoration: none;
        }

        /* LAYOUT UTAMA */

        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* SIDEBAR */

        .sidebar {
            width: 255px;
            min-width: 255px;
            background: linear-gradient(160deg, #174E43, #103B34);
            color: white;
            padding: 28px 17px;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 10px;
            margin-bottom: 42px;
        }

        .brand-icon {
            width: 45px;
            height: 45px;
            background: #FFFFFF;
            color: var(--teal-dark);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
        }

        .brand h2 {
            font-size: 20px;
            font-weight: 900;
            letter-spacing: -0.5px;
        }

        .brand span {
            font-size: 10px;
            letter-spacing: 2px;
            opacity: .8;
        }

        .menu-label {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            color: #C3E9E4;
            padding: 0 13px;
            margin-bottom: 13px;
        }

        .menu {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 13px 15px;
            color: #E0F5F1;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 700;
            transition: .25s;
        }

        .menu a:hover,
        .menu a.active {
            background: rgba(255,255,255,.19);
            color: white;
            transform: translateX(3px);
        }

        .menu-icon {
            width: 25px;
            font-size: 19px;
            text-align: center;
        }

        .sidebar-bottom {
            margin-top: auto;
            background: rgba(255,255,255,.13);
            padding: 16px;
            border-radius: 15px;
        }

        .sidebar-bottom strong {
            display: block;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .sidebar-bottom p {
            font-size: 11px;
            color: #D6EFEB;
            line-height: 1.6;
        }

        /* AREA KONTEN */

        .content {
            flex: 1;
            min-width: 0;
            padding: 30px 38px;
        }

        /* HEADER */

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 35px;
        }

        .topbar h1 {
            font-size: 25px;
            font-weight: 900;
        }

        .topbar p {
            color: var(--muted);
            font-size: 13px;
            margin-top: 4px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            background: white;
            padding: 9px 15px;
            border-radius: 14px;
            box-shadow: 0 4px 15px rgba(36,80,70,.05);
        }

        .profile-icon {
            width: 39px;
            height: 39px;
            background: #DDF5EF;
            color: var(--teal-dark);
            border-radius: 12px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 20px;
        }

        .profile-info strong {
            display: block;
            font-size: 13px;
        }

        .profile-info span {
            color: var(--muted);
            font-size: 11px;
        }

        /* WELCOME BANNER */

        .welcome {
            background: linear-gradient(160deg, #174E43, #103B34) !important;
            padding: 30px 32px;
            border-radius: 22px;
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            overflow: hidden;
            position: relative;
            margin-bottom: 32px;
            box-shadow: 0 10px 25px rgba(37,175,165,.17);
        }

        .welcome::after {
            content: "🛒";
            position: absolute;
            right: 55px;
            top: 50%;
            transform: translateY(-50%) rotate(-10deg);
            font-size: 85px;
            opacity: .25;
        }

        .welcome-text {
            position: relative;
            z-index: 1;
        }

        .welcome small {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1.5px;
            color: #D9FFFA;
        }

        .welcome h2 {
            font-size: 25px;
            font-weight: 900;
            margin: 8px 0;
        }

        .welcome p {
            font-size: 13px;
            color: #E8FFFC;
        }

        /* SECTION TITLE */

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
        }

        .section-heading h2 {
            font-size: 19px;
            font-weight: 900;
        }

        .section-heading p {
    color: #294B43 !important;
    font-size: 14px !important;
    font-weight: 800 !important;
    line-height: 1.6;
    opacity: 1 !important;
}

        /* STATISTIK */

        .ringkasan {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 32px;
        }

        .kartu {
            padding: 23px;
            border-radius: 19px;
            position: relative;
            overflow: hidden;
            transition: .25s;
            min-width: 0;
            box-shadow: 0 7px 20px rgba(40,80,70,.06);
        }

        .kartu:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 25px rgba(40,80,70,.12);
        }

        .kartu.produk {
            background: #DDF5EF;
            border-bottom: 4px solid #25AFA5;
        }

        .kartu.kategori {
            background: #FFF0DF;
            border-bottom: 4px solid #FF875C;
        }

        .kartu.pesanan {
            background: #EAE8FF;
            border-bottom: 4px solid #8B83E8;
        }

        .kartu.pending {
            background: #FFF4D5;
            border-bottom: 4px solid #F0BB42;
        }

        .kartu-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            gap: 8px;
        }

        .kartu-icon {
            width: 47px;
            height: 47px;
            background: rgba(255,255,255,.7);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
        }

        .kartu-label {
    font-size: 13px;
    font-weight: 900;
    color: #38574F;
}

        .angka {
            font-size: 34px;
            line-height: 1.2;
            font-weight: 900;
            color: var(--dark);
        }

        .kartu-desc {
    font-size: 13px;
    font-weight: 700;
    color: #405D55;
    margin-top: 7px;
}

        /* MENU CEPAT */

        .quick-section {
            margin-bottom: 30px;
        }

        .quick-menu {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 17px;
        }

        .quick-card {
            background: white;
            padding: 22px;
            border-radius: 17px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: 0 5px 18px rgba(40,80,70,.05);
            transition: .25s;
            border: 1px solid #EAF1EF;
        }

        .quick-card:hover {
            transform: translateY(-4px);
            border-color: #B9E6DE;
            box-shadow: 0 9px 22px rgba(40,80,70,.09);
        }

        .quick-icon {
            width: 49px;
            height: 49px;
            flex-shrink: 0;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
        }

        .quick-icon.teal {
            background: #DDF5EF;
        }

        .quick-icon.orange {
            background: #FFF0DF;
        }

        .quick-icon.purple {
            background: #EAE8FF;
        }

        .quick-text strong {
            display: block;
            color: var(--dark);
            font-size: 13px;
            margin-bottom: 4px;
        }

        .quick-text span {
    color: #405D55;
    font-size: 13px;
    font-weight: 700;
}

        .arrow {
            margin-left: auto;
            color: #A4B6B1;
            font-size: 20px;
        }

        /* INFORMASI */

        .info-box {
            background: white;
            border-radius: 18px;
            padding: 23px;
            border: 1px solid #EAF1EF;
            display: flex;
            align-items: flex-start;
            gap: 15px;
        }

        .info-icon {
            width: 43px;
            height: 43px;
            background: #FFF0C5;
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            flex-shrink: 0;
        }

        .info-box h3 {
            font-size: 14px;
            margin-bottom: 5px;
        }

        .info-box p {
    color: #405D55;
    font-size: 14px;
    font-weight: 600;
    line-height: 1.8;
}

        /* FOOTER */

        footer {
            text-align: center;
            color: #91A49E;
            font-size: 11px;
            padding: 25px 0 5px;
        }

        /* RESPONSIVE */

        @media (max-width: 1100px) {
            .ringkasan {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .quick-menu {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                min-height: auto;
                padding: 17px;
            }

            .brand {
                margin-bottom: 20px;
            }

            .menu-label,
            .sidebar-bottom {
                display: none;
            }

            .menu {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 7px;
            }

            .menu a {
                flex-direction: column;
                justify-content: center;
                text-align: center;
                gap: 5px;
                padding: 11px 4px;
                font-size: 11px;
            }

            .menu a:hover,
            .menu a.active {
                transform: none;
            }

            .content {
                padding: 22px 17px;
            }

            .topbar {
                align-items: flex-start;
                margin-bottom: 23px;
            }

            .topbar h1 {
                font-size: 21px;
            }

            .admin-profile {
                padding: 7px;
            }

            .profile-info {
                display: none;
            }

            .welcome {
                padding: 24px 21px;
            }

            .welcome h2 {
                font-size: 20px;
            }

            .welcome::after {
                right: 10px;
                font-size: 60px;
            }

            .ringkasan {
                gap: 12px;
            }

            .kartu {
                padding: 17px;
            }

            .angka {
                font-size: 28px;
            }

            .quick-menu {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 380px) {
            .ringkasan {
                grid-template-columns: 1fr;
            }
        }

/* =====================================
   MODERN DASHBOARD SEMBAKOKITA
===================================== */

:root {
    --dark-green: #174D46;
    --main-green: #258F83;
    --mint: #DDF5EF;
    --soft-cream: #FFF8E9;
    --text-dark: #24433D;
    --text-muted: #637C74;
}

/* BACKGROUND */
body {
    background:
        linear-gradient(rgba(240, 250, 246, .78), rgba(240, 250, 246, .88)),
        url("../static/sembako.png") center/cover fixed !important;
    color: var(--text-dark);
}

.content {
    padding: 35px 42px;
}

/* SIDEBAR */
.sidebar {
    background: linear-gradient(160deg, #176F68, #12564F 65%, #104B45) !important;
    box-shadow: 7px 0 25px rgba(15, 65, 57, .13);
    padding: 28px 17px;
}

.sidebar-brand {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 12px;
    margin-bottom: 38px;
}

.brand-logo {
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #FFF0C5;
    border-radius: 16px;
    font-size: 25px;
    box-shadow: 0 5px 13px rgba(0,0,0,.12);
}

.brand-info h2 {
    color: white;
    font-size: 19px;
    font-weight: 900;
}

.brand-info span {
            display: inline-block;
            margin-top: 4px;
            font-size: 9px;
            letter-spacing: 1.7px;
            color: #B8DCCE;
            font-weight: 800;
        }

.menu-title {
    color: #91BCAF !important;
    font-size: 10px !important;
    font-weight: 900 !important;
    letter-spacing: 1.5px !important;
    padding-left: 14px !important;
    margin-left: 0 !important;
    margin-bottom: 13px !important;
}

.sidebar-menu {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.sidebar-menu a {
    display: flex;
    align-items: center;
    padding: 13px 14px;
    border-radius: 12px;
    color: #E2F4EF;
    font-size: 13px;
    font-weight: 700;
    transition: .25s ease;
}

.sidebar-menu a:hover,
.sidebar-menu a[href="dashboard.php"] {
    background: rgba(255,255,255,.19);
    color: #FFFFFF;
    transform: translateX(4px);
}

.sidebar-bottom {
    margin-top: auto;
    padding: 12px 8px 0;
    background: transparent;
}

.sidebar-bottom a {
    display: flex;
    align-items: center;
    padding: 12px;
    border-radius: 11px;
    color: #E2F4EF;
    font-size: 13px;
    font-weight: 700;
    transition: .2s;
}

.sidebar-bottom a:hover {
    background: rgba(255,255,255,.15);
}

.sidebar-bottom .logout-link {
    color: #FFE0D5;
}

/* HEADER */
.topbar {
    margin-bottom: 30px;
}

.topbar h1 {
    color: var(--dark-green);
    font-size: 29px;
    font-weight: 900;
    letter-spacing: -.7px;
}

.topbar p {
    color: var(--text-muted);
    font-size: 14px;
    font-weight: 700;
    margin-top: 6px;
}

.admin-profile {
    border: 1px solid #E2EEE9;
    border-radius: 16px;
    padding: 10px 17px;
    box-shadow: 0 6px 20px rgba(31, 88, 72, .08);
}

.profile-icon {
    background: #DDF5EF;
    color: #187D79;
}

.profile-info strong {
    color: var(--dark-green);
    font-size: 13px;
    font-weight: 900;
}

.profile-info span {
    color: #71867F;
    font-size: 11px;
    font-weight: 700;
}

/* WELCOME BANNER */
.welcome {
    min-height: 190px;
    padding: 35px 38px;
    border-radius: 25px;
    background:
        radial-gradient(circle at 90% 15%, rgba(255,255,255,.22) 0 65px, transparent 66px),
        radial-gradient(circle at 78% 110%, rgba(255,255,255,.13) 0 100px, transparent 101px),
        linear-gradient(115deg, #187D79, #2BAE9D 65%, #70CDB4);
    box-shadow: 0 13px 30px rgba(35, 145, 127, .22);
    margin-bottom: 35px;
}

.welcome small {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 30px;
    background: rgba(255,255,255,.17);
    color: #E6FFF7;
    font-size: 11px;
    letter-spacing: 1.7px;
}

.welcome h2 {
    font-size: 27px;
    margin: 13px 0 8px;
    color: white;
}

.welcome p {
    font-size: 14px;
    font-weight: 600;
    color: #E7FFF8;
}

/* JUDUL BAGIAN */
.section-heading {
    margin-bottom: 19px;
}

.section-heading h2 {
    color: var(--dark-green);
    font-size: 21px;
    font-weight: 900;
}

.section-heading p {
    color: #405D55 !important;
    font-size: 13px !important;
    font-weight: 800 !important;
    margin-top: 4px;
}

/* KARTU STATISTIK */
.ringkasan {
    gap: 19px;
    margin-bottom: 35px;
}

.kartu {
    border: 1px solid rgba(255,255,255,.85);
    border-radius: 21px;
    padding: 23px;
    box-shadow: 0 8px 24px rgba(34, 81, 68, .09);
}

.kartu:hover {
    transform: translateY(-6px);
    box-shadow: 0 15px 28px rgba(34, 81, 68, .14);
}

.kartu.produk {
    background: linear-gradient(145deg, #E4F8F1, #CDEFE4);
}

.kartu.kategori {
    background: linear-gradient(145deg, #FFF5E8, #FFE8D2);
}

.kartu.pesanan {
    background: linear-gradient(145deg, #F0EEFF, #E2DEFF);
}

.kartu.pending {
    background: linear-gradient(145deg, #FFF8E2, #FFEDC0);
}

.kartu-icon {
    width: 49px;
    height: 49px;
    border-radius: 16px;
    background: rgba(255,255,255,.78);
    box-shadow: 0 4px 10px rgba(40,70,60,.06);
}

.kartu-label {
    color: #38574F;
    font-size: 12px;
    font-weight: 900;
    letter-spacing: .5px;
}

.angka {
    color: #174D46;
    font-size: 38px;
    font-weight: 900;
}

.kartu-desc {
    color: #405D55;
    font-size: 12px;
    font-weight: 700;
}

/* AKSES CEPAT */
.quick-section {
    margin-bottom: 33px;
}

.quick-card {
    border-radius: 19px;
    padding: 21px;
    border: 1px solid #E1EEE8;
    box-shadow: 0 7px 20px rgba(34, 81, 68, .07);
    transition: .25s ease;
}

.quick-card:hover {
    transform: translateY(-5px);
    border-color: #9DDCCB;
    box-shadow: 0 13px 25px rgba(34, 81, 68, .12);
}

.quick-icon {
    width: 51px;
    height: 51px;
    border-radius: 16px;
}

.quick-text strong {
    color: #174D46;
    font-size: 14px;
    font-weight: 900;
}

.quick-text span {
    color: #637C74;
    font-size: 12px;
    font-weight: 700;
}

.arrow {
    color: #258F83;
    font-size: 25px;
    font-weight: 900;
}

/* INFORMASI ADMIN */
.info-box {
    background: linear-gradient(120deg, #FFF9E9, #FFF1D1);
    border: 1px solid #F2E3BB;
    border-radius: 20px;
    padding: 25px;
    box-shadow: 0 7px 20px rgba(100, 80, 30, .06);
}

.info-icon {
    width: 47px;
    height: 47px;
    background: #FFE5A5;
    border-radius: 15px;
}

.info-box h3 {
    color: #79551B;
    font-size: 15px;
    font-weight: 900;
}

.info-box p {
    color: #665735;
    font-size: 13px;
    font-weight: 700;
    line-height: 1.8;
}

/* FOOTER */
footer {
    color: #526D63;
    font-size: 12px;
    font-weight: 700;
    padding-top: 28px;
}

/* RESPONSIVE */
@media (max-width: 700px) {
    .content {
        padding: 22px 17px;
    }

    .welcome {
        padding: 25px 22px;
        min-height: 165px;
    }

    .welcome h2 {
        font-size: 21px;
    }

    .topbar h1 {
        font-size: 24px;
    }
}

/* =================================
   BACKGROUND TRANSPARAN DASHBOARD
================================= */

/* Background utama */
body {
    background:
        linear-gradient(rgba(239, 250, 244, .18), rgba(239, 250, 244, .18)),
        url("../static/sembako.png") center center / cover fixed no-repeat !important;
}

/* Area konten tidak menggunakan background putih */
.content {
    background: transparent !important;
}

/* Kotak judul dashboard */
.topbar > div:first-child {
    background: rgba(255, 255, 255, .76);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    padding: 18px 24px;
    border-radius: 18px;
    border: 1px solid rgba(255,255,255,.8);
    box-shadow: 0 6px 20px rgba(34, 81, 68, .07);
}

/* Kotak judul Ringkasan dan Akses Cepat */
.section-heading > div {
    background: rgba(255, 255, 255, .78);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    padding: 14px 20px;
    border-radius: 15px;
    border: 1px solid rgba(255,255,255,.85);
    box-shadow: 0 5px 16px rgba(34, 81, 68, .06);
}

/* Hilangkan kesan background putih pada kartu akses cepat */
.quick-card {
    background: rgba(255, 255, 255, .70) !important;
    backdrop-filter: blur(9px);
    -webkit-backdrop-filter: blur(9px);
}

/* Kotak informasi admin lebih transparan */
.info-box {
    background: rgba(255, 248, 233, .82) !important;
    backdrop-filter: blur(9px);
    -webkit-backdrop-filter: blur(9px);
}

/* Profil admin */
.admin-profile {
    background: rgba(255, 255, 255, .82) !important;
    backdrop-filter: blur(8px);
}

/* Warna tulisan */
.topbar h1,
.section-heading h2 {
    color: #174D46 !important;
}

.topbar p,
.section-heading p {
    color: #35584E !important;
    font-weight: 800 !important;
}

/* Kartu statistik tetap berwarna lembut */
.kartu {
    border: 1px solid rgba(255,255,255,.65);
}

/* PERBAIKAN LAYOUT SIDEBAR DAN DASHBOARD */

.layout {
    display: flex !important;
    flex-direction: row !important;
    align-items: stretch;
    min-height: 100vh;
}

.sidebar {
    width: 255px !important;
    min-width: 255px;
    flex: 0 0 255px;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

.sidebar-menu {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.sidebar-menu a {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 13px 14px;
    white-space: nowrap;
}

.sidebar-bottom {
    margin-top: auto;
}

.content {
    flex: 1 1 0;
    min-width: 0;
    width: auto;
}

@media (max-width: 700px) {
    .layout {
        flex-direction: column !important;
    }

    .sidebar {
        width: 100% !important;
        min-width: 0;
        min-height: auto;
        flex: none;
    }
}

/* NOTIFIKASI STOK DASHBOARD */
.dashboard-stock-alert {
    margin-bottom: 28px;
    padding: 22px 25px;
    border-radius: 20px;
    background: rgba(255, 248, 230, .94);
    border: 1px solid #F1D69A;
    box-shadow: 0 7px 20px rgba(34, 81, 68, .07);
}

.dashboard-stock-alert.safe {
    background: rgba(236, 253, 245, .94);
    border-color: #A7E5C1;
}

.dashboard-alert-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 10px;
}

.dashboard-alert-icon {
    width: 43px;
    height: 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: #FFE8B5;
    font-size: 21px;
}

.dashboard-stock-alert.safe .dashboard-alert-icon {
    background: #D5F3E1;
}

.dashboard-alert-heading h3 {
    color: #946316;
    font-size: 16px;
    font-weight: 900;
}

.dashboard-stock-alert.safe h3 {
    color: #248454;
}

.dashboard-stock-alert > p {
    color: #6B6655;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.7;
}

.dashboard-alert-list {
    display: grid;
    gap: 9px;
    margin-top: 15px;
}

.dashboard-alert-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 12px 15px;
    background: rgba(255,255,255,.85);
    border-radius: 11px;
    font-size: 13px;
}

.dashboard-alert-item strong {
    color: #B7791F;
}

.dashboard-stock-alert.safe > p {
    color: #47745C;
}
/* SAMAKAN TAMPILAN DASHBOARD DENGAN RIWAYAT STOK */

body {
    background: #F1F8F6 !important;
    color: #174D46 !important;
}

body .layout > .sidebar {
    background: linear-gradient(
        160deg,
        #176F68,
        #12564F 65%,
        #104B45
    ) !important;
    color: white !important;
}

.content {
    background: transparent !important;
}
/* HEADER DASHBOARD DISESUAIKAN DENGAN RIWAYAT STOK */

.topbar {
    display: flex !important;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 30px !important;
}

.topbar > div:first-child {
    background: transparent !important;
    backdrop-filter: none !important;
    -webkit-backdrop-filter: none !important;
    padding: 0 !important;
    border: none !important;
    box-shadow: none !important;
}

.topbar h1 {
    color: #174D46 !important;
    font-size: 29px !important;
    font-weight: 900 !important;
}

.topbar p {
    color: #637C74 !important;
    font-size: 14px !important;
    font-weight: 700 !important;
    margin-top: 6px !important;
}

.admin-profile {
    background: white !important;
    padding: 10px 17px !important;
    border-radius: 16px !important;
    border: none !important;
    box-shadow: 0 7px 20px rgba(34,81,68,.07) !important;
}
/* PENYESUAIAN SIDEBAR */

.sidebar-brand {
    padding: 12px !important;
    margin-bottom: 38px !important;
}

.sidebar-menu {
    gap: 7px !important;
}

.sidebar-menu a {
    display: flex !important;
    align-items: center !important;
    gap: 10px !important;
    padding: 13px 14px !important;
    border-radius: 12px !important;
    color: #E2F4EF !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
    transition: .25s ease;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,.19) !important;
    color: white !important;
}
/* BANNER DASHBOARD LEBIH SERASI */

.welcome {
    background: linear-gradient(160deg, #174E43, #103B34) !important;
    border-radius: 19px !important;
    padding: 28px 30px !important;
    min-height: auto !important;
    box-shadow: 0 7px 20px rgba(34,81,68,.07) !important;
}

.welcome::after {
    opacity: .12 !important;
}

.welcome h2 {
    font-size: 24px !important;
}

.welcome p {
    font-size: 13px !important;
}
/* KARTU STATISTIK DASHBOARD */

.kartu {
    background: #FFFFFF !important;
    border: 1px solid #EAF1EF !important;
    border-bottom: 1px solid #EAF1EF !important;
    border-radius: 18px !important;
    padding: 24px !important;
    box-shadow: 0 7px 20px rgba(34,81,68,.07) !important;
}

.kartu.produk,
.kartu.kategori,
.kartu.pesanan,
.kartu.pending {
    background: #FFFFFF !important;
}

.kartu-label {
    color: #637C74 !important;
}

.angka {
    color: #174D46 !important;
}

.kartu-desc {
    color: #637C74 !important;
}

.kartu-icon {
    background: #F1F8F6 !important;
    box-shadow: none !important;
}
/* JUDUL BAGIAN DASHBOARD */

.section-heading > div {
    background: #FFFFFF !important;
    border: 1px solid #EAF1EF !important;
    border-radius: 16px !important;
    padding: 14px 20px !important;
    box-shadow: 0 7px 20px rgba(34, 81, 68, .07) !important;
}

.section-heading h2 {
    color: #174D46 !important;
    font-size: 20px !important;
    font-weight: 900 !important;
}

.section-heading p {
    color: #71867F !important;
    font-size: 12px !important;
    font-weight: 600 !important;
}
/* NOTIFIKASI STOK - GAYA RIWAYAT STOK */

.dashboard-stock-alert {
    background: #FFFFFF !important;
    border: 1px solid #EAF1EF !important;
    border-radius: 18px !important;
    padding: 23px 25px !important;
    box-shadow: 0 7px 20px rgba(34, 81, 68, .07) !important;
}

.dashboard-stock-alert.safe {
    background: #FFFFFF !important;
    border-color: #EAF1EF !important;
}

.dashboard-alert-icon {
    background: #DDF5EF !important;
    color: #187D79 !important;
}

.dashboard-stock-alert.safe .dashboard-alert-icon {
    background: #DDF5EF !important;
}

.dashboard-alert-heading h3,
.dashboard-stock-alert.safe h3 {
    color: #248454 !important;
}

.dashboard-stock-alert > p {
    color: #637C74 !important;
}
/* HILANGKAN DEKORASI IKON BANNER */

.welcome::after {
    content: none !important;
    display: none !important;
}
/* KARTU AKSES CEPAT */

.quick-card {
    background: #FFFFFF !important;
    border: 1px solid #EAF1EF !important;
    border-radius: 18px !important;
    box-shadow: 0 7px 20px rgba(34,81,68,.07) !important;
}

.quick-icon.teal,
.quick-icon.orange,
.quick-icon.purple {
    background: #F1F8F6 !important;
}

.quick-text strong {
    color: #174D46 !important;
}

.quick-text span {
    color: #71867F !important;
}
/* INFORMASI ADMIN - GAYA RIWAYAT STOK */

.info-box {
    background: #FFFFFF !important;
    border: 1px solid #EAF1EF !important;
    border-radius: 18px !important;
    padding: 23px !important;
    box-shadow: 0 7px 20px rgba(34,81,68,.07) !important;
}

.info-icon {
    background: #F1F8F6 !important;
}

.info-box h3 {
    color: #174D46 !important;
}

.info-box p {
    color: #637C74 !important;
}
.sidebar-bottom {
    background: transparent !important;
    padding: 12px 8px 0 !important;
}

.sidebar-bottom .logout-link {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-start !important;
    padding: 13px 14px !important;
    border-radius: 12px !important;
    background: transparent !important;
    color: #FFE0D5 !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    border: none !important;
}

.sidebar-bottom .logout-link:hover {
    background: rgba(255,255,255,.15) !important;
}
/* =====================================
   SIDEBAR DASHBOARD - SAMA DENGAN RIWAYAT STOK
===================================== */

body {
    font-family: 'Nunito Sans', sans-serif !important;
}

.layout > .sidebar {
    width: 255px !important;
    min-width: 255px !important;
    background: linear-gradient(160deg, #174E43, #103B34) !important;
    color: white !important;
    padding: 28px 17px !important;
    display: flex !important;
    flex-direction: column !important;
    min-height: 100vh !important;
}

.layout .sidebar {
    background: #103B34 !important;
}
/* LOGO DAN IDENTITAS TOKO */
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
    font-size: 18px !important;
    font-weight: 900 !important;
    margin-bottom: 0 !important;
}
.brand-info span {
    display: inline-block !important;
    margin-top: 4px !important;
    font-size: 9px !important;
    letter-spacing: 1.7px !important;
    color: #B8DCCE !important;
    font-weight: 800 !important;
    background: transparent !important;
    padding: 0 !important;
    border: none !important;
    border-radius: 0 !important;
    box-shadow: none !important;
}

/* JUDUL MENU */
.menu-title {
    color: #91BCAF !important;
    font-size: 10px !important;
    font-weight: 900 !important;
    letter-spacing: 1.5px !important;
    padding: 0 13px !important;
    margin-bottom: 13px !important;
}

/* DAFTAR MENU */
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

/* MENU AKTIF */
.sidebar-menu a.active {
    background: #286F5D !important;
    color: white !important;
    box-shadow: inset 3px 0 #B9E6C9 !important;
}

/* TOMBOL LOGOUT */
/* TOMBOL LOGOUT - STYLE BARU */
.sidebar-bottom {
    margin-top: auto !important;
    padding: 25px 14px 0 !important;
    background: transparent !important;
}

.sidebar-bottom a {
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100% !important;
    padding: 16px !important;
    border-radius: 15px !important;
    color: #FFE0D5 !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
    background: rgba(255,255,255,.13) !important;
    border: 1px solid rgba(255,255,255,.18) !important;
    transition: .2s ease !important;
}

.sidebar-bottom a:hover {
    background: rgba(255,255,255,.19) !important;
    color: white !important;
}
    </style>
</head>

<body>

<div class="layout">


<!-- SIDEBAR -->
<aside class="sidebar" style="background: #103B34 !important;">

    <div class="sidebar-brand">
        <div class="brand-logo">🛒</div>
        <div class="brand-info">
            <h2>SembakoKita</h2>
            <span>ADMIN PANEL</span>
        </div>
    </div>

    <div class="menu-title">MENU UTAMA</div>

    <nav class="sidebar-menu">
        <a href="dashboard.php" class="active">▦ Dashboard</a>
        <a href="produk.php">📦 Kelola Produk</a>
        <a href="riwayat-stok.php">📋 Riwayat Stok</a>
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

        <!-- HEADER -->
        <header class="topbar">
            <div>
                <h1>Dashboard</h1>
                <p>Kelola dan pantau toko SembakoKita di sini.</p>
            </div>

            <div class="admin-profile">
                <div class="profile-icon">👤</div>
                <div class="profile-info">
                    <strong>Administrator</strong>
                    <span>Admin SembakoKita</span>
                </div>
            </div>
        </header>


        <!-- WELCOME -->
        <section class="welcome">
            <div class="welcome-text">
                <small>WELCOME BACK, ADMIN!</small>
                <h2>Halo, Selamat Datang! 👋</h2>
                <p>Yuk, pantau aktivitas dan kelola toko SembakoKita hari ini.</p>
            </div>
        </section>


<!-- NOTIFIKASI STOK DASHBOARD -->
<?php if ($stokMenipis > 0 || $stokHabis > 0): ?>

    <section class="dashboard-stock-alert">

        <div class="dashboard-alert-heading">
            <div class="dashboard-alert-icon">⚠️</div>
            <h3>Peringatan Persediaan Produk</h3>
        </div>

        <p>
            Ada <?= $stokMenipis + $stokHabis ?>
            produk yang membutuhkan perhatian.
            Segera periksa dan lakukan pengisian stok.
        </p>

        <div class="dashboard-alert-list">

            <?php if ($queryRestok): ?>
                <?php while ($produk = mysqli_fetch_assoc($queryRestok)): ?>

                    <div class="dashboard-alert-item">

                        <span>
                            <?= htmlspecialchars(
                                $produk['name'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </span>

                        <strong>
                            <?php if ((int)$produk['stock'] <= 0): ?>
                                STOK HABIS
                            <?php else: ?>
                                Sisa <?= (int)$produk['stock'] ?> unit
                            <?php endif; ?>
                        </strong>

                    </div>

                <?php endwhile; ?>
            <?php endif; ?>

        </div>

    </section>

<?php else: ?>

    <section class="dashboard-stock-alert safe">

        <div class="dashboard-alert-heading">
            <div class="dashboard-alert-icon">✓</div>
            <h3>Persediaan Produk Aman</h3>
        </div>

        <p>
            Tidak ada produk dengan stok menipis atau habis.
            Seluruh persediaan berada di atas batas minimum.
        </p>

    </section>

<?php endif; ?>

        <!-- STATISTIK -->
        <section>

            <div class="section-heading">
                <div>
                    <h2>Ringkasan Toko</h2>
                    <p>Informasi data toko secara keseluruhan</p>
                </div>
            </div>

            <div class="ringkasan">

                <div class="kartu produk">
                    <div class="kartu-top">
                        <span class="kartu-label">TOTAL PRODUK</span>
                        <div class="kartu-icon">📦</div>
                    </div>

                    <div class="angka"><?= $totalProduk ?></div>
                    <div class="kartu-desc">Produk dalam database</div>
                </div>


                <div class="kartu kategori">
                    <div class="kartu-top">
                        <span class="kartu-label">TOTAL KATEGORI</span>
                        <div class="kartu-icon">🏷️</div>
                    </div>

                    <div class="angka"><?= $totalKategori ?></div>
                    <div class="kartu-desc">Kategori produk tersedia</div>
                </div>


                <div class="kartu pesanan">
                    <div class="kartu-top">
                        <span class="kartu-label">TOTAL PESANAN</span>
                        <div class="kartu-icon">🛍️</div>
                    </div>

                    <div class="angka"><?= $totalPesanan ?></div>
                    <div class="kartu-desc">Seluruh pesanan pelanggan</div>
                </div>


                <div class="kartu pending">
                    <div class="kartu-top">
                        <span class="kartu-label">PESANAN PENDING</span>
                        <div class="kartu-icon">⏳</div>
                    </div>

                    <div class="angka"><?= $pesananPending ?></div>
                    <div class="kartu-desc">Pesanan menunggu diproses</div>
                </div>

            </div>

        </section>


        <!-- MENU CEPAT -->
        <section class="quick-section">

            <div class="section-heading">
                <div>
                    <h2>Akses Cepat</h2>
                    <p>Pilih menu untuk mulai mengelola toko</p>
                </div>
            </div>

            <div class="quick-menu">

                <a href="produk.php" class="quick-card">
                    <div class="quick-icon teal">📦</div>
                    <div class="quick-text">
                        <strong>Kelola Produk</strong>
                        <span>Tambah dan edit produk</span>
                    </div>
                    <span class="arrow">›</span>
                </a>


                <a href="kategori.php" class="quick-card">
                    <div class="quick-icon orange">🏷️</div>
                    <div class="quick-text">
                        <strong>Kelola Kategori</strong>
                        <span>Atur kategori produk</span>
                    </div>
                    <span class="arrow">›</span>
                </a>


                <a href="pesanan.php" class="quick-card">
                    <div class="quick-icon purple">🛍️</div>
                    <div class="quick-text">
                        <strong>Kelola Pesanan</strong>
                        <span>Pantau pesanan pelanggan</span>
                    </div>
                    <span class="arrow">›</span>
                </a>

            </div>

        </section>


        <!-- INFORMASI -->
        <section class="info-box">

            <div class="info-icon">💡</div>

            <div>
                <h3>Informasi Admin</h3>
                <p>
                    Selamat mengelola SembakoKita! Pastikan informasi
                    produk selalu diperbarui, stok terpantau, dan
                    pesanan pelanggan diproses dengan baik.
                </p>
            </div>

        </section>


        <footer>
            © <?= date('Y') ?> SembakoKita. All Rights Reserved.
        </footer>

    </main>

</div>

</body>
</html>