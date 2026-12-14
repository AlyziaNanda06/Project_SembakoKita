
<?php
session_start();
require_once "../koneksi.php";

// Cek login admin
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

// Token CSRF
if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

// Ambil pilihan ENUM status pesanan
function ambilPilihanEnum($conn) {
    $result = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'status'");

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

$statusPilihan = ambilPilihanEnum($conn);

$pesan = "";
$error = "";


// Proses perubahan status pesanan
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (
        !hash_equals($_SESSION["admin_csrf_token"], $token)
    ) {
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
                // Ambil dan kunci status pesanan saat ini
                $stmtCek = mysqli_prepare(
                    $conn,
                    "SELECT status, payment_status
                     FROM orders
                     WHERE id = ?
                     FOR UPDATE"
                );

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

                // Tentukan status berikutnya yang diperbolehkan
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

                // Pesanan hanya boleh diproses setelah pembayaran dikonfirmasi
                if (
                    $statusLama === "pending" &&
                    $statusBayar !== "sudah_bayar"
                ) {
                    throw new Exception(
                        "Pesanan belum dapat diproses karena pembayaran belum dikonfirmasi."
                    );
                }

                $stmtUpdate = mysqli_prepare(
                    $conn,
                    "UPDATE orders SET status = ? WHERE id = ?"
                );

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
                    throw new Exception(
                        "Gagal memperbarui status pesanan."
                    );
                }

                mysqli_stmt_close($stmtUpdate);

                mysqli_commit($conn);

                $pesan = "Status pesanan berhasil diperbarui.";

            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $error = $e->getMessage();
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
        o.total_price,
        o.shipping_cost,
        o.grand_total,
        o.status,
        o.payment_status,
        o.created_at,
        p.method AS payment_method,
        p.status AS payment_record_status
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

if ($cari !== "") {
    $kataCari = "%" . $cari . "%";
    mysqli_stmt_bind_param($stmt, "ss", $kataCari, $kataCari);
}

mysqli_stmt_execute($stmt);
$resultPesanan = mysqli_stmt_get_result($stmt);
?>


<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pesanan | Sembako-Kita</title>

    <link rel="stylesheet" href="admin.css">

<style>
.order-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 24px;
}

.order-stat {
    background: white;
    padding: 22px;
    border-radius: 14px;
    box-shadow: 0 4px 18px rgba(0,0,0,.04);
    border-left: 4px solid #359FA0;
}

.order-stat p {
    margin: 0 0 10px;
    color: #71817F;
    font-weight: 700;
}

.order-stat strong {
    font-size: 27px;
    color: #263B3B;
}

.order-stat:nth-child(2) {
    border-left-color: #FF8C52;
}

.order-stat:nth-child(3) {
    border-left-color: #359FA0;
}

.order-stat:nth-child(4) {
    border-left-color: #36A66A;
}

