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

    <title>Data Pelanggan | Sembako-Kita</title>

    <link rel="stylesheet" href="admin.css">

    <style>
        /* STATISTIK */
        .customer-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 24px;
        }

        .customer-stat {
            background: white;
            padding: 22px;
            border-radius: 14px;
            box-shadow: 0 4px 18px rgba(0,0,0,.04);
            border-left: 4px solid #359FA0;
        }

        .customer-stat p {
            margin: 0 0 10px;
            color: #71817F;
            font-weight: 700;
        }

        .customer-stat strong {
            font-size: 27px;
            color: #263B3B;
        }

        .customer-stat:nth-child(2) {
            border-left-color: #36A66A;
        }

        .customer-stat:nth-child(3) {
            border-left-color: #FF8C52;
        }

        /* PENCARIAN DAN FILTER */
        .customer-filter {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .customer-filter input {
            flex: 1;
            min-width: 220px;
        }

        .customer-filter select {
            min-width: 150px;
        }

        /* TABEL PELANGGAN */
        .customer-table-wrap {
            width: 100%;
            overflow-x: auto;
            border-radius: 10px;
        }

        .customer-table {
            width: 100%;
            min-width: 1050px;
            border-collapse: collapse;
        }

        .customer-table th,
        .customer-table td {
            padding: 14px 12px;
            text-align: left;
            vertical-align: middle;
            border-bottom: 1px solid #EDF0F0;
            font-size: 13px;
        }

        .customer-table th {
            background: #F4FAF9;
            color: #365F59;
            font-weight: 800;
            white-space: nowrap;
        }

        .customer-table tbody tr:hover {
            background: #F9FCFB;
        }

        .customer-table td:first-child {
            width: 55px;
            text-align: center;
        }

        .customer-name {
            font-weight: 800;
            color: #263B3B;
            margin-bottom: 5px;
        }

        .customer-email {
            color: #71817F;
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        .customer-phone {
            white-space: nowrap;
        }

        .customer-address {
            min-width: 220px;
            max-width: 280px;
            white-space: normal;
            line-height: 1.6;
            color: #536663;
        }

        .customer-date {
            white-space: nowrap;
        }

        /* BADGE ROLE */
        .customer-role {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            background: #E5F3F2;
            color: #187D79;
            font-size: 12px;
            font-weight: 800;
        }

        .customer-role.admin-role {
            background: #FFF0D8;
            color: #A56B17;
        }

        .customer-empty {
            text-align: center !important;
            padding: 30px !important;
            color: #71817F;
        }

        /* RESPONSIVE */
        @media (max-width: 900px) {
            .customer-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 520px) {
            .customer-stats {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .customer-stat {
                padding: 15px;
            }

            .customer-stat strong {
                font-size: 22px;
            }

            .customer-filter {
                align-items: stretch;
            }

            .customer-filter input,
            .customer-filter select {
                width: 100%;
                min-width: 100%;
            }
            /* HAPUS BACKGROUND FOTO TOKO */
        }
        html,
body,
.admin-layout,
.admin-content {
    background-color: #F3F8F5 !important;
    background-image: none !important;
}
/* SIDEBAR - SAMAKAN DENGAN DASHBOARD */
.admin-layout > .sidebar {
    width: 255px !important;
    min-width: 255px !important;
    flex: 0 0 255px !important;
    min-height: 100vh !important;
    background: linear-gradient(160deg, #174E43, #103B34) !important;
    color: #FFFFFF !important;
    padding: 28px 17px !important;
    display: flex !important;
    flex-direction: column !important;
}

.sidebar-brand {
    padding: 8px 10px 16px !important;
    margin-bottom: 18px !important;
    border-bottom: 1px solid rgba(255,255,255,.13) !important;
}

.sidebar-brand h2 {
    color: #FFFFFF !important;
    font-size: 20px !important;
    font-weight: 900 !important;
}

.sidebar-brand p {
    color: #B8DCCE !important;
    font-size: 10px !important;
    font-weight: 800 !important;
}

.sidebar-menu {
    display: flex !important;
    flex-direction: column !important;
    gap: 6px !important;
}

.sidebar-menu a {
    padding: 13px 14px !important;
    border-radius: 11px !important;
    color: #D5E9E1 !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    background: transparent !important;
    text-decoration: none !important;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,.09) !important;
    color: #FFFFFF !important;
}

.sidebar-menu a.active {
    background: #286F5D !important;
    color: #FFFFFF !important;
    box-shadow: inset 3px 0 #B9E6C9 !important;
}

.sidebar-bottom {
    margin-top: auto !important;
    padding: 25px 14px 0 !important;
}

.sidebar-bottom a {
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    padding: 16px !important;
    border-radius: 15px !important;
    color: #FFE0D5 !important;
    background: rgba(255,255,255,.13) !important;
    border: 1px solid rgba(255,255,255,.18) !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
}
/* =====================================
   WARNA FONT AREA KONTEN DATA PELANGGAN
===================================== */

/* Warna dasar seluruh konten */
.admin-content {
    color: #263D3A !important;
}

/* Judul utama */
.admin-content h1 {
    color: #174E43 !important;
    font-weight: 900 !important;
}

/* Semua judul panel */
.admin-content h2 {
    color: #174E43 !important;
    font-weight: 800 !important;
}

/* Keterangan dan paragraf */
.admin-content p {
    color: #667A73 !important;
}

/* Kartu statistik */
.customer-stat p {
    color: #71817F !important;
}

.customer-stat strong {
    color: #174E43 !important;
}

/* Tabel pelanggan */
.customer-table th {
    color: #365F59 !important;
}

.customer-table td {
    color: #405D55 !important;
}

/* Nama pelanggan */
.customer-name {
    color: #174E43 !important;
}

/* Email pelanggan */
.customer-email {
    color: #71817F !important;
}

/* Nomor HP dan alamat */
.customer-phone,
.customer-address,
.customer-date {
    color: #405D55 !important;
}

/* Kolom pencarian dan pilihan */
.customer-filter input,
.customer-filter select {
    color: #263D3A !important;
}

/* Placeholder pencarian */
.customer-filter input::placeholder {
    color: #899792 !important;
}

/* Teks tombol */
.customer-filter button,
.customer-filter a {
    font-weight: 800 !important;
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

            <a href="dashboard.php">
                <span class="menu-icon">▦</span>
                Dashboard
            </a>

            <a href="produk.php">
    <span class="menu-icon">📦</span>
    Kelola Produk
</a>

<a href="riwayat-stok.php">
    <span class="menu-icon">📋</span>
    Riwayat Stok
</a>

<a href="kategori.php">
                <span class="menu-icon">🧾</span>
                Kelola Kategori
            </a>

            <a href="pesanan.php">
                <span class="menu-icon">🛒</span>
                Kelola Pesanan
            </a>

            <a href="pelanggan.php" class="active">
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

    <!-- KONTEN UTAMA -->
    <main class="admin-content">

        <h1>Manajemen Pelanggan</h1>

        <p>
            Lihat informasi akun dan data pelanggan yang terdaftar
            di Sembako-Kita.
        </p>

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