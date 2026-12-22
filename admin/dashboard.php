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
    --dark-green: #103B34;
    --main-green: #25866A;
    --mint: #DDF3E7;
    --text-dark: #174D46;
    --text-muted: #71867F;
    --border: #E3EEE8;
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: 'Nunito Sans', sans-serif;
    background: #F1F8F6;
    color: var(--text-dark);
}

a {
    text-decoration: none;
}

.layout {
    display: flex;
    flex-direction: row;
    align-items: stretch;
    min-height: 100vh;
}

/* SIDEBAR */
.sidebar {
    width: 255px;
    min-width: 255px;
    flex: 0 0 255px;
    min-height: 100vh;
    padding: 28px 17px;
    display: flex;
    flex-direction: column;
    background: #103B34 !important;
    color: white;
}

.sidebar-brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px 10px 16px;
    margin-bottom: 18px;
    border-bottom: 1px solid rgba(255,255,255,.13);
}

.brand-logo {
    width: 46px;
    height: 46px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #E9F5D8;
    border-radius: 14px;
    font-size: 23px;
}

.brand-info h2 {
    color: white;
    font-size: 18px;
    font-weight: 900;
}

.brand-info span {
    display: inline-block;
    margin-top: 4px;
    color: #B8DCCE;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.7px;
}

.menu-title {
    padding: 0 13px;
    margin-bottom: 13px;
    color: #91BCAF;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.5px;
}

.sidebar-menu {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.sidebar-menu a {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    padding: 13px 14px;
    margin: 0;
    border-radius: 11px;
    color: #D5E9E1;
    background: transparent;
    font-size: 13px;
    font-weight: 700;
    white-space: nowrap;
    transition: .2s ease;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,.09);
    color: white;
    transform: none;
}

.sidebar-menu a.active {
    background: #286F5D;
    color: white;
    box-shadow: inset 3px 0 #B9E6C9;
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
    color: white !important;
    transform: none !important;
}

/* KONTEN UTAMA */
.content {
    flex: 1 1 0;
    width: auto;
    min-width: 0;
    padding: 32px 38px;
    background: #F1F8F6;
}

/* HEADER DASHBOARD */
.topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 23px 27px;
    margin-bottom: 25px;
    border-radius: 18px;
    background: linear-gradient(115deg, #155C49, #25866A, #55AD83);
    box-shadow: 0 8px 22px rgba(24,94,68,.13);
}

.topbar > div:first-child {
    padding: 0;
    border: none;
    background: transparent;
    box-shadow: none;
}

.topbar h1 {
    color: white;
    font-size: 25px;
    font-weight: 900;
}

.topbar p {
    margin-top: 5px;
    color: #E1F5E9;
    font-size: 13px;
    font-weight: 600;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 11px;
    flex-shrink: 0;
    padding: 10px 15px;
    border: 1px solid rgba(255,255,255,.3);
    border-radius: 13px;
    background: rgba(255,255,255,.14);
}

.profile-icon {
    width: 39px;
    height: 39px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: #E1F3E8;
    font-size: 19px;
}

.profile-info strong {
    display: block;
    color: white;
    font-size: 12px;
    font-weight: 900;
}

.profile-info span {
    display: block;
    margin-top: 3px;
    color: #D7F0E2;
    font-size: 10px;
    font-weight: 600;
}

/* WELCOME BANNER */
.welcome {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    min-height: 180px;
    padding: 30px 34px;
    margin-bottom: 27px;
    border-radius: 20px;
    background: linear-gradient(115deg, #174E43, #25866A, #55AD83);
    box-shadow: 0 8px 22px rgba(24,94,68,.12);
}

.welcome::after {
    content: "🛒";
    position: absolute;
    right: 45px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 82px;
    opacity: .15;
}

.welcome-text {
    position: relative;
    z-index: 1;
}

.welcome small {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 30px;
    background: rgba(255,255,255,.15);
    color: #DDF5E7;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.5px;
}

.welcome h2 {
    margin: 12px 0 7px;
    color: white;
    font-size: 25px;
    font-weight: 900;
}

.welcome p {
    color: #E5F7EB;
    font-size: 13px;
    font-weight: 600;
}

/* NOTIFIKASI STOK */
.dashboard-stock-alert {
    padding: 22px 25px;
    margin-bottom: 28px;
    border: 1px solid #F0D9A9;
    border-radius: 17px;
    background: #FFFAEF;
    box-shadow: 0 5px 16px rgba(34,81,68,.04);
}

.dashboard-stock-alert.safe {
    border-color: #BFE2CA;
    background: #F1FAF3;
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
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: #FFE8B5;
    font-size: 21px;
}

.dashboard-stock-alert.safe .dashboard-alert-icon {
    background: #DDF3E4;
}

.dashboard-alert-heading h3 {
    color: #946316;
    font-size: 15px;
    font-weight: 900;
}

.dashboard-stock-alert.safe h3 {
    color: #248454;
}

.dashboard-stock-alert > p {
    color: #75694F;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.7;
}

.dashboard-stock-alert.safe > p {
    color: #47745C;
}

.dashboard-alert-list {
    display: grid;
    gap: 9px;
    margin-top: 15px;
}

.dashboard-alert-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 15px;
    border: 1px solid #F3E7CD;
    border-radius: 10px;
    background: white;
    font-size: 13px;
}

