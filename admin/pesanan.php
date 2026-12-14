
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

    <title>Kelola Pesanan - Sembako-Kita</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f7f7;
            color: #263b3b;
        }

        header {
            background: #359fa0;
            color: white;
            padding: 20px 5%;
        }

        header a {
            color: white;
            text-decoration: none;
        }

        main {
            max-width: 1500px;
            margin: 30px auto;
            padding: 0 20px;
        }

        h1 {
            margin-top: 0;
        }

        .muted {
            color: #718181;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
            margin: 25px 0;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 3px 12px #00000008;
        }

        .stat-card p {
            margin: 0 0 10px;
            color: #718181;
        }

        .stat-card strong {
            font-size: 26px;
        }

        .card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 12px #00000008;
            margin-bottom: 20px;
        }

        .search-form {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        input[type="text"] {
            padding: 11px 12px;
            border: 1px solid #d5dddd;
            border-radius: 7px;
            flex: 1;
            min-width: 180px;
        }

        button, .btn {
            display: inline-block;
            border: none;
            padding: 10px 13px;
            border-radius: 7px;
            background: #359fa0;
            color: white;
            text-decoration: none;
            cursor: pointer;
            font-size: 13px;
        }

        .btn-detail {
            background: #287c7d;
            white-space: nowrap;
        }

        .btn-secondary {
            background: #718181;
        }

        .alert {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
            background: #e1f5e8;
            color: #24653b;
        }

        .alert-error {
            background: #fde8e7;
            color: #9b2929;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 1250px;
            border-collapse: collapse;
        }

        th, td {
            text-align: left;
            padding: 13px 10px;
            border-bottom: 1px solid #edf0f0;
            vertical-align: top;
        }

        th {
            background: #f8fbfb;
            white-space: nowrap;
        }

        select {
            width: 145px;
            padding: 8px;
            margin-bottom: 7px;
            border: 1px solid #d5dddd;
            border-radius: 6px;
            background: white;
        }

        .status-form {
            margin: 0 0 10px;
        }

        .status-form button {
            display: block;
        }

        .empty {
            text-align: center;
            padding: 25px;
            color: #718181;
        }

        .payment-paid {
            color: #21834a;
            font-weight: bold;
        }

        .payment-pending {
            color: #b7791f;
            font-weight: bold;
        }

        .payment-method {
            white-space: nowrap;
        }

        @media (max-width: 800px) {
            .stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            main {
                padding: 0 12px;
            }

            .card {
                padding: 15px;
            }
        }

        @media (max-width: 420px) {
            .stats {
                grid-template-columns: 1fr 1fr;
                gap: 8px;
            }

            .stat-card {
                padding: 13px;
            }

            .stat-card strong {
                font-size: 21px;
            }
        }
    </style>
</head>

<body>

<header>
    <strong>Admin Sembako-Kita</strong>

    <span style="float: right;">
        <a href="dashboard.php">Kembali ke Dashboard</a>
    </span>
</header>

<main>
    <h1>Kelola Pesanan</h1>
    <p class="muted">
        Lihat rincian transaksi dan kelola status pesanan pelanggan.
    </p>

    <?php if ($pesan !== ""): ?>
        <div class="alert"><?= e($pesan) ?></div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat-card">
            <p>Total Pesanan</p>
            <strong><?= (int)$statistik["total"] ?></strong>
        </div>

        <div class="stat-card">
            <p>Menunggu</p>
            <strong><?= (int)$statistik["pending"] ?></strong>
        </div>

        <div class="stat-card">
            <p>Diproses</p>
            <strong><?= (int)$statistik["diproses"] ?></strong>
        </div>

        <div class="stat-card">
            <p>Selesai</p>
            <strong><?= (int)$statistik["selesai"] ?></strong>
        </div>
    </section>

    <section class="card">
        <h2>Cari Pesanan</h2>

        <form method="GET" class="search-form">
            <input
                type="text"
                name="cari"
                placeholder="Masukkan nomor invoice atau ID pesanan"
                value="<?= e($cari) ?>"
            >

            <button type="submit">Cari</button>

            <a href="pesanan.php" class="btn btn-secondary">Reset</a>
        </form>
    </section>

    <section class="card">
        <h2>Daftar Pesanan</h2>

        <div class="table-wrap">
            <table>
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

                            <td class="payment-method">
                                <?= e($namaMetode) ?>
                            </td>

                            <td><?= e($row["created_at"]) ?></td>

                            <td>
                                
<td>
    <?php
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

            <button type="submit">Simpan</button>
        </form>
    <?php else: ?>
        <?= e(ucfirst(str_replace("_", " ", $statusSekarang))) ?>
    <?php endif; ?>
</td>


                            <td>
                                <span class="<?= $sudahBayar ? "payment-paid" : "payment-pending" ?>">
                                    <?= $sudahBayar ? "Sudah Bayar" : "Belum Bayar" ?>
                                </span>
                            </td>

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
                        <td colspan="11" class="empty">
                            Belum ada pesanan atau pesanan tidak ditemukan.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <a href="dashboard.php" class="btn btn-secondary">
        ← Kembali ke Dashboard
    </a>
</main>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
?>
