
<?php
session_start();
require_once __DIR__ . '/koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Pastikan keranjang tidak kosong.
if (empty($_SESSION['keranjang'])) {
    header("Location: keranjang.php");
    exit;
}

function e($teks) {
    return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ',', '.');
}

$items = [];
$total = 0;
$error = $_SESSION['checkout_pesan'] ?? '';
unset($_SESSION['checkout_pesan']);

// Ambil data produk terbaru dari database.
foreach ($_SESSION['keranjang'] as $item) {
    $id = (int)($item['id'] ?? 0);
    $jumlah = (int)($item['jumlah'] ?? 0);

    if ($id <= 0 || $jumlah <= 0) {
        continue;
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, name, price, discount_price, stock
         FROM products
         WHERE id = ? AND status = 'active'
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    $hasil = mysqli_stmt_get_result($stmt);
    $produk = mysqli_fetch_assoc($hasil);

    mysqli_stmt_close($stmt);

    if (!$produk || $jumlah > (int)$produk['stock']) {
        continue;
    }

    $hargaNormal = (float)$produk['price'];
    $hargaDiskon = $produk['discount_price'];

    $harga = (
        $hargaDiskon !== null &&
        (float)$hargaDiskon > 0 &&
        (float)$hargaDiskon < $hargaNormal
    ) ? (float)$hargaDiskon : $hargaNormal;

    $produk['harga_checkout'] = $harga;
    $produk['jumlah'] = $jumlah;
    $produk['subtotal'] = $harga * $jumlah;

    $items[] = $produk;
    $total += $produk['subtotal'];
}

if (empty($items)) {
    header("Location: keranjang.php");
    exit;
}

// Sesuai dengan proses-checkout.php.
$ongkir = 0;
$grandTotal = $total + $ongkir;

// Ambil data pelanggan untuk nilai awal formulir.
$userId = (int)$_SESSION['user_id'];

$stmtUser = mysqli_prepare(
    $conn,
    "SELECT name, phone, address
     FROM users
     WHERE id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmtUser, "i", $userId);
mysqli_stmt_execute($stmtUser);

$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtUser));

mysqli_stmt_close($stmtUser);

$user = $user ?: [
    'name' => '',
    'phone' => '',
    'address' => ''
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - Sembako-Kita</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f7faf9;
            color: #333;
        }

        nav {
            background: #359FA0;
            padding: 16px 7%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
        }

        nav a {
            color: white;
            text-decoration: none;
            margin-right: 14px;
            font-weight: bold;
        }

        nav a:hover {
            opacity: .8;
        }

        .container {
            max-width: 1050px;
            margin: 35px auto;
            padding: 0 20px;
        }

        h1, h2 {
            color: #187D79;
            margin-top: 0;
        }

        .checkout-grid {
            display: grid;
            grid-template-columns: 1.3fr 1fr;
            gap: 25px;
            align-items: start;
        }

        .card {
            background: white;
            padding: 25px;
            margin-bottom: 22px;
            border-radius: 12px;
            box-shadow: 0 2px 10px #0000000d;
        }

        label {
            display: block;
            margin: 16px 0 7px;
            font-weight: bold;
        }

        input, textarea, select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 7px;
            font: inherit;
        }

        textarea {
            min-height: 100px;
            resize: vertical;
        }

        .product-row, .summary-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            margin: 15px 0;
            line-height: 1.5;
        }

        .product-row {
            border-bottom: 1px solid #eee;
            padding-bottom: 12px;
        }

        .summary-total {
            border-top: 1px solid #ddd;
            padding-top: 15px;
            font-size: 19px;
            font-weight: bold;
            color: #187D79;
        }

        .button {
            display: inline-block;
            padding: 12px 18px;
            border: none;
            border-radius: 7px;
            background: #359FA0;
            color: white;
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
            font-size: 15px;
        }

        .button:hover {
            background: #187D79;
        }

        .secondary {
            background: #777;
        }

        .actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        .actions button {
            flex: 1;
        }

        .error {
            background: #ffe5e5;
            color: #a40000;
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        footer {
            text-align: center;
            padding: 25px;
            color: #666;
        }

        @media (max-width: 750px) {
            .checkout-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<nav>
    <div>
        <a href="index.php">Sembako-Kita</a>
        <a href="index.php">Beranda</a>
        <a href="produk.php">Produk</a>
        <a href="keranjang.php">Keranjang</a>
    </div>

    <div>
        Halo, <?= e($_SESSION['user_name'] ?? 'Pelanggan') ?>
        <a href="logout.php">Keluar</a>
    </div>
</nav>

<main class="container">

    <h1>Checkout Pesanan</h1>

    <?php if ($error !== ''): ?>
        <div class="error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form action="proses-checkout.php" method="POST">

        <div class="checkout-grid">

            <div>
                <section class="card">
                    <h2>Data Pengiriman</h2>

                    <label for="nama">Nama Penerima</label>
                    <input
                        type="text"
                        id="nama"
                        name="nama"
                        maxlength="100"
                        value="<?= e($_POST['nama'] ?? $user['name']) ?>"
                        required
                    >

                    <label for="telepon">Nomor Telepon</label>
                    <input
                        type="tel"
                        id="telepon"
                        name="telepon"
                        maxlength="20"
                        placeholder="Masukkan nomor telepon"
                        value="<?= e($_POST['telepon'] ?? $user['phone']) ?>"
                        required
                    >

                    <label for="alamat">Alamat Lengkap</label>
                    <textarea
                        id="alamat"
                        name="alamat"
                        placeholder="Nama jalan, nomor rumah, RT/RW, kelurahan, kecamatan, dan kota"
                        required
                    ><?= e($_POST['alamat'] ?? $user['address']) ?></textarea>

                    <label for="metode">Metode Pembayaran</label>
                    <select id="metode" name="metode_pembayaran" required>
                        <option value="">-- Pilih Pembayaran --</option>
                        <option value="COD">Bayar di Tempat (COD)</option>
                        <option value="Transfer Bank">Transfer Bank</option>
                    </select>
                </section>
            </div>

            <div>
                <section class="card">
                    <h2>Ringkasan Pesanan</h2>

                    <?php foreach ($items as $produk): ?>
                        <div class="product-row">
                            <div>
                                <strong><?= e($produk['name']) ?></strong>
                                <br>
                                <small>
                                    <?= (int)$produk['jumlah'] ?>
                                    x <?= rupiah($produk['harga_checkout']) ?>
                                </small>
                            </div>

                            <strong>
                                <?= rupiah($produk['subtotal']) ?>
                            </strong>
                        </div>
                    <?php endforeach; ?>

                    <div class="summary-row">
                        <span>Subtotal</span>
                        <span><?= rupiah($total) ?></span>
                    </div>

                    <div class="summary-row">
                        <span>Ongkos Kirim</span>
                        <span><?= rupiah($ongkir) ?></span>
                    </div>

                    <div class="summary-row summary-total">
                        <span>Total</span>
                        <span><?= rupiah($grandTotal) ?></span>
                    </div>

                    <div class="actions">
                        <a href="keranjang.php" class="button secondary">
                            Kembali
                        </a>

                        <button type="submit" class="button">
                            Buat Pesanan
                        </button>
                    </div>
                </section>
            </div>

        </div>
    </form>
</main>

<footer>
    © 2026 Sembako-Kita. Semua hak dilindungi.
</footer>

</body>
</html>
