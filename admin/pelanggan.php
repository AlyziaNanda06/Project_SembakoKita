
<?php
session_name("SEMBAKOKITA_ADMIN");
session_start();

require_once "../koneksi.php";

// Pastikan admin sudah login
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Pencarian pelanggan
$cari = trim($_GET["cari"] ?? "");

// Filter role
$role = $_GET["role"] ?? "customer";

if (!in_array($role, ["customer", "admin", "semua"], true)) {
    $role = "customer";
}

// Statistik akun
$sqlStatistik = "
    SELECT
        COUNT(*) AS total,
        SUM(role = 'customer') AS pelanggan,
        SUM(role = 'admin') AS admin
    FROM users
";

$resultStatistik = mysqli_query($conn, $sqlStatistik);

$statistik = [
    "total" => 0,
    "pelanggan" => 0,
    "admin" => 0
];

if ($resultStatistik) {
    $statistik = array_merge(
        $statistik,
        mysqli_fetch_assoc($resultStatistik) ?: []
    );
}

// Query daftar pengguna
$sql = "
    SELECT
        id,
        name,
        email,
        phone,
        address,
        city,
        province,
        postal_code,
        role,
        created_at
    FROM users
    WHERE 1 = 1
";

$types = "";
$params = [];

if ($role !== "semua") {
    $sql .= " AND role = ?";
    $types .= "s";
    $params[] = $role;
}

if ($cari !== "") {
    $sql .= "
        AND (
            name LIKE ?
            OR email LIKE ?
            OR phone LIKE ?
        )
    ";

    $types .= "sss";
    $kataCari = "%" . $cari . "%";

    $params[] = $kataCari;
    $params[] = $kataCari;
    $params[] = $kataCari;
}

$sql .= " ORDER BY created_at DESC, id DESC";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    exit("Query pelanggan gagal disiapkan.");
}

