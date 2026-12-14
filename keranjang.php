
<?php
session_start();
require_once __DIR__ . '/koneksi.php';

// Membuat token keamanan
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($teks) {
    return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

// Pastikan keranjang tersedia
if (!isset($_SESSION['keranjang']) || !is_array($_SESSION['keranjang'])) {
    $_SESSION['keranjang'] = [];
}

// Proses tambah, ubah, dan hapus produk
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validasi CSRF
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit('Permintaan tidak valid. Silakan muat ulang halaman.');
    }

    $aksi = $_POST['aksi'] ?? '';
    $id = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);

    if (!$id || $id < 1) {
        $_SESSION['pesan_keranjang'] = 'Produk tidak valid.';
        header('Location: keranjang.php');
        exit;
    }

    // Hapus produk
    if ($aksi === 'hapus') {
        unset($_SESSION['keranjang'][$id]);

        $_SESSION['pesan_keranjang'] =
            'Produk berhasil dihapus dari keranjang.';

        header('Location: keranjang.php');
        exit;
    }

    // Pastikan aksi valid
    if (!in_array($aksi, ['tambah', 'ubah'], true)) {
        $_SESSION['pesan_keranjang'] = 'Aksi tidak valid.';
        header('Location: keranjang.php');
        exit;
    }

    $jumlah = filter_input(INPUT_POST, 'jumlah', FILTER_VALIDATE_INT);

    if ($jumlah === false || $jumlah === null || $jumlah < 1) {
        $_SESSION['pesan_keranjang'] =
            'Jumlah minimal pembelian adalah 1.';

        header('Location: keranjang.php');
        exit;
    }

    // Ambil data produk terbaru
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, name, stock, price, discount_price
         FROM products
         WHERE id = ? AND status = 'active'
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);

    $hasil = mysqli_stmt_get_result($stmt);
    $produk = mysqli_fetch_assoc($hasil);

    mysqli_stmt_close($stmt);

    if (!$produk) {
        unset($_SESSION['keranjang'][$id]);

        $_SESSION['pesan_keranjang'] =
            'Produk tidak ditemukan atau sudah tidak tersedia.';

        header('Location: keranjang.php');
        exit;
    }

    $stok = (int)$produk['stock'];

    if ($aksi === 'tambah') {
        $jumlahLama = (int)(
            $_SESSION['keranjang'][$id]['jumlah'] ?? 0
        );

        $jumlahBaru = $jumlahLama + $jumlah;
    } else {
        $jumlahBaru = $jumlah;
    }

    if ($stok < 1 || $jumlahBaru > $stok) {
        $_SESSION['pesan_keranjang'] =
            'Jumlah melebihi stok yang tersedia: ' . $stok . '.';

        header('Location: keranjang.php');
        exit;
    }

    // Simpan ke session
    $_SESSION['keranjang'][$id] = [
        'id' => $id,
        'jumlah' => $jumlahBaru
    ];

    if ($aksi === 'tambah') {
        $_SESSION['pesan_keranjang'] =
            $produk['name'] . ' berhasil ditambahkan ke keranjang.';
    } else {
        $_SESSION['pesan_keranjang'] =
            'Jumlah produk berhasil diperbarui.';
    }

    header('Location: keranjang.php');
    exit;
}

// Ambil notifikasi
$pesan = $_SESSION['pesan_keranjang'] ?? '';
unset($_SESSION['pesan_keranjang']);

// Ambil isi keranjang dari database
$produkKeranjang = [];
$total = 0;