.dashboard-alert-item strong {
    color: #B7791F;
    font-size: 12px;
}

/* JUDUL BAGIAN */
.section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 17px;
}

.section-heading > div {
    padding: 0;
    border: none;
    background: transparent;
    box-shadow: none;
}

.section-heading h2 {
    color: #174D46;
    font-size: 20px;
    font-weight: 900;
}

.section-heading p {
    margin-top: 4px;
    color: #71867F;
    font-size: 12px;
    font-weight: 600;
}

/* RINGKASAN TOKO */
.ringkasan {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 30px;
}

.kartu {
    min-width: 0;
    padding: 21px;
    border: 1px solid transparent;
    border-radius: 17px;
    box-shadow: 0 5px 16px rgba(34,81,68,.05);
    transition: .2s ease;
}

.kartu:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 22px rgba(34,81,68,.10);
}

.kartu.produk {
    background: linear-gradient(120deg, #DDF3E4, #F2FAF3);
    border-color: #BFE2CA;
}

.kartu.kategori {
    background: linear-gradient(120deg, #FFF0D2, #FFFAEF);
    border-color: #F0D9A9;
}

.kartu.pesanan {
    background: linear-gradient(120deg, #E2EBFA, #F5F8FF);
    border-color: #C9D8F0;
}

.kartu.pending {
    background: linear-gradient(120deg, #F0E8FA, #FAF6FF);
    border-color: #DFD0F0;
}

.kartu-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 18px;
}

.kartu-label {
    color: #526E61;
    font-size: 11px;
    font-weight: 900;
    letter-spacing: .4px;
}

.kartu-icon {
    width: 43px;
    height: 43px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: rgba(255,255,255,.75);
    font-size: 21px;
}

.angka {
    color: #26764A;
    font-size: 34px;
    font-weight: 900;
    line-height: 1.2;
}

.kartu.kategori .angka {
    color: #A97520;
}

.kartu.pesanan .angka {
    color: #5275A5;
}

.kartu.pending .angka {
    color: #8056A8;
}

.kartu-desc {
    margin-top: 7px;
    color: #71867F;
    font-size: 11px;
    font-weight: 700;
}

/* AKSES CEPAT */
.quick-section {
    margin-bottom: 30px;
}

.quick-menu {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}

.quick-card {
    display: flex;
    align-items: center;
    gap: 13px;
    min-width: 0;
    padding: 20px;
    border: 1px solid #E3EEE8;
    border-radius: 17px;
    background: white;
    box-shadow: 0 5px 16px rgba(34,81,68,.05);
    transition: .2s ease;
}

.quick-card:hover {
    transform: translateY(-4px);
    border-color: #A8D9C1;
    box-shadow: 0 10px 22px rgba(34,81,68,.09);
}

.quick-icon {
    width: 47px;
    height: 47px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    font-size: 21px;
}

.quick-icon.teal {
    background: #DDF3E4;
}

.quick-icon.orange {
    background: #FFF0D2;
}

.quick-icon.purple {
    background: #F0E8FA;
}

.quick-text {
    min-width: 0;
}

.quick-text strong {
    display: block;
    margin-bottom: 4px;
    color: #174D46;
    font-size: 12px;
    font-weight: 900;
}

.quick-text span {
    color: #71867F;
    font-size: 11px;
    font-weight: 600;
}

.arrow {
    margin-left: auto;
    color: #25866A;
    font-size: 23px;
    font-weight: 900;
}

/* INFORMASI ADMIN */
.info-box {
    display: flex;
    align-items: flex-start;
    gap: 15px;
    padding: 22px 24px;
    border: 1px solid #E3EEE8;
    border-radius: 17px;
    background: white;
    box-shadow: 0 5px 16px rgba(34,81,68,.05);
}

.info-icon {
    width: 44px;
    height: 44px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: #FFF0D2;
    font-size: 21px;
}

.info-box h3 {
    margin-bottom: 5px;
    color: #174D46;
    font-size: 14px;
    font-weight: 900;
}

.info-box p {
    color: #71867F;
    font-size: 12px;
    font-weight: 600;
    line-height: 1.8;
}

/* FOOTER */
footer {
    padding: 25px 0 5px;
    color: #91A49E;
    font-size: 11px;
    font-weight: 600;
    text-align: center;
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
        min-width: 0;
        min-height: auto;
        flex: none;
        padding: 17px;
    }

    .sidebar-brand {
        margin-bottom: 17px;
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
        gap: 5px;
        padding: 11px 4px;
        font-size: 10px;
        white-space: normal;
        text-align: center;
    }

    .content {
        padding: 22px 17px;
    }

    .topbar {
        align-items: flex-start;
        padding: 19px;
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
        min-height: 155px;
        padding: 23px 20px;
    }

    .welcome h2 {
        font-size: 20px;
    }

    .welcome p {
        max-width: 85%;
        font-size: 12px;
    }

    .welcome::after {
        right: 10px;
        font-size: 55px;
    }

    .ringkasan {
        gap: 12px;
    }

    .kartu {
        padding: 16px;
    }

    .angka {
        font-size: 29px;
    }

    .quick-menu {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 380px) {
    .ringkasan {
        grid-template-columns: 1fr;
    }

    .topbar {
        flex-direction: column;
    }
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