if ($types !== "") {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$resultPelanggan = mysqli_stmt_get_result($stmt);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Pelanggan | SembakoKita</title>

    <link rel="stylesheet" href="admin.css">
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            min-height: 100%;
            background: #F3F8F5 !important;
            background-image: none !important;
            font-family: 'Nunito Sans', sans-serif;
        }

        /* ==============================
           ADMIN LAYOUT
        ============================== */
        .admin-layout {
            display: flex;
            min-height: 100vh;
            background: #F3F8F5 !important;
        }

        /* ==============================
           KONTEN UTAMA
        ============================== */
        .admin-content {
            margin-left: 255px;
            width: calc(100% - 255px);
            min-width: 0;
            padding: 35px 38px;
            color: #263D3A !important;
            background: #F3F8F5 !important;
            min-height: 100vh;
        }

        .admin-content > h1 {
            color: #174E43 !important;
            font-size: 28px;
            font-weight: 900;
            margin: 0 0 8px;
        }

        .admin-content > p {
            color: #71817A !important;
            font-size: 14px;
            margin: 0 0 28px;
            line-height: 1.7;
        }

        /* ==============================
           STATISTIK
        ============================== */
        .customer-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 26px;
        }

        .customer-stat {
            background: #FFFFFF;
            padding: 23px 24px;
            border-radius: 16px;
            border: 1px solid #E7F0EB;
            border-left: 4px solid #359FA0;
            box-shadow: 0 5px 18px rgba(30,75,60,.045);
            transition: .2s;
        }

        .customer-stat:hover {
            transform: translateY(-3px);
            box-shadow: 0 9px 23px rgba(30,75,60,.08);
        }

        .customer-stat p {
            color: #71817F !important;
            font-size: 13px;
            font-weight: 700;
            margin: 0 0 12px;
        }

        .customer-stat strong {
            display: block;
            color: #174E43 !important;
            font-size: 30px;
            font-weight: 900;
        }

        .customer-stat:nth-child(2) {
            border-left-color: #36A66A;
        }

        .customer-stat:nth-child(3) {
            border-left-color: #E8A34B;
        }

        /* ==============================
           PANEL
        ============================== */
        .admin-panel {
            background: #FFFFFF;
            padding: 25px;
            margin-bottom: 23px;
            border: 1px solid #E8F0EC;
            border-radius: 17px;
            box-shadow: 0 5px 20px rgba(30,75,60,.045);
        }

        .admin-panel h2 {
            color: #174E43 !important;
            font-size: 18px;
            font-weight: 900;
            margin: 0 0 8px;
        }

        .admin-panel > p {
            color: #82918A !important;
            font-size: 13px;
            margin: 0 0 21px;
            line-height: 1.6;
        }

        /* ==============================
           PENCARIAN DAN FILTER
        ============================== */
        .customer-filter {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .customer-filter input,
        .customer-filter select {
            height: 45px;
            padding: 0 14px;
            border: 1px solid #DCE9E2;
            border-radius: 10px;
            background: #FBFDFC;
            color: #263D3A !important;
            font-family: inherit;
            font-size: 13px;
            outline: none;
            transition: .2s;
        }

        .customer-filter input {
            flex: 1;
            min-width: 220px;
        }

        .customer-filter select {
            min-width: 160px;
            cursor: pointer;
        }

        .customer-filter input:focus,
        .customer-filter select:focus {
            border-color: #359FA0;
            box-shadow: 0 0 0 3px rgba(53,159,160,.10);
            background: #FFFFFF;
        }

        .customer-filter input::placeholder {
            color: #A0ADA6;
        }

        .customer-filter button,
        .customer-filter a {
            min-height: 45px;
            padding: 0 21px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
            cursor: pointer;
            transition: .2s;
        }

        .customer-filter button {
            color: #FFFFFF;
            background: #287C68;
            border: 1px solid #287C68;
        }

        .customer-filter button:hover {
            background: #1B6252;
        }

        .customer-filter a.button.gray {
            color: #526A60;
            background: #EDF4F0;
            border: 1px solid #E0EAE4;
        }

        .customer-filter a.button.gray:hover {
            background: #E1ECE5;
        }

        /* ==============================
           TABEL PELANGGAN
        ============================== */
        .customer-table-wrap {
            width: 100%;
            overflow-x: auto;
            border: 1px solid #E8F0EC;
            border-radius: 12px;
        }

        .customer-table {
            width: 100%;
            min-width: 1050px;
            border-collapse: separate;
            border-spacing: 0;
        }

        .customer-table th,
        .customer-table td {
            padding: 16px 14px;
            text-align: left;
            vertical-align: middle;
            border-bottom: 1px solid #EDF2EF;
            font-size: 13px;
        }

        .customer-table th {
            background: #F1F8F4;
            color: #365F59 !important;
            font-size: 12px;
            font-weight: 900;
            white-space: nowrap;
        }

        .customer-table tbody tr {
            background: #FFFFFF;
            transition: .15s;
        }

        .customer-table tbody tr:hover {
            background: #F7FBF8;
        }

        .customer-table tbody tr:last-child td {
            border-bottom: none;
        }

        .customer-table td {
            color: #405D55 !important;
        }

        .customer-table td:first-child {
            width: 55px;
            text-align: center;
            color: #82918A !important;
            font-weight: 700;
        }

        .customer-name {
            color: #174E43 !important;
            font-weight: 900;
            margin-bottom: 5px;
        }

        .customer-email {
            color: #84938B !important;
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        .customer-phone,
        .customer-date {
            white-space: nowrap;
        }

        .customer-address {
            min-width: 220px;
            max-width: 280px;
            white-space: normal;
            line-height: 1.7;
            color: #536663 !important;
        }

        /* ==============================
           BADGE ROLE
        ============================== */
        .customer-role {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            background: #E5F3F0;
            color: #287C68;
            font-size: 11px;
            font-weight: 900;
        }

        .customer-role.admin-role {
            background: #FFF2DD;
            color: #A56B17;
        }

        .customer-empty {
            text-align: center !important;
            padding: 35px !important;
            color: #82918A !important;
        }

        /* ==============================
           RESPONSIVE
        ============================== */
        @media (max-width: 1100px) {
            .admin-content {
                padding: 28px 25px;
            }

            .customer-stats {
                gap: 14px;
            }
        }


/* ==============================
   SIDEBAR - SAMA DENGAN DASHBOARD
============================== */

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

.brand-info h2 {
    font-size: 18px !important;
    font-weight: 900 !important;
    color: #FFFFFF !important;
    margin: 0 !important;
    line-height: 1.2 !important;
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

/* RESPONSIVE */
@media (max-width: 700px) {
    .admin-layout {
        flex-direction: column !important;
    }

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
        padding: 25px 18px !important;
    }

    .customer-stats {
        grid-template-columns: 1fr !important;
    }
}
/* HEADER MANAJEMEN PELANGGAN */
.customer-header {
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

.customer-eyebrow {
    display: block;
    color: #C8EBDD;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.8px;
    margin-bottom: 7px;
}

.customer-header h1 {
    color: #FFF !important;
    font-size: 27px;
    font-weight: 900;
    margin: 0 0 5px;
}

.customer-header p {
    color: #E0F4E9 !important;
    font-size: 13px;
    margin: 0;
}

.customer-header-icon {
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

/* KARTU STATISTIK */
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

.main .stats .stat-card:nth-child(1) h2 {
    color: #26764A !important;
}

.main .stats .stat-card:nth-child(2) h2 {
    color: #A97520 !important;
}

.main .stats .stat-card:nth-child(3) h2 {
    color: #5275A5 !important;
}

.main .stats .stat-card {
    transition: .2s ease;
}

.main .stats .stat-card:hover {
    transform: translateY(-3px);
}

@media (max-width: 600px) {
    .customer-header {
        padding: 21px 19px;
    }

    .customer-header h1 {
        font-size: 22px;
    }

    .customer-header-icon {
        width: 48px;
        height: 48px;
        font-size: 23px;
    }
}

    </style>
</head>

<body>

<div class="admin-layout">

   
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
        <a href="pelanggan.php" class="active">👥 Data Pelanggan</a>
        <a href="laporan.php">📊 Laporan Penjualan</a>
        <a href="../index.php">🛒 Kembali ke Toko</a>
    </nav>

    <div class="sidebar-bottom">
        <a href="logout.php" class="logout-link">🚪 Logout</a>
    </div>

</aside>


    <!-- KONTEN UTAMA -->
    <main class="admin-content">

        <header class="customer-header">
    <div>
        <span class="customer-eyebrow">MANAJEMEN TOKO SEMBAKOKITA</span>
        <h1>Manajemen Pelanggan 👥</h1>
        <p>Lihat informasi akun dan data pelanggan yang terdaftar di SembakoKita.</p>
    </div>
    <div class="customer-header-icon">👥</div>
</header>

        <!-- STATISTIK -->
        <section class="customer-stats">

            <div class="customer-stat">
                <p>Total Semua Akun</p>
                <strong><?= (int)$statistik["total"] ?></strong>
            </div>

            <div class="customer-stat">
                <p>Total Pelanggan</p>
                <strong><?= (int)$statistik["pelanggan"] ?></strong>
            </div>

            <div class="customer-stat">
                <p>Total Admin</p>
                <strong><?= (int)$statistik["admin"] ?></strong>
            </div>

        </section>

        <!-- PENCARIAN -->
        <section class="admin-panel">

            <h2>🔎 Cari dan Filter Pelanggan</h2>

            <p>
                Cari berdasarkan nama, email, atau nomor HP.
            </p>

            <form method="GET" class="customer-filter">

                <input
                    type="text"
                    name="cari"
                    placeholder="Masukkan nama, email, atau nomor HP"
                    value="<?= e($cari) ?>"
                >

                <select name="role">
                    <option value="customer"
                        <?= $role === "customer" ? "selected" : "" ?>>
                        Pelanggan
                    </option>

                    <option value="admin"
                        <?= $role === "admin" ? "selected" : "" ?>>
                        Admin
                    </option>

                    <option value="semua"
                        <?= $role === "semua" ? "selected" : "" ?>>
                        Semua Akun
                    </option>
                </select>

                <button type="submit">Cari</button>

                <a href="pelanggan.php" class="button gray">
                    Reset
                </a>

            </form>

        </section>

        <!-- DAFTAR PELANGGAN -->
        <section class="admin-panel">

            <h2>👥 Daftar Akun</h2>

            <p>
                Informasi akun pelanggan dan admin yang terdaftar.
            </p>

            <div class="customer-table-wrap">

                <table class="customer-table">

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Nama dan Email</th>
                            <th>No. HP</th>
                            <th>Alamat</th>
                            <th>Role</th>
                            <th>Tanggal Daftar</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($resultPelanggan) > 0): ?>

                        <?php $no = 1; ?>

                        <?php while ($row = mysqli_fetch_assoc($resultPelanggan)): ?>

                            <?php
                            $bagianAlamat = array_filter([
                                $row["address"],
                                $row["city"],
                                $row["province"],
                                $row["postal_code"]
                            ], function ($item) {
                                return trim((string)$item) !== "";
                            });

                            $alamatLengkap = $bagianAlamat
                                ? implode(", ", $bagianAlamat)
                                : "-";

                            $isAdmin = ($row["role"] === "admin");
                            ?>

                            <tr>

                                <td><?= $no++ ?></td>

                                <td>
                                    <div class="customer-name">
                                        <?= e($row["name"]) ?>
                                    </div>

                                    <div class="customer-email">
                                        <?= e($row["email"]) ?>
                                    </div>
                                </td>

                                <td class="customer-phone">
                                    <?= e($row["phone"] ?: "-") ?>
                                </td>

                                <td class="customer-address">
                                    <?= e($alamatLengkap) ?>
                                </td>

                                <td>
                                    <span class="customer-role <?= $isAdmin ? "admin-role" : "" ?>">
                                        <?= e(ucfirst($row["role"] ?? "customer")) ?>
                                    </span>
                                </td>

                                <td class="customer-date">
                                    <?= e($row["created_at"]) ?>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="customer-empty">
                                Tidak ada akun yang ditemukan.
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
