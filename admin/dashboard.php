
<?php
session_start();
require_once "../koneksi.php";

// Pastikan admin sudah login
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

// Pastikan token CSRF tersedia
if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

// Fungsi menghitung jumlah data
function jumlahData($conn, $sql) {
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        return 0;
    }

    $data = mysqli_fetch_assoc($result);

    return (int) ($data["total"] ?? 0);
}

// Ringkasan dashboard
$totalProduk = jumlahData(
    $conn,
    "SELECT COUNT(*) AS total FROM products"
);

$totalKategori = jumlahData(
    $conn,
    "SELECT COUNT(*) AS total FROM categories"
);

// Periksa tabel orders
$cekOrders = mysqli_query($conn, "SHOW TABLES LIKE 'orders'");

$totalPesanan = 0;

if ($cekOrders && mysqli_num_rows($cekOrders) > 0) {
    $totalPesanan = jumlahData(
        $conn,
        "SELECT COUNT(*) AS total FROM orders"
    );
}

// Nama admin
$username = htmlspecialchars(
    $_SESSION["admin_username"] ?? "Admin",
    ENT_QUOTES,
    "UTF-8"
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Admin | Sembako-Kita</title>

    <link rel="stylesheet" href="admin.css">

    <style>
        /* SIDEBAR */
        .admin-layout {
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            flex: 0 0 260px;
            width: 260px;
            min-height: 100vh;
            position: sticky;
            top: 0;
            height: 100vh;
            overflow-y: auto;
        }

        .sidebar-menu {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            border-radius: 10px;
            white-space: nowrap;
        }

        .sidebar-bottom {
            margin-top: auto;
        }

        .sidebar-menu a.active {
            background: rgba(255,255,255,.17);
            color: white;
        }

        /* KONTEN */
        .admin-content {
            flex: 1;
            min-width: 0;
            padding: 30px;
        }

        .admin-topbar {
            background: white;
            color: #263B3B;
            padding: 18px 24px;
            border-radius: 12px;
            margin-bottom: 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .welcome-section {
            margin-bottom: 28px;
        }

        .welcome-section h1 {
            margin: 0 0 8px;
            font-size: 28px;
        }

        .welcome-section p {
            margin: 0;
            color: #71817F;
        }

        /* RINGKASAN */
        .stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
        }

        .stat-card {
            position: relative;
            padding: 25px;
            background: white;
            border-radius: 14px;
            box-shadow: 0 4px 15px rgba(0,0,0,.04);
            border-left: 5px solid #359FA0;
        }

        .stat-card h3 {
            margin: 0 0 14px;
            color: #71817F;
            font-size: 15px;
        }

        .stat-card .number {
            font-size: 32px;
            font-weight: 900;
            color: #263B3B;
        }

        .stat-icon {
            font-size: 27px;
            margin-bottom: 12px;
        }

        .section-title {
            margin: 35px 0 18px;
            font-size: 21px;
        }

        /* MENU PENGELOLAAN */
        .menu-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
        }

        .menu-card {
            display: block;
            padding: 23px;
            background: white;
            border-radius: 14px;
            color: #263B3B;
            text-decoration: none;
            box-shadow: 0 4px 15px rgba(0,0,0,.04);
            transition: .2s;
            border: 1px solid #EDF2F0;
        }

        .menu-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 22px rgba(0,0,0,.08);
        }

        .menu-card .icon {
            font-size: 29px;
            margin-bottom: 13px;
        }

        .menu-card h3 {
            margin: 0 0 8px;
            color: #287F80;
            font-size: 17px;
        }

        .menu-card p {
            margin: 0;
            color: #71817F;
            font-size: 14px;
            line-height: 1.6;
        }

        /* INFORMASI */
        .dashboard-notice {
            margin-top: 25px;
            padding: 17px 20px;
            background: #E4F5F1;
            border-radius: 10px;
            color: #286B63;
            font-size: 14px;
            line-height: 1.7;
        }

        @media (max-width: 1000px) {
            .menu-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 760px) {
            .sidebar {
                flex-basis: 190px;
                width: 190px;
            }

            .admin-content {
                padding: 20px 15px;
            }
        }

        @media (max-width: 600px) {
            .admin-layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                min-width: 0;
                height: auto;
                min-height: auto;
                position: relative;
            }

            .stats,
            .menu-grid {
                grid-template-columns: 1fr;
            }

            .admin-topbar {
                padding: 15px;
            }

            .welcome-section h1 {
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
            <h2>🌱 SembakoKita</h2>
            <p>Admin Panel</p>
        </div>

        <nav class="sidebar-menu">

            <a href="dashboard.php" class="active">
                <span class="menu-icon">▦</span>
                Dashboard
            </a>

            <a href="produk.php">
                <span class="menu-icon">📦</span>
                Kelola Produk
            </a>

            <a href="kategori.php">
                <span class="menu-icon">🧾</span>
                Kelola Kategori
            </a>

            <a href="pesanan.php">
                <span class="menu-icon">🛒</span>
                Kelola Pesanan
            </a>

            <a href="pelanggan.php">
                <span class="menu-icon">👥</span>
                Data Pelanggan
            </a>

            <a href="laporan.php">
                <span class="menu-icon">📊</span>
                Laporan Penjualan
            </a>

            <a href="../index.php">
                <span class="menu-icon">🌐</span>
                Lihat Website
            </a>

        </nav>

        <div class="sidebar-bottom">
            <a href="logout.php">
                <span class="menu-icon">↪</span>
                Logout
            </a>
        </div>

    </aside>

    <!-- KONTEN DASHBOARD -->
    <main class="admin-content">

        <header class="admin-topbar">
            <strong>Dashboard Admin</strong>
            <span>Halo, <?= $username ?> 👋</span>
        </header>

        <section class="welcome-section">
            <h1>Selamat Datang!</h1>
            <p>
                Selamat datang di panel pengelolaan toko Sembako-Kita.
                Pantau aktivitas toko melalui dashboard ini.
            </p>
        </section>

        <!-- RINGKASAN DATA -->
        <section class="stats">

            <div class="stat-card">
                <div class="stat-icon">📦</div>
                <h3>Total Produk</h3>
                <div class="number"><?= $totalProduk ?></div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">🧾</div>
                <h3>Total Kategori</h3>
                <div class="number"><?= $totalKategori ?></div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">🛒</div>
                <h3>Total Pesanan</h3>
                <div class="number"><?= $totalPesanan ?></div>
            </div>

        </section>

        <h2 class="section-title">Menu Pengelolaan</h2>

        <section class="menu-grid">

            <a href="produk.php" class="menu-card">
                <div class="icon">📦</div>
                <h3>Kelola Produk</h3>
                <p>
                    Kelola informasi produk, harga, dan stok barang.
                </p>
            </a>

            <a href="kategori.php" class="menu-card">
                <div class="icon">🧾</div>
                <h3>Kelola Kategori</h3>
                <p>
                    Kelola kategori barang yang tersedia di toko.
                </p>
            </a>

            <a href="pesanan.php" class="menu-card">
                <div class="icon">🛒</div>
                <h3>Kelola Pesanan</h3>
                <p>
                    Periksa transaksi dan perbarui status pesanan pelanggan.
                </p>
            </a>

            <a href="pelanggan.php" class="menu-card">
                <div class="icon">👥</div>
                <h3>Data Pelanggan</h3>
                <p>
                    Lihat akun, email, nomor telepon, dan alamat pelanggan.
                </p>
            </a>

            <a href="laporan.php" class="menu-card">
                <div class="icon">📊</div>
                <h3>Laporan Penjualan</h3>
                <p>
                    Lihat ringkasan transaksi, total pendapatan,
                    dan rincian penjualan berdasarkan periode.
                </p>
            </a>

        </section>

        <div class="dashboard-notice">
            <strong>Informasi:</strong>
            Gunakan menu di atas untuk mengelola data toko.
            Laporan penjualan dihitung berdasarkan transaksi
            yang tersimpan di database.
        </div>

    </main>

</div>

</body>
</html>