/* PENCARIAN */
.order-search {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.order-search input {
    flex: 1;
    min-width: 200px;
}

/* TABEL PESANAN */
.table-wrap {
    width: 100%;
    overflow-x: auto;
    overflow-y: hidden;
    border-radius: 10px;
}

.order-table {
    width: 100%;
    min-width: 1250px;
    border-collapse: collapse;
    table-layout: auto;
}

.order-table th,
.order-table td {
    padding: 12px 10px;
    font-size: 13px;
    vertical-align: middle;
    white-space: nowrap;
}

.order-table td:nth-child(2) {
    min-width: 190px;
    font-weight: 700;
}

.order-table td:nth-child(8) {
    min-width: 155px;
}

/* KOLOM STATUS PESANAN */
.order-table th:nth-child(9),
.order-table td:nth-child(9) {
    min-width: 205px;
}

.status-form {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 7px;
    margin: 0;
    width: max-content;
}

.status-form select {
    width: 115px;
    min-width: 115px;
    max-width: 115px;
    margin: 0;
    padding: 9px 7px;
    font-size: 12px;
    white-space: nowrap;
}

.status-form button {
    width: auto;
    min-width: 62px;
    padding: 9px 9px;
    font-size: 12px;
    white-space: nowrap;
}

/* KOLOM PEMBAYARAN DAN AKSI */
.order-table th:nth-child(10),
.order-table td:nth-child(10) {
    min-width: 135px;
}

.order-table th:nth-child(11),
.order-table td:nth-child(11) {
    min-width: 90px;
}

/* BADGE STATUS */
.order-status,
.payment-paid,
.payment-pending {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 800;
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

/* TOMBOL DETAIL */
.btn-detail {
    background: #287C7D;
    white-space: nowrap;
}

.empty {
    text-align: center;
    padding: 25px !important;
    color: #71817F;
}

/* LOGOUT SIDEBAR */
.sidebar-bottom form {
    margin: 0;
}

.sidebar-bottom button {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    color: #FFD0C5;
    background: transparent;
    border: none;
    border-top: 1px solid rgba(255,255,255,.2);
    border-radius: 0;
    font: inherit;
    font-weight: 800;
    text-align: left;
    cursor: pointer;
}

.sidebar-bottom button:hover {
    background: rgba(255,255,255,.1);
}

.sidebar-bottom .menu-icon {
    width: 24px;
    text-align: center;
}

/* RESPONSIVE */
@media (max-width: 900px) {
    .order-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 520px) {
    .order-stats {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .order-stat {
        padding: 15px;
    }

    .order-stat strong {
        font-size: 22px;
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

            <a href="dashboard.php">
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

            <a href="pesanan.php" class="active">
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
            <form action="logout.php" method="POST">
                <input type="hidden" name="csrf_token"
                       value="<?= e($_SESSION["admin_csrf_token"]) ?>">
                <button type="submit">
                    <span class="menu-icon">↪</span>
                    Logout
                </button>
            </form>
        </div>

    </aside>

    <!-- KONTEN UTAMA -->
    <main class="admin-content">

        <h1>Manajemen Pesanan</h1>
        <p>Lihat rincian transaksi dan kelola status pesanan pelanggan.</p>

        <!-- PESAN BERHASIL / ERROR -->
        <?php if ($pesan !== ""): ?>
            <div class="admin-panel notice success">
                <?= e($pesan) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            <div class="admin-panel notice failure">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <!-- STATISTIK PESANAN -->
        <section class="order-stats">

            <div class="order-stat">
                <p>Total Pesanan</p>
                <strong><?= (int)$statistik["total"] ?></strong>
            </div>

            <div class="order-stat">
                <p>Menunggu</p>
                <strong><?= (int)$statistik["pending"] ?></strong>
            </div>

            <div class="order-stat">
                <p>Diproses</p>
                <strong><?= (int)$statistik["diproses"] ?></strong>
            </div>

            <div class="order-stat">
                <p>Selesai</p>
                <strong><?= (int)$statistik["selesai"] ?></strong>
            </div>

        </section>

        <!-- PENCARIAN -->
        <section class="admin-panel">

            <h2>🔎 Cari Pesanan</h2>
            <p>Cari berdasarkan nomor invoice atau ID pesanan.</p>

            <form method="GET" class="order-search">

                <input
                    type="text"
                    name="cari"
                    placeholder="Masukkan nomor invoice atau ID pesanan"
                    value="<?= e($cari) ?>"
                >

                <button type="submit">Cari</button>

                <a href="pesanan.php" class="button gray">
                    Reset
                </a>

            </form>

        </section>

        <!-- DAFTAR PESANAN -->
        <section class="admin-panel">

            <h2>🛒 Daftar Pesanan</h2>
            <p>Seluruh transaksi pesanan pelanggan yang tersimpan di database.</p>

            <div class="table-wrap">

                <table class="order-table">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Invoice</th>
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

                    <?php if (mysqli_num_rows($resultPesanan) > 0): ?>

                        <?php while ($row = mysqli_fetch_assoc($resultPesanan)): ?>

                            <?php
                            $metode = $row["payment_method"] ?? "";

                            if ($metode === "cod") {
                                $namaMetode = "COD";
                            } elseif (strpos($metode, "bank_") === 0) {
                                $namaMetode = "Transfer " . strtoupper(substr($metode, 5));
                            } else {
                                $namaMetode = $metode !== "" ? $metode : "Belum dipilih";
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

                                <td><?= (int)$row["id"] ?></td>

                                <td>
                                    <?= e($row["invoice_number"] ?: "ORD-" . $row["id"]) ?>
                                </td>

                                <td>
                                    <?= $row["user_id"] !== null
                                        ? (int)$row["user_id"]
                                        : "-" ?>
                                </td>

                                <td><?= rupiah($row["total_price"]) ?></td>

                                <td><?= rupiah($row["shipping_cost"]) ?></td>

                                <td>
                                    <strong><?= rupiah($row["grand_total"]) ?></strong>
                                </td>

                                <td>
                                    <?= e($namaMetode) ?>
                                </td>

                                <td><?= e($row["created_at"]) ?></td>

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

                                            <button type="submit">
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
                                        class="button btn-detail"
                                        href="detail-pesanan.php?id=<?= (int)$row["id"] ?>"
                                    >
                                        Detail
                                    </a>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="11" class="empty">
                                Belum ada pesanan atau pesanan tidak ditemukan.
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