foreach ($_SESSION['keranjang'] as $key => $item) {

    $id = is_array($item)
        ? (int)($item['id'] ?? $key)
        : (int)$key;

    $jumlah = is_array($item)
        ? (int)($item['jumlah'] ?? $item['qty'] ?? 1)
        : (int)$item;

    if ($id < 1 || $jumlah < 1) {
        unset($_SESSION['keranjang'][$key]);
        continue;
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            id,
            name,
            price,
            discount_price,
            stock,
            CASE
                WHEN discount_price IS NOT NULL
                AND discount_price > 0
                AND discount_price < price
                THEN discount_price
                ELSE price
            END AS current_price
         FROM products
         WHERE id = ? AND status = 'active'
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);

    $hasil = mysqli_stmt_get_result($stmt);
    $dataProduk = mysqli_fetch_assoc($hasil);

    mysqli_stmt_close($stmt);

    if (!$dataProduk) {
        unset($_SESSION['keranjang'][$key]);
        continue;
    }

    $stok = (int)$dataProduk['stock'];

    if ($stok < 1) {
        unset($_SESSION['keranjang'][$key]);
        continue;
    }

    // Sesuaikan jumlah apabila stok berubah
    if ($jumlah > $stok) {
        $jumlah = $stok;

        $_SESSION['keranjang'][$id] = [
            'id' => $id,
            'jumlah' => $jumlah
        ];
    }

    $dataProduk['jumlah'] = $jumlah;
    $dataProduk['subtotal'] =
        (float)$dataProduk['current_price'] * $jumlah;

    $produkKeranjang[] = $dataProduk;
    $total += $dataProduk['subtotal'];
}

// Periksa apakah semua produk bisa di-checkout
$bisaCheckout = !empty($produkKeranjang);

foreach ($produkKeranjang as $produk) {
    if (
        (int)$produk['stock'] < 1 ||
        (int)$produk['jumlah'] > (int)$produk['stock']
    ) {
        $bisaCheckout = false;
        break;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Keranjang - Sembako-Kita</title>

    <link rel="stylesheet" href="css/style.css">

    <style>
        .cart-container {
            max-width: 1050px;
            margin: 35px auto;
            padding: 20px;
        }

        .cart-container h1 {
            color: #187D79;
            margin-bottom: 25px;
        }

        .cart-card {
            background: #fff;
            padding: 22px;
            margin-bottom: 20px;
            border-radius: 12px;
            box-shadow: 0 3px 14px #00000008;
        }

        .cart-table-wrapper {
            overflow-x: auto;
        }

        .cart-table-wrapper table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        .cart-table-wrapper th,
        .cart-table-wrapper td {
            padding: 14px 12px;
            border-bottom: 1px solid #eee;
            text-align: left;
            vertical-align: middle;
        }

        .cart-table-wrapper th {
            background: #eaf7f5;
            color: #187D79;
        }

        .cart-quantity-input {
            width: 75px;
            padding: 9px;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-size: 15px;
        }

        .cart-action-form {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin: 3px;
        }

        .cart-button {
            padding: 9px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 13px;
            font-weight: bold;
        }

        .cart-update {
            background: #359FA0;
            color: white;
        }

        .cart-delete {
            background: #FF8C52;
            color: white;
        }

        .cart-button:hover {
            opacity: .85;
        }

        .cart-message {
            padding: 13px;
            margin-bottom: 18px;
            background: #e6f5f4;
            color: #187D79;
            border-radius: 8px;
        }

        .cart-total {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin-top: 20px;
            padding-top: 18px;
            border-top: 1px solid #eee;
            color: #187D79;
            font-size: 21px;
            font-weight: bold;
        }

        .cart-actions-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 22px;
        }

        .cart-link {
            display: inline-block;
            padding: 11px 16px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
        }

        .cart-back {
            background: #eee;
            color: #444;
        }

        .cart-checkout {
            background: #359FA0;
            color: white;
        }

        .cart-checkout:hover {
            background: #187D79;
        }

        .cart-empty {
            text-align: center;
            padding: 45px 15px;
        }

        .cart-empty p {
            color: #666;
        }

        .cart-empty a {
            display: inline-block;
            margin-top: 15px;
        }

        @media (max-width: 600px) {
            .cart-container {
                padding: 12px;
            }

            .cart-total {
                font-size: 18px;
            }

            .cart-actions-footer {
                flex-direction: column;
                align-items: stretch;
            }

            .cart-actions-footer a {
                text-align: center;
            }
        }
    </style>
</head>

<body>

<header class="navbar">
    <a href="index.php" class="logo">
        <span class="logo-icon">S</span>
        Sembako<span>-Kita</span>
    </a>

    <nav class="nav-menu">
        <a href="index.php">Beranda</a>
        <a href="produk.php">Produk</a>
        <a href="keranjang.php">Keranjang</a>

        <?php if (isset($_SESSION['user_id'])): ?>
            <span class="login-link">
                Halo, <?= e($_SESSION['user_name'] ?? 'Pelanggan') ?>
            </span>
            <a href="logout.php" class="login-link">Keluar</a>
        <?php else: ?>
            <a href="login.php" class="login-link">Masuk</a>
        <?php endif; ?>
    </nav>
</header>

<main class="cart-container">

    <h1>Keranjang Belanja</h1>

    <?php if ($pesan !== ''): ?>
        <div class="cart-message">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($produkKeranjang)): ?>

        <section class="cart-card">

            <div class="cart-table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th>Harga</th>
                            <th>Jumlah</th>
                            <th>Subtotal</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($produkKeranjang as $produk): ?>
                            <tr>
                                <td>
                                    <strong><?= e($produk['name']) ?></strong>
                                </td>

                                <td>
                                    <?= rupiah($produk['current_price']) ?>

                                    <?php if (
                                        (float)$produk['discount_price'] > 0 &&
                                        (float)$produk['discount_price'] < (float)$produk['price']
                                    ): ?>
                                        <br>
                                        <small>
                                            <del><?= rupiah($produk['price']) ?></del>
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <form
                                        action="keranjang.php"
                                        method="POST"
                                        class="cart-action-form"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="aksi"
                                            value="ubah"
                                        >

                                        <input
                                            type="hidden"
                                            name="product_id"
                                            value="<?= (int)$produk['id'] ?>"
                                        >

                                        <input
                                            type="number"
                                            name="jumlah"
                                            class="cart-quantity-input"
                                            value="<?= (int)$produk['jumlah'] ?>"
                                            min="1"
                                            max="<?= (int)$produk['stock'] ?>"
                                            required
                                        >

                                        <button
                                            type="submit"
                                            class="cart-button cart-update"
                                        >
                                            Ubah
                                        </button>
                                    </form>
                                </td>

                                <td>
                                    <strong>
                                        <?= rupiah($produk['subtotal']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <form
                                        action="keranjang.php"
                                        method="POST"
                                        class="cart-action-form"
                                        onsubmit="return confirm('Hapus produk ini dari keranjang?')"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="aksi"
                                            value="hapus"
                                        >

                                        <input
                                            type="hidden"
                                            name="product_id"
                                            value="<?= (int)$produk['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="cart-button cart-delete"
                                        >
                                            Hapus
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="cart-total">
                <span>Total Belanja</span>
                <span><?= rupiah($total) ?></span>
            </div>

            <div class="cart-actions-footer">

                <a href="produk.php" class="cart-link cart-back">
                    ← Lanjut Belanja
                </a>

                <?php if ($bisaCheckout): ?>
                    <a href="checkout.php" class="cart-link cart-checkout">
                        Lanjut ke Checkout →
                    </a>
                <?php else: ?>
                    <span>Periksa kembali stok produk.</span>
                <?php endif; ?>

            </div>

        </section>

    <?php else: ?>

        <section class="cart-card cart-empty">
            <h2>Keranjang Kamu Masih Kosong</h2>

            <p>
                Yuk, cari kebutuhan sehari-hari di Sembako-Kita.
            </p>

            <a href="produk.php" class="cart-link cart-checkout">
                Mulai Belanja
            </a>
        </section>

    <?php endif; ?>

</main>

<footer class="footer">
    <div class="footer-bottom">
        &copy; <?= date('Y') ?> Sembako-Kita. Semua hak dilindungi.
    </div>
</footer>

</body>
</html>
